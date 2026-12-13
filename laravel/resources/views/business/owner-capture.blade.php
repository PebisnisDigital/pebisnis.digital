<!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Telegram User ID | PEBISNIS.DIGITAL</title><link rel="stylesheet" href="/admin.css"><link rel="stylesheet" href="/business.css"><script src="/owner-capture.js" defer></script></head><body><main class="workspace">
<header class="topbar"><a href="/admin?menu={{ $business->kind==='FIRST_PARTY'?'saya':'mitra' }}&amp;bisnis={{ $business->id }}">Kembali ke bisnis</a><span class="role">SUPERADMIN · DEVELOPMENT</span></header>
<section class="panel"><h1>Ambil User ID Telegram</h1><h2>{{ $business->name }}</h2>
@if(session('notice'))<p class="notice" role="status">{{ session('notice') }}</p>@endif
@foreach($errors->all() as $error)<p class="error" role="alert">{{ $error }}</p>@endforeach
<p>1. Buat link. 2. Kirim secara pribadi. 3. Mitra tekan START. 4. Periksa identitas, lalu setujui.</p>
<p>OWNER: @if($owner) {{ $owner->telegram_user_id }} · {{ $owner->verified_at?'Disetujui':'Belum disetujui' }} @else Belum ditetapkan @endif</p>
@if($canIssue)
<form method="post" action="/admin/mitra/{{ $business->id }}/user-id">@csrf
<label>Bot verifikasi<select name="bot_id" required>@foreach($bots as $bot)<option value="{{ $bot['id'] }}">{{ '@'.$bot['username'] }}</option>@endforeach</select></label>
<p>Link berlaku 30 menit, sekali pakai. Link baru membatalkan permintaan lama yang belum disetujui.</p><button>AMBIL USER ID</button></form>
@else
<p>Link belum tersedia. Dibutuhkan bisnis draft, bot baru yang terhubung dan diizinkan, serta OWNER yang belum disetujui. Koneksi bot disiapkan pada Tahap 09.</p>
@endif
@if($captureLink)
<div class="notice"><label>Link pribadi (ditampilkan sekali)<input id="capture-link" readonly value="{{ $captureLink }}"></label><button type="button" id="capture-copy">Salin Link</button><p id="capture-copy-status" role="status">Salin sekarang. Jangan bagikan ke grup atau publik.</p></div>
@endif
<p><a class="action-link" href="/admin/mitra/{{ $business->id }}/user-id">Perbarui Status</a></p>
</section>
<section class="panel"><h2>Riwayat verifikasi</h2>
@forelse($captures as $c)
<div class="panel"><strong>{{ ['PENDING'=>'Menunggu START','CLAIMED'=>'Menunggu persetujuan','APPROVED'=>'Disetujui','REVOKED'=>'Dibatalkan','EXPIRED'=>'Kedaluwarsa'][$c->display_status] }}</strong>
<p>Link berakhir: {{ $c->expires_at }} UTC</p>
@if($c->expected_user_id)<p>User ID yang diharapkan: {{ $c->expected_user_id }}</p>@endif
@if($c->claimed_user_id)<p>User ID diterima: <strong>{{ $c->claimed_user_id }}</strong> · {{ $c->claimed_username?'@'.$c->claimed_username:'Tanpa username' }}</p><p>Waktu klaim: {{ $c->claimed_at }} UTC</p>@endif
@if($c->display_status==='CLAIMED')
<p>Persetujuan berakhir: {{ $c->approval_expires_at }} UTC. Cocokkan dengan kontak mitra melalui jalur yang sudah dikenal sebelum menyetujui.</p>
<form method="post" action="/admin/mitra/{{ $business->id }}/user-id/{{ $c->id }}/approve">@csrf<input type="hidden" name="user_id" value="{{ $c->claimed_user_id }}"><label class="checkline"><input type="checkbox" name="confirm" value="1" required>Saya sudah memastikan ini akun Telegram mitra yang benar.</label><button>SETUJUI OWNER</button></form>
@endif
@if(in_array($c->status,['PENDING','CLAIMED'],true))
<form method="post" action="/admin/mitra/{{ $business->id }}/user-id/{{ $c->id }}/revoke">@csrf<button class="secondary-button">Batalkan Permintaan</button></form>
@endif
</div>
@empty<p>Belum ada permintaan verifikasi.</p>@endforelse
</section></main></body></html>
