import {createServer} from "node:http";
import {createHmac,randomBytes} from "node:crypto";
import {execFileSync,spawn} from "node:child_process";
import {stagingClient,originalFixtureEgress,fencedFetch} from "./original-sender-fence.mjs";
const root=process.env.BP_NET_ROOT, master=process.env.BP_NET_MASTER, httpKey=process.env.BP_NET_HTTP_KEY;
if(process.env.BP_NETWORK_FIXTURE_ONLY!=="1"||!/^\/tmp\/bp-netstage-[a-f0-9]{24}$/.test(root)||! /^[a-f0-9]{64}$/.test(master)||process.env.APP_KEY||process.env.DB_PASSWORD)throw Error("ENV");
const key=a=>createHmac("sha256",master).update("BP_SHARED_FENCE_STAGING_V1|"+a).digest("hex");
const sign=(a,b)=>createHmac("sha256",key(a)).update(b).digest("hex");
const env={PATH:process.env.PATH,BP_NETWORK_FIXTURE_ONLY:"1",BP_NET_ROOT:root};
const reply=(res,v,status=200)=>{res.writeHead(status,{"Content-Type":"application/json","Cache-Control":"no-store"});res.end(JSON.stringify(v));};
const held=result=>({mode:"STAGING_ONLY",result,actual_sent:0,actual_payments:0});
async function read(req){let s="";for await(const c of req){s+=c;if(s.length>4096)throw Error("CAP");}return s;}
const listen=async server=>{await new Promise((resolve,reject)=>{server.once("error",reject);server.listen(0,"127.0.0.1",resolve)});return server.address().port;};
const close=server=>new Promise(resolve=>server.close(resolve));
const php=(script,input,extra={},args=[])=>JSON.parse(execFileSync("php",["/opt/pebisnis-business/"+script,...args],{input:JSON.stringify(input),encoding:"utf8",timeout:5000,env:{...env,...extra}}));
const fence=createServer(async(req,res)=>{try{if(req.method!=="POST"||req.url!=="/fence")return reply(res,held("DENIED"),404);const body=await read(req);const signature=req.headers["x-fence-signature"]||"";const r=php("network-fence-rpc.php",{body,signature},{BP_NET_MASTER:master});reply(res,r);}catch{reply(res,held("FENCE_HOLD"),503);}});
let fencePort=await listen(fence);
const call=async(port,path,body,headers={})=>{const r=await fetch("http://127.0.0.1:"+port+path,{method:"POST",headers:{"Content-Type":"application/json",...headers},body,redirect:"error",signal:AbortSignal.timeout(3500)});return {status:r.status,...await r.json()};};
const rpc=(body,sig)=>call(fencePort,"/fence",body,{"X-Fence-Signature":sig});
const client=a=>stagingClient(a,b=>sign(a,b),rpc,()=>randomBytes(16).toString("hex"));
const orig=client("ORIGINAL"),ctrl=client("CONTROL");
const original=createServer(async(req,res)=>{try{
 if(req.method!=="POST"||req.url!=="/egress"||req.headers["x-fixture-key"]!==httpKey)return reply(res,held("DENIED"),403);
 const x=JSON.parse(await read(req)),{job,epoch,operation}=x;if(!/^fixture-[A-Za-z0-9_-]{1,64}$/.test(job)||!Number.isSafeInteger(epoch)||!["TELEGRAM_SEND_MESSAGE","TELEGRAM_SEND_PHOTO","TELEGRAM_DELETE","QRIS_CREATE"].includes(operation))return reply(res,held("SCOPE_DENIED"),400);
 const p=await orig("permit",{job,epoch,operation});if(p.result!=="PERMITTED_MOCK")return reply(res,p);
 const outcome=x.outcome==="AMBIGUOUS"?"AMBIGUOUS":"ACK";
 const local=php("network-actor-store.php",{job,epoch,operation,result:outcome},{},["ORIGINAL"]);if(!local.inserted)throw Error("DUPLICATE");
 reply(res,await orig("complete",{job,epoch,operation,outcome}));
 }catch{reply(res,held("FENCE_OR_RUNTIME_HOLD"),503);}});
