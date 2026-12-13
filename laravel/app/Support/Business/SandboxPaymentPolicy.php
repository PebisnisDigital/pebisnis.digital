<?php
declare(strict_types=1);
namespace App\Support\Business;
final class SandboxPaymentPolicy{
 public static function receipt(object $order,array $receipt,\DateTimeImmutable $now):bool{
  return $order->status==='PENDING'&&($receipt['mode']??null)==='SANDBOX'&&($receipt['status']??null)==='PAID'&&($receipt['business_id']??null)===$order->business_id&&($receipt['order_id']??null)===$order->id&&($receipt['currency']??null)===$order->currency&&is_int($receipt['amount']??null)&&$receipt['amount']===(int)$order->amount&&$receipt['amount']>0&&new \DateTimeImmutable($order->expires_at,new \DateTimeZone('UTC'))>$now;
 }
 public static function paidState():array{return ['status'=>'PAID','daily_enabled'=>0,'followup_enabled'=>0];}
 public static function token():string{return bin2hex(random_bytes(32));}
 public static function validToken(mixed $v):bool{return is_string($v)&&preg_match('/^[a-f0-9]{64}$/D',$v)===1;}
 public static function redeemable(object $row,string $token,\DateTimeImmutable $now):bool{
  return self::validToken($token)&&$row->used_at===null&&hash_equals($row->token_hash,hash('sha256',$token))&&new \DateTimeImmutable($row->expires_at,new \DateTimeZone('UTC'))>$now;
 }
}
