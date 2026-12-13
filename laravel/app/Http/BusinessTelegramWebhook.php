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
  if(!\App\Support\Business\PricePreview::process($bot,$secret,$u)&&!\App\Support\Business\CentralCs::receive($bot,$secret,$u)) \App\Support\Business\MenuPreview::process($bot,$secret,$u);
  return response()->json(['ok'=>true]);
 }
}
