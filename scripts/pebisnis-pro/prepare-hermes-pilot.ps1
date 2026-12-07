# Read-only local preflight and pilot briefs. No gateway changes, model calls, or database writes.
param([switch]$PrepareProfiles)
$ErrorActionPreference = 'Stop'
if (-not (Get-Command hermes -ErrorAction SilentlyContinue)) {
    throw 'Hermes CLI tidak ditemukan di PATH. Jalankan dari PowerShell yang biasa dipakai untuk Hermes.'
}
Write-Host '=== PEBISNIS.DIGITAL - HERMES PILOT ==='
& hermes --version
if ($LASTEXITCODE -ne 0) { throw 'Hermes version check failed.' }
& hermes profile list
if ($LASTEXITCODE -ne 0) { throw 'Hermes profile list failed.' }
$roles = [ordered]@{
    'pd-manager' = 'Buat prioritas hari pertama untuk komunitas bisnis digital FREE dan PRO. Target contoh 100 pendaftaran dan 5 upgrade; target bukan hasil. Susun 6 tugas dan KPI. Jangan membuat angka aktual palsu.'
    'pd-hunter' = 'Buat 10 keyword pencarian calon member di Threads dan 3 draft respons edukatif. Ini riset awal tanpa penelusuran: jangan mengklaim menemukan calon pembeli nyata.'
    'pd-marketer' = 'Buat 3 konten Threads TOFU untuk pemula bisnis digital, dengan ajakan bergabung komunitas gratis. Jangan mengarang link.'
    'pd-educator' = 'Buat satu latihan bisnis 15 menit untuk pemula dan satu pertanyaan diskusi. Jangan mengarang isi episode kurikulum.'
    'pd-closer' = 'Buat FAQ dan 3 respons untuk member yang secara sukarela bertanya tentang PRO. Harga Rp99.000 masih usulan. Jangan menjanjikan penghasilan.'
    'pd-affiliate' = 'Buat 3 draft Status WA yang mengajak belajar bisnis gratis. Komisi FREE 20% dan PRO 50% untuk penjualan PRO terverifikasi. Tidak ada komisi dari pendaftaran gratis.'
}
$base = Join-Path $env:LOCALAPPDATA 'pebisnis-digital-pilot'
New-Item -ItemType Directory -Path $base -Force | Out-Null
foreach ($role in $roles.Keys) {
    $brief = @"
Anda adalah $role untuk PEBISNIS.DIGITAL.
MODE PILOT: DRAFT SAJA. Jawab bahasa Indonesia sederhana. Tidak boleh memanggil tool, membuka akun, mengirim pesan, mempublikasikan, mengubah file proyek, mengakses data member, pembayaran atau bot.
Tugas: $($roles[$role])
Keluaran: judul, draft, catatan untuk CEO. Bedakan usulan dari data aktual.
"@
    $file = Join-Path $base "$role.txt"
    if (-not (Test-Path -LiteralPath $file)) {
        Set-Content -LiteralPath $file -Value $brief -Encoding UTF8
    }
}
if ($PrepareProfiles) {
    Write-Host 'Buat hanya profil baru yang belum ada. Jangan clone profil lama.'
    Write-Host 'Periksa daftar di atas. Enter untuk melewati profil yang sudah ada.'
    foreach ($role in $roles.Keys) {
        $answer = Read-Host "Buat profil $role ? [y/N]"
        if ($answer -eq 'y') {
            & hermes profile create $role
            if ($LASTEXITCODE -ne 0) { throw "Profile creation failed for $role; stop for review." }
        }
    }
}
Write-Host "Brief pilot tersimpan di $base"
Write-Host 'Profil Pak Haji tidak diubah. Tidak ada gateway, cron atau panggilan AI yang dijalankan.'
Write-Host 'Untuk uji MANAGER: konfigurasi model pada profil pd-manager, nonaktifkan semua tool/MCP dan periksa isolasi; buka chat profil itu lalu salin brief pd-manager.txt.'
