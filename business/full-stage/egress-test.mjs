import fs from "node:fs";
import {createRequire} from "node:module";
import {execFileSync,execFile} from "node:child_process";
import {promisify} from "node:util";
import {createHmac,randomBytes,webcrypto} from "node:crypto";
import {stagingClient} from "../original-sender-fence.mjs";
const ts=createRequire(import.meta.url)("typescript"),E=process.env,root=E.PGHOST;
if(E.BP_NETWORK_FIXTURE_ONLY!=="1"||!/^\/tmp\/bp-netstage-[a-f0-9]{24}$/.test(root)||E.APP_KEY||E.DB_PASSWORD||E.SUPABASE_SERVICE_ROLE_KEY)throw Error("FIXTURE_SCOPE");
globalThis.crypto??=webcrypto;
const env={PATH:E.PATH,PGHOST:root,PGPORT:E.PGPORT,PGUSER:"www-data",PGDATABASE:"fixture"};
const args=q=>["-X","-qAt","-v","ON_ERROR_STOP=1","-c",q],sql=q=>execFileSync("psql",args(q),{env,encoding:"utf8",timeout:8000,stdio:["ignore","pipe","pipe"]}).trim();
const asyncSql=async q=>(await promisify(execFile)("psql",args(q),{env,encoding:"utf8",timeout:15000})).stdout.trim();
const lit=v=>v==null?"NULL":typeof v==="number"?String(v):typeof v==="boolean"?String(v):"'"+(typeof v==="string"?v:JSON.stringify(v)).replaceAll("'","''")+"'";
const json=q=>JSON.parse(sql(q)||"null"),ck=(v,s)=>{if(!v)throw Error(s);console.log("PASS 24B8A17 "+s);};
const oid=i=>"00000000-0000-4000-9100-"+String(i).padStart(12,"0"),uid=i=>"00000000-0000-4000-9000-"+String(i).padStart(12,"0");
const row=i=>json("select row_to_json(o) from purchase_orders o where id="+lit(oid(i)));
const actualFetch=globalThis.fetch;globalThis.fetch=()=>{throw Error("REAL_NETWORK_FORBIDDEN");};
const token="990000001:"+randomBytes(24).toString("hex"),secret=randomBytes(24).toString("hex");
const vars={BP_NETWORK_FIXTURE_ONLY:"1",SUPABASE_URL:"http://fixture.invalid",SUPABASE_SERVICE_ROLE_KEY:"synthetic-role-key",TELEGRAM_BOT_TOKEN:token};
let loading="",handlers=new Map(),calls=[],failNext=false,forcePhotoFallback=false;
globalThis.Deno={env:{get:k=>vars[k]},serve:fn=>handlers.set(loading,fn),readFile:async()=>{throw Error("WASM_FIXTURE_HOLD");}};
const magickRequire=createRequire("/opt/bp-magick/package.json");
const magickEntry=magickRequire.resolve("@imagemagick/magick-wasm");
const magickImport=await import("file://"+magickEntry);
globalThis.fixtureMagick=magickImport.MagickImage?magickImport:magickImport.default;
const magickRoot="/opt/bp-magick/node_modules/@imagemagick/magick-wasm";
const wasmFile=fs.readdirSync(magickRoot,{recursive:true}).find(p=>typeof p==="string"&&p.endsWith("magick.wasm"));
if(!wasmFile||!globalThis.fixtureMagick?.initializeImageMagick)throw Error("MAGICK_PACKAGE_LAYOUT");
globalThis.Deno.readFile=async()=>new Uint8Array(fs.readFileSync(magickRoot+"/"+wasmFile));
const qrPNG=execFileSync("qrencode",["-o","-","-s","8","-m","4","BP-FIXTURE-NOT-PAYABLE"]);
const master=E.BP_NET_MASTER,key=a=>createHmac("sha256",master).update("BP_SHARED_FENCE_STAGING_V1|"+a).digest("hex");
const localRPC=(body,signature)=>JSON.parse(execFileSync("php",["/opt/pebisnis-business/network-fence-rpc.php"],{env:{PATH:E.PATH,BP_NETWORK_FIXTURE_ONLY:"1",BP_NET_ROOT:root,BP_NET_MASTER:master},input:JSON.stringify({body,signature}),encoding:"utf8",timeout:5000}));
const client=a=>stagingClient(a,b=>createHmac("sha256",key(a)).update(b).digest("hex"),localRPC,()=>randomBytes(16).toString("hex"));
const original=client("ORIGINAL"),control=client("CONTROL");
// Prior rehearsal uses a different fresh fence DB (reset only disposable fixture).
let epoch=1;
globalThis.bpFixtureEgress=async(url,init)=>{
 const u=new URL(url);let method,op;
 if(u.protocol!=="https:")throw Error("BAD_URL");
 if(u.hostname==="api.telegram.org"&&(u.pathname.startsWith("/bot"+token+"/")||u.pathname.startsWith("/file/bot"+token+"/"))){
  method=u.pathname.startsWith("/file/")?"file":u.pathname.split("/").pop();
  const allowed=["sendMessage","sendPhoto","deleteMessage","answerCallbackQuery","getChat","getChatMember","getFile","getMe","getWebhookInfo","file"];if(!allowed.includes(method))throw Error("METHOD_HOLD");
  op=method==="sendMessage"?"TELEGRAM_SEND_MESSAGE":method==="sendPhoto"?"TELEGRAM_SEND_PHOTO":method==="deleteMessage"?"TELEGRAM_DELETE":method==="answerCallbackQuery"?"TELEGRAM_CALLBACK":"TELEGRAM_READ";
 }else if(u.hostname==="api.buatqris.site"&&u.pathname==="/"){method="qris-create";op="QRIS_CREATE";}
 else if(u.hostname==="app.buatqris.site"&&u.pathname.startsWith("/fixture-")){method="qris-image";op="TELEGRAM_READ";}
 else throw Error("HOST_HOLD");
 if(["sendMessage","sendPhoto","deleteMessage","getChatMember"].includes(method)){
  let body=init?.body instanceof FormData?Object.fromEntries(init.body):JSON.parse(init?.body||"{}");
  if(!/^(9900000000000[0-9]{2}|-99000000[12])$/.test(String(body.chat_id)))throw Error("CHAT_SCOPE");
 }
 const job="fixture-integrated-"+randomBytes(12).toString("hex"),p=await original("permit",{epoch,job,operation:op});if(p.result!=="PERMITTED_MOCK")throw Error("FENCE_DENIED");
 calls.push(method);const ambiguous=failNext;failNext=false;
 const c=await original("complete",{epoch,job,operation:op,outcome:ambiguous?"AMBIGUOUS":"ACK"});if(c.result!=="COMPLETED_MOCK"||ambiguous)throw Error("OUTCOME_UNKNOWN");
 if(method==="qris-create")return Response.json({success:true,data:{transaction_id:"fixture-int-"+randomBytes(8).toString("hex"),amount:Number(init.body.get("amount")),total_amount:Number(init.body.get("amount"))+1000,status:"pending",is_test:false,payment_url:"https://app.buatqris.site/fixture-payment",qr_url:"https://app.buatqris.site/fixture-qr"}});
 if(method==="qris-image")return new Response(qrPNG,{headers:{"content-type":"image/png"}});if(method==="file")return new Response(new Uint8Array(256),{headers:{"content-type":"image/png"}});
 if(method==="sendPhoto"&&forcePhotoFallback&&!(init?.body instanceof FormData)){forcePhotoFallback=false;return Response.json({ok:false,error_code:400,description:"failed to get HTTP URL content"},{status:400});}
 return Response.json({ok:true,result:method==="getFile"?{file_path:"fixture/file.png",file_size:256}:method==="getChatMember"?{status:"member"}:method==="getChat"?{id:-990000001,username:"fixture"}:{message_id:100+calls.length}});
};
const ok=data=>({data,error:null}),err=message=>({data:null,error:{message}});
const rpc=async(name,p={})=>{try{
 const keys={bp_reserve_renewal:["p_order","p_user","p_chat","p_key"],bp_finish_delivery_request:["p_order","p_reservation","p_outcome","p_message"],bp_reserve_rejection_notice:["p_proof"],bp_create_checkout_candidate:["p_user","p_chat","p_product","p_base","p_discount","p_unique","p_coupon","p_amount"],bp_reserve_checkout_access:["p_order","p_kind","p_key"],bp_finish_checkout_access:["p_order","p_reservation","p_outcome","p_result"],bp_submit_proof_candidate:["p_user","p_order","p_message","p_file","p_path","p_mime","p_size"],internal_process_buatqris_webhook:["p_event_key","p_transaction_id","p_event_type","p_status","p_amount","p_total_amount","p_credit_amount","p_admin_fee","p_is_test","p_paid_at","p_payload"]};
 if(keys[name])return ok(json("select public."+name+"("+keys[name].map(k=>lit(p[k])).join(",")+")"));
 if(name==="internal_get_buatqris_configuration")return ok({enabled:true,account_id:"fixture",secret_token:"fixture",mode:"PRODUCTION",qris_method:"qris_two",signing_secret:secret});
 if(name==="telegram_get_runtime_configuration")return ok({bot_token:token});
 if(name==="complete_bot_response"||name==="finish_bot_response")return ok(true);
 return err("UNSUPPORTED_FIXTURE_RPC");
 }catch{return err("RPC_HOLD");}};
