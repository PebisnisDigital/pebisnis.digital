<?php
declare(strict_types=1);
namespace App\Support\Business;
use Illuminate\Support\Facades\{DB,Crypt,Http};
use Illuminate\Support\Str;
final class PilotApp{
 public const ROOT='/pilot-private';
 public static function ready():bool{
  if(getenv('BP_PILOT_APP')!=='1'||getenv('APP_ENV')!=='business-pilot'||getenv('DB_DATABASE')!=='pebisnis_business_pilot'||getenv('DB_USERNAME')!=='bp_pilot_web'||getenv('APP_DEBUG')!=='false'||getenv('BUSINESS_PAYMENT_LIVE')!=='0'||getenv('BUSINESS_SEND_LIVE')!=='0'||!preg_match('/^[a-f0-9]{64}$/D',(string)getenv('BP_PILOT_INSTANCE_ID'))||config('app.debug')!==false)return false;
  try{$d=DB::selectOne('SELECT CURRENT_USER() AS account,DATABASE() AS db');return $d->db==='pebisnis_business_pilot'&&str_starts_with($d->account,'bp_pilot_web@')&&hash_equals(hash('sha256',(string)getenv('BP_PILOT_INSTANCE_ID')),(string)DB::table('bp_environment')->where('id',1)->value('instance_hash'))&&DB::table('bp_pilot_control')->where('id',1)->exists();}catch(\Throwable){return false;}
 }
 public static function guard():void{abort_unless(self::ready(),503);}
 public static function control(){self::guard();return DB::table('bp_pilot_control')->where('id',1)->first();}
 public static function audit(string $action,array $details=[]):void{$c=self::control();DB::table('bp_audit')->insert(['business_id'=>$c->business_id,'actor_telegram_id'=>null,'action'=>$action,'details'=>json_encode($details,JSON_THROW_ON_ERROR)]);}
 public static function inventory():array{self::guard();return ['episodes'=>DB::table('bp_episode_current')->where('catalog_id',SingleProduct::ID)->count(),'source'=>DB::table('bp_catalog_source')->where('catalog_id',SingleProduct::ID)->distinct()->count('episode')];}
 public static function import(string $file):int{
  self::guard();abort_unless(is_file($file)&&filesize($file)<=110*1024*1024,422,'ZIP maksimal 110 MB.');
  abort_unless(self::inventory()['episodes']===0,409,'Katalog sudah terisi.');
  $z=new \ZipArchive();abort_unless($z->open($file,\ZipArchive::RDONLY)===true,422,'ZIP tidak valid.');
  $temp=self::ROOT.'/media/.import-'.bin2hex(random_bytes(8));mkdir($temp,0700);$installed=[];
  try{
   $total=0;$entries=[];for($i=0;$i<$z->numFiles;$i++){$s=$z->statIndex($i);$n=$s['name'];abort_unless(!isset($entries[$n])&&preg_match('~^(manifest\.json|manifest\.sha256|media/|media/[a-f0-9]{64})$~D',$n),422,'Isi ZIP tidak sah.');$entries[$n]=true;$total+=$s['size'];abort_if($z->numFiles>368||$total>115*1024*1024||$s['size']>21*1024*1024,422,'Batas arsip terlampaui.');}
   $raw=$z->getFromName('manifest.json');$sha=trim((string)$z->getFromName('manifest.sha256'));abort_unless(is_string($raw)&&CatalogBundle::sha($sha)&&hash_equals($sha,hash('sha256',$raw)),422,'Manifest hash gagal.');
   try{$rows=CatalogBundle::validate(json_decode($raw,true,32,JSON_THROW_ON_ERROR));}catch(\Throwable){abort(422,'Manifest 365 episode tidak valid.');}
   $expected=[];foreach($rows as $r){$key=$r['media_sha256'];$expected[$key]=true;if(is_file($temp.'/'.$key))continue;$data=$z->getFromName('media/'.$key);abort_unless(is_string($data)&&strlen($data)===$r['media_bytes'],422,'Media tidak lengkap.');file_put_contents($temp.'/'.$key,$data,LOCK_EX);unset($data);try{CatalogBundle::image($temp.'/'.$key,$key,$r['media_bytes']);}catch(\Throwable){abort(422,'Hash atau format gambar tidak sesuai.');}}
   foreach(array_keys($entries) as $n)if(preg_match('~^media/([a-f0-9]{64})$~D',$n,$m))abort_unless(isset($expected[$m[1]]),422,'Gambar ekstra tidak sah.');
   return self::publishVerified($rows,$sha,$temp);
  }catch(\Throwable $x){foreach($installed as $p)@unlink($p);throw $x;}
  finally{$z->close();foreach(glob($temp.'/*')?:[] as $p)@unlink($p);@rmdir($temp);}
 }
 public static function publishVerified(array $rows,string $sha,string $temp):int{
  self::guard();abort_unless(count($rows)===365&&CatalogBundle::sha($sha)&&str_starts_with($temp,self::ROOT.'/media/.'),409);
  $installed=[];
  try{
   return DB::transaction(function()use($rows,$sha,$temp,&$installed){
    $cat=DB::table('bp_catalog')->where(['id'=>SingleProduct::ID,'status'=>'DRAFT'])->lockForUpdate()->first();abort_unless($cat&&self::inventory()['episodes']===0&&DB::table('bp_episode')->count()===0,409,'Katalog tidak kosong.');
    foreach($rows as $r){$k=$r['media_sha256'];$dest=self::ROOT.'/media/'.$k;if(!file_exists($dest)){if(!rename($temp.'/'.$k,$dest))throw new \RuntimeException('Media install failed');chmod($dest,0600);$installed[]=$dest;}CatalogBundle::image($dest,$k,$r['media_bytes']);
     $scope=['catalog_id'=>SingleProduct::ID,'episode'=>$r['episode'],'revision'=>1];
     DB::table('bp_episode')->insert($scope+['title'=>$r['title'],'pillar'=>$r['pillar'],'parts'=>$r['parts_json'],'source_revision_id'=>$r['fingerprint'],'text_sha256'=>$r['text_sha256'],'media_object_key'=>$k,'media_sha256'=>$k,'published_at'=>now('UTC')]);
     DB::table('bp_catalog_source')->insert($scope+['source_workspace_id'=>$r['source_workspace_id'],'source_post_id'=>$r['source_post_id'],'source_revision_id'=>$r['source_revision_id'],'image_path'=>$r['image_path'],'manifest_sha256'=>$sha,'media_bytes'=>$r['media_bytes']]);
     DB::table('bp_episode_current')->insert($scope);
    }
    DB::table('bp_catalog')->where('id',SingleProduct::ID)->update(['status'=>'PUBLISHED']);self::audit('PILOT_ORIGINAL_IMPORTED',['episodes'=>365,'manifest_sha256'=>$sha]);return 365;
   });
  }catch(\Throwable $x){foreach($installed as $dest){$back=$temp.'/'.basename($dest);if(!is_file($back))@rename($dest,$back);}throw $x;}
 }
 public static function botToken(object $b):string{$x=json_decode(Crypt::decryptString($b->token_encrypted),true,8,JSON_THROW_ON_ERROR);abort_unless($x['business']===$b->business_id&&$x['bot']===$b->id&&BotConnectionPolicy::tokenId($x['token'])===(string)$b->telegram_bot_id,409);return $x['token'];}
 public static function origin():string{$o='https://'.(string)getenv('RAILWAY_PUBLIC_DOMAIN');abort_unless(preg_match('~^https://[a-z0-9-]+\.up\.railway\.app$~D',$o)&&!in_array($o,['https://pebisnis-v3-web-staging.up.railway.app','https://pebisnis-v2-web-staging.up.railway.app'],true),503);return $o;}
 public static function connect(string $token,string $expected):string{
  abort_if(CutoverRehearsal::liveLocked(),409,'Cutover rehearsal: koneksi bot terkunci.');
  $c=self::control();abort_unless(!$c->bot_id&&BotConnectionPolicy::tokenId($token)===$expected&&BotConnectionPolicy::allowed($expected,$expected,''),422,'Gunakan bot baru yang bukan Original.');
  $id=(string)Str::uuid();$me=BotConnectionApi::call($token,'getMe');abort_unless(is_array($me)&&BotConnectionPolicy::identity($me,$expected),422,'Identitas bot tidak cocok.');
  abort_unless(BotConnectionPolicy::clean(BotConnectionApi::call($token,'getWebhookInfo')),409,'Bot harus baru, tanpa webhook atau update tertunda.');
  $secret=bin2hex(random_bytes(32));$url=self::origin().'/pilot/webhook/'.$id;
  DB::transaction(function()use($c,$id,$expected,$me,$token,$secret){
   $lock=DB::table('bp_pilot_control')->where('id',1)->lockForUpdate()->first();abort_unless(!$lock->bot_id,409);
   DB::table('bp_bot')->insert(['business_id'=>$c->business_id,'id'=>$id,'telegram_bot_id'=>$expected,'username'=>$me['username'],'token_encrypted'=>Crypt::encryptString(json_encode(['business'=>$c->business_id,'bot'=>$id,'token'=>$token],JSON_THROW_ON_ERROR)),'webhook_secret_hash'=>hash('sha256',$secret),'status'=>'DRAFT','connection_state'=>'CONNECTING']);
   DB::table('bp_pilot_control')->where('id',1)->update(['bot_id'=>$id,'enabled'=>0]);
  });
  // Refuse to replace any existing webhook. Ambiguous results remain CONNECTING for operator review.
  if(BotConnectionApi::call($token,'setWebhook',['url'=>$url,'secret_token'=>$secret,'allowed_updates'=>['message'],'drop_pending_updates'=>false,'max_connections'=>1])!==true)abort(409,'Koneksi belum dikonfirmasi.');
  abort_unless(BotConnectionPolicy::health(BotConnectionApi::call($token,'getWebhookInfo'),$url)==='CONNECTED',409);
  DB::table('bp_bot')->where(['business_id'=>$c->business_id,'id'=>$id])->update(['status'=>'VERIFIED','connection_state'=>'CONNECTED','checked_at'=>now('UTC')]);self::audit('PILOT_BOT_CONNECTED',['bot_id'=>$id]);return $me['username'];
 }
 public static function bot(object $c):?object{return $c->bot_id?DB::table('bp_bot')->where(['business_id'=>$c->business_id,'id'=>$c->bot_id,'status'=>'VERIFIED','connection_state'=>'CONNECTED'])->first():null;}
 public static function invite(int $recipient):string{$c=self::control();$bot=self::bot($c);abort_unless($bot&&$recipient>0&&!$c->verified_at&&!DB::table('bp_pilot_delivery')->exists()&&!DB::table('bp_member')->exists(),409);$code=bin2hex(random_bytes(24));DB::table('bp_pilot_control')->where('id',1)->update(['recipient'=>$recipient,'invite_hash'=>hash('sha256',$code),'invite_until'=>now('UTC')->addMinutes(20)]);return 'https://t.me/'.$bot->username.'?start=pilot_'.$code;}
 public static function webhook(string $id,string $secret,array $u):void{
  $c=self::control();$b=self::bot($c);abort_unless($b&&$b->id===$id&&BotConnectionPolicy::secretMatches($b->webhook_secret_hash,$secret),403);
  $m=$u['message']??null;$uid=$m['from']['id']??null;$n=$u['update_id']??null;$text=$m['text']??null;if(!is_int($uid)||$uid<=0||!is_int($n)||$n<0||($m['from']['is_bot']??null)!==false||($m['chat']['type']??null)!=='private'||($m['chat']['id']??null)!==$uid||!is_string($text))return;
  DB::transaction(function()use($c,$b,$uid,$n,$text){
   $c=DB::table('bp_pilot_control')->where('id',1)->lockForUpdate()->first();
   if($c->recipient===null||(int)$c->recipient!==$uid)return;
   if($c->verified_at!==null){if((int)$c->recipient!==$uid||($c->last_update!==null&&(int)$c->last_update>=$n))return;
    if($text==='/stop'||$text==='/stopmateri'){DB::table('bp_pilot_control')->where('id',1)->update(['enabled'=>0,'verified_at'=>null,'last_update'=>$n]);DB::table('bp_member')->where(['business_id'=>$c->business_id,'bot_id'=>$b->id,'telegram_user_id'=>$uid])->update(['status'=>'PAUSED','consent_at'=>null]);self::audit('PILOT_RECIPIENT_STOPPED');}return;
   }
   if(!preg_match('/^\/start pilot_([a-f0-9]{48})$/D',$text,$p)||!$c->invite_hash||!$c->invite_until||now('UTC')->gte(\Carbon\CarbonImmutable::parse($c->invite_until,'UTC'))||!hash_equals($c->invite_hash,hash('sha256',$p[1])))return;
   DB::table('bp_member')->insert(['business_id'=>$c->business_id,'id'=>(string)Str::uuid(),'bot_id'=>$b->id,'telegram_user_id'=>$uid,'private_chat_id'=>$uid,'chat_verified_at'=>now('UTC'),'consent_at'=>now('UTC'),'status'=>'ACTIVE','paid_status'=>'FREE']);
   DB::table('bp_pilot_control')->where('id',1)->update(['recipient'=>$uid,'verified_at'=>now('UTC'),'invite_hash'=>null,'invite_until'=>null,'last_update'=>$n,'enabled'=>0]);self::audit('PILOT_RECIPIENT_VERIFIED');
  });
 }
 public static function enable(bool $enabled,int $hour):void{self::guard();abort_if($enabled&&CutoverRehearsal::liveLocked(),409,'Emergency hold: pengiriman terkunci.');abort_unless($hour>=0&&$hour<=23,422);DB::transaction(function()use($enabled,$hour){$c=DB::table('bp_pilot_control')->where('id',1)->lockForUpdate()->first();if($enabled)abort_unless(getenv('BP_PILOT_SEND_FREE')==='1'&&self::bot($c)&&$c->recipient&&$c->verified_at&&self::inventory()['episodes']===365&&!DB::table('bp_pilot_delivery')->whereIn('state',['SENDING','UNCERTAIN'])->exists(),409,'Materi, bot, penerima dan izin operator wajib lengkap.');DB::table('bp_pilot_control')->where('id',1)->update(['enabled'=>$enabled?1:0,'hour_wib'=>$hour]);self::audit('PILOT_SCHEDULE_CHANGED',['enabled'=>$enabled,'hour'=>$hour]);});}
 public static function transport(string $token,string $method,array $p,?string $file=null):mixed{
  if(CutoverRehearsal::liveLocked()||BotConnectionPolicy::tokenId($token)===LegacyMemberSnapshot::BOT)throw new \RuntimeException('CUTOVER_TRANSPORT_LOCKED');
  if(!in_array($method,['sendMessage','sendPhoto','deleteMessage'],true)||!BotConnectionPolicy::tokenId($token))throw new \RuntimeException('Transport denied');
  try{$r=Http::withoutRedirecting()->connectTimeout(5)->timeout(15);if($file){$fp=fopen($file,'rb');try{$result=$r->attach('photo',$fp,'episode.jpg')->post('https://api.telegram.org/bot'.$token.'/'.$method,$p);}finally{fclose($fp);}}else $result=$r->asJson()->post('https://api.telegram.org/bot'.$token.'/'.$method,$p);$j=$result->json();if(!$result->successful()||($j['ok']??false)!==true)throw new \RuntimeException();return $j['result'];}catch(\Throwable){throw new \RuntimeException('Telegram result unconfirmed');}
 }
 public static function tick():array{
  $c=self::control();DB::table('bp_pilot_control')->where('id',1)->update(['heartbeat'=>now('UTC')]);$b=self::bot($c);$out=['mode'=>'PREFLIGHT','episodes'=>self::inventory()['episodes'],'bot_ready'=>$b!==null,'recipient_ready'=>$c->verified_at!==null,'sent'=>0,'deleted'=>0];
  if(CutoverRehearsal::liveLocked()||getenv('BP_PILOT_SEND_FREE')!=='1'||!$b)return $out;
  $token=self::botToken($b);$out['mode']='LIMITED_FREE_PILOT';
  foreach(DB::table('bp_pilot_delivery')->where('state','SENT')->where('sent_at','<=',now('UTC')->subHours(24))->limit(20)->get() as $d){
   try{if(now('UTC')->gte(\Carbon\CarbonImmutable::parse($d->sent_at,'UTC')->addHours(48)))throw new \RuntimeException();if(self::transport($token,'deleteMessage',['chat_id'=>(int)$d->recipient,'message_id'=>(int)$d->message_id])!==true)throw new \RuntimeException();DB::table('bp_pilot_delivery')->where(['episode'=>$d->episode,'part'=>$d->part])->update(['state'=>'DELETED','deleted_at'=>now('UTC')]);$out['deleted']++;}catch(\Throwable){DB::table('bp_pilot_delivery')->where(['episode'=>$d->episode,'part'=>$d->part])->update(['state'=>'DELETE_FAILED']);}
  }
  if(!$c->enabled||!$c->verified_at||!$c->recipient||$out['episodes']!==365||DB::table('bp_pilot_delivery')->whereIn('state',['SENDING','UNCERTAIN','DELETE_FAILED'])->exists()||(int)now('Asia/Jakarta')->hour<(int)$c->hour_wib)return $out;
  // At most one real episode in this pilot. No automatic retry of an ambiguous send.
  if(DB::table('bp_pilot_delivery')->exists())return $out;
  $e=DB::table('bp_episode as e')->join('bp_episode_current as p',fn($j)=>$j->on('p.catalog_id','=','e.catalog_id')->on('p.episode','=','e.episode')->on('p.revision','=','e.revision'))->where(['e.catalog_id'=>SingleProduct::ID,'e.episode'=>1])->first(['e.*']);abort_unless($e,409);
  $src=DB::table('bp_catalog_source')->where(['catalog_id'=>SingleProduct::ID,'episode'=>1,'revision'=>$e->revision])->first();$path=self::ROOT.'/media/'.$e->media_sha256;CatalogBundle::image($path,$e->media_sha256,(int)$src->media_bytes);
  $parts=[['method'=>'sendPhoto','params'=>['caption'=>'EPS 001 — '.mb_substr($e->title,0,250),'protect_content'=>'true'],'file'=>$path]];
  foreach(json_decode($e->parts,true,16,JSON_THROW_ON_ERROR) as $p)foreach(mb_str_split($p,3500) as $chunk)$parts[]=['method'=>'sendMessage','params'=>['text'=>$chunk,'protect_content'=>true],'file'=>null];
  abort_if(count($parts)>30,409,'Episode needs manual review.');
  foreach($parts as $i=>$part){
   $key=['episode'=>1,'part'=>$i];$ok=DB::transaction(function()use($key,$c,$e,$b){$lock=DB::table('bp_pilot_control')->where('id',1)->lockForUpdate()->first();if(!$lock->enabled||!$lock->verified_at||(int)$lock->recipient!==(int)$c->recipient)return false;DB::table('bp_pilot_delivery')->insert($key+['business_id'=>$c->business_id,'bot_id'=>$b->id,'recipient'=>$c->recipient,'revision'=>$e->revision,'state'=>'SENDING','sent_at'=>now('UTC')]);return true;});if(!$ok)break;
   try{$r=self::transport($token,$part['method'],['chat_id'=>(int)$c->recipient]+$part['params'],$part['file']);if(!is_int($r['message_id']??null)||($r['chat']['id']??null)!==(int)$c->recipient)throw new \RuntimeException();DB::table('bp_pilot_delivery')->where($key)->update(['state'=>'SENT','message_id'=>$r['message_id'],'sent_at'=>now('UTC')]);$out['sent']++;}
   catch(\Throwable){DB::table('bp_pilot_delivery')->where($key)->update(['state'=>'UNCERTAIN']);DB::table('bp_pilot_control')->where('id',1)->update(['enabled'=>0,'last_error'=>'SEND_UNCONFIRMED']);break;}
  }DB::table('bp_pilot_control')->where('id',1)->update(['enabled'=>0]);return $out;
 }
}
