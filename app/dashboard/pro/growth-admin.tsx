"use client";
import {useCallback,useEffect,useState} from "react";
import type {SupabasePublicConfig} from "../../lib/config";
import {getSupabase} from "../../lib/supabase";
import styles from "./pro.module.css";
type Task={id:string;agent:string;brief:string;status:string;result:unknown};
type Campaign={id:string;title:string;channel:string;code:string;active:boolean};
type Growth={day:string;settings:{enabled:boolean;daily_join_target:number;daily_pro_target:number};counts:{registrations:number;affiliate:number;campaign:number;upgrades:number};tasks:Task[];campaigns:Campaign[]};
export default function GrowthAdmin({config}:{config:SupabasePublicConfig}){
 const [data,setData]=useState<Growth|null>(null),[busy,setBusy]=useState(false),[message,setMessage]=useState(""),[join,setJoin]=useState(100),[pro,setPro]=useState(5),[title,setTitle]=useState(""),[channel,setChannel]=useState("THREADS");
 const call=useCallback(async(payload:Record<string,unknown>)=>{
  const {data:session}=await getSupabase(config).auth.getSession();
  if(!session.session)throw Error("Login OWNER diperlukan.");
  const res=await fetch(config.url+"/functions/v1/pd-admin",{method:"POST",headers:{"Content-Type":"application/json",Authorization:"Bearer "+session.session.access_token,apikey:config.publishableKey},body:JSON.stringify(payload),cache:"no-store"});
  const result=await res.json();if(!res.ok)throw Error(result.error||"Permintaan gagal");return result;
 },[config]);
 const load=useCallback(async()=>{try{const r=await call({action:"growth_overview"}) as Growth;setData(r);setJoin(r.settings.daily_join_target);setPro(r.settings.daily_pro_target);}catch(e){setMessage(e instanceof Error?e.message:"Gagal memuat");}},[call]);
 useEffect(()=>{void load();},[load]);
 async function submit(payload:Record<string,unknown>){setBusy(true);setMessage("");try{await call(payload);await load();setMessage("Tersimpan.");}catch(e){setMessage(e instanceof Error?e.message:"Gagal");}finally{setBusy(false);}}
 return <main className={styles.shell}><header className={styles.header}><div><a href="/dashboard/pro">← Admin PRO</a><h1>GROWTH COMMAND CENTER</h1><p>Target, tugas agent, kampanye dan persetujuan.</p></div><button disabled={busy} onClick={load}>Muat ulang</button></header>
 {message&&<p role="status" className={styles.notice}>{message}</p>}
 {!data?<section className={styles.panel}>Data belum tersedia. Growth Runtime harus dikonfigurasi di staging. <a href="/login">Login</a></section>:<>
 <section className={styles.panel}><h2>Target hari ini — {data.day} WIB</h2><p>Worker: {data.settings.enabled?"Aktif":"Nonaktif"}. Target bukan hasil aktual.</p><div className={styles.fields}><label>Target pendaftaran<input type="number" min={0} max={10000} value={join} onChange={e=>setJoin(Number(e.target.value))}/></label><label>Target upgrade<input type="number" min={0} max={10000} value={pro} onChange={e=>setPro(Number(e.target.value))}/></label></div><button disabled={busy} onClick={()=>submit({action:"growth_settings",daily_join_target:join,daily_pro_target:pro})}>Simpan target</button><button disabled={busy} onClick={()=>submit({action:"growth_plan"})}>Buat tugas harian</button></section>
 <div className={styles.stats}>{[["Pendaftaran",data.counts.registrations],["Dari affiliate",data.counts.affiliate],["Dari kampanye",data.counts.campaign],["Upgrade PRO",data.counts.upgrades]].map(([n,v])=><section key={n} className={styles.panel}><small>{n}</small><h2>{v}</h2></section>)}</div>
 <section className={styles.panel}><h2>Tugas agent</h2><p>Persetujuan berarti draft disetujui, bukan publikasi otomatis.</p>{data.tasks.map(t=><article key={t.id} className={styles.panel}><strong>{t.agent} · {t.status}</strong><p>{t.brief}</p>{t.result!=null&&<pre style={{whiteSpace:"pre-wrap",overflowWrap:"anywhere"}}>{JSON.stringify(t.result,null,2)}</pre>}{t.status==="REVIEW"&&<><button disabled={busy} onClick={()=>submit({action:"growth_review",task_id:t.id,approve:true})}>Setujui draft</button><button disabled={busy} onClick={()=>submit({action:"growth_review",task_id:t.id,approve:false})}>Tolak draft</button></>}</article>)}{!data.tasks.length&&<p>Belum ada tugas hari ini.</p>}</section>
 <section className={styles.panel}><h2>Kampanye</h2><div className={styles.fields}><label>Nama<input value={title} maxLength={200} onChange={e=>setTitle(e.target.value)}/></label><label>Channel<select value={channel} onChange={e=>setChannel(e.target.value)}>{["THREADS","INSTAGRAM","FACEBOOK","TIKTOK","WEB","TELEGRAM","OTHER"].map(c=><option key={c}>{c}</option>)}</select></label></div><button disabled={busy||!title.trim()} onClick={()=>submit({action:"growth_campaign",title,channel})}>Buat kode kampanye</button>{data.campaigns.map(c=><article key={c.id} className={styles.panel}><strong>{c.title} · {c.channel}</strong><p>Parameter Telegram: <code>camp_{c.code}</code></p><small>{c.active?"Aktif":"Nonaktif"}</small></article>)}</section>
 </>}</main>;
}
