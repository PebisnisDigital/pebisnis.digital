import { fencedFetch } from "../_shared/sender-fence.mjs";
import { createClient } from "npm:@supabase/supabase-js@2.112.2";

const supabaseUrl = Deno.env.get("SUPABASE_URL");

function getServerKey(): string | null {
  const keys = Deno.env.get("SUPABASE_SECRET_KEYS");
  if (keys) {
    try {
      const parsed = JSON.parse(keys) as Record<string, unknown>;
      if (typeof parsed.default === "string") return parsed.default;
    } catch {
      // Fall back to the legacy server key while the project completes key rotation.
    }
  }
  return Deno.env.get("SUPABASE_SERVICE_ROLE_KEY") ?? null;
}

const serverKey = getServerKey();
const allowedOrigin = "https://prompt-viral-admin-staging.pebisnisdigital.chatgpt.site";
const corsHeaders = {
  "access-control-allow-origin": allowedOrigin,
  "access-control-allow-headers": "authorization, apikey, content-type, x-client-info",
  "access-control-allow-methods": "POST, OPTIONS",
  vary: "origin",
};

const supabase = supabaseUrl && serverKey
  ? createClient(supabaseUrl, serverKey, { auth: { persistSession: false } })
  : null;

type RuntimeConfig = {
  bot_token?: string | null;
  bot_id?: string | null;
  bot_username?: string | null;
};

type TelegramApiResult<T> = {
  ok?: boolean;
  result?: T;
  description?: string;
};

type ChatMember = {
  status: "creator" | "administrator" | "member" | "restricted" | "left" | "kicked";
  is_member?: boolean;
};

type SentMessage = { message_id: number };

type TelegramUpdate = {
  message?: {
    chat?: { id?: number; type?: string };
    from?: { id?: number; is_bot?: boolean };
    text?: string;
  };
};

function json(body: unknown, status = 200): Response {
  return new Response(JSON.stringify(body), {
    status,
    headers: { ...corsHeaders, "content-type": "application/json; charset=utf-8" },
  });
}

async function requireSuperAdmin(request: Request): Promise<{ userId: string } | { response: Response }> {
  if (!supabase) return { response: json({ error: "SERVICE_NOT_CONFIGURED" }, 503) };
  const jwt = (request.headers.get("authorization") ?? "").replace(/^Bearer\s+/i, "").trim();
  if (!jwt) return { response: json({ error: "AUTH_REQUIRED" }, 401) };

  const { data: userData, error: userError } = await supabase.auth.getUser(jwt);
  if (userError || !userData.user) return { response: json({ error: "INVALID_SESSION" }, 401) };

  const { data: profile, error: profileError } = await supabase
    .from("admin_profiles")
    .select("role,status")
    .eq("auth_user_id", userData.user.id)
    .maybeSingle();
  if (profileError) return { response: json({ error: "ADMIN_CHECK_FAILED" }, 503) };
  if (profile?.role !== "SUPER_ADMIN" || profile?.status !== "ACTIVE") {
    return { response: json({ error: "FORBIDDEN" }, 403) };
  }
  return { userId: userData.user.id };
}

async function telegramCall<T>(token: string, method: string, body: Record<string, unknown>): Promise<T> {
  const response = await fencedFetch(`https://api.telegram.org/bot${token}/${method}`, {
    method: "POST",
    headers: { "content-type": "application/json" },
    body: JSON.stringify(body),
  });
  const payload = await response.json() as TelegramApiResult<T>;
  if (!response.ok || !payload.ok || payload.result === undefined) {
    throw new Error(`TELEGRAM_${method.toUpperCase()}_FAILED:${payload.description ?? "unknown"}`);
  }
  return payload.result;
}

async function getRuntime(): Promise<RuntimeConfig> {
  if (!supabase) throw new Error("SERVICE_NOT_CONFIGURED");
  const { data, error } = await supabase.rpc("telegram_get_runtime_configuration");
  if (error || !data || typeof data !== "object") throw new Error("TELEGRAM_CONFIG_READ_FAILED");
  return data as RuntimeConfig;
}

