<section class="panel"><h2>{{ $partnerId?'Edit Profil Bisnis':'Tambah Bisnis / Mitra' }}</h2>
<form method="post" action="{{ $partnerId?'/admin/mitra/'.$partnerId:'/admin/mitra' }}" autocomplete="off">
@csrf
<h3>Identitas</h3>
<div class="edit-grid">
<label>Nama bisnis<input name="name" required maxlength="160" value="{{ old('name',$partnerValues['name']) }}"></label>
@if(!$partnerId)
<label>Slug bisnis<input name="slug" required pattern="[a-z0-9][a-z0-9-]{2,79}" value="{{ old('slug',$partnerValues['slug']) }}"></label>
<label>Jenis bisnis<select name="kind"><option value="PARTNER" @selected(old('kind',$partnerValues['kind'])==='PARTNER')>Mitra</option><option value="FIRST_PARTY" @selected(old('kind',$partnerValues['kind'])==='FIRST_PARTY')>Bisnis Saya</option></select></label>
@endif
<label>Nama pemilik / kontak<input name="contact_name" required maxlength="160" value="{{ old('contact_name',$partnerValues['contact_name']) }}"></label>
<label>Nomor WhatsApp<input name="whatsapp" inputmode="tel" maxlength="19" value="{{ old('whatsapp',$partnerValues['whatsapp']) }}"></label>
<label>Nomor Telegram<input name="telegram_phone" inputmode="tel" maxlength="19" value="{{ old('telegram_phone',$partnerValues['telegram_phone']) }}"></label>
<label>Username Telegram<input name="telegram_username" maxlength="33" value="{{ old('telegram_username',$partnerValues['telegram_username']) }}"></label>
<label>Telegram User ID<input name="owner_id" inputmode="numeric" pattern="[1-9][0-9]{0,15}" value="{{ old('owner_id',$partnerValues['owner_id']) }}" @if($ownerLocked) readonly @endif></label>
</div><p>Telegram User ID boleh kosong. Penetapan ID tidak otomatis memberi akses OWNER; verifikasi dilakukan pada tahap berikutnya.</p>
<h3>Bot Telegram — persiapan</h3><div class="edit-grid">
<label>Nama tampilan bot<input name="bot_name" maxlength="128" value="{{ old('bot_name',$partnerValues['bot_name']) }}"></label>
<label>Username bot<input name="bot_username" maxlength="33" value="{{ old('bot_username',$partnerValues['bot_username']) }}"></label>
<label>Token BotFather<input type="password" name="bot_token" maxlength="130" autocomplete="new-password" placeholder="{{ $secretFlags['bot_token']?'Tersimpan — kosongkan agar tetap':'Belum diisi' }}"></label>
</div><p>Token disimpan terenkripsi. Belum memanggil Telegram, tidak mengubah bot atau webhook.</p>
<h3>Rekening pembayaran</h3><div class="edit-grid">
<label>Nama bank<input name="bank_name" maxlength="100" value="{{ old('bank_name',$partnerValues['bank_name']) }}"></label>
<label>Atas nama<input name="bank_holder" maxlength="160" value="{{ old('bank_holder',$partnerValues['bank_holder']) }}"></label>
<label>Nomor rekening<input type="password" name="bank_account" inputmode="numeric" maxlength="34" autocomplete="new-password" placeholder="{{ $secretFlags['bank_account']?'Tersimpan — kosongkan agar tetap':'Belum diisi' }}"></label>
</div>
<h3>BuatQRIS — konfigurasi draft</h3><div class="edit-grid">
<label>Account ID BuatQRIS<input name="qris_merchant" maxlength="160" value="{{ old('qris_merchant',$partnerValues['qris_merchant']) }}"></label>
<label>Secret Token<input type="password" name="qris_api_key" maxlength="2048" autocomplete="new-password" placeholder="{{ $secretFlags['qris_api_key']?'Tersimpan — kosongkan agar tetap':'Belum diisi' }}"></label>
<label>Signing Secret<input type="password" name="qris_webhook_secret" maxlength="2048" autocomplete="new-password" placeholder="{{ $secretFlags['qris_webhook_secret']?'Tersimpan — kosongkan agar tetap':'Belum diisi' }}"></label>
</div><p>Belum diverifikasi ke provider. Tidak dapat memproses pembayaran.</p>
<h3>Harga dan lisensi</h3><div class="edit-grid">
<div><strong>Produk pusat</strong><p>Pebisnis Digital · 365 Episode (tetap)</p></div>
<label>Harga awal (Rp)<input type="number" name="initial_price" min="1" max="999999999" value="{{ old('initial_price',$partnerValues['initial_price']) }}"></label>
<label>Durasi lisensi (hari)<input name="days" type="number" min="1" max="3650" @if(!$partnerId) required @endif value="{{ old('days',$partnerValues['days']) }}"></label>
</div>
@if($partnerId)<p>Lisensi: {{ $licenseStatus??'Belum tersedia' }} · Berakhir: {{ $licenseExpires??'—' }} UTC. Kosongkan durasi untuk mempertahankan tanggal.</p>@endif
<p>Harga awal adalah konfigurasi draft; belum menjadi penawaran aktif. Pengiriman dan pembayaran LIVE tetap terkunci.</p>
<button>Simpan Profil Bisnis</button>
</form></section>
