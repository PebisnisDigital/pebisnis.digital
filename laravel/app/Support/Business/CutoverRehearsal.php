<?php
declare(strict_types=1);
namespace App\Support\Business;
final class CutoverRehearsal{
 // Stage 24B.7 has no live release mechanism. Future activation requires separately reviewed code.
 public static function liveLocked():bool{return true;}
 public static function evidence():array{try{$e=json_decode((string)getenv('BP_CUTOVER_EVIDENCE'),true,16,JSON_THROW_ON_ERROR);return is_array($e)?$e:[];}catch(\Throwable){return [];}}
 public static function transition(array $s,string $action):array{
  if(!is_bool($s['original']??null)||!is_bool($s['pilot']??null)||!is_bool($s['emergency']??null)||($s['original']&&$s['pilot']))throw new \InvalidArgumentException('INVALID_OR_DUAL_SENDER');
  switch($action){
   case 'request_pilot':
    if($s['original']||$s['emergency']||($s['pending_delete']??-1)!==0||($s['pending_other']??-1)!==0||($s['updates_pending']??-1)!==0||($s['running_or_leased']??-1)!==0||($s['dead_reviewed']??false)!==true||($s['source_match']??false)!==true||($s['backup_verified']??false)!==true||($s['access_parity']??false)!==true||($s['webhook_verified']??false)!==true||($s['operator_approved']??false)!==true)throw new \InvalidArgumentException('CUTOVER_PREREQUISITES_MISSING');
    // Hypothetical transition only, not runtime authorization.
    $s['pilot']=true;break;
   case 'pause_original':$s['original']=false;break;
   case 'emergency_stop':$s['pilot']=false;$s['emergency']=true;break;
   case 'rollback':$s['pilot']=false;$s['original']=true;$s['emergency']=true;break;
   default:throw new \InvalidArgumentException('UNKNOWN_ACTION');
  }
  return $s;
 }
 public static function report(array $snapshot,array $e,array $backup):array{
  $members=$snapshot['members'];$n=count($members);$claims=0;$orders=0;$known=0;$blocked=0;$paid=0;$unsafe=0;
  foreach($members as $m){
   $claims+=count($m['claims']);$orders+=count($m['orders']);
   $uid=(int)$m['telegram_user_id'];$result=LegacyMemberSnapshot::resolve($snapshot,['message'=>['from'=>['id'=>$uid,'is_bot'=>false],'chat'=>['id'=>$uid,'type'=>'private'],'text'=>'Halo']]);
   $known+=(int)(($result['result']??null)==='KNOWN_HOLD');$blocked+=(int)(($result['result']??null)==='BLOCKED');
   $unsafe+=(int)(($result['send_eligible']??true)!==false||($result['access_granted']??true)!==false||($result['start_required_for_identity']??true)!==false);
   $paid+=(int)($m['payment']==='LEGACY_PAID_REVIEW');
  }
  $match=($e['version']??null)===1&&($e['members']??null)===$n&&($e['claims']??null)===$claims&&($e['orders']??null)===$orders&&is_string($e['source_digest']??null)&&hash_equals($e['source_digest'],MigrationControl::digest($members));
  $fresh=is_string($e['observed_at']??null)&&strtotime($e['observed_at'])!==false&&strtotime($e['observed_at'])<=time()+60&&time()-strtotime($e['observed_at'])<=900;
  $ops=[];foreach(['jobs_dead','pending_delete','pending_other','running_or_leased','updates_pending','paid_buyers','paid_orders','valid_link_orders','access_sent_orders','approved_proof_orders'] as $k)$ops[$k]=is_int($e[$k]??null)&&$e[$k]>=0?$e[$k]:null;
  $base=['original'=>true,'pilot'=>false,'emergency'=>false,'source_match'=>$match,'backup_verified'=>($backup['verified']??false)===true,'pending_delete'=>$ops['pending_delete'],'pending_other'=>$ops['pending_other'],'running_or_leased'=>$ops['running_or_leased'],'updates_pending'=>$ops['updates_pending'],'dead_reviewed'=>false,'access_parity'=>false,'webhook_verified'=>false,'operator_approved'=>false];
  try{self::transition($base,'request_pilot');$denied=false;}catch(\InvalidArgumentException){$denied=true;}
  $rollback=self::transition(self::transition($base,'pause_original'),'rollback');
  $emergency=self::transition($base,'emergency_stop');
  return ['observed_at'=>$e['observed_at']??null,'source_match'=>$match,'fresh_at_check'=>$fresh,'snapshot_members'=>$n,'snapshot_claims'=>$claims,'snapshot_orders'=>$orders,'member_count_delta'=>is_int($e['members']??null)?$e['members']-$n:null,'claim_count_delta'=>is_int($e['claims']??null)?$e['claims']-$claims:null,'order_count_delta'=>is_int($e['orders']??null)?$e['orders']-$orders:null,'backup'=>$backup,'identity'=>['known_hold'=>$known,'blocked'=>$blocked,'unsafe'=>$unsafe,'all_recognized'=>$known+$blocked===$n&&$unsafe===0],'paid_members_protected'=>$paid,'operations'=>$ops,'dead_by_type'=>is_array($e['dead_by_type']??null)?$e['dead_by_type']:[],'original_bot_active_record'=>($e['original_bot_active']??false)===true,'scheduler'=>$e['scheduler']??null,'disposition'=>['dead'=>'QUARANTINE_NO_REPLAY','pending_delete'=>'ORIGINAL_OWNS_UNTIL_DRAINED','updates_pending'=>'HOLD_MANUAL_RECONCILIATION','magic_links'=>'KEEP_ORIGINAL_UNCHANGED'],'checks'=>['dual_sender_denied'=>$denied,'rollback_original_only'=>$rollback['original']&&!$rollback['pilot']&&$rollback['emergency'],'emergency_pilot_off'=>!$emergency['pilot']&&$emergency['emergency'],'runtime_transport_locked'=>self::liveLocked()],'cutover'=>'LOCKED','send_live'=>false,'payment_live'=>false,'webhook_changed'=>false,'sent'=>0];
 }
}
