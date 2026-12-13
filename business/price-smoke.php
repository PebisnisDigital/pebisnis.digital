<?php
declare(strict_types=1);
require __DIR__.'/../laravel/app/Support/Business/Policy.php';
require __DIR__.'/../laravel/app/Support/Business/PricePolicy.php';
use App\Support\Business\PricePolicy as P;
$n=0;$c=function(bool $ok)use(&$n){if(!$ok)throw new RuntimeException('Check '.($n+1));$n++;};
$c(P::parse('/harga IDR 150000 75000 7')===['currency'=>'IDR','normal'=>150000,'promo'=>75000,'days'=>7]);
$c(P::parse('/harga XTR 100')['normal']===100);
foreach(['/harga IDR 0','/harga IDR 100 101 7','/harga IDR 100 50 366','/harga XTR 100001','/harga USD 100','/harga IDR 1.5','/harga IDR 100 50','/harga IDR 100 50 0'] as $x)$c(P::parse($x)===null);
$now=new DateTimeImmutable('2026-12-13T06:00:00Z');$o=(object)['id'=>'x','business_id'=>'a','currency'=>'IDR'];$p=(object)['business_id'=>'a','offer_id'=>'x','revision'=>2,'normal_amount'=>150000,'promo_amount'=>75000,'promo_start'=>'2026-12-13 00:00:00','promo_end'=>'2026-12-14 00:00:00'];
$s=P::snapshot('a',$o,$p,$now);$c($s['amount']===75000&&$s['price_revision']===2);
$c(P::snapshot('a',$o,$p,$now->modify('+1 day'))['amount']===150000);
$p->normal_amount=200000;$c($s['amount']===75000);
try{P::snapshot('b',$o,$p,$now);$c(false);}catch(InvalidArgumentException){$c(true);}
$nonce=str_repeat('a',32);$d=(object)['business_id'=>'a','bot_id'=>'bot-a','telegram_user_id'=>123,'used_at'=>null,'nonce_hash'=>hash('sha256',$nonce),'base_revision'=>2,'expires_at'=>'2026-12-13 06:10:00'];
$c(P::confirmable($d,'a','bot-a',123,$nonce,2,$now));$c(!P::confirmable($d,'b','bot-a',123,$nonce,2,$now));$c(!P::confirmable($d,'a','bot-b',123,$nonce,2,$now));$c(!P::confirmable($d,'a','bot-a',124,$nonce,2,$now));$c(!P::confirmable($d,'a','bot-a',123,$nonce,3,$now));$c(!P::confirmable($d,'a','bot-a',123,$nonce,2,$now->modify('+10 minutes')));
$d->used_at='now';$c(!P::confirmable($d,'a','bot-a',123,$nonce,2,$now));
echo "BUSINESS PRICE POLICY PASS: $n checks\n";
