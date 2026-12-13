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
  $u=json_decode($r->getContent(),true,16);if(!is_array($u))return response()->json(['ok'=>true]);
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
