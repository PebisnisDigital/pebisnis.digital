<?php
declare(strict_types=1);
namespace App\Support\Business;
use Illuminate\Support\Facades\Http;
final class BotConnectionApi{
 // No sendMessage, getUpdates, deleteWebhook, or other transport method exists in this stage.
 public static function call(string $token,string $method,array $params=[]):mixed{
  if(!in_array($method,['getMe','getWebhookInfo','setWebhook'],true)||!BotConnectionPolicy::tokenId($token))throw new \LogicException('Unsupported connection method');
  try{
   $r=Http::asJson()->acceptJson()->withoutRedirecting()->connectTimeout(4)->timeout(9)->post('https://api.telegram.org/bot'.$token.'/'.$method,$params);
   $body=$r->json();if(!$r->successful()||!is_array($body)||($body['ok']??null)!==true||!array_key_exists('result',$body))throw new \RuntimeException();
   return $body['result'];
  }catch(\Throwable){throw new \RuntimeException('Telegram connection not confirmed');}
 }
}
