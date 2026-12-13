<?php
declare(strict_types=1);
require __DIR__.'/../laravel/app/Support/Business/LicenseSandboxPolicy.php';
use App\Support\Business\LicenseSandboxPolicy as P;
$n=0;$c=function(bool $ok)use(&$n){if(!$ok)throw new RuntimeException('Check '.($n+1));$n++;};
$at=new DateTimeImmutable('2026-12-13T07:00:00Z');
$t=(object)['starts_at'=>'2026-12-12 07:00:00','expires_at'=>'2026-12-20 07:00:00','suspended'=>0];
$c(P::state(null,$at)==='UNCONFIGURED');
$c(P::canOperate($t,$at));$c(!P::canOperate($t,$at->modify('+7 days')));
$c(P::state($t,$at->modify('-2 days'))==='NOT_STARTED');
$t->suspended=1;$c(P::state($t,$at)==='SUSPENDED');$c(!P::canOperate($t,$at));
$expiry=$at->modify('+7 days');$c(P::extend($expiry,$at,30)->format('c')==='2027-01-19T07:00:00+00:00');
$c(P::extend($at->modify('-2 days'),$at,30)->format('c')==='2027-01-12T07:00:00+00:00');
$c(P::extend(null,$at,1)->getTimestamp()-$at->getTimestamp()===86400);
$c(P::reminder($expiry,$at)==='D7');$c(P::reminder($expiry,$at->modify('+4 days'))==='D3');
$c(P::reminder($expiry,$at->modify('+6 days'))==='D1');$c(P::reminder($expiry,$at->modify('+7 days'))==='EXPIRED');
$c(P::reminder($expiry,$at->modify('-1 day'))===null);
try{P::extend(null,$at,0);$c(false);}catch(InvalidArgumentException){$c(true);}
echo "LICENSE SANDBOX POLICY PASS: $n checks\n";
