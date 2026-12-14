<?php
declare(strict_types=1);
namespace App\Support\Business;
final class FinalCutoverReadiness{
 public static function build(array $cutover,array $e,array $remote,array $clearance=[]):array{
  $ops=$cutover['operations']??[];$n=fn($k)=>is_int($e[$k]??null)&&$e[$k]>=0?$e[$k]:null;
  $total=$n('updates_pending');$resp=$n('updates_with_response');$claim=$n('updates_with_claim_only');$unknown=$n('updates_without_evidence');
  $classified=$total!==null&&$resp!==null&&$claim!==null&&$unknown!==null&&$resp+$claim+$unknown===$total;
  $dead=$n('jobs_dead');$types=$e['dead_by_type']??[];$deadClassified=$dead!==null&&is_array($types)&&array_sum($types)===$dead;
  $paid=$n('paid_orders');$sent=$n('access_sent_orders');$links=$n('valid_link_orders');$proof=$n('approved_proof_orders');
  $adminDecision=LegacyAdminEntitlement::evaluate($e,$clearance,OperationalClearance::env('BP_LEGACY_ADMIN_ENTITLEMENT_DECISION'));
  $checks=[
   'SOURCE_FINGERPRINT_MATCH'=>($cutover['source_match']??false)===true,
   'SOURCE_AUDIT_FRESH'=>($cutover['fresh_at_check']??false)===true,
   'LOCAL_BACKUP_RESTORE'=>($cutover['backup']['restore_rehearsed']??false)===true,
   'SEPARATE_STORAGE_RESTORE'=>($remote['verified']??false)===true&&($remote['remote_restore_rehearsed']??false)===true,
   'INDEPENDENT_BASE_RECOVERY'=>($clearance['base_recovery_verified']??false)===true,
   'DELTA_RECONCILED'=>($clearance['source_delta_verified']??false)===true,
   'DELTA_ARCHIVE_VERIFIED'=>($clearance['source_delta_verified']??false)===true&&(($clearance['delta_claims']??-1)===0||($clearance['delta_archive_verified']??false)===true),
   'LATEST_INDEPENDENT_RECOVERY'=>($clearance['latest_independent_recovery']??false)===true||(($clearance['base_recovery_verified']??false)===true&&($clearance['delta_claims']??-1)===0),
   'DEAD_CLASSIFIED_NO_REPLAY'=>$deadClassified&&CutoverRehearsal::liveLocked(),
   'DEAD_DISPOSITION_APPROVED'=>($clearance['dead_approved']??false)===true,
   'DELETION_DRAINED'=>$n('pending_delete')===0&&$n('pending_delete_missing_claim')===0,
   'OTHER_JOBS_DRAINED'=>$n('pending_other')===0&&$n('running_or_leased')===0,
   'UPDATE_EVIDENCE_CLASSIFIED'=>$classified,
   'UPDATE_REVIEW_APPROVED'=>($clearance['updates_review_complete']??false)===true,
   'UPDATES_RESOLVED'=>$classified&&$total===0,
   'ORIGINAL_ACCESS_RECORDS_PRESENT'=>$paid!==null&&$paid>0&&$paid===$sent&&$paid===$links,
   'PAYMENT_EVIDENCE_COMPLETE'=>$paid!==null&&$paid===$proof,
   'PAID_ADMIN_RECORDS_MATCH'=>($clearance['paid_orders_matched']??false)===true&&$paid!==null&&($clearance['paid_valid_access_records']??-1)===$paid,
   'V3_ACCESS_PARITY_TESTED'=>false,
   'DAILY_CONSENT_POLICY_APPROVED'=>($clearance['consent_policy_approved']??false)===true,
   'ORIGINAL_SENDER_STOP_VERIFIED'=>false,
   'TELEGRAM_PROVIDER_REAL_VERIFIED'=>false,
   'QRIS_PROVIDER_REAL_VERIFIED'=>false,
   'CROSS_SYSTEM_SENDER_FENCE_VERIFIED'=>false,
   'REGISTRY_CONFIRMED_HOLD'=>($clearance['registry_confirmed']??false)===true,
   'WEBHOOK_CUTOVER_APPROVED'=>false,
   'LIVE_TRANSPORT_LOCKED'=>CutoverRehearsal::liveLocked(),
  ];
  if($adminDecision['accepted']){unset($checks['PAYMENT_EVIDENCE_COMPLETE']);$checks['LEGACY_ADMIN_PAYMENT_DISPOSITION_ACCEPTED']=true;}
  return ['legacy_admin_decision'=>$adminDecision,'operational_clearance'=>$clearance,'observed_at'=>$cutover['observed_at']??null,'checks'=>$checks,'blockers'=>array_keys(array_filter($checks,fn($x)=>!$x)),'cutover'=>'LOCKED','updates'=>['total'=>$total,'response_evidence'=>$resp,'claim_only'=>$claim,'no_evidence'=>$unknown,'classification_complete'=>$classified],'deletions'=>['pending'=>$n('pending_delete'),'due'=>$n('pending_delete_due'),'missing_claim'=>$n('pending_delete_missing_claim'),'earliest'=>$e['pending_delete_earliest']??null,'latest'=>$e['pending_delete_latest']??null,'historical_succeeded'=>$n('delete_jobs_succeeded')],'dead'=>['total'=>$dead,'classified'=>$deadClassified,'replay_allowed'=>false,'original_rows_changed'=>false],'paid'=>['buyers'=>$n('paid_buyers'),'orders'=>$paid,'access_sent'=>$sent,'valid_links'=>$links,'approved_proofs'=>$proof,'v3_access_granted'=>false],'consent'=>['marketing_explicit'=>$n('marketing_explicit'),'opted_out'=>$n('marketing_opted_out'),'no_preference'=>$n('no_preference'),'daily_consent_fields'=>$n('daily_consent_column'),'daily_send_eligible'=>0],'remote_backup'=>$remote,'send_live'=>false,'payment_live'=>false];
 }
}
