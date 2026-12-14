<?php
declare(strict_types=1);
namespace App\Support\Business;
use PDO;
final class SenderFenceRehearsal{
 private PDO $db;
 public function __construct(string $path){
  if(PHP_SAPI!=='cli'||!preg_match('~^/tmp/bp-fence-[a-f0-9]{24}/fence\.sqlite$~D',$path)||is_link($path)||!CutoverRehearsal::liveLocked())throw new \RuntimeException('REHEARSAL_ONLY');
  $this->db=new PDO('sqlite:'.$path,null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);chmod($path,0600);$this->db->exec('PRAGMA busy_timeout=3000; CREATE TABLE IF NOT EXISTS fence(id INTEGER PRIMARY KEY CHECK(id=1),owner TEXT NOT NULL,epoch INTEGER NOT NULL,phase TEXT NOT NULL,uncertain INTEGER NOT NULL); INSERT OR IGNORE INTO fence VALUES(1,"ORIGINAL",1,"ACTIVE",0); CREATE TABLE IF NOT EXISTS permits(id TEXT PRIMARY KEY,owner TEXT NOT NULL,epoch INTEGER NOT NULL,state TEXT NOT NULL);');
 }
 private function tx(callable $fn):mixed{$this->db->exec('BEGIN IMMEDIATE');try{$r=$fn();$this->db->exec('COMMIT');return $r;}catch(\Throwable $e){$this->db->exec('ROLLBACK');throw $e;}}
 public function state():array{$r=$this->db->query('SELECT owner,epoch,phase,uncertain FROM fence WHERE id=1')->fetch(PDO::FETCH_ASSOC);$r['inflight']=(int)$this->db->query("SELECT COUNT(*) FROM permits WHERE state='IN_FLIGHT'")->fetchColumn();return $r;}
 public function permit(string $owner,int $epoch,string $job):bool{return $this->tx(function()use($owner,$epoch,$job){$s=$this->state();if(!in_array($owner,['ORIGINAL','V3'],true)||$s['owner']!==$owner||(int)$s['epoch']!==$epoch||$s['phase']!=='ACTIVE'||$s['uncertain']||!preg_match('/^[a-zA-Z0-9_-]{1,80}$/D',$job))return false;$q=$this->db->prepare("INSERT OR IGNORE INTO permits VALUES(?,?,?,'IN_FLIGHT')");$q->execute([$job,$owner,$epoch]);return $q->rowCount()===1;});}
 public function complete(string $owner,int $epoch,string $job,string $result):bool{return $this->tx(function()use($owner,$epoch,$job,$result){
  if(!in_array($result,['ACK','DEFINITE_REJECT','AMBIGUOUS'],true))return false;
  $q=$this->db->prepare("UPDATE permits SET state=? WHERE id=? AND owner=? AND epoch=? AND state='IN_FLIGHT'");$q->execute([$result,$job,$owner,$epoch]);if($q->rowCount()!==1)return false;if($result==='AMBIGUOUS')$this->db->exec("UPDATE fence SET uncertain=1,phase='HOLD' WHERE id=1");return true;
 });}
 public function drain(string $owner,int $epoch):bool{return $this->tx(function()use($owner,$epoch){$s=$this->state();if($s['owner']!==$owner||(int)$s['epoch']!==$epoch||$s['phase']!=='ACTIVE')return false;$this->db->exec("UPDATE fence SET phase='DRAINING' WHERE id=1");return true;});}
 public function handover(string $from,string $to,int $epoch,array $proof):bool{return $this->tx(function()use($from,$to,$epoch,$proof){
  $s=$this->state();if(!in_array($from,['ORIGINAL','V3'],true)||!in_array($to,['ORIGINAL','V3'],true)||$from===$to||$s['owner']!==$from||(int)$s['epoch']!==$epoch||$s['phase']!=='DRAINING'||$s['inflight']!==0||$s['uncertain'])return false;
  foreach(['sender_stopped','all_egress_fenced','queues_reconciled','webhook_owner_verified','backup_verified','access_parity','operator_approved'] as $k)if(($proof[$k]??false)!==true)return false;
  $q=$this->db->prepare("UPDATE fence SET owner=?,epoch=epoch+1,phase='ACTIVE' WHERE id=1");$q->execute([$to]);return true;
 });}
 public function emergency():void{$this->tx(fn()=>$this->db->exec("UPDATE fence SET phase='HOLD' WHERE id=1"));}
}
