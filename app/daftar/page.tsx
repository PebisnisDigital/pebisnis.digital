import type { Metadata } from "next";

export const metadata: Metadata = {
  title: "365 Hari Menjadi Pebisnis Digital",
  description: "365 materi praktis untuk mulai membangun usaha digital dari rumah. Buka semua episode sekaligus melalui Telegram.",
};

const bot = "https://t.me/pebisnis_digital_bot";
const pillars = [
  ["01", "PIKIR", "Berani mulai", "Bangun cara berpikir seorang pebisnis. Temukan peluang dari kemampuan yang sudah kamu punya."],
  ["02", "PEMBELI", "Kenali orangnya", "Pahami masalah calon pembeli, bangun kepercayaan, dan tawarkan solusi yang tepat."],
  ["03", "PRODUK", "Bikin yang berguna", "Ubah pengetahuan dan pengalaman menjadi produk digital sederhana dengan bantuan AI."],
  ["04", "SISTEM", "Rapikan jualannya", "Pelajari langkah pemasaran, pelayanan, dan cara kerja yang bisa diulang."],
];

export default function DaftarPage() {
  return <main className="pd-sales">
    <style>{`
      .pd-sales{background:#101010;color:#f9f7ef;min-height:100vh;font-family:Arial,sans-serif;line-height:1.6;overflow:hidden}
      .pd-sales *{box-sizing:border-box}
      .pd-sales .wrap{width:min(1080px,calc(100% - 40px));margin:auto}
      .pd-sales header{display:flex;align-items:center;justify-content:space-between;padding:20px 0;border-bottom:1px solid #383838;gap:14px}
      .pd-sales .brand{font-weight:900;letter-spacing:-.04em;font-size:19px;color:#fff}
      .pd-sales .yellow{color:#ffda36}
      .pd-sales .small{font-size:12px;color:#bdbdbd}
      .pd-sales a{text-decoration:none}
      .pd-sales .cta{display:inline-flex;align-items:center;justify-content:center;gap:12px;background:#ffda36;color:#151515;padding:14px 24px;border-radius:8px;font-weight:900;transition:transform .15s,background .15s;text-align:center}
      .pd-sales .cta:hover{transform:translateY(-2px);background:#ffe879}
      .pd-sales a:focus-visible{outline:3px solid white;outline-offset:4px}
      .pd-sales .hero{display:grid;grid-template-columns:1.1fr .9fr;align-items:center;gap:52px;padding:85px 0 70px}
      .pd-sales .eyebrow{font-size:12px;letter-spacing:.16em;font-weight:800;color:#ffda36;text-transform:uppercase}
      .pd-sales h1{color:#f9f7ef;font-size:clamp(42px,6vw,77px);font-weight:950;line-height:.99;letter-spacing:-.07em;margin:20px 0 24px}
      .pd-sales h2{color:inherit;font-size:clamp(29px,4vw,47px);line-height:1.07;letter-spacing:-.045em;font-weight:900;margin:12px 0 18px}
      .pd-sales p{color:inherit;line-height:1.65;margin:12px 0}
      .pd-sales .lead{font-size:18px;color:#c8c8c8;max-width:520px}
      .pd-sales .hero .cta{margin-top:18px}
      .pd-sales .poster{position:relative;background:#f7f4e8;color:#121212;padding:27px;border:5px solid #ffda36;border-radius:12px;transform:rotate(2deg);box-shadow:12px 12px 0 #373119}
      .pd-sales .poster .issue{font-weight:900;font-size:12px;border-bottom:2px solid #111;padding-bottom:9px;letter-spacing:.13em}
      .pd-sales .poster .number{font-size:clamp(83px,12vw,158px);line-height:1;font-weight:1000;letter-spacing:-.09em}
      .pd-sales .poster .tag{font-weight:900;font-size:23px;line-height:1.12;letter-spacing:-.04em}
      .pd-sales .poster svg{width:100%;height:auto;display:block;margin:12px 0}
      .pd-sales .poster .bottom{background:#ffda36;padding:8px 12px;font-weight:800;font-size:12px}
      .pd-sales .strip{display:grid;grid-template-columns:repeat(3,1fr);border-top:1px solid #424242;border-bottom:1px solid #424242;padding:20px 0;text-align:center;gap:12px}
      .pd-sales .strip strong{font-size:clamp(22px,4vw,37px);color:#ffda36;display:block;line-height:1.2}
      .pd-sales .strip span{font-size:13px;color:#bbb}
      .pd-sales .section{padding:66px 0}
      .pd-sales .grid{display:grid;grid-template-columns:repeat(4,1fr);gap:12px;margin-top:24px}
      .pd-sales .pillar{background:#1a1a1a;border:1px solid #383838;border-radius:10px;padding:20px}
      .pd-sales .pillar small{font-weight:800;color:#ffda36;font-size:12px;letter-spacing:.06em}
      .pd-sales .pillar h3{font-size:22px;line-height:1.1;font-weight:900;margin:15px 0 8px;color:#fff}
      .pd-sales .pillar p{font-size:14px;color:#c2c2c2}
      .pd-sales .offer{background:#f7f4e8;color:#121212;padding:56px 0}
      .pd-sales .offergrid{display:grid;grid-template-columns:1.1fr .9fr;gap:36px;align-items:center}
      .pd-sales .offer .eyebrow{color:#665100}
      .pd-sales .pricecard{background:#151515;color:#fff;padding:30px;border-radius:12px;box-shadow:8px 8px 0 #d4bd49}
      .pd-sales .price{font-size:clamp(36px,5vw,58px);font-weight:950;letter-spacing:-.06em;line-height:1.1;color:#ffda36;margin:8px 0}
      .pd-sales .pricecard .cta{width:100%;margin:14px 0 8px}
      .pd-sales .checkline{margin:9px 0;color:inherit;font-size:15px}
      .pd-sales details{border-bottom:1px solid #393939;padding:16px 0}
      .pd-sales summary{cursor:pointer;font-weight:800;color:#fff}
      .pd-sales details p{color:#c2c2c2;font-size:14px}
      .pd-sales footer{padding:30px 0 90px;border-top:1px solid #383838;color:#bdbdbd;font-size:13px}
      @media(max-width:760px){.pd-sales .hero,.pd-sales .offergrid{grid-template-columns:1fr;gap:28px}.pd-sales .hero{padding:45px 0}.pd-sales .poster{max-width:390px;margin:0 auto;transform:rotate(1deg)}.pd-sales .grid{grid-template-columns:1fr 1fr}.pd-sales .section{padding:42px 0}.pd-sales header .cta{padding:10px 13px;font-size:12px}.pd-sales .wrap{width:calc(100% - 32px)}.pd-sales .pillar{padding:16px}.pd-sales .strip span{font-size:11px}}
    `}</style>
    <div className="wrap"><header><span className="brand">pebisnis<span className="yellow">.</span>digital</span><a className="cta" href={bot}>Buka Bot ↗</a></header>
      <section className="hero">
        <div><div className="eyebrow">Sekolah bisnis digital untuk orang biasa</div>
          <h1>365 HARI JADI <span className="yellow">PEBISNIS DIGITAL.</span></h1>
          <p className="lead">Punya HP. Punya pengalaman. Tapi belum tahu harus jualan apa? Belajar dari ide pertama sampai membangun cara jualan sendiri di era AI.</p>
          <a className="cta" href="#harga">Mulai Bisnismu ↓</a>
          <p className="small">Untuk pemula · Belajar mandiri · Bahasa Indonesia</p></div>
        <div className="poster" aria-label="Ilustrasi 365 episode Pebisnis Digital">
          <div className="issue">PEBISNIS.DIGITAL / EDISI LENGKAP</div><div className="number">365</div><div className="tag">EPISODE. SATU LANGKAH SETIAP HARI.</div>
          <svg viewBox="0 0 300 125" role="img" aria-label="Ilustrasi orang melangkah naik dari ide menuju usaha">
            <g stroke="#111" strokeWidth="4" fill="none" strokeLinecap="round" strokeLinejoin="round"><circle cx="43" cy="24" r="13"/><path d="M43 37v34m0-24-21 14m21-14 23 5m-23 19-18 32m18-32 20 32"/><rect x="65" y="37" width="16" height="27" rx="3" fill="#ffda36"/><path d="M98 107h44V81h42V55h45V29h49" strokeWidth="6"/><path d="m258 12 20 17-20 17" stroke="#111"/><circle cx="226" cy="15" r="8" fill="#ffda36" stroke="none"/></g>
            <path d="M3 116h294" stroke="#111" strokeDasharray="5 5" strokeWidth="2"/>
          </svg>
          <div className="bottom">PIKIR · PEMBELI · PRODUK · SISTEM</div>
        </div>
      </section>
      <div className="strip"><div><strong>365</strong><span>Materi belajar</span></div><div><strong>4</strong><span>Pilar bisnis</span></div><div><strong>1×</strong><span>Pembayaran</span></div></div>
      <section className="section"><div className="eyebrow">Belajar dari nol</div><h2>Bukan cuma baca.<br/>Pahami cara memulainya.</h2><div className="grid">{pillars.map(([n,k,h,p])=><article className="pillar" key={n}><small>{n} / {k}</small><h3>{h}</h3><p>{p}</p></article>)}</div></section>
    </div>
    <section id="harga" className="offer"><div className="wrap offergrid">
      <div><div className="eyebrow">Kenapa harus menunggu setahun?</div><h2>Buka seluruh 365 episode sekarang.</h2><p>Belajar sesuai waktumu. Baca dari EPS 001, cari topik yang kamu butuhkan, dan simpan materi pilihan di perpustakaan member.</p><p className="checkline">✓ Materi dan ilustrasi lengkap</p><p className="checkline">✓ Tidak perlu menunggu kiriman harian</p><p className="checkline">✓ Akses melalui HP atau laptop</p><p className="checkline">✓ Link pribadi dari bot, tanpa password</p></div>
      <div className="pricecard"><div className="eyebrow">Paket lengkap</div><div className="price">Rp100.000</div><p>Sekali bayar untuk semua 365 materi.</p><a className="cta" href={bot}>Beli Akses Sekarang ↗</a><p className="small">Buka bot Telegram, tekan Start jika baru pertama kali, lalu ketik BELI. Pembayaran melalui QRIS; total akhir mengikuti tagihan.</p></div>
    </div></section>
    <div className="wrap"><section className="section"><h2>Masih ada pertanyaan?</h2>
      <details><summary>Apakah harus sudah punya usaha?</summary><p>Tidak. Materi disusun untuk pemula yang ingin belajar membangun usaha digital dari awal.</p></details>
      <details><summary>Apakah harus menunggu satu episode per hari?</summary><p>Tidak. Pembeli dapat membuka seluruh 365 materi sekaligus melalui perpustakaan member.</p></details>
      <details><summary>Bagaimana kalau magic link kedaluwarsa?</summary><p>Link pribadi berlaku 30 hari. Ketik AKSES di bot dengan akun Telegram yang digunakan saat membeli untuk memperoleh link baru tanpa membayar ulang.</p></details>
      <details><summary>Apakah pasti menghasilkan uang?</summary><p>Tidak ada jaminan penghasilan. Materi ini membantu kamu mempelajari cara membangun usaha; hasilnya bergantung pada praktik, kondisi, dan keputusan masing-masing.</p></details>
      <div style={{marginTop:24}}><a className="cta" href={bot}>Mulai Lewat Telegram ↗</a></div>
    </section><footer>© Pebisnis.Digital · Pendidikan bisnis digital. <a style={{color:"#ffda36"}} href="/akses">Sudah membeli? Buka akses</a></footer></div>
  </main>;
}
