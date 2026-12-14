<?php
declare(strict_types=1);
namespace App\Support\Business;
final class PilotAdminDemo{
 public const NAMES=['Ayu — Member gratis','Bima — Calon pembeli','Citra — Pembeli lama','Dewi — Diblokir'];
 public static function runtimeKey():string{PilotApp::guard();return substr(hash('sha256','BP_RUNTIME_LAB_V1|'.getenv('BP_PILOT_INSTANCE_ID')),0,48);}
 public static function uid(int $slot):int{if($slot<0||$slot>3)throw new \InvalidArgumentException('FIXTURE_ONLY');return BotParityEngine::FIXTURE_MIN+$slot;}
 private static function path(string $key):string{
  if(!preg_match('/^[a-f0-9]{48}$/D',$key))throw new \InvalidArgumentException('DEMO_KEY');
  return '/pilot-private/runtime-lab/bp-parity-admin-'.$key;
 }
 public static function destroy(string $key):void{if(PHP_SAPI!=='cli'||hash_equals(self::runtimeKey(),$key))throw new \RuntimeException('PERSISTENT_RUNTIME_DELETE_DENIED');$p=self::path($key);if(is_dir($p)&&!is_link($p)){foreach(['fixture.sqlite','fixture.sqlite-journal','fixture.sqlite-wal','fixture.sqlite-shm','admin.lock'] as $name){if(is_file($p.'/'.$name)&&!is_link($p.'/'.$name))@unlink($p.'/'.$name);}@rmdir($p);}}
 public static function with(string $key,callable $fn):mixed{
  $catalog=PilotMemberJourney::catalog();$p=self::path($key);
  if(!is_dir($p)){if(!mkdir($p,0700)&&!is_dir($p))throw new \RuntimeException('DEMO_DIR');}
  if(is_link($p)||is_link($p.'/admin.lock'))throw new \RuntimeException('DEMO_PATH');
  $lock=fopen($p.'/admin.lock','c');if(!$lock)throw new \RuntimeException('DEMO_LOCK');chmod($p.'/admin.lock',0600);
  try{if(!flock($lock,LOCK_EX))throw new \RuntimeException('DEMO_LOCK');
   $e=new BotParityEngine($p.'/fixture.sqlite',$catalog,hash('sha256','synthetic-admin-'.$key));$s=$e->state();
   if(!$s['members']){$e->runtimeAction(bin2hex(random_bytes(16)),'seed',function(BotParityEngine $e){
    $e->fixture(self::uid(0),'ACTIVE',2,[1,2],false,true);$e->fixture(self::uid(1),'ACTIVE',0,[],false,true);$e->fixture(self::uid(2),'ACTIVE',0,[],true);$e->fixture(self::uid(3),'BLOCKED');
    $e->ingest(self::update(1,1,'BELI'));$e->ingest(self::update(2,1,'',['photo'=>[['file_id'=>'fixture-proof']]]));$e->operator('receive',self::uid(0),'Kak, bagaimana melanjutkan materi berikutnya?',str_repeat('1',32));$e->operator('receive',self::uid(1),'Sudah kirim bukti transfer demo, Kak.',str_repeat('2',32));return ['result'=>'FIXTURE_INITIALIZED'];});
   }
   return $fn($e);
  }finally{unset($e);flock($lock,LOCK_UN);fclose($lock);}
 }
 public static function accessValid(string $key,string $hash):bool{
  if(!preg_match('/^[a-f0-9]{64}$/D',$hash)||(PHP_SAPI!=='cli'&&!hash_equals(self::runtimeKey(),$key)))return false;
  try{PilotApp::guard();$p=self::path($key).'/fixture.sqlite';if(!is_file($p)||is_link($p))return false;$db=new \PDO('sqlite:'.$p,null,null,[\PDO::ATTR_ERRMODE=>\PDO::ERRMODE_EXCEPTION]);$db->exec('PRAGMA query_only=ON; PRAGMA busy_timeout=5000');$s=json_decode($db->query('SELECT body FROM state WHERE id=1')->fetchColumn(),true,32,JSON_THROW_ON_ERROR);$l=$s['links'][$hash]??null;return !$s['stop']&&$l&&$l['expires']>$s['clock']&&($s['members'][$l['uid']]['paid']??false)&&($s['members'][$l['uid']]['status']??'BLOCKED')!=='BLOCKED';}catch(\Throwable){return false;}
 }
 public static function update(int $n,int $slot,string $text,array $extra=[]):array{$id=self::uid($slot);return ['update_id'=>$n,'message'=>['from'=>['id'=>$id,'is_bot'=>false],'chat'=>['id'=>$id,'type'=>'private'],'text'=>$text]+$extra];}
 public static function perform(BotParityEngine $e,string $key,array $d):array{
  $action=$d['action'];if($action==='checkpoint')return $e->checkpoint();if($action==='rollback')return $e->rollbackRuntime();if($action==='reset')return $e->resetRuntime();if($action==='tick')return $e->tickRuntime();
  $s=$e->state();if($s['stop'])return ['result'=>'EMERGENCY_HOLD'];if(count($s['events'])>1000||count($s['updates'])>1000||count($s['operator_nonces']??[])>1000)return ['result'=>'FIXTURE_LIMIT_RESET'];
  $action=$d['action'];$slot=(int)($d['slot']??0);$uid=self::uid($slot);$nonce=$d['nonce'];$n=hexdec(substr($nonce,0,12));$id=$d['order']??'';$o=$s['orders'][$id]??null;
  switch($action){
   case 'bot_update':
    $text=trim($d['text']??'');if($text==='')return ['result'=>'MESSAGE_HOLD'];
    $in=$e->operator('receive',$uid,$text,$nonce);if($in['result']!=='INBOX_RECEIVED')return $in;
    $r=$e->ingest(self::update($n,$slot,$text));$e->recordBotOutcome($uid,$r['result']);return $r;
   case 'receive':case 'reply':case 'close':case 'block':case 'unblock':return $e->operator($action,$uid,$d['text']??'',$nonce);
   case 'join':$e->membership($uid,true);return ['result'=>'MEMBERSHIP_CHECK_SIMULATED'];
   case 'optin':return $e->ingest(self::update($n,$slot,'SETUJU MATERI HARIAN'));
   case 'optout':return $e->ingest(self::update($n,$slot,'STOP MATERI'));
   case 'checkout':return $e->ingest(self::update($n,$slot,'BELI'));
   case 'proof':if($id!==''&&(!$o||(int)$o['uid']!==$uid||!in_array($o['status'],['PENDING_PAYMENT','PENDING_VERIFICATION'],true)))return ['result'=>'ORDER_SCOPE_DENIED'];return $e->ingest(self::update($n,$slot,'',['photo'=>[['file_id'=>'fixture-proof']]]));
   case 'approve':case 'reject':
    if(!$o||(int)$o['uid']!==$uid)return ['result'=>'ORDER_SCOPE_DENIED'];
    return $e->reviewProof($id,(int)($d['revision']??0),$action==='approve');
   case 'qris':
    if(!$o||(int)$o['uid']!==$uid)return ['result'=>'ORDER_SCOPE_DENIED'];
    return $e->mockQris($id,$o['amount'],'PAID',hash_hmac('sha256',$id.'|'.$o['amount'].'|PAID',hash('sha256','synthetic-admin-'.$key)));
   case 'magic':return $e->ingest(self::update($n,$slot,'AKSES'));
   case 'followup':if(!$o||(int)$o['uid']!==$uid)return ['result'=>'ORDER_SCOPE_DENIED'];return $e->followup($id);
   case 'daily':return $e->daily($uid);
   case 'advance':return ['result'=>'CLOCK_ADVANCED']+$e->advance(86400);
   case 'broadcast':return ['result'=>'BROADCAST_SIMULATED','recipients'=>$e->broadcast('admin-fixture-'.($d['campaign']??'1'))];
   case 'stop':$e->stop();return ['result'=>'EMERGENCY_STOPPED'];
   default:return ['result'=>'INVALID_ACTION'];
  }
 }
}
