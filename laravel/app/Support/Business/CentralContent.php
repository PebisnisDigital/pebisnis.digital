<?php
declare(strict_types=1);
namespace App\Support\Business;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Carbon\CarbonImmutable;
final class CentralContent{
 public static function ready():bool{foreach(['bp_content_import','bp_content_url','bp_content_schedule','bp_content_delivery'] as $t)if(!DB::getSchemaBuilder()->hasTable($t))return false;return true;}
 private static function guard():void{abort_unless(self::ready()&&RuntimeGuard::check('bp_web'),503);}
 public static function latest(){
  return DB::table('bp_episode as e')->leftJoin('bp_content_url as u',fn($j)=>$j->on('u.catalog_id','=','e.catalog_id')->on('u.episode','=','e.episode')->on('u.revision','=','e.revision'))->where('e.catalog_id',SingleProduct::ID)->whereNotExists(fn($q)=>$q->selectRaw('1')->from('bp_episode as n')->whereColumn('n.catalog_id','e.catalog_id')->whereColumn('n.episode','e.episode')->whereColumn('n.revision','>','e.revision'));
 }
 public static function inventory():array{self::guard();return ['original'=>DB::table('bp_catalog_source')->where('catalog_id',SingleProduct::ID)->distinct()->count('episode'),'available'=>self::latest()->count(),'url'=>self::latest()->whereNotNull('u.image_url')->count()];}
 private static function lockCatalog():void{self::guard();abort_unless(DB::table('bp_catalog')->where('id',SingleProduct::ID)->lockForUpdate()->first(),409);}
 private static function fingerprint(array $r):string{return hash('sha256',json_encode([$r['title'],$r['pillar'],$r['parts'],$r['url']],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE));}
 public static function preview(string $path):array{
  $rows=ContentXlsx::read($path);return DB::transaction(function()use($rows){
   self::lockCatalog();$items=[];$counts=['new'=>0,'revision'=>0,'same'=>0];
   foreach($rows as $r){$e=self::latest()->where('e.episode',$r['episode'])->first(['e.revision','u.fingerprint']);$fp=self::fingerprint($r);$state=!$e?'new':($e->fingerprint===$fp?'same':'revision');$counts[$state]++;$items[]=$r+['base'=>(int)($e->revision??0),'fingerprint'=>$fp,'state'=>$state];}
   $id=(string)Str::uuid();$nonce=bin2hex(random_bytes(32));DB::table('bp_content_import')->insert(['id'=>$id,'nonce_hash'=>hash('sha256',$nonce),'body'=>json_encode($items,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),'state'=>'DRAFT','expires_at'=>now('UTC')->addMinutes(20),'created_at'=>now('UTC')]);return compact('id','nonce','items','counts');
  });
 }
 public static function confirm(string $id,string $nonce):array{
  return DB::transaction(function()use($id,$nonce){
   self::lockCatalog();$d=DB::table('bp_content_import')->where(['id'=>$id,'state'=>'DRAFT'])->lockForUpdate()->first();abort_unless($d&&preg_match('/^[a-f0-9]{64}$/D',$nonce)&&hash_equals($d->nonce_hash,hash('sha256',$nonce))&&CarbonImmutable::parse($d->expires_at,'UTC')->isFuture(),409,'Preview tidak berlaku.');
   $items=json_decode($d->body,true,16,JSON_THROW_ON_ERROR);$count=0;
   foreach($items as $r){$e=self::latest()->where('e.episode',$r['episode'])->first(['e.revision','u.fingerprint']);abort_unless((int)($e->revision??0)===$r['base'],409,'Revisi berubah; buat preview ulang.');if($r['state']==='same')continue;
    $rev=$r['base']+1;$parts=json_encode($r['parts'],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);$key=['catalog_id'=>SingleProduct::ID,'episode'=>$r['episode'],'revision'=>$rev];
    DB::table('bp_episode')->insert($key+['title'=>$r['title'],'pillar'=>$r['pillar'],'parts'=>$parts,'source_revision_id'=>'xlsx:'.$id,'text_sha256'=>hash('sha256',$parts),'media_object_key'=>'external-url:'.hash('sha256',$r['url']),'media_sha256'=>hash('sha256',$r['url'])]);
    DB::table('bp_content_url')->insert($key+['image_url'=>$r['url'],'import_id'=>$id,'fingerprint'=>$r['fingerprint']]);$count++;
   }
   DB::table('bp_content_import')->where('id',$id)->update(['state'=>'IMPORTED','body'=>json_encode(['rows'=>count($items),'changed'=>$count],JSON_THROW_ON_ERROR)]);return ['changed'=>$count,'unchanged'=>count($items)-$count];
  });
 }
 public static function settings(string $biz,string $bot):array{$s=DB::table('bp_content_schedule')->where(['business_id'=>$biz,'bot_id'=>$bot])->first();return ['hour'=>(int)($s->hour_wib??7),'enabled'=>(bool)($s->enabled??false)];}
 private static function bot(string $biz,string $bot):object{$t=DB::table('bp_bot')->where(['business_id'=>$biz,'id'=>$bot,'status'=>'VERIFIED','connection_state'=>'CONNECTED'])->first();abort_unless($t&&BotConnection::approved((string)$t->telegram_bot_id),403);return $t;}
 private static function role(object $b,object $t,int $uid):?string{return BotMenu::role($t,$b,DB::table('bp_owner')->where(['business_id'=>$b->id,'telegram_user_id'=>$uid])->first(),$uid);}
 private static function due(CarbonImmutable $at,int $hour,bool $next=false):CarbonImmutable{$local=$at->setTimezone('Asia/Jakarta');$d=$local->setTime($hour,0);return ($next||$d->lte($local)?$d->addDay():$d)->utc();}
 public static function set(string $biz,string $bot,?int $uid,int $hour,bool $enabled):void{
  self::guard();abort_unless($hour>=0&&$hour<=23,422);DB::transaction(function()use($biz,$bot,$uid,$hour,$enabled){ManualPayment::scope($biz,$uid===null?null:$bot,$uid);self::bot($biz,$bot);DB::table('bp_content_schedule')->updateOrInsert(['business_id'=>$biz,'bot_id'=>$bot],['hour_wib'=>$hour,'enabled'=>$enabled?1:0]);if($enabled){$ids=DB::table('bp_member')->where(['business_id'=>$biz,'bot_id'=>$bot])->pluck('id');DB::table('bp_progress')->where(['business_id'=>$biz,'catalog_id'=>SingleProduct::ID,'state'=>'READY'])->whereIn('member_id',$ids)->update(['next_due_at'=>self::due(CarbonImmutable::now('UTC'),$hour,true)]);}DB::table('bp_audit')->insert(['business_id'=>$biz,'actor_telegram_id'=>$uid,'action'=>'CONTENT_SCHEDULE_CHANGED','details'=>json_encode(['bot_id'=>$bot,'hour_wib'=>$hour,'enabled'=>$enabled],JSON_THROW_ON_ERROR)]);});
 }
 public static function subscribe(string $biz,string $bot,int $uid,bool $allow,?int $update=null):void{
  self::guard();DB::transaction(function()use($biz,$bot,$uid,$allow,$update){
   $b=ManualPayment::scope($biz);$t=self::bot($biz,$bot);abort_unless(self::role($b,$t,$uid)==='CUSTOMER',403);
   if($update!==null){$last=DB::table('bp_audit')->where(['business_id'=>$biz,'actor_telegram_id'=>$uid,'action'=>'CONTENT_CONSENT_CHANGED'])->where('details->bot_id',$bot)->orderByDesc('id')->first();if($last){$details=json_decode($last->details,true);if(isset($details['update_id'])&&(int)$details['update_id']>=$update&&CarbonImmutable::parse($last->created_at,'UTC')->gt(now('UTC')->subDays(7)))return;}}
   if($allow)Notifications::member($biz,$bot,$uid);$key=['business_id'=>$biz,'bot_id'=>$bot,'telegram_user_id'=>$uid];$m=DB::table('bp_member')->where($key)->first();if(!$m){if(!$allow)self::consentAudit($biz,$bot,$uid,$allow,$update);return;}
   abort_unless($m->status!=='BLOCKED',403);$pkey=['business_id'=>$biz,'member_id'=>$m->id,'catalog_id'=>SingleProduct::ID];$p=DB::table('bp_progress')->where($pkey)->first();
   if(!$allow&&!$p){DB::table('bp_member')->where($key)->update(['consent_at'=>null,'status'=>'PAUSED']);self::consentAudit($biz,$bot,$uid,$allow,$update);return;}
   if($allow){abort_unless(Campaigns::segment($biz,$uid,CarbonImmutable::now('UTC'))!=='PAID',409);abort_if($p&&$p->origin==='UNKNOWN'||(!$p&&$m->source_member_id!==null),409,'Progres lama harus diverifikasi.');}
   DB::table('bp_member')->where($key)->update(['consent_at'=>$allow?now('UTC'):null,'status'=>$allow?'ACTIVE':'PAUSED']);
   $last=(int)($p->last_completed??0);$state=$last===365?'COMPLETE':($allow?'READY':'HOLD');
   DB::table('bp_progress')->updateOrInsert($pkey,['last_completed'=>$last,'origin'=>$p->origin??'NEW','state'=>$state,'next_due_at'=>$state==='READY'?self::due(CarbonImmutable::now('UTC'),self::settings($biz,$bot)['hour']):null]);
   self::consentAudit($biz,$bot,$uid,$allow,$update);
  });
 }
 private static function consentAudit(string $biz,string $bot,int $uid,bool $allow,?int $update):void{DB::table('bp_audit')->insert(['business_id'=>$biz,'actor_telegram_id'=>$uid,'action'=>'CONTENT_CONSENT_CHANGED','details'=>json_encode(['bot_id'=>$bot,'allowed'=>$allow,'update_id'=>$update],JSON_THROW_ON_ERROR)]);}
 public static function stopPaid(string $biz,int $uid):void{
  if(!self::ready())return;
  $ids=DB::table('bp_member')->where(['business_id'=>$biz,'telegram_user_id'=>$uid])->pluck('id');DB::table('bp_progress')->where(['business_id'=>$biz,'catalog_id'=>SingleProduct::ID])->whereIn('member_id',$ids)->where('state','READY')->update(['state'=>'HOLD','next_due_at'=>null]);
 }
 public static function tick(string $biz,?CarbonImmutable $at=null):array{
  self::guard();$at??=CarbonImmutable::now('UTC');return DB::transaction(function()use($biz,$at){
   $b=ManualPayment::scope($biz);$out=['simulated'=>0,'deleted'=>0,'missing'=>0,'held'=>0];
   $out['deleted']=DB::table('bp_content_delivery')->where('business_id',$biz)->whereNull('deleted_at')->where('delete_due_at','<=',$at)->update(['deleted_at'=>$at]);
   if(!LicenseSandbox::allows($biz,SingleProduct::ID,$at)||!DB::table('bp_license')->where(['business_id'=>$biz,'catalog_id'=>SingleProduct::ID,'status'=>'DRAFT'])->when(!LicenseSandbox::enabled(),fn($q)=>$q->where('starts_at','<=',$at)->where('expires_at','>',$at))->exists())return $out;
   $rows=DB::table('bp_progress as p')->join('bp_member as m',fn($j)=>$j->on('m.business_id','=','p.business_id')->on('m.id','=','p.member_id'))->join('bp_content_schedule as s',fn($j)=>$j->on('s.business_id','=','m.business_id')->on('s.bot_id','=','m.bot_id'))->where(['p.business_id'=>$biz,'p.catalog_id'=>SingleProduct::ID,'p.state'=>'READY','s.enabled'=>1])->where('p.next_due_at','<=',$at)->orderBy('p.next_due_at')->limit(100)->get(['p.*','m.bot_id','m.telegram_user_id','m.status as member_status','m.consent_at','m.private_chat_id','m.chat_verified_at','s.hour_wib']);
   foreach($rows as $p){$k=['business_id'=>$biz,'member_id'=>$p->member_id,'catalog_id'=>SingleProduct::ID];$uid=(int)$p->telegram_user_id;
    if(Campaigns::segment($biz,$uid,$at)==='PAID'||$p->member_status!=='ACTIVE'||!$p->consent_at||!$p->chat_verified_at||(int)$p->private_chat_id!==$uid){DB::table('bp_progress')->where($k)->update(['state'=>'HOLD','next_due_at'=>null]);$out['held']++;continue;}
    try{$t=self::bot($biz,$p->bot_id);}catch(\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface){continue;}if(self::role($b,$t,$uid)!=='CUSTOMER')continue;
    $eps=(int)$p->last_completed+1;$e=self::latest()->where('e.episode',$eps)->first(['e.episode','e.revision']);if(!$e){$out['missing']++;continue;}
    if(DB::table('bp_content_delivery')->where(['business_id'=>$biz,'member_id'=>$p->member_id,'episode'=>$eps])->exists())continue;
    DB::table('bp_content_delivery')->insert($k+['bot_id'=>$p->bot_id,'episode'=>$eps,'revision'=>$e->revision,'simulated_at'=>$at,'delete_due_at'=>$at->addHours(24)]);
    DB::table('bp_progress')->where($k)->update(['last_completed'=>$eps,'state'=>$eps===365?'COMPLETE':'READY','next_due_at'=>$eps===365?null:self::due($at,(int)$p->hour_wib,true)]);$out['simulated']++;
   }return $out;
  });
 }
 public static function receive(string $bot,string $secret,array $u):bool{
  $m=$u['message']??null;$raw=$m['text']??null;if(!is_string($raw)||!preg_match('/^\/(?:materi|stopmateri|jadwalmateri)(?: |$)/D',$raw))return false;
  if(!self::ready()||!MenuPreview::enabled())return true;
  $uid=$m['from']['id']??null;$update=$u['update_id']??null;if(!is_int($uid)||$uid<=0||!is_int($update)||$update<0||($m['from']['is_bot']??null)!==false||($m['chat']['type']??null)!=='private'||($m['chat']['id']??null)!==$uid)return true;
  try{DB::transaction(function()use($bot,$secret,$uid,$update,$raw){
   $t=DB::table('bp_bot')->where('id',$bot)->first(['business_id']);if(!$t)return;$b=ManualPayment::scope($t->business_id);$t=self::bot($b->id,$bot);if(!BotConnectionPolicy::secretMatches($t->webhook_secret_hash,$secret))return;$role=self::role($b,$t,$uid);
   $mode=$role==='OWNER'?'OWNER':'CUSTOMER';$key=['business_id'=>$b->id,'bot_id'=>$bot,'mode'=>$mode];$prev=DB::table('bp_menu_preview')->where($key)->first();if($prev&&(int)$prev->update_id>=$update&&CarbonImmutable::parse($prev->updated_at,'UTC')->gt(now('UTC')->subDays(7))&&$role==='OWNER')return;
   if($role==='CUSTOMER'&&in_array($raw,['/materi','/stopmateri'],true)){self::subscribe($b->id,$bot,$uid,$raw==='/materi',$update);$text=$raw==='/materi'?'Materi harian uji diaktifkan. /stopmateri untuk berhenti.':'Materi harian dihentikan.';$menu='daily';}
   elseif($role==='OWNER'&&preg_match('/^\/jadwalmateri ([0-9]{1,2}) (on|off)$/D',$raw,$p)){self::set($b->id,$bot,$uid,(int)$p[1],$p[2]==='on');$text='Jadwal materi uji diperbarui.';$menu='materials';}else return;
   if(!$prev||(int)$prev->update_id<$update||CarbonImmutable::parse($prev->updated_at,'UTC')->lte(now('UTC')->subDays(7)))DB::table('bp_menu_preview')->updateOrInsert($key,['actor_telegram_id'=>$uid,'update_id'=>$update,'menu'=>$menu,'payload'=>json_encode(['text'=>"PREVIEW — PENGIRIMAN OFF\n".$text,'reply_markup'=>BotMenu::keyboard($role,$menu)],JSON_THROW_ON_ERROR),'updated_at'=>now('UTC')]);
  });}catch(\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e){}return true;
 }
}
