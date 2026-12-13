<?php
declare(strict_types=1);
namespace App\Support\Business;
final class PricePolicy{
 public static function parse(string $text):?array{
  if(!preg_match('/^\/harga (IDR|XTR) ([1-9][0-9]{0,8})(?: ([1-9][0-9]{0,8}) ([1-9][0-9]{0,2}))?$/D',$text,$m))return null;
  $currency=$m[1];$normal=(int)$m[2];$promo=isset($m[3])?(int)$m[3]:null;$days=isset($m[4])?(int)$m[4]:null;
  if($normal>($currency==='XTR'?100000:999999999)||($promo!==null&&($promo>$normal||$days>365)))return null;
  return compact('currency','normal','promo','days');
 }
 public static function snapshot(string $business,object $offer,object $price,\DateTimeImmutable $now):array{
  if($offer->business_id!==$business||$price->business_id!==$business||$price->offer_id!==$offer->id||!in_array($offer->currency,['IDR','XTR'],true)||(int)$price->revision<1)throw new \InvalidArgumentException('Invalid price scope');
  $utc=new \DateTimeZone('UTC');
  $amount=Policy::price((int)$price->normal_amount,$price->promo_amount===null?null:(int)$price->promo_amount,$price->promo_start===null?null:new \DateTimeImmutable($price->promo_start,$utc),$price->promo_end===null?null:new \DateTimeImmutable($price->promo_end,$utc),$now);
  return ['business_id'=>$business,'offer_id'=>$offer->id,'price_revision'=>(int)$price->revision,'currency'=>$offer->currency,'amount'=>$amount,'quoted_at'=>$now->setTimezone($utc)->format('Y-m-d H:i:s.u')];
 }
 public static function confirmable(object $draft,string $business,string $bot,int $actor,string $nonce,int $revision,\DateTimeImmutable $now):bool{
  return $draft->business_id===$business&&$draft->bot_id===$bot&&(int)$draft->telegram_user_id===$actor&&$draft->used_at===null&&hash_equals($draft->nonce_hash,hash('sha256',$nonce))&&(int)$draft->base_revision===$revision&&new \DateTimeImmutable($draft->expires_at,new \DateTimeZone('UTC'))>$now;
 }
}
