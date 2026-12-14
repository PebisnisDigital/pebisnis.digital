<!doctype html>
<html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>{{ $menus[$tab] }} | PEBISNIS.DIGITAL</title><link rel="stylesheet" href="/admin.css"><link rel="stylesheet" href="/business.css">@if($tab==='cs')<link rel="stylesheet" href="/cs-clean.css">@endif</head>
<body class="admin-shell bp-shell"><a class="skip" href="#main">Ke konten</a>
<aside class="sidebar"><div class="brand">PEBISNIS<span>.DIGITAL</span></div><p class="tag">BUSINESS PLATFORM</p><nav class="menu-nav" aria-label="Admin pusat">
@foreach(['BISNIS'=>['dashboard','saya','mitra','tambah'],'PRODUK PUSAT'=>['materi','lisensi'],'OPERASIONAL'=>['bot','member','transaksi','statistik','pendapatan','pembayaran','cs'],'MARKETING'=>['kalender','broadcast','followup','riwayat'],'SISTEM'=>['scheduler','monitor','pengaturan']] as $group=>$keys)
<div class="nav-group"><div class="nav-label">{{ $group }}</div>@foreach($keys as $key)<a href="/admin?menu={{ $key }}" @if($tab===$key) aria-current="page" @endif>{{ $menus[$key] }}</a>@endforeach</div>@endforeach
</nav><div class="sidebar-footer"><span class="status-pill">DEVELOPMENT · SEND OFF</span></div></aside>
<main class="workspace" id="main"><header class="topbar"><span class="role">SUPERADMIN</span><div class="account">{{ $email }}<form method="post" action="/logout">@csrf<button class="secondary-button">Keluar</button></form></div></header>
<section class="heading bp-heading"><h1>{{ $menus[$tab] }}</h1>@if($tab!=='cs')<a class="bp-primary" href="/admin?menu=tambah">+ Tambah Bisnis</a>@endif</section>
@if(session('notice'))<p class="notice" role="status">{{ session('notice') }}</p>@endif
@foreach($errors->all() as $error)<p class="error" role="alert">{{ $error }}</p>@endforeach
@if($tab==='dashboard')<p><a class="bp-primary" href="/admin/analytics">Dashboard Member, Omzet &amp; Profit</a> · <a class="action-link" href="/admin/pilot">Persiapan Operasional Railway</a></p><div class="metric-grid">@foreach($stats as $label=>$value)<article><p class="tag">{{ $label }}</p><strong>{{ number_format($value,0,',','.') }}</strong></article>@endforeach</div>@endif
@if(in_array($tab,['dashboard','saya','mitra'],true))
<section class="panel"><div class="panel-head"><h2>{{ $tab==='dashboard'?'Daftar Bisnis':$menus[$tab] }}</h2></div>
<form method="get" action="/admin" class="edit-grid"><input type="hidden" name="menu" value="{{ $tab }}"><label>Cari bisnis<input name="q" value="{{ $businessFilters['q']??'' }}" maxlength="100" placeholder="Nama atau slug"></label><label>Status<select name="status"><option value="">Semua status</option>@foreach(['DRAFT','ACTIVE','SUSPENDED'] as $status)<option value="{{ $status }}" @selected(($businessFilters['status']??'')===$status)>{{ $status }}</option>@endforeach</select></label><div><button class="secondary-button">Cari</button> <a href="/admin?menu={{ $tab }}">Reset</a></div></form><div class="table-scroll"><table><thead><tr><th>Bisnis</th><th>Jenis</th><th>Baris member lama</th><th>Bot</th><th>Status</th><th>Detail</th></tr></thead><tbody>@forelse($businesses as $b)<tr><td><strong>{{ $b->name }}</strong><small class="bp-sub">{{ $b->slug }}</small></td><td>{{ $b->kind==='FIRST_PARTY'?'Sendiri':'Mitra' }}</td><td>{{ $b->members }}</td><td>{{ $b->bots }}</td><td><span class="status-pill">{{ $b->status }}</span></td><td><a class="action-link" href="/admin?menu={{ $tab }}&amp;bisnis={{ $b->id }}">Detail</a></td></tr>@empty<tr><td colspan="6">Belum ada bisnis. <a class="action-link" href="/admin?menu=tambah">Tambah bisnis pertama</a></td></tr>@endforelse</tbody></table></div>
<div class="bp-pager">@if($businesses->previousPageUrl())<a class="action-link" href="{{ $businesses->previousPageUrl() }}">Sebelumnya</a>@endif <span>{{ $businesses->currentPage() }} / {{ $businesses->lastPage() }}</span> @if($businesses->nextPageUrl())<a class="action-link" href="{{ $businesses->nextPageUrl() }}">Berikutnya</a>@endif</div></section>
@if($selected)<section class="panel"><h2>{{ $selected->name }}</h2><p><a class="action-link" href="/admin/analytics?business={{ $selected->id }}">Dashboard Bisnis &amp; Laporan</a></p><dl class="settings-grid"><div><dt>Status</dt><dd>{{ $selected->status }}</dd></div><div><dt>Zona waktu</dt><dd>{{ $selected->timezone }}</dd></div></dl>@if($selected->status==='DRAFT')
<p><a class="bp-primary" href="/admin/mitra/{{ $selected->id }}/edit">Edit Profil Bisnis &amp; Pembayaran</a></p><h2 class="bp-space">Edit identitas draft</h2><form method="post" action="/admin/bisnis/edit">@csrf<input type="hidden" name="business_id" value="{{ $selected->id }}"><div class="edit-grid"><label>Nama bisnis<input name="name" required maxlength="160" value="{{ $selected->name }}"></label><label>Zona waktu<input name="timezone" required maxlength="64" value="{{ $selected->timezone }}"></label></div><button>Simpan Identitas</button></form>
@endif
<h2 class="bp-space">Produk pusat · Pebisnis Digital 365 Episode</h2>
@forelse($businessLicenses as $l)<p>{{ $l->title }} · {{ $l->status }} · {{ $l->expires_at }} UTC</p>@empty<p>Belum ada produk.</p>@endforelse
<h2 class="bp-space">Pemilik</h2>@forelse($owners as $o)<p>{{ $o->telegram_user_id }} · {{ $o->role }} · {{ $o->revoked_at?'Dicabut':($o->verified_at?'Terverifikasi':'Belum verifikasi') }}</p>@empty<p>Belum ada pemilik.</p>@endforelse<h2 class="bp-space">Bot pribadi</h2>
@forelse($businessBots as $t)
<div class="panel"><strong>{{ '@'.$t->username }}</strong><p>ID {{ $t->telegram_bot_id }} · {{ $t->connection_state??'REVIEW' }} · {{ $t->status }}</p><p>Terakhir cek: {{ $t->checked_at??'—' }} UTC · Antrean: {{ $t->pending_updates??'—' }}</p>@if($t->status==='VERIFIED'&&$t->connection_state==='CONNECTED'&&$selected->status==='DRAFT')<p><a class="action-link" href="/admin/mitra/{{ $selected->id }}/bot/{{ $t->id }}/branding">Personalisasi Bot</a></p>@endif
@if($connectionEnabled&&$selected->status==='DRAFT')
@if($t->connection_state==='IDENTIFIED')
<form method="post" action="/admin/bot/connect">@csrf<input type="hidden" name="business_id" value="{{ $selected->id }}"><input type="hidden" name="bot_id" value="{{ $t->id }}"><label class="checkline"><input type="checkbox" name="fresh" value="1" required>Bot baru, tidak dipakai sistem lain</label><button>Hubungkan Webhook</button></form>
@endif
@if($t->connection_state!=='CONNECTING')<form method="post" action="/admin/bot/inspect">@csrf<input type="hidden" name="business_id" value="{{ $selected->id }}"><input type="hidden" name="bot_id" value="{{ $t->id }}"><button class="secondary-button">Cek Koneksi</button></form>@endif
@endif</div>
@empty<p>Belum ada bot terdaftar.</p>@endforelse
@if($connectionEnabled&&$selected->status==='DRAFT')
@if($stagedBot['hasToken']??false)
<p>Token profil tersimpan · {{ '@'.$stagedBot['username'] }} · ID {{ $stagedBot['id'] }}</p>
@if(!($stagedBot['allowed']??false))
<p>Bot belum masuk daftar izin bot baru. Hubungi Superadmin teknis untuk mengizinkan ID ini; Original tetap dilindungi.</p>
@elseif(!$businessBots->contains(fn($t)=>(string)$t->telegram_bot_id===(string)$stagedBot['id']))
<form method="post" action="/admin/bot/register">@csrf<input type="hidden" name="business_id" value="{{ $selected->id }}"><label class="checkline"><input type="checkbox" name="fresh" value="1" required>Bot baru khusus V3, bukan Original atau V2</label><button>Verifikasi Token Tersimpan</button></form>
@else<p>Bot profil sudah terdaftar.</p>@endif
@else<p>Isi token dan username di <a href="/admin/mitra/{{ $selected->id }}/edit">Edit Profil Bisnis</a>.</p>@endif
@else<p>Koneksi bot terkunci sampai lingkungan terpisah disetujui.</p>@endif
<h2 class="bp-space">Preview menu Telegram</h2><p>Simulasi tersimpan, bukan antrean pesan. Pengiriman tetap OFF. 🔒 berarti modul belum aktif.</p>
<div class="edit-grid">@foreach(['OWNER','CUSTOMER'] as $mode)<div class="telegram-preview"><strong>{{ $mode==='OWNER'?'MENU OWNER':'MENU END USER' }}</strong>@foreach(\App\Support\Business\MenuPreview::keyboard($mode,'home')['inline_keyboard'] as $buttons)<div class="bp-preview-row">@foreach($buttons as $button)<span class="status-pill">{{ $button['text'] }}</span>@endforeach</div>@endforeach</div>@endforeach</div><p>Susunan menu (bukan tombol operasional). Preview webhook terakhir:</p>
@forelse($menuPreviews as $preview)
@php($p=json_decode($preview->payload,true))
<div class="telegram-preview"><small>{{ '@'.$preview->username }} · {{ $preview->mode }} · {{ $preview->updated_at }} UTC</small><div class="message-text">{{ $p['text']??'' }}</div>@if(isset($p['magic_encrypted']))@php($magicPreview=\App\Support\Business\BuyerAccess::previewLink($selected->id,$preview->bot_id,(int)$preview->actor_telegram_id,$p))@if($magicPreview)<p>Preview pribadi · belum dikirim</p><input readonly value="{{ $magicPreview }}">@else<p>Link sudah tidak berlaku.</p>@endif @endif
@foreach($p['reply_markup']['inline_keyboard']??[] as $buttons)<div class="bp-preview-row">@foreach($buttons as $button)<span class="status-pill">{{ $button['text'] }}</span>@endforeach</div>@endforeach
</div>
@empty<p>Belum ada preview. Memerlukan webhook bot uji dan mode preview aktif.</p>@endforelse
<h2 class="bp-space">Verifikasi kepemilikan</h2>
<p>Pengambilan User ID otomatis dan persetujuan OWNER dilakukan di halaman verifikasi khusus.</p>
<p><a class="bp-primary" href="/admin/mitra/{{ $selected->id }}/user-id">AMBIL USER ID / STATUS VERIFIKASI</a></p>
<p>Verifikasi pemilik tidak mengaktifkan bisnis, bot jualan, atau lisensi.</p><h2>Pembayaran Manual</h2>@if($selected->status==='DRAFT')<p><a class="action-link" href="/admin/mitra/{{ $selected->id }}/pembayaran">Rekening &amp; Invoice Uji</a></p><p><a class="action-link" href="/admin/mitra/{{ $selected->id }}/qris">BuatQRIS Sandbox</a></p><p><a class="action-link" href="/admin/mitra/{{ $selected->id }}/akses-pembeli">Hak Akses Pembeli</a></p><p><a class="action-link" href="/admin/mitra/{{ $selected->id }}/redaksi">Redaksi Pesan</a></p><p><a class="action-link" href="/admin/mitra/{{ $selected->id }}/notifikasi">Notifikasi Sandbox</a></p><p><a class="action-link" href="/admin/mitra/{{ $selected->id }}/broadcast">Broadcast &amp; Follow Up Sandbox</a></p>@endif<h2>Harga produk</h2>@if($selected->status==='DRAFT')<p><a class="action-link" href="/admin/mitra/{{ $selected->id }}/harga">Atur Harga &amp; Promo</a></p>@endif @forelse($offers as $o)<p>{{ $o->title }} · {{ $o->normal_amount??'Belum ditetapkan' }} {{ $o->currency }} · {{ $o->status }}</p>@empty<p>Belum ada penawaran. Harga nantinya diatur pemilik melalui bot.</p>@endforelse</section>@endif
@elseif($tab==='tambah')
@include('business.partner-form')
@elseif($tab==='materi')
<p><a class="bp-primary" href="/admin/bank-materi">Bank Materi &amp; Import XLSX</a></p>
@forelse($catalogs as $c)<section class="panel"><div class="panel-head"><h2>{{ $c->title }}</h2><span class="status-pill">{{ $c->status }}</span></div><div class="metric-grid"><article><p class="tag">Target</p><strong>{{ $c->expected_episodes }}</strong></article><article><p class="tag">Terimport</p><strong>{{ $c->imported }}</strong></article><article><p class="tag">Terbit</p><strong>{{ $c->published }}</strong></article></div><a class="action-link" href="/admin?menu=materi&amp;katalog={{ $c->id }}">Lihat episode</a></section>@empty<p>Belum ada katalog.</p>@endforelse
@if($catalogs->isNotEmpty())<section class="panel"><h2>Daftar episode</h2><div class="table-scroll"><table><thead><tr><th>EPS</th><th>Judul</th><th>Pilar</th><th>Revisi</th><th>Status</th></tr></thead><tbody>@forelse($episodes as $e)<tr><td>{{ str_pad((string)$e->episode,3,'0',STR_PAD_LEFT) }}</td><td>{{ $e->title }}</td><td>{{ $e->pillar }}</td><td>{{ $e->revision }}</td><td>{{ $e->published_at?'Terbit':'Draft' }}</td></tr>@empty<tr><td colspan="5">Materi Original belum diimpor.</td></tr>@endforelse</tbody></table></div></section>@endif
@elseif($tab==='lisensi')
<section class="panel"><h2>Lisensi per bisnis</h2><div class="table-scroll"><table><thead><tr><th>Bisnis</th><th>Katalog</th><th>Status</th><th>Berakhir (UTC)</th><th>Durasi draft</th></tr></thead><tbody>@forelse($licenses as $l)<tr><td>{{ $l->name }}</td><td>{{ $l->title }}</td><td>{{ $l->status }}</td><td>{{ $l->expires_at }}</td><td>@if($l->status==='DRAFT')<form class="bp-inline" method="post" action="/admin/lisensi/draft">@csrf<input type="hidden" name="business_id" value="{{ $l->business_id }}"><input type="hidden" name="catalog_id" value="{{ $l->catalog_id }}"><input aria-label="Durasi hari" name="days" type="number" min="1" max="3650" value="30" required><button>Simpan</button></form>@else — @endif</td></tr>@empty<tr><td colspan="5">Belum ada lisensi.</td></tr>@endforelse</tbody></table></div><div class="bp-pager">@if($licenses->previousPageUrl())<a class="action-link" href="{{ $licenses->previousPageUrl() }}">Sebelumnya</a>@endif {{ $licenses->currentPage() }} / {{ $licenses->lastPage() }} @if($licenses->nextPageUrl())<a class="action-link" href="{{ $licenses->nextPageUrl() }}">Berikutnya</a>@endif</div></section>
@include('business.license-sandbox')
@elseif($tab==='bot')
<section class="panel"><h2>Bot terdaftar</h2><div class="table-scroll"><table><thead><tr><th>Bisnis</th><th>Bot</th><th>ID</th><th>Status</th><th>Koneksi</th><th>Terakhir cek (UTC)</th><th>Antrean</th></tr></thead><tbody>@forelse($bots as $b)<tr><td>{{ $b->name }}</td><td>{{ $b->username }}</td><td>{{ $b->telegram_bot_id }}</td><td>{{ $b->status }}</td><td>{{ $b->connection_state??'REVIEW' }}</td><td>{{ $b->checked_at??'—' }}</td><td>{{ $b->pending_updates??'—' }}</td></tr>@empty<tr><td colspan="7">Belum ada bot. Aktivasi belum dibuka.</td></tr>@endforelse</tbody></table></div><div class="bp-pager">@if($bots->previousPageUrl())<a class="action-link" href="{{ $bots->previousPageUrl() }}">Sebelumnya</a>@endif {{ $bots->currentPage() }} / {{ $bots->lastPage() }} @if($bots->nextPageUrl())<a class="action-link" href="{{ $bots->nextPageUrl() }}">Berikutnya</a>@endif</div></section>
@elseif($tab==='statistik')
<p><a class="bp-primary" href="/admin/analytics">Statistik gabungan Manual &amp; QRIS</a></p><p>Laporan scheduler lama di bawah terpisah dari invoice Tahap 13–15.</p>@include('business.reports-sandbox')
@elseif($tab==='pembayaran')
@include('business.payment-sandbox')
@elseif($tab==='cs')
@include('business.cs')
@elseif($tab==='scheduler')
@include('business.scheduler-sandbox')
@elseif($tab==='monitor')
<section class="panel"><h2>Aktivitas sistem</h2><p>Worker Telegram dan pembayaran: OFF.</p><div class="table-scroll"><table><thead><tr><th>Bisnis</th><th>Aktivitas</th><th>Waktu (UTC)</th></tr></thead><tbody>@forelse($audits as $a)<tr><td>{{ $a->name }}</td><td>{{ $a->action }}</td><td>{{ $a->created_at }}</td></tr>@empty<tr><td colspan="3">Belum ada aktivitas.</td></tr>@endforelse</tbody></table></div></section>
@elseif(in_array($tab,\App\Http\MergerOperations::MENUS,true))
@if(in_array($tab,['member','transaksi'],true))<p><a class="bp-primary" href="/admin/analytics{{ $opBusiness?'?business='.$opBusiness:'' }}">Data member dan transaksi Manual &amp; QRIS</a></p>@endif
@if(in_array($tab,['kalender','riwayat'],true))<p><a class="bp-primary" href="/admin/bank-materi">Kalender &amp; Log Distribusi Pusat</a></p>@endif
@if(in_array($tab,['broadcast','followup','riwayat'],true))<section class="panel"><h2>Operasional per bisnis</h2><p>Pilih bisnis untuk membuka antrean dan pengaturan yang terintegrasi.</p>@forelse($opBusinesses as $biz)<p>{{ $biz->name }} · <a href="/admin/mitra/{{ $biz->id }}/broadcast">Broadcast &amp; Follow Up</a> · <a href="/admin/mitra/{{ $biz->id }}/notifikasi">Notifikasi &amp; Delivery Log</a></p>@empty<p>Belum ada bisnis.</p>@endforelse</section>@endif
@include('business.merger-operations')
@elseif($tab==='pengaturan')
<section class="panel"><h2>Konfigurasi platform</h2><dl class="settings-grid"><div><dt>Mode</dt><dd>Business development</dd></div><div><dt>Pengiriman</dt><dd>Terkunci</dd></div><div><dt>Pembayaran</dt><dd>Terkunci</dd></div><div><dt>Database</dt><dd>Business Platform</dd></div></dl></section>
@else
<section class="panel"><h2>{{ $menus[$tab] }}</h2><div class="empty">Modul belum aktif. Tidak ada angka transaksi atau laporan simulasi yang ditampilkan sebagai data nyata.</div></section>
@endif
</main></body></html>
