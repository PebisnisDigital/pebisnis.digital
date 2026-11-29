import type { Metadata } from "next";
import type { SupabasePublicConfig } from "../lib/config";
import { getSupabasePublicConfig } from "../lib/config";
import { AccessFeed } from "./access-feed";
import "./akses.css";

export const dynamic = "force-dynamic";

export const metadata: Metadata = {
  title: "365 Materi Member · Pebisnis Digital",
  description: "Perpustakaan 365 episode untuk pembeli Pebisnis Digital. Buka magic link pribadi dari bot Telegram tanpa password.",
  robots: { index: false, follow: false },
};

export default function AksesPage() {
  const config: SupabasePublicConfig | null = getSupabasePublicConfig();
  return <AccessFeed config={config} />;
}
