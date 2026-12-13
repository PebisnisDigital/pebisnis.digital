<?php
declare(strict_types=1);
namespace App\Support\Business;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
final class CentralCs{
 public static function enabled():bool{return BotConnection::enabled()&&config('business.cs_preview')===true;}
 public static function receive(string $botId,string $secret,array $u):bool{
  if(!self::enabled())return false;
  return DB::transaction(function()use($botId,$secret,$u){
   $initial=DB::table('bp_bot')->where('id',$botId)->first(['business_id']);if(!$initial)return false;
   $b=DB::table('bp_business')->where('id',$initial->business_id)->lockForUpdate()->first();
   $bot=DB::table('bp_bot')->where(['id'=>$botId,'business_id'=>$initial->business_id])->lockForUpdate()->first();
   if(!$b||!$bot||!BotConnection::approved((string)$bot->telegram_bot_id)||!BotConnectionPolicy::secretMatches($bot->webhook_secret_hash,$secret))return false;
   $p=CentralCsPolicy::incoming($u,(int)$bot->telegram_bot_id);if(!$p)return false;
   $owner=DB::table('bp_owner')->where(['business_id'=>$b->id,'telegram_user_id'=>$p['actor']])->first();
   if(BotMenu::role($bot,$b,$owner,$p['actor'])!=='CUSTOMER')return false;
   $scope=['business_id'=>$b->id,'bot_id'=>$botId];
   if(DB::table('bp_cs_message')->where($scope+['update_id'=>$p['update']])->exists())return true;
   $thread=DB::table('bp_cs_thread')->where($scope+['telegram_user_id'=>$p['actor']])->lockForUpdate()->first();
   $now=now('UTC');
   if(!$thread){$id=(string)Str::uuid();DB::table('bp_cs_thread')->insert($scope+['id'=>$id,'telegram_user_id'=>$p['actor'],'private_chat_id'=>$p['chat'],'display_name'=>$p['name'],'status'=>'OPEN','unread'=>1,'updated_at'=>$now]);}
   else{$id=$thread->id;DB::table('bp_cs_thread')->where($scope+['id'=>$id])->update(['display_name'=>$p['name'],'status'=>'OPEN','unread'=>min(1000000,(int)$thread->unread+1),'updated_at'=>$now]);}
   DB::table('bp_cs_message')->insert($scope+['thread_id'=>$id,'direction'=>'IN','kind'=>$p['kind'],'body'=>$p['body'],'file_id'=>$p['file'],'update_id'=>$p['update'],'telegram_message_id'=>$p['message'],'delivery'=>'RECEIVED','created_at'=>$now]);
   return true;
  });
 }
 public static function simulateReply(string $business,string $botId,string $threadId,string $requestId,string $body):void{
  abort_unless(self::enabled(),503,'CS preview belum aktif.');
  abort_unless(trim($body)!==''&&mb_strlen($body)<=4096,422);
  DB::transaction(function()use($business,$botId,$threadId,$requestId,$body){
   $b=DB::table('bp_business')->where('id',$business)->lockForUpdate()->first();
   $bot=DB::table('bp_bot')->where(['business_id'=>$business,'id'=>$botId])->lockForUpdate()->first();
   $scope=['business_id'=>$business,'bot_id'=>$botId];$t=DB::table('bp_cs_thread')->where($scope+['id'=>$threadId])->lockForUpdate()->first();
   abort_unless($b&&$bot&&$t&&BotConnection::approved((string)$bot->telegram_bot_id)&&CentralCsPolicy::route($t,$bot,$b),409,'Rute tidak valid.');
   $old=DB::table('bp_cs_message')->where($scope+['request_id'=>$requestId])->first();
   if($old){abort_unless($old->thread_id===$threadId&&$old->body===$body,409);return;}
   abort_if($t->status==='CLOSED',409,'Buka kembali percakapan.');
   DB::table('bp_cs_message')->insert($scope+['thread_id'=>$threadId,'direction'=>'OUT','kind'=>'TEXT','body'=>$body,'request_id'=>$requestId,'delivery'=>'SIMULATED','created_at'=>now('UTC')]);
   DB::table('bp_cs_thread')->where($scope+['id'=>$threadId])->update(['updated_at'=>now('UTC')]);
   // No worker or real outbound queue. A simulated reply is NOT a delivered reply.
   DB::table('bp_audit')->insert(['business_id'=>$business,'action'=>'CS_REPLY_SIMULATED','details'=>json_encode(['bot_id'=>$botId,'thread_id'=>$threadId],JSON_THROW_ON_ERROR)]);
  });
 }
 public static function status(string $business,string $botId,string $threadId,string $status):void{
  abort_unless(self::enabled(),503,'CS preview belum aktif.');
  abort_unless(in_array($status,['OPEN','WAITING','CLOSED','READ'],true),422);
  DB::transaction(function()use($business,$botId,$threadId,$status){
   $b=DB::table('bp_business')->where('id',$business)->lockForUpdate()->first();abort_unless($b,404);
   $key=['business_id'=>$business,'bot_id'=>$botId,'id'=>$threadId];$t=DB::table('bp_cs_thread')->where($key)->lockForUpdate()->first();abort_unless($t,404);
   $changes=$status==='READ'?['unread'=>0]:['status'=>$status,'updated_at'=>now('UTC')];
   DB::table('bp_cs_thread')->where($key)->update($changes);
   DB::table('bp_audit')->insert(['business_id'=>$business,'action'=>'CS_'.$status,'details'=>json_encode(['thread_id'=>$threadId],JSON_THROW_ON_ERROR)]);
  });
 }
}