const extraRows={
 broadcast_recipients:[{id:"fixture-broadcast-done",campaign_id:"fixture-campaign",user_id:"fixture-user",status:"SENT"},{id:"fixture-broadcast-restart",campaign_id:"fixture-campaign",user_id:"fixture-user",status:"SENDING"},{id:"fixture-broadcast-no-consent",campaign_id:"fixture-campaign",user_id:"fixture-no-consent",status:"QUEUED"}],
 broadcast_campaigns:[{id:"fixture-campaign",status:"ACTIVE"}],broadcast_preferences:[],
 follow_up_enrollments:[{id:"fixture-followup-done",status:"COMPLETED"},{id:"fixture-followup-restart",status:"SENDING"}],
 channel_posts:[{id:"fixture-post-done",status:"SENT"},{id:"fixture-post-restart",status:"PUBLISHING"}],
 comment_claims:[{id:"fixture-claim-done",status:"DELIVERED",expiry_status:"COMPLETED"},{id:"fixture-claim-restart",status:"DELIVERED",expiry_status:"DELETING"}],
 customer_order_notification_deliveries:[{id:"fixture-customer-done",status:"SENT"},{id:"fixture-customer-restart",status:"SENDING"}],
 admin_notification_deliveries:[{id:"fixture-admin-done",status:"SENT"},{id:"fixture-admin-restart",status:"SENDING"}]
};
function table(name){
 let filters={},multi=null,mode="select",patch=null;const b={update(v){patch=v;return b;},select(){return b;},eq(k,v){filters[k]=v;return b;},in(k,v){multi=[k,v];return b;},maybeSingle(){mode="single";return b;},single(){mode="single";return b;},then(resolve,reject){
 let result=err("TABLE_HOLD");if(name==="system_settings")result=ok(null);
 if(Object.hasOwn(extraRows,name)){const matched=extraRows[name].filter(x=>Object.entries(filters).every(([k,v])=>x[k]===v));if(patch){for(const x of matched)Object.assign(x,patch);result=ok(null);}else result=ok(mode==="single"?matched[0]??null:matched);}
 if(name==="purchase_orders"||name==="payment_proofs"){
 const allowed=name==="purchase_orders"?["id","user_id"]:["id","order_id","telegram_message_id"];
 if(Object.keys(filters).every(k=>allowed.includes(k))&&(!multi||multi[0]==="status")){
 const where=Object.entries(filters).map(([k,v])=>k+"="+lit(v));if(multi)where.push("status in ("+multi[1].map(lit).join(",")+")");
 result=ok(json("select "+(mode==="single"?"row_to_json(t)":"coalesce(json_agg(t),'[]')")+" from (select * from public."+name+(where.length?" where "+where.join(" and "):"")+(mode==="single"?" limit 1":"")+")t"));
 }}
 return Promise.resolve(result).then(resolve,reject);
 }};return b;
}
let uploaded=0;
globalThis.fixtureSDK={createClient(url,key){if(url!==vars.SUPABASE_URL||key!==vars.SUPABASE_SERVICE_ROLE_KEY)throw Error("SDK_SCOPE");return {rpc,from:table,storage:{from(bucket){return {createSignedUrl:async p=>ok({signedUrl:"https://fixture.invalid/"+p}),download:async()=>ok(new Blob([new Uint8Array(256)],{type:"image/png"})),upload:async()=>{uploaded++;return ok({});}};}}};}};
const src="/opt/pebisnis-business/full-stage/integrated",origsrc="/opt/pebisnis-business/full-stage/source",dest=root+"/integrated-compiled";fs.mkdirSync(dest);
let sites=0;
for(const dir of fs.readdirSync(src)){fs.mkdirSync(dest+"/"+dir);const names=new Set([...fs.readdirSync(src+"/"+dir),...(dir==="_shared"?fs.readdirSync(origsrc+"/_shared"):[])]);
 for(const name of names){let file=src+"/"+dir+"/"+name;if(!fs.existsSync(file))file=origsrc+"/"+dir+"/"+name;let s=fs.readFileSync(file,"utf8");
 if(dir!=="_shared"){if(/\bfetch\(/.test(s))throw Error("RAW_FETCH");sites+=(s.match(/\bfencedFetch\(/g)||[]).length;}
 s=s.replace(/import\s*\{\s*createClient\s*\}\s*from\s*"npm:@supabase\/supabase-js@[^"]+";/g,"const {createClient}=globalThis.fixtureSDK;").replace(/import\s*\{([^}]*?)\}\s*from\s*"npm:@imagemagick\/magick-wasm@[^"]+";/g,(_,names)=>"const {"+names+"}=globalThis.fixtureMagick;").replace(/from\s*"([^"]+)\.ts"/g,'from "$1.mjs"');
 s=s.replace(/import\.meta\.resolve\("npm:@imagemagick\/magick-wasm@0\.0\.30"\)/g,'"file:///opt/bp-magick/node_modules/@imagemagick/magick-wasm/dist/index.mjs"');
 const compiled=ts.transpileModule(s,{compilerOptions:{module:ts.ModuleKind.ESNext,target:ts.ScriptTarget.ES2022}}).outputText;fs.writeFileSync(dest+"/"+dir+"/"+name.replace(/\.ts$/,".mjs"),compiled);
 }}
const modules={};for(const slug of fs.readdirSync(src).filter(s=>s!=="_shared")){loading=slug;modules[slug]=await import("file://"+dest+"/"+slug+"/index.mjs");}
const w=modules["job-worker"];
ck(sites===10&&handlers.size===6,"all ten explicit provider fetch sites routed through preparation wrapper");
delete vars.BP_NETWORK_FIXTURE_ONLY;let rr=await handlers.get("job-worker")(new Request("http://fixture.invalid",{method:"POST"}));ck(rr.status===503,"preparation refuses non-fixture ingress");vars.BP_NETWORK_FIXTURE_ONLY="1";
const create=(user,chat)=>"select public.bp_create_checkout_candidate("+[user,chat,"PEBISNIS DIGITAL TELEGRAM",100000,0,0,null,100000].map(lit).join(",")+")";
const res=await Promise.all(Array.from({length:12},()=>asyncSql(create(uid(25),990000000000025)).then(JSON.parse)));
ck(res.filter(x=>x.decision==="CREATED").length===1&&res.filter(x=>x.decision==="EXISTING").length===11,"12 concurrent checkout creations single order");
ck(json(create(uid(5),990000000000005)).decision==="PAID_NO_REBILL","paid buyer protected at order creation");
ck(json(create(uid(2),990000000000002)).decision==="REVIEW_HOLD","unresolved reservation blocks new checkout");
let q=await w.ensureBuatQrisTransaction(row(17),{buatqris_enabled:true});ck(q.gateway_transaction_id&&q.gateway_requested_amount_idr===100000&&calls.filter(x=>x==="qris-create").length===1,"actual patched QRIS worker reserve mock response finish");
await w.ensureBuatQrisTransaction(q,{buatqris_enabled:true});ck(calls.filter(x=>x==="qris-create").length===1,"existing QRIS worker reuses persisted invoice");
await w.processPurchaseAccess({entity_id:oid(13)});ck(row(13).access_delivery_status==="SENT","actual patched access worker reserve token send ACK");
const n=calls.length;await w.processPurchaseAccess({entity_id:oid(13)});ck(calls.length===n,"already sent access worker no replay");
let p=await w.sendEpisodePhoto(token,990000000000017,"fixture/1.png","fixture");ck(p.message_id>0,"actual episode photo JSON egress");
forcePhotoFallback=true;p=await w.sendEpisodePhoto(token,990000000000017,"fixture/1.png","fixture");ck(p.message_id>0&&calls.filter(x=>x==="sendPhoto").length===3,"actual episode photo explicit-reject multipart fallback");
await w.telegramSendPhotoBytes(token,{chat_id:990000000000017,caption:"fixture",reply_markup:{inline_keyboard:[]}},new Uint8Array(128));ck(calls.filter(x=>x==="sendPhoto").length===4,"actual QRIS multipart photo egress");
let imagePassed=false;try{
const image=Buffer.from(await w.createBrandedQrisPhoto(q,{buatqris_umkm_name:"fixture"}));console.log("BP_QRIS_IMAGE_DIAGNOSTIC "+JSON.stringify({bytes:image.length,png:image.subarray(0,8).toString("hex")==="89504e470d0a1a0a",width:image.length>=24?image.readUInt32BE(16):0,height:image.length>=24?image.readUInt32BE(20):0}));ck(image.readUInt32BE(16)===800&&image.readUInt32BE(20)===1100&&calls.includes("qris-image"),"actual QRIS ImageMagick renders 800x1100 PNG");
fs.writeFileSync(root+"/qr-preview.png",image);const decoded=execFileSync("zbarimg",["--quiet","--raw",root+"/qr-preview.png"],{encoding:"utf8",stdio:["ignore","pipe","ignore"]}).trim();ck(decoded==="BP-FIXTURE-NOT-PAYABLE","branded QR preserves synthetic payload");
imagePassed=true;}catch(e){console.log('BP_QRIS_IMAGE_HOLD '+String(e.message).slice(0,160));}

await w.telegramCall(token,"deleteMessage",{chat_id:990000000000017,message_id:1});
await w.telegramCall(token,"answerCallbackQuery",{callback_query_id:"fixture"});
await w.telegramCall(token,"getChatMember",{chat_id:-990000001,user_id:990000000000017});
ck(calls.includes("deleteMessage")&&calls.includes("answerCallbackQuery")&&calls.includes("getChatMember"),"actual Telegram delete callback membership fenced");
try{await w.processPaymentProof(token,uid(18),990000000000018,{message_id:188},{fileId:"fixture-file",fileSize:256,mimeType:"image/png",mediaType:"PHOTO"},"fixture-delivery");}catch{}
ck(calls.includes("file")&&uploaded===1&&row(18).status==="PENDING_VERIFICATION","actual proof worker download upload candidate RPC");
const signed=async v=>{const body=JSON.stringify(v);return handlers.get("buatqris-webhook")(new Request("http://fixture.invalid",{method:"POST",headers:{"x-buatqris-signature":"sha256="+createHmac("sha256",secret).update(body).digest("hex")},body}));};
rr=await signed({transaction_id:q.gateway_transaction_id,event:"payment.success",status:"success",amount:1,total_amount:1,is_test:false,paid_at:new Date().toISOString()});ck(rr.status===409&&row(17).status==="PENDING_PAYMENT","patched webhook propagates settlement REVIEW_HOLD");

const ck18=(v,s)=>{if(!v)throw Error(s);console.log("PASS 24B8A18 "+s);};
const created=res.find(x=>x.decision==="CREATED").order.id;
ck18(sql("select round(extract(epoch from expires_at-created_at))::int between 839 and 841 from purchase_orders where id="+lit(created))==="t","checkout expiry matches Original 840 seconds");
ck18(sql("select count(*) from scheduled_jobs where entity_id="+lit(created)+" and job_type='PURCHASE_ORDER_EXPIRE'")==="1","actual expiry triggers queue new order");
sql("update system_settings set value=jsonb_set(value,'{enabled}','false') where key='bot.order_expiry'");
ck18(json(create(uid(24),990000000000024)).decision==="CONFIG_HOLD","disabled expiry config fails closed");
sql("update system_settings set value=jsonb_set(value,'{enabled}','true') where key='bot.order_expiry'");
const actor="00000000-0000-4000-8000-000000000099";
const admin=(i,p,d,amount=null,reference=null,reason=null,who=actor)=>"set fixture.actor="+lit(who)+";select public.bp_review_proof_candidate("+[oid(i),p,d,amount,reference,reason].map(lit).join(",")+")";
const proof18=row(18).latest_payment_proof_id;
ck18(json(admin(18,proof18,"REJECT",null,null,"Bukti fixture belum cocok")).decision==="REJECTED"&&row(18).status==="PENDING_PAYMENT","admin rejection atomically reopens payment");
ck18(sql("select round(extract(epoch from expires_at-clock_timestamp()))::int between 830 and 840 from purchase_orders where id="+lit(oid(18)))==="t"&&sql("select count(*) from scheduled_jobs where entity_id="+lit(proof18)+" and job_type='PAYMENT_PROOF_REJECT_NOTIFY'")==="1","rejection renews expiry and queues one notice");
ck18(json(admin(18,proof18,"REJECT",null,null,"Bukti fixture belum cocok")).decision==="REVIEW_HOLD","duplicate rejection denied");
await w.processPaymentProofRejection({entity_id:proof18});
ck18(sql("select review_notice_status from payment_proofs where id="+lit(proof18))==="SENT","actual rejection notice worker commits ACK");
let count=calls.length;try{await w.processPaymentProofRejection({entity_id:proof18});}catch{}ck18(calls.length===count,"rejection notice restart cannot replay");
const pf=json("select public.bp_submit_proof_candidate("+[uid(20),oid(20),200,"fixture-file",oid(20)+"/00000000-0000-4000-8000-000000000099.png","image/png",256].map(lit).join(",")+")");
ck18(pf.decision==="PROOF_PENDING"&&json(admin(20,pf.proof_id,"APPROVE",1,"FIXTURE-BANK-20")).decision==="MANUAL_REVIEW_HOLD","ACC wrong verified amount held");
ck18(json(admin(20,pf.proof_id,"APPROVE",100000,"FIXTURE-BANK-20")).decision==="SETTLED"&&row(20).status==="PAID","admin ACC uses candidate manual settlement");
await w.processPurchaseAccess({entity_id:oid(20)});ck18(row(20).access_delivery_status==="SENT","ACC to paid-access worker mock end-to-end");
const renew="select public.bp_reserve_renewal("+[oid(5),uid(5),990000000000005,"fixture-renewal-concurrent"].map(lit).join(",")+")";
const oldCount=Number(sql("select count(*) from member_library_links where order_id="+lit(oid(5))));
const races=await Promise.all(Array.from({length:12},()=>asyncSql(renew).then(JSON.parse)));
ck18(races.filter(x=>x.decision==="RESERVED").length===1&&races.filter(x=>x.token).length===1,"12 concurrent renewal requests issue one token");
const won=races.find(x=>x.decision==="RESERVED");
ck18(sql("select count(*) from public.member_library_read("+lit(won.token)+")")==="365"&&Number(sql("select count(*) from member_library_links where order_id="+lit(oid(5))))===oldCount+1,"renewal valid and prior links retained");
ck18(json("select public.bp_finish_delivery_request("+[oid(5),won.reservation,"AMBIGUOUS",null].map(lit).join(",")+")").decision==="HOLD"&&json(renew).decision==="DUPLICATE_HOLD","renewal ambiguity and replay held");
await w.processLibraryRenewal(oid(13),uid(13),990000000000013,"fixture-renewal-worker-13",token);
ck18(sql("select state from private.bp_delivery_requests where request_key='renewal-fixture-renewal-worker-13'")==="DONE","actual renewal worker reserve send and finish");
count=calls.length;try{await w.processLibraryRenewal(oid(13),uid(13),990000000000013,"fixture-renewal-worker-13",token);}catch{}ck18(calls.length===count,"renewal worker replay no second send");
await w.processPurchaseOrderExpiry({entity_id:oid(13),payload:{expiry_revision:row(13).expiry_revision||1}});
ck18(calls.length===count&&row(13).status==="PAID","actual expiry worker does not expire paid order");

const checkpoints=[
 [w.processBroadcastRecipient,"fixture-broadcast-done","fixture-broadcast-restart","BROADCAST_RESTART_HOLD"],
 [w.processFollowUpStep,"fixture-followup-done","fixture-followup-restart","FOLLOW_UP_RESTART_HOLD"],
 [w.processChannelPost,"fixture-post-done","fixture-post-restart","CHANNEL_POST_REQUIRES_REVIEW"],
 [w.processCommentClaimExpiry,"fixture-claim-done","fixture-claim-restart","COMMENT_CLAIM_EXPIRY_REQUIRES_REVIEW"],
 [w.processCustomerOrderStatusNotification,"fixture-customer-done","fixture-customer-restart","CUSTOMER_ORDER_NOTIFICATION_REQUIRES_REVIEW"],
 [w.processAdminNotification,"fixture-admin-done","fixture-admin-restart","ADMIN_NOTIFICATION_REQUIRES_REVIEW"]
];
for(const [fn,done,stuck,expected] of checkpoints){const n=calls.length;await fn({entity_id:done});let hold=false;try{await fn({entity_id:stuck});}catch(e){hold=e.message===expected;}ck18(hold&&calls.length===n,"terminal and ambiguous restart no egress "+done);}
const noConsent=calls.length;await w.processBroadcastRecipient({entity_id:"fixture-broadcast-no-consent"});ck18(calls.length===noConsent&&extraRows.broadcast_recipients[2].status==="SKIPPED_OPTED_OUT","missing consent skips broadcast without egress");

console.log("BP_FUNCTIONAL_CLOSURE_PASS "+JSON.stringify({renewal:true,admin_rpc:true,expiry_seconds:840,actual_sent:0,actual_payments:0,live_locked:true}));

failNext=true;try{await w.ensureBuatQrisTransaction(row(19),{buatqris_enabled:true});}catch{}ck(row(19).gateway_transaction_id===null&&sql("select state from private.bp_checkout_access_operations where order_id="+lit(oid(19)))==="HOLD","actual QRIS ambiguous outcome quarantined");
const before=calls.length;try{await w.ensureBuatQrisTransaction(row(19),{buatqris_enabled:true});}catch{}ck(calls.length===before,"worker retry cannot recreate ambiguous QRIS");
ck((await control("inspect")).state.phase==="HOLD","shared fence remains HOLD after ambiguous provider outcome");
try{await w.telegramCall(token,"sendMessage",{chat_id:990000000000017,text:"fixture"});}catch{}ck(calls.length===before,"actual worker egress denied while fence HOLD");
if(!imagePassed)throw Error("QRIS_IMAGE_FIXTURE_HOLD");
console.log("BP_EGRESS_INTEGRATION_PASS "+JSON.stringify({explicit_sites:sites,actual_worker_functions:true,original_full_backend:false,actual_sent:0,actual_payments:0,live_locked:true}));
