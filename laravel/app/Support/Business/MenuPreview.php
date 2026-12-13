<?php
declare(strict_types=1);
namespace App\Support\Business;
use Illuminate\Support\Facades\DB;
final class MenuPreview{
 public static function enabled():bool{return BotConnection::enabled()&&config('business.menu_preview')===true;}
 public static function process(string $botId,string $secret,array $update):void{
  if(!self::enabled())return;
  DB::transaction(function()use($botId,$secret,$update){
   $initial=DB::table('bp_bot')->where('id',$botId)->first(['business_id']);
   if(!$initial)return;
   $business=DB::table('bp_business')->where('id',$initial->business_id)->lockForUpdate()->first();
   $bot=DB::table('bp_bot')->where(['id'=>$botId,'business_id'=>$initial->business_id])->lockForUpdate()->first(['id','business_id','telegram_bot_id','status','connection_state','webhook_secret_hash']);
   if(!$business||!$bot||!BotConnection::approved((string)$bot->telegram_bot_id)||!BotConnectionPolicy::secretMatches($bot->webhook_secret_hash,$secret))return;
   $input=BotMenu::input($update,(int)$bot->telegram_bot_id);if(!$input)return;
   $actor=$input['actor'];$owner=DB::table('bp_owner')->where(['business_id'=>$business->id,'telegram_user_id'=>$actor])->lockForUpdate()->first();
   $role=BotMenu::role($bot,$business,$owner,$actor);if(!$role)return;
   $selection=BotMenu::resolve($role,$input);if(!$selection)return;
   $key=['business_id'=>$business->id,'bot_id'=>$bot->id,'mode'=>$selection['mode']];
   $prev=DB::table('bp_menu_preview')->where($key)->lockForUpdate()->first();
   // One latest preview per bot and mode, never a sendable outbox. Duplicate update ignored.
   if($prev&&((int)$prev->update_id===$input['update_id']||((int)$prev->update_id>$input['update_id']&&\Carbon\CarbonImmutable::parse($prev->updated_at,'UTC')->gt(now('UTC')->subDays(7)))))return;
   $text=self::text($business,$bot,$actor,$role,$selection['menu']);
   $payload=['text'=>$text,'reply_markup'=>self::keyboard($role,$selection['menu'])];
   DB::table('bp_menu_preview')->updateOrInsert($key,['actor_telegram_id'=>$actor,'update_id'=>$input['update_id'],'menu'=>$selection['menu'],'payload'=>json_encode($payload,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),'updated_at'=>now('UTC')]);
  });
 }
 public static function keyboard(string $role,string $menu):array{
  $keyboard=BotMenu::keyboard($role,$menu);
  if($menu==='home')foreach($keyboard['inline_keyboard'] as &$row)foreach($row as &$button){$k=substr($button['callback_data'],5);if((in_array($k,['acc','bank'],true)&&!ManualPayment::ready())||($k==='daily'&&!CentralContent::ready())||($k==='access'&&!BuyerAccess::ready())||(in_array($k,['broadcast','followup'],true)&&!Campaigns::ready())||($k==='notify'&&!Notifications::ready())||($k==='redaksi'&&!MessageTemplates::ready())||($k==='settings'&&!Branding::ready())||($k==='price'&&config('business.price_preview')!==true)||($k==='license'&&!LicenseSandbox::enabled())||(in_array($k,['reportdaily','reportweekly','reportmonthly'],true)&&!BusinessAnalytics::ready()))$button['text']='🔒 '.$button['text'];}unset($row,$button);
  return $keyboard;
 }
 private static function text(object $business,object $bot,int $actor,string $role,string $menu):string{
  $branding=Branding::current($business->id,$bot->id);
  $prefix="PREVIEW — PENGIRIMAN OFF\n".($branding['business_name']??$business->name)."\n\n";
  if($role!=='CUSTOMER'){
   if($menu==='home')return $prefix.($role==='OWNER'?'MENU OWNER':'MENU OPERATOR')."\nPilih menu bisnis. 🔒 berarti belum aktif. Data dan perubahan uji tidak berlaku untuk penjualan nyata.";
   if($menu==='license'){
    if($role!=='OWNER'||!LicenseSandbox::enabled())return $prefix.'🔒 Lisensi sandbox belum aktif.';
    $at=LicenseSandbox::clock($business->id);
    $terms=DB::table('bp_sb_license_term as t')->join('bp_catalog as c','c.id','=','t.catalog_id')->where('t.business_id',$business->id)->where('t.catalog_id',SingleProduct::ID)->get(['t.*','c.title']);
    $lines=$terms->map(fn($t)=>$t->title.' · '.LicenseSandboxPolicy::state($t,$at).' · berakhir '.\Carbon\CarbonImmutable::parse($t->expires_at,'UTC')->setTimezone('Asia/Jakarta')->format('d/m/Y H:i').' WIB')->all();
    return $prefix."Lisensi bisnis (uji)\n".($lines?implode("\n",$lines):'Belum ada lisensi uji.')."\nHubungi Admin Pusat untuk perpanjangan.";
   }
   if(in_array($menu,['reportdaily','reportweekly','reportmonthly'],true)){
    if($role!=='OWNER'||!BusinessAnalytics::ready())return $prefix.'🔒 Laporan belum siap.';
    return $prefix.BusinessAnalytics::reportText(BusinessAnalytics::report($business->id,substr($menu,6),new \DateTimeImmutable('now',new \DateTimeZone('UTC'))));
   }
   if(in_array($menu,['dashboard','members','sales'],true)){
    if(!BusinessAnalytics::ready())return $prefix.'🔒 Dashboard belum siap.';
    if($menu==='sales'&&$role!=='OWNER')return $prefix.'Akses ditolak.';
    $d=BusinessAnalytics::snapshot($business->id);
    $text=BusinessAnalytics::text($d,$role==='OWNER'&&$menu!=='members');
    if($menu==='sales'){
     $text.="\n5 invoice terakhir:";
     foreach(BusinessAnalytics::history($business->id,5) as $t)$text.="\n".$t->method.' · '.$t->state.' · '.BusinessAnalytics::rupiah((int)$t->amount).' · '.substr($t->id,0,8);
    }
    return $prefix.$text;
   }
   if($menu==='materials'&&CentralContent::ready()){$d=CentralContent::inventory();$s=CentralContent::settings($business->id,$bot->id);return $prefix.'Bank pusat: '.$d['available'].'/365 episode. Jadwal bot: '.$s['hour'].':00 WIB · '.($s['enabled']?'ON uji':'OFF').($role==='OWNER'?"\n/jadwalmateri JAM on|off":'');}
   if($menu==='materials'){
    $q=DB::table('bp_license as l')->join('bp_catalog as c','c.id','=','l.catalog_id')->where('l.business_id',$business->id)->where('l.catalog_id',SingleProduct::ID)->select('c.title','c.status','c.expected_episodes','l.status as license_status')->selectSub(DB::table('bp_episode_current as e')->whereColumn('e.catalog_id','c.id')->selectRaw('COUNT(*)'),'published')->limit(10)->get();
    $lines=$q->map(fn($c)=>$c->title.' — '.$c->published.'/'.$c->expected_episodes.' · '.$c->license_status)->all();
    return $prefix."Katalog bisnis\n".($lines?implode("\n",$lines):'Belum ada katalog.');
   }
   if($menu==='price'){
    if(!PriceSchedule::ready())return $prefix.'🔒 Modul harga belum siap.';
    $d=PriceSchedule::data($business->id);
    $text=PriceSchedule::text($d);
    if($d['status']==='INITIAL_DRAFT')$text.="\nHarga awal profil: Rp".number_format((int)$d['initial'],0,',','.');
    return $prefix.$text."\n".(config('business.price_preview')===true?'Uji: /harga IDR 150000 75000 7 atau /harga IDR 150000 75000 2026-12-20 08:00 2026-12-21 23:59. Jadwal mengikuti zona bisnis. /harga IDR 150000 tanpa promo.':'🔒 Pengubahan harga belum diaktifkan.');
   }
   if($menu==='bank'){
    if(!ManualPayment::ready())return $prefix.'🔒 Modul rekening belum siap.';
    $p=ManualPayment::bank($business->id);
    return $prefix.'Rekening draft: '.($p['name']??'Belum diisi').' · '.($p['masked']??'—')."\n/ rekening dengan format /rekening BANK|NAMA|NOMOR (data sintetis). /invoice untuk checkout uji. /qris buat atau /qris status untuk simulasi QRIS. Pembayaran LIVE terkunci.";
   }
   if($menu==='acc'&&ManualPayment::ready()){
    $rows=ManualPayment::rows($business->id)->where('status','PENDING')->take(10);$lines=$rows->map(fn($r)=>$r->id.' · Rp'.number_format($r->amount,0,',','.'))->all();
    return $prefix."ACC SANDBOX — pending dari 50 invoice terakhir:\n".($lines?implode("\n",$lines):'Tidak ada pada daftar ini.')."\nGunakan /review ID-INVOICE untuk link pribadi melihat bukti dan ACC/tolak. Tidak ada verifikasi bank nyata.";
   }
      return $prefix.match($menu){'acc'=>'🔒 ACC pembayaran belum aktif. Tidak ada transaksi nyata.','broadcast'=>Campaigns::ready()?"Broadcast sandbox. /broadcast FREE|PENDING|PAID YYYY-MM-DD HH:MM TEKS (WIB). /broadcast offer YYYY-MM-DD HH:MM. /broadcast log":'🔒 Broadcast belum tersedia.','redaksi'=>MessageTemplates::ready()?"Redaksi Pesan (uji)\n/redaksi lihat KEY\n/redaksi edit KEY TEKS\n/redaksi reset KEY\n/redaksi riwayat KEY\nKEY: ".implode(', ',array_keys(MessageTemplates::LABELS)):'🔒 Pengaturan redaksi belum tersedia.','notify'=>Notifications::ready()?Notifications::text($business->id):'🔒 Pengaturan notifikasi belum tersedia.','settings'=>'Personalisasi lokal (Telegram belum diubah). Gunakan /branding nama, /branding deskripsi, /branding singkat, /branding bisnis, /branding sambutan diikuti teks. Kirim foto dengan caption /branding foto. Konfirmasi draft diperlukan.','cs'=>'🔒 Balasan Customer Service belum aktif.','followup'=>Campaigns::ready()?('Follow up uji: '.(Campaigns::enabled($business->id)?'ON':'OFF').' · /followup on|off'):'🔒 Follow Up belum tersedia.',default=>'🔒 Menu belum tersedia.'};
  }
  if($menu==='home')return $prefix.MessageTemplates::welcome($business,$bot,$branding).' Pilih menu belajar. /daftar untuk pendaftaran identitas uji. /langganan untuk menyetujui promosi dan follow up uji, /stop untuk berhenti. 🔒 berarti belum aktif.';
  if($menu==='help')return $prefix.'🔒 Hubungi Admin — balasan chat belum aktif.';
  if($menu==='buy')return $prefix.'🔒 Penjualan belum aktif. Checkout eksternal tersedia melalui undangan sandbox admin; jangan transfer uang.';
  if($menu==='transfer')return $prefix.'🔒 Konfirmasi transfer belum aktif. Jangan mengirim bukti transfer atau uang.';
  if($menu==='daily')return $prefix.'Materi Harian Uji — /materi untuk ikut, /stopmateri untuk berhenti. Satu episode per hari, simulasi hapus setelah 24 jam. LIVE OFF.';
  $member=DB::table('bp_member')->where(['business_id'=>$business->id,'bot_id'=>$bot->id,'telegram_user_id'=>$actor])->first(['id','paid_status','status']);
  if($menu==='access')return $prefix.'🔒 Akses materi belum aktif. '.($member?'Status pembelian: '.$member->paid_status.'.':'Belum ada pendaftaran.').' Tidak ada Magic Link yang diterbitkan dari menu ini.';
  if(!$member)return $prefix.'Belum ada pendaftaran. Preview ini tidak mendaftarkan member otomatis.';
  $rows=DB::table('bp_progress as p')->join('bp_catalog as c','c.id','=','p.catalog_id')->where(['p.business_id'=>$business->id,'p.member_id'=>$member->id,'p.catalog_id'=>SingleProduct::ID])->limit(10)->get(['c.title','c.expected_episodes','p.last_completed','p.origin']);
  $lines=$rows->map(fn($p)=>$p->title.' — '.($p->origin==='UNKNOWN'?'Menunggu verifikasi progres':$p->last_completed.'/'.$p->expected_episodes))->all();
  return $prefix."Progres belajar\n".($lines?implode("\n",$lines):'Belum ada progres.');
 }
}
