<?php
declare(strict_types=1);
require '/var/www/html/app/Support/Business/FencedV3Adapter.php';
function answer(array $x,int $status=200):never{http_response_code($status);header('Content-Type: application/json');header('Cache-Control: no-store');echo json_encode($x,JSON_THROW_ON_ERROR);exit;}
function result(string $r):array{return ['mode'=>'STAGING_ONLY','result'=>$r,'actual_sent'=>0,'actual_payments'=>0];}
function fence(string $action,array $fields):array{
 $port=getenv('BP_NET_FENCE_PORT');$key=getenv('BP_NET_ACTOR_KEY');if(!ctype_digit((string)$port)||!preg_match('/^[a-f0-9]{64}$/D',(string)$key))throw new RuntimeException('CONFIG');
 $body=json_encode($fields+['mode'=>'STAGING_ONLY','actor'=>'V3','action'=>$action,'ts'=>time(),'nonce'=>bin2hex(random_bytes(16))],JSON_THROW_ON_ERROR);
 $ctx=stream_context_create(['http'=>['method'=>'POST','header'=>"Content-Type: application/json\r\nX-Fence-Signature: ".hash_hmac('sha256',$body,$key)."\r\n",'content'=>$body,'timeout'=>2,'follow_location'=>0,'ignore_errors'=>true]]);
 $raw=@file_get_contents('http://127.0.0.1:'.$port.'/fence',false,$ctx,0,8192);if($raw===false)throw new RuntimeException('FENCE_UNAVAILABLE');$r=json_decode($raw,true,12,JSON_THROW_ON_ERROR);if(($r['mode']??null)!=='STAGING_ONLY'||($r['actual_sent']??null)!==0||($r['actual_payments']??null)!==0)throw new RuntimeException('BAD_FENCE');return $r;
}
try{
 if(PHP_SAPI!=='cli-server'||getenv('BP_NETWORK_FIXTURE_ONLY')!=='1'||getenv('APP_KEY')!==false||getenv('DB_PASSWORD')!==false||!hash_equals((string)getenv('BP_NET_HTTP_KEY'),(string)($_SERVER['HTTP_X_FIXTURE_KEY']??'')))answer(result('DENIED'),403);
 if($_SERVER['REQUEST_METHOD']!=='POST'||($_SERVER['REQUEST_URI']??'')!=='/egress')answer(result('DENIED'),404);
 $x=json_decode(file_get_contents('php://input',false,null,0,4096),true,12,JSON_THROW_ON_ERROR);
 $job=$x['job']??null;$epoch=$x['epoch']??null;$operation=$x['operation']??null;
 if(!is_string($job)||!preg_match('/^fixture-[A-Za-z0-9_-]{1,64}$/D',$job)||!is_int($epoch)||!in_array($operation,['TELEGRAM_SEND_MESSAGE','TELEGRAM_SEND_PHOTO','TELEGRAM_DELETE','QRIS_CREATE'],true))answer(result('SCOPE_DENIED'),400);
  $r=\App\Support\Business\FencedV3Adapter::networkFixture($epoch,$job,$operation,'fence',function(array $fields){extract($fields,EXTR_SKIP);
 $root=getenv('BP_NET_ROOT');if(!preg_match('~^/tmp/bp-netstage-[a-f0-9]{24}$~D',$root))throw new RuntimeException('ROOT');
 $db=new PDO('sqlite:'.$root.'/v3.sqlite',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);$db->exec('PRAGMA busy_timeout=3000; CREATE TABLE IF NOT EXISTS jobs(job TEXT PRIMARY KEY,operation TEXT NOT NULL,epoch INTEGER NOT NULL,result TEXT NOT NULL)');
 $q=$db->prepare('INSERT OR IGNORE INTO jobs VALUES(?,?,?,?)');$q->execute([$job,$operation,$epoch,'ACK']);if($q->rowCount()!==1)throw new RuntimeException('LOCAL_DUPLICATE');
 });answer($r);
}catch(Throwable){answer(result('FENCE_OR_RUNTIME_HOLD'),503);}
