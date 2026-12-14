<?php
declare(strict_types=1);
require '/var/www/html/vendor/autoload.php';
$app=require '/var/www/html/bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\Support\Business\{FinalCutoverReadiness as F,RegistryOffVolumeBackup as B};
use Illuminate\Support\Facades\Crypt;
function ck(bool $ok,string $s):void{if(!$ok)throw new RuntimeException($s);echo "PASS 24B8A $s\n";}
$s=['members'=>['synthetic']];$d=hash('sha256',json_encode($s,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE));$raw=Crypt::encryptString(json_encode(['digest'=>$d,'snapshot'=>$s],JSON_THROW_ON_ERROR));
ck(B::verifyBytes($raw,$d,$s),'encrypted restore authentication');$bad=$raw;$bad[10]=$bad[10]==='A'?'B':'A';ck(!B::verifyBytes($bad,$d,$s)&&!B::verifyBytes($raw,str_repeat('0',64),$s),'tamper and wrong digest refused');
$c=['source_match'=>true,'fresh_at_check'=>true,'backup'=>['restore_rehearsed'=>true]];
$e=['updates_pending'=>31,'updates_with_response'=>19,'updates_with_claim_only'=>8,'updates_without_evidence'=>4,'jobs_dead'=>785,'dead_by_type'=>['a'=>728,'b'=>57],'pending_delete'=>8,'pending_delete_missing_claim'=>0,'pending_other'=>0,'running_or_leased'=>0,'paid_orders'=>4,'access_sent_orders'=>4,'valid_link_orders'=>4,'approved_proof_orders'=>1];
$r=F::build($c,$e,['verified'=>true,'remote_restore_rehearsed'=>true,'recovery_key_escrow_verified'=>false]);
ck($r['checks']['UPDATE_EVIDENCE_CLASSIFIED']&&!$r['checks']['UPDATES_RESOLVED'],'31 updates classified not resolved');
ck($r['checks']['DEAD_CLASSIFIED_NO_REPLAY']&&!$r['dead']['replay_allowed'],'785 dead quarantined');
ck(!$r['checks']['DELETION_DRAINED'],'pending deletions block');
ck($r['checks']['ORIGINAL_ACCESS_RECORDS_PRESENT']&&!$r['checks']['PAYMENT_EVIDENCE_COMPLETE']&&!$r['checks']['V3_ACCESS_PARITY_TESTED'],'buyer records not entitlement parity');
ck($r['checks']['SEPARATE_STORAGE_RESTORE']&&!$r['checks']['INDEPENDENT_BASE_RECOVERY'],'remote backup not key escrow');
ck(!$r['send_live']&&!$r['payment_live']&&$r['cutover']==='LOCKED'&&$r['consent']['daily_send_eligible']===0,'hard hold no live');
$e['updates_without_evidence']=3;ck(!F::build($c,$e,[])['checks']['UPDATE_EVIDENCE_CLASSIFIED'],'inconsistent counts fail closed');
$e['updates_without_evidence']=4;$r=F::build($c,$e,[],['base_recovery_verified'=>true,'source_delta_verified'=>true,'delta_claims'=>1,'delta_archive_verified'=>true,'dead_approved'=>true,'consent_policy_approved'=>true,'updates_review_complete'=>true]);ck($r['checks']['INDEPENDENT_BASE_RECOVERY']&&$r['checks']['DELTA_ARCHIVE_VERIFIED']&&!$r['checks']['LATEST_INDEPENDENT_RECOVERY'],'base recovery and delta archive do not imply independent delta recovery');ck($r['checks']['UPDATE_REVIEW_APPROVED']&&!$r['checks']['UPDATES_RESOLVED']&&$r['checks']['DEAD_DISPOSITION_APPROVED']&&$r['checks']['DAILY_CONSENT_POLICY_APPROVED'],'operator approval does not resolve Original updates');ck(!$r['checks']['WEBHOOK_CUTOVER_APPROVED']&&!$r['send_live'],'activation remains denied');
echo "BP_FINAL_READINESS_SELFTEST_PASS\n";
