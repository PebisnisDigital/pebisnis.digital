"use client";
import {useCallback,useEffect,useState} from "react";
import type {SupabasePublicConfig} from "../../lib/config";
import {getSupabase} from "../../lib/supabase";
import styles from "./pro.module.css";
type Settings={price_idr:number;free_rate:number;pro_rate:number;mentor_days:number;payout_hold_days:number;enabled:boolean};
type Commission={order_id:string;affiliate_id:string;rate:number;commission_idr:number;status:string;recorded_at:string};
type Payout={order_id:string;status:string;amount_idr:number;requested_at:string;transfer_reference:string|null};
type Order={order_id:string;expected_price_idr:number;outcome:string|null;settled_at:string|null;refunded_at:string|null};
type Data={settings:Settings;counts:{free:number;pro:number;referrals:number};commissions:Commission[];payouts:Payout[];orders:Order[]};
const money=(n:number)=>"Rp"+Number(n).toLocaleString("id-ID");
export default function ProAdmin({config}:{config:SupabasePublicConfig}){
 const [data,setData]=useState<Data|null>(null),[settings,setSettings]=useState<Settings|null>(null),[message,setMessage]=useState(""),[busy,setBusy]=useState(false);
 const call=useCallback(async (payload:Record<string,unknown>)=>{
  const db=getSupabase(config);
  const {data:session}=await db.auth.getSession();
  if(!session.session)throw Error("Silakan login sebagai OWNER.");
  const r=await fetch(config.url+"/functions/v1/pd-admin",{method:"POST",headers:{"Content-Type":"application/json",Authorization:"Bearer "+session.session.access_token,apikey:config.publishableKey},body:JSON.stringify(payload),cache:"no-store"});
  const result=await r.json();
  if(!r.ok)throw Error(result.detail||result.error||"Permintaan gagal");
  return result;
 },[config]);
 const load=useCallback(async()=>{setBusy(true);setMessage("");try{const result=await call({action:"overview"}) as Data;setData(result);setSettings(result.settings);}catch(e){setMessage(e instanceof Error?e.message:"Gagal memuat data");}finally{setBusy(false);}},[call]);
 useEffect(()=>{void load();},[load]);
 async function action(action:string,order_id:string){
  let reference:string|null=null;
  if(action==="RECORD_PAID"||action==="REFUND_REVIEW"){
   reference=window.prompt(action==="RECORD_PAID"?"Masukkan referensi transfer yang SUDAH dilakukan. Tombol ini tidak mentransfer uang.":"Masukkan referensi refund yang SUDAH diverifikasi.");
   if(!reference?.trim())return;
  }
  if(!window.confirm("Konfirmasi "+action+" untuk transaksi ini?"))return;
  setBusy(true);
  try{await call({action,order_id,reference});await load();setMessage("Perubahan tersimpan.");}catch(e){setMessage(e instanceof Error?e.message:"Gagal");}finally{setBusy(false);}
 }
 async function save(){if(!settings)return;setBusy(true);try{await call({action:"settings",...settings});await load();setMessage("Pengaturan tersimpan.");}catch(e){setMessage(e instanceof Error?e.message:"Gagal menyimpan");}finally{setBusy(false);}}
 const fields:[keyof Omit<Settings,"enabled">,string][]=[["price_idr","Harga PRO (Rp)"],["free_rate","Komisi FREE (%)"],["pro_rate","Komisi PRO (%)"],["mentor_days","Durasi mentor (hari)"],["payout_hold_days","Masa tahan komisi (hari)"]];
 return <main className={styles.shell}><header className={styles.header}><div><a href="/dashboard">← Admin utama</a> · <a href="/dashboard/pro/growth">Growth Command Center</a> · <a href="/dashboard/pro/closing">Closing Engine</a> · <a href="/dashboard/pro/office">CEO Office</a><h1>PEBISNIS.DIGITAL PRO</h1><p>Membership, komisi, dan pencairan</p></div><button disabled={busy} onClick={load}>Muat ulang</button></header>
 {message&&<p role="status" className={styles.notice}>{message}</p>}
 {!data||!settings?<section className={styles.panel}>{busy?"Memuat…":"Data belum tersedia. Pastikan backend PRO aktif dan akun OWNER."} <a href="/login">Login</a></section>:<>
 <div className={styles.stats}>{[["Member FREE",data.counts.free],["Member PRO",data.counts.pro],["Total referral",data.counts.referrals]].map(([label,value])=><section key={label} className={styles.panel}><small>{label}</small><h2>{value}</h2></section>)}</div>
 <section className={styles.panel}><h2>Pengaturan PRO</h2><p>Checkout: {settings.enabled?"AKTIF":"NONAKTIF"}. Aktivasi checkout dilakukan setelah uji integrasi.</p><div className={styles.fields}>{fields.map(([key,label])=><label key={key}>{label}<input type="number" min={0} step={1} value={settings[key]} disabled={busy} onChange={e=>setSettings(s=>s?{...s,[key]:Number(e.target.value)}:s)}/></label>)}</div><p>FREE {money(Math.floor(settings.price_idr*settings.free_rate/100))} · PRO {money(Math.floor(settings.price_idr*settings.pro_rate/100))} per transaksi harga penuh.</p><button disabled={busy} onClick={save}>Simpan pengaturan</button></section>
 <section className={styles.panel}><h2>Komisi dan pencairan</h2><p>100 catatan terbaru. Transfer dilakukan manual di luar sistem. Jangan tandai cair sebelum transfer berhasil.</p><div className={styles.scroll}><table><thead><tr><th>Order / Affiliate</th><th>Komisi</th><th>Status</th><th>Tindakan</th></tr></thead><tbody>{data.commissions.map(c=>{const p=data.payouts.find(p=>p.order_id===c.order_id);return <tr key={c.order_id}><td>{c.order_id}<small>{c.affiliate_id}</small></td><td>{money(c.commission_idr)} ({c.rate}%)</td><td>{c.status}<small>{p?.status||"Belum diminta"}</small></td><td>{c.status==="PENDING"&&<button disabled={busy} onClick={()=>action("RELEASE",c.order_id)}>Rilis komisi</button>}{p?.status==="REQUESTED"&&<><button disabled={busy} onClick={()=>action("APPROVE",c.order_id)}>Setujui</button><button disabled={busy} onClick={()=>action("REJECT",c.order_id)}>Tolak</button></>}{p?.status==="APPROVED"&&<button disabled={busy} onClick={()=>action("RECORD_PAID",c.order_id)}>Catat transfer</button>}</td></tr>})}{!data.commissions.length&&<tr><td colSpan={4}>Belum ada komisi.</td></tr>}</tbody></table></div></section>
 <section className={styles.panel}><h2>Transaksi PRO</h2><p>100 order terbaru. Refund dilakukan melalui penyedia pembayaran terlebih dahulu; pencatatan di sini hanya untuk hasil yang terverifikasi.</p><div className={styles.scroll}><table><thead><tr><th>Order</th><th>Nominal</th><th>Status</th><th>Review</th></tr></thead><tbody>{data.orders.map(o=><tr key={o.order_id}><td>{o.order_id}</td><td>{money(o.expected_price_idr)}</td><td>{o.refunded_at?"REFUNDED":o.outcome||"BELUM SETTLED"}</td><td>{o.outcome&&!o.refunded_at&&<button disabled={busy} onClick={()=>action("REFUND_REVIEW",o.order_id)}>Catat refund</button>}</td></tr>)}{!data.orders.length&&<tr><td colSpan={4}>Belum ada order PRO.</td></tr>}</tbody></table></div></section>
 </>}</main>;
}
