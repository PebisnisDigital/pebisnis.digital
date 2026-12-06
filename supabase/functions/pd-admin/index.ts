import { createClient } from "npm:@supabase/supabase-js@2.112.2";
const url=Deno.env.get("SUPABASE_URL")!;
const key=(()=>{try{return JSON.parse(Deno.env.get("SUPABASE_SECRET_KEYS")||"{}").default||Deno.env.get("SUPABASE_SERVICE_ROLE_KEY");}catch{return Deno.env.get("SUPABASE_SERVICE_ROLE_KEY");}})();
const db=createClient(url,key!,{auth:{persistSession:false}});
const origins=new Set(["https://pebisnisdigital-sepia.vercel.app",...(Deno.env.get("PD_ADMIN_ORIGINS")||"").split(",").filter(Boolean)]);
Deno.serve(async req=>{
 const origin=req.headers.get("origin")||"";
 const headers={"Content-Type":"application/json","Cache-Control":"no-store","Vary":"Origin","Access-Control-Allow-Origin":origins.has(origin)?origin:"https://pebisnisdigital-sepia.vercel.app","Access-Control-Allow-Headers":"authorization, apikey, content-type, x-client-info","Access-Control-Allow-Methods":"POST, OPTIONS"};
 const out=(body:unknown,status=200)=>new Response(JSON.stringify(body),{status,headers});
 if(origin&&!origins.has(origin))return out({error:"ORIGIN_NOT_ALLOWED"},403);
 if(req.method==="OPTIONS")return new Response(null,{status:204,headers});
 if(req.method!=="POST")return out({error:"METHOD_NOT_ALLOWED"},405);
 if(Deno.env.get("PD_PRO_RUNTIME")!=="true")return out({error:"PRO_NOT_ENABLED"},503);
 try{
  const token=req.headers.get("authorization")?.match(/^Bearer (.+)$/i)?.[1];
  if(!token)return out({error:"LOGIN_REQUIRED"},401);
  const {data:auth,error:authError}=await db.auth.getUser(token);
  if(authError||!auth.user)return out({error:"LOGIN_REQUIRED"},401);
  const ws=await db.from("workspaces").select("id").eq("slug","prompt-viral").eq("status","ACTIVE").single();
  if(ws.error||!ws.data)return out({error:"WORKSPACE_UNAVAILABLE"},503);
  const id=ws.data.id;
  const owner=await db.from("workspace_members").select("role").eq("workspace_id",id).eq("auth_user_id",auth.user.id).eq("role","OWNER").eq("status","ACTIVE").maybeSingle();
  if(owner.error||!owner.data)return out({error:"OWNER_REQUIRED"},403);
  const raw=await req.text();if(raw.length>8000)return out({error:"BAD_REQUEST"},400);
  const body=JSON.parse(raw);
  if(body.action==="overview"){
   const [s,free,pro,referrals,comm,payout,orders]=await Promise.all([
    db.from("pd_pro_settings").select("price_idr,free_rate,pro_rate,mentor_days,payout_hold_days,enabled").eq("workspace_id",id).single(),
    db.from("pd_membership").select("user_id",{count:"exact",head:true}).eq("workspace_id",id).eq("tier","FREE"),
    db.from("pd_membership").select("user_id",{count:"exact",head:true}).eq("workspace_id",id).eq("tier","PRO"),
    db.from("pd_referral").select("referred_user_id",{count:"exact",head:true}).eq("workspace_id",id),
    db.from("pd_commission").select("order_id,affiliate_id,rate,commission_idr,status,recorded_at").eq("workspace_id",id).order("recorded_at",{ascending:false}).limit(100),
    db.from("pd_payout").select("order_id,status,amount_idr,requested_at,transfer_reference").eq("workspace_id",id).order("requested_at",{ascending:false}).limit(100),
    db.from("pd_pro_order").select("order_id,expected_price_idr,outcome,settled_at,refunded_at").eq("workspace_id",id).order("created_at",{ascending:false}).limit(100)
   ]);
   if([s,free,pro,referrals,comm,payout,orders].some(r=>r.error))return out({error:"DATA_UNAVAILABLE"},503);
   return out({settings:s.data,counts:{free:free.count,pro:pro.count,referrals:referrals.count},commissions:comm.data,payouts:payout.data,orders:orders.data});
  }
  if(body.action==="settings"){
   const price=body.price_idr,free=body.free_rate,pro=body.pro_rate,days=body.mentor_days,hold=body.payout_hold_days;
   if(![price,free,pro,days,hold].every(Number.isSafeInteger)||price<1000||price>100000000||free<0||pro>100||free>pro||days<1||days>365||hold<1||hold>90)return out({error:"INVALID_SETTINGS"},400);
   // Checkout activation is deliberately not exposed until end-to-end rollout approval.
   const r=await db.rpc("pd_owner_settings",{p_actor:auth.user.id,p_workspace:id,p_price:price,p_free:free,p_pro:pro,p_mentor:days,p_hold:hold});
   return r.error?out({error:"SETTINGS_FAILED"},409):out({ok:true});
  }
  if(["RELEASE","APPROVE","RECORD_PAID","REJECT","REFUND_REVIEW"].includes(body.action)){
   if(typeof body.order_id!=="string"||!/^[0-9a-f-]{36}$/i.test(body.order_id))return out({error:"INVALID_ORDER"},400);
   const ref=typeof body.reference==="string"?body.reference.trim().slice(0,200):null;
   const r=await db.rpc("pd_owner_action",{p_actor:auth.user.id,p_workspace:id,p_action:body.action,p_order:body.order_id,p_ref:ref});
   return r.error?out({error:"ACTION_REJECTED",detail:r.error.message?.slice(0,100)},409):out({ok:true});
  }
  return out({error:"INVALID_ACTION"},400);
 }catch{return out({error:"REQUEST_FAILED"},503);}
});
