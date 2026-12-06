"use client";
import {useCallback,useEffect,useState} from "react";
import type {SupabasePublicConfig} from "../../lib/config";
import {getSupabase} from "../../lib/supabase";
import styles from "./pro.module.css";
type Report={sales:{sales_count:number;product_sales_idr:number;accrued_commission_idr:number};sources:{source:string;sales_count:number;product_sales_idr:number}[];registrations:number;paid_out_idr:number;pending_commission_idr:number;available_commission_idr:number;refunds_recorded_idr:number;review_orders:number;task_review_count:number};
const money=(n:number)=>"Rp"+Number(n).toLocaleString("id-ID");
export default function OfficeAdmin({config}:{config:SupabasePublicConfig}){
 const [days,setDays]=useState(1),[data,setData]=useState<Report|null>(null),[msg,setMsg]=useState("");
 const load=useCallback(async()=>{
  setData(null);setMsg("");
  try{const {data:s}=await getSupabase(config).auth.getSession();if(!s.session)throw Error("Login OWNER diperlukan.");
   const r=await fetch(config.url+"/functions/v1/pd-admin",{method:"POST",headers:{"Content-Type":"application/json",Authorization:"Bearer "+s.session.access_token,apikey:config.publishableKey},body:JSON.stringify({action:"office_report",days}),cache:"no-store"});
   const j=await r.json();if(!r.ok)throw Error(j.error||"Laporan belum tersedia");setData(j);
  }catch(e){setMsg(e instanceof Error?e.message:"Gagal memuat");}
 },[config,days]);
 useEffect(()=>{void load();},[load]);
 return <main className={styles.shell}><header className={styles.header}><div><a href="/dashboard/pro">← Admin PRO</a><h1>CEO CASHFLOW CENTER</h1><p>Laporan penjualan PRO berdasarkan settlement dan pencatatan refund.</p></div><button onClick={load}>Muat ulang</button></header>
 <section className={styles.panel}><label>Periode WIB <select value={days} onChange={e=>setDays(Number(e.target.value))}><option value={1}>Hari ini</option><option value={7}>7 hari</option><option value={30}>30 hari</option></select></label></section>
 {msg&&<p role="status" className={styles.notice}>{msg}</p>}
 {data&&<><div className={styles.stats}>{[["Penjualan PRO",money(data.sales.product_sales_idr)],["Komisi penjualan",money(data.sales.accrued_commission_idr)],["Selisih sebelum biaya",money(data.sales.product_sales_idr-data.sales.accrued_commission_idr)],["Pendaftaran",data.registrations],["Upgrade PRO",data.sales.sales_count],["Transfer komisi tercatat",money(data.paid_out_idr)],["Refund tercatat",money(data.refunds_recorded_idr)]].map(([n,v])=><section className={styles.panel} key={n}><small>{n}</small><h2>{v}</h2></section>)}</div>
 <section className={styles.panel}><h2>Kewajiban komisi seluruh periode</h2><p>Pending: {money(data.pending_commission_idr)} · Tersedia: {money(data.available_commission_idr)}</p><p>Order duplikat perlu review: {data.review_orders} · Draft menunggu persetujuan: {data.task_review_count}</p></section>
 <section className={styles.panel}><h2>Sumber penjualan</h2><div className={styles.scroll}><table><thead><tr><th>Sumber</th><th>Closing</th><th>Nilai produk</th></tr></thead><tbody>{data.sources.map(s=><tr key={s.source}><td>{s.source}</td><td>{s.sales_count}</td><td>{money(s.product_sales_idr)}</td></tr>)}</tbody></table></div><p>Penjualan bukan saldo rekening atau laba bersih. Biaya gateway, pajak dan AI belum dikurangi. Refund dicatat berdasarkan tanggal pencatatan, terpisah dari nilai penjualan aktif.</p></section></>}
 </main>;
}
