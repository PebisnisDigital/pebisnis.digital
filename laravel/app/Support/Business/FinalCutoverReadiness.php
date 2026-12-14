<?php
declare(strict_types=1);
namespace App\Support\Business;
final class FinalCutoverReadiness{
 public static function build(array $cutover,array $e,array $remote):array{
  $ops=$cutover['operations']??[];$n=fn($k)=>is_int($e[$k]??null)&&$e[$k]>=0?$e[$k]:null;
  $total=$n('updates_pending');$resp=$n('updates_with_response');$claim=$n('updates_with_claim_only');$unknown=$n('updates_without_evidence');
  $classified=$total!==null&&$resp!==null&&$claim!==null&&$unknown!==null&&$resp+$claim+$unknown===$total;
  $dead=$n('jobs_dead');$types=$e['dead_by_type']??[];$deadClassified=$dead!==null&&is_array($types)&&array_sum($types)===$dead;
  $paid=$n('paid_orders');$sent=$n('access_sent_orders');$links=$n('valid_link_orders');$proof=$n('approved_proof_orders');
  $checks=[
   'SOURCE_FINGERPRINT_MATCH'=>($cutover['source_match']??false)===true,
   'SOURCE_AUDIT_FRESH'=>($cutover['fresh_at_check']??false)===true,
   'LOCAL_BACKUP_RESTORE'=>($cutover['backup']['restore_rehearsed']??false)===true,
   'SEPARATE_STORAGE_RESTORE'=>($remote['verified']??false)===true&&($remote['remote_restore_rehearsed']??false)===true,
   'RECOVERY_KEY_ESCROW'=>($remote['recovery_key_escrow_verified']??false)===true,
   'DEAD_CLASSIFIED_NO_REPLAY'=>$deadClassified&&CutoverRehearsal::liveLocked(),
   'DEAD_DISPOSITION_APPROVED'=>false,
   'DELETION_DRAINED'=>$n('pending_delete')===0&&$n('pending_delete_missing_claim')===0,
   'OTHER_JOBS_DRAINED'=>$n('pending_other')===0&&$n('running_or_leased')===0,
   'UPDATE_EVIDENCE_CLASSIFIED'=>$classified,
   'UPDATES_RESOLVED'=>$classified&&$total===0,
   'ORIGINAL_ACCESS_RECORDS_PRESENT'=>$paid!==null&&$paid>0&&$paid===$sent&&$paid===$links,
   'PAYMENT_EVIDENCE_COMPLETE'=>$paid!==null&&$paid===$proof,
   'V3_ACCESS_PARITY_TESTED'=>false,
   'DAILY_CONSENT_POLICY_APPROVED'=>false,
   'ORIGINAL_SENDER_STOP_VERIFIED'=>false,
   'WEBHOOK_CUTOVER_APPROVED'=>false,
   'LIVE_TRANSPORT_LOCKED'=>CutoverRehearsal::liveLocked(),
  ];
  return ['observed_at'=>$cutover['observed_at']??null,'checks'=>$checks,'blockers'=>array_keys(array_filter($checks,fn($x)=>!$x)),'cutover'=>'LOCKED','updates'=>['total'=>$total,'response_evidence'=>$resp,'claim_only'=>$claim,'no_evidence'=>$unknown,'classification_complete'=>$classified],'deletions'=>['pending'=>$n('pending_delete'),'due'=>$n('pending_delete_due'),'missing_claim'=>$n('pending_delete_missing_claim'),'earliest'=>$e['pending_delete_earliest']??null,'latest'=>$e['pending_delete_latest']??null,'historical_succeeded'=>$n('delete_jobs_succeeded')],'dead'=>['total'=>$dead,'classified'=>$deadClassified,'replay_allowed'=>false,'original_rows_changed'=>false],'paid'=>['buyers'=>$n('paid_buyers'),'orders'=>$paid,'access_sent'=>$sent,'valid_links'=>$links,'approved_proofs'=>$proof,'v3_access_granted'=>false],'consent'=>['marketing_explicit'=>$n('marketing_explicit'),'opted_out'=>$n('marketing_opted_out'),'no_preference'=>$n('no_preference'),'daily_consent_fields'=>$n('daily_consent_column'),'daily_send_eligible'=>0],'remote_backup'=>$remote,'send_live'=>false,'payment_live'=>false];
 }
}
