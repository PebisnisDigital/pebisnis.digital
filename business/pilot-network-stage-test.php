<?php
declare(strict_types=1);
require '/var/www/html/vendor/autoload.php';$app=require '/var/www/html/bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\Support\Business\{MockTransport,SharedSenderFence};use Illuminate\Support\Facades\DB;
$root='/tmp/bp-netstage-'.bin2hex(random_bytes(12));mkdir($root,0700);
try{
 MockTransport::guard();$before=[DB::table('bp_member')->count(),DB::table('bp_pilot_delivery')->count(),hash_file('sha256','/pilot-private/legacy-members/registry.enc')];
 $env=['PATH'=>(string)getenv('PATH'),'BP_NETWORK_FIXTURE_ONLY'=>'1','BP_NET_ROOT'=>$root,'BP_NET_MASTER'=>bin2hex(random_bytes(32)),'BP_NET_HTTP_KEY'=>bin2hex(random_bytes(32))];
 $p=proc_open(['node','/opt/pebisnis-business/pilot-network-stage.mjs'],[0=>['file','/dev/null','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,null,$env);if(!is_resource($p))throw new RuntimeException('PROC');
 $out=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);$status=proc_close($p);echo $out;if($status!==0||!str_contains($out,'BP_NETWORK_STAGING_PASS'))throw new RuntimeException('NETWORK_STAGE_FAIL '.substr(preg_replace('/[^A-Za-z0-9 _:-]/',' ',$err),0,180));
 if($before!==[DB::table('bp_member')->count(),DB::table('bp_pilot_delivery')->count(),hash_file('sha256','/pilot-private/legacy-members/registry.enc')])throw new RuntimeException('REAL_DATA_CHANGED');
 $f=new SharedSenderFence('/pilot-private/cross-system-fence/state.sqlite');if($f->state()['phase']!=='HOLD'||$f->state()['owner']!=='NONE')throw new RuntimeException('CANONICAL_NOT_HOLD');
 echo "PASS 24B8A13 active pilot tables unchanged and canonical fence HOLD\n";
 echo 'BP_ISOLATED_STAGE_PASS '.json_encode(['network'=>true,'loopback'=>true,'credential_scope'=>'random fixture only','original_full_backend'=>false,'actual_sent'=>0,'actual_payments'=>0,'live_locked'=>true])."\n";
}catch(Throwable $e){echo 'BP_ISOLATED_STAGE_FAIL '.get_class($e).' '.($e instanceof RuntimeException?$e->getMessage():'ERROR')."\n";exit(1);}finally{foreach(glob($root.'/*')?:[] as $p)@unlink($p);@rmdir($root);}
