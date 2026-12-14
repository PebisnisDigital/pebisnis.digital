<aside class="sidebar"><a class="clean-brand" href="/admin" aria-label="PEBISNIS.DIGITAL Dashboard"><span class="clean-mark">P.</span><span>PEBISNIS<small>.DIGITAL</small></span></a>
<nav class="menu-nav" aria-label="Navigasi Superadmin">
@foreach([
['dashboard','Dashboard','/admin','M3 3h7v7H3z M14 3h7v7h-7z M3 14h7v7H3z M14 14h7v7h-7z'],
['materi','Materi','/admin?menu=materi','M4 19V5a2 2 0 0 1 2-2h14v18H6a2 2 0 0 1 0-4h14 M8 7h8 M8 11h6'],
['member','Member','/admin?menu=member','M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2 M9 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8 M17 11a4 4 0 0 0 0-8 M22 21v-2a4 4 0 0 0-4-4'],
['mitra','Mitra','/admin/modul?menu=mitra','M3 21V7l9-4 9 4v14 M9 21v-6h6v6 M7 9h2 M15 9h2 M2 21h20'],
['bot','Bot','/admin/modul?menu=bot','M12 3v3 M5 7h14a2 2 0 0 1 2 2v9H3V9a2 2 0 0 1 2-2z M8 12h.01 M16 12h.01 M8 16h8 M1 12h2 M21 12h2'],
['transaksi','Transaksi','/admin/modul?menu=transaksi','M3 5h18v14H3z M3 10h18 M7 15h4'],
['cs','Customer Service','/admin/modul?menu=cs','M21 11a9 9 0 0 1-9 9 9 9 0 0 1-4-.9L3 21l1.9-5A9 9 0 1 1 21 11z M8 11h.01 M12 11h.01 M16 11h.01'],
['broadcast','Broadcast','/admin/modul?menu=broadcast','M3 9v6h4l11 5V4L7 9z M7 15l2 6h3l-2-5 M21 9v6'],
['statistik','Statistik','/admin/modul/analytics','M3 3v18h18 M7 16v-4 M12 16V8 M17 16V4'],
['pengaturan','Pengaturan','/admin?menu=pengaturan','M12 8a4 4 0 1 0 0 8 4 4 0 0 0 0-8 M10 2h4l1 3 3 1 3-1 2 4-2 2v2l2 2-2 4-3-1-3 1-1 3h-4l-1-3-3-1-3 1-2-4 2-2v-2L1 9l2-4 3 1 3-1z']
] as [$key,$label,$url,$d])
<a href="{{ $url }}" @if($tab===$key) aria-current="page" @endif title="{{ $label }}"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.65" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="{{ $d }}"/></svg><span>{{ $label }}</span></a>
@endforeach
</nav><div class="clean-side-bottom"><a href="/" title="Landing page"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><path d="M5 12h14 M13 6l6 6-6 6"/></svg><span>Landing page</span></a></div></aside>