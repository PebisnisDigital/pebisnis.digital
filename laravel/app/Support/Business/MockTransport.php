<?php
declare(strict_types=1);
namespace App\Support\Business;
final class MockTransport{
 public static function guard():void{
  PilotApp::guard();
  if(!CutoverRehearsal::liveLocked()||getenv('BP_PILOT_SEND_FREE')!=='0'||getenv('BUSINESS_SEND_LIVE')!=='0'||getenv('BUSINESS_PAYMENT_LIVE')!=='0'||PilotApp::control()->bot_id||PilotApp::control()->enabled)throw new \RuntimeException('MOCK_ONLY');
 }
 private static function key(string $provider):string{
  if(!in_array($provider,['telegram','qris'],true))throw new \InvalidArgumentException('PROVIDER');
  $k=(string)config('app.key');if(strlen($k)<32)throw new \RuntimeException('MOCK_KEY_MISSING');return hash_hmac('sha256','BP_TRANSPORT_MOCK_V1|'.$provider,$k,true);
 }
 public static function signature(string $provider,int $ts,string $body):string{return hash_hmac('sha256',$ts.'.'.$body,self::key($provider));}
 public static function telegramSecret():string{return bin2hex(self::key('telegram'));}
 public static function verify(string $provider,string $body,string $ts,string $sig,string $secret,int $now):array{
  if(!in_array($provider,['telegram','qris'],true)||strlen($body)>8192||!preg_match('/^[0-9]{10}$/D',$ts)||abs($now-(int)$ts)>300||!preg_match('/^[a-f0-9]{64}$/D',$sig)||!hash_equals(self::signature($provider,(int)$ts,$body),$sig)||($provider==='telegram'&&!hash_equals(self::telegramSecret(),$secret)))throw new \InvalidArgumentException('AUTH_DENIED');
  try{$v=json_decode($body,true,12,JSON_THROW_ON_ERROR);}catch(\Throwable){throw new \InvalidArgumentException('INVALID_JSON');}
  if(!is_array($v)||($v['mode']??null)!=='MOCK'||($v['provider']??null)!==$provider||!is_string($v['event_id']??null)||!preg_match('/^[a-zA-Z0-9_-]{8,80}$/D',$v['event_id'])||!is_array($v['data']??null))throw new \InvalidArgumentException('INVALID_ENVELOPE');
  $d=$v['data'];
  if($provider==='telegram'){
   $m=$d['message']??null;if(!is_array($m)||!is_array($m['from']??null)||!is_array($m['chat']??null))throw new \InvalidArgumentException('INVALID_MESSAGE');$id=$m['from']['id']??null;$n=$d['update_id']??null;
   if(!is_int($id)||$id<BotParityEngine::FIXTURE_MIN||$id>BotParityEngine::FIXTURE_MIN+3||!is_int($n)||$n<100||$n>281474976710655||($m['from']['is_bot']??null)!==false||($m['chat']['type']??null)!=='private'||($m['chat']['id']??null)!==$id||!is_string($m['text']??null)||mb_strlen($m['text'])>500)throw new \InvalidArgumentException('FIXTURE_ONLY');
   // Reconstruct allowlisted fields. Never process arbitrary real Telegram payload.
   $d=['update_id'=>$n,'message'=>['from'=>['id'=>$id,'is_bot'=>false],'chat'=>['id'=>$id,'type'=>'private'],'text'=>$m['text']]];
  }else{
   if(!is_string($d['order']??null)||!preg_match('/^[a-f0-9]{32}$/D',$d['order'])||!is_int($d['amount']??null)||$d['amount']<1||$d['amount']>100000000||($d['status']??null)!=='PAID')throw new \InvalidArgumentException('PAYMENT_INVALID');
   $d=['order'=>$d['order'],'amount'=>$d['amount'],'status'=>'PAID'];
  }
  return ['provider'=>$provider,'event_key'=>$provider.':'.$v['event_id'],'digest'=>hash('sha256',json_encode($d,JSON_THROW_ON_ERROR)),'data'=>$d];
 }
 // No HTTP client or external credentials. Failure modes are synthetic fixtures only.
 public static function deliver(array $row):string{
  if(($row['transport']??null)!=='MOCK'||!is_int($row['uid']??null)||$row['uid']<BotParityEngine::FIXTURE_MIN||$row['uid']>(PHP_SAPI==='cli'?BotParityEngine::LOAD_MAX:BotParityEngine::FIXTURE_MAX))return 'PERMANENT';
  return match($row['fault']??'none'){'retry_once'=>($row['attempts']===1?'RETRYABLE_PRE_SEND':'ACK'),'retry_always'=>'RETRYABLE_PRE_SEND','ambiguous'=>'AMBIGUOUS','permanent'=>'PERMANENT',default=>'ACK'};
 }
}
