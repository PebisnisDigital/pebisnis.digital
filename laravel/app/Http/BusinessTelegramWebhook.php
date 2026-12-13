<?php
declare(strict_types=1);
namespace App\Http;
use App\Support\Business\BotConnection;
use App\Support\Business\BotConnectionPolicy;
use App\Support\Business\OwnerCapture;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
final class BusinessTelegramWebhook{
 public function __invoke(Request $r,string $bot){
  abort_unless(BotConnection::enabled(),404);
  $t=DB::table('bp_bot')->where(['id'=>$bot,'status'=>'VERIFIED','connection_state'=>'CONNECTED'])->first(['id','telegram_bot_id','webhook_secret_hash']);
  $secret=$r->header('X-Telegram-Bot-Api-Secret-Token');
  abort_unless($t&&BotConnection::approved((string)$t->telegram_bot_id)&&BotConnectionPolicy::secretMatches($t->webhook_secret_hash,$secret),403);
  abort_if(strlen($r->getContent())>65536,413);
  $u=json_decode($r->getContent(),true,16);abort_unless(is_array($u)&&!array_is_list($u)&&is_int($u['update_id']??null)&&$u['update_id']>=0,422,'Invalid update.');
  // Ignore unsupported update types; reject malformed supported envelopes before dispatch.
  if(!array_key_exists('message',$u)&&!array_key_exists('callback_query',$u))return response()->json(['ok'=>true]);
  abort_if(isset($u['message'],$u['callback_query']),422,'Ambiguous update.');
  $callback=array_key_exists('callback_query',$u);
  $event=$callback?($u['callback_query']??null):($u['message']??null);
  abort_unless(is_array($event)&&is_array($event['from']??null),422,'Invalid event.');
  $msg=$callback?($event['message']??null):$event;
  if($callback&&$msg===null)return response()->json(['ok'=>true]);
  abort_unless(is_array($msg)&&is_array($msg['chat']??null),422,'Invalid chat.');
  foreach(['text','caption'] as $key)if(array_key_exists($key,$msg))abort_unless(is_string($msg[$key]),422,'Invalid text.');
  if($callback)abort_unless(is_string($event['data']??null)&&strlen($event['data'])<=64&&is_array($msg['from']??null),422,'Invalid callback.');
  if(array_key_exists('photo',$msg)){
   abort_unless(is_array($msg['photo'])&&array_is_list($msg['photo'])&&count($msg['photo'])<=10,422,'Invalid photo.');
   foreach($msg['photo'] as $photo)abort_unless(is_array($photo)&&is_string($photo['file_id']??null)&&strlen($photo['file_id'])<=512,422,'Invalid photo.');
  }
  if(array_key_exists('document',$msg))abort_unless(is_array($msg['document'])&&is_string($msg['document']['file_id']??null)&&strlen($msg['document']['file_id'])<=512,422,'Invalid document.');
  // Capture-only prefix; legacy invites cannot grant OWNER via webhook.
  if(OwnerCapture::isCapture($u)){
   OwnerCapture::claim($bot,$secret,$u);
   return response()->json(['ok'=>true]);
  }
  if(\App\Support\Business\Branding::receive($bot,$secret,$u))return response()->json(['ok'=>true]);
  if(\App\Support\Business\ManualPaymentPreview::process($bot,$secret,$u))return response()->json(['ok'=>true]);
  if(\App\Support\Business\BuatQrisPreview::process($bot,$secret,$u))return response()->json(['ok'=>true]);
  if(\App\Support\Business\BuyerAccess::receive($bot,$secret,$u))return response()->json(['ok'=>true]);
  if(\App\Support\Business\MessageTemplates::receive($bot,$secret,$u))return response()->json(['ok'=>true]);
  if(\App\Support\Business\Notifications::receive($bot,$secret,$u))return response()->json(['ok'=>true]);
  if(\App\Support\Business\Campaigns::receive($bot,$secret,$u))return response()->json(['ok'=>true]);
  if(\App\Support\Business\CentralContent::receive($bot,$secret,$u))return response()->json(['ok'=>true]);
  // Route all menu callbacks exclusively to menu policy. No fallback to CS or price mutations.
  $cb=$u['callback_query']['data']??null;
  if(is_string($cb)&&(str_starts_with($cb,'bp:o:')||str_starts_with($cb,'bp:c:'))){
   \App\Support\Business\MenuPreview::process($bot,$secret,$u);
  }elseif(!\App\Support\Business\PricePreview::process($bot,$secret,$u)&&!is_array($u['callback_query']??null)){
   if(\App\Support\Business\BotMenu::input($u,(int)$t->telegram_bot_id)!==null)\App\Support\Business\MenuPreview::process($bot,$secret,$u);
   else \App\Support\Business\CentralCs::receive($bot,$secret,$u);
  }
  return response()->json(['ok'=>true]);
 }
}
