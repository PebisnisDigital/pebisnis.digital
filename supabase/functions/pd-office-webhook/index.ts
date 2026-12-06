import {createClient} from "npm:@supabase/supabase-js@2.112.2";
const url=Deno.env.get("SUPABASE_URL")!;
const key=(()=>{try{return JSON.parse(Deno.env.get("SUPABASE_SECRET_KEYS")||"{}").default||Deno.env.get("SUPABASE_SERVICE_ROLE_KEY");}catch{return Deno.env.get("SUPABASE_SERVICE_ROLE_KEY");}})();
const db=createClient(url,key!,{auth:{persistSession:false}});
function same(a:string,b:string){const x=new TextEncoder().encode(a),y=new TextEncoder().encode(b);let d=x.length^y.length;for(let i=0;i<Math.max(x.length,y.length);i++)d|=(x[i]??0)^(y[i]??0);return d===0;}
const money=(n:unknown)=>"Rp"+Number(n??0).toLocaleString("id-ID");
const dayWib=()=>new Intl.DateTimeFormat("en-CA",{timeZone:"Asia/Jakarta",year:"numeric",month:"2-digit",day:"2-digit"}).format(new Date());
async function send(token:string,chat:string,text:string){
 const r=await fetch("https://api.telegram.org/bot"+token+"/sendMessage",{method:"POST",redirect:"error",headers:{"Content-Type":"application/json"},body:JSON.stringify({chat_id:chat,text:text.slice(0,3900)}),signal:AbortSignal.timeout(12000)});
 const j=await r.json();if(!r.ok||j.ok!==true)throw Error("TELEGRAM_SEND_FAILED");
}
Deno.serve(async req=>{
 const out=(body:unknown,status=200)=>new Response(JSON.stringify(body),{status,headers:{"Content-Type":"application/json","Cache-Control":"no-store"}});
 if(req.method!=="POST")return out({error:"METHOD_NOT_ALLOWED"},405);
 if(Deno.env.get("PD_OFFICE_RUNTIME")!=="true")return out({error:"DISABLED"},503);
 const token=Deno.env.get("PD_OFFICE_BOT_TOKEN"),secret=Deno.env.get("PD_OFFICE_WEBHOOK_SECRET"),owner=Deno.env.get("PD_OFFICE_OWNER_AUTH_ID"),chat=Deno.env.get("PD_OFFICE_OWNER_TELEGRAM_ID");
 if(!token||!secret||secret.length<32||!owner||!chat||!/^\d+$/.test(chat))return out({error:"OFFICE_NOT_CONFIGURED"},503);
 if(!same(req.headers.get("x-telegram-bot-api-secret-token")||"",secret))return out({error:"FORBIDDEN"},403);
 try{
  const raw=await req.text();if(raw.length>30000)return out({error:"TOO_LARGE"},413);
  const u=JSON.parse(raw),m=u.message;
  if(!m||m.chat?.type!=="private"||m.from?.is_bot||String(m.from?.id)!==chat||String(m.chat?.id)!==chat||!Number.isSafeInteger(u.update_id))return out({ok:true});
  const text=String(m.text??"").trim();
  const match=text.match(/^\/(start|help|laporan|tim|tugas|review|setuju|tolak|notifikasi)(?:@[A-Za-z0-9_]+)?(?:\s+(.*))?$/i);
  if(!match)return out({ok:true});
  const ws=await db.from("workspaces").select("id").eq("slug","prompt-viral").eq("status","ACTIVE").single();
  if(ws.error||!ws.data)return out({error:"WORKSPACE_UNAVAILABLE"},503);
  const w=ws.data.id;
  const access=await db.from("workspace_members").select("role").eq("workspace_id",w).eq("auth_user_id",owner).eq("role","OWNER").eq("status","ACTIVE").maybeSingle();
  if(access.error||!access.data)return out({error:"OWNER_REQUIRED"},403);
  const reservation=await db.from("pd_office_update").insert({workspace_id:w,update_id:u.update_id});
  if(reservation.error?.code==="23505")return out({ok:true});
  if(reservation.error)return out({error:"UPDATE_RESERVATION_FAILED"},503);
  const cmd=match[1].toLowerCase(),arg=(match[2]||"").trim();
  let reply="";
  if(cmd==="start"||cmd==="help")reply="PEBISNIS.DIGITAL | CEO OFFICE\n/laporan [1|7|30] — laporan penjualan\n/tim — tugas hari ini\n/tugas — buat 6 tugas harian\n/review — antrean draft\n/setuju ID atau /tolak ID — review draft\n/notifikasi — cek penjualan baru (manual).\nTidak ada transfer dana atau publikasi otomatis.";
  else if(cmd==="laporan"){
   const days=arg==="7"?7:arg==="30"?30:1;
   const day=dayWib(),start=Date.parse(day+"T00:00:00+07:00");
   const r=await db.rpc("pd_office_report",{p_actor:owner,p_workspace:w,p_from:new Date(start-(days-1)*86400000).toISOString(),p_to:new Date(start+86400000).toISOString()});
   if(r.error||!r.data)throw Error("REPORT_FAILED");
   const d=r.data,s=d.sales;
   reply=["LAPORAN CEO | "+days+" hari WIB","Member terdaftar: "+d.registrations,"Upgrade PRO: "+s.sales_count,"Nilai penjualan PRO: "+money(s.product_sales_idr),"Komisi terkait penjualan: "+money(s.accrued_commission_idr),"Selisih sebelum biaya: "+money(Number(s.product_sales_idr)-Number(s.accrued_commission_idr)),"Pencairan tercatat: "+money(d.paid_out_idr),"Refund tercatat: "+money(d.refunds_recorded_idr),"Komisi pending seluruh periode: "+money(d.pending_commission_idr),"Komisi tersedia seluruh periode: "+money(d.available_commission_idr),"Order perlu review: "+d.review_orders,"Draft menunggu review: "+d.task_review_count,...(d.sources??[]).map((x:{source:string;sales_count:number;product_sales_idr:number})=>x.source+": "+x.sales_count+" closing | "+money(x.product_sales_idr)),"Bukan saldo bank/laba bersih. Biaya gateway, AI dan pajak belum dihitung."].join("\n");
  }else if(cmd==="tim"||cmd==="review"){
   let q=db.from("pd_growth_task").select("id,agent,status,brief,result").eq("workspace_id",w);
   q=cmd==="review"?q.eq("status","REVIEW"):q.eq("business_day",dayWib());
   const r=await q.order("created_at",{ascending:false}).limit(6);
   if(r.error)throw Error("TASK_READ_FAILED");
   reply=(r.data??[]).map(t=>t.agent+" | "+t.status+"\n"+(cmd==="review"?"ID: "+t.id+"\n"+JSON.stringify(t.result??{}).slice(0,450)+"\nLihat draft lengkap di dashboard sebelum setuju.":t.brief.slice(0,180))).join("\n\n")||"Belum ada tugas.";
  }else if(cmd==="tugas"){
   const r=await db.rpc("pd_growth_plan",{p_actor:owner,p_workspace:w,p_day:dayWib()});
   if(r.error)throw Error("PLAN_FAILED");reply="Tugas baru: "+r.data+". Ketik /tim. Agent hanya membuat draft.";
  }else if(cmd==="setuju"||cmd==="tolak"){
   if(!/^[0-9a-f-]{36}$/i.test(arg))reply="Gunakan /setuju ID atau /tolak ID setelah membaca draft lengkap.";
   else {const r=await db.rpc("pd_growth_review",{p_actor:owner,p_workspace:w,p_task:arg,p_approve:cmd==="setuju"});if(r.error)throw Error("REVIEW_FAILED");reply=r.data?"Status draft diperbarui. Tidak ada publikasi otomatis.":"Draft tidak ditemukan atau sudah direview.";}
  }else if(cmd==="notifikasi"){
   const r=await db.rpc("pd_office_claim_notice",{p_actor:owner,p_workspace:w});
   if(r.error)throw Error("NOTICE_CLAIM_FAILED");
   if(!r.data)reply="Tidak ada penjualan baru yang belum diklaim dalam 24 jam.";
   else{
    let status="REVIEW";
    try{await send(token,chat,"PENJUALAN PRO TERVERIFIKASI\nNilai produk: "+money(r.data.amount_idr)+"\nKomisi: "+money(r.data.commission_idr)+"\nOrder: "+r.data.order_id);status="SENT";}catch{/* Unknown delivery is not retried automatically. */}
    const f=await db.rpc("pd_office_finish_notice",{p_workspace:w,p_order:r.data.order_id,p_lease:r.data.lease_token,p_status:status});
    return f.error||!f.data?out({error:"NOTICE_REVIEW_REQUIRED"},503):out({ok:true});
   }
  }
  await send(token,chat,reply);
  return out({ok:true});
 }catch{return out({error:"OFFICE_REQUEST_FAILED"},503);}
});