async function getChatIds(): Promise<{ channelId: string; discussionId: string }> {
  if (!supabase) throw new Error("SERVICE_NOT_CONFIGURED");
  const { data, error } = await supabase
    .from("system_settings")
    .select("key,value")
    .in("key", ["telegram.channel_id", "telegram.discussion_id"]);
  if (error) throw new Error("TELEGRAM_CHAT_CONFIG_READ_FAILED");
  const values = new Map((data ?? []).map((row) => [row.key, row.value]));
  const channelId = String(values.get("telegram.channel_id") ?? "");
  const discussionId = String(values.get("telegram.discussion_id") ?? "");
  if (!/^-?\d+$/.test(channelId) || !/^-?\d+$/.test(discussionId)) {
    throw new Error("TELEGRAM_CHAT_CONFIG_MISSING");
  }
  return { channelId, discussionId };
}

async function getLatestPrivateActor(): Promise<{ chatId: number; userId: number }> {
  if (!supabase) throw new Error("SERVICE_NOT_CONFIGURED");
  const { data, error } = await supabase
    .from("telegram_updates")
    .select("payload,received_at")
    .order("received_at", { ascending: false })
    .limit(100);
  if (error) throw new Error("TELEGRAM_UPDATE_READ_FAILED");
  for (const row of data ?? []) {
    const update = row.payload as TelegramUpdate;
    const chatId = update.message?.chat?.id;
    const userId = update.message?.from?.id;
    if (update.message?.chat?.type === "private" && Number.isSafeInteger(chatId) && Number.isSafeInteger(userId)) {
      return { chatId: chatId as number, userId: userId as number };
    }
  }
  throw new Error("PRIVATE_START_NOT_FOUND");
}

function isMember(member: ChatMember): boolean {
  return ["creator", "administrator", "member"].includes(member.status)
    || (member.status === "restricted" && member.is_member === true);
}

function isAdmin(member: ChatMember): boolean {
  return member.status === "creator" || member.status === "administrator";
}

async function writeAudit(actorId: string, action: string, summary: Record<string, unknown>) {
  if (!supabase) return;
  const { error } = await supabase.from("audit_logs").insert({
    actor_type: "ADMIN",
    actor_id: actorId,
    action,
    entity_type: "telegram_contract_probe",
    summary,
  });
  if (error) throw new Error("AUDIT_WRITE_FAILED");
}

