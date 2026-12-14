<?php
declare(strict_types=1);
require '/var/www/html/vendor/autoload.php';$app=require '/var/www/html/bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\Support\Business\{LegacyMemberRegistry as R,RegistryRecoveryPackage as P,OperationalClearance as O,MockTransport,CutoverRehearsal};use Illuminate\Support\Facades\DB;
function ck(bool $v,string $s):void{if(!$v)throw new RuntimeException($s);echo "PASS 24B8A10 $s\n";}
try{
 MockTransport::guard();$before=[DB::table('bp_member')->count(),DB::table('bp_pilot_delivery')->count(),hash_file('sha256','/pilot-private/legacy-members/registry.enc')];
 $reg=new R('/pilot-private/legacy-members');$r=$reg->finalReadiness(false);$s=$reg->shadowRuntime();$o=$r['operational_clearance'];$a=$o['supplemental_source'];$e=O::env('BP_OPERATIONAL_CLEARANCE_EVIDENCE');
 ck($r['checks']['SOURCE_FINGERPRINT_MATCH']&&$r['checks']['SOURCE_AUDIT_FRESH']&&$s['verified'],'current source match and freshness');
 ck($o['delta_claims']===3&&$s['counts']['claims']===1524&&$s['counts']['members']===580&&$s['counts']['orders']===13,'current member claim order delta');
 ck($r['checks']['DELTA_ARCHIVE_VERIFIED']&&$s['archive_verified']&&$o['final_recovery_ready'],'latest encrypted remote backup verified');
 ck($r['checks']['UPDATE_REVIEW_APPROVED']&&$r['checks']['DEAD_DISPOSITION_APPROVED']&&$r['checks']['DAILY_CONSENT_POLICY_APPROVED']&&$r['checks']['INDEPENDENT_BASE_RECOVERY'],'prior operator approval preserved');
 ck($r['updates']['total']===31&&!$r['checks']['UPDATES_RESOLVED']&&$r['deletions']['pending']===11&&!$r['checks']['DELETION_DRAINED'],'unresolved Original queues remain hold');
 ck($a['deletion_missing_messages']===0&&array_sum(array_column($a['delete_by_state'],'n'))===$r['deletions']['pending']&&$r['deletions']['due']===0,'scheduled deletions reconciled without replay');
 ck($r['paid']['buyers']===2&&$r['paid']['orders']===4&&$a['paid_valid_hash_links']===4&&$a['paid_product_valid']===4&&$a['catalog_count']===365&&$s['counts']['no_rebill']===2,'paid links and product records match');
 ck($s['counts']['blocked']===5&&$s['counts']['daily_consent']===0&&$s['counts']['send_eligible']===0&&$s['counts']['marketing_explicit']===1,'blocked and consent unchanged');
 $pass=bin2hex(random_bytes(32));$raw=$reg->finalRecoveryExport($pass);$x=P::open($raw,$pass);ck($x['version']===2&&$x['scope']==='FINAL_SHADOW_HOLD'&&$x['snapshot']['counts']['claims']===1524&&count($x['snapshot']['members'])===580,'latest independent package synthetic roundtrip without operator attestation');
 unset($raw,$pass,$x);
 ck(!$r['checks']['TELEGRAM_PROVIDER_REAL_VERIFIED']&&!$r['checks']['QRIS_PROVIDER_REAL_VERIFIED']&&!$r['checks']['CROSS_SYSTEM_SENDER_FENCE_VERIFIED']&&!$r['checks']['ORIGINAL_SENDER_STOP_VERIFIED']&&!$r['checks']['WEBHOOK_CUTOVER_APPROVED']&&$e['original_bot_active']&&$e['scheduler']['enabled']&&CutoverRehearsal::liveLocked(),'provider and cross-system fence remain explicit blockers');
 ck($before===[DB::table('bp_member')->count(),DB::table('bp_pilot_delivery')->count(),hash_file('sha256','/pilot-private/legacy-members/registry.enc')],'base registry and active tables unchanged');
 echo 'BP_FINAL_DELTA_PASS '.json_encode(['checks_passed'=>count(array_filter($r['checks'])),'checks_total'=>count($r['checks']),'blockers'=>$r['blockers'],'claims'=>$s['counts']['claims'],'members'=>$s['counts']['members'],'delta'=>$o['delta_claims'],'pending_delete'=>$r['deletions']['pending'],'pending_updates'=>$r['updates']['total'],'dead'=>$r['dead']['total'],'latest_backup'=>$o['final_recovery_ready'],'latest_operator_recovery'=>$o['latest_independent_recovery'],'observed_at'=>$e['observed_at'],'actual_sent'=>0,'actual_payments'=>0,'live_locked'=>true],JSON_THROW_ON_ERROR)."\n";
}catch(Throwable $e){echo 'BP_FINAL_DELTA_HOLD '.get_class($e).' '.($e instanceof RuntimeException?$e->getMessage():'AUDIT_ERROR')."\n";}
