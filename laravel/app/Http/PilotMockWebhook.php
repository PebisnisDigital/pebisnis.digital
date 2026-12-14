<?php
declare(strict_types=1);
namespace App\Http;
use App\Support\Business\{MockTransport as M,PilotAdminDemo as D,BotParityEngine};
use Illuminate\Http\Request;
final class PilotMockWebhook{
 public function receive(Request $r,string $provider){
  if(strlen($r->getContent())>8192)return response()->json(['result'=>'BODY_TOO_LARGE'],413);
  if(!in_array($provider,['telegram','qris'],true)||!$r->isJson())return response()->json(['result'=>'INVALID_ENVELOPE'],415);
  try{$v=M::verify($provider,$r->getContent(),(string)$r->header('X-BP-Mock-Timestamp'),(string)$r->header('X-BP-Mock-Signature'),(string)$r->header('X-Telegram-Bot-Api-Secret-Token'),time());}catch(\InvalidArgumentException){return response()->json(['result'=>'MOCK_VALIDATION_DENIED'],403);}
  M::guard();$result=D::with(D::runtimeKey(),fn(BotParityEngine $e)=>$e->mockWebhook($v));
  return response()->json(['result'=>$result['result'],'mode'=>'MOCK','actual_sent'=>0,'actual_payments'=>0],match($result['result']){'WEBHOOK_CONFLICT'=>409,'EMERGENCY_HOLD','INGRESS_CAP_HOLD'=>503,default=>200});
 }
}
