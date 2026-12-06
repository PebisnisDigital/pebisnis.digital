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
  if(body.action==="office_report"){
   if(Deno.env.get("PD_OFFICE_RUNTIME")!=="true")return out({error:"OFFICE_NOT_ENABLED"},503);
   const days=body.days===7?7:body.days===30?30:1;
   const day=new Intl.DateTimeFormat("en-CA",{timeZone:"Asia/Jakarta",year:"numeric",month:"2-digit",day:"2-digit"}).format(new Date());
   const start=Date.parse(day+"T00:00:00+07:00");
   if(!Number.isFinite(start))return out({error:"DATE_UNAVAILABLE"},503);
   const r=await db.rpc("pd_office_report",{p_actor:auth.user.id,p_workspace:id,p_from:new Date(start-(days-1)*86400000).toISOString(),p_to:new Date(start+86400000).toISOString()});
   return r.error?out({error:"OFFICE_REPORT_FAILED"},503):out({days,...r.data});
  }
  if(body.action==="closing_overview"){
   if(Deno.env.get("PD_CLOSING_RUNTIME")!=="true")return out({error:"CLOSING_NOT_ENABLED"},503);
   const days=body.days===7?7:body.days===30?30:1;
   const today=new Date().toLocaleDateString("en-CA",{timeZone:"Asia/Jakarta"});
   const start=Date.parse(today+"T00:00:00+07:00");
   if(!Number.isFinite(start))return out({error:"DATE_UNAVAILABLE"},503);
   const from=new Date(start-(days-1)*86400000).toISOString(),to=new Date(start+86400000).toISOString();
   const r=await db.rpc("pd_closing_overview",{p_workspace:id,p_from:from,p_to:to});
   return r.error?out({error:"CLOSING_DATA_UNAVAILABLE"},503):out({days,from,to,...r.data});
  }
  if(typeof body.action==="string"&&body.action.startsWith("growth_")){
   if(Deno.env.get("PD_GROWTH_RUNTIME")!=="true")return out({error:"GROWTH_NOT_ENABLED"},503);
   const day=new Intl.DateTimeFormat("en-CA",{timeZone:"Asia/Jakarta",year:"numeric",month:"2-digit",day:"2-digit"}).format(new Date());
   if(body.action==="growth_overview"){
    const [s,t,c,joins,referrals,campaignJoins,orders]=await Promise.all([
      db.from("pd_growth_settings").select("*").eq("workspace_id",id).single(),
      db.from("pd_growth_task").select("id,business_day,agent,brief,status,result,leased_at").eq("workspace_id",id).eq("business_day",day).order("created_at",{ascending:true}),
      db.from("pd_growth_campaign").select("id,code,title,channel,active").eq("workspace_id",id).order("created_at",{ascending:false}).limit(50),
      db.from("pd_membership").select("user_id",{count:"exact",head:true}).eq("workspace_id",id).gte("created_at",day+"T00:00:00+07:00").lt("created_at",new Date(Date.parse(day+"T00:00:00+07:00")+86400000).toISOString()),
      db.from("pd_referral").select("referred_user_id",{count:"exact",head:true}).eq("workspace_id",id).gte("created_at",day+"T00:00:00+07:00").lt("created_at",new Date(Date.parse(day+"T00:00:00+07:00")+86400000).toISOString()),
      db.from("pd_growth_attribution").select("user_id",{count:"exact",head:true}).eq("workspace_id",id).gte("created_at",day+"T00:00:00+07:00").lt("created_at",new Date(Date.parse(day+"T00:00:00+07:00")+86400000).toISOString()),
      db.from("pd_pro_order").select("order_id",{count:"exact",head:true}).eq("workspace_id",id).eq("outcome","ACTIVATED").is("refunded_at",null).gte("settled_at",day+"T00:00:00+07:00").lt("settled_at",new Date(Date.parse(day+"T00:00:00+07:00")+86400000).toISOString())
    ]);
    if([s,t,c,joins,referrals,campaignJoins,orders].some(r=>r.error))return out({error:"GROWTH_DATA_UNAVAILABLE"},503);
    return out({day,settings:s.data,tasks:t.data,campaigns:c.data,counts:{registrations:joins.count,affiliate:referrals.count,campaign:campaignJoins.count,upgrades:orders.count}});
   }
   if(body.action==="growth_plan"){
    const r=await db.rpc("pd_growth_plan",{p_actor:auth.user.id,p_workspace:id,p_day:day});
    return r.error?out({error:"PLAN_FAILED"},409):out({created:r.data});
   }
   if(body.action==="growth_review"){
    if(typeof body.task_id!=="string"||!/^[0-9a-f-]{36}$/i.test(body.task_id)||typeof body.approve!=="boolean")return out({error:"INVALID_REVIEW"},400);
    const r=await db.rpc("pd_growth_review",{p_actor:auth.user.id,p_workspace:id,p_task:body.task_id,p_approve:body.approve});
    return r.error||!r.data?out({error:"REVIEW_FAILED"},409):out({ok:true});
   }
   if(body.action==="growth_settings"){
    const j=body.daily_join_target,p=body.daily_pro_target;
    if(!Number.isSafeInteger(j)||!Number.isSafeInteger(p)||j<0||j>10000||p<0||p>10000)return out({error:"INVALID_TARGET"},400);
    const r=await db.from("pd_growth_settings").update({daily_join_target:j,daily_pro_target:p}).eq("workspace_id",id);
    return r.error?out({error:"TARGET_FAILED"},409):out({ok:true});
   }
   if(body.action==="growth_campaign"){
    const title=typeof body.title==="string"?body.title.trim().slice(0,200):"";
    if(!title||!["THREADS","INSTAGRAM","FACEBOOK","TIKTOK","WEB","TELEGRAM","OTHER"].includes(body.channel))return out({error:"INVALID_CAMPAIGN"},400);
    const r=await db.from("pd_growth_campaign").insert({workspace_id:id,title,channel:body.channel,active:true}).select("code").single();
    return r.error?out({error:"CAMPAIGN_FAILED"},409):out({code:r.data.code});
   }
   return out({error:"INVALID_GROWTH_ACTION"},400);
  }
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
