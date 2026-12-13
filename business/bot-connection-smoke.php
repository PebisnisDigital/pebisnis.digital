<?php
declare(strict_types=1);
require __DIR__.'/../laravel/app/Support/Business/BotConnectionPolicy.php';
use App\Support\Business\BotConnectionPolicy as P;
$n=0;$check=function(bool $v)use(&$n){if(!$v)throw new RuntimeException('Check '.($n+1));$n++;};
$id='1234567890';$token=$id.':'.str_repeat('A',35);$uuid='aaaaaaaa-aaaa-aaaa-aaaa-aaaaaaaaaaaa';$origin='https://new-business-test.up.railway.app';
$check(P::tokenId($token)===$id);$check(P::tokenId('bad')===null);$check(P::tokenId($token.'/getMe')===null);
$check(P::allowed($id,$id,''));$check(!P::allowed($id,'',''));$check(!P::allowed($id,$id,$id));$check(!P::allowed('9215947496','9215947496',''));
$me=['id'=>(int)$id,'is_bot'=>true,'username'=>'NewBusinessBot'];$check(P::identity($me,$id));$check(!P::identity($me,'9999999999'));$check(!P::identity(array_replace($me,['is_bot'=>false]),$id));$check(!P::identity(array_replace($me,['username'=>'pebisnis_digital_bot']),$id));
$url=$origin.'/business/telegram/'.$uuid;$check(P::callback($origin,$uuid)===$url);$check(P::callback('https://pebisnis-v2-web-staging.up.railway.app',$uuid)===null);$check(P::callback('https://evil.example',$uuid)===null);$check(P::callback($origin.'/path',$uuid)===null);
$check(P::clean(['url'=>'','pending_update_count'=>0]));$check(!P::clean(['url'=>'https://old.example','pending_update_count'=>0]));$check(!P::clean(['url'=>'','pending_update_count'=>1]));$check(!P::clean(['url'=>'']));
$s=str_repeat('a',64);$h=hash('sha256',$s);$check(P::secretMatches($h,$s));$check(!P::secretMatches($h,str_repeat('b',64)));$check(!P::secretMatches($h,null));
$check(P::health(['url'=>$url,'pending_update_count'=>0],$url)==='CONNECTED');$check(P::health(['url'=>'','pending_update_count'=>0],$url)==='MISMATCH');$check(P::health(['url'=>$url],$url)==='REVIEW');
echo "BUSINESS BOT CONNECTION POLICY PASS: $n checks\n";
