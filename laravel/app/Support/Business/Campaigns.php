<?php
declare(strict_types=1);
namespace App\Support\Business;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
final class Campaigns{
 public static function ready():bool{foreach(['bp_campaign','bp_marketing_consent','bp_followup_setting','bp_campaign_job','bp_campaign_log'] as $t)if(!DB::getSchemaBuilder()->hasTable($t))return false;return true;}
 private static function guard():void{abort_unless(self::ready()&&RuntimeGuard::check('bp_web'),503);}
 private static function lock(string $biz):object{self::guard();$b=DB::table('bp_business')->where(['id'=>$biz,'status'=>'DRAFT'])->lockForUpdate()->first();abort_unless($b,409);return $b;}
 private static function bot(string $biz,string $id):object{$t=DB::table('bp_bot')->where(['business_id'=>$biz,'id'=>$id,'status'=>'VERIFIED','connection_state'=>'CONNECTED'])->first();abort_unless($t&&BotConnection::approved((string)$t->telegram_bot_id),403);return $t;}
 private static function role(object $b,object $t,int $uid):?string{return BotMenu::role($t,$b,DB::table('bp_owner')->where(['business_id'=>$b->id,'telegram_user_id'=>$uid])->first(),$uid);}
 private static function audit(string $biz,?int $uid,string $action,array $details):void{DB::table('bp_audit')->insert(['business_id'=>$biz,'actor_telegram_id'=>$uid,'action'=>$action,'details'=>json_encode($details+['mode'=>'SANDBOX'],JSON_THROW_ON_ERROR)]);}
 private static function actor(?int $uid):string{return $uid===null?'SUPERADMIN':'OWNER:'.$uid;}
 public static function consent(string $biz,string $bot,int $uid,bool $allow,int $update):void{
  DB::transaction(function()use($biz,$bot,$uid,$allow,$update){
   $b=self::lock($biz);$t=self::bot($biz,$bot);abort_unless(self::role($b,$t,$uid)==='CUSTOMER',403);
   $key=['business_id'=>$biz,'bot_id'=>$bot,'telegram_user_id'=>$uid];$old=DB::table('bp_marketing_consent')->where($key)->first();
   if($old&&(int)$old->last_update>=$update&&CarbonImmutable::parse($old->updated_at,'UTC')->gt(now('UTC')->subDays(7)))return;
   if($allow){Notifications::member($biz,$bot,$uid);$m=DB::table('bp_member')->where($key)->first();abort_unless($m&&$m->status!=='BLOCKED',403);}
   DB::table('bp_marketing_consent')->updateOrInsert($key,['allowed'=>$allow?1:0,'last_update'=>$update,'updated_at'=>now('UTC')]);
   self::audit($biz,$uid,'MARKETING_CONSENT_CHANGED',['bot_id'=>$bot,'allowed'=>$allow]);
  });
 }
 private static function bound(string $biz,int $uid,string $kind){
  return DB::table($kind==='MANUAL'?'bp_manual_invoice as i':'bp_qris_invoice as i')->join('bp_invoice_buyer as b',function($j)use($kind){$j->on('b.business_id','=','i.business_id')->on('b.invoice_id','=','i.id')->where('b.source_kind',$kind);})->where(['i.business_id'=>$biz,'i.catalog_id'=>SingleProduct::ID,'b.telegram_user_id'=>$uid]);
 }
 public static function segment(string $biz,int $uid,CarbonImmutable $at):string{
  if(DB::table('bp_buyer_access')->where(['business_id'=>$biz,'telegram_user_id'=>$uid,'catalog_id'=>SingleProduct::ID])->exists()||DB::table('bp_member')->where(['business_id'=>$biz,'telegram_user_id'=>$uid,'paid_status'=>'PAID'])->exists()||self::bound($biz,$uid,'MANUAL')->where('i.status','APPROVED')->exists()||self::bound($biz,$uid,'QRIS')->where('i.status','PAID')->exists())return 'PAID';
  if(self::bound($biz,$uid,'MANUAL')->where(fn($q)=>$q->where('i.status','PENDING')->orWhere(fn($q)=>$q->where('i.status','WAITING_PROOF')->where('i.expires_at','>',$at)))->exists()||self::bound($biz,$uid,'QRIS')->where('i.status','PENDING')->where('i.expires_at','>',$at)->exists()||DB::table('bp_member')->where(['business_id'=>$biz,'telegram_user_id'=>$uid,'paid_status'=>'PENDING'])->exists())return 'PENDING';
  return 'FREE';
 }
 private static function eligible(object $b,object $t,int $uid):bool{
  return self::role($b,$t,$uid)==='CUSTOMER'&&DB::table('bp_marketing_consent')->where(['business_id'=>$b->id,'bot_id'=>$t->id,'telegram_user_id'=>$uid,'allowed'=>1])->exists()&&DB::table('bp_member')->where(['business_id'=>$b->id,'bot_id'=>$t->id,'telegram_user_id'=>$uid,'private_chat_id'=>$uid])->whereNotNull('chat_verified_at')->whereNotIn('status',['BLOCKED','PAUSED'])->exists();
 }
 private static function audience(object $b,object $t,string $segment,CarbonImmutable $at):array{
  $out=[];foreach(DB::table('bp_marketing_consent')->where(['business_id'=>$b->id,'bot_id'=>$t->id,'allowed'=>1])->orderBy('telegram_user_id')->cursor() as $c){
   $uid=(int)$c->telegram_user_id;if(self::eligible($b,$t,$uid)&&self::segment($b->id,$uid,$at)===$segment)$out[]=$uid;
   if(count($out)>1000)abort(422,'Maksimal 1000 penerima per campaign.');
  }return $out;
 }
 private static function media(?string $ref,bool $telegram):?string{
  if($ref===null||trim($ref)==='')return null;$ref=trim($ref);abort_unless(strlen($ref)<=2048,422);
  if($telegram){abort_unless(preg_match('/^[A-Za-z0-9_-]{10,512}$/D',$ref),422);return 'TG:'.$ref;}
  $p=parse_url($ref);abort_unless(is_array($p)&&($p['scheme']??null)==='https'&&!empty($p['host'])&&!isset($p['user'],$p['pass'])&&!isset($p['user'])&&!isset($p['pass'])&&!preg_match('/[\s\x00-\x1f]/',$ref),422,'Gunakan URL HTTPS media tanpa kredensial.');
  return $ref;
 }
 public static function draft(string $biz,string $bot,?int $uid,string $segment,string $body,?string $media,string $due,bool $telegram=false,bool $template=false):array{
  abort_unless(in_array($segment,['FREE','PENDING','PAID'],true),422);
  $at=CarbonImmutable::now('UTC');try{$when=CarbonImmutable::createFromFormat('!Y-m-d H:i',$due,'Asia/Jakarta');}catch(\Throwable){abort(422,'Jadwal tidak valid.');}
  abort_unless($when&&$when->format('Y-m-d H:i')===$due&&$when->gte($at->subMinute())&&$when->lte($at->addDays(30)),422,'Jadwal WIB maksimum 30 hari.');
  $ref=self::media($media,$telegram);
  return DB::transaction(function()use($biz,$bot,$uid,$segment,$body,$ref,$when,$at,$template){
   self::guard();$b=ManualPayment::scope($biz,$uid===null?null:$bot,$uid);$t=self::bot($biz,$bot);
   if($template){
    abort_unless($segment==='FREE',422,'Template penawaran hanya untuk member gratis.');
    $o=DB::table('bp_offer')->where(['business_id'=>$biz,'catalog_id'=>SingleProduct::ID,'currency'=>'IDR','status'=>'DRAFT'])->first();abort_unless($o,409,'Atur harga IDR.');
    $k=['business_id'=>$biz,'offer_id'=>$o->id];$p=DB::table('bp_price')->where($k+['revision'=>DB::table('bp_price_current')->where($k)->value('revision')])->first();abort_unless($p,409);
    $quote=PricePolicy::snapshot($biz,$o,$p,$at);$body=MessageTemplates::render('offer',MessageTemplates::current($biz,'offer')['body'],['nama_bisnis'=>$b->name,'produk'=>'Pebisnis Digital 365 Episode','harga'=>BusinessAnalytics::rupiah($quote['amount'])]);
   }
   $body=trim($body);abort_unless(mb_check_encoding($body,'UTF-8')&&mb_strlen($body)<=1000&&($body!==''||$ref!==null)&&!preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u',$body),422,'Teks maksimal 1000 karakter.');
   $aud=self::audience($b,$t,$segment,$at);$id=(string)Str::uuid();$nonce=bin2hex(random_bytes(16));DB::table('bp_campaign')->insert(['business_id'=>$biz,'id'=>$id,'bot_id'=>$bot,'actor'=>self::actor($uid),'segment'=>$segment,'body'=>$body,'media_ref'=>$ref,'due_at'=>$when->utc(),'state'=>'DRAFT','nonce_hash'=>hash('sha256',$nonce),'expires_at'=>$at->addMinutes(10),'created_at'=>$at]);self::audit($biz,$uid,'CAMPAIGN_DRAFTED',['id'=>$id,'segment'=>$segment]);return ['id'=>$id,'nonce'=>$nonce,'count'=>count($aud),'body'=>$body,'media'=>$ref,'due'=>$when->format('d/m/Y H:i')];
  });
 }
 private static function enqueue(string $biz,string $bot,int $uid,string $kind,string $ref,string $body,CarbonImmutable $due,?string $campaign=null,?string $source=null,?string $invoice=null,?string $media=null):void{
  $k=['business_id'=>$biz,'event_hash'=>hash('sha256',json_encode([$kind,$ref,$uid],JSON_THROW_ON_ERROR))];if(DB::table('bp_campaign_job')->where($k)->exists())return;
  DB::table('bp_campaign_job')->insert($k+['id'=>(string)Str::uuid(),'bot_id'=>$bot,'recipient'=>$uid,'kind'=>$kind,'campaign_id'=>$campaign,'source_kind'=>$source,'invoice_id'=>$invoice,'body'=>"SANDBOX — TIDAK DIKIRIM\n".$body,'media_ref'=>$media,'state'=>'QUEUED','due_at'=>$due,'created_at'=>now('UTC')]);
 }
 public static function confirm(string $biz,?string $bot,?int $uid,string $nonce):int{
  return DB::transaction(function()use($biz,$bot,$uid,$nonce){
   self::guard();$b=ManualPayment::scope($biz,$bot,$uid);$c=DB::table('bp_campaign')->where(['business_id'=>$biz,'nonce_hash'=>hash('sha256',$nonce),'state'=>'DRAFT','actor'=>self::actor($uid)])->lockForUpdate()->first();
   abort_unless($c&&preg_match('/^[a-f0-9]{32}$/D',$nonce)&&($uid===null||$bot===$c->bot_id)&&CarbonImmutable::parse($c->expires_at,'UTC')->isFuture(),409,'Draft tidak berlaku.');
   $t=self::bot($biz,$c->bot_id);$at=CarbonImmutable::now('UTC');$aud=self::audience($b,$t,$c->segment,$at);foreach($aud as $id)self::enqueue($biz,$t->id,$id,'BROADCAST',$c->id,$c->body,CarbonImmutable::parse($c->due_at,'UTC'),$c->id,null,null,$c->media_ref);
   DB::table('bp_campaign')->where(['business_id'=>$biz,'id'=>$c->id])->update(['state'=>'CONFIRMED']);self::audit($biz,$uid,'CAMPAIGN_CONFIRMED',['id'=>$c->id,'recipients'=>count($aud)]);return count($aud);
  });
 }
 public static function cancel(string $biz,?string $bot,?int $uid,string $id):void{
  DB::transaction(function()use($biz,$bot,$uid,$id){self::guard();ManualPayment::scope($biz,$bot,$uid);$q=DB::table('bp_campaign')->where(['business_id'=>$biz,'id'=>$id])->whereIn('state',['DRAFT','CONFIRMED']);if($uid!==null)$q->where('bot_id',$bot);abort_unless($q->update(['state'=>'CANCELLED'])===1,409);self::audit($biz,$uid,'CAMPAIGN_CANCELLED',['id'=>$id]);});
 }
 public static function enabled(string $biz):bool{return (bool)DB::table('bp_followup_setting')->where('business_id',$biz)->value('enabled');}
 public static function set(string $biz,?string $bot,?int $uid,bool $enabled):void{
  DB::transaction(function()use($biz,$bot,$uid,$enabled){self::guard();ManualPayment::scope($biz,$bot,$uid);DB::table('bp_followup_setting')->updateOrInsert(['business_id'=>$biz],['enabled'=>$enabled?1:0,'updated_at'=>now('UTC')]);self::audit($biz,$uid,'FOLLOWUP_SETTING_CHANGED',['enabled'=>$enabled]);});
 }
 private static function openInvoice(string $biz,int $uid,CarbonImmutable $at):?array{
  if(self::segment($biz,$uid,$at)==='PAID'||self::bound($biz,$uid,'MANUAL')->where('i.status','PENDING')->exists())return null;
  $out=[];foreach(['MANUAL','QRIS'] as $kind){
   $r=self::bound($biz,$uid,$kind)->where('i.status',$kind==='MANUAL'?'WAITING_PROOF':'PENDING')->where('i.expires_at','>',$at)->orderByDesc('i.created_at')->orderBy('i.id')->first(['i.id','i.amount','i.created_at','i.expires_at','b.bot_id']);
   if($r)$out[]=[$kind,$r];
  }usort($out,fn($a,$b)=>strcmp($b[1]->created_at,$a[1]->created_at)?:strcmp($b[1]->id,$a[1]->id));return $out[0]??null;
 }
 private static function plan(object $b,CarbonImmutable $at):void{
  if(!self::enabled($b->id))return;
  $seen=[];foreach(DB::table('bp_marketing_consent')->where(['business_id'=>$b->id,'allowed'=>1])->orderBy('telegram_user_id')->cursor() as $c){
   $uid=(int)$c->telegram_user_id;if(isset($seen[$uid]))continue;$i=self::openInvoice($b->id,$uid,$at);if(!$i)continue;[$kind,$r]=$i;if($r->bot_id!==$c->bot_id)continue;
   try{$t=self::bot($b->id,$c->bot_id);}catch(\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface){continue;}if(!self::eligible($b,$t,$uid))continue;$seen[$uid]=true;
   $created=CarbonImmutable::parse($r->created_at,'UTC');if($created->addMinutes($kind==='QRIS'?10:60)->gt($at))continue;
   $q=DB::table('bp_campaign_job')->where(['business_id'=>$b->id,'kind'=>'FOLLOWUP','recipient'=>$uid]);
   if((clone $q)->whereIn('state',['QUEUED','RETRY'])->exists()||(clone $q)->where('created_at','>',$at->subDay())->exists()||(clone $q)->where(['source_kind'=>$kind,'invoice_id'=>$r->id])->count()>=($kind==='QRIS'?1:3))continue;
   $n=(clone $q)->where(['source_kind'=>$kind,'invoice_id'=>$r->id])->count()+1;
   $text=MessageTemplates::render('followup',MessageTemplates::current($b->id,'followup')['body'],['nama_bisnis'=>$b->name,'produk'=>'Pebisnis Digital 365 Episode','invoice'=>$r->id,'nominal'=>BusinessAnalytics::rupiah((int)$r->amount),'link_checkout'=>'[LINK CHECKOUT PRIBADI — PREVIEW]']);
   self::enqueue($b->id,$t->id,$uid,'FOLLOWUP',$kind.':'.$r->id.':'.$n,$text,$at,null,$kind,$r->id);
   if(count($seen)>=1000)break;
  }
 }
 public static function tick(string $biz,?CarbonImmutable $at=null,bool $fail=false):array{
  $at??=CarbonImmutable::now('UTC');return DB::transaction(function()use($biz,$at,$fail){
   $b=self::lock($biz);self::plan($b,$at);$out=['simulated'=>0,'retry'=>0,'failed'=>0,'skipped'=>0];
   $budget=max(0,20-DB::table('bp_campaign_log')->where('business_id',$biz)->where('created_at','>',$at->subMinute())->where('created_at','<=',$at)->count());if(!$budget)return $out;
   $jobs=DB::table('bp_campaign_job')->where('business_id',$biz)->whereIn('state',['QUEUED','RETRY'])->where('due_at','<=',$at)->orderBy('due_at')->orderBy('id')->limit($budget)->lockForUpdate()->get();
   foreach($jobs as $j){
    $valid=false;try{$t=self::bot($biz,$j->bot_id);$valid=self::eligible($b,$t,(int)$j->recipient);}catch(\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface){}
    if($j->kind==='BROADCAST'){$c=DB::table('bp_campaign')->where(['business_id'=>$biz,'id'=>$j->campaign_id,'state'=>'CONFIRMED'])->first();$valid=$valid&&$c&&self::segment($biz,(int)$j->recipient,$at)===$c->segment;}
    else{$i=self::openInvoice($biz,(int)$j->recipient,$at);$valid=$valid&&self::enabled($biz)&&$i&&$i[0]===$j->source_kind&&$i[1]->id===$j->invoice_id&&$i[1]->bot_id===$j->bot_id;}
    $attempt=(int)$j->attempts+1;$state=!$valid?'SKIPPED':(!$fail?'SIMULATED':($attempt>=3?'FAILED':'RETRY'));
    DB::table('bp_campaign_job')->where(['business_id'=>$biz,'id'=>$j->id])->update(['state'=>$state,'attempts'=>$attempt,'due_at'=>$state==='RETRY'?$at->addMinutes($attempt===1?1:5):$j->due_at]);
    DB::table('bp_campaign_log')->insert(['business_id'=>$biz,'job_id'=>$j->id,'attempt'=>$attempt,'result'=>$state,'created_at'=>$at]);$out[strtolower($state)]++;
   }return $out;
  });
 }
 public static function rows(string $biz):object{self::guard();return DB::table('bp_campaign')->where('business_id',$biz)->orderByDesc('created_at')->limit(50)->get();}
 public static function jobs(string $biz):object{self::guard();return DB::table('bp_campaign_job')->where('business_id',$biz)->orderByDesc('created_at')->limit(100)->get();}
 public static function logs(string $biz):object{self::guard();return DB::table('bp_campaign_log')->where('business_id',$biz)->orderByDesc('created_at')->limit(100)->get();}
 public static function receive(string $bot,string $secret,array $u):bool{
  $m=$u['message']??null;$raw=$m['text']??$m['caption']??null;$cb=$u['callback_query']??null;$data=$cb['data']??null;$iscb=is_string($data)&&str_starts_with($data,'bp:bc:');
  if(!$iscb&&(!is_string($raw)||!preg_match('/^\/(?:broadcast|followup|langganan|stop)(?: |$)/D',$raw)))return false;
  if(!self::ready()||!MenuPreview::enabled())return true;
  $msg=$iscb?($cb['message']??null):$m;$f=$iscb?($cb['from']??null):($m['from']??null);$uid=$f['id']??null;$update=$u['update_id']??null;
  if(!is_int($uid)||$uid<=0||!is_int($update)||$update<0||($f['is_bot']??null)!==false||($msg['chat']['type']??null)!=='private'||($msg['chat']['id']??null)!==$uid)return true;
  try{DB::transaction(function()use($bot,$secret,$uid,$update,$raw,$iscb,$data,$msg,$m){
   $t=DB::table('bp_bot')->where('id',$bot)->first(['business_id']);if(!$t)return;$b=self::lock($t->business_id);$t=self::bot($b->id,$bot);if(!BotConnectionPolicy::secretMatches($t->webhook_secret_hash,$secret))return;
   if($iscb&&(($msg['from']['id']??null)!==(int)$t->telegram_bot_id||($msg['from']['is_bot']??null)!==true))return;
   $role=self::role($b,$t,$uid);if(!$role)return;$mode=$role==='CUSTOMER'?'CUSTOMER':'OWNER';$k=['business_id'=>$b->id,'bot_id'=>$bot,'mode'=>$mode];$prev=DB::table('bp_menu_preview')->where($k)->lockForUpdate()->first();
   // Consent has its own per-user replay protection; STOP must not be swallowed by another customer's newer update.
   if(!$iscb&&$role==='CUSTOMER'&&in_array($raw,['/langganan','/stop'],true)){self::consent($b->id,$bot,$uid,$raw==='/langganan',$update);$text=$raw==='/langganan'?'Anda menyetujui preview promosi dan follow up uji. Ketik /stop kapan saja.':'Promosi dan follow up dinonaktifkan. Notifikasi transaksi tetap terpisah.';$menu='home';$kb=BotMenu::keyboard($role,$menu);}
   elseif($role==='OWNER'){
    if($prev&&(int)$prev->update_id>=$update&&CarbonImmutable::parse($prev->updated_at,'UTC')->gt(now('UTC')->subDays(7)))return;
    $menu='broadcast';$kb=BotMenu::keyboard('OWNER',$menu);$text="Broadcast uji: /broadcast FREE|PENDING|PAID YYYY-MM-DD HH:MM TEKS (WIB).\nKirim foto dengan caption yang sama. /broadcast offer YYYY-MM-DD HH:MM\n/followup on|off\n/broadcast log";
    if($iscb){if(!preg_match('/^bp:bc:([a-f0-9]{32})$/D',$data,$p))return;$text='Campaign dikonfirmasi: '.self::confirm($b->id,$bot,$uid,$p[1]).' penerima uji.';}
    elseif(preg_match('/^\/followup (on|off)$/D',$raw,$p)){self::set($b->id,$bot,$uid,$p[1]==='on');$text='Follow up sandbox: '.($p[1]==='on'?'ON':'OFF');}
    elseif($raw==='/broadcast log')$text=self::jobs($b->id)->take(10)->map(fn($j)=>$j->kind.' · '.$j->state.' · '.$j->attempts)->implode("\n")?:'Belum ada antrean.';
    elseif(preg_match('/^\/broadcast cancel ([a-f0-9-]{36})$/D',$raw,$p)){self::cancel($b->id,$bot,$uid,$p[1]);$text='Campaign dibatalkan.';}
    elseif(preg_match('/^\/broadcast (FREE|PENDING|PAID|offer) (\d{4}-\d{2}-\d{2} \d{2}:\d{2})(?: ([\s\S]+))?$/D',$raw,$p)){
     $photo=$m['photo']??[];$file=is_array($photo)&&$photo?end($photo)['file_id']??null:null;
     $d=self::draft($b->id,$bot,$uid,$p[1]==='offer'?'FREE':$p[1],$p[3]??'',is_string($file)?$file:null,$p[2],true,$p[1]==='offer');
     $text='Preview '.$d['count'].' penerima · '.$d['due']." WIB\n".$d['body'].($d['media']?"\n[Media foto terlampir, belum diunduh]":'');array_unshift($kb['inline_keyboard'],[['text'=>'Konfirmasi Broadcast','callback_data'=>'bp:bc:'.$d['nonce']]]);
    }
   }else return;
   if(!$prev||(int)$prev->update_id<$update||CarbonImmutable::parse($prev->updated_at,'UTC')->lte(now('UTC')->subDays(7)))DB::table('bp_menu_preview')->updateOrInsert($k,['actor_telegram_id'=>$uid,'update_id'=>$update,'menu'=>$menu,'payload'=>json_encode(['text'=>"PREVIEW — PENGIRIMAN OFF\n".$text,'reply_markup'=>$kb],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),'updated_at'=>now('UTC')]);
  });}catch(\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e){}
  return true;
 }
}
