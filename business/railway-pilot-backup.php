<?php
declare(strict_types=1);
// One-time private service. No backup bytes, keys, row values, or credentials in logs.
if(PHP_SAPI!=='cli'||getenv('BP_PILOT_BACKUP_ONCE')!=='1')exit(1);
require '/var/www/html/vendor/autoload.php';
$app=require '/var/www/html/bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\Support\Business\RuntimeGuard;
use Illuminate\Support\Facades\DB;
$restore=null;$root=null;$file=null;$failed=false;
try{
 if(!RuntimeGuard::check('bp_web'))throw new RuntimeException('Invalid environment');
 $host=getenv('DB_HOST');$password=getenv('BP_TEMP_ROOT_PASSWORD');$dir='/backup-v3';
 if(!preg_match('/^[a-z0-9-]+\.railway\.internal$/D',(string)$host)||!is_string($password)||$password===''||!is_dir($dir)||is_link($dir)||getenv('RAILWAY_VOLUME_MOUNT_PATH')!==$dir)throw new RuntimeException('Dedicated volume and restore identity required');
 if(!chmod($dir,0700))throw new RuntimeException('Private backup directory failed');
 $source=DB::connection()->getPdo();$source->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');$source->beginTransaction();
 $names=$source->query("SELECT table_name FROM information_schema.tables WHERE table_schema=DATABASE() AND table_type='BASE TABLE' ORDER BY table_name")->fetchAll(PDO::FETCH_COLUMN);
 if(count($names)!==63||(int)$source->query('SELECT COUNT(*) FROM bp_migrations')->fetchColumn()!==23)throw new RuntimeException('Inventory mismatch');
 $manifest=['version'=>1,'created_at'=>gmdate(DATE_ATOM),'database'=>'pebisnis_business_dev','tables'=>[]];
 function rowsHash(array $rows):string{$h=array_map(fn($r)=>hash('sha256',serialize($r)),$rows);sort($h,SORT_STRING);return hash('sha256',implode('',$h));}
 foreach($names as $name){
  if(!preg_match('/^bp_[a-z0-9_]+$/D',$name))throw new RuntimeException('Table scope');
  $ddl=$source->query("SHOW CREATE TABLE `$name`")->fetch(PDO::FETCH_NUM)[1];
  if(!str_starts_with($ddl,"CREATE TABLE `$name`")||preg_match('/\b(?:pebisnis_business_dev|DEFINER|CREATE TRIGGER|CREATE PROCEDURE)\b/i',$ddl))throw new RuntimeException('DDL scope');
  $rows=$source->query("SELECT * FROM `$name`")->fetchAll(PDO::FETCH_ASSOC);
  $manifest['tables'][$name]=['ddl'=>$ddl,'rows'=>$rows,'hash'=>rowsHash($rows)];
 }
 $source->rollBack();
 $plain=serialize($manifest);
 if(strlen($plain)>64*1024*1024)throw new RuntimeException('Backup exceeds bounded size');
 $appKey=(string)config('app.key');if(!str_starts_with($appKey,'base64:')||strlen(base64_decode(substr($appKey,7),true)?:'')!==32)throw new RuntimeException('Recovery key unavailable');
 $key=hash_hkdf('sha256',base64_decode(substr($appKey,7),true),32,'pebisnis-v3:backup:v1');$iv=random_bytes(12);$tag='';
 $aad='BPBACKUP1';
 $cipher=openssl_encrypt($plain,'aes-256-gcm',$key,OPENSSL_RAW_DATA,$iv,$tag,$aad,16);
 if($cipher===false||strlen($tag)!==16)throw new RuntimeException('Encryption failed');
 $blob=$aad.$iv.$tag.$cipher;$file=$dir.'/v3-'.gmdate('Ymd-His').'-'.bin2hex(random_bytes(5)).'.enc';
 $tmp=$file.'.tmp';umask(0077);
 if(file_put_contents($tmp,$blob,LOCK_EX)!==strlen($blob)||!chmod($tmp,0600)||!rename($tmp,$file))throw new RuntimeException('Backup persistence failed');
 unset($plain,$blob,$cipher,$manifest);
 $raw=file_get_contents($file);$dec=openssl_decrypt(substr($raw,37),'aes-256-gcm',$key,OPENSSL_RAW_DATA,substr($raw,9,12),substr($raw,21,16),$aad);
 if($dec===false||substr($raw,0,9)!==$aad)throw new RuntimeException('Backup authentication failed');
 $bad=substr($raw,37);$bad[0]=chr(ord($bad[0])^1);if(openssl_decrypt($bad,'aes-256-gcm',$key,OPENSSL_RAW_DATA,substr($raw,9,12),substr($raw,21,16),$aad)!==false)throw new RuntimeException('Tamper check failed');
 $manifest=unserialize($dec,['allowed_classes'=>false]);unset($dec,$key,$raw,$bad);
 $root=new PDO('mysql:host='.$host.';port=3306;charset=utf8mb4','root',$password,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_TIMEOUT=>5]);unset($password);putenv('BP_TEMP_ROOT_PASSWORD');
 $marker=$root->query('SELECT instance_hash FROM pebisnis_business_dev.bp_environment WHERE id=1')->fetchColumn();
 if(!hash_equals(hash('sha256',(string)getenv('BUSINESS_INSTANCE_ID')),(string)$marker))throw new RuntimeException('Restore database marker mismatch');
 $scratch='bp_restore_'.bin2hex(random_bytes(8));$root->exec("CREATE DATABASE `$scratch` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");$restore=$scratch;
 $root->exec("USE `$restore`");$root->exec('SET FOREIGN_KEY_CHECKS=0');
 foreach($manifest['tables'] as $name=>$t){$root->exec($t['ddl']);foreach($t['rows'] as $r){$cols=array_keys($r);foreach($cols as $col)if(!preg_match('/^[a-zA-Z0-9_]+$/D',$col))throw new RuntimeException('Column scope');$query="INSERT INTO `$name` (`".implode("`,`",$cols)."`) VALUES (".implode(',',array_fill(0,count($cols),'?')).")";$root->prepare($query)->execute(array_values($r));}}
 $root->exec('SET FOREIGN_KEY_CHECKS=1');
 foreach($manifest['tables'] as $name=>$t){$rows=$root->query("SELECT * FROM `$name`")->fetchAll(PDO::FETCH_ASSOC);if(count($rows)!==count($t['rows'])||!hash_equals($t['hash'],rowsHash($rows)))throw new RuntimeException('Restore content mismatch');}
 $root->exec("DROP DATABASE `$restore`");$restore=null;
 echo 'BP_BACKUP_RESTORE_PASS: AES-256-GCM authenticated archive; 63 tables restored and row hashes verified; scratch removed; bytes '.filesize($file).'; file '.basename($file).'; sha256 '.hash_file('sha256',$file)."; LIVE OFF\n";
}catch(Throwable $e){echo 'BP_BACKUP_FAILED: '.get_class($e).' line '.$e->getLine()."\n";$failed=true;}
finally{if($restore!==null&&$root&&preg_match('/^bp_restore_[a-f0-9]{16}$/D',$restore)){$root->exec("DROP DATABASE IF EXISTS `$restore`");}}

if($failed)exit(1);
