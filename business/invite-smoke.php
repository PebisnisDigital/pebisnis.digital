<?php
declare(strict_types=1);
require __DIR__.'/../laravel/app/Support/Business/InvitePolicy.php';
use App\Support\Business\InvitePolicy as P;
$n=0;$check=function(bool $v)use(&$n){if(!$v)throw new RuntimeException('Check '.($n+1));$n++;};
$t=P::token();$check(P::validToken($t)&&strlen($t)===47);$check($t!==P::token());$check(strlen(P::digest($t))===64);$check(!P::validToken('own_bad'));
$u=['update_id'=>1,'message'=>['from'=>['id'=>123,'is_bot'=>false],'chat'=>['id'=>123,'type'=>'private'],'text'=>'/start '.$t]];
$check(P::actor($u)===['user'=>123,'token'=>$t]);
foreach([['chat'=>['id'=>123,'type'=>'group']],['chat'=>['id'=>321,'type'=>'private']],['from'=>['id'=>123,'is_bot'=>true]],['text'=>'/start bad']] as $change){$bad=$u;$bad['message']=array_replace($u['message'],$change);$check(P::actor($bad)===null);}
$now=new DateTimeImmutable('2026-12-13T06:00:00Z');
$i=(object)['business_id'=>'a','bot_id'=>'bot-a','telegram_user_id'=>123,'used_at'=>null,'revoked_at'=>null,'expires_at'=>'2026-12-13 06:30:00'];
$b=(object)['business_id'=>'a','id'=>'bot-a','status'=>'VERIFIED'];
$o=(object)['business_id'=>'a','telegram_user_id'=>123,'role'=>'OWNER','verified_at'=>null,'revoked_at'=>null];
$check(P::accepts($i,$b,$o,123,$now));$check(!P::accepts($i,$b,$o,321,$now));
foreach([['business_id'=>'b'],['bot_id'=>'bot-b'],['used_at'=>'now'],['revoked_at'=>'now'],['expires_at'=>'2026-12-13 06:00:00']] as $change)$check(!P::accepts((object)array_replace((array)$i,$change),$b,$o,123,$now));
foreach([['business_id'=>'b'],['role'=>'OPERATOR'],['verified_at'=>'now'],['revoked_at'=>'now']] as $change)$check(!P::accepts($i,$b,(object)array_replace((array)$o,$change),123,$now));
$check(!P::accepts($i,(object)array_replace((array)$b,['status'=>'DRAFT']),$o,123,$now));
echo "BUSINESS INVITE POLICY PASS: $n checks\n";
