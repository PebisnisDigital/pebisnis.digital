<?php
declare(strict_types=1);
require '/var/www/html/vendor/autoload.php';$app=require '/var/www/html/bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\Support\Business\{MockTransport as M,MockTransportWorker as W,PilotAdminDemo as D,BotParityEngine as E,PilotApp};
use Illuminate\Support\Facades\DB;
function ck(bool $v,string $s):void{if(!$v)throw new RuntimeException($s);echo "PASS 24B8A8 $s\n";}
function callE(string $key,callable $fn):mixed{return D::with($key,$fn);}
function verify(string $p,array $v,int $t):array{$b=json_encode($v,JSON_THROW_ON_ERROR);return M::verify($p,$b,(string)$t,M::signature($p,$t,$b),$p==='telegram'?M::telegramSecret():'',$t);}
function denied(callable $fn,string $label):void{try{$fn();throw new LogicException('accepted');}catch(InvalidArgumentException){ck(true,$label);}}
$key=bin2hex(random_bytes(24));$now=time();$before=[DB::table('bp_member')->count(),DB::table('bp_pilot_delivery')->count(),hash_file('sha256','/pilot-private/legacy-members/registry.enc')];
try{
 M::guard();ck(true,'hard live lock and isolated pilot');
 $p=DB::connection()->getPdo();$cfg=config('database.connections.mysql');config(['database.connections.mock_lock_test'=>$cfg]);$p2=DB::connection('mock_lock_test')->getPdo();$name=W::name().substr($key,0,5);
 try{ck(W::acquire($p,$name)&&!W::acquire($p2,$name),'database advisory lock excludes independent connection');W::release($p,$name);ck(W::acquire($p2,$name),'lock released to second connection');}finally{W::release($p,$name);W::release($p2,$name);DB::purge('mock_lock_test');}
 $s=callE($key,fn(E $e)=>$e->state());$id=array_key_first($s['orders']);
 $v=['mode'=>'MOCK','provider'=>'telegram','event_id'=>'telegram-fixture-1','data'=>D::update(1001,0,'SETUJU MATERI HARIAN')];$b=json_encode($v,JSON_THROW_ON_ERROR);
 denied(fn()=>M::verify('telegram',$b,(string)$now,str_repeat('0',64),M::telegramSecret(),$now),'invalid signature denied');
 denied(fn()=>M::verify('telegram',$b,(string)$now,M::signature('telegram',$now,$b),'wrong',$now),'invalid Telegram secret denied');
 denied(fn()=>M::verify('telegram',$b,(string)($now-301),M::signature('telegram',$now-301,$b),M::telegramSecret(),$now),'stale signed webhook denied');
 $bad=$v;$bad['data']['message']['from']['id']=123;$bad['data']['message']['chat']['id']=123;denied(fn()=>verify('telegram',$bad,$now),'real identity denied');
 $bad=$v;$bad['mode']='LIVE';denied(fn()=>verify('telegram',$bad,$now),'live envelope denied');
 $evidence=verify('telegram',$v,$now);ck(callE($key,fn(E $e)=>$e->mockWebhook($evidence))['result']==='DAILY_OPT_IN','signed Telegram update through runtime');
 ck(callE($key,fn(E $e)=>$e->mockWebhook($evidence))['result']==='DUPLICATE_WEBHOOK','persistent webhook dedup');
 $bad=$v;$bad['data']['message']['text']='STOP MATERI';$ev=verify('telegram',$bad,$now);ck(callE($key,fn(E $e)=>$e->mockWebhook($ev))['result']==='WEBHOOK_CONFLICT','same event changed payload denied');
 $bad['event_id']='telegram-fixture-2';$ev=verify('telegram',$bad,$now);ck(callE($key,fn(E $e)=>$e->mockWebhook($ev))['result']==='WEBHOOK_CONFLICT','same Telegram update conflicting body denied');
 $q=['mode'=>'MOCK','provider'=>'qris','event_id'=>'qris-fixture-1','data'=>['order'=>$id,'amount'=>1,'status'=>'PAID']];$ev=verify('qris',$q,$now);ck(callE($key,fn(E $e)=>$e->mockWebhook($ev))['result']==='QRIS_DENIED','signed wrong payment amount denied');
 $q['event_id']='qris-fixture-2';$q['data']['amount']=100000;$ev=verify('qris',$q,$now);ck(callE($key,fn(E $e)=>$e->mockWebhook($ev))['result']==='ACCESS_LINK'&&callE($key,fn(E $e)=>$e->mockWebhook($ev))['result']==='DUPLICATE_WEBHOOK','signed mock payment settles once');
 $r=callE($key,fn(E $e)=>$e->transportTick($now,true));ck($r['scheduled']===1&&$r['acked']>0,'automatic scheduler creates and acknowledges mock outbox');
 $r=callE($key,fn(E $e)=>$e->transportTick($now,true));ck($r['scheduled']===0&&$r['acked']===0,'same minute and already acked not replayed');
 callE($key,function(E $e){foreach(['retry_once','retry_always','ambiguous','permanent'] as $f)$e->mockProbe($f);});
 $r=callE($key,fn(E $e)=>$e->transportTick($now,false));ck($r['retry']===2&&$r['dead']===2,'only definite pre-send failures retry; uncertain dead');
 $r=callE($key,fn(E $e)=>$e->transportTick($now+59,false));ck($r['retry']===0&&$r['acked']===0,'backoff respected');
 $r=callE($key,fn(E $e)=>$e->transportTick($now+60,false));ck($r['acked']===1&&$r['retry']===1,'retry recovers and backoff doubles');
 $r=callE($key,fn(E $e)=>$e->transportTick($now+180,false));ck($r['dead']===1,'retry capped at three');
 $s=callE($key,fn(E $e)=>$e->state());$dead=array_filter($s['mock_outbox'],fn($x)=>$x['status']==='DEAD');ck(count($dead)===3&&max(array_column($dead,'attempts'))===3,'persistent dead-letter records');
 callE($key,function(E $e){$e->mockProbe('retry_once');$e->stop();});$r=callE($key,fn(E $e)=>$e->transportTick($now+240,true));ck($r['result']==='EMERGENCY_HOLD'&&$r['acked']===0&&($r['queue']['HOLD']??0)===1,'stop cancels queued work and scheduler');
 ck($before===[DB::table('bp_member')->count(),DB::table('bp_pilot_delivery')->count(),hash_file('sha256','/pilot-private/legacy-members/registry.enc')],'real tables and base registry unchanged');
 echo 'BP_TRANSPORT_PASS '.json_encode(['mock_only'=>true,'distributed_db_lock'=>true,'retry_max'=>3,'dead_letters'=>3,'actual_sent'=>0,'actual_payments'=>0,'live_locked'=>true,'checked_at'=>gmdate(DATE_ATOM)])."\n";
}catch(Throwable $e){echo 'BP_TRANSPORT_FAIL '.get_class($e).' '.($e instanceof RuntimeException?$e->getMessage():'TEST_ERROR')."\n";exit(1);}finally{D::destroy($key);}
