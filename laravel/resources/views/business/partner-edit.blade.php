<!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Edit Bisnis | PEBISNIS.DIGITAL</title><link rel="stylesheet" href="/admin.css"><link rel="stylesheet" href="/business.css"></head><body><main class="workspace"><header class="topbar"><a href="/admin?menu={{ $partnerValues['kind']==='FIRST_PARTY'?'saya':'mitra' }}&amp;bisnis={{ $partnerId }}">Kembali ke bisnis</a><span class="role">SUPERADMIN · DEVELOPMENT</span></header>
@foreach($errors->all() as $error)<p class="error" role="alert">{{ $error }}</p>@endforeach
<section class="panel"><a class="bp-primary" href="/admin/mitra/{{ $partnerId }}/user-id">AMBIL USER ID / STATUS VERIFIKASI</a></section>
@include('business.partner-form')
</main></body></html>
