<?php
declare(strict_types=1);
require '/var/www/html/vendor/autoload.php';$app=require '/var/www/html/bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\Support\Business\{LockedProviderAdapters as A,SenderFenceRehearsal as F,LegacyMemberRegistry as R,CutoverRehearsal};
use Illuminate\Support\Facades\DB;
function ck(bool $v,string $s):void{if(!$v)throw new RuntimeException($s);echo "PASS 24B8A11 $s\n";}
function denied(callable $f,string $s):void{try{$f();throw new LogicException('accepted');}catch(InvalidArgumentException|RuntimeException $e){ck(true,$s);}}
$dir='/tmp/bp-fence-'.bin2hex(random_bytes(12));mkdir($dir,0700);$path=$dir.'/fence.sqlite';
try{
 A::guard();$before=[DB::table('bp_member')->count(),DB::table('bp_pilot_delivery')->count(),hash_file('sha256','/pilot-private/legacy-members/registry.enc')];
 $p=A::telegramPlan('sendMessage',['chat_id'=>990000000000000,'text'=>'fixture']);ck($p['locked']&&str_ends_with($p['endpoint'],'/sendMessage'),'Telegram contract plan');
 denied(fn()=>A::dispatch($p),'real Telegram dispatch hard denied');denied(fn()=>A::telegramPlan('setWebhook',[]),'setWebhook not exposed');denied(fn()=>A::telegramPlan('deleteWebhook',[]),'deleteWebhook not exposed');
 $secret=bin2hex(random_bytes(24));$raw=json_encode(['update_id'=>100,'message'=>['text'=>'fixture']]);ck(A::telegramIngress($raw,$secret,$secret)['decision']==='VALIDATED_HOLD','Telegram secret header contract');denied(fn()=>A::telegramIngress($raw,'bad',$secret),'Telegram invalid secret rejected');
 ck(A::telegramOutcome(200,['ok'=>true,'result'=>['message_id'=>1]])['state']==='ACK','Telegram acknowledged response');ck(A::telegramOutcome(429,['ok'=>false,'error_code'=>429,'parameters'=>['retry_after'=>31]])['retry_after']===31,'Telegram retry_after contract');ck(A::telegramOutcome(503,null)['state']==='AMBIGUOUS_NO_REPLAY','ambiguous provider result no replay');
 $p=A::qrisPlan(100000,'synthetic order','qris_two',true);ck($p['body']['action']==='api_create_qris'&&$p['body']['test']==='1'&&$p['locked'],'BuatQRIS original request contract');denied(fn()=>A::dispatch($p),'real QRIS dispatch hard denied');
 $now=time();$order=['transaction_id'=>'fixture-transaction','status'=>'PENDING_PAYMENT','payment_gateway'=>'BUATQRIS','is_test'=>false,'gateway_is_test'=>false,'requested_amount'=>100000,'total_amount'=>101000,'created_at'=>$now-60,'expires_at'=>$now+3600];
 $v=['transaction_id'=>'fixture-transaction','event'=>'payment.success','status'=>'success','amount'=>100000,'total_amount'=>101000,'is_test'=>false,'paid_at'=>gmdate(DATE_ATOM,$now)];$q=fn($v)=>json_encode($v,JSON_THROW_ON_ERROR);$check=fn($v,$o)=>A::qrisIngress($q($v),'sha256='.hash_hmac('sha256',$q($v),$secret),$secret,$o,$now);
 ck($check($v,$order)['decision']==='MATCHED_PAYMENT_HOLD'&&!$check($v,$order)['payment_changed'],'signed payment matched but not settled');denied(fn()=>A::qrisIngress($q($v),'sha256='.str_repeat('0',64),$secret,$order,$now),'bad QRIS signature rejected');
 foreach([['amount'=>1],['total_amount'=>1],['is_test'=>true],['status'=>'pending'],['event'=>'payment.failed'],['transaction_id'=>'other'],['paid_at'=>gmdate(DATE_ATOM,$now+3600)]] as $patch)ck($check(array_replace($v,$patch),$order)['decision']==='PAYMENT_REVIEW_HOLD','QRIS mismatch '.array_key_first($patch));
 ck($check($v,array_replace($order,['status'=>'PAID']))['decision']==='PAYMENT_REVIEW_HOLD','paid order no repeat settlement');
 $token=bin2hex(random_bytes(32));$hash=hash('sha256',$token);$url='https://'.A::LEGACY_HOST.'/akses#token='.$token;$paid=['status'=>'PAID','product_label'=>'PEBISNIS DIGITAL TELEGRAM','is_test'=>false,'gateway_is_test'=>false];$l=fn($u,$h,$o,$expiry)=>A::legacyLink($u,$h,$o,$expiry,$now);
 ck($l($url,$hash,$paid,$now+60)['decision']==='PRESERVE_ORIGINAL_LINK_HOLD'&&!$l($url,$hash,$paid,$now+60)['access_granted'],'legacy exact URL and token hash match without grant');
 foreach([[$url,str_repeat('0',64),$paid,$now+60],[$url,$hash,$paid,$now],[$url,$hash,array_replace($paid,['is_test'=>true]),$now+60],[$url,$hash,array_replace($paid,['status'=>'CANCELLED']),$now+60],['https://example.invalid/akses#token='.$token,$hash,$paid,$now+60],['https://'.A::LEGACY_HOST.'/akses?x=1#token='.$token,$hash,$paid,$now+60]] as $bad)ck($l(...$bad)['decision']==='INVALID_OR_EXPIRED_HOLD','invalid legacy link held');
 unset($token,$url,$hash);
 $a=new F($path);$b=new F($path);$proof=array_fill_keys(['sender_stopped','all_egress_fenced','queues_reconciled','webhook_owner_verified','backup_verified','access_parity','operator_approved'],true);
 ck($a->permit('ORIGINAL',1,'job-a')&&!$b->permit('V3',1,'job-b')&&!$b->permit('ORIGINAL',1,'job-a'),'two connections single owner and duplicate permit denied');
 ck($b->drain('ORIGINAL',1)&&!$a->permit('ORIGINAL',1,'job-c')&&!$b->handover('ORIGINAL','V3',1,$proof),'drain prevents new send and in-flight handover');
 ck($a->complete('ORIGINAL',1,'job-a','ACK')&&!$b->handover('ORIGINAL','V3',1,array_replace($proof,['all_egress_fenced'=>false])),'missing cross system fence blocks transfer');
 ck($b->handover('ORIGINAL','V3',1,$proof)&&!$a->permit('ORIGINAL',1,'job-c')&&$a->permit('V3',2,'job-v3'),'epoch fences stale Original after hypothetical transfer');
 ck($b->drain('V3',2)&&!$a->handover('V3','ORIGINAL',2,$proof)&&$a->complete('V3',2,'job-v3','DEFINITE_REJECT')&&$b->handover('V3','ORIGINAL',2,$proof),'rollback requires drain and new epoch');
 ck(!$b->permit('V3',2,'job-old')&&!$a->permit('ORIGINAL',1,'job-stale')&&$a->permit('ORIGINAL',3,'job-unknown'),'stale epochs refused');
 ck($a->complete('ORIGINAL',3,'job-unknown','AMBIGUOUS')&&!$b->drain('ORIGINAL',3)&&!$b->handover('ORIGINAL','V3',3,$proof),'ambiguous completion locks handover');
 unset($a,$b);$a=new F($path);ck($a->state()['phase']==='HOLD'&&!$a->permit('ORIGINAL',3,'job-late'),'hold persists across reconnect');
 $r=(new R('/pilot-private/legacy-members'))->finalReadiness();ck(!$r['checks']['TELEGRAM_PROVIDER_REAL_VERIFIED']&&!$r['checks']['QRIS_PROVIDER_REAL_VERIFIED']&&!$r['checks']['CROSS_SYSTEM_SENDER_FENCE_VERIFIED']&&CutoverRehearsal::liveLocked(),'real provider and cross-system gates remain locked');
 ck($before===[DB::table('bp_member')->count(),DB::table('bp_pilot_delivery')->count(),hash_file('sha256','/pilot-private/legacy-members/registry.enc')],'active tables and base registry unchanged');
 echo 'BP_PROVIDER_FENCE_PASS '.json_encode(['contract_adapters'=>true,'fence_rehearsal'=>true,'legacy_link_contract'=>true,'real_provider_verified'=>false,'cross_system_fence_verified'=>false,'actual_sent'=>0,'actual_payments'=>0,'live_locked'=>true,'checked_at'=>gmdate(DATE_ATOM)])."\n";
}catch(Throwable $e){echo 'BP_PROVIDER_FENCE_FAIL '.get_class($e).' '.($e instanceof RuntimeException?$e->getMessage():'TEST_ERROR')."\n";exit(1);}finally{unset($a,$b);foreach(glob($dir.'/*')?:[] as $file)@unlink($file);@rmdir($dir);}
