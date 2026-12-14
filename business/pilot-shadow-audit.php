<?php
declare(strict_types=1);
require '/var/www/html/vendor/autoload.php';$app=require '/var/www/html/bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\Support\Business\{LegacyMemberRegistry,LegacyRuntimeBridge as B,PilotApp,CutoverRehearsal};use Illuminate\Support\Facades\DB;
function ck(bool $v,string $s):void{if(!$v)throw new RuntimeException($s);echo "PASS 24B8A7 $s\n";}
try{
 ck(PilotApp::ready()&&CutoverRehearsal::liveLocked()&&getenv('BP_PILOT_SEND_FREE')==='0'&&!PilotApp::control()->bot_id&&!PilotApp::control()->enabled,'hard transport lock');
 $before=[DB::table('bp_member')->count(),DB::table('bp_pilot_delivery')->count(),hash_file('sha256','/pilot-private/legacy-members/registry.enc')];
 $reg=new LegacyMemberRegistry('/pilot-private/legacy-members');$r=$reg->shadowRuntime(null,'chat',null,true);$c=$r['counts'];
 ck($r['verified']&&$c['members']===580&&$c['known']===580,'source and all legacy identities match');
 ck($r['delta_count']===($c['claims']-1521)&&$c['claims']>=1521,'append-only claims reconciled');
 ck($r['archive_verified'],'encrypted shadow archive remote restore verified');
 ck($c['blocked']===5&&$c['paid']===2&&$c['paid_orders']===4&&$c['valid_links']===4&&$c['no_rebill']===2,'blocked and paid rights protected');
 ck($c['orders']===13&&$c['test_paid_orders']===1&&$c['cancelled_orders']===8,'all orders classified');
 ck($c['marketing_explicit']===1&&$c['daily_consent']===0&&$c['send_eligible']===0&&$c['access_granted']===0&&$c['unsafe']===0,'consent and duplicate safety');
 $p=['blocked'=>false,'paid'=>true,'episodes'=>[1,2],'candidate'=>null,'decision'=>'PAID_ACCESS_HOLD'];
 ck(B::decide($p,'checkout')['result']==='PAID_NO_REBILL'&&B::decide($p,'access')['result']==='PRESERVE_ORIGINAL_ACCESS','paid command hold');
 $p['paid']=false;$p['candidate']=3;$p['decision']='CONSENT_HOLD';ck(B::decide($p,'episode',2)['result']==='DUPLICATE_BLOCKED'&&B::decide($p,'episode',3)['result']==='CANDIDATE_HOLD'&&!B::decide($p,'optin')['consent_changed'],'episode and opt-in hold');
 ck(B::decide(null,'chat')['result']==='UNKNOWN_HOLD'&&B::decide(array_replace($p,['blocked'=>true]),'checkout')['result']==='BLOCKED','unknown and blocked denied');
 ck($before===[DB::table('bp_member')->count(),DB::table('bp_pilot_delivery')->count(),hash_file('sha256','/pilot-private/legacy-members/registry.enc')],'active tables and base registry unchanged');
 unset($r['member'],$r['simulation']);echo 'BP_SHADOW_PASS '.json_encode($r,JSON_THROW_ON_ERROR)."\n";
}catch(\Throwable $x){echo 'BP_SHADOW_HOLD '.get_class($x).' '.($x instanceof RuntimeException?$x->getMessage():'AUDIT_ERROR')."\n";}
