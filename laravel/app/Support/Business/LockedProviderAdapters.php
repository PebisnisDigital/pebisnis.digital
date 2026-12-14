<?php
declare(strict_types=1);
namespace App\Support\Business;
final class LockedProviderAdapters{
 public const LEGACY_HOST='pebisnisdigital-sepia.vercel.app';
 public static function guard():void{MockTransport::guard();if(!CutoverRehearsal::liveLocked())throw new \RuntimeException('PRODUCTION_LOCK_REQUIRED');}
 public static function dispatch(array $plan):never{throw new \RuntimeException('PRODUCTION_TRANSPORT_LOCKED');}
 public static function telegramPlan(string $method,array $p):array{
  self::guard();if(!in_array($method,['getMe','getWebhookInfo','sendMessage','sendPhoto','deleteMessage','answerCallbackQuery','getChatMember','getFile'],true))throw new \InvalidArgumentException('METHOD_DENIED');
  // Request description only. No token, networking, registration or URL changes.
  if(in_array($method,['sendMessage','sendPhoto','deleteMessage','getChatMember'],true)&&(!is_int($p['chat_id']??null)||$p['chat_id']===0))throw new \InvalidArgumentException('CHAT_ID');
  if($method==='sendMessage'&&(!is_string($p['text']??null)||mb_strlen($p['text'])<1||mb_strlen($p['text'])>4096))throw new \InvalidArgumentException('TEXT');
  return ['provider'=>'TELEGRAM','method'=>'POST','endpoint'=>'https://api.telegram.org/bot{TOKEN}/'.$method,'body'=>$p,'locked'=>true];
 }
 public static function telegramIngress(string $raw,string $supplied,string $secret):array{
  if(strlen($raw)>64000||strlen($secret)<16||strlen($secret)>256||!preg_match('/^[A-Za-z0-9_-]+$/D',$secret)||!hash_equals($secret,$supplied))throw new \InvalidArgumentException('TELEGRAM_AUTH');
  try{$x=json_decode($raw,true,24,JSON_THROW_ON_ERROR);}catch(\Throwable){throw new \InvalidArgumentException('TELEGRAM_JSON');}
  if(!is_array($x)||!is_int($x['update_id']??null)||$x['update_id']<0)throw new \InvalidArgumentException('UPDATE_ID');
  $types=array_values(array_intersect(array_keys($x),['message','edited_message','channel_post','edited_channel_post','callback_query','my_chat_member','chat_member']));
  if(count($types)!==1||!is_array($x[$types[0]]))throw new \InvalidArgumentException('UPDATE_KIND');
  return ['event_key'=>'telegram:'.$x['update_id'],'kind'=>$types[0],'body_sha256'=>hash('sha256',$raw),'decision'=>'VALIDATED_HOLD','network_calls'=>0];
 }
 public static function telegramOutcome(int $status,?array $response,bool $definiteBeforeSend=false):array{
  if($definiteBeforeSend)return ['state'=>'RETRYABLE_PRE_SEND','retry_after'=>60];
  if($status===200&&($response['ok']??null)===true&&array_key_exists('result',$response))return ['state'=>'ACK','retry_after'=>0];
  if($status===429&&($response['ok']??null)===false&&($response['error_code']??null)===429&&is_int($response['parameters']['retry_after']??null)&&$response['parameters']['retry_after']>=1&&$response['parameters']['retry_after']<=86400)return ['state'=>'RATE_LIMIT_REJECTED','retry_after'=>$response['parameters']['retry_after']];
  if(in_array($status,[400,401,403,404],true)&&($response['ok']??null)===false&&($response['error_code']??null)===$status)return ['state'=>'PERMANENT_REJECTED','retry_after'=>0];
  return ['state'=>'AMBIGUOUS_NO_REPLAY','retry_after'=>0];
 }
 public static function qrisPlan(int $amount,string $description,string $method,bool $test):array{
  self::guard();if($amount<1||$amount>100000000||mb_strlen($description)>180||trim($description)===''||!in_array($method,['qris_one','qris_two','qris_three','qris_four'],true))throw new \InvalidArgumentException('QRIS_ORDER');
  $body=['action'=>'api_create_qris','account_id'=>'{ACCOUNT_ID}','secret_token'=>'{SECRET_TOKEN}','amount'=>(string)$amount,'description'=>$description,'qris_method'=>$method,'callback_url'=>'{APPROVED_CALLBACK_URL}'];if($test)$body['test']='1';
  return ['provider'=>'BUATQRIS','method'=>'POST','endpoint'=>'https://api.buatqris.site','content_type'=>'application/x-www-form-urlencoded','body'=>$body,'locked'=>true,'retry_create'=>'NEVER_ON_UNKNOWN_OUTCOME'];
 }
 private static function amount(mixed $v):?int{if(is_int($v)&&$v>=0&&$v<=100000000)return $v;if(is_string($v)&&preg_match('/^(0|[1-9][0-9]{0,8})$/D',$v)&&(int)$v<=100000000)return (int)$v;return null;}
 public static function qrisIngress(string $raw,string $signature,string $secret,array $order,int $now):array{
  if(strlen($raw)>64000||strlen($secret)<16||!preg_match('/^sha256=[a-f0-9]{64}$/Di',$signature)||!hash_equals('sha256='.hash_hmac('sha256',$raw,$secret),strtolower($signature)))throw new \InvalidArgumentException('QRIS_AUTH');
  try{$v=json_decode($raw,true,16,JSON_THROW_ON_ERROR);}catch(\Throwable){throw new \InvalidArgumentException('QRIS_JSON');}
  if(!is_array($v)||!is_string($v['transaction_id']??null)||!preg_match('/^[A-Za-z0-9_-]{1,128}$/D',$v['transaction_id'])||!is_string($v['event']??null)||!is_string($v['status']??null))throw new \InvalidArgumentException('QRIS_EVENT');
  $p=$v['paid_at']??null;$t=is_string($p)?strtotime($p):false;
  $amount=self::amount($v['amount']??null);$total=self::amount($v['total_amount']??null);
  $ok=$v['event']==='payment.success'&&strtolower($v['status'])==='success'&&($v['is_test']??null)===false&&($order['gateway_is_test']??null)===false&&($order['is_test']??null)===false&&($order['payment_gateway']??null)==='BUATQRIS'&&($order['status']??null)==='PENDING_PAYMENT'&&($order['transaction_id']??null)===$v['transaction_id']&&$amount!==null&&$amount>0&&$amount===($order['requested_amount']??null)&&$total!==null&&$total===$order['total_amount']&&$t!==false&&$t<=$now+60&&$t>=($order['created_at']??PHP_INT_MAX)&&$t<=($order['expires_at']??0);
  return ['event_key'=>'buatqris:'.$v['transaction_id'].':payment.success','body_sha256'=>hash('sha256',$raw),'decision'=>$ok?'MATCHED_PAYMENT_HOLD':'PAYMENT_REVIEW_HOLD','payment_changed'=>false];
 }
 public static function legacyLink(string $url,string $tokenHash,array $order,int $expiry,int $now):array{
  $u=parse_url($url);$ok=is_array($u)&&($u['scheme']??null)==='https'&&($u['host']??null)===self::LEGACY_HOST&&($u['path']??null)==='/akses'&&!isset($u['user'])&&!isset($u['pass'])&&!isset($u['port'])&&!isset($u['query'])&&preg_match('/^token=([a-f0-9]{64})$/D',$u['fragment']??'',$m)&&preg_match('/^[a-f0-9]{64}$/D',$tokenHash)&&BlockerReview::magic($m[1],$tokenHash,$order,$expiry,$now);
  return ['decision'=>$ok?'PRESERVE_ORIGINAL_LINK_HOLD':'INVALID_OR_EXPIRED_HOLD','access_granted'=>false,'reissue'=>false,'network_calls'=>0];
 }
}
