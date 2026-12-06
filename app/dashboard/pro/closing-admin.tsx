"use client";
import {useCallback,useEffect,useState} from "react";
import type {SupabasePublicConfig} from "../../lib/config";
import {getSupabase} from "../../lib/supabase";
import styles from "./pro.module.css";
type Report={cohort:{registered:number;interested:number;opted_in:number;checkout:number;converted:number};sources:{source:string;registered:number;converted:number}[]};
const percent=(n:number,d:number)=>d?((n/d)*100).toFixed(1)+"%":"—";
export default function ClosingAdmin({config}:{config:SupabasePublicConfig}){
 const [days,setDays]=useState(7),[report,setReport]=useState<Report|null>(null),[message,setMessage]=useState("");
 const load=useCallback(async()=>{
  setReport(null);setMessage("");
  try{
   const {data}=await getSupabase(config).auth.getSession();if(!data.session)throw Error("Login OWNER diperlukan.");
   const r=await fetch(config.url+"/functions/v1/pd-admin",{method:"POST",headers:{"Content-Type":"application/json",Authorization:"Bearer "+data.session.access_token,apikey:config.publishableKey},body:JSON.stringify({action:"closing_overview",days}),cache:"no-store"});
   const result=await r.json();if(!r.ok)throw Error(result.error||"Data belum tersedia");setReport(result);
  }catch(e){setMessage(e instanceof Error?e.message:"Gagal memuat");}
 },[config,days]);
 useEffect(()=>{void load();},[load]);
 return <main className={styles.shell}><header className={styles.header}><div><a href="/dashboard/pro">← Admin PRO</a><h1>CLOSING ENGINE</h1><p>Konversi kelompok member berdasarkan waktu pendaftaran.</p></div><button onClick={load}>Muat ulang</button></header>
 <section className={styles.panel}><label>Periode pendaftaran <select value={days} onChange={e=>setDays(Number(e.target.value))}><option value={1}>Hari ini</option><option value={7}>7 hari</option><option value={30}>30 hari</option></select></label></section>
 {message&&<p role="status" className={styles.notice}>{message}</p>}
 {report&&<><div className={styles.stats}>{[["Terdaftar",report.cohort.registered],["Tanya PRO",report.cohort.interested],["Izin pengingat",report.cohort.opted_in],["Checkout",report.cohort.checkout],["PRO terverifikasi",report.cohort.converted]].map(([n,v])=><section key={n} className={styles.panel}><small>{n}</small><h2>{v}</h2></section>)}</div>
 <section className={styles.panel}><h2>Conversion rate {percent(report.cohort.converted,report.cohort.registered)}</h2><p>Jumlah upgrade terverifikasi tanpa refund dibagi jumlah akun yang terdaftar dalam periode. Tahapan adalah indikator independen; tidak semua pengguna melewati semua tahapan.</p><div className={styles.scroll}><table><thead><tr><th>Sumber</th><th>Terdaftar</th><th>PRO</th><th>Konversi</th></tr></thead><tbody>{report.sources.map(s=><tr key={s.source}><td>{s.source}</td><td>{s.registered}</td><td>{s.converted}</td><td>{percent(s.converted,s.registered)}</td></tr>)}</tbody></table></div></section></>}
 </main>;
}
