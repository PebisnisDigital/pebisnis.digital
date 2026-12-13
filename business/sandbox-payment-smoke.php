<?php
declare(strict_types=1);
require __DIR__.'/../laravel/app/Support/Business/SandboxPaymentPolicy.php';
use App\Support\Business\SandboxPaymentPolicy as P;
$n=0;$c=function(bool $v)use(&$n){if(!$v)throw new RuntimeException('Check '.($n+1));$n++;};
$now=new DateTimeImmutable('2026-12-13T06:00:00Z');
$o=(object)['status'=>'PENDING','business_id'=>'a','id'=>'o','currency'=>'IDR','amount'=>75000,'expires_at'=>'2026-12-13 06:30:00'];
$r=['mode'=>'SANDBOX','status'=>'PAID','business_id'=>'a','order_id'=>'o','currency'=>'IDR','amount'=>75000];
$c(P::receipt($o,$r,$now));
foreach([['mode'=>'LIVE'],['status'=>'PENDING'],['business_id'=>'b'],['order_id'=>'x'],['currency'=>'XTR'],['amount'=>75001],['amount'=>'75000']] as $bad)$c(!P::receipt($o,array_replace($r,$bad),$now));
$c(!P::receipt($o,$r,$now->modify('+30 minutes')));$o->status='PAID';$c(!P::receipt($o,$r,$now));
$c(P::paidState()===['status'=>'PAID','daily_enabled'=>0,'followup_enabled'=>0]);
$t=P::token();$c(P::validToken($t));$c($t!==P::token());$row=(object)['token_hash'=>hash('sha256',$t),'used_at'=>null,'expires_at'=>'2026-12-13 06:30:00'];
$c(P::redeemable($row,$t,$now));$c(!P::redeemable($row,str_repeat('0',64),$now));$c(!P::redeemable($row,$t,$now->modify('+30 minutes')));$row->used_at='now';$c(!P::redeemable($row,$t,$now));
echo "SANDBOX PAYMENT POLICY PASS: $n checks\n";
