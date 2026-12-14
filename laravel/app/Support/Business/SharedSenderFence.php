<?php
declare(strict_types=1);
namespace App\Support\Business;
use PDO;
final class SharedSenderFence{
 private PDO $db;
 private bool $fixture;
 public function __construct(string $path){
  $networkFixture=PHP_SAPI==='cli'&&getenv('BP_NETWORK_FIXTURE_ONLY')==='1'&&preg_match('~^/tmp/bp-netstage-[a-f0-9]{24}/fence\.sqlite$~D',$path)===1;
  if($networkFixture){if(getenv('APP_KEY')!==false||getenv('DB_PASSWORD')!==false||getenv('SUPABASE_SERVICE_ROLE_KEY')!==false)throw new \RuntimeException('FIXTURE_ENV_DENIED');}else MockTransport::guard();
  $this->fixture=$networkFixture||PHP_SAPI==='cli'&&preg_match('~^/pilot-private/cross-system-fence/test-[a-f0-9]{24}/fence\.sqlite$~D',$path)===1;
  if(!$this->fixture&&$path!=='/pilot-private/cross-system-fence/state.sqlite')throw new \RuntimeException('FENCE_SCOPE_DENIED');
  if(is_link($path)||is_link(dirname($path)))throw new \RuntimeException('FENCE_PATH_DENIED');
  $this->db=new PDO('sqlite:'.$path,null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);chmod($path,0600);
  $this->db->exec("PRAGMA busy_timeout=5000; CREATE TABLE IF NOT EXISTS fence(id INTEGER PRIMARY KEY CHECK(id=1),owner TEXT NOT NULL,epoch INTEGER NOT NULL,phase TEXT NOT NULL,uncertain INTEGER NOT NULL); CREATE TABLE IF NOT EXISTS permits(job TEXT PRIMARY KEY,owner TEXT NOT NULL,epoch INTEGER NOT NULL,operation TEXT NOT NULL,state TEXT NOT NULL); CREATE TABLE IF NOT EXISTS nonces(actor TEXT NOT NULL,nonce TEXT NOT NULL,PRIMARY KEY(actor,nonce)); CREATE TABLE IF NOT EXISTS audit(seq INTEGER PRIMARY KEY AUTOINCREMENT,actor TEXT NOT NULL,action TEXT NOT NULL,result TEXT NOT NULL,at INTEGER NOT NULL);");
  $this->db->exec($this->fixture?"INSERT OR IGNORE INTO fence VALUES(1,'ORIGINAL',1,'ACTIVE',0)":"INSERT OR IGNORE INTO fence VALUES(1,'NONE',0,'HOLD',0)");
  if(!$this->fixture&&($this->state()['phase']!=='HOLD'||$this->state()['owner']!=='NONE'))throw new \RuntimeException('CANONICAL_FENCE_NOT_LOCKED');
 }
 public function state():array{
  $s=$this->db->query('SELECT owner,epoch,phase,uncertain FROM fence WHERE id=1')->fetch(PDO::FETCH_ASSOC);
  $s['epoch']=(int)$s['epoch'];$s['uncertain']=(int)$s['uncertain'];
  $s['inflight']=(int)$this->db->query("SELECT COUNT(*) FROM permits WHERE state='IN_FLIGHT'")->fetchColumn();$s['audit_count']=(int)$this->db->query('SELECT COUNT(*) FROM audit')->fetchColumn();return $s;
 }
 public static function actorKey(string $master,string $actor):string{return hash_hmac('sha256','BP_SHARED_FENCE_STAGING_V1|'.$actor,$master);}
 public function rpc(string $body,string $sig,string $master,int $now):array{
  $response=fn($result)=>['mode'=>'STAGING_ONLY','result'=>$result,'actual_sent'=>0,'actual_payments'=>0];
  if(!$this->fixture||strlen($master)<32||strlen($body)>4096||!preg_match('/^[a-f0-9]{64}$/D',$sig))return $response('FENCE_LOCKED');
  try{$v=json_decode($body,true,12,JSON_THROW_ON_ERROR);}catch(\Throwable){return $response('AUTH_DENIED');}
  if(!is_array($v)||($v['mode']??null)!=='STAGING_ONLY'||!in_array($v['actor']??null,['ORIGINAL','V3','CONTROL'],true)||!is_int($v['ts']??null)||abs($now-$v['ts'])>120||!is_string($v['nonce']??null)||!preg_match('/^[a-f0-9]{32}$/D',$v['nonce'])||!is_string($v['action']??null)||!hash_equals(hash_hmac('sha256',$body,self::actorKey($master,$v['actor'])),$sig))return $response('AUTH_DENIED');
  $this->db->exec('BEGIN IMMEDIATE');
  try{
   if((int)$this->db->query('SELECT COUNT(*) FROM nonces')->fetchColumn()>=5000){$this->db->exec('COMMIT');return $response('CAP_HOLD');}
   $q=$this->db->prepare('INSERT OR IGNORE INTO nonces VALUES(?,?)');$q->execute([$v['actor'],$v['nonce']]);
   if($q->rowCount()!==1){$this->db->exec('COMMIT');return $response('REPLAY_DENIED');}
   $result=$this->apply($v);
   $q=$this->db->prepare('INSERT INTO audit(actor,action,result,at) VALUES(?,?,?,?)');$q->execute([$v['actor'],in_array($v['action'],['permit','complete','drain','transfer','emergency','inspect'],true)?$v['action']:'invalid',$result,$now]);
   $this->db->exec('COMMIT');return $response($result)+['state'=>$this->state()];
  }catch(\Throwable $e){$this->db->exec('ROLLBACK');throw $e;}
 }
 private function apply(array $v):string{
  $s=$this->state();$a=$v['actor'];$act=$v['action'];$ep=$v['epoch']??null;$job=$v['job']??null;$op=$v['operation']??null;
  if($act==='inspect')return 'INSPECTED';
  if(in_array($act,['permit','complete'],true)){
   if(!in_array($a,['ORIGINAL','V3'],true)||!is_int($ep)||!is_string($job)||!preg_match('/^fixture-[a-zA-Z0-9_-]{1,64}$/D',$job)||!in_array($op,['TELEGRAM_SEND_MESSAGE','TELEGRAM_SEND_PHOTO','TELEGRAM_DELETE','TELEGRAM_READ','TELEGRAM_CALLBACK','QRIS_CREATE','QRIS_SETTLE'],true))return 'SCOPE_DENIED';
   if($act==='permit'){
    if($s['owner']!==$a||$s['epoch']!==$ep||$s['phase']!=='ACTIVE'||$s['uncertain'])return 'FENCE_DENIED';
    $q=$this->db->prepare("INSERT OR IGNORE INTO permits VALUES(?,?,?,?,'IN_FLIGHT')");$q->execute([$job,$a,$ep,$op]);return $q->rowCount()===1?'PERMITTED_MOCK':'DUPLICATE_JOB';
   }
   $out=$v['outcome']??null;if(!in_array($out,['ACK','DEFINITE_REJECT','AMBIGUOUS'],true))return 'OUTCOME_DENIED';
   $q=$this->db->prepare("UPDATE permits SET state=? WHERE job=? AND owner=? AND epoch=? AND operation=? AND state='IN_FLIGHT'");$q->execute([$out,$job,$a,$ep,$op]);
   if($q->rowCount()!==1)return 'COMPLETION_DENIED';
   if($out==='AMBIGUOUS')$this->db->exec("UPDATE fence SET uncertain=1,phase='HOLD' WHERE id=1");return 'COMPLETED_MOCK';
  }
  if($a!=='CONTROL')return 'CONTROL_DENIED';
  if($act==='emergency'){$this->db->exec("UPDATE fence SET phase='HOLD' WHERE id=1");return 'HOLD';}
  if($act==='drain'){
   if($s['phase']!=='ACTIVE'||$ep!==$s['epoch']||($v['from']??null)!==$s['owner'])return 'FENCE_DENIED';
   $this->db->exec("UPDATE fence SET phase='DRAINING' WHERE id=1");return 'DRAINING';
  }
  if($act==='transfer'){
   $to=$v['to']??null;
   if($s['phase']!=='DRAINING'||$s['inflight']!==0||$s['uncertain']||$ep!==$s['epoch']||($v['from']??null)!==$s['owner']||!in_array($to,['ORIGINAL','V3'],true)||$to===$s['owner'])return 'FENCE_DENIED';
   foreach(['sender_stopped','all_egress_fenced','queues_reconciled','webhook_owner_verified','backup_verified','access_parity','operator_approved'] as $k)if(($v['proof'][$k]??false)!==true)return 'PROOF_HOLD';
   $q=$this->db->prepare("UPDATE fence SET owner=?,epoch=epoch+1,phase='ACTIVE' WHERE id=1");$q->execute([$to]);return 'TRANSFERRED_MOCK';
  }
  return 'ACTION_DENIED';
 }
}
