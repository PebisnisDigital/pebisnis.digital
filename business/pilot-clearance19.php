<?php
declare(strict_types=1);
require '/var/www/html/vendor/autoload.php';$app=require '/var/www/html/bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\Support\Business\{LegacyMemberRegistry as R,RegistryRecoveryPackage as P,OperationalClearance as O,MockTransport,CutoverRehearsal};
use Illuminate\Support\Facades\DB;
try{
 MockTransport::guard();$before=[DB::table('bp_member')->count(),DB::table('bp_pilot_delivery')->count(),hash_file('sha256','/pilot-private/legacy-members/registry.enc')];
 $reg=new R('/pilot-private/legacy-members');$r=$reg->finalReadiness(false);$shadow=$reg->shadowRuntime();$ops=$r['operational_clearance'];$sup=$ops['clearance19'];$e=O::env('BP_CLEARANCE19_CANDIDATE');
 $match=($r['checks']['SOURCE_FINGERPRINT_MATCH']??false)&&($r['checks']['DELTA_RECONCILED']??false)&&($shadow['verified']??false)&&$shadow['counts']['claims']===$e['claims']&&$shadow['counts']['members']===$e['members'];
 $exception=($sup['raw_claims']??-1)===$e['claims']+($sup['unmatched_claims']??-1)&&$sup['unmatched_state']==='USER_NOT_STARTED'&&$sup['unmatched_message_count']===0;
 $roundtrip=false;if($match&&$ops['final_recovery_ready']){$pass=bin2hex(random_bytes(32));$raw=$reg->finalRecoveryExport($pass);$x=P::open($raw,$pass);$roundtrip=$x['version']===2&&count($x['snapshot']['members'])===$e['members']&&$x['snapshot']['counts']['claims']===$e['claims'];unset($pass,$raw,$x);}
 $unchanged=$before===[DB::table('bp_member')->count(),DB::table('bp_pilot_delivery')->count(),hash_file('sha256','/pilot-private/legacy-members/registry.enc')];
 if(!$unchanged||!CutoverRehearsal::liveLocked())throw new RuntimeException('INVARIANT');
 echo 'BP_CLEARANCE19 '.json_encode(['source_match'=>$match,'fresh'=>$r['checks']['SOURCE_AUDIT_FRESH'],'exception_classified'=>$exception,'archive_verified'=>$ops['delta_archive_verified'],'shadow_archive_verified'=>$shadow['archive_verified'],'recovery_roundtrip'=>$roundtrip,'independent_latest'=>$ops['latest_independent_recovery'],'checks_passed'=>count(array_filter($r['checks'])),'checks_total'=>count($r['checks']),'blockers'=>$r['blockers'],'updates_review_unchanged'=>$ops['updates_unchanged'],'updates_review_complete'=>$ops['updates_review_complete'],'registry_unchanged'=>$unchanged,'observed_at'=>$e['observed_at'],'browser_verified'=>false,'decision'=>'NO_GO','actual_sent'=>0,'actual_payments'=>0,'live_locked'=>true],JSON_THROW_ON_ERROR)."\n";
}catch(Throwable){echo "BP_CLEARANCE19_HOLD audit unavailable; LIVE LOCKED\n";}
