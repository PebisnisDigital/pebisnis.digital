import {getSupabasePublicConfig} from "../../../lib/config";
import ClosingAdmin from "../closing-admin";
export const dynamic="force-dynamic";
export default function Page(){const config=getSupabasePublicConfig();return config?<ClosingAdmin config={config}/>:<main>Konfigurasi belum tersedia.</main>;}
