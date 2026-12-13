<?php
declare(strict_types=1);
require __DIR__.'/../laravel/app/Support/Business/CentralCsPolicy.php';
use App\Support\Business\CentralCsPolicy as P;
$n=0;$check=function(bool $ok)use(&$n){if(!$ok)throw new RuntimeException('Check '.($n+1));$n++;};
$u=['update_id'=>1,'message'=>['message_id'=>1,'from'=>['id'=>123,'is_bot'=>false,'first_name'=>'Bunda'],'chat'=>['id'=>123,'type'=>'private'],'text'=>'Bagaimana akses materi?']];
$p=P::incoming($u,999);$check($p!==null&&$p['actor']===123&&$p['kind']==='TEXT');
foreach([['text'=>'/harga IDR 100'],['text'=>'/start'],['chat'=>['id'=>123,'type'=>'group']],['chat'=>['id'=>321,'type'=>'private']],['from'=>['id'=>123,'is_bot'=>true]],['text'=>''],['message_id'=>0]] as $change){$x=$u;$x['message']=array_replace($u['message'],$change);$check(P::incoming($x,999)===null);}
$x=$u;unset($x['message']['text']);$x['message']['photo']=[['file_id'=>'abc_123']];$check(P::incoming($x,999)['kind']==='PHOTO');$x['message']['photo']=[['file_id'=>'https://invalid']];$check(P::incoming($x,999)===null);
$cb=['update_id'=>2,'callback_query'=>['from'=>['id'=>123,'is_bot'=>false],'message'=>['from'=>['id'=>999,'is_bot'=>true],'chat'=>['id'=>123,'type'=>'private']],'data'=>'bp:c:help']];
$check(P::incoming($cb,999)['kind']==='HELP');$check(P::incoming($cb,998)===null);$cb['callback_query']['data']='bp:o:price';$check(P::incoming($cb,999)===null);
$b=(object)['id'=>'a','status'=>'DRAFT'];$bot=(object)['id'=>'bot-a','business_id'=>'a','status'=>'VERIFIED','connection_state'=>'CONNECTED'];$t=(object)['business_id'=>'a','bot_id'=>'bot-a','id'=>'thread-a','telegram_user_id'=>123,'private_chat_id'=>123];
$check(P::route($t,$bot,$b)===['business_id'=>'a','bot_id'=>'bot-a','thread_id'=>'thread-a','chat_id'=>123]);
$check(P::route($t,(object)array_replace((array)$bot,['id'=>'bot-b']),$b)===null);
$check(P::route($t,$bot,(object)['id'=>'b','status'=>'ACTIVE'])===null);
$check(P::route((object)array_replace((array)$t,['private_chat_id'=>999]),$bot,$b)===null);
$check(P::route($t,(object)array_replace((array)$bot,['connection_state'=>'REVIEW']),$b)===null);
$check(P::route($t,$bot,(object)['id'=>'a','status'=>'SUSPENDED'])===null);
echo "CENTRAL CS POLICY PASS: $n checks\n";
