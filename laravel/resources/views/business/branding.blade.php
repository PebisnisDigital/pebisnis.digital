<!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Personalisasi Bot | V3</title><link rel="stylesheet" href="/admin.css"><link rel="stylesheet" href="/business.css"></head><body><main class="workspace"><header class="topbar"><a href="/admin?menu={{ $business->kind==='FIRST_PARTY'?'saya':'mitra' }}&amp;bisnis={{ $business->id }}">Kembali ke bisnis</a><span>SUPERADMIN · PREVIEW</span></header>
<section class="panel"><h1>Personalisasi Bot</h1><p>{{ $business->name }} · {{ '@'.$bot->username }} · Revisi lokal {{ $revision }}</p>
<p>Perubahan lokal saja. Profil Telegram asli dan pengiriman pesan tetap terkunci.</p>
@if(session('notice'))<p role="status">{{ session('notice') }}</p>@endif
@foreach($errors->all() as $error)<p class="error">{{ $error }}</p>@endforeach
@if(!empty($profile['photo']))<img width="128" height="128" alt="Foto profil tersimpan" src="/admin/mitra/{{ $business->id }}/bot/{{ $bot->id }}/branding/photo">@endif
<form method="post" enctype="multipart/form-data" action="/admin/mitra/{{ $business->id }}/bot/{{ $bot->id }}/branding">@csrf
<div class="edit-grid">
<label>Nama tampilan bot<input name="bot_name" maxlength="64" required value="{{ old('bot_name',$profile['bot_name']??mb_substr($business->name,0,64)) }}"></label>
<label>Nama bisnis yang ditampilkan<input name="business_name" maxlength="160" required value="{{ old('business_name',$profile['business_name']??$business->name) }}"></label>
<label>Deskripsi panjang<textarea name="description" maxlength="512">{{ old('description',$profile['description']??'') }}</textarea></label>
<label>Deskripsi singkat<textarea name="short_description" maxlength="120">{{ old('short_description',$profile['short_description']??'') }}</textarea></label>
<label>Pesan sambutan<textarea name="welcome" maxlength="1000" required>{{ old('welcome',$profile['welcome']??'Selamat datang! Materi Pebisnis Digital 365 episode.') }}</textarea></label>
<label>Foto profil JPG/PNG<input type="file" name="photo" accept="image/jpeg,image/png"></label>
</div><p>Foto maksimal 2 MB, 64–2048 piksel, dipotong tengah menjadi JPG 512×512. Kosongkan agar foto lama tetap.</p><button>Buat Preview</button></form></section>
@if($preview)<section class="panel"><h2>Preview perubahan</h2>
@if(!empty($preview['profile']['photo']))<img width="128" height="128" alt="Preview foto" src="data:image/jpeg;base64,{{ $preview['profile']['photo'] }}">@endif
<pre>{{ \App\Support\Business\Branding::previewText($preview['profile']) }}</pre>
<form method="post" action="/admin/mitra/{{ $business->id }}/bot/{{ $bot->id }}/branding/confirm">@csrf<input type="hidden" name="nonce" value="{{ $preview['nonce'] }}"><label><input type="checkbox" name="confirm" value="1" required>Setujui perubahan lokal saja.</label><button>Konfirmasi Branding</button></form></section>@endif
</main></body></html>
