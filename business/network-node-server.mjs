import {createServer} from "node:http";
import {createHmac,randomBytes} from "node:crypto";
import {execFileSync} from "node:child_process";
import {stagingClient} from "./original-sender-fence.mjs";
const E=process.env,role=E.BP_NET_ROLE,root=E.BP_NET_ROOT,port=Number(E.BP_NET_PORT);
if(E.BP_NETWORK_FIXTURE_ONLY!=="1"||!/^\/tmp\/bp-netstage-[a-f0-9]{24}$/.test(root)||!["FENCE","ORIGINAL"].includes(role)||!Number.isSafeInteger(port)||port<1024||port>65535||E.APP_KEY||E.DB_PASSWORD||E.SUPABASE_SERVICE_ROLE_KEY)throw Error("ENV");
if(role==="FENCE"&&(!/^[a-f0-9]{64}$/.test(E.BP_NET_MASTER)||E.BP_NET_ACTOR_KEY||E.BP_NET_HTTP_KEY))throw Error("FENCE_CREDENTIAL_SCOPE");
if(role==="ORIGINAL"&&(E.BP_NET_MASTER||!/^[a-f0-9]{64}$/.test(E.BP_NET_ACTOR_KEY)||!/^[a-f0-9]{64}$/.test(E.BP_NET_HTTP_KEY)||!Number.isSafeInteger(Number(E.BP_NET_FENCE_PORT))))throw Error("ORIGINAL_CREDENTIAL_SCOPE");
const env={PATH:E.PATH,BP_NETWORK_FIXTURE_ONLY:"1",BP_NET_ROOT:root};
const held=result=>({mode:"STAGING_ONLY",result,actual_sent:0,actual_payments:0});
const reply=(res,v,status=200)=>{res.writeHead(status,{"Content-Type":"application/json","Cache-Control":"no-store"});res.end(JSON.stringify(v));};
async function read(req){let s="";for await(const c of req){s+=c;if(s.length>4096)throw Error("CAP");}return s;}
const php=(script,input,extra={},args=[])=>JSON.parse(execFileSync("php",["/opt/pebisnis-business/"+script,...args],{input:JSON.stringify(input),encoding:"utf8",timeout:5000,env:{...env,...extra}}));
const rpc=async(body,signature)=>{const r=await fetch("http://127.0.0.1:"+Number(E.BP_NET_FENCE_PORT)+"/fence",{method:"POST",headers:{"Content-Type":"application/json","X-Fence-Signature":signature},body,redirect:"error",signal:AbortSignal.timeout(2500)});return await r.json();};
const orig=role==="ORIGINAL"?stagingClient("ORIGINAL",b=>createHmac("sha256",E.BP_NET_ACTOR_KEY).update(b).digest("hex"),rpc,()=>randomBytes(16).toString("hex")):null;
const server=createServer(async(req,res)=>{try{
 if(role==="FENCE"){
  if(req.method!=="POST"||req.url!=="/fence")return reply(res,held("DENIED"),404);
  const body=await read(req),signature=req.headers["x-fence-signature"]||"";
  return reply(res,php("network-fence-rpc.php",{body,signature},{BP_NET_MASTER:E.BP_NET_MASTER}));
 }
 if(req.method!=="POST"||req.url!=="/egress"||req.headers["x-fixture-key"]!==E.BP_NET_HTTP_KEY)return reply(res,held("DENIED"),403);
 const x=JSON.parse(await read(req)),{job,epoch,operation}=x;
 if(typeof job!=="string"||!/^fixture-[A-Za-z0-9_-]{1,64}$/.test(job)||!Number.isSafeInteger(epoch)||!["TELEGRAM_SEND_MESSAGE","TELEGRAM_SEND_PHOTO","TELEGRAM_DELETE","QRIS_CREATE"].includes(operation))return reply(res,held("SCOPE_DENIED"),400);
 const p=await orig("permit",{job,epoch,operation});if(p.result!=="PERMITTED_MOCK")return reply(res,p);
 const outcome=x.outcome==="AMBIGUOUS"?"AMBIGUOUS":"ACK";
 const local=php("network-actor-store.php",{job,epoch,operation,result:outcome},{},["ORIGINAL"]);if(!local.inserted)throw Error("DUPLICATE");
 return reply(res,await orig("complete",{job,epoch,operation,outcome}));
}catch{reply(res,held("FENCE_OR_RUNTIME_HOLD"),503);}});
server.listen(port,"127.0.0.1");