async function runMemberDeliveryProbe(actorId: string): Promise<Response> {
  const runtime = await getRuntime();
  const token = runtime.bot_token;
  const botId = Number(runtime.bot_id);
  if (!token || !Number.isSafeInteger(botId)) return json({ error: "BOT_NOT_CONFIGURED" }, 409);

  const [{ channelId, discussionId }, actor] = await Promise.all([getChatIds(), getLatestPrivateActor()]);
  const [member, channelBot, discussionBot] = await Promise.all([
    telegramCall<ChatMember>(token, "getChatMember", { chat_id: channelId, user_id: actor.userId }),
    telegramCall<ChatMember>(token, "getChatMember", { chat_id: channelId, user_id: botId }),
    telegramCall<ChatMember>(token, "getChatMember", { chat_id: discussionId, user_id: botId }),
  ]);

  if (!isMember(member)) {
    return json({ error: "USER_NOT_MEMBER", detail: "Akun Telegram tes belum menjadi member Channel staging." }, 409);
  }
  if (!isAdmin(channelBot) || !isAdmin(discussionBot)) {
    return json({ error: "BOT_NOT_ADMIN", detail: "Bot belum menjadi admin di Channel dan Grup staging." }, 409);
  }

  const sent: SentMessage[] = [];
  const deleted: number[] = [];
  try {
    sent.push(await telegramCall<SentMessage>(token, "sendMessage", {
      chat_id: actor.chatId,
      text: "🧪 GATE 1F — Pesan tes 1/2\nBot berhasil mengirim prompt lewat japri staging.",
    }));
    sent.push(await telegramCall<SentMessage>(token, "sendMessage", {
      chat_id: actor.chatId,
      text: "🧪 GATE 1F — Pesan tes 2/2\nBubble kedua menguji penghapusan multi-part.",
    }));
    await new Promise((resolve) => setTimeout(resolve, 2500));
    for (const message of sent) {
      await telegramCall<true>(token, "deleteMessage", { chat_id: actor.chatId, message_id: message.message_id });
      deleted.push(message.message_id);
    }
  } catch (error) {
    await writeAudit(actorId, "TELEGRAM_CONTRACT_PROBE_FAILED", {
      stage: "MEMBER_DELIVERY_DELETE",
      member_status: member.status,
      sent_count: sent.length,
      deleted_count: deleted.length,
      error_code: error instanceof Error ? error.message.split(":")[0] : "UNKNOWN",
    });
    return json({
      error: "CONTRACT_PROBE_FAILED",
      detail: "Tes berhenti saat mengirim atau menghapus pesan Telegram.",
      sent_count: sent.length,
      deleted_count: deleted.length,
    }, 502);
  }

  await writeAudit(actorId, "TELEGRAM_MEMBER_DELIVERY_DELETE_PROVED", {
    member_status: member.status,
    channel_bot_status: channelBot.status,
    discussion_bot_status: discussionBot.status,
    sent_count: sent.length,
    deleted_count: deleted.length,
    message_ids: sent.map((message) => message.message_id),
  });
  return json({
    ok: true,
    action: "member_delivery_delete",
    member_status: member.status,
    channel_bot_status: channelBot.status,
    discussion_bot_status: discussionBot.status,
    sent_count: sent.length,
    deleted_count: deleted.length,
  });
}

async function runNonMemberProbe(actorId: string): Promise<Response> {
  const runtime = await getRuntime();
  const token = runtime.bot_token;
  if (!token) return json({ error: "BOT_NOT_CONFIGURED" }, 409);
  const [{ channelId }, actor] = await Promise.all([getChatIds(), getLatestPrivateActor()]);
  const member = await telegramCall<ChatMember>(token, "getChatMember", {
    chat_id: channelId,
    user_id: actor.userId,
  });
  if (isMember(member)) {
    return json({ error: "STILL_MEMBER", detail: "Akun tes masih menjadi member Channel staging." }, 409);
  }
  await writeAudit(actorId, "TELEGRAM_NON_MEMBER_PROVED", { member_status: member.status });
  return json({ ok: true, action: "non_member", member_status: member.status });
}

Deno.serve(async (request) => {
  // Preparation branch: refuse all runtime traffic. Do not deploy to Original.
  if (true) return new Response(JSON.stringify({error:"CROSS_SYSTEM_PREP_LOCKED"}), {status:503,headers:{"content-type":"application/json","cache-control":"no-store"}});

  if (request.method === "OPTIONS") return new Response(null, { status: 204, headers: corsHeaders });
  if (request.method !== "POST") return json({ error: "METHOD_NOT_ALLOWED" }, 405);

  const authorization = await requireSuperAdmin(request);
  if ("response" in authorization) return authorization.response;

  let body: { action?: unknown };
  try {
    body = await request.json();
  } catch {
    return json({ error: "INVALID_JSON" }, 400);
  }

  try {
    if (body.action === "member_delivery_delete") {
      return await runMemberDeliveryProbe(authorization.userId);
    }
    if (body.action === "non_member") return await runNonMemberProbe(authorization.userId);
    return json({ error: "INVALID_ACTION" }, 400);
  } catch (error) {
    const code = error instanceof Error ? error.message.split(":")[0] : "UNKNOWN_ERROR";
    return json({ error: code, detail: "Gate 1F gagal dijalankan." }, 502);
  }
});
