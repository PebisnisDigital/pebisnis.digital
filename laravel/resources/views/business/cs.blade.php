@php
 $selected=$csThread!==null;
 $listUrl='/admin?'.http_build_query(array_filter(['menu'=>'cs','bisnis'=>$csFilters['bisnis']??null,'bot'=>$csFilters['bot']??null,'status'=>$csFilters['status']??null]));
@endphp
<div class="tg-cs" data-cs-layout="telegram">
<div class="tg-chat-window {{ $selected?'tg-has-thread':'tg-no-thread' }}">
<aside class="tg-inbox" aria-label="Daftar percakapan">
<header class="tg-inbox-head"><div><h2>Pesan</h2><small>{{ $csInbox->total() }} percakapan</small></div><a class="tg-icon-button" href="{{ $listUrl }}" title="Muat ulang inbox" aria-label="Muat ulang inbox">↻</a></header>
<details class="tg-filters"><summary>Filter bisnis, bot, status</summary>
<form method="get" action="/admin"><input type="hidden" name="menu" value="cs">
<label>Bisnis<select name="bisnis"><option value="">Semua bisnis</option>@foreach($csBusinesses as $b)<option value="{{ $b->id }}" @selected(($csFilters['bisnis']??'')===$b->id)>{{ $b->name }}</option>@endforeach</select></label>
<label>Bot<select name="bot"><option value="">Semua bot</option>@foreach($csBots as $b)<option value="{{ $b->id }}" @selected(($csFilters['bot']??'')===$b->id)>{{ $b->name }} · {{ '@'.$b->username }}</option>@endforeach</select></label>
<label>Status<select name="status"><option value="">Semua status</option>@foreach(['OPEN'=>'Terbuka','WAITING'=>'Menunggu','CLOSED'=>'Selesai'] as $k=>$v)<option value="{{ $k }}" @selected(($csFilters['status']??'')===$k)>{{ $v }}</option>@endforeach</select></label>
<div class="tg-filter-actions"><button>Filter</button><a href="/admin?menu=cs">Reset</a></div></form></details>
<div class="tg-thread-list">
@forelse($csInbox as $t)
@php($active=$selected&&$csThread->id===$t->id)
<a class="tg-thread {{ $active?'tg-active':'' }}" @if($active) aria-current="page" @endif href="/admin?menu=cs&amp;bisnis={{ $t->business_id }}&amp;bot={{ $t->bot_id }}&amp;thread={{ $t->id }}">
<span class="tg-avatar" aria-hidden="true">{{ mb_strtoupper(mb_substr(trim($t->display_name)?:'P',0,1)) }}</span>
<span class="tg-thread-info"><strong>{{ $t->display_name }}</strong><small>{{ '@'.$t->username }}</small><small>{{ $t->business_name }}</small></span>
<span class="tg-thread-meta"><time>{{ \Illuminate\Support\Carbon::parse($t->updated_at,'UTC')->timezone('Asia/Jakarta')->format('H:i') }}</time>@if($t->unread>0)<b class="tg-unread">{{ $t->unread }}</b>@endif<span>{{ ['OPEN'=>'Terbuka','WAITING'=>'Menunggu','CLOSED'=>'Selesai'][$t->status]??$t->status }}</span></span>
</a>
@empty<div class="tg-empty-list"><span aria-hidden="true">☏</span><strong>Belum ada pesan</strong><small>Percakapan akan tampil di sini.</small></div>@endforelse
</div>
@if($csInbox->lastPage()>1)<div class="tg-pager">@if($csInbox->previousPageUrl())<a href="{{ $csInbox->previousPageUrl() }}">‹ Sebelumnya</a>@endif <span>{{ $csInbox->currentPage() }}/{{ $csInbox->lastPage() }}</span> @if($csInbox->nextPageUrl())<a href="{{ $csInbox->nextPageUrl() }}">Berikutnya ›</a>@endif</div>@endif
</aside>
<section class="tg-conversation" aria-label="Percakapan aktif">
@if($selected)
<header class="tg-chat-header"><a class="tg-mobile-back" href="{{ $listUrl }}" aria-label="Kembali ke daftar pesan">‹</a><span class="tg-avatar" aria-hidden="true">{{ mb_strtoupper(mb_substr(trim($csThread->display_name)?:'P',0,1)) }}</span><div class="tg-recipient"><h2>{{ $csThread->display_name }}</h2><small>{{ '@'.$csThread->username }} · {{ $csThread->business_name }}</small></div>
<details class="tg-chat-options"><summary aria-label="Pilihan percakapan">⋯</summary><div class="tg-options-content"><strong>Informasi pelanggan</strong><p>Telegram ID: {{ $csThread->telegram_user_id }}</p><p>Member: {{ $csMember?->paid_status??'Belum terdaftar' }} · {{ $csMember?->status??'—' }}</p>@foreach($csProgress as $p)<p>{{ $p->title }} · {{ $p->origin==='UNKNOWN'?'Progres belum diverifikasi':'EPS '.$p->last_completed }} · {{ $p->state }}</p>@endforeach
<form method="post" action="/admin/cs/status">@csrf<input type="hidden" name="business_id" value="{{ $csThread->business_id }}"><input type="hidden" name="bot_id" value="{{ $csThread->bot_id }}"><input type="hidden" name="thread_id" value="{{ $csThread->id }}"><button name="status" value="READ" class="secondary-button">Tandai dibaca</button><button name="status" value="WAITING" class="secondary-button">Menunggu</button>@if($csThread->status==='CLOSED')<button name="status" value="OPEN" class="secondary-button">Buka lagi</button>@else<button name="status" value="CLOSED" class="secondary-button">Selesaikan</button>@endif</form></div></details></header>
<div class="tg-chat-history" role="region" aria-label="Riwayat pesan" tabindex="0">
@if($csMessages->nextPageUrl())<a class="tg-date" href="{{ $csMessages->nextPageUrl() }}">Pesan lebih lama ↑</a>@endif
@php($previousDay=null)
@forelse(collect($csMessages->items())->reverse() as $m)
@php($at=\Illuminate\Support\Carbon::parse($m->created_at,'UTC')->timezone('Asia/Jakarta'))
@if($previousDay!==$at->format('Y-m-d'))<div class="tg-date">{{ $at->format('d/m/Y') }}</div>@php($previousDay=$at->format('Y-m-d'))@endif
<div class="tg-bubble {{ $m->direction==='OUT'?'tg-out':'tg-in' }}"><div class="message-text">{{ $m->body }}</div>@if(in_array($m->kind,['PHOTO','DOCUMENT']))<small>Lampiran {{ $m->kind }} · belum dapat diunduh</small>@endif<div class="tg-message-time"><time>{{ $at->format('H:i') }} WIB</time>@if($m->direction==='OUT')<span>Simulasi · tidak terkirim</span>@endif</div></div>
@empty<div class="tg-empty-chat">Belum ada pesan di percakapan ini.</div>@endforelse
@if($csMessages->previousPageUrl())<a class="tg-date" href="{{ $csMessages->previousPageUrl() }}">Pesan lebih baru ↓</a>@endif
</div>
<div class="tg-composer">
@if($csEnabled&&$csThread->status!=='CLOSED')
<form action="/admin/cs/reply" method="post">@csrf<input type="hidden" name="business_id" value="{{ $csThread->business_id }}"><input type="hidden" name="bot_id" value="{{ $csThread->bot_id }}"><input type="hidden" name="thread_id" value="{{ $csThread->id }}"><input type="hidden" name="request_id" value="{{ $csRequestId }}">
<div class="tg-reply-target">Ke <strong>{{ $csThread->display_name }}</strong> via <strong>{{ '@'.$csThread->username }}</strong></div>
<details class="tg-quick-reply"><summary>Balasan cepat</summary><label>Template<select name="template_id"><option value="">Pilih template jika teks kosong</option>@foreach($csTemplates as $t)<option value="{{ $t->id }}">{{ $t->title }}</option>@endforeach</select></label></details>
<div class="tg-write-row"><textarea name="body" rows="2" maxlength="4096" aria-label="Tulis pesan" placeholder="Tulis pesan…">{{ old('body') }}</textarea><button class="tg-send" type="submit" aria-label="Simpan balasan simulasi" title="Simpan balasan simulasi"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M22 2 7 17 M22 2 15 22 7 17 2 9z"/></svg></button></div>
<small class="tg-mode">Mode uji · balasan tidak dikirim ke Telegram.</small></form>
@else<p>{{ $csThread->status==='CLOSED'?'Percakapan selesai. Buka lagi melalui menu ⋯.':'Balasan belum aktif.' }}</p>@endif
</div>
@else<div class="tg-empty-conversation"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 11.5a9 9 0 0 1-9 9 9 9 0 0 1-4-.9L3 21l1.9-5A9 9 0 1 1 21 11.5z M8 11h.01 M12 11h.01 M16 11h.01"/></svg><h2>Pilih percakapan</h2><p>Pesan dan balasan tampil di sini.</p></div>@endif
</section></div>
<details class="tg-template-manager"><summary>Kelola template balasan</summary><section class="panel"><h2>Template balasan</h2>@foreach($csTemplates as $t)<details><summary>{{ $t->title }}</summary><form action="/admin/cs/template" method="post">@csrf<input type="hidden" name="id" value="{{ $t->id }}"><label>Judul<input name="title" value="{{ $t->title }}" maxlength="100" required></label><label>Isi<textarea name="body" maxlength="4096" required>{{ $t->body }}</textarea></label><label>Status<select name="active"><option value="1">Aktif</option><option value="0">Nonaktif</option></select></label><button>Simpan Template</button></form></details>@endforeach
<form method="post" action="/admin/cs/template">@csrf<input type="hidden" name="active" value="1"><label>Judul baru<input name="title" maxlength="100" required></label><label>Isi<textarea name="body" maxlength="4096" required></textarea></label><button>Tambah Template</button></form></section></details>
</div>
