import { createClient } from "npm:@supabase/supabase-js@2.112.2";

const url=Deno.env.get("SUPABASE_URL")!;
const serviceKey=Deno.env.get("SUPABASE_SERVICE_ROLE_KEY")!;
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
  if(action==="health"){
   const {count,error}=await db.from("bp_v3_cs_incoming").select("source_id",{count:"exact",head:true}).eq("connection_id",conn.id);
   if(error)return json(503,{error:"READ_FAILED"});
   try{await botIdentity(conn);}catch(e){return json(200,{ok:true,bot:"pebisnis_digital_bot",messages:count,telegram_identity_verified:false,error:botError(e)});}
   return json(200,{ok:true,bot:"pebisnis_digital_bot",messages:count,telegram_identity_verified:true});
  }
  if(action==="inbox"){
   const selected=input.thread??null;if(selected!==null&&(typeof selected!=="string"||!uuid.test(selected)))return json(400,{error:"THREAD"});
   const {data:rows,error}=await db.from("bp_v3_cs_incoming").select("user_id,display_name,username,member_status,contact_status,created_at,body").eq("connection_id",conn.id).order("created_at",{ascending:false}).limit(1000);
   if(error)return json(503,{error:"READ_FAILED"});
   const threads=new Map<string,any>();for(const row of rows??[]){if(!threads.has(row.user_id))threads.set(row.user_id,{id:row.user_id,name:row.display_name,username:row.username,body:row.body,at:row.created_at,can_reply:row.member_status==="ACTIVE"&&row.contact_status==="CONTACTABLE"});}
   let thread=null,messages:any[]=[];
   if(selected){
    const {data:incoming,error:inErr}=await db.from("bp_v3_cs_incoming").select("user_id,display_name,username,member_status,contact_status,created_at,body").eq("connection_id",conn.id).eq("user_id",selected).order("created_at",{ascending:false}).limit(200);
    if(inErr)return json(503,{error:"READ_FAILED"});if(!incoming?.length)return json(404,{error:"THREAD_NOT_FOUND"});
    const r=incoming[0];thread={id:r.user_id,name:r.display_name,username:r.username,can_reply:r.member_status==="ACTIVE"&&r.contact_status==="CONTACTABLE"};
    const {data:outgoing,error:outErr}=await db.from("bp_v3_cs_reply_log").select("request_id,body,state,created_at").eq("connection_id",conn.id).eq("user_id",selected).order("created_at",{ascending:false}).limit(200);
    if(outErr)return json(503,{error:"READ_FAILED"});
    messages=[...incoming.map(r=>({direction:"IN",body:r.body,at:r.created_at,state:"RECEIVED"})),...(outgoing??[]).map(r=>({direction:"OUT",body:r.body,at:r.created_at,state:r.state}))].sort((a,b)=>a.at.localeCompare(b.at));
   }
   return json(200,{ok:true,bot:"pebisnis_digital_bot",threads:Array.from(threads.values()),thread,messages,window:1000});
  }
  if(action!=="reply")return json(400,{error:"ACTION"});
  if(typeof input.thread!=="string"||!uuid.test(input.thread)||typeof input.request_id!=="string"||!uuid.test(input.request_id)||typeof input.body!=="string"||input.body.trim().length===0||input.body.length>4096)return json(422,{error:"INVALID_REPLY"});
  const body=input.body.trim();
  const {data:prior,error:priorErr}=await db.from("bp_v3_cs_reply_log").select("user_id,body,state,connection_id").eq("request_id",input.request_id).maybeSingle();
  if(priorErr)return json(503,{error:"LEDGER_UNAVAILABLE"});
  if(prior)return prior.user_id===input.thread&&prior.body===body&&prior.connection_id===conn.id?json(200,{ok:prior.state==="SENT",state:prior.state,duplicate:true}):json(409,{error:"REQUEST_CONFLICT"});
  const {data:incoming,error:inErr}=await db.from("bp_v3_cs_incoming").select("user_id,chat_id,member_status,contact_status").eq("connection_id",conn.id).eq("user_id",input.thread).order("created_at",{ascending:false}).limit(1).maybeSingle();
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
