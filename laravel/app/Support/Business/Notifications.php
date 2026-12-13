<?php
declare(strict_types=1);
namespace App\Support\Business;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Carbon\CarbonImmutable;
final class Notifications{
 public const LABELS=['owner_member'=>'OWNER · Member baru','owner_checkout'=>'OWNER · Checkout baru','owner_proof'=>'OWNER · Bukti transfer','owner_paid'=>'OWNER · Lunas','owner_rejected'=>'OWNER · Ditolak/gagal','owner_magic'=>'OWNER · Magic Link','owner_license'=>'OWNER · Lisensi','owner_daily'=>'OWNER · Laporan harian','owner_weekly'=>'OWNER · Laporan mingguan','owner_monthly'=>'OWNER · Laporan bulanan','customer_welcome'=>'END USER · Sambutan','customer_checkout'=>'END USER · Instruksi checkout','customer_proof'=>'END USER · Bukti diterima','customer_paid'=>'END USER · Lunas','customer_rejected'=>'END USER · Ditolak/gagal','customer_magic'=>'END USER · Magic Link','customer_thanks'=>'END USER · Terima kasih'];
 public static function ready():bool{return DB::getSchemaBuilder()->hasTable('bp_notify_setting')&&DB::getSchemaBuilder()->hasTable('bp_notify_job')&&DB::getSchemaBuilder()->hasTable('bp_notify_log')&&MessageTemplates::ready();}
 private static function guard():void{abort_unless(self::ready()&&RuntimeGuard::check('bp_web'),503);}
 private static function lock(string $biz):object{self::guard();$b=DB::table('bp_business')->where(['id'=>$biz,'status'=>'DRAFT'])->lockForUpdate()->first();abort_unless($b,409);return $b;}
 private static function setting(string $biz,string $key):array{
  abort_unless(isset(self::LABELS[$key]),422);$r=DB::table('bp_notify_setting')->where(['business_id'=>$biz,'event_key'=>$key])->first();
  return ['enabled'=>$r?(bool)$r->enabled:true,'hour'=>$r?(int)$r->hour_wib:7];
 }
 public static function settings(string $biz):array{self::guard();$out=[];foreach(self::LABELS as $key=>$label)$out[$key]=self::setting($biz,$key)+['label'=>$label];return $out;}
 public static function set(string $biz,?string $bot,?int $uid,string $key,bool $enabled,int $hour=7):void{
  abort_unless(isset(self::LABELS[$key])&&$hour>=0&&$hour<=23,422);
  DB::transaction(function()use($biz,$bot,$uid,$key,$enabled,$hour){
   self::guard();ManualPayment::scope($biz,$bot,$uid);
   DB::table('bp_notify_setting')->updateOrInsert(['business_id'=>$biz,'event_key'=>$key],['enabled'=>$enabled?1:0,'hour_wib'=>$hour,'updated_at'=>now('UTC')]);
   DB::table('bp_audit')->insert(['business_id'=>$biz,'actor_telegram_id'=>$uid,'action'=>'NOTIFY_SETTING_CHANGED','details'=>json_encode(['event'=>$key,'enabled'=>$enabled,'hour_wib'=>$hour],JSON_THROW_ON_ERROR)]);
  });
 }
 private static function bot(string $biz,string $id):?object{
  $t=DB::table('bp_bot')->where(['business_id'=>$biz,'id'=>$id,'status'=>'VERIFIED','connection_state'=>'CONNECTED'])->first();
  return $t&&BotConnection::approved((string)$t->telegram_bot_id)?$t:null;
 }
 private static function recipients(object $b,?string $preferred=null):array{
  $bots=DB::table('bp_bot')->where(['business_id'=>$b->id,'status'=>'VERIFIED','connection_state'=>'CONNECTED'])->orderBy('id')->get()->filter(fn($t)=>BotConnection::approved((string)$t->telegram_bot_id));
  $bot=$preferred?$bots->firstWhere('id',$preferred):null;$bot??=$bots->first();if(!$bot)return [];
  $out=[];foreach(DB::table('bp_owner')->where(['business_id'=>$b->id,'role'=>'OWNER'])->whereNotNull('verified_at')->whereNull('revoked_at')->get() as $o){
   if(BotMenu::role($bot,$b,$o,(int)$o->telegram_user_id)==='OWNER')$out[]=[$bot->id,(int)$o->telegram_user_id];
  }return $out;
 }
 private static function enqueue(object $b,string $bot,int $uid,string $key,string $ref,string $text,?CarbonImmutable $at=null):void{
  if(!self::setting($b->id,$key)['enabled'])return;
  $role=str_starts_with($key,'owner_')?'OWNER':'CUSTOMER';$hash=hash('sha256',json_encode([$key,$ref,$uid],JSON_THROW_ON_ERROR));$at??=CarbonImmutable::now('UTC');
  $k=['business_id'=>$b->id,'event_hash'=>$hash];if(DB::table('bp_notify_job')->where($k)->exists())return;
  DB::table('bp_notify_job')->insert($k+['id'=>(string)Str::uuid(),'bot_id'=>$bot,'recipient'=>$uid,'role'=>$role,'event_key'=>$key,'body'=>"SANDBOX — TIDAK DIKIRIM\n".$text,'state'=>'QUEUED','due_at'=>$at,'created_at'=>$at]);
 }
 private static function owners(object $b,string $key,string $ref,string $text,?string $preferred=null,?CarbonImmutable $at=null):void{
  foreach(self::recipients($b,$preferred) as [$bot,$uid])self::enqueue($b,$bot,$uid,$key,$ref,$text,$at);
 }
 private static function customer(object $b,string $bot,int $uid):bool{
  $t=self::bot($b->id,$bot);$o=DB::table('bp_owner')->where(['business_id'=>$b->id,'telegram_user_id'=>$uid])->first();
  return $t&&BotMenu::role($t,$b,$o,$uid)==='CUSTOMER';
 }
 private static function render(object $b,string $bot,string $key,array $values=[]):string{
  $brand=Branding::current($b->id,$bot);$p=MessageTemplates::current($b->id,$key);
  return MessageTemplates::render($key,$p['body'],$values+['nama_bisnis'=>$brand['business_name']??$b->name,'produk'=>'Pebisnis Digital 365 Episode','masa_link'=>'30 menit']);
 }
 // Explicit /daftar or already authenticated invoice claim, not a bulk subscription.
 public static function member(string $biz,string $bot,int $uid):void{
  if(!self::ready())return;
  DB::transaction(function()use($biz,$bot,$uid){
   $b=self::lock($biz);abort_unless(self::customer($b,$bot,$uid),403);
   $k=['business_id'=>$biz,'bot_id'=>$bot,'telegram_user_id'=>$uid];$old=DB::table('bp_member')->where($k)->first();if($old)return;
   $id=(string)Str::uuid();DB::table('bp_member')->insert($k+['id'=>$id,'private_chat_id'=>$uid,'chat_verified_at'=>now('UTC'),'status'=>'HOLD','paid_status'=>'FREE']);
   self::owners($b,'owner_member',(string)$uid,'Member baru teridentifikasi pada bisnis '.$b->name.'. User ID '.$uid,$bot);
   self::enqueue($b,$bot,$uid,'customer_welcome',(string)$uid,self::render($b,$bot,'welcome'));
  });
 }
 public static function invoice(string $biz,string $kind,string $id,string $event,bool $owner=true):void{
  if(!self::ready())return;
  DB::transaction(function()use($biz,$kind,$id,$event,$owner){
   $b=self::lock($biz);$table=match($kind){'MANUAL'=>'bp_manual_invoice','QRIS'=>'bp_qris_invoice',default=>abort(422)};
   $r=DB::table($table)->where(['business_id'=>$biz,'id'=>$id,'catalog_id'=>SingleProduct::ID])->first();abort_unless($r,404);
   $allowed=match($event){'checkout'=>['WAITING_PROOF','PENDING'],'proof'=>['PENDING'],'paid'=>[$kind==='MANUAL'?'APPROVED':'PAID'],'rejected'=>[$kind==='MANUAL'?'REJECTED':'FAILED'],default=>[]};abort_unless(in_array($r->status,$allowed,true),409);
   $binding=DB::table('bp_invoice_buyer')->where(['business_id'=>$biz,'source_kind'=>$kind,'invoice_id'=>$id])->first();$ref=$kind.':'.$id;
   $amount=BusinessAnalytics::rupiah((int)$r->amount);$labels=['checkout'=>'Checkout baru','proof'=>'Bukti transfer diterima','paid'=>'Pembayaran lunas (uji)','rejected'=>'Pembayaran ditolak/gagal (uji)'];
   if($owner)self::owners($b,'owner_'.$event,$ref,$labels[$event]."\n".$kind.' · '.$amount."\nInvoice ".$id,$binding?->bot_id);
   if(!$binding||!self::customer($b,$binding->bot_id,(int)$binding->telegram_user_id))return;
   $bot=$binding->bot_id;$uid=(int)$binding->telegram_user_id;
   $values=['invoice'=>$id,'nominal'=>$amount,'link_checkout'=>'[LINK INVOICE PRIBADI — PREVIEW]'];
   $text=match($event){'checkout'=>self::render($b,$bot,'payment',$values),'paid'=>self::render($b,$bot,'paid',$values),'proof'=>'Bukti transfer uji diterima. Menunggu pemeriksaan. Invoice '.$id,'rejected'=>'Pembayaran uji belum disetujui. Hubungi admin. Invoice '.$id};
   self::enqueue($b,$bot,$uid,'customer_'.$event,$ref,$text);
   if($event==='paid')self::enqueue($b,$bot,$uid,'customer_thanks',$ref,self::render($b,$bot,'thanks'));
  });
 }
 public static function magic(string $biz,string $id,string $hash):void{
  if(!self::ready())return;
  DB::transaction(function()use($biz,$id,$hash){
   $b=self::lock($biz);$g=DB::table('bp_buyer_access')->where(['business_id'=>$biz,'id'=>$id,'status'=>'GRANTED','token_hash'=>$hash])->first();abort_unless($g,409);
   self::owners($b,'owner_magic',$hash,'Magic Link uji diterbitkan untuk pembeli. Hak akses '.$id,$g->bot_id);
   if(self::customer($b,$g->bot_id,(int)$g->telegram_user_id))self::enqueue($b,$g->bot_id,(int)$g->telegram_user_id,'customer_magic',$hash,self::render($b,$g->bot_id,'magic',['magic_link'=>'[MAGIC LINK PRIBADI — PREVIEW]']));
  });
 }
 public static function license(string $biz,string $ref,string $text):void{
  if(!self::ready())return;
  DB::transaction(function()use($biz,$ref,$text){$b=self::lock($biz);self::owners($b,'owner_license',$ref,$text);});
 }
 private static function reports(object $b,CarbonImmutable $at):void{
  $local=$at->setTimezone('Asia/Jakarta');
  foreach(['daily','weekly','monthly'] as $period){
   $key='owner_'.$period;$s=self::setting($b->id,$key);
   if(!$s['enabled']||$local->hour<$s['hour']||($period==='weekly'&&$local->dayOfWeekIso!==1)||($period==='monthly'&&$local->day!==1))continue;
   $closed=ReportPolicy::window($period,$at,true);$ref=$closed['start'].':'.$closed['end'];
   $end=CarbonImmutable::parse($closed['end'],'UTC')->subMicrosecond();
   $text=BusinessAnalytics::reportText(BusinessAnalytics::report($b->id,$period,$end));
   self::owners($b,$key,$ref,$text,null,$at);
  }
 }
 // No transport adapter. Only a local state machine, explicit tick, and append-only logs.
 public static function tick(string $biz,?CarbonImmutable $at=null,bool $fail=false):array{
  $at??=CarbonImmutable::now('UTC');
  return DB::transaction(function()use($biz,$at,$fail){
   $b=self::lock($biz);self::reports($b,$at);$out=['simulated'=>0,'retry'=>0,'failed'=>0,'skipped'=>0];
   $jobs=DB::table('bp_notify_job')->where('business_id',$biz)->whereIn('state',['QUEUED','RETRY'])->where('due_at','<=',$at)->orderBy('due_at')->orderBy('id')->limit(100)->lockForUpdate()->get();
   foreach($jobs as $j){
    $t=self::bot($biz,$j->bot_id);$o=DB::table('bp_owner')->where(['business_id'=>$biz,'telegram_user_id'=>$j->recipient])->first();
    $role=$t?BotMenu::role($t,$b,$o,(int)$j->recipient):null;
    $valid=self::setting($biz,$j->event_key)['enabled']&&$role===$j->role;
    if($j->role==='CUSTOMER'){
     $m=DB::table('bp_member')->where(['business_id'=>$biz,'bot_id'=>$j->bot_id,'telegram_user_id'=>$j->recipient])->first();$valid=$valid&&$m&&$m->status!=='BLOCKED';
    }
    $attempt=(int)$j->attempts+1;
    $state=!$valid?'SKIPPED':(!$fail?'SIMULATED':($attempt>=3?'FAILED':'RETRY'));
    $due=$state==='RETRY'?$at->addMinutes($attempt===1?1:5):$j->due_at;
    DB::table('bp_notify_job')->where(['business_id'=>$biz,'id'=>$j->id])->update(['state'=>$state,'attempts'=>$attempt,'due_at'=>$due]);
    DB::table('bp_notify_log')->insert(['business_id'=>$biz,'job_id'=>$j->id,'attempt'=>$attempt,'result'=>$state,'created_at'=>$at]);$out[strtolower($state)]++;
   }return $out;
  });
 }
 public static function rows(string $biz):object{self::guard();return DB::table('bp_notify_job')->where('business_id',$biz)->orderByDesc('created_at')->limit(50)->get();}
 public static function logs(string $biz):object{self::guard();return DB::table('bp_notify_log')->where('business_id',$biz)->orderByDesc('created_at')->limit(100)->get();}
 public static function text(string $biz):string{
  $lines=[];foreach(self::settings($biz) as $k=>$s)$lines[]=$k.' · '.($s['enabled']?'ON':'OFF').(in_array($k,['owner_daily','owner_weekly','owner_monthly'],true)?' · '.str_pad((string)$s['hour'],2,'0',STR_PAD_LEFT).':00 WIB':'');
  return "Notifikasi sandbox\n".implode("\n",$lines)."\n/notifikasi KEY on|off [jam WIB]\n/notifikasi log";
 }
 public static function receive(string $bot,string $secret,array $u):bool{
  $m=$u['message']??null;$raw=$m['text']??null;
  if(!is_string($raw)||!preg_match('/^\/(?:notifikasi|daftar)(?: |$)/D',$raw))return false;
  if(!self::ready()||!MenuPreview::enabled())return true;
  $uid=$m['from']['id']??null;$update=$u['update_id']??null;if(!is_int($uid)||$uid<=0||!is_int($update)||$update<0||($m['from']['is_bot']??null)!==false||($m['chat']['type']??null)!=='private'||($m['chat']['id']??null)!==$uid)return true;
  try{DB::transaction(function()use($bot,$secret,$raw,$uid,$update){
   $t=DB::table('bp_bot')->where('id',$bot)->first(['business_id']);if(!$t)return;$b=self::lock($t->business_id);$t=self::bot($b->id,$bot);if(!$t||!BotConnectionPolicy::secretMatches($t->webhook_secret_hash,$secret))return;
   $o=DB::table('bp_owner')->where(['business_id'=>$b->id,'telegram_user_id'=>$uid])->first();$role=BotMenu::role($t,$b,$o,$uid);if(!$role)return;
   $mode=$role==='CUSTOMER'?'CUSTOMER':'OWNER';$k=['business_id'=>$b->id,'bot_id'=>$bot,'mode'=>$mode];$prev=DB::table('bp_menu_preview')->where($k)->lockForUpdate()->first();
   if($prev&&(int)$prev->update_id>=$update&&CarbonImmutable::parse($prev->updated_at,'UTC')->gt(now('UTC')->subDays(7)))return;
   if($raw==='/daftar'&&$role==='CUSTOMER'){self::member($b->id,$bot,$uid);$text='Pendaftaran identitas uji tersimpan. Belum berlangganan materi otomatis.';$menu='home';}
   elseif($role==='OWNER'&&str_starts_with($raw,'/notifikasi')){
    $menu='notify';$text=self::text($b->id);
    if(preg_match('/^\/notifikasi ([a-z_]+) (on|off)(?: ([0-9]{1,2}))?$/D',$raw,$p)){
     $s=self::setting($b->id,$p[1]);self::set($b->id,$bot,$uid,$p[1],$p[2]==='on',isset($p[3])?(int)$p[3]:$s['hour']);$text=self::text($b->id);
    }elseif($raw==='/notifikasi log'){$text="10 notifikasi terakhir (uji):\n".self::rows($b->id)->take(10)->map(fn($j)=>$j->event_key.' · '.$j->state.' · '.$j->attempts.' percobaan')->implode("\n");}
   }else return;
   DB::table('bp_menu_preview')->updateOrInsert($k,['actor_telegram_id'=>$uid,'update_id'=>$update,'menu'=>$menu,'payload'=>json_encode(['text'=>"PREVIEW — PENGIRIMAN OFF\n".$text,'reply_markup'=>BotMenu::keyboard($role,$menu)],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),'updated_at'=>now('UTC')]);
  });}catch(\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e){}
  return true;
 }
}