const origPort=await listen(original);
const reserve=createServer();const v3Port=await listen(reserve);await close(reserve);
let v3=spawn("php",["-S","127.0.0.1:"+v3Port,"/opt/pebisnis-business/network-v3-router.php"],{env:{...env,BP_NET_HTTP_KEY:httpKey,BP_NET_FENCE_PORT:String(fencePort),BP_NET_ACTOR_KEY:key("V3")},stdio:"ignore"});
const send=(port,epoch,job,operation="TELEGRAM_SEND_MESSAGE",extra={})=>call(port,"/egress",JSON.stringify({epoch,job,operation,...extra}),{"X-Fixture-Key":httpKey});
const ck=(x,s)=>{if(!x)throw Error(s);console.log("PASS 24B8A13 "+s);};
const proof=Object.fromEntries(["sender_stopped","all_egress_fenced","queues_reconciled","webhook_owner_verified","backup_verified","access_parity","operator_approved"].map(x=>[x,true]));
try{
 for(let i=0;i<40;i++){try{await call(v3Port,"/egress","{}",{});break}catch{await new Promise(r=>setTimeout(r,100));}}
 ck((await call(v3Port,"/egress","{}",{})).status===403,"private V3 HTTP auth");
 ck((await call(origPort,"/egress","{}",{})).status===403,"private Original HTTP auth");
 ck((await rpc("{}", "0".repeat(64))).result==="AUTH_DENIED","fence rejects invalid signature");
 const first=await Promise.all([send(origPort,1,"fixture-first"),send(v3Port,1,"fixture-v3-early")]);ck(first[0].result==="COMPLETED_MOCK"&&first[1].result==="FENCE_DENIED","concurrent HTTP callers single owner");
 ck((await send(origPort,1,"fixture-first")).result==="DUPLICATE_JOB","duplicate over HTTP denied");
 ck((await orig("permit",{epoch:1,job:"fixture-inflight",operation:"TELEGRAM_DELETE"})).result==="PERMITTED_MOCK","inflight persisted");
 ck((await ctrl("drain",{from:"ORIGINAL",epoch:1})).result==="DRAINING"&&(await send(origPort,1,"fixture-during-drain")).result==="FENCE_DENIED","drain blocks new HTTP egress");
 ck((await ctrl("transfer",{from:"ORIGINAL",to:"V3",epoch:1,proof})).result==="FENCE_DENIED","handover blocked by inflight");
 ck((await orig("complete",{epoch:1,job:"fixture-inflight",operation:"TELEGRAM_DELETE",outcome:"ACK"})).result==="COMPLETED_MOCK","inflight completion");
 ck((await ctrl("transfer",{from:"ORIGINAL",to:"V3",epoch:1,proof})).result==="TRANSFERRED_MOCK","handover across HTTP");
 ck((await send(origPort,1,"fixture-stale")).result==="FENCE_DENIED"&&(await send(v3Port,2,"fixture-v3-paid","QRIS_CREATE")).result==="COMPLETED_MOCK","V3 mock QRIS and stale Original rejection");
 ck((await ctrl("drain",{from:"V3",epoch:2})).result==="DRAINING"&&(await ctrl("transfer",{from:"V3",to:"ORIGINAL",epoch:2,proof})).result==="TRANSFERRED_MOCK","rollback over HTTP");
 ck((await send(v3Port,2,"fixture-stale-v3")).result==="FENCE_DENIED"&&(await send(origPort,3,"fixture-ambiguous","TELEGRAM_SEND_PHOTO",{outcome:"AMBIGUOUS"})).result==="COMPLETED_MOCK","ambiguity recorded");
 ck((await ctrl("inspect")).state.phase==="HOLD"&&(await send(origPort,3,"fixture-after-hold")).result==="FENCE_DENIED","emergency hold across processes");
 ck(php("network-actor-store.php",{action:"count"},{},["ORIGINAL"]).count===2&&php("network-actor-store.php",{action:"count"},{},["V3"]).count===1,"separate persistent synthetic actor databases");
 await close(fence);ck((await send(v3Port,3,"fixture-unavailable")).result==="FENCE_OR_RUNTIME_HOLD","fence network outage fails closed");
 fencePort=await listen(fence);ck((await ctrl("inspect")).state.phase==="HOLD","fence HTTP restart retains hold");
 console.log("BP_NETWORK_STAGING_PASS "+JSON.stringify({http_processes:3,actor_databases:2,fence_database:1,actual_sent:0,actual_payments:0,loopback_only:true}));
}finally{v3.kill();await close(original);if(fence.listening)await close(fence);}
