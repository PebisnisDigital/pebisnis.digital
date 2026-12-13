<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'||getenv('BP_PILOT_PROVISION_ONCE')!=='1')exit(1);
require '/var/www/html/vendor/autoload.php';
$app=require '/var/www/html/bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\Support\Business\RuntimeGuard;
$root=null;$made=false;$failed=false;$dir='/pilot-private';
try{
 if(!RuntimeGuard::check('bp_web')||getenv('RAILWAY_VOLUME_MOUNT_PATH')!==$dir||!is_dir($dir)||is_link($dir)||file_exists($dir.'/runtime.env'))throw new RuntimeException('Provision scope invalid');
 $host=(string)getenv('DB_HOST');$pw=(string)getenv('BP_TEMP_ROOT_PASSWORD');if(!preg_match('/^[a-z0-9-]+\.railway\.internal$/D',$host)||$pw==='')throw new RuntimeException('Root scope invalid');
 $root=new PDO('mysql:host='.$host.';port=3306;dbname=pebisnis_business_pilot;charset=utf8mb4','root',$pw,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_TIMEOUT=>5]);unset($pw);putenv('BP_TEMP_ROOT_PASSWORD');
 if(!hash_equals(hash('sha256',hash('sha256','pebisnis-business-pilot-v1:'.getenv('BUSINESS_INSTANCE_ID'))),(string)$root->query('SELECT instance_hash FROM bp_environment WHERE id=1')->fetchColumn()))throw new RuntimeException('Pilot marker mismatch');
 if((int)$root->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE()")->fetchColumn()!==63||(int)$root->query('SELECT COUNT(*) FROM bp_migrations')->fetchColumn()!==23||(int)$root->query('SELECT COUNT(*) FROM bp_business')->fetchColumn()!==0||(int)$root->query("SELECT COUNT(*) FROM mysql.user WHERE User IN ('bp_pilot_web','bp_pilot_migrator')")->fetchColumn()!==0)throw new RuntimeException('Pilot inventory mismatch');
 $root->exec("CREATE TABLE bp_pilot_control (id TINYINT UNSIGNED PRIMARY KEY, business_id CHAR(36) NOT NULL, bot_id CHAR(36) NULL, recipient BIGINT UNSIGNED NULL, verified_at DATETIME(6) NULL, invite_hash CHAR(64) NULL, invite_until DATETIME(6) NULL, last_update BIGINT UNSIGNED NULL, enabled TINYINT NOT NULL DEFAULT 0, hour_wib TINYINT UNSIGNED NOT NULL DEFAULT 7, heartbeat DATETIME(6) NULL, last_error VARCHAR(80) NULL, FOREIGN KEY (business_id) REFERENCES bp_business(id), FOREIGN KEY (business_id,bot_id) REFERENCES bp_bot(business_id,id), CHECK(id=1)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
 $root->exec("CREATE TABLE bp_pilot_delivery (episode SMALLINT UNSIGNED NOT NULL, part SMALLINT UNSIGNED NOT NULL, business_id CHAR(36) NOT NULL, bot_id CHAR(36) NOT NULL, recipient BIGINT UNSIGNED NOT NULL, revision INT UNSIGNED NOT NULL, state ENUM('SENDING','SENT','UNCERTAIN','DELETED','DELETE_FAILED') NOT NULL, message_id BIGINT UNSIGNED NULL, sent_at DATETIME(6) NOT NULL, deleted_at DATETIME(6) NULL, PRIMARY KEY(episode,part), FOREIGN KEY(business_id,bot_id) REFERENCES bp_bot(business_id,id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
 $biz=(string)\Illuminate\Support\Str::uuid();$root->prepare("INSERT INTO bp_business(id,slug,name,kind,status) VALUES(?,'pilot-pusat','Pebisnis Digital Pusat','FIRST_PARTY','DRAFT')")->execute([$biz]);$root->prepare("INSERT INTO bp_pilot_control(id,business_id) VALUES(1,?)")->execute([$biz]);
 $root->prepare("INSERT INTO bp_license(business_id,catalog_id,starts_at,expires_at,status) VALUES(?, '5ce08925-d516-4d72-a2ee-10ca7a6dd301',UTC_TIMESTAMP(),DATE_ADD(UTC_TIMESTAMP(),INTERVAL 365 DAY),'DRAFT')")->execute([$biz]);
 $marker=bin2hex(random_bytes(32));$password=bin2hex(random_bytes(32));$key='base64:'.base64_encode(random_bytes(32));
 $root->exec("CREATE USER 'bp_pilot_web'@'%' IDENTIFIED BY ".$root->quote($password));$made=true;
 foreach(['bp_environment','bp_migrations','bp_business','bp_license'] as $t)$root->exec("GRANT SELECT ON pebisnis_business_pilot.$t TO 'bp_pilot_web'@'%'");
 foreach(['bp_catalog','bp_admin_account'] as $t)$root->exec("GRANT SELECT, UPDATE ON pebisnis_business_pilot.$t TO 'bp_pilot_web'@'%'");
 foreach(['bp_episode','bp_episode_current','bp_catalog_source','bp_audit'] as $t)$root->exec("GRANT SELECT, INSERT ON pebisnis_business_pilot.$t TO 'bp_pilot_web'@'%'");
 foreach(['bp_pilot_control','bp_pilot_delivery','bp_bot','bp_member','bp_progress'] as $t)$root->exec("GRANT SELECT, INSERT, UPDATE ON pebisnis_business_pilot.$t TO 'bp_pilot_web'@'%'");
 $root->prepare('UPDATE bp_environment SET instance_hash=? WHERE id=1')->execute([hash('sha256',$marker)]);
 $check=new PDO('mysql:host='.$host.';port=3306;dbname=pebisnis_business_pilot;charset=utf8mb4','bp_pilot_web',$password,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
 if(!hash_equals(hash('sha256',$marker),(string)$check->query('SELECT instance_hash FROM bp_environment WHERE id=1')->fetchColumn()))throw new RuntimeException('Pilot credentials failed');
 $denied=false;try{$check->query('SELECT COUNT(*) FROM pebisnis_business_dev.bp_admin_account');}catch(PDOException){$denied=true;}if(!$denied)throw new RuntimeException('Pilot cross-schema access');
 $env=['APP_ENV'=>'business-pilot','APP_DEBUG'=>'false','APP_KEY'=>$key,'DB_HOST'=>$host,'DB_PORT'=>'3306','DB_DATABASE'=>'pebisnis_business_pilot','DB_USERNAME'=>'bp_pilot_web','DB_PASSWORD'=>$password,'BP_PILOT_INSTANCE_ID'=>$marker,'BUSINESS_SEND_LIVE'=>'0','BUSINESS_PAYMENT_LIVE'=>'0'];
 umask(0077);chown($dir,'root');chgrp($dir,'www-data');chmod($dir,0750);
 foreach(['media','sessions','cache'] as $folder){$p=$dir.'/'.$folder;if(!is_dir($p)&&!mkdir($p,0700))throw new RuntimeException('Volume directory failed');chown($p,'www-data');chgrp($p,'www-data');chmod($p,0700);}
 $body='';foreach($env as $k=>$v){if(!preg_match('/^[A-Za-z0-9:+=\/._-]+$/D',$v))throw new RuntimeException('Invalid env format');$body.='export '.$k.'='.$v."\n";}
 $tmp=$dir.'/runtime.env.tmp';if(file_put_contents($tmp,$body,LOCK_EX)!==strlen($body)||!chmod($tmp,0600)||!rename($tmp,$dir.'/runtime.env'))throw new RuntimeException('Secret persistence failed');
 echo "BP_PILOT_PROVISION_PASS: independent key and DB role; sandbox denied; 65 pilot tables; one central business; no payment or send; credentials stored private volume\n";
}catch(Throwable $x){$failed=true;echo 'BP_PILOT_PROVISION_FAILED: '.get_class($x).' line '.$x->getLine()."\n";}
if($failed){if($made&&$root&&!file_exists($dir.'/runtime.env'))$root->exec("DROP USER IF EXISTS 'bp_pilot_web'@'%'");exit(1);}
