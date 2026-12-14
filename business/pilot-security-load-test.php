<?php
declare(strict_types=1);
require '/var/www/html/vendor/autoload.php';
use App\Support\Business\{BotParityEngine as E,MockTransport as M,PilotAdminDemo as D,PilotApp};
function ck(bool $v,string $s):void{if(!$v)throw new RuntimeException($s);echo "PASS 24B8A9 $s\n";}
function cat():array{$r=[];for($i=1;$i<=365;$i++)$r[$i]=['episode'=>$i,'title'=>'Fixture','parts'=>['Synthetic test material'],'media_sha256'=>str_repeat('a',64)];return $r;}
function engine(string $p):E{return new E($p,cat(),str_repeat('f',64));}
function upd(int $i,string $text='Halo'):array{$id=E::FIXTURE_MIN+$i;return ['update_id'=>10000+$i,'message'=>['from'=>['id'=>$id,'is_bot'=>false],'chat'=>['id'=>$id,'type'=>'private'],'text'=>$text]];}
if(($argv[1]??'')==='child'){
 $path=$argv[2];if(!preg_match('~^/tmp/bp-parity-load-[a-f0-9]{24}/fixture\.sqlite$~D',$path))exit(2);
 $start=(int)$argv[3];$end=(int)$argv[4];$replay=($argv[5]??'')==='replay';$e=engine($path);
 try{for($i=$start;$i<$end;$i+=25){$lo=$i;$hi=min($end,$i+25);$n=substr(hash('sha256',($replay?'replay':'batch')."|$lo|$hi"),0,32);$r=$e->runtimeAction($n,'load_batch',function(E $e)use($lo,$hi,$replay){
  for($j=$lo;$j<$hi;$j++){if(!$replay)$e->fixture(E::FIXTURE_MIN+$j,'ACTIVE',0,[],false,true);$r=$e->ingest(upd($j));if($r['result']!==($replay?'DUPLICATE_UPDATE':'SUPPORT_REVIEW'))throw new RuntimeException('LOAD_RESULT');}return ['result'=>'BATCH_OK'];
 });if(!in_array($r['result'],['BATCH_OK','DUPLICATE_ACTION'],true))exit(3);}echo "CHILD_OK\n";exit(0);}catch(Throwable){echo "CHILD_FAIL\n";exit(4);}
}
$app=require '/var/www/html/bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;
use Illuminate\Http\Request;
function wave(string $path,int $from,int $to,bool $replay=false):float{
 $t=microtime(true);$jobs=[];$step=(int)ceil(($to-$from)/4);
 try{for($i=$from;$i<$to;$i+=$step){$cmd=[PHP_BINARY,__FILE__,'child',$path,(string)$i,(string)min($to,$i+$step),$replay?'replay':'seed'];$p=proc_open($cmd,[0=>['file','/dev/null','r'],1=>['pipe','w'],2=>['file','/dev/null','a']],$pipes);if(!is_resource($p))throw new RuntimeException('PROC_OPEN');$jobs[]=[$p,$pipes[1]];}
  foreach($jobs as $idx=>[$p,$out]){$body=stream_get_contents($out);fclose($out);$status=proc_close($p);unset($jobs[$idx]);if($status!==0||trim($body)!=='CHILD_OK')throw new RuntimeException('CONCURRENT_CHILD_FAILED');}
 }finally{foreach($jobs as [$p,$out]){proc_terminate($p);fclose($out);proc_close($p);}}
 return round(microtime(true)-$t,3);
}
$dir='/tmp/bp-parity-load-'.bin2hex(random_bytes(12));$path=$dir.'/fixture.sqlite';mkdir($dir,0700);
$before=[DB::table('bp_member')->count(),DB::table('bp_pilot_delivery')->count(),hash_file('sha256','/pilot-private/legacy-members/registry.enc')];
try{
 M::guard();ck(true,'pilot identity and live locks');
 $e=engine($path);unset($e);$t580=wave($path,0,580);$e=engine($path);$s=$e->state();ck(count($s['members'])===580&&count($s['updates'])===580&&count($s['mock_outbox'])===580,'580 members four concurrent processes');unset($e,$s);
 $t420=wave($path,580,1000);$e=engine($path);$s=$e->state();ck(count($s['members'])===1000&&count($s['updates'])===1000&&count($s['mock_outbox'])===1000,'1000 members no lost updates');unset($e,$s);
 $tr=wave($path,0,1000,true);$e=engine($path);$s=$e->state();ck(count($s['updates'])===1000&&count($s['events'])===1000&&count($s['mock_outbox'])===1000,'1000 concurrent replays no duplicate outbox');
 $t=microtime(true);$ack=0;for($i=0;$i<20;$i++){$r=$e->transportTick(time(),false);$ack+=$r['acked'];}ck($ack===1000&&($r['queue']['ACKED']??0)===1000,'1000 queued events drained in bounded batches');$drain=round(microtime(true)-$t,3);
 unset($e);$e=engine($path);ck($e->transportTick(time(),false)['acked']===0,'worker reopen does not replay acknowledged queue');
 $nonce=bin2hex(random_bytes(16));try{$e->runtimeAction($nonce,'failure',function(E $e){$e->ingest(['update_id'=>999999,'message'=>upd(0)['message']]);throw new RuntimeException('INJECTED');});throw new LogicException('missing fault');}catch(RuntimeException $x){ck($x->getMessage()==='INJECTED','transaction failure injected');}
 ck(!isset($e->state()['updates'][999999])&&!isset($e->state()['runtime_nonces'][$nonce]),'failed transaction no partial update');unset($e);
 $p=new PDO('sqlite:'.$path);$p->exec('BEGIN IMMEDIATE');$caught=false;try{$e=engine($path);}catch(PDOException){$caught=true;}finally{$p->exec('ROLLBACK');unset($p,$e);}ck($caught,'database write lock failure safely rejected');$e=engine($path);ck(count($e->state()['members'])===1000,'database recovers after lock release');
 $e->ingest(['update_id'=>80001,'message'=>upd(0,'SETUJU MATERI HARIAN')['message']]);$e->daily(E::FIXTURE_MIN);$e->ingest(['update_id'=>80002,'message'=>upd(0,'STOP MATERI')['message']]);$e->ingest(['update_id'=>80003,'message'=>upd(0,'SETUJU MATERI HARIAN')['message']]);$s=$e->state();$held=array_filter($s['mock_outbox'],fn($r)=>$r['uid']===E::FIXTURE_MIN&&$r['daily']&&$r['status']==='HOLD');ck(count($held)>0,'opt-out cancels pending episode even after re-opt-in');
 $e->stop();unset($e);$e=engine($path);ck($e->transportTick(time(),true)['result']==='EMERGENCY_HOLD'&&$e->state()['stop'],'emergency persists across restart');unset($e);
 $now=time();$v=['mode'=>'MOCK','provider'=>'telegram','event_id'=>'security-fixture','data'=>['update_id'=>1000,'message'=>['from'=>'bad','chat'=>[]]]];$raw=json_encode($v);try{M::verify('telegram',$raw,(string)$now,M::signature('telegram',$now,$raw),M::telegramSecret(),$now);throw new LogicException('accepted');}catch(InvalidArgumentException){ck(true,'malformed signed input safely rejected');}
 $kernel=$app->make(\Illuminate\Contracts\Http\Kernel::class);
 function httpReq($kernel,string $uri,string $method='GET',string $body='',array $server=[]){$r=Request::create('https://pilot.invalid'.$uri,$method,[],[],[],['REMOTE_ADDR'=>'192.0.2.99','HTTP_ACCEPT'=>'application/json']+$server,$body);$res=$kernel->handle($r);$kernel->terminate($r,$res);return $res;}
 $publicAccess=httpReq($kernel,'/akses');ck($publicAccess->getStatusCode()===200&&str_contains($publicAccess->getContent(),'Kode akses cadangan'),'HTTP public access shell without paid content');
 foreach(['/admin/operasional','/admin/legacy-shadow','/admin/demo-library','/akses/data','/akses/image/1','/pilot/library/data','/pilot/library/image/1'] as $url){$res=httpReq($kernel,$url);ck($res->getStatusCode()===403,'HTTP anonymous denied '.$url);}
 $res=httpReq($kernel,'/pilot/mock-webhook/telegram','POST','{}',['CONTENT_TYPE'=>'application/json']);ck($res->getStatusCode()===403&&$res->headers->get('Cache-Control')!==null&&$res->headers->get('X-Frame-Options')==='DENY','HTTP unsigned webhook denied and security headers present');
 $res=httpReq($kernel,'/pilot/operasional/action','POST','{}',['CONTENT_TYPE'=>'application/json']);ck(in_array($res->getStatusCode(),[403,419],true),'HTTP unauthenticated mutation denied');
 $last=0;for($i=0;$i<31;$i++){$res=httpReq($kernel,'/pilot/mock-webhook/telegram','POST','{}',['CONTENT_TYPE'=>'application/json']);$last=$res->getStatusCode();}ck($last===429,'HTTP webhook rate limit enforced');
 ck($before===[DB::table('bp_member')->count(),DB::table('bp_pilot_delivery')->count(),hash_file('sha256','/pilot-private/legacy-members/registry.enc')],'real member/delivery and registry unchanged');
 echo 'BP_SECURITY_LOAD_PASS '.json_encode(['members'=>1000,'initial_wave'=>580,'processes'=>4,'unique_updates'=>1000,'duplicate_updates'=>1000,'acked'=>1000,'wave580_seconds'=>$t580,'wave420_seconds'=>$t420,'replay_seconds'=>$tr,'drain_seconds'=>$drain,'peak_mb'=>round(memory_get_peak_usage(true)/1048576,1),'actual_sent'=>0,'actual_payments'=>0,'live_locked'=>true,'checked_at'=>gmdate(DATE_ATOM)])."\n";
}catch(Throwable $x){echo 'BP_SECURITY_LOAD_FAIL '.get_class($x).' '.($x instanceof RuntimeException?$x->getMessage():'TEST_ERROR')."\n";exit(1);}finally{unset($e);foreach(glob($dir.'/*')?:[] as $f)@unlink($f);@rmdir($dir);}
