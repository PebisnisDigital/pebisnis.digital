<?php
declare(strict_types=1);
namespace App\Support\Business;
use App\Http\BusinessAdmin;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
final class BotConnection{
 public static function enabled():bool{return BusinessAdmin::ready()&&config('business.connection_enabled')===true&&getenv('BUSINESS_SEND_LIVE')!=='1'&&getenv('BUSINESS_PAYMENT_LIVE')!=='1'&&is_string(config('business.origin'))&&BotConnectionPolicy::callback(config('business.origin'),'00000000-0000-0000-0000-000000000000')!==null;}
 public static function approved(string $id):bool{return BotConnectionPolicy::allowed($id,(string)config('business.new_bot_ids'),(string)config('business.protected_bot_ids'));}
 private static function guard():void{abort_unless(self::enabled(),503,'Koneksi bot baru belum diizinkan.');}
 private static function audit(string $id,string $action):void{DB::table('bp_audit')->insert(['business_id'=>$id,'action'=>$action,'details'=>'{}']);}
 private static function target(string $business,string $bot):object{
  $b=DB::table('bp_business')->where(['id'=>$business,'status'=>'DRAFT'])->first();
  $t=DB::table('bp_bot')->where(['id'=>$bot,'business_id'=>$business])->first();
  abort_unless($b&&$t&&$t->status!=='DISABLED'&&self::approved((string)$t->telegram_bot_id),409);
  return $t;
 }
 private static function token(object $t):string{
  try{$token=Crypt::decryptString($t->token_encrypted);}catch(\Throwable){abort(409,'Token tidak tersedia.');}
  abort_unless(BotConnectionPolicy::tokenId($token)===(string)$t->telegram_bot_id,409);return $token;
 }
 private static function endpoint(string $id):string{
  $u=BotConnectionPolicy::callback((string)config('business.origin'),$id);abort_unless($u,503);return $u;
 }
 public static function registerStored(string $business):void{
  self::guard();abort_unless(PartnerProfile::ready(),503);
  DB::transaction(function()use($business){
   $b=DB::table('bp_business')->where('id',$business)->lockForUpdate()->first();abort_unless($b&&$b->status==='DRAFT',409);
   $p=DB::table('bp_partner_profile')->where('business_id',$business)->lockForUpdate()->first();
   abort_unless($p&&$p->bot_token_encrypted&&$p->bot_username&&$p->bot_telegram_id,422,'Lengkapi token dan username di profil bisnis.');
   try{$token=PartnerProfile::secret($business,'bot_token',$p->bot_token_encrypted);}catch(\Throwable){abort(409,'Token profil tidak dapat dibuka.');}
   $id=BotConnectionPolicy::tokenId($token);
   abort_unless($id&&$id===(string)$p->bot_telegram_id&&self::approved($id)&&strtolower($p->bot_username)!=='pebisnis_digital_bot',422,'Bot baru belum diizinkan atau identitas tidak cocok.');
   abort_if(DB::table('bp_bot')->where('telegram_bot_id',$id)->orWhere('username',$p->bot_username)->exists(),409,'Bot sudah terdaftar.');
   try{$me=BotConnectionApi::call($token,'getMe');$info=BotConnectionApi::call($token,'getWebhookInfo');}catch(\Throwable){abort(422,'Verifikasi Telegram gagal.');}
   abort_unless(is_array($me)&&BotConnectionPolicy::identity($me,$id)&&strcasecmp($me['username'],$p->bot_username)===0&&is_array($info)&&BotConnectionPolicy::clean($info),409,'Identitas berbeda, webhook sudah dipakai, atau ada antrean pesan. Bot tidak diubah.');
   abort_if(DB::table('bp_bot')->where('telegram_bot_id',$id)->orWhere('username',$me['username'])->exists(),409);
   DB::table('bp_bot')->insert(['id'=>(string)Str::uuid(),'business_id'=>$business,'telegram_bot_id'=>$id,'username'=>$me['username'],'token_encrypted'=>Crypt::encryptString($token),'status'=>'DRAFT','connection_state'=>'IDENTIFIED','checked_at'=>now('UTC')]);
   self::audit($business,'BOT_STORED_IDENTITY_VERIFIED');
  });
 }
 public static function connect(string $business,string $bot):void{
  self::guard();
  // Save secret hash before external call. An uncertain call is never automatically retried.
  $t=DB::transaction(function()use($business,$bot){
   DB::table('bp_business')->where('id',$business)->lockForUpdate()->first();
   $t=self::target($business,$bot);abort_unless($t->connection_state==='IDENTIFIED',409,'Koneksi perlu pemeriksaan manual.');
   $secret=bin2hex(random_bytes(32));
   DB::table('bp_bot')->where(['id'=>$bot,'business_id'=>$business])->update(['webhook_secret_hash'=>hash('sha256',$secret),'connection_state'=>'CONNECTING','checked_at'=>now('UTC')]);
   return [$t,$secret];
  });
  [$row,$secret]=$t;$url=self::endpoint($bot);$state='REVIEW';$verified=false;
  try{
   $token=self::token($row);$me=BotConnectionApi::call($token,'getMe');$info=BotConnectionApi::call($token,'getWebhookInfo');
   if(is_array($me)&&BotConnectionPolicy::identity($me,(string)$row->telegram_bot_id)&&strcasecmp($me['username'],$row->username)===0&&is_array($info)&&BotConnectionPolicy::clean($info)){
    $ok=BotConnectionApi::call($token,'setWebhook',['url'=>$url,'secret_token'=>$secret,'allowed_updates'=>['message','callback_query'],'drop_pending_updates'=>false,'max_connections'=>1]);
    if($ok===true){$after=BotConnectionApi::call($token,'getWebhookInfo');$verified=is_array($after)&&BotConnectionPolicy::health($after,$url)==='CONNECTED';}
   }
  }catch(\Throwable){/* deliberately no retry, no raw error logging */}
  if($verified)$state='CONNECTED';
  DB::transaction(function()use($business,$bot,$state,$verified){
   DB::table('bp_business')->where('id',$business)->lockForUpdate()->first();
   $t=DB::table('bp_bot')->where(['id'=>$bot,'business_id'=>$business,'connection_state'=>'CONNECTING'])->lockForUpdate()->first();abort_unless($t,409);
   DB::table('bp_bot')->where('id',$bot)->update(['status'=>$verified?'VERIFIED':'DRAFT','connection_state'=>$state,'checked_at'=>now('UTC')]);
   self::audit($business,$verified?'BOT_WEBHOOK_CONNECTED':'BOT_WEBHOOK_REVIEW');
  });
  abort_unless($verified,409,'Webhook belum terkonfirmasi. Jangan ulangi sebelum pemeriksaan manual.');
 }
 public static function inspect(string $business,string $bot):void{
  self::guard();$t=self::target($business,$bot);$state='REVIEW';$pending=null;
  try{
   $token=self::token($t);$me=BotConnectionApi::call($token,'getMe');$info=BotConnectionApi::call($token,'getWebhookInfo');
   if(is_array($me)&&BotConnectionPolicy::identity($me,(string)$t->telegram_bot_id)&&strcasecmp($me['username'],$t->username)===0&&is_array($info)){$state=BotConnectionPolicy::clean($info)?'CLEAN':BotConnectionPolicy::health($info,self::endpoint($bot));$pending=is_int($info['pending_update_count']??null)&&$info['pending_update_count']>=0?$info['pending_update_count']:null;}
  }catch(\Throwable){}
  // A matching URL alone cannot prove Telegram has the intended secret. Never promote.
  DB::transaction(function()use($business,$bot,$state,$pending,$t){
   DB::table('bp_business')->where('id',$business)->lockForUpdate()->first();
   $cur=DB::table('bp_bot')->where(['id'=>$bot,'business_id'=>$business])->lockForUpdate()->first();
   abort_unless($cur&&$cur->connection_state===$t->connection_state&&$cur->connection_state!=='CONNECTING',409);
   $next=$cur->status==='VERIFIED'&&$cur->connection_state==='CONNECTED'&&$state==='CONNECTED'?'CONNECTED':($cur->connection_state==='IDENTIFIED'&&$state==='CLEAN'?'IDENTIFIED':'REVIEW');
   DB::table('bp_bot')->where('id',$bot)->update(['connection_state'=>$next,'checked_at'=>now('UTC'),'pending_updates'=>$pending]);
   self::audit($business,'BOT_CONNECTION_INSPECTED');
  });
 }
}
