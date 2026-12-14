<?php
declare(strict_types=1);
namespace App\Support\Business;
use PDO;
final class BotParityEngine{
 // Isolated synthetic-only adapter. No Telegram, HTTP, payment gateway, Original DB, or real member writes.
 public const PRODUCT='PEBISNIS DIGITAL TELEGRAM';
 public const FIXTURE_MIN=990000000000000; public const FIXTURE_MAX=990000000000099; public const LOAD_MAX=990000000000999;
 private PDO $db;private array $catalog;private string $signing;private bool $outer=false;private bool $loadScope=false;
 public function __construct(string $path,array $catalog,string $signing){
  if(!CutoverRehearsal::liveLocked()||getenv('BP_PILOT_APP')!=='1'||getenv('BP_PILOT_SEND_FREE')!=='0'||getenv('BUSINESS_PAYMENT_LIVE')!=='0'||getenv('BUSINESS_SEND_LIVE')!=='0'||!(str_starts_with($path,sys_get_temp_dir().'/bp-parity-')||preg_match('~^/pilot-private/runtime-lab/bp-parity-admin-[a-f0-9]{48}/fixture\.sqlite$~D',$path))||!str_ends_with($path,'/fixture.sqlite')||is_link($path)||strlen($signing)<32)throw new \RuntimeException('PARITY_SCOPE_REFUSED');
  if(count($catalog)!==365||array_keys($catalog)!==range(1,365))throw new \RuntimeException('CATALOG_INCOMPLETE');
  $this->loadScope=PHP_SAPI==='cli'&&preg_match('~^'.preg_quote(sys_get_temp_dir(),'~').'/bp-parity-load-[a-f0-9]{24}/fixture\.sqlite$~D',$path)===1;
  $this->catalog=$catalog;$this->signing=$signing;$this->db=new PDO('sqlite:'.$path,null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);chmod($path,0600);
  $this->db->exec('PRAGMA busy_timeout=5000; CREATE TABLE IF NOT EXISTS state(id INTEGER PRIMARY KEY CHECK(id=1), body TEXT NOT NULL);');
  $q=$this->db->prepare('INSERT OR IGNORE INTO state VALUES(1,?)');$q->execute([json_encode(['members'=>[],'updates'=>[],'orders'=>[],'links'=>[],'deliveries'=>[],'events'=>[],'threads'=>[],'clock'=>1700000000,'seq'=>0,'stop'=>false,'published'=>[]],JSON_THROW_ON_ERROR)]);
 }
 private function uid(int $uid):string{if($uid<self::FIXTURE_MIN||$uid>($this->loadScope?self::LOAD_MAX:self::FIXTURE_MAX))throw new \InvalidArgumentException('SYNTHETIC_ID_ONLY');return (string)$uid;}
 private function tx(callable $fn):mixed{
  if(!$this->outer)$this->db->exec('BEGIN IMMEDIATE');
  try{$s=json_decode($this->db->query('SELECT body FROM state WHERE id=1')->fetchColumn(),true,32,JSON_THROW_ON_ERROR);$r=$fn($s);$q=$this->db->prepare('UPDATE state SET body=? WHERE id=1');$q->execute([json_encode($s,JSON_THROW_ON_ERROR)]);if(!$this->outer)$this->db->exec('COMMIT');return $r;}catch(\Throwable $e){if(!$this->outer)$this->db->exec('ROLLBACK');throw $e;}
 }
 private function queueMock(array &$s,int $id,int $uid,string $kind,array $body=[],string $fault='none'):void{
  if(count($s['mock_outbox']??[])>=10000)throw new \RuntimeException('OUTBOX_CAP_HOLD');
  $s['mock_outbox'][$id]=['id'=>$id,'uid'=>$uid,'kind'=>$kind,'episode'=>$body['episode']??null,'daily'=>$body['daily']??false,'generation'=>$s['generation']??1,'status'=>'QUEUED','attempts'=>0,'due'=>0,'transport'=>'MOCK','fault'=>$fault,'result'=>null];
 }
 private function holdRecipient(array &$s,string $uid,array $kinds,string $reason):void{
  foreach($s['mock_outbox']??[] as $id=>$row)if((string)$row['uid']===$uid&&in_array($row['status'],['QUEUED','RETRY'],true)&&(!$kinds||in_array($row['kind'],$kinds,true))){$s['mock_outbox'][$id]['status']='HOLD';$s['mock_outbox'][$id]['result']=$reason;}
 }
 private function cancelMock(array &$s,string $reason):void{foreach($s['mock_outbox']??[] as $id=>$row)if(in_array($row['status'],['QUEUED','RETRY'],true)){$s['mock_outbox'][$id]['status']='HOLD';$s['mock_outbox'][$id]['result']=$reason;}}
 public function mockProbe(string $fault):void{
  if(PHP_SAPI!=='cli'||!in_array($fault,['retry_once','retry_always','ambiguous','permanent'],true))throw new \RuntimeException('PROBE_ONLY');
  $this->tx(function(array &$s)use($fault){$this->queueMock($s,++$s['seq'],self::FIXTURE_MIN,'TEST_PROBE',[],$fault);});
 }
 public function mockWebhook(array $v):array{
  $key=$v['event_key'];$nonce=substr(hash('sha256','mockhook|'.$key),0,32);$s=$this->state();$seen=$s['mock_ingress'][$key]??null;
  if($seen!==null)return ['result'=>hash_equals($seen,$v['digest'])?'DUPLICATE_WEBHOOK':'WEBHOOK_CONFLICT'];
  return $this->runtimeAction($nonce,'mock_webhook',function(BotParityEngine $e)use($v,$key){
   $s=$e->state();if($s['stop'])return ['result'=>'EMERGENCY_HOLD'];
   if(count($s['mock_ingress']??[])>=1000)return ['result'=>'INGRESS_CAP_HOLD'];
   $d=$v['data'];
   if($v['provider']==='telegram'){
    $uk='telegram-update:'.$d['update_id'];$prior=$s['mock_ingress'][$uk]??null;
    if($prior!==null)return ['result'=>hash_equals($prior,$v['digest'])?'DUPLICATE_WEBHOOK':'WEBHOOK_CONFLICT'];
    $d['update_id']+=281474976710656;$r=$e->ingest($d);
    $uid=$d['message']['from']['id'];$e->recordBotOutcome($uid,$r['result']);
    $e->tx(function(array &$s)use($uk,$v){$s['mock_ingress'][$uk]=$v['digest'];});
   }else{$r=$e->mockQris($d['order'],$d['amount'],$d['status'],hash_hmac('sha256',$d['order'].'|'.$d['amount'].'|'.$d['status'],$e->signing));}
   $e->tx(function(array &$s)use($key,$v){$s['mock_ingress'][$key]=$v['digest'];});return ['result'=>$r['result']];
  });
 }
 public function transportTick(int $now,bool $schedule=false):array{
  if($this->outer)throw new \RuntimeException('TICK_NESTED');
  $this->db->exec('BEGIN IMMEDIATE');$this->outer=true;
  try{
   $s=$this->state();$scheduled=0;$slot=intdiv($now,60);
   if($schedule&&!$s['stop']&&($s['mock_scheduler_slot']??-1)<$slot&&count($s['mock_outbox']??[])<9500){
    $this->advance(60);$r=$this->tickRuntime();$scheduled=$r['sent']??0;
    $this->tx(function(array &$s)use($slot,$now){$s['mock_scheduler_slot']=$slot;$s['mock_scheduler_at']=gmdate(DATE_ATOM,$now);});
   }
   $r=$this->tx(function(array &$s)use($now,$scheduled){
    $done=0;$retried=0;$dead=0;$held=0;
    if(!$s['stop'])foreach($s['mock_outbox']??[] as $id=>$row){
     if($done+$retried+$dead+$held>=50)break;
     if(!in_array($row['status'],['QUEUED','RETRY'],true)||$row['due']>$now)continue;
     $m=$s['members'][$row['uid']]??null;$kind=$row['kind'];
     $eligible=$row['generation']===($s['generation']??1)&&$m&&$m['status']!=='BLOCKED';
     if(in_array($kind,['EPISODE_PHOTO','EPISODE_TEXT'],true)){$delivery=$s['deliveries'][$row['uid'].':'.$row['episode']]??null;$eligible=$eligible&&$m['status']==='ACTIVE'&&!$m['paid']&&(!$row['daily']||$m['daily'])&&($delivery['state']??null)==='SENT'&&($delivery['expires']??0)>$s['clock'];}
     if(in_array($kind,['BROADCAST','FOLLOWUP'],true))$eligible=$eligible&&$m['status']==='ACTIVE'&&$m['marketing']&&($kind!=='FOLLOWUP'||!$m['paid']);
     if(!$eligible){$row['status']='HOLD';$row['result']='ELIGIBILITY_CHANGED';$held++;}
     else{$row['attempts']++;$result=MockTransport::deliver($row);$row['result']=$result;
      if($result==='ACK'){$row['status']='ACKED';$done++;}
      elseif($result==='RETRYABLE_PRE_SEND'&&$row['attempts']<3){$row['status']='RETRY';$row['due']=$now+60*(2**($row['attempts']-1));$retried++;}
      else{$row['status']='DEAD';$dead++;}
     }
     $s['mock_outbox'][$id]=$row;
    }
    $s['mock_worker_at']=gmdate(DATE_ATOM,$now);
    return ['result'=>$s['stop']?'EMERGENCY_HOLD':'MOCK_TICK','scheduled'=>$scheduled,'acked'=>$done,'retry'=>$retried,'dead'=>$dead,'held'=>$held,'queue'=>array_count_values(array_column($s['mock_outbox']??[],'status')),'actual_sent'=>0,'actual_payments'=>0];
   });$this->db->exec('COMMIT');return $r;
  }catch(\Throwable $e){$this->db->exec('ROLLBACK');throw $e;}finally{$this->outer=false;}
 }
 public function runtimeAction(string $nonce,string $action,callable $fn):array{
  if($this->outer||!preg_match('/^[a-f0-9]{32}$/D',$nonce)||!preg_match('/^[a-z_]{1,32}$/D',$action))throw new \InvalidArgumentException('RUNTIME_ACTION');
  $this->db->exec('BEGIN IMMEDIATE');$this->outer=true;
  try{
   $s=$this->state();$seen=$s['runtime_nonces']??[];
   if(isset($seen[$nonce])){$this->db->exec('COMMIT');return ['result'=>'DUPLICATE_ACTION'];}
   if(count($seen)>=5000)throw new \RuntimeException('RUNTIME_AUDIT_CAP');
   $r=$fn($this);if(!is_array($r)||!is_string($r['result']??null))throw new \RuntimeException('RUNTIME_RESULT');
   $this->tx(function(array &$s)use($nonce,$action,$r){
    $s['runtime_nonces'][$nonce]=true;$s['runtime_audit'][]=['seq'=>count($s['runtime_audit']??[])+1,'action'=>$action,'result'=>$r['result'],'at'=>gmdate(DATE_ATOM),'generation'=>$s['generation']??1,'transport'=>'SIMULATED'];
   });
   $this->db->exec('COMMIT');return $r;
  }catch(\Throwable $x){$this->db->exec('ROLLBACK');throw $x;}finally{$this->outer=false;}
 }
 public function recordBotOutcome(int $uid,string $result):void{$id=$this->uid($uid);$this->tx(function(array &$s)use($id,$result){
  if($s['stop']||!isset($s['members'][$id])||!preg_match('/^[A-Z0-9_]{1,64}$/D',$result))return;
  $s['inbox'][$id]??=['state'=>'OPEN','messages'=>[]];if(count($s['inbox'][$id]['messages'])<80)$s['inbox'][$id]['messages'][]=['side'=>'BOT','text'=>$result,'at'=>$s['clock']];
 });}
 public function checkpoint():array{return $this->tx(function(array &$s){
  if($s['stop'])return ['result'=>'EMERGENCY_HOLD'];
  $keys=['members','orders','deliveries','inbox','threads','clock','published','updates','operator_nonces'];$copy=[];foreach($keys as $k)$copy[$k]=$s[$k]??[];
  $s['runtime_checkpoint']=['body'=>$copy,'sha'=>hash('sha256',json_encode($copy,JSON_THROW_ON_ERROR)),'at'=>gmdate(DATE_ATOM)];
  return ['result'=>'CHECKPOINT_SAVED'];
 });}
 public function rollbackRuntime():array{return $this->tx(function(array &$s){
  $p=$s['runtime_checkpoint']??null;if(!is_array($p)||!is_array($p['body']??null)||!hash_equals((string)($p['sha']??''),hash('sha256',json_encode($p['body'],JSON_THROW_ON_ERROR))))return ['result'=>'CHECKPOINT_UNAVAILABLE'];
  foreach($p['body'] as $k=>$v)$s[$k]=$v;
  $this->cancelMock($s,'ROLLBACK_NO_REPLAY');$s['links']=[];$s['stop']=true;$s['generation']=($s['generation']??1)+1;
  return ['result'=>'ROLLBACK_HOLD'];
 });}
 public function resetRuntime():array{return $this->tx(function(array &$s){
  if(!$s['stop'])return ['result'=>'STOP_REQUIRED'];$this->cancelMock($s,'RESET_NO_REPLAY');
  foreach(['members','updates','orders','links','deliveries','threads','published','inbox','operator_nonces'] as $k)$s[$k]=[];
  unset($s['runtime_checkpoint']);$s['clock']=1700000000;$s['generation']=($s['generation']??1)+1;$s['stop']=false;
  return ['result'=>'NEW_FIXTURE_GENERATION'];
 });}
 public function tickRuntime():array{
  $s=$this->state();if($s['stop'])return ['result'=>'EMERGENCY_HOLD'];
  $expired=$this->advance(0);$sent=0;
  foreach($s['members'] as $uid=>$m){if($m['daily']&&$m['status']==='ACTIVE'&&!$m['paid']){$r=$this->daily((int)$uid);if($r['result']==='EPISODE_SENT_SIMULATED')$sent++;}}
  return ['result'=>'SCHEDULER_TICK_SIMULATED','sent'=>$sent]+$expired;
 }
 public function state():array{return $this->tx(fn(array &$s)=>$s);}
 public function fixture(int $uid,string $status='ACTIVE',?int $last=0,array $claimed=[],bool $paid=false,bool $marketing=false):void{
  $id=$this->uid($uid);if(!in_array($status,['ACTIVE','PENDING','BLOCKED'],true)||($last!==null&&($last<0||$last>365)))throw new \InvalidArgumentException('FIXTURE');
  $this->tx(function(array &$s)use($id,$status,$last,$claimed,$paid,$marketing){if(isset($s['members'][$id]))throw new \RuntimeException('EXISTS');$s['members'][$id]=['status'=>$status,'last'=>$last,'claimed'=>$claimed,'paid'=>$paid,'daily'=>false,'marketing'=>$marketing,'next'=>$s['clock'],'support'=>0,'membership'=>$status==='ACTIVE'];});
 }
 private function emit(array &$s,string $id,string $kind,array $body=[]):array{
  $this->uid((int)$id);if($s['stop'])return ['result'=>'EMERGENCY_HOLD'];
  $e=['id'=>++$s['seq'],'uid'=>$id,'kind'=>$kind,'body'=>$body,'at'=>$s['clock'],'transport'=>'SIMULATED'];$s['events'][]=$e;
  $this->queueMock($s,$e['id'],(int)$id,$kind,$body);
  return ['result'=>$kind,'event'=>$e['id']]+$body;
 }
 private function activeOrder(array $s,string $uid):?string{foreach($s['orders'] as $id=>$o)if($o['uid']===$uid&&in_array($o['status'],['PENDING_PAYMENT','PENDING_VERIFICATION'],true))return $id;return null;}
 private function issue(array &$s,string $uid):array{
  if(!$s['members'][$uid]['paid'])return $this->emit($s,$uid,'ACCESS_DENIED');
  $token=bin2hex(random_bytes(32));$s['links'][hash('sha256',$token)]=['uid'=>$uid,'expires'=>$s['clock']+30*86400,'kind'=>'SYNTHETIC'];
  // Test-only bearer returned to fixture caller; never persisted as plaintext or logged.
  $r=$this->emit($s,$uid,'ACCESS_LINK',['episodes'=>365]);return $r+['token'=>$token];
 }
 private function claim(array &$s,string $uid,int $ep,bool $daily=false,bool $uncertain=false):array{
  $m=&$s['members'][$uid];if($s['stop']||$m['status']!=='ACTIVE'||$m['paid']||!$m['membership']||($daily&&!$m['daily']))return ['result'=>'HOLD'];
  $key=$uid.':'.$ep;if($ep<1||$ep>365||in_array($ep,$m['claimed'],true)||isset($s['deliveries'][$key]))return ['result'=>'DUPLICATE_OR_INVALID'];
  if($uncertain){$s['deliveries'][$key]=['uid'=>$uid,'episode'=>$ep,'state'=>'UNCERTAIN','expires'=>null,'parts'=>0];return ['result'=>'UNCERTAIN_NO_RETRY'];}
  $row=$this->catalog[$ep];$parts=count($row['parts']);$this->emit($s,$uid,'EPISODE_PHOTO',['episode'=>$ep,'media_sha256'=>$row['media_sha256'],'daily'=>$daily]);foreach($row['parts'] as $part){foreach(mb_str_split($part,3500) as $chunk)$this->emit($s,$uid,'EPISODE_TEXT',['episode'=>$ep,'text'=>$chunk,'daily'=>$daily]);}
  $s['deliveries'][$key]=['uid'=>$uid,'episode'=>$ep,'state'=>'SENT','expires'=>$s['clock']+86400,'parts'=>$parts];$m['claimed'][]=$ep;
  if($m['last']!==null){while(in_array($m['last']+1,$m['claimed'],true))$m['last']++;}$m['next']=$s['clock']+86400;
  return ['result'=>'EPISODE_SENT_SIMULATED','episode'=>$ep,'parts'=>$parts];
 }
 public function ingest(array $u):array{
  $n=$u['update_id']??null;$cb=$u['callback_query']??null;$m=$cb['message']??$u['message']??null;$from=$cb['from']??$m['from']??null;$chat=$m['chat']??null;
  if(!is_int($n)||$n<0||!is_int($from['id']??null)||($from['is_bot']??null)!==false||!is_array($chat))return ['result'=>'IGNORED'];
  try{$uid=$this->uid($from['id']);}catch(\InvalidArgumentException){return ['result'=>'SYNTHETIC_ONLY'];}
  $type=$chat['type']??'';$text=trim((string)($m['text']??''));$cmd=strtoupper($text);$action=$cb['data']??'';
  return $this->tx(function(array &$s)use($n,$uid,$type,$chat,$m,$cmd,$action,$text){
   if(isset($s['updates'][$n]))return ['result'=>'DUPLICATE_UPDATE'];$s['updates'][$n]=true;
   if($s['stop'])return ['result'=>'EMERGENCY_HOLD'];
   if(in_array($type,['group','supergroup'],true)){
    if(($chat['id']??null)!==-990000000000001||!isset($s['members'][$uid])||$cmd!=='MAU')return ['result'=>'IGNORED'];
    $thread=$m['message_thread_id']??null;$ep=$s['threads'][(string)$thread]??null;
    return is_int($ep)?$this->claim($s,$uid,$ep):['result'=>'THREAD_UNKNOWN'];
   }
   if($type!=='private'||($chat['id']??null)!==(int)$uid)return ['result'=>'IGNORED'];
   if(!isset($s['members'][$uid])){
    if(!preg_match('~^/START(?:@[A-Z0-9_]+)?(?: [A-Z0-9_-]{1,64})?$~D',$cmd))return ['result'=>'UNKNOWN_HOLD'];
    $s['members'][$uid]=['status'=>'PENDING','last'=>0,'claimed'=>[],'paid'=>false,'daily'=>false,'marketing'=>false,'next'=>$s['clock'],'support'=>0,'membership'=>false];
   }
   $r=&$s['members'][$uid];if($r['status']==='BLOCKED')return ['result'=>'BLOCKED'];
   if($cmd==='SETUJU MATERI HARIAN'){if($r['status']!=='ACTIVE'||$r['paid'])return ['result'=>'HOLD'];$r['daily']=true;return $this->emit($s,$uid,'DAILY_OPT_IN');}
   if(in_array($cmd,['STOP MATERI','/STOPMATERI','/STOP'],true)){$r['daily']=false;foreach($s['mock_outbox']??[] as $qid=>$row)if((string)$row['uid']===$uid&&$row['daily']&&in_array($row['status'],['QUEUED','RETRY'],true)){$s['mock_outbox'][$qid]['status']='HOLD';$s['mock_outbox'][$qid]['result']='OPT_OUT_NO_REPLAY';}return $this->emit($s,$uid,'DAILY_OPT_OUT');}
   if($cmd==='/SUBSCRIBE'){$r['marketing']=true;return $this->emit($s,$uid,'MARKETING_OPT_IN');}
   if($action==='broadcast:unsubscribe'){$r['marketing']=false;$this->holdRecipient($s,$uid,['BROADCAST','FOLLOWUP'],'MARKETING_OPT_OUT');return $this->emit($s,$uid,'MARKETING_OPT_OUT');}
   if(preg_match('~^/?AKSES(?:@[A-Z0-9_]+)?$~D',$cmd))return $this->issue($s,$uid);
   if($action==='onboarding:check'||str_starts_with($cmd,'/START')){if($r['membership'])$r['status']='ACTIVE';return $this->emit($s,$uid,$r['membership']?'ONBOARDING_ACTIVE':'MEMBERSHIP_REQUIRED');}
   if($action==='checkout:create'||preg_match('~^(?:BELI|/BELI(?:@[A-Z0-9_]+)?)(?: ([A-Z0-9_-]{1,40}))?$~D',$cmd,$p)){
    if($r['paid'])return $this->emit($s,$uid,'ALREADY_PAID_NO_REBILL');
    if($r['status']!=='ACTIVE')return $this->emit($s,$uid,'MEMBERSHIP_REQUIRED');
    $existing=$this->activeOrder($s,$uid);if($existing)return $this->emit($s,$uid,'CHECKOUT_EXISTING',['order'=>$existing]);
    $coupon=$p[1]??null;if($coupon!==null&&$coupon!=='FIXTURE10')return $this->emit($s,$uid,'COUPON_INVALID');
    $id=bin2hex(random_bytes(16));$s['orders'][$id]=['uid'=>$uid,'amount'=>$coupon?90000:100000,'status'=>'PENDING_PAYMENT','expires'=>$s['clock']+86400,'proof_revision'=>0,'proof'=>'NONE','followups'=>0,'last_followup'=>null,'mode'=>'SIMULATION'];
    return $this->emit($s,$uid,'CHECKOUT_CREATED',['order'=>$id,'amount'=>$s['orders'][$id]['amount'],'qris'=>'MOCK_ONLY']);
   }
   if(preg_match('~^payment-proof:upload:([a-f0-9]{32})$~D',$action,$p))return $this->emit($s,$uid,isset($s['orders'][$p[1]])&&$s['orders'][$p[1]]['uid']===$uid&&$this->activeOrder($s,$uid)===$p[1]?'PROOF_UPLOAD_READY':'PROOF_DENIED');
   if(isset($m['photo'])||isset($m['document'])){
    $id=$this->activeOrder($s,$uid);if(!$id||$s['orders'][$id]['expires']<=$s['clock'])return $this->emit($s,$uid,'PROOF_DENIED');
    if(!isset($m['photo'])&&!in_array($m['document']['mime_type']??'',['image/jpeg','image/png','application/pdf'],true))return $this->emit($s,$uid,'PROOF_DENIED');
    $o=&$s['orders'][$id];$o['proof_revision']++;$o['proof']='PENDING';$o['status']='PENDING_VERIFICATION';return $this->emit($s,$uid,'PROOF_RECORDED',['order'=>$id,'revision'=>$o['proof_revision']]);
   }
   if($text!==''){$r['support']++;return $this->emit($s,$uid,'SUPPORT_REVIEW');}return ['result'=>'IGNORED'];
  });
 }
 public function membership(int $uid,bool $joined):void{$id=$this->uid($uid);$this->tx(function(array &$s)use($id,$joined){if(!isset($s['members'][$id])||$s['members'][$id]['status']==='BLOCKED')return;$s['members'][$id]['membership']=$joined;$s['members'][$id]['status']=$joined?'ACTIVE':'PENDING';});}
 public function thread(int $thread,int $episode):void{if($thread<1||$episode<1||$episode>365)throw new \InvalidArgumentException('THREAD');$this->tx(function(array &$s)use($thread,$episode){if(isset($s['threads'][$thread])&&$s['threads'][$thread]!==$episode)throw new \RuntimeException('THREAD_CONFLICT');$s['threads'][$thread]=$episode;});}
 private function settle(array &$s,string $id,string $source):array{
  $o=&$s['orders'][$id];if($o['status']==='PAID')return ['result'=>'ALREADY_SETTLED'];
  if(!in_array($o['status'],['PENDING_PAYMENT','PENDING_VERIFICATION'],true)||$o['expires']<=$s['clock']||$s['stop'])return ['result'=>'SETTLEMENT_DENIED'];
  $o['status']='PAID';$o['settlement']=$source;$uid=$o['uid'];$s['members'][$uid]['paid']=true;$s['members'][$uid]['daily']=false;$this->holdRecipient($s,$uid,['EPISODE_PHOTO','EPISODE_TEXT','FOLLOWUP'],'PAID_NO_FREE_SEND');
  return $this->issue($s,$uid);
 }
 public function reviewProof(string $id,int $revision,bool $approve):array{return $this->tx(function(array &$s)use($id,$revision,$approve){
  if(!isset($s['orders'][$id]))return ['result'=>'NOT_FOUND'];$o=&$s['orders'][$id];
  if($o['status']!=='PENDING_VERIFICATION'||$o['proof_revision']!==$revision||$o['proof']!=='PENDING'||$o['expires']<=$s['clock']||$s['stop'])return ['result'=>'REVIEW_DENIED'];
  $o['proof']=$approve?'APPROVED':'REJECTED';if($approve)return $this->settle($s,$id,'SYNTHETIC_MANUAL');$o['status']='PENDING_PAYMENT';return $this->emit($s,$o['uid'],'PROOF_REJECTED');
 });}
 public function mockQris(string $id,int $amount,string $status,string $signature):array{
  if(!hash_equals(hash_hmac('sha256',$id.'|'.$amount.'|'.$status,$this->signing),$signature))return ['result'=>'SIGNATURE_DENIED'];
  return $this->tx(function(array &$s)use($id,$amount,$status){if(!isset($s['orders'][$id])||$s['orders'][$id]['amount']!==$amount||$status!=='PAID')return ['result'=>'QRIS_DENIED'];return $this->settle($s,$id,'SYNTHETIC_QRIS');});
 }
 public function library(string $token):array{return $this->tx(function(array &$s)use($token){
  if(!preg_match('/^[a-f0-9]{64}$/D',$token))return [];$l=$s['links'][hash('sha256',$token)]??null;
  return !$s['stop']&&$l&&$l['expires']>$s['clock']&&($s['members'][$l['uid']]['paid']??false)&&($s['members'][$l['uid']]['status']??'BLOCKED')!=='BLOCKED'?array_values($this->catalog):[];
 });}
 public function daily(int $uid,bool $uncertain=false):array{$id=$this->uid($uid);return $this->tx(function(array &$s)use($id,$uncertain){
  $m=$s['members'][$id]??null;if(!$m||$m['last']===null||$m['last']>=365||$m['next']>$s['clock']||($m['claimed']&&max($m['claimed'])>$m['last']))return ['result'=>'PROGRESS_OR_SCHEDULE_HOLD'];return $this->claim($s,$id,$m['last']+1,true,$uncertain);
 });}
 public function advance(int $seconds):array{if($seconds<0||$seconds>31*86400)throw new \InvalidArgumentException('CLOCK');return $this->tx(function(array &$s)use($seconds){
  $s['clock']+=$seconds;$deleted=0;$expired=0;if($s['stop'])return ['deleted'=>0,'expired'=>0];
  foreach($s['deliveries'] as &$d)if($d['state']==='SENT'&&$d['expires']<=$s['clock']){$d['state']='DELETED';$deleted++;}unset($d);
  foreach($s['orders'] as &$o)if(in_array($o['status'],['PENDING_PAYMENT','PENDING_VERIFICATION'],true)&&$o['expires']<=$s['clock']){$o['status']='EXPIRED';$expired++;$this->emit($s,$o['uid'],'ORDER_EXPIRED');}unset($o);
  return ['deleted'=>$deleted,'expired'=>$expired];
 });}
 public function followup(string $id):array{return $this->tx(function(array &$s)use($id){$o=&$s['orders'][$id];if(!isset($o)||$s['stop']||$o['status']!=='PENDING_PAYMENT'||$o['expires']<=$s['clock']||$o['followups']>=3||($o['last_followup']!==null&&$s['clock']-$o['last_followup']<3600)||$s['members'][$o['uid']]['status']!=='ACTIVE'||!$s['members'][$o['uid']]['marketing']||$s['members'][$o['uid']]['paid'])return ['result'=>'FOLLOWUP_HOLD'];$o['followups']++;$o['last_followup']=$s['clock'];return $this->emit($s,$o['uid'],'FOLLOWUP');});}
 public function broadcast(string $campaign):int{return $this->tx(function(array &$s)use($campaign){if($s['stop'])return 0;$n=0;foreach($s['members'] as $id=>$m){$key='bc:'.$campaign.':'.$id;if($m['status']!=='ACTIVE'||!$m['marketing']||isset($s['published'][$key]))continue;$s['published'][$key]=true;$this->emit($s,(string)$id,'BROADCAST');$n++;}return $n;});}
 public function publish(int $ep):bool{return $this->tx(function(array &$s)use($ep){if($s['stop']||!isset($this->catalog[$ep])||isset($s['published']['ep:'.$ep]))return false;$s['published']['ep:'.$ep]=true;return true;});}
 public function operator(string $action,int $uid,string $text='',string $nonce=''):array{
  $id=$this->uid($uid);return $this->tx(function(array &$s)use($action,$id,$text,$nonce){
   if($s['stop'])return ['result'=>'EMERGENCY_HOLD'];
   if(!isset($s['members'][$id]))return ['result'=>'UNKNOWN'];
   if(!preg_match('/^[a-f0-9]{32}$/D',$nonce))return ['result'=>'INVALID_ACTION'];
   if(isset($s['operator_nonces'][$nonce]))return ['result'=>'DUPLICATE_ACTION'];
   $s['operator_nonces'][$nonce]=true;
   $m=&$s['members'][$id];$s['inbox']??=[];$s['inbox'][$id]??=['state'=>'OPEN','messages'=>[]];$in=&$s['inbox'][$id];
   if($action==='receive'||$action==='reply'){
    if($m['status']==='BLOCKED'||trim($text)===''||mb_strlen($text)>500||count($in['messages'])>=80)return ['result'=>'MESSAGE_HOLD'];
    $in['messages'][]=['side'=>$action==='receive'?'MEMBER':'ADMIN','text'=>$text,'at'=>$s['clock']];$in['state']='OPEN';
    return $action==='reply'?$this->emit($s,$id,'CS_REPLY',['text'=>$text]):['result'=>'INBOX_RECEIVED'];
   }
   if($action==='close'){$in['state']='RESOLVED';return ['result'=>'INBOX_RESOLVED'];}
   if($action==='block'){$m['status']='BLOCKED';$m['daily']=false;$m['marketing']=false;$this->holdRecipient($s,$id,[],'BLOCKED_NO_REPLAY');foreach($s['links'] as $h=>$l)if($l['uid']===$id)unset($s['links'][$h]);return ['result'=>'MEMBER_BLOCKED'];}
   if($action==='unblock'){if($m['status']!=='BLOCKED')return ['result'=>'NOT_BLOCKED'];$m['status']='PENDING';$m['membership']=false;return ['result'=>'MEMBER_PENDING_RECHECK'];}
   return ['result'=>'INVALID_ACTION'];
  });
 }
 public function stop():void{$this->tx(function(array &$s){$this->cancelMock($s,'EMERGENCY_NO_REPLAY');$s['stop']=true;});}
}
