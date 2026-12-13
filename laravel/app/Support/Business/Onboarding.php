<?php
declare(strict_types=1);
namespace App\Support\Business;
use App\Http\BusinessAdmin;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
final class Onboarding{
 private static function guard():void{abort_unless(BusinessAdmin::ready(),503);}
 private static function audit(string $business,string $action,?int $actor=null):void{
  DB::table('bp_audit')->insert(['business_id'=>$business,'actor_telegram_id'=>$actor,'action'=>$action,'details'=>'{}']);
 }
 public static function assign(string $id,string $user):void{
  self::guard();
  abort_unless(Str::isUuid($id)&&preg_match('/^[1-9][0-9]{0,15}$/D',$user),422);
  DB::transaction(function()use($id,$user){
   $b=DB::table('bp_business')->where('id',$id)->lockForUpdate()->first();abort_unless($b&&$b->status==='DRAFT',409);
   $owners=DB::table('bp_owner')->where('business_id',$id)->whereNull('revoked_at')->lockForUpdate()->get();
   abort_if($owners->isNotEmpty(),409,'Pemilik sudah ditetapkan. Penggantian perlu prosedur khusus.');
   DB::table('bp_owner')->insert(['business_id'=>$id,'telegram_user_id'=>$user,'role'=>'OWNER']);self::audit($id,'OWNER_ASSIGNED');
  });
 }
 public static function issue(string $id,string $botId,string $user):string{
  self::guard();abort_unless(BotConnection::enabled(),503);
  return DB::transaction(function()use($id,$botId,$user){
   $b=DB::table('bp_business')->where('id',$id)->lockForUpdate()->first();abort_unless($b&&$b->status==='DRAFT',409);
   $bot=DB::table('bp_bot')->where(['id'=>$botId,'business_id'=>$id,'status'=>'VERIFIED','connection_state'=>'CONNECTED'])->lockForUpdate()->first();
   abort_unless($bot&&BotConnection::approved((string)$bot->telegram_bot_id)&&is_string($bot->webhook_secret_hash)&&preg_match('/^[a-f0-9]{64}$/D',$bot->webhook_secret_hash)&&preg_match('/^[A-Za-z0-9_]{5,32}$/D',$bot->username),409,'Bot harus diverifikasi dahulu.');
   $o=DB::table('bp_owner')->where(['business_id'=>$id,'telegram_user_id'=>$user,'role'=>'OWNER'])->lockForUpdate()->first();
   abort_unless($o&&$o->verified_at===null&&$o->revoked_at===null,409);
   DB::table('bp_owner_invite')->where(['business_id'=>$id,'telegram_user_id'=>$user])->whereNull('used_at')->whereNull('revoked_at')->update(['revoked_at'=>now('UTC')]);
   $token=InvitePolicy::token();DB::table('bp_owner_invite')->insert(['id'=>(string)Str::uuid(),'business_id'=>$id,'bot_id'=>$botId,'telegram_user_id'=>$user,'token_hash'=>InvitePolicy::digest($token),'expires_at'=>now('UTC')->addMinutes(30)]);
   self::audit($id,'OWNER_INVITE_ISSUED');
   return 'https://t.me/'.$bot->username.'?start='.$token;
  });
 }
 // Internal handler invoked only by the dedicated verified webhook. No sends.
 public static function claim(string $botId,string $secret,array $update):string{
  self::guard();if(!BotConnection::enabled())return 'DENIED';
  if(!Str::isUuid($botId)||!preg_match('/^[A-Za-z0-9_-]{32,256}$/D',$secret))return 'DENIED';
  $a=InvitePolicy::actor($update);if(!$a)return 'DENIED';
  $bot=DB::table('bp_bot')->where(['id'=>$botId,'status'=>'VERIFIED','connection_state'=>'CONNECTED'])->first();
  if(!$bot||!BotConnection::approved((string)$bot->telegram_bot_id)||!is_string($bot->webhook_secret_hash)||!hash_equals($bot->webhook_secret_hash,hash('sha256',$secret)))return 'DENIED';
  return DB::transaction(function()use($botId,$secret,$a,$bot){
   $b=DB::table('bp_business')->where('id',$bot->business_id)->lockForUpdate()->first();
   if(!$b||$b->status!=='DRAFT')return 'DENIED';
   $bot=DB::table('bp_bot')->where(['id'=>$botId,'business_id'=>$b->id,'status'=>'VERIFIED','connection_state'=>'CONNECTED'])->lockForUpdate()->first();
   if(!$bot||!BotConnection::approved((string)$bot->telegram_bot_id)||!is_string($bot->webhook_secret_hash)||!hash_equals($bot->webhook_secret_hash,hash('sha256',$secret)))return 'DENIED';
   $o=DB::table('bp_owner')->where(['business_id'=>$b->id,'telegram_user_id'=>$a['user']])->lockForUpdate()->first();
   $i=DB::table('bp_owner_invite')->where(['business_id'=>$b->id,'bot_id'=>$botId,'token_hash'=>InvitePolicy::digest($a['token'])])->lockForUpdate()->first();
   if(!$o||!$i||!InvitePolicy::accepts($i,$bot,$o,$a['user'],new \DateTimeImmutable('now',new \DateTimeZone('UTC'))))return 'DENIED';
   DB::table('bp_owner_invite')->where('id',$i->id)->update(['used_at'=>now('UTC')]);
   DB::table('bp_owner')->where(['business_id'=>$b->id,'telegram_user_id'=>$a['user']])->update(['verified_at'=>now('UTC')]);
   self::audit($b->id,'OWNER_TELEGRAM_VERIFIED',$a['user']);
   return 'VERIFIED_DRAFT';
  });
 }
}
