import {getSupabasePublicConfig} from "../../../lib/config";
import OfficeAdmin from "../office-admin";
export const dynamic="force-dynamic";
export default function Page(){const config=getSupabasePublicConfig();return config?<OfficeAdmin config={config}/>:<main>Konfigurasi belum tersedia.</main>;}
