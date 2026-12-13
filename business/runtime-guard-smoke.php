<?php
declare(strict_types=1);
require __DIR__.'/../laravel/app/Support/Business/RuntimeGuard.php';
use App\Support\Business\RuntimeGuard as G;
$n=0;$c=function(bool $ok)use(&$n){if(!$ok)throw new RuntimeException('Check '.($n+1));$n++;};
$e=['APP_ENV'=>'business-development','DB_DATABASE'=>'pebisnis_business_dev','BUSINESS_SEND_LIVE'=>'0','BUSINESS_PAYMENT_LIVE'=>'0','APP_DEBUG'=>'false','BUSINESS_INSTANCE_ID'=>str_repeat('a',64)];
$c(G::flags($e));
foreach(['APP_ENV'=>'production','DB_DATABASE'=>'pebisnis_v2','BUSINESS_SEND_LIVE'=>'1','BUSINESS_PAYMENT_LIVE'=>'1','APP_DEBUG'=>'true','BUSINESS_INSTANCE_ID'=>'wrong','V2_LIVE_IBU'=>'1','V2_BUATQRIS_TEST_ENABLED'=>'1','V2_NEW_BOT_IDS'=>'123456'] as $k=>$v)$c(!G::flags(array_replace($e,[$k=>$v])));
foreach(array_keys($e) as $k){$x=$e;unset($x[$k]);$c(!G::flags($x));}
echo "RUNTIME GUARD POLICY PASS: $n checks\n";
