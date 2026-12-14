import fs from "node:fs";
import path from "node:path";
import {createRequire} from "node:module";
import {execFileSync} from "node:child_process";
import {createHmac,randomBytes,webcrypto} from "node:crypto";
import {createServer} from "node:http";
import {stagingClient} from "../original-sender-fence.mjs";
const require=createRequire(import.meta.url),ts=require("typescript");
const E=process.env,root=E.BP_NET_ROOT;
if(E.BP_NETWORK_FIXTURE_ONLY!=="1"||!/^\/tmp\/bp-netstage-[a-f0-9]{24}$/.test(root)||E.APP_KEY||E.DB_PASSWORD||E.SUPABASE_SERVICE_ROLE_KEY||E.PGHOST!==root)throw Error("FIXTURE_SCOPE");
globalThis.crypto??=webcrypto;
const pgEnv={PATH:E.PATH,PGHOST:root,PGPORT:E.PGPORT,PGUSER:"www-data",PGDATABASE:"fixture"};
const sql=q=>execFileSync("psql",["-X","-qAt","-v","ON_ERROR_STOP=1","-c",q],{env:pgEnv,encoding:"utf8",timeout:5000}).trim();
const literal=v=>v===null||v===undefined?"NULL":typeof v==="number"?String(v):typeof v==="boolean"?String(v):"'"+(typeof v==="string"?v:JSON.stringify(v)).replaceAll("'","''")+"'";
const queryJSON=q=>JSON.parse(sql(q)||"null");
const ok=data=>({data,error:null}),err=message=>({data:null,error:{message}});
const secret=randomBytes(24).toString("hex"),qrisSecret=randomBytes(24).toString("hex"),workerSecret=randomBytes(24).toString("hex"),adminSecret=randomBytes(24).toString("hex");
const token="990000001:"+randomBytes(24).toString("hex"),uid=990000000000000,bot=990000001;
let strict=false,alertSent=false,alertClaimed=false,providerCalls=0,heldCalls=0,jobFixtures=[],jobCompleted=0,jobDeferred=0;
const runtime={bot_token:token,webhook_secret:secret,bot_id:String(bot),bot_username:"fixture_bot",webhook_path_id:"fixture"};
const rpc=async(name,p={})=>{try{
 switch(name){
 case "telegram_get_runtime_configuration":return ok(runtime);
 case "internal_get_buatqris_configuration":return ok({enabled:true,signing_secret:qrisSecret});
 case "job_worker_verify_secret":return ok(p.p_secret===workerSecret);
 case "ingest_telegram_update":return ok(queryJSON("select coalesce(json_agg(t),'[]') from public.ingest_telegram_update("+literal(p.p_update_id)+","+literal(p.p_payload)+"::jsonb) t"));
 case "member_library_read":return ok(queryJSON("select coalesce(json_agg(t),'[]') from public.member_library_read("+literal(p.p_token)+") t"));
 case "member_library_issue":return ok(queryJSON("select to_json(public.member_library_issue("+literal(p.p_order_id)+"::uuid))"));
 case "internal_process_buatqris_webhook":{
  if(strict){
   const order=queryJSON("select row_to_json(o) from purchase_orders o where gateway_transaction_id="+literal(p.p_transaction_id));
   if(!order||p.p_event_type!=="payment.success"||p.p_status!=="success"||p.p_is_test!==false||p.p_payload?.is_test!==false||p.p_amount!==order.gateway_requested_amount_idr||p.p_total_amount!==order.gateway_total_amount_idr||!p.p_paid_at||Date.parse(p.p_paid_at)<Date.parse(order.created_at)-1000||Date.parse(p.p_paid_at)>Date.parse(order.expires_at))return err("FIXTURE_PAYMENT_REVIEW_HOLD");
  }
  const keys=["p_event_key","p_transaction_id","p_event_type","p_status","p_amount","p_total_amount","p_credit_amount","p_admin_fee","p_is_test","p_paid_at","p_payload"];
  return ok(queryJSON("select public.internal_process_buatqris_webhook("+keys.map(k=>literal(p[k])+(k==="p_payload"?"::jsonb":k==="p_paid_at"?"::timestamptz":"")).join(",")+")"));
 }
 case "lease_scheduled_jobs":{let j=jobFixtures;jobFixtures=[];return ok(j);}
 case "record_job_worker_run":return ok(true);
 case "defer_scheduled_job_for_emergency_control":jobDeferred++;return ok(true);
 case "complete_scheduled_job":jobCompleted++;return ok(true);
 case "system_alert_claim":if(alertSent||alertClaimed)return ok([]);alertClaimed=true;return ok([{delivery_id:"fixture-alert",recipient_chat_id:uid,alert_kind:"INCIDENT",incident_key:"worker",severity:"WARNING",detail:"Fixture",opened_at:new Date().toISOString(),admin_url:"https://fixture.invalid"}]);
 case "system_alert_complete":alertSent=p.p_status==="SENT";return ok(true);
 default:return err("UNSUPPORTED_FIXTURE_RPC");
 }
 }catch{return err("FIXTURE_RPC_ERROR");}};
