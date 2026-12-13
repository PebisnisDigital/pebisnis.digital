<?php
declare(strict_types=1);
require __DIR__.'/../laravel/app/Support/Business/SchedulerPolicy.php';
use App\Support\Business\SchedulerPolicy as P;
$n=0;$c=function(bool $ok)use(&$n){if(!$ok)throw new RuntimeException('Check '.($n+1));$n++;};
$c(P::initial('NEW',0,true,false)['next_episode']===1);
$c(P::initial('VERIFIED_MEMBER',85,true,false)['next_episode']===86);
$c(P::initial('VERIFIED_GROUP',85,false,false)['state']==='HOLD');
$c(P::initial('UNKNOWN',null,true,false)['state']==='HOLD');
$c(P::initial('VERIFIED_MEMBER',365,true,false)['state']==='COMPLETE');
$c(P::initial('VERIFIED_MEMBER',85,true,true)['state']==='HOLD');
try{P::initial('NEW',85,true,false);$c(false);}catch(InvalidArgumentException){$c(true);}
try{P::initial('UNKNOWN',0,true,false);$c(false);}catch(InvalidArgumentException){$c(true);}
$u=(object)['status'=>'FREE','daily_enabled'=>1,'followup_enabled'=>0];$s=(object)['state'=>'READY','origin'=>'NEW','last_completed'=>0,'followup_due_at'=>'2026-12-13 07:00:00'];
$c(P::maySend($u,$s,'EPISODE'));$c(!P::maySend($u,$s,'FOLLOWUP'));
$u->status='PENDING';$u->followup_enabled=1;$c(P::maySend($u,$s,'FOLLOWUP'));
$u->status='PAID';$c(!P::maySend($u,$s,'EPISODE'));$c(!P::maySend($u,$s,'FOLLOWUP'));
$u->status='FREE';$s->state='HOLD';$c(!P::maySend($u,$s,'EPISODE'));
$at=new DateTimeImmutable('2026-12-13T07:00:00Z');$c(P::nextDaily($at)->format('c')==='2026-12-14T07:00:00+00:00');$c(P::deleteDue($at)->getTimestamp()-$at->getTimestamp()===86400);
$c(P::retry(1,$at)['due']->getTimestamp()-$at->getTimestamp()===300);$c(P::retry(2,$at)['due']->getTimestamp()-$at->getTimestamp()===600);$c(P::retry(3,$at)['state']==='FAILED');
echo "SCHEDULER POLICY PASS: $n checks\n";
