<?php
declare(strict_types=1);
require __DIR__.'/../laravel/app/Support/Business/ReportPolicy.php';
use App\Support\Business\ReportPolicy as P;
$n=0;$c=function(bool $ok)use(&$n){if(!$ok)throw new RuntimeException('Check '.($n+1));$n++;};
$ref=new DateTimeImmutable('2026-12-13T18:00:00Z');
$d=P::window('daily',$ref);$c($d['start']==='2026-12-13 17:00:00');$c($d['end']==='2026-12-14 17:00:00');
$w=P::window('weekly',$ref);$c($w['start']==='2026-12-13 17:00:00');$c($w['end']==='2026-12-20 17:00:00');
$m=P::window('monthly',$ref);$c($m['start']==='2026-11-30 17:00:00');$c($m['end']==='2026-12-31 17:00:00');
$c(P::window('daily',$ref,true)['start']==='2026-12-12 17:00:00');$c(P::window('weekly',$ref,true)['end']===$w['start']);$c(P::window('monthly',$ref,true)['end']===$m['start']);
$c(P::rate(8,25)===32.0);$c(P::rate(0,0)===null);$c(P::rate(0,25)===0.0);$c(P::pct(null)==='—');
try{P::rate(2,1);$c(false);}catch(InvalidArgumentException){$c(true);}
try{P::window('yearly',$ref);$c(false);}catch(InvalidArgumentException){$c(true);}
echo "REPORT POLICY PASS: $n checks\n";