function table(name){
 let filters={},mode="select";const b={select(){return b;},eq(k,v){filters[k]=v;return b;},in(){return b;},order(){return b;},limit(){return b;},insert(){mode="insert";return b;},upsert(){mode="insert";return b;},maybeSingle(){mode="single";return b;},single(){mode="single";return b;},then(resolve,reject){let x=err("UNSUPPORTED_FIXTURE_TABLE");if(name==="admin_profiles")x=ok({role:"SUPER_ADMIN",status:"ACTIVE"});if(name==="audit_logs"&&mode==="insert")x=ok(null);if(name==="system_settings")x=mode==="single"?ok({value:{channel_posting_enabled:false,broadcast_enabled:false,follow_up_enabled:false}}):ok([{key:"telegram.channel_id",value:"-990000001"},{key:"telegram.discussion_id",value:"-990000002"}]);if(name==="telegram_updates")x=ok(queryJSON("select coalesce(json_agg(t),'[]') from (select payload,received_at from telegram_updates order by received_at desc limit 100)t"));return Promise.resolve(x).then(resolve,reject);}};return b;
}
globalThis.fixtureSDK={createClient(url,key){if(url!=="http://fixture.invalid"||key!=="synthetic-role-key")throw Error("SDK_SCOPE");return {rpc,from:table,auth:{getUser:async k=>k===adminSecret?ok({user:{id:"00000000-0000-4000-8000-000000000099"}}):{data:{user:null},error:{message:"DENIED"}}},storage:{from(bucket){return {createSignedUrls:async paths=>bucket==="channel-post-images"&&paths.every(p=>/^fixture\/\d+\.png$/.test(p))?ok(paths.map(p=>({path:p,signedUrl:"https://fixture.invalid/"+p}))):err("STORAGE_DENIED")};}}};}};
const handlers=new Map(),vars={SUPABASE_URL:"http://fixture.invalid",SUPABASE_SERVICE_ROLE_KEY:"synthetic-role-key",TELEGRAM_BOT_TOKEN:token};
let loading="";
globalThis.Deno={env:{get:k=>vars[k]},serve:fn=>{if(handlers.has(loading))throw Error("DUPLICATE_HANDLER");handlers.set(loading,fn);},readFile:async()=>{throw Error("WASM_NOT_SUPPORTED");}};
globalThis.fixtureMagick=new Proxy({}, {get:()=>()=>{throw Error("MAGICK_NOT_SUPPORTED");}});
const master=E.BP_NET_MASTER,key=a=>createHmac("sha256",master).update("BP_SHARED_FENCE_STAGING_V1|"+a).digest("hex");
const localRPC=(body,signature)=>JSON.parse(execFileSync("php",["/opt/pebisnis-business/network-fence-rpc.php"],{env:{PATH:E.PATH,BP_NETWORK_FIXTURE_ONLY:"1",BP_NET_ROOT:root,BP_NET_MASTER:master},input:JSON.stringify({body,signature}),encoding:"utf8",timeout:5000}));
const client=a=>stagingClient(a,b=>createHmac("sha256",key(a)).update(b).digest("hex"),localRPC,()=>randomBytes(16).toString("hex"));
const orig=client("ORIGINAL"),ctrl=client("CONTROL"),v3=client("V3");
globalThis.fetch=async(url,init)=>{
 const u=new URL(String(url));if(u.protocol!=="https:"||u.hostname!=="api.telegram.org"||!u.pathname.startsWith("/bot"+token+"/")){heldCalls++;throw Error("PROVIDER_EGRESS_DENIED");}
 const method=u.pathname.split("/").pop();if(!["getChatMember","sendMessage","deleteMessage","getMe","getWebhookInfo"].includes(method)){heldCalls++;throw Error("PROVIDER_METHOD_HOLD");}
 let body={};try{body=JSON.parse(init?.body||"{}");}catch{throw Error("BODY");}
 if(body.chat_id!==undefined&&![uid,-990000001,-990000002,"-990000001","-990000002"].includes(body.chat_id))throw Error("NON_FIXTURE_CHAT");
 const operation=method==="sendMessage"?"TELEGRAM_SEND_MESSAGE":method==="deleteMessage"?"TELEGRAM_DELETE":"TELEGRAM_READ";
 const epoch=1,job="fixture-edge-"+(++providerCalls);const p=await orig("permit",{epoch,job,operation});if(p.result!=="PERMITTED_MOCK"){heldCalls++;throw Error("FENCE_DENIED");}
 const c=await orig("complete",{epoch,job,operation,outcome:"ACK"});if(c.result!=="COMPLETED_MOCK")throw Error("FENCE_COMPLETION");
 const result=method==="getChatMember"?{status:Number(body.user_id)===bot?"administrator":"member"}:method==="sendMessage"?{message_id:providerCalls}:method==="deleteMessage"?true:method==="getMe"?{id:bot,is_bot:true,username:"fixture_bot"}:{url:""};
 return Response.json({ok:true,result});
};
const src="/opt/pebisnis-business/full-stage/source",dest=root+"/compiled";fs.mkdirSync(dest);
let fetchSites=0;
for(const dir of fs.readdirSync(src)){fs.mkdirSync(dest+"/"+dir);for(const name of fs.readdirSync(src+"/"+dir)){let s=fs.readFileSync(src+"/"+dir+"/"+name,"utf8");fetchSites+=(s.match(/\bfetch\(/g)||[]).length;
 s=s.replace(/import\s*\{\s*createClient\s*\}\s*from\s*"npm:@supabase\/supabase-js@[^"]+";/g,"const {createClient}=globalThis.fixtureSDK;");
 s=s.replace(/import\s*\{([\s\S]*?)\}\s*from\s*"npm:@imagemagick\/magick-wasm@[^"]+";/g,(_,names)=>"const {"+names+"}=globalThis.fixtureMagick;");
 s=s.replace(/from\s*"([^"]+)\.ts"/g,'from "$1.mjs"');
 const out=ts.transpileModule(s,{compilerOptions:{module:ts.ModuleKind.ESNext,target:ts.ScriptTarget.ES2022}}).outputText;
 fs.writeFileSync(dest+"/"+dir+"/"+name.replace(/\.ts$/,".mjs"),out);
}}
const slugs=fs.readdirSync(src).filter(x=>x!=="_shared");for(const slug of slugs){loading=slug;await import("file://"+dest+"/"+slug+"/index.mjs");}
const ck=(v,s)=>{if(!v)throw Error(s);console.log("PASS 24B8A14 "+s);};
const call=async(slug,method="POST",body={},headers={})=>{const resp=await handlers.get(slug)(new Request("http://fixture.invalid/"+slug,{method,headers:{"Content-Type":"application/json",...headers},...(method==="GET"?{}:{body:typeof body==="string"?body:JSON.stringify(body)})}));let data={};try{data=await resp.json();}catch{}return {status:resp.status,data,headers:resp.headers};};
ck(handlers.size===12&&fetchSites===10,"all 12 active handler sources loaded; 10 explicit fetch sites intercepted");
const msg={update_id:101,message:{chat:{id:uid,type:"private"},from:{id:uid,is_bot:false},text:"Halo fixture"}};
ck((await call("telegram-webhook","POST",msg,{"x-telegram-bot-api-secret-token":"wrong"})).status===401,"actual Telegram handler denies invalid secret");
const hdr={"x-telegram-bot-api-secret-token":secret};let t=await call("telegram-webhook","POST",msg,hdr);ck(t.status===200&&Number(sql("select count(*) from telegram_updates"))===1&&Number(sql("select count(*) from scheduled_jobs"))===1,"actual webhook and original ingest SQL");
t=await call("telegram-webhook","POST",msg,hdr);ck(t.status===200&&Number(sql("select count(*) from scheduled_jobs"))===1&&Number(sql("select count(*) from net.fixture_calls"))===1,"original SQL dedup and no external pg_net");
const auth={authorization:"Bearer "+workerSecret};
ck((await call("job-worker","POST",{},{})).status===401,"actual worker rejects unauthenticated request");
jobFixtures=[{id:"fixture-broadcast",job_type:"BROADCAST_RECIPIENT_SEND"},{id:"fixture-followup",job_type:"FOLLOW_UP_STEP_SEND"},{id:"fixture-channel",job_type:"CHANNEL_POST_PUBLISH"}];
let w=await call("job-worker","POST",{},auth);ck(w.status===200&&w.data.deferred===3&&jobDeferred===3,"actual worker emergency dispatch defers three job types");
const qp=(tx,amount=100000,total=101000)=>({transaction_id:tx,event:"payment.success",status:"success",amount,total_amount:total,is_test:false,paid_at:new Date().toISOString()});
const signed=async(v)=>{const b=JSON.stringify(v);return call("buatqris-webhook","POST",b,{"x-buatqris-signature":"sha256="+createHmac("sha256",qrisSecret).update(b).digest("hex")});};
ck((await call("buatqris-webhook","POST",qp("fixture-tx-10"),{"x-buatqris-signature":"wrong"})).status===401,"actual payment handler rejects bad signature");
let p=await signed(qp("fixture-tx-10",1,1));ck(p.status===200&&sql("select status from purchase_orders where order_number='FIXTURE-10'")==="PAID","FINDING actual Original RPC accepts signed wrong amount in fixture");
strict=true;p=await signed(qp("fixture-tx-11",1,1));ck(p.status===503&&sql("select status from purchase_orders where order_number='FIXTURE-11'")==="PENDING_PAYMENT","staging strict amount guard blocks mismatch");
p=await signed({...qp("fixture-tx-11"),status:"pending"});ck(p.status===503&&sql("select status from purchase_orders where order_number='FIXTURE-11'")==="PENDING_PAYMENT","staging strict status guard blocks inconsistent success");
const valid=qp("fixture-tx-11");p=await signed(valid);ck(p.status===200&&sql("select status from purchase_orders where order_number='FIXTURE-11'")==="PAID","valid synthetic payment passes real SQL behind fixture guard");
await signed(valid);ck(sql("select count(*) from buatqris_webhook_events where transaction_id='fixture-tx-11'")==="1","replayed payment event dedup");
const libtoken=sql("select public.member_library_issue('00000000-0000-4000-8000-000000000011')");
let l=await call("member-library","POST",{token:libtoken});ck(l.status===200&&l.data.episodes.length===365&&l.data.episodes.every(e=>e.image_url?.startsWith("https://fixture.invalid/")),"actual library handler and original issue/read SQL return 365 synthetic episodes");
ck((await call("member-library","POST",{token:"0".repeat(64)})).status===401,"invalid token denied by real SQL");
sql("update member_library_links set expires_at=now()-interval '1 second'");
ck((await call("member-library","POST",{token:libtoken})).status===401,"expired token denied by real SQL");
let alert=await call("system-alert","POST",{},auth);ck(alert.status===200&&alert.data.sent===1&&alertSent,"actual system alert sends only fenced mock");
const ah={authorization:"Bearer "+adminSecret};
let probe=await call("telegram-contract-probe","POST",{action:"member_delivery_delete"},ah);ck(probe.status===200&&probe.data.sent_count===2&&probe.data.deleted_count===2,"actual probe membership send and delete paths through fence");
for(const slug of ["admin-invite","admin-order-delete","admin-telegram-destinations"]){let z=await call(slug);ck([401,403].includes(z.status),"actual admin auth rejects "+slug);}
for(const slug of ["saas-billing-qris","saas-billing-qris-webhook","repair-eps-086-media"]){let z=await call(slug);ck(z.status>=400,"disabled Original stub "+slug);}
const proof=Object.fromEntries(["sender_stopped","all_egress_fenced","queues_reconciled","webhook_owner_verified","backup_verified","access_parity","operator_approved"].map(k=>[k,true]));
ck((await ctrl("drain",{from:"ORIGINAL",epoch:1})).result==="DRAINING"&&(await ctrl("transfer",{from:"ORIGINAL",to:"V3",epoch:1,proof})).result==="TRANSFERRED_MOCK","shared fence hypothetical handover");
alertSent=false;alertClaimed=false;alert=await call("system-alert","POST",{},auth);ck(alert.data.sent===0&&alert.data.failed===1&&heldCalls>0,"actual Original alert cannot send after fence handover");
const vp=await v3("permit",{epoch:2,job:"fixture-v3-stage",operation:"TELEGRAM_SEND_MESSAGE"});ck(vp.result==="PERMITTED_MOCK"&&(await v3("complete",{epoch:2,job:"fixture-v3-stage",operation:"TELEGRAM_SEND_MESSAGE",outcome:"ACK"})).result==="COMPLETED_MOCK","V3 fixture owns fence");
ck((await ctrl("drain",{from:"V3",epoch:2})).result==="DRAINING"&&(await ctrl("transfer",{from:"V3",to:"ORIGINAL",epoch:2,proof})).result==="TRANSFERRED_MOCK","shared fence rollback");
await ctrl("emergency");ck((await ctrl("inspect")).state.phase==="HOLD","final emergency HOLD");
console.log("BP_ACTUAL_SOURCE_STAGE_PASS "+JSON.stringify({handlers:handlers.size,explicit_fetch_sites:fetchSites,actual_sql_rpcs:4,wrong_amount_finding:true,strict_fixture_guard:true,actual_sent:0,actual_payments:0,full_backend:false}));
