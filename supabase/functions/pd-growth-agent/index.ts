import {createClient} from "npm:@supabase/supabase-js@2.112.2";
const url=Deno.env.get("SUPABASE_URL")!;
const key=(()=>{try{return JSON.parse(Deno.env.get("SUPABASE_SECRET_KEYS")||"{}").default||Deno.env.get("SUPABASE_SERVICE_ROLE_KEY");}catch{return Deno.env.get("SUPABASE_SERVICE_ROLE_KEY");}})();
const db=createClient(url,key!,{auth:{persistSession:false}});
const roles=["MANAGER","HUNTER","MARKETER","EDUCATOR","CLOSER","AFFILIATE"];
function same(a:string,b:string){const x=new TextEncoder().encode(a),y=new TextEncoder().encode(b);let d=x.length^y.length;for(let i=0;i<Math.max(x.length,y.length);i++)d|=(x[i]??0)^(y[i]??0);return d===0;}
Deno.serve(async req=>{
 const out=(body:unknown,status=200)=>new Response(JSON.stringify(body),{status,headers:{"Content-Type":"application/json","Cache-Control":"no-store"}});
 if(req.method!=="POST")return out({error:"METHOD_NOT_ALLOWED"},405);
 if(Deno.env.get("PD_GROWTH_RUNTIME")!=="true")return out({error:"DISABLED"},503);
 try{
  const role=req.headers.get("x-pd-agent")||"";
  if(!roles.includes(role))return out({error:"INVALID_ROLE"},403);
  const secret=Deno.env.get("PD_GROWTH_TOKEN_"+role);
  if(!secret||secret.length<32||!same(req.headers.get("authorization")||"","Bearer "+secret))return out({error:"FORBIDDEN"},403);
  const raw=await req.text();if(raw.length>35000)return out({error:"TOO_LARGE"},413);
  const body=JSON.parse(raw);
  const ws=await db.from("workspaces").select("id").eq("slug","prompt-viral").eq("status","ACTIVE").single();
  if(ws.error||!ws.data)return out({error:"WORKSPACE_UNAVAILABLE"},503);
  const p_workspace=ws.data.id,p_agent=role;
  if(body.action==="claim"){
   const r=await db.rpc("pd_growth_claim",{p_workspace,p_agent});
   return r.error?out({error:"CLAIM_FAILED"},503):out({task:r.data});
  }
  if(body.action==="complete"){
   const valid=(s:unknown)=>typeof s==="string"&&/^[0-9a-f-]{36}$/i.test(s);
   if(!valid(body.id)||!valid(body.lease_token)||!body.result||typeof body.result!=="object"||Array.isArray(body.result))return out({error:"INVALID_RESULT"},400);
   const r=await db.rpc("pd_growth_complete",{p_workspace,p_agent,p_task:body.id,p_lease:body.lease_token,p_result:body.result,p_failed:body.failed===true});
   return r.error?out({error:"COMPLETE_FAILED"},503):r.data?out({ok:true}):out({error:"LEASE_MISMATCH"},409);
  }
  return out({error:"INVALID_ACTION"},400);
 }catch{return out({error:"REQUEST_FAILED"},503);}
});
