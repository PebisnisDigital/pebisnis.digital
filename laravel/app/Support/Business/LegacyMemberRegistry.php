<?php
declare(strict_types=1);
namespace App\Support\Business;
use Illuminate\Support\Facades\Crypt;
final class LegacyMemberRegistry{
 // Encrypted, private, single-generation HOLD registry. Not bp_member or active entitlements.
 public function __construct(private string $dir){}
 private function locked(callable $fn):mixed{
  if(!is_dir($this->dir)&&!mkdir($this->dir,0700,true)&&!is_dir($this->dir))throw new \RuntimeException('Registry directory unavailable.');
  if(is_link($this->dir))throw new \RuntimeException('Registry directory refused.');
  $fp=fopen($this->dir.'/lock','c');if(!$fp||!flock($fp,LOCK_EX))throw new \RuntimeException('Registry lock unavailable.');
  try{return $fn();}finally{flock($fp,LOCK_UN);fclose($fp);}
 }
 private function load():?array{
  $p=$this->dir.'/registry.enc';if(!is_file($p))return null;
  return json_decode(Crypt::decryptString(file_get_contents($p)),true,32,JSON_THROW_ON_ERROR);
 }
 private function save(array $s):void{
  $body=Crypt::encryptString(json_encode($s,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE));$tmp=$this->dir.'/registry.tmp';$p=$this->dir.'/registry.enc';
  if(file_put_contents($tmp,$body,LOCK_EX)!==strlen($body)||!chmod($tmp,0600)||!rename($tmp,$p)){@unlink($tmp);throw new \RuntimeException('Registry persistence failed.');}
 }
 private function info(?array $s):array{return $s?['state'=>$s['state'],'digest'=>$s['digest'],'snapshot_at'=>$s['snapshot_at'],'counts'=>$s['counts']]:['state'=>'EMPTY','digest'=>null,'snapshot_at'=>null,'counts'=>[]];}
 public function status():array{return $this->locked(fn()=>$this->info($this->load()));}
 public function stage(array $snapshot):array{return $this->locked(function()use($snapshot){
  $digest=hash('sha256',json_encode($snapshot,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE));$old=$this->load();
  if($old&&$old['state']!=='ROLLED_BACK'){
   if($old['digest']===$digest)return $this->info($old);
   throw new \InvalidArgumentException('Snapshot berbeda. Rollback registry lama terlebih dahulu.');
  }
  $s=['state'=>'STAGED','digest'=>$digest,'snapshot_at'=>$snapshot['snapshot_at'],'counts'=>$snapshot['counts'],'snapshot'=>$snapshot];$this->save($s);return $this->info($s);
 });}
 public function confirm(string $digest):array{return $this->locked(function()use($digest){
  $s=$this->load();if(!$s||!hash_equals($s['digest'],$digest)||!in_array($s['state'],['STAGED','CONFIRMED_HOLD'],true))throw new \InvalidArgumentException('Preview sudah berubah.');
  $s['state']='CONFIRMED_HOLD';$this->save($s);return $this->info($s);
 });}
 public function rollback(string $digest):array{return $this->locked(function()use($digest){
  $s=$this->load();if(!$s||!hash_equals($s['digest'],$digest)||!in_array($s['state'],['STAGED','CONFIRMED_HOLD','ROLLED_BACK'],true))throw new \InvalidArgumentException('Registry tidak cocok.');
  // Replace encrypted registry with a tombstone; no production member or entitlement ever written.
  unset($s['snapshot']);$s['state']='ROLLED_BACK';$this->save($s);return $this->info($s);
 });}
 // Read-only admin projection: never return orders, proofs, tokens or raw snapshot.
 public function adminPage(int $page):array{return $this->locked(function()use($page){
  $s=$this->load();$state=$s['state']??'EMPTY';$rows=[];$total=0;
  if($s&&in_array($state,['STAGED','CONFIRMED_HOLD'],true)){
   $members=$s['snapshot']['members'];$total=count($members);$pages=max(1,(int)ceil($total/30));$page=max(1,min($page,$pages));
   foreach(array_slice($members,($page-1)*30,30,true) as $m)$rows[]=array_intersect_key($m,array_flip(['telegram_user_id','status','payment','marketing_evidence','daily_consent','last_contiguous_claim']));
  }
  $pages=max(1,(int)ceil($total/30));return ['rows'=>$rows,'total'=>$total,'page'=>max(1,min($page,$pages)),'pages'=>$pages,'state'=>$state];
 });}
 public function previewMember(string $uid):?array{return $this->locked(function()use($uid){
  $s=$this->load();if(!$s||!in_array($s['state'],['STAGED','CONFIRMED_HOLD'],true))return null;
  $r=$s['snapshot']['members'][$uid]??null;if(!$r)return null;
  return array_intersect_key($r,array_flip(['telegram_user_id','source_status','contact_status','onboarding_status','status','payment','marketing_evidence','daily_consent','claimed_episodes','last_contiguous_claim','unmapped_claims']))+['orders'=>count($r['orders']),'claims'=>count($r['claims'])];
 });}
 public function shadowRuntime(?string $uid=null,string $action='chat',?int $episode=null,bool $archive=false):array{return $this->locked(function()use($uid,$action,$episode,$archive){
  $s=$this->load();if(!$s||!in_array($s['state'],['STAGED','CONFIRMED_HOLD'],true))return ['available'=>false,'live_locked'=>true];
  $fresh=OperationalClearance::env('BP_SHADOW_EVIDENCE');if(getenv('BP_CLEARANCE19_CANDIDATE')!==false){[$fresh,$delta]=$this->clearanceEvidence();$fresh['delta']=$delta['claims']??[];}$r=LegacyRuntimeBridge::build($s['snapshot'],$fresh,MigrationControl::evidence());
  $effective=$r['snapshot'];$p=$uid===null?null:($r['plans'][$uid]??null);unset($r['plans'],$r['snapshot']);
  $r['archive_verified']=false;
  if($r['verified']){
   $digest=hash('sha256',json_encode($effective,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE));$dir=$this->dir.'/backups';$path=$dir.'/'.$digest.'.shadow.enc';$receipt=$dir.'/'.$digest.'.shadow-receipt.enc';
   try{
    if($archive){
     if(!is_dir($dir)||is_link($dir)||is_link($path)||is_link($receipt))throw new \RuntimeException('SHADOW_PATH');
     if(!is_file($path)){$raw=Crypt::encryptString(json_encode(['digest'=>$digest,'snapshot'=>$effective],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE));$tmp=$path.'.tmp';if(is_link($tmp)||file_put_contents($tmp,$raw,LOCK_EX)!==strlen($raw)||!chmod($tmp,0600)||!rename($tmp,$path))throw new \RuntimeException('SHADOW_ARCHIVE');}
     $remote=RegistryOffVolumeBackup::archive(file_get_contents($path),$digest,$effective);$raw=Crypt::encryptString(json_encode($remote,JSON_THROW_ON_ERROR));$tmp=$receipt.'.tmp';if(is_link($tmp)||file_put_contents($tmp,$raw,LOCK_EX)!==strlen($raw)||!chmod($tmp,0600)||!rename($tmp,$receipt))throw new \RuntimeException('SHADOW_RECEIPT');
    }
    if(is_file($path)&&is_file($receipt)&&!is_link($path)&&!is_link($receipt)){$v=json_decode(Crypt::decryptString(file_get_contents($receipt)),true,16,JSON_THROW_ON_ERROR);$r['archive_verified']=($v['verified']??false)===true&&hash_equals((string)$v['cipher_sha256'],hash_file('sha256',$path))&&RegistryOffVolumeBackup::verifyBytes(file_get_contents($path),$digest,$effective);}
   }catch(\Throwable){}
  }
  $r['registry_state']=$s['state'];$r['member']=$p;$r['simulation']=$uid===null?null:LegacyRuntimeBridge::decide($p,$action,$episode);return $r;
 });}
 public function controlCenter(?string $uid=null,?int $episode=null):array{return $this->locked(function()use($uid,$episode){
  $s=$this->load();if(!$s||!in_array($s['state'],['STAGED','CONFIRMED_HOLD'],true))return ['available'=>false];
  $result=MigrationControl::build($s['snapshot'],MigrationControl::evidence());$plan=$uid!==null?($result['plans'][$uid]??null):null;unset($result['plans']);
  return ['available'=>true,'state'=>$s['state'],'member'=>$plan,'simulation'=>$plan?MigrationControl::simulate($plan,$episode):null]+$result;
 });}
 private function backupLocked(array $s,bool $create):array{
  $digest=$s['digest']??'';if(!is_string($digest)||!preg_match('/^[a-f0-9]{64}$/D',$digest))return ['verified'=>false,'restore_rehearsed'=>false];
  $dir=$this->dir.'/backups';if(is_link($dir))throw new \RuntimeException('Backup directory refused.');
  if(!is_dir($dir)){if(!$create)return ['verified'=>false,'restore_rehearsed'=>false];if(!mkdir($dir,0700))throw new \RuntimeException('Backup directory unavailable.');}
  $path=$dir.'/'.$digest.'.enc';$source=$this->dir.'/registry.enc';if(is_link($path)||is_link($source))throw new \RuntimeException('Backup symlink refused.');
  if(!is_file($path)){
   if(!$create)return ['verified'=>false,'restore_rehearsed'=>false];
   $raw=file_get_contents($source);if(!is_string($raw)||strlen($raw)===0||disk_free_space($dir)<strlen($raw)*3+1048576)throw new \RuntimeException('Backup capacity insufficient.');
   $tmp=$dir.'/.tmp-'.bin2hex(random_bytes(8));try{if(file_put_contents($tmp,$raw,LOCK_EX)!==strlen($raw)||!chmod($tmp,0600)||!rename($tmp,$path))throw new \RuntimeException('Backup persistence failed.');}finally{if(is_file($tmp))@unlink($tmp);}
  }
  $raw=file_get_contents($path);$restored=json_decode(Crypt::decryptString($raw),true,32,JSON_THROW_ON_ERROR);
  $check=hash('sha256',json_encode($restored['snapshot']??null,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE));
  $ok=hash_equals($digest,$check)&&hash_equals($digest,(string)($restored['digest']??''))&&($restored['snapshot']??null)===$s['snapshot']&&((fileperms($path)&0777)===0600);
  // Restore rehearsal decrypts independently; it never replaces the active registry.
  return ['verified'=>$ok,'restore_rehearsed'=>$ok,'bytes'=>strlen($raw),'scope'=>'SAME_PRIVATE_VOLUME','offsite_verified'=>false];
 }
 public function cutoverReport(bool $createBackup=false):array{return $this->locked(function()use($createBackup){
  $s=$this->load();if(!$s||!in_array($s['state'],['STAGED','CONFIRMED_HOLD'],true))return ['available'=>false,'cutover'=>'LOCKED'];
  return ['available'=>true,'registry_state'=>$s['state']]+CutoverRehearsal::report($s['snapshot'],CutoverRehearsal::evidence(),$this->backupLocked($s,$createBackup));
 });}
 private function clearanceEvidence():array{
  // The candidate is separate from the operator-approved baseline. Invalid or stale evidence cannot activate transport.
  if(getenv('BP_CLEARANCE19_CANDIDATE')!==false){
   $fresh=OperationalClearance::env('BP_CLEARANCE19_CANDIDATE');$delta=OperationalClearance::env('BP_CLEARANCE19_DELTA');$sup=OperationalClearance::env('BP_CLEARANCE19_SUPPLEMENT');
   $fresh['scheduler']=$sup['scheduler']??null;
   return [$fresh,$delta];
  }
  return [OperationalClearance::env('BP_OPERATIONAL_CLEARANCE_EVIDENCE'),OperationalClearance::env('BP_OPERATIONAL_DELTA')];
 }
 public function finalReadiness(bool $archive=false):array{return $this->locked(function()use($archive){
  $s=$this->load();if(!$s||!in_array($s['state'],['STAGED','CONFIRMED_HOLD'],true))return ['available'=>false,'cutover'=>'LOCKED'];
  $backup=$this->backupLocked($s,$archive);$e=CutoverRehearsal::evidence();$cutover=CutoverRehearsal::report($s['snapshot'],$e,$backup);
  $dir=$this->dir.'/backups';$path=$dir.'/'.$s['digest'].'.enc';$receipt=$dir.'/'.$s['digest'].'.remote-receipt.enc';
  $remote=['verified'=>false,'remote_restore_rehearsed'=>false,'error'=>'NOT_VERIFIED','recovery_key_escrow_verified'=>false];
  if($archive&&($backup['verified']??false)){
   try{
    $remote=RegistryOffVolumeBackup::archive(file_get_contents($path),$s['digest'],$s['snapshot']);
    $body=Crypt::encryptString(json_encode($remote,JSON_THROW_ON_ERROR));$tmp=$receipt.'.tmp';
    if(is_link($receipt)||is_link($tmp)||file_put_contents($tmp,$body,LOCK_EX)!==strlen($body)||!chmod($tmp,0600)||!rename($tmp,$receipt))throw new \RuntimeException('BACKUP_RECEIPT');
   }catch(\Throwable $x){$msg=$x->getMessage();$remote=['verified'=>false,'remote_restore_rehearsed'=>false,'error'=>preg_match('/^BACKUP_[A-Z0-9_]+$/D',$msg)?$msg:'BACKUP_FAILED','recovery_key_escrow_verified'=>false];}
  }elseif(is_file($receipt)&&!is_link($receipt)&&is_file($path)){
   try{$saved=json_decode(Crypt::decryptString(file_get_contents($receipt)),true,16,JSON_THROW_ON_ERROR);if(($saved['verified']??false)&&hash_equals((string)$saved['cipher_sha256'],hash_file('sha256',$path)))$remote=$saved;}catch(\Throwable){}
  }
  [$fresh,$delta]=$this->clearanceEvidence();
  $detail=OperationalClearance::env('BP_UPDATE_REVIEW_DETAIL');
  $ops=OperationalClearance::summary($s['snapshot'],$e,$fresh,$detail,$this->readReview($s),$delta);
  $effective=$ops['snapshot'];unset($ops['snapshot']);
  // Separate encrypted delta snapshot: immutable base and operator backup stay intact.
  $ops['delta_archive_verified']=false;
  if($ops['source_delta_verified']&&$ops['delta_claims']>0){
   $ds=hash('sha256',json_encode($effective,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE));$dp=$dir.'/'.$ds.'.delta.enc';$dr=$dir.'/'.$ds.'.delta-receipt.enc';
   try{
    if($archive){
     if(is_link($dp)||is_link($dr))throw new \RuntimeException('Delta path refused');
     if(!is_file($dp)){$raw=Crypt::encryptString(json_encode(['digest'=>$ds,'snapshot'=>$effective],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE));$tmp=$dp.'.tmp';if(is_link($tmp)||file_put_contents($tmp,$raw,LOCK_EX)!==strlen($raw)||!chmod($tmp,0600)||!rename($tmp,$dp))throw new \RuntimeException('Delta backup failed');}
     $receiptData=RegistryOffVolumeBackup::archive(file_get_contents($dp),$ds,$effective);$body=Crypt::encryptString(json_encode($receiptData,JSON_THROW_ON_ERROR));$tmp=$dr.'.tmp';if(is_link($tmp)||file_put_contents($tmp,$body,LOCK_EX)!==strlen($body)||!chmod($tmp,0600)||!rename($tmp,$dr))throw new \RuntimeException('Delta receipt failed');
    }
    if(is_file($dp)&&is_file($dr)&&!is_link($dp)&&!is_link($dr)){$rr=json_decode(Crypt::decryptString(file_get_contents($dr)),true,16,JSON_THROW_ON_ERROR);$ops['delta_archive_verified']=($rr['verified']??false)===true&&hash_equals((string)$rr['cipher_sha256'],hash_file('sha256',$dp))&&RegistryOffVolumeBackup::verifyBytes(file_get_contents($dp),$ds,$effective);}
   }catch(\Throwable){$ops['delta_archive_verified']=false;}
  }
  $review=$this->readReview($s);$latestDigest=hash('sha256',json_encode($effective,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE));$rr=$review['final_recovery_receipt']??[];
  $ops['latest_independent_recovery']=($ops['source_delta_verified']??false)&&(($ops['base_recovery_verified']&&$ops['delta_claims']===0)||(($rr['verified']??false)===true&&($rr['operator_attested_external_copy']??false)===true&&($rr['app_key_exported']??true)===false&&hash_equals($latestDigest,(string)($rr['snapshot_digest']??''))));
  $ops['final_recovery_ready']=($ops['source_delta_verified']??false)&&(($ops['delta_claims']===0&&($backup['verified']??false))||$ops['delta_archive_verified']);
  $ops['supplemental_source']=OperationalClearance::env('BP_FINAL_SOURCE_AUDIT');$ops['clearance19']=OperationalClearance::env('BP_CLEARANCE19_SUPPLEMENT');$ops['registry_confirmed']=$s['state']==='CONFIRMED_HOLD';
  $latestCutover=CutoverRehearsal::report($effective,$fresh,$backup);
  return ['available'=>true]+FinalCutoverReadiness::build($latestCutover,$fresh,$remote,$ops);
 });}
 private function reviewPath(array $s):string{return $this->dir.'/review-'.$s['digest'].'.enc';}
 private function readReview(array $s):array{$p=$this->reviewPath($s);if(!is_file($p)||is_link($p))return [];return json_decode(Crypt::decryptString(file_get_contents($p)),true,16,JSON_THROW_ON_ERROR);}
 private function writeReview(array $s,array $r):void{$p=$this->reviewPath($s);$tmp=$p.'.tmp';if(is_link($p)||is_link($tmp))throw new \RuntimeException('Review path refused');$body=Crypt::encryptString(json_encode($r,JSON_THROW_ON_ERROR));if(file_put_contents($tmp,$body,LOCK_EX)!==strlen($body)||!chmod($tmp,0600)||!rename($tmp,$p))throw new \RuntimeException('Review persistence failed');}
 public function blockerReview(?string $uid=null,?string $command=null):array{return $this->locked(function()use($uid,$command){
  $s=$this->load();if(!$s||!in_array($s['state'],['STAGED','CONFIRMED_HOLD'],true))return ['available'=>false];$e=CutoverRehearsal::evidence();$r=$this->readReview($s);
  $result=BlockerReview::report($s['snapshot'],$e,$r);
  $simulation=null;if($uid!==null&&$command!==null){$n=(int)$uid;$simulation=BlockerReview::consent($s['snapshot'],['message'=>['from'=>['id'=>$n,'is_bot'=>false],'chat'=>['id'=>$n,'type'=>'private'],'text'=>$command]]);}
  return ['available'=>true,'evidence_digest'=>BlockerReview::evidenceDigest($e),'recovery_receipt'=>$r['recovery_receipt']??null,'consent_simulation'=>$simulation]+$result;
 });}
 public function approveReview(string $digest,array $refs,bool $dead,bool $consent):void{$this->locked(function()use($digest,$refs,$dead,$consent){
  $s=$this->load();$e=CutoverRehearsal::evidence();if(!$s||!in_array($s['state'],['STAGED','CONFIRMED_HOLD'],true)||!hash_equals(BlockerReview::evidenceDigest($e),$digest))throw new \InvalidArgumentException('Bukti sudah berubah.');
  $r=$this->readReview($s);$report=BlockerReview::report($s['snapshot'],$e,$r);if(!$report['source_match']||!$report['updates_complete'])throw new \InvalidArgumentException('Bukti tidak cocok.');
  $valid=array_column($report['updates'],'ref');foreach($refs as $h)if(!in_array($h,$valid,true))throw new \InvalidArgumentException('Referensi tidak cocok.');
  if(($r['evidence_digest']??null)!==$digest)$r=['recovery_receipt'=>$r['recovery_receipt']??null];
  $r['evidence_digest']=$digest;$r['updates']=array_fill_keys($refs,true);$r['dead_no_replay_approved']=$dead;$r['consent_policy_approved']=$consent;$r['reviewed_at']=gmdate(DATE_ATOM);$r['activation_approved']=false;$this->writeReview($s,$r);
 });}
 public function recoveryExport(string $pass):string{return $this->locked(function()use($pass){$s=$this->load();if(!$s||!in_array($s['state'],['STAGED','CONFIRMED_HOLD'],true))throw new \InvalidArgumentException('Registry tidak tersedia.');$data=['version'=>1,'digest'=>$s['digest'],'snapshot'=>$s['snapshot']];$raw=RegistryRecoveryPackage::seal($data,$pass);if(RegistryRecoveryPackage::open($raw,$pass)!==$data)throw new \RuntimeException('Recovery roundtrip failed');return $raw;});}
 public function recoveryVerify(string $raw,string $pass):void{$this->locked(function()use($raw,$pass){$s=$this->load();if(!$s||!in_array($s['state'],['STAGED','CONFIRMED_HOLD'],true))throw new \InvalidArgumentException('Registry tidak tersedia.');$x=RegistryRecoveryPackage::open($raw,$pass);if(($x['version']??null)!==1||($x['digest']??null)!==$s['digest']||($x['snapshot']??null)!==$s['snapshot'])throw new \InvalidArgumentException('Paket berbeda dari registry aktif.');$r=$this->readReview($s);$r['recovery_receipt']=['verified'=>true,'operator_attested_external_copy'=>true,'checked_at'=>gmdate(DATE_ATOM),'archive_sha256'=>hash('sha256',$raw),'app_key_exported'=>false];$this->writeReview($s,$r);});}
 private function finalRecoveryData(array $s):array{
  [$fresh,$delta]=$this->clearanceEvidence();$d=OperationalClearance::delta($s['snapshot'],$fresh,$delta);
  if(!$d['verified'])throw new \InvalidArgumentException('Delta tidak cocok.');
  $snapshot=$d['snapshot'];$digest=hash('sha256',json_encode($snapshot,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE));$path=$this->dir.'/backups/'.$digest.($d['count']?'.delta.enc':'.enc');$receipt=$this->dir.'/backups/'.$digest.($d['count']?'.delta-receipt.enc':'.remote-receipt.enc');
  if(!is_file($path)||!is_file($receipt)||is_link($path)||is_link($receipt))throw new \InvalidArgumentException('Arsip terbaru belum diverifikasi.');
  $rr=json_decode(Crypt::decryptString(file_get_contents($receipt)),true,16,JSON_THROW_ON_ERROR);
  if(($rr['verified']??false)!==true||!hash_equals((string)$rr['cipher_sha256'],hash_file('sha256',$path))||!RegistryOffVolumeBackup::verifyBytes(file_get_contents($path),$digest,$snapshot))throw new \InvalidArgumentException('Arsip terbaru tidak cocok.');
  return ['version'=>2,'scope'=>'FINAL_SHADOW_HOLD','digest'=>$digest,'snapshot'=>$snapshot];
 }
 public function finalRecoveryExport(string $pass):string{return $this->locked(function()use($pass){$s=$this->load();if(!$s||!in_array($s['state'],['STAGED','CONFIRMED_HOLD'],true))throw new \InvalidArgumentException('Registry tidak tersedia.');$x=$this->finalRecoveryData($s);$raw=RegistryRecoveryPackage::seal($x,$pass);if(RegistryRecoveryPackage::open($raw,$pass)!==$x)throw new \RuntimeException('Recovery roundtrip failed');return $raw;});}
 public function finalRecoveryVerify(string $raw,string $pass):void{$this->locked(function()use($raw,$pass){$s=$this->load();if(!$s||!in_array($s['state'],['STAGED','CONFIRMED_HOLD'],true))throw new \InvalidArgumentException('Registry tidak tersedia.');$expected=$this->finalRecoveryData($s);$x=RegistryRecoveryPackage::open($raw,$pass);if($x!==$expected)throw new \InvalidArgumentException('Paket bukan snapshot terbaru.');$r=$this->readReview($s);$r['final_recovery_receipt']=['verified'=>true,'operator_attested_external_copy'=>true,'checked_at'=>gmdate(DATE_ATOM),'snapshot_digest'=>$expected['digest'],'archive_sha256'=>hash('sha256',$raw),'app_key_exported'=>false];$this->writeReview($s,$r);});}
 public function simulate(array $u):array{return $this->locked(function()use($u){$s=$this->load();if(!$s||$s['state']!=='CONFIRMED_HOLD')return ['result'=>'NOT_CONFIRMED'];return LegacyMemberSnapshot::resolve($s['snapshot'],$u);});}
}
