<?php
declare(strict_types=1);
// Only synthetic actor stores, no Laravel or production database access.
try{
 $root=getenv('BP_NET_ROOT');$actor=$argv[1]??'';if(getenv('BP_NETWORK_FIXTURE_ONLY')!=='1'||!is_string($root)||!preg_match('~^/tmp/bp-netstage-[a-f0-9]{24}$~D',$root)||!in_array($actor,['ORIGINAL','V3'],true)||getenv('APP_KEY')!==false||getenv('DB_PASSWORD')!==false)exit(2);
 $x=json_decode(stream_get_contents(STDIN,4096),true,12,JSON_THROW_ON_ERROR);
 $db=new PDO('sqlite:'.$root.'/'.strtolower($actor).'.sqlite',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
 $db->exec("PRAGMA busy_timeout=3000; CREATE TABLE IF NOT EXISTS jobs(job TEXT PRIMARY KEY,operation TEXT NOT NULL,epoch INTEGER NOT NULL,result TEXT NOT NULL);");
 if(($x['action']??null)==='count'){echo json_encode(['count'=>(int)$db->query('SELECT COUNT(*) FROM jobs')->fetchColumn()]);exit;}
 if(!preg_match('/^fixture-[A-Za-z0-9_-]{1,64}$/D',$x['job']??'')||!is_int($x['epoch']??null)||!in_array($x['operation']??null,['TELEGRAM_SEND_MESSAGE','TELEGRAM_SEND_PHOTO','TELEGRAM_DELETE','QRIS_CREATE'],true)||!in_array($x['result']??null,['ACK','AMBIGUOUS'],true))exit(2);
 $q=$db->prepare('INSERT OR IGNORE INTO jobs VALUES(?,?,?,?)');$q->execute([$x['job'],$x['operation'],$x['epoch'],$x['result']]);echo json_encode(['inserted'=>$q->rowCount()===1]);
}catch(Throwable){exit(1);}
