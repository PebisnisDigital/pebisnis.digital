<?php
declare(strict_types=1);
require '/var/www/html/vendor/autoload.php';
use App\Support\Business\{BlockerReview as B,RegistryRecoveryPackage as R};
function ck(bool $v,string $s):void{if(!$v)throw new RuntimeException($s);echo "PASS 24B8A1 $s\n";}
$pass='synthetic-passphrase-not-a-real-secret';$data=['version'=>1,'snapshot'=>['synthetic'=>true]];$raw=R::seal($data,$pass);ck(R::open($raw,$pass)===$data,'independent recovery archive roundtrip');
try{R::open($raw,$pass.'wrong');throw new LogicException('wrong pass accepted');}catch(InvalidArgumentException){ck(true,'wrong passphrase rejected');}
$bad=$raw;$bad[60]=chr(ord($bad[60])^1);try{R::open($bad,$pass);throw new LogicException('tamper accepted');}catch(InvalidArgumentException){ck(true,'tamper rejected');}
$t=str_repeat('a',64);$h=hash('sha256',$t);$o=['status'=>'PAID','product_label'=>'PEBISNIS DIGITAL TELEGRAM','is_test'=>false,'gateway_is_test'=>false];
ck(B::magic($t,$h,$o,200,100),'synthetic original magic format and hash parity');ck(!B::magic($t,$h,$o,100,100)&&!B::magic(str_repeat('b',64),$h,$o,200,100)&&!B::magic($t,$h,array_replace($o,['gateway_is_test'=>true]),200,100)&&!B::magic($t,$h,array_replace($o,['status'=>'CANCELLED']),200,100),'expired wrong test cancelled tokens rejected');
$m=['status'=>'HOLD','onboarding_status'=>'ACTIVE','payment'=>'UNVERIFIED'];$s=['members'=>['123456'=>$m]];$u=['message'=>['from'=>['id'=>123456,'is_bot'=>false],'chat'=>['id'=>123456,'type'=>'private'],'text'=>'SETUJU MATERI HARIAN']];
$x=B::consent($s,$u);ck($x['decision']==='SIMULATED_EXPLICIT_OPT_IN_HOLD'&&!$x['actual_consent_changed']&&!$x['send_eligible'],'known member explicit opt-in without START stays HOLD');$u['message']['text']='STOP MATERI';ck(B::consent($s,$u)['decision']==='SIMULATED_OPT_OUT','opt-out simulation');$u['message']['chat']['type']='group';ck(B::consent($s,$u)['decision']==='HOLD','group denied');
ck(B::outcome(['responses'=>['SENDING']])==='UNCERTAIN_SENDING_NO_REPLAY','sending outcome is not success');ck(B::outcome(['claims'=>['FAILED']])==='FAILED_NO_REPLAY','failed outcome is not success');ck(B::outcome([])==='UNVERIFIED_HOLD','missing evidence hold');
echo "BP_BLOCKER_SELFTEST_PASS\n";
