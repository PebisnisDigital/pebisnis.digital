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
   $actor=$input['actor'];$owner=DB::table('bp_owner')->where(['business_id'=>$business->id,'telegram_user_id'=>$actor])->first();
   $role=BotMenu::role($bot,$business,$owner,$actor);if(!$role)return;
   $selection=BotMenu::resolve($role,$input);if(!$selection)return;
   $key=['business_id'=>$business->id,'bot_id'=>$bot->id,'mode'=>$selection['mode']];
   $prev=DB::table('bp_menu_preview')->where($key)->lockForUpdate()->first();
   // One latest preview per bot and mode, never a sendable outbox. Duplicate update ignored.
   if($prev&&(int)$prev->update_id===$input['update_id'])return;
   $text=self::text($business,$bot,$actor,$role,$selection['menu']);
   $payload=['text'=>$text,'reply_markup'=>BotMenu::keyboard($role,$selection['menu'])];
   DB::table('bp_menu_preview')->updateOrInsert($key,['actor_telegram_id'=>$actor,'update_id'=>$input['update_id'],'menu'=>$selection['menu'],'payload'=>json_encode($payload,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),'updated_at'=>now('UTC')]);
  });
 }
 private static function text(object $business,object $bot,int $actor,string $role,string $menu):string{
  $prefix="PREVIEW — PENGIRIMAN OFF\n".$business->name."\n\n";
  if($role!=='CUSTOMER'){
   if($menu==='home')return $prefix.'Halo, Bos! Pilih menu bisnis.';
   if($menu==='license'){
    if($role!=='OWNER'||!LicenseSandbox::enabled())return $prefix.'Lisensi sandbox belum aktif.';
    $at=LicenseSandbox::clock($business->id);
    $terms=DB::table('bp_sb_license_term as t')->join('bp_catalog as c','c.id','=','t.catalog_id')->where('t.business_id',$business->id)->where('t.catalog_id',SingleProduct::ID)->get(['t.*','c.title']);
    $lines=$terms->map(fn($t)=>$t->title.' · '.LicenseSandboxPolicy::state($t,$at).' · berakhir '.\Carbon\CarbonImmutable::parse($t->expires_at,'UTC')->setTimezone('Asia/Jakarta')->format('d/m/Y H:i').' WIB')->all();
    return $prefix."Lisensi bisnis (uji)\n".($lines?implode("\n",$lines):'Belum ada lisensi uji.')."\nHubungi Admin Pusat untuk perpanjangan.";
   }
   if(in_array($menu,['reportdaily','reportweekly','reportmonthly'],true)){
    if($role!=='OWNER'||!SandboxReports::enabled())return $prefix.'Laporan sandbox belum aktif.';
    $period=substr($menu,6);
    $saved=DB::table('bp_sb_report')->where(['business_id'=>$business->id,'period'=>$period])->orderByDesc('period_start')->first(['preview_text']);
    if($saved)return $prefix.$saved->preview_text;
    return $prefix.SandboxReports::text(SandboxReports::build($business->id,$period,new \DateTimeImmutable('now',new \DateTimeZone('UTC'))));
   }
   if(in_array($menu,['dashboard','members','sales'],true)){
    $q=DB::table('bp_member')->where('business_id',$business->id);
    $counts="Total member: ".(clone $q)->count()."\nGratis: ".(clone $q)->where('paid_status','FREE')->count()."\nMenunggu bayar: ".(clone $q)->where('paid_status','PENDING')->count()."\nLunas: ".(clone $q)->where('paid_status','PAID')->count();
    if($menu==='members')return $prefix.$counts;
    if($menu==='sales')return $prefix."Status member (bukan transaksi)\n".$counts."\nOmzet dan profit: belum tersedia. Ledger pembayaran belum aktif.";
    return $prefix.$counts."\nPenjualan dan laporan keuangan: belum aktif.";
   }
   if($menu==='materials'){
    $q=DB::table('bp_license as l')->join('bp_catalog as c','c.id','=','l.catalog_id')->where('l.business_id',$business->id)->where('l.catalog_id',SingleProduct::ID)->select('c.title','c.status','c.expected_episodes','l.status as license_status')->selectSub(DB::table('bp_episode_current as e')->whereColumn('e.catalog_id','c.id')->selectRaw('COUNT(*)'),'published')->limit(10)->get();
    $lines=$q->map(fn($c)=>$c->title.' — '.$c->published.'/'.$c->expected_episodes.' · '.$c->license_status)->all();
    return $prefix."Katalog bisnis\n".($lines?implode("\n",$lines):'Belum ada katalog.');
   }
   if($menu==='price'){
    $q=DB::table('bp_offer as o')->join('bp_catalog as c','c.id','=','o.catalog_id')->leftJoin('bp_price_current as cur',function($j){$j->on('cur.business_id','=','o.business_id')->on('cur.offer_id','=','o.id');})->leftJoin('bp_price as p',function($j){$j->on('p.business_id','=','cur.business_id')->on('p.offer_id','=','cur.offer_id')->on('p.revision','=','cur.revision');})->where('o.business_id',$business->id)->where('o.catalog_id',SingleProduct::ID)->limit(10)->get(['c.title','o.currency','p.normal_amount','p.promo_amount']);
    $lines=$q->map(fn($o)=>$o->title.' — '.($o->normal_amount??'Belum ditetapkan').' '.$o->currency.($o->promo_amount!==null?' / promo '.$o->promo_amount:''))->all();
    return $prefix."Harga tersimpan\n".($lines?implode("\n",$lines):'Belum ada penawaran.')."\nDraft harga: /harga IDR 150000 75000 7 atau /harga XTR 100. Konfirmasi diperlukan.";
   }
   return $prefix.match($menu){'broadcast'=>'Broadcast — pengiriman terkunci.','settings'=>'Pengaturan — zona waktu '.$business->timezone.'. Bisnis '.$business->status.'.',default=>'Menu belum tersedia.'};
  }
  if($menu==='home')return $prefix.'Selamat datang! Pilih menu belajar.';
  if($menu==='help')return $prefix.'Tanya Admin Pusat — layanan chat terpusat belum aktif.';
  if($menu==='daily')return $prefix.'Materi Harian — satu episode per hari, terhapus setelah 24 jam. Pengiriman belum aktif.';
  $member=DB::table('bp_member')->where(['business_id'=>$business->id,'bot_id'=>$bot->id,'telegram_user_id'=>$actor])->first(['id','paid_status','status']);
  if(!$member)return $prefix.'Belum ada pendaftaran. Preview ini tidak mendaftarkan member otomatis.';
  if($menu==='access')return $prefix.'Status pembelian: '.$member->paid_status.'. Pembeli lunas mendapat magic link 365 episode. Akses belum aktif.';
  $rows=DB::table('bp_progress as p')->join('bp_catalog as c','c.id','=','p.catalog_id')->where(['p.business_id'=>$business->id,'p.member_id'=>$member->id,'p.catalog_id'=>SingleProduct::ID])->limit(10)->get(['c.title','c.expected_episodes','p.last_completed','p.origin']);
  $lines=$rows->map(fn($p)=>$p->title.' — '.($p->origin==='UNKNOWN'?'Menunggu verifikasi progres':$p->last_completed.'/'.$p->expected_episodes))->all();
  return $prefix."Progres belajar\n".($lines?implode("\n",$lines):'Belum ada progres.');
 }
}
