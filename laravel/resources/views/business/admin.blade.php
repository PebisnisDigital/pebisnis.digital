<!doctype html>
<html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>{{ $menus[$tab] }} | PEBISNIS.DIGITAL</title><link rel="stylesheet" href="/admin.css"><link rel="stylesheet" href="/business.css"></head>
<body class="admin-shell bp-shell"><a class="skip" href="#main">Ke konten</a>
<aside class="sidebar"><div class="brand">PEBISNIS<span>.DIGITAL</span></div><p class="tag">BUSINESS PLATFORM</p><nav class="menu-nav" aria-label="Admin pusat">
@foreach(['BISNIS'=>['dashboard','saya','mitra','tambah'],'KATALOG'=>['produk','materi','lisensi'],'OPERASIONAL'=>['bot','member','transaksi','statistik','pendapatan','pembayaran','cs'],'MARKETING'=>['kalender','broadcast','followup','riwayat'],'SISTEM'=>['scheduler','monitor','pengaturan']] as $group=>$keys)
<div class="nav-group"><div class="nav-label">{{ $group }}</div>@foreach($keys as $key)<a href="/admin?menu={{ $key }}" @if($tab===$key) aria-current="page" @endif>{{ $menus[$key] }}</a>@endforeach</div>@endforeach
</nav><div class="sidebar-footer"><span class="status-pill">DEVELOPMENT · SEND OFF</span></div></aside>
<main class="workspace" id="main"><header class="topbar"><span class="role">SUPERADMIN</span><div class="account">{{ $email }}<form method="post" action="/logout">@csrf<button class="secondary-button">Keluar</button></form></div></header>
<section class="heading bp-heading"><h1>{{ $menus[$tab] }}</h1><a class="bp-primary" href="/admin?menu=tambah">+ Tambah Bisnis</a></section>
@if(session('notice'))<p class="notice" role="status">{{ session('notice') }}</p>@endif
@foreach($errors->all() as $error)<p class="error" role="alert">{{ $error }}</p>@endforeach
@if($tab==='dashboard')<div class="metric-grid">@foreach($stats as $label=>$value)<article><p class="tag">{{ $label }}</p><strong>{{ number_format($value,0,',','.') }}</strong></article>@endforeach</div>@endif
@if(in_array($tab,['dashboard','saya','mitra'],true))
<section class="panel"><div class="panel-head"><h2>{{ $tab==='dashboard'?'Daftar Bisnis':$menus[$tab] }}</h2></div>
<form method="get" action="/admin" class="edit-grid"><input type="hidden" name="menu" value="{{ $tab }}"><label>Cari bisnis<input name="q" value="{{ $businessFilters['q']??'' }}" maxlength="100" placeholder="Nama atau slug"></label><label>Status<select name="status"><option value="">Semua status</option>@foreach(['DRAFT','ACTIVE','SUSPENDED'] as $status)<option value="{{ $status }}" @selected(($businessFilters['status']??'')===$status)>{{ $status }}</option>@endforeach</select></label><div><button class="secondary-button">Cari</button> <a href="/admin?menu={{ $tab }}">Reset</a></div></form><div class="table-scroll"><table><thead><tr><th>Bisnis</th><th>Jenis</th><th>Member</th><th>Bot</th><th>Status</th><th>Detail</th></tr></thead><tbody>@forelse($businesses as $b)<tr><td><strong>{{ $b->name }}</strong><small class="bp-sub">{{ $b->slug }}</small></td><td>{{ $b->kind==='FIRST_PARTY'?'Sendiri':'Mitra' }}</td><td>{{ $b->members }}</td><td>{{ $b->bots }}</td><td><span class="status-pill">{{ $b->status }}</span></td><td><a class="action-link" href="/admin?menu={{ $tab }}&amp;bisnis={{ $b->id }}">Detail</a></td></tr>@empty<tr><td colspan="6">Belum ada bisnis. <a class="action-link" href="/admin?menu=tambah">Tambah bisnis pertama</a></td></tr>@endforelse</tbody></table></div>
<div class="bp-pager">@if($businesses->previousPageUrl())<a class="action-link" href="{{ $businesses->previousPageUrl() }}">Sebelumnya</a>@endif <span>{{ $businesses->currentPage() }} / {{ $businesses->lastPage() }}</span> @if($businesses->nextPageUrl())<a class="action-link" href="{{ $businesses->nextPageUrl() }}">Berikutnya</a>@endif</div></section>
@if($selected)<section class="panel"><h2>{{ $selected->name }}</h2><dl class="settings-grid"><div><dt>Status</dt><dd>{{ $selected->status }}</dd></div><div><dt>Zona waktu</dt><dd>{{ $selected->timezone }}</dd></div></dl>@if($selected->status==='DRAFT')
<h2 class="bp-space">Edit identitas draft</h2><form method="post" action="/admin/bisnis/edit">@csrf<input type="hidden" name="business_id" value="{{ $selected->id }}"><div class="edit-grid"><label>Nama bisnis<input name="name" required maxlength="160" value="{{ $selected->name }}"></label><label>Zona waktu<input name="timezone" required maxlength="64" value="{{ $selected->timezone }}"></label></div><button>Simpan Identitas</button></form>
@endif
<h2 class="bp-space">Produk bisnis</h2>
@forelse($businessLicenses as $l)<p>{{ $l->title }} · {{ $l->status }} · {{ $l->expires_at }} UTC</p>@empty<p>Belum ada produk.</p>@endforelse
@if($selected->status==='DRAFT' && $availableCatalogs->isNotEmpty())
<form method="post" action="/admin/bisnis/katalog">@csrf<input type="hidden" name="business_id" value="{{ $selected->id }}"><div class="edit-grid"><label>Produk<select name="catalog_id" required>@foreach($availableCatalogs as $c)<option value="{{ $c->id }}">{{ $c->title }}</option>@endforeach</select></label><label>Durasi draft (hari)<input name="days" type="number" min="1" max="3650" value="30" required></label></div><button>Tambahkan Produk Draft</button></form>
@endif
<h2 class="bp-space">Pemilik</h2>@forelse($owners as $o)<p>{{ $o->telegram_user_id }} · {{ $o->role }} · {{ $o->revoked_at?'Dicabut':($o->verified_at?'Terverifikasi':'Belum verifikasi') }}</p>@empty<p>Belum ada pemilik.</p>@endforelse<h2 class="bp-space">Bot pribadi</h2>
@forelse($businessBots as $t)
<div class="panel"><strong>{{ '@'.$t->username }}</strong><p>ID {{ $t->telegram_bot_id }} · {{ $t->connection_state??'REVIEW' }} · {{ $t->status }}</p><p>Terakhir cek: {{ $t->checked_at??'—' }} UTC · Antrean: {{ $t->pending_updates??'—' }}</p>
@if($connectionEnabled&&$selected->status==='DRAFT')
@if($t->connection_state==='IDENTIFIED')
<form method="post" action="/admin/bot/connect">@csrf<input type="hidden" name="business_id" value="{{ $selected->id }}"><input type="hidden" name="bot_id" value="{{ $t->id }}"><label class="checkline"><input type="checkbox" name="fresh" value="1" required>Bot baru, tidak dipakai sistem lain</label><button>Hubungkan Webhook</button></form>
@endif
@if($t->connection_state!=='CONNECTING')<form method="post" action="/admin/bot/inspect">@csrf<input type="hidden" name="business_id" value="{{ $selected->id }}"><input type="hidden" name="bot_id" value="{{ $t->id }}"><button class="secondary-button">Cek Koneksi</button></form>@endif
@endif</div>
@empty<p>Belum ada bot terdaftar.</p>@endforelse
@if($connectionEnabled&&$selected->status==='DRAFT')
<form method="post" action="/admin/bot/register" autocomplete="off">@csrf<input type="hidden" name="business_id" value="{{ $selected->id }}"><label>Token bot baru<input type="password" name="bot_token" maxlength="130" autocomplete="new-password" required></label><label class="checkline"><input type="checkbox" name="fresh" value="1" required>Bot baru khusus Business Platform, bukan Original atau V2</label><button>Verifikasi Identitas Bot</button></form>
@else<p>Koneksi bot terkunci sampai lingkungan terpisah disetujui.</p>@endif
<h2 class="bp-space">Preview menu Telegram</h2><p>Simulasi tersimpan, bukan antrean pesan. Pengiriman tetap OFF.</p>
@forelse($menuPreviews as $preview)
@php($p=json_decode($preview->payload,true))
<div class="telegram-preview"><small>{{ '@'.$preview->username }} · {{ $preview->mode }} · {{ $preview->updated_at }} UTC</small><div class="message-text">{{ $p['text']??'' }}</div>
@foreach($p['reply_markup']['inline_keyboard']??[] as $buttons)<div class="bp-preview-row">@foreach($buttons as $button)<span class="status-pill">{{ $button['text'] }}</span>@endforeach</div>@endforeach
</div>
@empty<p>Belum ada preview. Memerlukan webhook bot uji dan mode preview aktif.</p>@endforelse
<h2 class="bp-space">Verifikasi kepemilikan</h2>
@if($selected->status==='DRAFT')
@if($owners->isEmpty())
<form method="post" action="/admin/onboarding/owner">@csrf<input type="hidden" name="business_id" value="{{ $selected->id }}"><label>Telegram User ID<input name="owner_id" pattern="[1-9][0-9]{0,15}" inputmode="numeric" required></label><button>Tetapkan Pemilik</button></form>
@endif
@if($ownerLink)<div class="notice"><p>Link pribadi sekali pakai, berlaku 30 menit. Salin sekarang; tidak ditampilkan kembali.</p><input aria-label="Link verifikasi" readonly value="{{ $ownerLink }}"></div>@endif
@foreach($owners as $o)
@if($o->role==='OWNER'&&!$o->verified_at&&!$o->revoked_at)
@if($connectionEnabled&&$eligibleBots->isNotEmpty())
<form method="post" action="/admin/onboarding/invite">@csrf<input type="hidden" name="business_id" value="{{ $selected->id }}"><input type="hidden" name="owner_id" value="{{ $o->telegram_user_id }}"><div class="edit-grid"><label>Bot terverifikasi<select name="bot_id">@foreach($eligibleBots as $bot)<option value="{{ $bot->id }}">{{ $bot->username }}</option>@endforeach</select></label></div><button>Buat Link Verifikasi</button></form>
@else<p>Menunggu bot baru diverifikasi pada Tahap 05. Belum dapat membuat link.</p>@endif
@endif
@endforeach
@endif
@forelse($invites as $i)<p>Undangan · {{ $i->used_at?'Digunakan':($i->revoked_at?'Dicabut':(\Carbon\CarbonImmutable::parse($i->expires_at,'UTC')->isPast()?'Kedaluwarsa':'Menunggu')) }} · {{ $i->expires_at }} UTC</p>@empty<p>Belum ada undangan.</p>@endforelse
<p>Verifikasi pemilik tidak mengaktifkan bisnis, bot jualan, atau lisensi.</p><h2>Harga produk</h2>@forelse($offers as $o)<p>{{ $o->title }} · {{ $o->normal_amount??'Belum ditetapkan' }} {{ $o->currency }} · {{ $o->status }}</p>@empty<p>Belum ada penawaran. Harga nantinya diatur pemilik melalui bot.</p>@endforelse</section>@endif
@elseif($tab==='tambah')
<section class="panel"><h2>Identitas bisnis</h2><form method="post" action="/admin/bisnis">@csrf<div class="edit-grid"><label>Nama bisnis<input name="name" value="{{ old('name') }}" maxlength="160" required></label><label>Slug bisnis<input name="slug" value="{{ old('slug') }}" pattern="[a-z0-9][a-z0-9-]{2,79}" required></label><label>Jenis bisnis<select name="kind"><option value="PARTNER" @selected(old('kind')==='PARTNER')>Mitra</option><option value="FIRST_PARTY" @selected(old('kind')==='FIRST_PARTY')>Bisnis Saya</option></select></label><label>Telegram ID pemilik (opsional)<input name="owner_id" value="{{ old('owner_id') }}" inputmode="numeric" pattern="[1-9][0-9]{0,15}"></label><label>Katalog<select name="catalog_id" required>@foreach($catalogs as $c)<option value="{{ $c->id }}" @selected(old('catalog_id')===$c->id)>{{ $c->title }}</option>@endforeach</select></label><label>Durasi lisensi (hari)<input name="days" type="number" min="1" max="3650" value="{{ old('days',30) }}" required></label></div><p>Draft saja. Tidak membuat bot, tidak mengirim pesan, dan tidak mengaktifkan lisensi.</p><button>Simpan Draft Bisnis</button></form></section>
@elseif($tab==='produk')
@include('business.central-products')
@elseif($tab==='materi')
@forelse($catalogs as $c)<section class="panel"><div class="panel-head"><h2>{{ $c->title }}</h2><span class="status-pill">{{ $c->status }}</span></div><div class="metric-grid"><article><p class="tag">Target</p><strong>{{ $c->expected_episodes }}</strong></article><article><p class="tag">Terimport</p><strong>{{ $c->imported }}</strong></article><article><p class="tag">Terbit</p><strong>{{ $c->published }}</strong></article></div><a class="action-link" href="/admin?menu=materi&amp;katalog={{ $c->id }}">Lihat episode</a></section>@empty<p>Belum ada katalog.</p>@endforelse
@if(request()->has('katalog'))<section class="panel"><h2>Daftar episode</h2><div class="table-scroll"><table><thead><tr><th>EPS</th><th>Judul</th><th>Pilar</th><th>Revisi</th><th>Status</th></tr></thead><tbody>@forelse($episodes as $e)<tr><td>{{ str_pad((string)$e->episode,3,'0',STR_PAD_LEFT) }}</td><td>{{ $e->title }}</td><td>{{ $e->pillar }}</td><td>{{ $e->revision }}</td><td>{{ $e->published_at?'Terbit':'Draft' }}</td></tr>@empty<tr><td colspan="5">Materi Original belum diimpor.</td></tr>@endforelse</tbody></table></div></section>@endif
@elseif($tab==='lisensi')
<section class="panel"><h2>Lisensi per bisnis</h2><div class="table-scroll"><table><thead><tr><th>Bisnis</th><th>Katalog</th><th>Status</th><th>Berakhir (UTC)</th><th>Durasi draft</th></tr></thead><tbody>@forelse($licenses as $l)<tr><td>{{ $l->name }}</td><td>{{ $l->title }}</td><td>{{ $l->status }}</td><td>{{ $l->expires_at }}</td><td>@if($l->status==='DRAFT')<form class="bp-inline" method="post" action="/admin/lisensi/draft">@csrf<input type="hidden" name="business_id" value="{{ $l->business_id }}"><input type="hidden" name="catalog_id" value="{{ $l->catalog_id }}"><input aria-label="Durasi hari" name="days" type="number" min="1" max="3650" value="30" required><button>Simpan</button></form>@else — @endif</td></tr>@empty<tr><td colspan="5">Belum ada lisensi.</td></tr>@endforelse</tbody></table></div><div class="bp-pager">@if($licenses->previousPageUrl())<a class="action-link" href="{{ $licenses->previousPageUrl() }}">Sebelumnya</a>@endif {{ $licenses->currentPage() }} / {{ $licenses->lastPage() }} @if($licenses->nextPageUrl())<a class="action-link" href="{{ $licenses->nextPageUrl() }}">Berikutnya</a>@endif</div></section>
@include('business.license-sandbox')
@elseif($tab==='bot')
<section class="panel"><h2>Bot terdaftar</h2><div class="table-scroll"><table><thead><tr><th>Bisnis</th><th>Bot</th><th>ID</th><th>Status</th><th>Koneksi</th><th>Terakhir cek (UTC)</th><th>Antrean</th></tr></thead><tbody>@forelse($bots as $b)<tr><td>{{ $b->name }}</td><td>{{ $b->username }}</td><td>{{ $b->telegram_bot_id }}</td><td>{{ $b->status }}</td><td>{{ $b->connection_state??'REVIEW' }}</td><td>{{ $b->checked_at??'—' }}</td><td>{{ $b->pending_updates??'—' }}</td></tr>@empty<tr><td colspan="7">Belum ada bot. Aktivasi belum dibuka.</td></tr>@endforelse</tbody></table></div><div class="bp-pager">@if($bots->previousPageUrl())<a class="action-link" href="{{ $bots->previousPageUrl() }}">Sebelumnya</a>@endif {{ $bots->currentPage() }} / {{ $bots->lastPage() }} @if($bots->nextPageUrl())<a class="action-link" href="{{ $bots->nextPageUrl() }}">Berikutnya</a>@endif</div></section>
@elseif($tab==='statistik')
@include('business.reports-sandbox')
@elseif($tab==='pembayaran')
@include('business.payment-sandbox')
@elseif($tab==='cs')
@include('business.cs')
@elseif($tab==='scheduler')
@include('business.scheduler-sandbox')
@elseif($tab==='monitor')
<section class="panel"><h2>Aktivitas sistem</h2><p>Worker Telegram dan pembayaran: OFF.</p><div class="table-scroll"><table><thead><tr><th>Bisnis</th><th>Aktivitas</th><th>Waktu (UTC)</th></tr></thead><tbody>@forelse($audits as $a)<tr><td>{{ $a->name }}</td><td>{{ $a->action }}</td><td>{{ $a->created_at }}</td></tr>@empty<tr><td colspan="3">Belum ada aktivitas.</td></tr>@endforelse</tbody></table></div></section>
@elseif(in_array($tab,\App\Http\MergerOperations::MENUS,true))
@include('business.merger-operations')
@elseif($tab==='pengaturan')
<section class="panel"><h2>Konfigurasi platform</h2><dl class="settings-grid"><div><dt>Mode</dt><dd>Business development</dd></div><div><dt>Pengiriman</dt><dd>Terkunci</dd></div><div><dt>Pembayaran</dt><dd>Terkunci</dd></div><div><dt>Database</dt><dd>Business Platform</dd></div></dl></section>
@else
<section class="panel"><h2>{{ $menus[$tab] }}</h2><div class="empty">Modul belum aktif. Tidak ada angka transaksi atau laporan simulasi yang ditampilkan sebagai data nyata.</div></section>
@endif
</main></body></html>
