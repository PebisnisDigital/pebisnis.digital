<?php
declare(strict_types=1);
require __DIR__.'/../laravel/app/Support/Business/BotMenu.php';
use App\Support\Business\BotMenu as M;
$n=0;$c=function(bool $v)use(&$n){if(!$v)throw new RuntimeException('Check '.($n+1));$n++;};
$b=(object)['id'=>'a','status'=>'DRAFT'];$t=(object)['business_id'=>'a','status'=>'VERIFIED','connection_state'=>'CONNECTED'];$o=(object)['business_id'=>'a','telegram_user_id'=>123,'role'=>'OWNER','verified_at'=>'now','revoked_at'=>null];
$u=['update_id'=>1,'message'=>['from'=>['id'=>123,'is_bot'=>false],'chat'=>['id'=>123,'type'=>'private'],'text'=>'/start']];
$i=M::input($u,999);$c($i!==null&&$i['actor']===123);$c(M::role($t,$b,$o,123)==='OWNER');$c(M::role($t,$b,$o,124)==='CUSTOMER');$c(M::role($t,$b,null,123)==='CUSTOMER');$c(M::role($t,$b,(object)array_replace((array)$o,['verified_at'=>null]),123)===null);$c(M::role($t,(object)['id'=>'b','status'=>'ACTIVE'],$o,123)===null);$c(M::role($t,(object)['id'=>'a','status'=>'SUSPENDED'],$o,123)===null);
$c(M::role($t,$b,(object)array_replace((array)$o,['revoked_at'=>'now']),123)===null);
$c(M::resolve('OWNER',$i)===['mode'=>'OWNER','menu'=>'home']);$c(M::resolve('CUSTOMER',$i)===['mode'=>'CUSTOMER','menu'=>'home']);
$admin=$u;$admin['message']['text']='/admin';$c(M::resolve('CUSTOMER',M::input($admin,999))===null);
$group=$u;$group['message']['chat']['type']='group';$c(M::input($group,999)===null);
$forged=$u;$forged['message']['chat']['id']=124;$c(M::input($forged,999)===null);
$cb=['update_id'=>2,'callback_query'=>['from'=>['id'=>123,'is_bot'=>false],'message'=>['from'=>['id'=>999,'is_bot'=>true],'chat'=>['id'=>123,'type'=>'private']],'data'=>'bp:o:price']];
$j=M::input($cb,999);$c($j!==null&&$j['menu']==='price');$c(M::resolve('OWNER',$j)!==null);$c(M::resolve('OPERATOR',$j)===null);$c(M::resolve('CUSTOMER',$j)===null);$c(M::input($cb,998)===null);
$cb['callback_query']['data']='bp:o:unknown';$c(M::input($cb,999)===null);
$cb['callback_query']['data']='bp:c:progress';$c(M::resolve('OWNER',M::input($cb,999))===null);$c(M::resolve('CUSTOMER',M::input($cb,999))!==null);
$c(count(M::keyboard('OWNER','home')['inline_keyboard'])===9);$c(count(M::keyboard('CUSTOMER','home')['inline_keyboard'])===3);$c(count(M::keyboard('OPERATOR','home')['inline_keyboard'])===2);$c(M::keyboard('OWNER','price')['inline_keyboard'][0][0]['callback_data']==='bp:o:home');
foreach(['reportdaily','reportweekly','reportmonthly','license'] as $menu){
 $cb['callback_query']['data']='bp:o:'.$menu;$input=M::input($cb,999);
 $c($input!==null&&M::resolve('OWNER',$input)!==null);$c(M::resolve('OPERATOR',$input)===null);$c(M::resolve('CUSTOMER',$input)===null);
}
echo "BUSINESS BOT MENU POLICY PASS: $n checks\n";
