<?php
declare(strict_types=1);
require '/var/www/html/app/Support/Business/SharedSenderFence.php';
use App\Support\Business\SharedSenderFence as F;
try{
 $dir=getenv('BP_NET_ROOT');$master=getenv('BP_NET_MASTER');
 if(getenv('BP_NETWORK_FIXTURE_ONLY')!=='1'||!is_string($dir)||!preg_match('~^/tmp/bp-netstage-[a-f0-9]{24}$~D',$dir)||!is_string($master)||!preg_match('/^[a-f0-9]{64}$/D',$master))exit(2);
 $x=json_decode(stream_get_contents(STDIN,8192),true,12,JSON_THROW_ON_ERROR);$f=new F($dir.'/fence.sqlite');echo json_encode($f->rpc($x['body'],$x['signature'],$master,time()),JSON_THROW_ON_ERROR);
}catch(Throwable){exit(1);}
