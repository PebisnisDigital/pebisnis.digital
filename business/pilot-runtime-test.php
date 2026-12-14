<?php
declare(strict_types=1);
require '/var/www/html/vendor/autoload.php';$app=require '/var/www/html/bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\Support\Business\{PilotAdminDemo as D,BotParityEngine as E,PilotApp,CutoverRehearsal};use Illuminate\Support\Facades\DB;
function ck(bool $v,string $s):void{if(!$v)throw new RuntimeException($s);echo "PASS 24B8A6 $s\n";}
function act(string $k,string $a,array $d=[],?string $nonce=null):array{return D::with($k,fn(E $e)=>$e->runtimeAction($nonce??bin2hex(random_bytes(16)),$a,fn($x)=>D::perform($x,$k,['action'=>$a,'nonce'=>$nonce??bin2hex(random_bytes(16))]+$d)));}
function state(string $k):array{return D::with($k,fn(E $e)=>$e->state());}
$key=bin2hex(random_bytes(24));$before=[DB::table('bp_member')->count(),DB::table('bp_pilot_delivery')->count()];
try{
 ck(PilotApp::ready()&&CutoverRehearsal::liveLocked(),'pilot isolation and hard live lock');$s=state($key);ck(count($s['members'])===4&&is_file('/pilot-private/runtime-lab/bp-parity-admin-'.$key.'/fixture.sqlite'),'persistent volume database');
 $nonce=bin2hex(random_bytes(16));ck(act($key,'reply',['slot'=>0,'text'=>'Balasan sintetis persisten'],$nonce)['result']==='CS_REPLY','inbox reply persists');$s=state($key);ck(count($s['inbox'][D::uid(0)]['messages'])===2,'new connection sees stored message');ck(act($key,'reply',['slot'=>0,'text'=>'duplicate'],$nonce)['result']==='DUPLICATE_ACTION'&&count(state($key)['inbox'][D::uid(0)]['messages'])===2,'persisted action dedup');
 $r=act($key,'bot_update',['slot'=>2,'text'=>'AKSES']);$oldHash=hash('sha256',$r['token']);ck($r['result']==='ACCESS_LINK'&&D::accessValid($key,$oldHash)&&count(state($key)['inbox'][D::uid(2)]['messages'])===2,'inbound bot command and inbox share runtime');act($key,'block',['slot'=>2]);act($key,'unblock',['slot'=>2]);ck(!D::accessValid($key,$oldHash),'blocked grant permanently revoked after unblock');
 ck(act($key,'checkpoint')['result']==='CHECKPOINT_SAVED','checkpoint created');$s=state($key);$id=array_key_first($s['orders']);
 ck(act($key,'approve',['slot'=>0,'order'=>$id,'revision'=>1])['result']==='ORDER_SCOPE_DENIED','foreign order denied');
 $r=act($key,'approve',['slot'=>1,'order'=>$id,'revision'=>1]);$hash=hash('sha256',$r['token']);ck($r['result']==='ACCESS_LINK'&&D::accessValid($key,$hash)&&state($key)['orders'][$id]['status']==='PAID','payment and persistent library grant');
 ck(!D::accessValid($key,str_repeat('0',64)),'wrong token hash denied');
 act($key,'optin',['slot'=>0]);$r=act($key,'tick');ck($r['sent']===1&&state($key)['members'][D::uid(0)]['last']===3,'scheduler ticks eligible member');ck(act($key,'tick')['sent']===0,'scheduler duplicate tick no send');
 ck(act($key,'broadcast',['campaign'=>'1'])['recipients']===2&&act($key,'broadcast',['campaign'=>'1'])['recipients']===0,'broadcast dedup persists');
 act($key,'advance');ck(state($key)['deliveries'][D::uid(0).':3']['state']==='DELETED','virtual expiry persisted');
 $s=state($key);$events=count($s['events']);$audit=count($s['runtime_audit']);$failNonce=bin2hex(random_bytes(16));
 try{D::with($key,fn(E $e)=>$e->runtimeAction($failNonce,'fault',function(E $e){$e->operator('receive',D::uid(0),'must rollback',bin2hex(random_bytes(16)));throw new \RuntimeException('INJECTED');}));throw new \LogicException('failure not thrown');}catch(\RuntimeException $x){ck($x->getMessage()==='INJECTED','fault injected');}
 ck(count(state($key)['runtime_audit'])===$audit&&count(state($key)['inbox'][D::uid(0)]['messages'])===2&&!isset(state($key)['runtime_nonces'][$failNonce]),'transaction rollback no partial state');
 ck(act($key,'stop')['result']==='EMERGENCY_STOPPED'&&!D::accessValid($key,$hash),'stop revokes runtime grant');ck(act($key,'reply',['slot'=>0,'text'=>'no send'])['result']==='EMERGENCY_HOLD'&&count(state($key)['events'])===$events,'stop survives reconnect');
 ck(act($key,'rollback')['result']==='ROLLBACK_HOLD','rollback restores checkpoint');$s=state($key);ck($s['stop']&&$s['orders'][$id]['status']==='PENDING_VERIFICATION'&&$s['members'][D::uid(0)]['last']===2&&count($s['events'])===$events&&count($s['runtime_audit'])>$audit&&!D::accessValid($key,$hash),'rollback preserves audit and transport hold');
 ck(act($key,'reset')['result']==='NEW_FIXTURE_GENERATION','explicit new fixture generation');$s=state($key);ck(!$s['stop']&&count($s['members'])===4&&$s['generation']===3&&count($s['runtime_audit'])>$audit&&!D::accessValid($key,$hash),'new generation retains audit, revokes old grant');
 ck([DB::table('bp_member')->count(),DB::table('bp_pilot_delivery')->count()]===$before,'real pilot member and delivery unchanged');
 $canonicalExisted=is_file('/pilot-private/runtime-lab/bp-parity-admin-'.D::runtimeKey().'/fixture.sqlite');$live=D::with(D::runtimeKey(),fn(E $e)=>$e->state());ck(count($live['members'])===4,'canonical persistent runtime initialized or reopened');
 echo 'BP_RUNTIME_PASS '.json_encode(['persistent'=>true,'canonical_existed_before_boot'=>$canonicalExisted,'canonical_generation'=>$live['generation']??1,'canonical_audit'=>count($live['runtime_audit']??[]),'synthetic_members'=>4,'actual_sent'=>0,'actual_payments'=>0,'live_locked'=>true,'checked_at'=>gmdate(DATE_ATOM)])."\n";
}catch(\Throwable $x){echo 'BP_RUNTIME_FAIL '.get_class($x).' '.($x instanceof \RuntimeException?$x->getMessage():'TEST_ERROR')."\n";exit(1);}finally{D::destroy($key);}
