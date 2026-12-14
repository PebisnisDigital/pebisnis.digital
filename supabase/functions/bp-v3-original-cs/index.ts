import { createClient } from "npm:@supabase/supabase-js@2.112.2";

const url=Deno.env.get("SUPABASE_URL")!;
function serverKey(){try{const x=JSON.parse(Deno.env.get("SUPABASE_SECRET_KEYS")??"{}");if(typeof x.default==="string")return x.default;}catch{}return Deno.env.get("SUPABASE_SERVICE_ROLE_KEY")??"";}
const serviceKey=serverKey();
const db=createClient(url,serviceKey,{auth:{persistSession:false,autoRefreshToken:false}});
const uuid=/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i;
const json=(status:number,data:unknown)=>new Response(JSON.stringify(data),{status,headers:{"content-type":"application/json; charset=utf-8","cache-control":"no-store","x-content-type-options":"nosniff"}});
const digest=async(value:string)=>Array.from(new Uint8Array(await crypto.subtle.digest("SHA-256",new TextEncoder().encode(value)))).map(x=>x.toString(16).padStart(2,"0")).join("");
function eq(a:string,b:string){if(a.length!==b.length)return false;let d=0;for(let i=0;i<a.length;i++)d|=a.charCodeAt(i)^b.charCodeAt(i);return d===0;}
async function botIdentity(connection:any){
 const {data:runtime,error}=await db.rpc("telegram_get_runtime_configuration");
 if(error||!runtime||typeof runtime.bot_token!=="string"||!/^([0-9]+):[A-Za-z0-9_-]+$/.test(runtime.bot_token)||String(runtime.bot_id)!==String(connection.telegram_bot_id)||String(runtime.bot_username).toLowerCase()!=="pebisnis_digital_bot")throw Error("BOT_CONFIG");
 let response:Response,x:any;
 try{response=await fetch("https://api.telegram.org/bot"+runtime.bot_token+"/getMe",{signal:AbortSignal.timeout(8000)});}catch{throw Error("BOT_NETWORK");}
 try{x=await response.json();}catch{throw Error("BOT_RESPONSE");}
 if(!response.ok||!x.ok)throw Error(response.status===401?"BOT_TOKEN_REJECTED":"BOT_PROVIDER_ERROR");
 if(String(x.result?.id)!==String(connection.telegram_bot_id)||String(x.result?.username).toLowerCase()!=="pebisnis_digital_bot")throw Error("BOT_IDENTITY");
 return runtime.bot_token as string;
}
function botError(e:unknown){const code=e instanceof Error?e.message:"";return ["BOT_CONFIG","BOT_NETWORK","BOT_RESPONSE","BOT_TOKEN_REJECTED","BOT_PROVIDER_ERROR","BOT_IDENTITY"].includes(code)?code:"BOT_UNAVAILABLE";}
Deno.serve(async req=>{
 try{
  if(req.method!=="POST")return json(405,{error:"METHOD"});
  const key=req.headers.get("x-bp-cs-key")??"";
  if(!/^[a-f0-9]{64}$/.test(key))return json(401,{error:"UNAUTHORIZED"});
  const {data:cfg,error:cfgErr}=await db.from("bp_v3_cs_bridge_config").select("key_hash,connection_id,enabled").eq("id",true).maybeSingle();
  if(cfgErr)return json(503,{error:"CONFIG_READ_FAILED"});
  if(!cfg?.enabled||!eq(await digest(key),cfg.key_hash))return json(403,{error:"DENIED"});
  const {data:conn,error:connErr}=await db.from("bot_connections").select("id,workspace_id,telegram_bot_id,bot_username,status").eq("id",cfg.connection_id).eq("status","ACTIVE").eq("bot_username","pebisnis_digital_bot").maybeSingle();
  if(connErr||!conn)return json(409,{error:"BOT_CONNECTION_CHANGED"});
  const {data:workspace,error:workspaceErr}=await db.from("workspaces").select("id").eq("id",conn.workspace_id).eq("slug","prompt-viral").eq("status","ACTIVE").maybeSingle();
  if(workspaceErr||!workspace)return json(409,{error:"WORKSPACE_CHANGED"});
  const raw=await req.text();if(raw.length>16000)return json(413,{error:"SIZE"});
  let input:any;try{input=JSON.parse(raw);}catch{return json(400,{error:"JSON"});}
  if(!input||typeof input!=="object"||Array.isArray(input))return json(400,{error:"INPUT"});
  const action=input.action;
  if(action==="health"||action==="inbox"){
   const selected=input.thread??null;if(selected!==null&&(typeof selected!=="string"||!uuid.test(selected)))return json(400,{error:"THREAD"});
   const {data:read,error}=await db.rpc("bp_cs_read_v3",{p_connection:conn.id,p_thread:selected,p_action:action});
   if(error){const code=String(error.code??"");return json(503,{error:"CS_RPC_READ_FAILED",db_code:/^[A-Z0-9]{5}$/.test(code)?code:null});}
   if(!read?.ok)return json(409,{error:read?.error==="THREAD_NOT_FOUND"?"THREAD_NOT_FOUND":"SCOPE"});
   if(action==="inbox")return json(200,{...read,bot:"pebisnis_digital_bot"});
   try{await botIdentity(conn);}catch(e){return json(200,{...read,bot:"pebisnis_digital_bot",telegram_identity_verified:false,error:botError(e)});}
   return json(200,{...read,bot:"pebisnis_digital_bot",telegram_identity_verified:true});
  }
  if(action==="mark_read"){
   if(typeof input.thread!=="string"||!uuid.test(input.thread)||typeof input.source!=="string"||!uuid.test(input.source))return json(422,{error:"INVALID_READ"});
   const {data,error}=await db.rpc("bp_cs_mark_read",{p_connection:conn.id,p_thread:input.thread,p_source:input.source});
   if(error)return json(503,{error:"READ_STATUS_UNAVAILABLE"});
   return json(data?.ok?200:404,data??{ok:false,error:"READ_STATUS_UNAVAILABLE"});
  }
  if(action!=="reply")return json(400,{error:"ACTION"});
  if(typeof input.thread!=="string"||!uuid.test(input.thread)||typeof input.request_id!=="string"||!uuid.test(input.request_id)||typeof input.body!=="string"||input.body.trim().length===0||input.body.length>4096)return json(422,{error:"INVALID_REPLY"});
  const body=input.body.trim();
  const {data:prior,error:priorErr}=await db.from("bp_v3_cs_reply_log").select("user_id,body,state,connection_id").eq("request_id",input.request_id).maybeSingle();
  if(priorErr)return json(503,{error:"LEDGER_UNAVAILABLE"});
  if(prior)return prior.user_id===input.thread&&prior.body===body&&prior.connection_id===conn.id?json(200,{ok:prior.state==="SENT",state:prior.state,duplicate:true}):json(409,{error:"REQUEST_CONFLICT"});
  const {data:readRecipient,error:inErr}=await db.rpc("bp_cs_read_v3",{p_connection:conn.id,p_thread:input.thread,p_action:"recipient"});
  const incoming=readRecipient?.ok?readRecipient.recipient:null;
  if(inErr||!incoming||incoming.member_status!=="ACTIVE"||incoming.contact_status!=="CONTACTABLE")return json(403,{error:"RECIPIENT_UNAVAILABLE"});
  const chat=String(incoming.chat_id);if(!/^[1-9][0-9]{0,14}$/.test(chat)||!Number.isSafeInteger(Number(chat)))return json(409,{error:"CHAT_INVALID"});
  const {count,error:rateErr}=await db.from("bp_v3_cs_reply_log").select("request_id",{count:"exact",head:true}).eq("connection_id",conn.id).gte("created_at",new Date(Date.now()-60000).toISOString());
  if(rateErr||count===null)return json(503,{error:"LEDGER_UNAVAILABLE"});if(count>=20)return json(429,{error:"RATE_LIMIT"});
  let token:string;try{token=await botIdentity(conn);}catch(e){return json(503,{error:botError(e)});}
  const {error:reserveErr}=await db.from("bp_v3_cs_reply_log").insert({request_id:input.request_id,connection_id:conn.id,user_id:incoming.user_id,chat_id:chat,body,state:"PENDING"});
  if(reserveErr)return json(409,{error:"REQUEST_RESERVED_DO_NOT_RETRY"});
  let state="UNKNOWN",messageId:number|null=null;
  try{
   const result=await fetch("https://api.telegram.org/bot"+token+"/sendMessage",{method:"POST",headers:{"content-type":"application/json"},body:JSON.stringify({chat_id:Number(chat),text:body,link_preview_options:{is_disabled:true}}),signal:AbortSignal.timeout(10000)});
   const ack=await result.json();
   if(result.ok&&ack.ok===true&&Number.isSafeInteger(ack.result?.message_id)&&String(ack.result?.chat?.id)===chat){state="SENT";messageId=ack.result.message_id;}
   else if(result.status>=400&&result.status<500&&ack.ok===false)state="FAILED";
  }catch{/* Ambiguous provider outcome is never replayed. */}
  const {error:finishErr}=await db.from("bp_v3_cs_reply_log").update({state,telegram_message_id:messageId,completed_at:new Date().toISOString()}).eq("request_id",input.request_id).eq("state","PENDING");
  if(finishErr)return json(503,{error:"OUTCOME_UNKNOWN_DO_NOT_RETRY"});
  return json(200,{ok:state==="SENT",state});
 }catch{return json(503,{error:"CS_UNAVAILABLE"});}
});
