<?php
declare(strict_types=1);
namespace App\Support\Business;
final class SchedulerPolicy{
 public static function initial(string $origin,?int $last,bool $privateConsent,bool $paid):array{
  if(!in_array($origin,['NEW','VERIFIED_MEMBER','VERIFIED_GROUP','UNKNOWN'],true)||($last!==null&&($last<0||$last>365))||($origin==='NEW'&&$last!==0)||($origin==='UNKNOWN'&&$last!==null)||($origin!=='UNKNOWN'&&$last===null))throw new \InvalidArgumentException('Invalid fixture progress');
  return ['last_completed'=>$last??0,'state'=>$last===365?'COMPLETE':($origin!=='UNKNOWN'&&$privateConsent&&!$paid?'READY':'HOLD'),'next_episode'=>$last!==null&&$last<365?$last+1:null];
 }
 public static function maySend(object $buyer,object $schedule,string $kind):bool{
  if(!in_array($buyer->status,['FREE','PENDING'],true))return false;
  return match($kind){
   'EPISODE'=>(bool)$buyer->daily_enabled&&$schedule->state==='READY'&&$schedule->origin!=='UNKNOWN'&&(int)$schedule->last_completed<365,
   'FOLLOWUP'=>$buyer->status==='PENDING'&&(bool)$buyer->followup_enabled&&$schedule->origin!=='UNKNOWN'&&$schedule->followup_due_at!==null&&in_array($schedule->state,['READY','COMPLETE'],true),
   default=>false};
 }
 public static function nextDaily(\DateTimeImmutable $sent):\DateTimeImmutable{return $sent->modify('+24 hours');}
 public static function deleteDue(\DateTimeImmutable $sent):\DateTimeImmutable{return $sent->modify('+24 hours');}
 public static function retry(int $attempt,\DateTimeImmutable $at):array{
  if($attempt<1||$attempt>3)throw new \InvalidArgumentException('Invalid attempt');
  return $attempt===3?['state'=>'FAILED','due'=>$at]:['state'=>'RETRY','due'=>$at->modify('+'.(5*(2**($attempt-1))).' minutes')];
 }
}
