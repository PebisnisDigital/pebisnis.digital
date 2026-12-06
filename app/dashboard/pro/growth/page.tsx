import { getSupabasePublicConfig } from "../../../lib/config";
import GrowthAdmin from "../growth-admin";
export const dynamic="force-dynamic";
export default function Page(){const config=getSupabasePublicConfig();return config?<GrowthAdmin config={config}/>:<main>Konfigurasi belum tersedia.</main>;}
