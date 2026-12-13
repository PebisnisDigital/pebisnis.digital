<?php
declare(strict_types=1);
namespace App\Support\Business;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
final class OwnerCapture{
 public static function ready():bool{return DB::getSchemaBuilder()->hasTable('bp_owner_capture');}
 public static function enabled():bool{return self::ready()&&BotConnection::enabled();}
 private static function business(string $id):object{
  $b=DB::table('bp_business')->where('id',$id)->lockForUpdate()->first();abort_unless($b&&$b->status==='DRAFT',409,'Bisnis harus berstatus draft.');return $b;
 }
 private static function bot(string $business,string $bot):?object{
  $t=DB::table('bp_bot')->where(['business_id'=>$business,'id'=>$bot,'status'=>'VERIFIED','connection_state'=>'CONNECTED'])->lockForUpdate()->first();
  if(!$t||!BotConnection::approved((string)$t->telegram_bot_id)||!is_string($t->webhook_secret_hash)||!preg_match('/^[a-f0-9]{64}$/D',$t->webhook_secret_hash)||!preg_match('/^[A-Za-z0-9_]{5,32}$/D',$t->username))return null;
  return $t;
 }
 private static function owner(string $business):?object{
  $o=DB::table('bp_owner')->where('business_id',$business)->whereNull('revoked_at')->lockForUpdate()->get();
  abort_unless($o->count()<=1&&($o->isEmpty()||$o->first()->role==='OWNER'),409,'Kepemilikan membutuhkan pemeriksaan khusus.');
  return $o->first();
 }
 private static function audit(string $business,string $action,?int $actor=null):void{
  DB::table('bp_audit')->insert(['business_id'=>$business,'actor_telegram_id'=>$actor,'action'=>$action,'details'=>'{}']);
 }
 public static function issue(string $business,string $bot):array{
  abort_unless(self::enabled(),503,'Bot verifikasi belum diaktifkan.');
  return DB::transaction(function()use($business,$bot){
   self::business($business);$t=self::bot($business,$bot);abort_unless($t,409,'Gunakan bot baru yang terverifikasi dan terhubung.');
   $owner=self::owner($business);abort_if($owner&&$owner->verified_at!==null,409,'OWNER sudah terverifikasi.');
   DB::table('bp_owner_capture')->where('business_id',$business)->whereIn('status',['PENDING','CLAIMED'])->update(['status'=>'REVOKED']);
   $token='uid_'.rtrim(strtr(base64_encode(random_bytes(32)),'+/','-_'),'=');$id=(string)Str::uuid();$at=now('UTC');
   DB::table('bp_owner_capture')->insert(['id'=>$id,'business_id'=>$business,'bot_id'=>$bot,'token_hash'=>hash('sha256',$token),'expected_user_id'=>$owner->telegram_user_id??null,'status'=>'PENDING','expires_at'=>$at->copy()->addMinutes(30)]);
   self::audit($business,'OWNER_CAPTURE_ISSUED');
   return ['business'=>$business,'id'=>$id,'url'=>'https://t.me/'.$t->username.'?start='.$token];
  });
 }
 public static function isCapture(array $u):bool{
  $text=$u['message']['text']??null;
  return is_string($text)&&(str_starts_with($text,'/start uid_')||str_starts_with($text,'/start own_'));
 }
 public static function claim(string $bot,string $secret,array $u):bool{
  if(!self::enabled()||!Str::isUuid($bot))return false;
  $m=$u['message']??null;$f=$m['from']??null;$chat=$m['chat']??null;$text=$m['text']??null;
  if(!is_array($m)||!is_array($f)||!is_array($chat)||!is_int($u['update_id']??null)||$u['update_id']<0||($chat['type']??null)!=='private'||($f['is_bot']??null)!==false||!is_int($f['id']??null)||$f['id']<=0||$f['id']>9999999999999999||($chat['id']??null)!==$f['id']||!is_string($text)||!preg_match('/^\/start (uid_[A-Za-z0-9_-]{43})$/D',$text,$match))return false;
  $candidate=DB::table('bp_bot')->where('id',$bot)->first(['business_id']);if(!$candidate)return false;
  $id=$candidate->business_id;$uid=$f['id'];$hash=hash('sha256',$match[1]);$username=$f['username']??null;
  if(!is_string($username)||!preg_match('/^[A-Za-z0-9_]{5,32}$/D',$username))$username=null;
  return DB::transaction(function()use($id,$bot,$secret,$uid,$hash,$username){
   $b=DB::table('bp_business')->where('id',$id)->lockForUpdate()->first();if(!$b||$b->status!=='DRAFT')return false;
   $t=self::bot($id,$bot);if(!$t||!BotConnectionPolicy::secretMatches($t->webhook_secret_hash,$secret))return false;
   $r=DB::table('bp_owner_capture')->where(['business_id'=>$id,'bot_id'=>$bot,'token_hash'=>$hash,'status'=>'PENDING'])->lockForUpdate()->first();
   $at=now('UTC');if(!$r||\Carbon\CarbonImmutable::parse($r->expires_at,'UTC')->lte($at)||($r->expected_user_id!==null&&(string)$r->expected_user_id!==(string)$uid))return false;
   $owners=DB::table('bp_owner')->where('business_id',$id)->whereNull('revoked_at')->lockForUpdate()->get();
   if($owners->count()>1||($owners->isNotEmpty()&&($owners->first()->role!=='OWNER'||$owners->first()->verified_at!==null||(string)$owners->first()->telegram_user_id!==(string)$uid)))return false;
   if(DB::table('bp_owner')->where(['business_id'=>$id,'telegram_user_id'=>$uid])->whereNotNull('revoked_at')->exists())return false;
   DB::table('bp_owner_capture')->where(['id'=>$r->id,'business_id'=>$id])->update(['status'=>'CLAIMED','claimed_user_id'=>$uid,'claimed_username'=>$username,'claimed_at'=>$at,'approval_expires_at'=>$at->copy()->addHours(24)]);
   self::audit($id,'OWNER_CAPTURE_CLAIMED',$uid);return true;
  });
 }
 public static function approve(string $business,string $capture,string $user):void{
  abort_unless(self::enabled(),503);
  DB::transaction(function()use($business,$capture,$user){
   self::business($business);
   $r=DB::table('bp_owner_capture')->where(['id'=>$capture,'business_id'=>$business])->lockForUpdate()->first();
   abort_unless($r&&$r->status==='CLAIMED'&&(string)$r->claimed_user_id===$user&&$r->approval_expires_at&&\Carbon\CarbonImmutable::parse($r->approval_expires_at,'UTC')->isFuture(),409,'Klaim tidak tersedia atau sudah kedaluwarsa.');
   abort_unless(self::bot($business,$r->bot_id),409,'Bot tidak lagi memenuhi syarat.');
   $o=self::owner($business);
   abort_if($o&&((string)$o->telegram_user_id!==$user||$o->verified_at!==null),409,'Pemilik berbeda atau sudah terverifikasi.');
   if(!$o){
    abort_if(DB::table('bp_owner')->where(['business_id'=>$business,'telegram_user_id'=>$user])->exists(),409,'Owner pernah dicabut.');
    DB::table('bp_owner')->insert(['business_id'=>$business,'telegram_user_id'=>$user,'role'=>'OWNER','verified_at'=>now('UTC')]);
   }else DB::table('bp_owner')->where(['business_id'=>$business,'telegram_user_id'=>$user])->update(['verified_at'=>now('UTC')]);
   DB::table('bp_owner_capture')->where(['id'=>$capture,'business_id'=>$business])->update(['status'=>'APPROVED','approved_at'=>now('UTC')]);
   DB::table('bp_owner_capture')->where('business_id',$business)->whereIn('status',['PENDING','CLAIMED'])->update(['status'=>'REVOKED']);
   DB::table('bp_owner_invite')->where('business_id',$business)->whereNull('used_at')->whereNull('revoked_at')->update(['revoked_at'=>now('UTC')]);
   self::audit($business,'OWNER_CAPTURE_APPROVED',(int)$user);
  });
 }
 public static function revoke(string $business,string $capture):void{
  abort_unless(self::ready(),503);
  DB::transaction(function()use($business,$capture){
   self::business($business);
   $n=DB::table('bp_owner_capture')->where(['business_id'=>$business,'id'=>$capture])->whereIn('status',['PENDING','CLAIMED'])->update(['status'=>'REVOKED']);
   abort_unless($n===1,409);self::audit($business,'OWNER_CAPTURE_REVOKED');
  });
 }
 public static function data(string $business):array{
  abort_unless(self::ready(),503);
  $b=DB::table('bp_business')->where('id',$business)->first(['id','name','status','kind']);abort_unless($b,404);
  $bots=DB::table('bp_bot')->where(['business_id'=>$business,'status'=>'VERIFIED','connection_state'=>'CONNECTED'])->get(['id','username','telegram_bot_id','webhook_secret_hash'])->filter(fn($t)=>BotConnection::approved((string)$t->telegram_bot_id)&&is_string($t->webhook_secret_hash)&&preg_match('/^[a-f0-9]{64}$/D',$t->webhook_secret_hash))->map(fn($t)=>['id'=>$t->id,'username'=>$t->username])->values();
  $owners=DB::table('bp_owner')->where('business_id',$business)->whereNull('revoked_at')->get(['telegram_user_id','role','verified_at']);
  $rows=DB::table('bp_owner_capture')->where('business_id',$business)->orderByDesc('created_at')->limit(20)->get(['id','bot_id','expected_user_id','claimed_user_id','claimed_username','status','expires_at','claimed_at','approval_expires_at','approved_at']);
  foreach($rows as $r){$r->display_status=$r->status;if($r->status==='PENDING'&&\Carbon\CarbonImmutable::parse($r->expires_at,'UTC')->isPast())$r->display_status='EXPIRED';if($r->status==='CLAIMED'&&\Carbon\CarbonImmutable::parse($r->approval_expires_at,'UTC')->isPast())$r->display_status='EXPIRED';}
  $owner=$owners->count()===1&&$owners->first()->role==='OWNER'?$owners->first():null;
  return ['business'=>$b,'bots'=>$bots,'captures'=>$rows,'owner'=>$owner,'canIssue'=>self::enabled()&&$b->status==='DRAFT'&&$bots->isNotEmpty()&&($owners->isEmpty()||($owner&&$owner->verified_at===null))];
 }
}
