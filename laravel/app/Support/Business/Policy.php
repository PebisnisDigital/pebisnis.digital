<?php
declare(strict_types=1);
namespace App\Support\Business;
final class Policy{
 // Input only after Telegram webhook secret and private update are verified.
 // The database adapter must look up bot by its verified bot identity, never request-supplied tenant.
 public static function owner(object $bot,object $business,?object $owner,int $actor,int $chat,string $chatType,string $action):bool{
  return $chatType==='private'&&$actor>0&&$chat===$actor
   &&$bot->status==='VERIFIED'&&$business->status==='ACTIVE'
   &&$bot->business_id===$business->id
   &&$owner!==null&&$owner->business_id===$business->id
   &&(int)$owner->telegram_user_id===$actor&&$owner->verified_at!==null&&$owner->revoked_at===null
   &&match($action){'price','settings'=> $owner->role==='OWNER','dashboard','members'=>in_array($owner->role,['OWNER','OPERATOR'],true),default=>false};
 }
 public static function license(object $business,object $license,object $catalog,\DateTimeImmutable $now):bool{
  return $business->status==='ACTIVE'&&$license->business_id===$business->id&&$license->catalog_id===$catalog->id
   &&$catalog->status==='PUBLISHED'&&$license->status==='ACTIVE'
   &&new \DateTimeImmutable($license->starts_at,new \DateTimeZone('UTC'))<=$now
   &&new \DateTimeImmutable($license->expires_at,new \DateTimeZone('UTC'))>$now;
 }
 public static function price(int $normal,?int $promo,?\DateTimeImmutable $start,?\DateTimeImmutable $end,\DateTimeImmutable $now):int{
  if($normal<1)throw new \InvalidArgumentException('Invalid normal price');
  if($promo===null){if($start!==null||$end!==null)throw new \InvalidArgumentException('Invalid promo');return $normal;}
  if($promo<1||$promo>$normal||!$start||!$end||$end<=$start)throw new \InvalidArgumentException('Invalid promo');
  return $now>=$start&&$now<$end?$promo:$normal;
 }
 // No sending here: plan a migration after source progress and private chat evidence are verified.
 public static function resume(bool $existing,?int $lastCompleted,?int $verifiedGroupLast,int $sourceBotId,int $targetBotId,bool $privateVerified,bool $consent,bool $paid):array{
  if($sourceBotId<0||$targetBotId<=0)throw new \InvalidArgumentException('Invalid bot identity');
  foreach([$lastCompleted,$verifiedGroupLast] as $n)if($n!==null&&($n<0||$n>365))throw new \InvalidArgumentException('Invalid progress');
  $last=$existing?($lastCompleted??$verifiedGroupLast):0;
  $origin=!$existing?'NEW':($lastCompleted!==null?'VERIFIED_MEMBER':($verifiedGroupLast!==null?'VERIFIED_GROUP':'UNKNOWN'));
  $same=$sourceBotId>0&&$sourceBotId===$targetBotId;
  // A different bot needs its own verified private chat; do not transfer the source consent.
  $chat=$same&&$privateVerified&&$consent;
  $state=$last===365?'COMPLETE':($last!==null&&$chat&&!$paid?'READY':'HOLD');
  return ['last_completed'=>$last,'next_episode'=>$last!==null&&$last<365?$last+1:null,'origin'=>$origin,'state'=>$state,'needs_private_chat'=>!$chat,'paid'=>$paid];
 }
}
