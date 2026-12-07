import { getSupabasePublicConfig } from "../../lib/config";
import ProAdmin from "./pro-admin";
export const dynamic="force-dynamic";
export default function Page(){
 const config=getSupabasePublicConfig();
 return config?<ProAdmin config={config}/>:<main>Konfigurasi belum tersedia.</main>;
}
