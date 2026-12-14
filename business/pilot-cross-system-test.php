<?php
declare(strict_types=1);
require '/var/www/html/vendor/autoload.php';$app=require '/var/www/html/bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\Support\Business\{SharedSenderFence as F,LegacyLibraryBridge as L,LockedProviderAdapters as A,MockTransport,CutoverRehearsal};
use Illuminate\Support\Facades\DB;
function ck(bool $v,string $s):void{if(!$v)throw new RuntimeException($s);echo "PASS 24B8A12 $s\n";}
$dir='/pilot-private/cross-system-fence/test-'.bin2hex(random_bytes(12));mkdir($dir,0700);$path=$dir.'/fence.sqlite';$master=bin2hex(random_bytes(32));
try{
 MockTransport::guard();$before=[DB::table('bp_member')->count(),DB::table('bp_pilot_delivery')->count(),hash_file('sha256','/pilot-private/legacy-members/registry.enc')];
 $canonical='/pilot-private/cross-system-fence/state.sqlite';$existed=is_file($canonical);$f=new F($canonical);ck($f->state()['owner']==='NONE'&&$f->state()['phase']==='HOLD'&&$f->rpc('{}',str_repeat('0',64),$master,time())['result']==='FENCE_LOCKED','persistent canonical fence has no activation path');
 unset($f);
 $env=getenv();$env['BP_FENCE_FIXTURE_MASTER']=$master;$proc=proc_open(['node','/opt/pebisnis-business/pilot-cross-system-test.mjs',$path],[0=>['file','/dev/null','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,null,$env);
 if(!is_resource($proc))throw new RuntimeException('NODE_PROC');$out=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);$status=proc_close($proc);echo $out;if($status!==0||!str_contains($out,'BP_CROSS_LANGUAGE_PASS'))throw new RuntimeException('CROSS_LANGUAGE_FAIL '.substr(preg_replace('/[^A-Za-z0-9 _:-]/',' ',$err),0,150));
 $f=new F($path);ck($f->state()['phase']==='HOLD'&&$f->state()['epoch']===3&&$f->state()['audit_count']>15,'shared database survives separate process reopen');unset($f);
 $token=bin2hex(random_bytes(32));$hash=hash('sha256',$token);$url='https://'.A::LEGACY_HOST.'/akses#token='.$token;$now=time();$paid=['status'=>'PAID','product_label'=>'PEBISNIS DIGITAL TELEGRAM','is_test'=>false,'gateway_is_test'=>false];$v=L::preview($url,$hash,$paid,$now+60,$now);
 ck($v['catalog_count']===365&&!$v['access_granted']&&!$v['reissue']&&$v['old_host_preserved'],'legacy synthetic token maps to 365 actual verified media without granting access');
 ck(L::preview($url,str_repeat('0',64),$paid,$now+60,$now)['catalog_count']===0&&L::preview($url,$hash,$paid,$now,$now)['catalog_count']===0,'wrong or expired legacy token no catalog');
 unset($token,$url,$hash,$master);
 ck($before===[DB::table('bp_member')->count(),DB::table('bp_pilot_delivery')->count(),hash_file('sha256','/pilot-private/legacy-members/registry.enc')],'active tables and base registry unchanged');
 echo 'BP_CROSS_SYSTEM_PASS '.json_encode(['original_patch'=>'1b7a1eec5ce98dfb877fdac1c3cfaeb8d87929b3','shared_fence_persistent'=>true,'canonical_existed'=>$existed,'canonical_hold'=>true,'cross_language_test'=>true,'legacy_catalog'=>365,'actual_sent'=>0,'actual_payments'=>0,'live_locked'=>true,'original_deployed'=>false],JSON_THROW_ON_ERROR)."\n";
}catch(Throwable $x){echo 'BP_CROSS_SYSTEM_FAIL '.get_class($x).' '.($x instanceof RuntimeException?$x->getMessage():'TEST_ERROR')."\n";exit(1);}finally{unset($f);foreach(glob($dir.'/*')?:[] as $p)@unlink($p);@rmdir($dir);}
