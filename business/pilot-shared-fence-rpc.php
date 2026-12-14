<?php
declare(strict_types=1);
require '/var/www/html/vendor/autoload.php';$app=require '/var/www/html/bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\Support\Business\{SharedSenderFence as F,FencedV3Adapter as V,LockedProviderAdapters as A};
try{
 if(PHP_SAPI!=='cli'||!preg_match('~^/pilot-private/cross-system-fence/test-[a-f0-9]{24}/fence\.sqlite$~D',$argv[1]??''))exit(2);
 $master=(string)getenv('BP_FENCE_FIXTURE_MASTER');if(strlen($master)!==64||!ctype_xdigit($master))exit(2);
 $f=new F($argv[1]);$x=json_decode(stream_get_contents(STDIN,10000),true,16,JSON_THROW_ON_ERROR);
 if(($x['mode']??null)==='V3_FIXTURE'){
  $op=$x['operation'];$plan=$op==='QRIS_CREATE'?A::qrisPlan(100000,'fixture','qris_two',true):A::telegramPlan('sendMessage',['chat_id'=>990000000000000,'text'=>'fixture']);
  $result=V::fixture($f,$master,$x['epoch'],$x['job'],$op,$plan);
 }else{$result=$f->rpc($x['body'],$x['signature'],$master,time());}
 echo json_encode($result,JSON_THROW_ON_ERROR);
}catch(Throwable){fwrite(STDERR,"FENCE_RPC_HOLD\n");exit(1);}
