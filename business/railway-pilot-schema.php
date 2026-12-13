<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'||getenv('BP_PILOT_SCHEMA_ONCE')!=='1')exit(1);
require '/var/www/html/vendor/autoload.php';
$app=require '/var/www/html/bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\Support\Business\RuntimeGuard;
$root=null;$created=false;$user=false;$failed=false;
try{
 if(!RuntimeGuard::check('bp_web'))throw new RuntimeException('Sandbox identity refused');
 $host=(string)getenv('DB_HOST');$rootPw=(string)getenv('BP_TEMP_ROOT_PASSWORD');$sandbox=(string)getenv('BUSINESS_INSTANCE_ID');if(!preg_match('/^[a-z0-9-]+\.railway\.internal$/D',$host)||$rootPw==='')throw new RuntimeException('Invalid bootstrap scope');
 $root=new PDO('mysql:host='.$host.';port=3306;charset=utf8mb4','root',$rootPw,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_TIMEOUT=>5]);unset($rootPw);putenv('BP_TEMP_ROOT_PASSWORD');
 if(!hash_equals(hash('sha256',$sandbox),(string)$root->query('SELECT instance_hash FROM pebisnis_business_dev.bp_environment WHERE id=1')->fetchColumn())||(int)$root->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='pebisnis_business_dev'") ->fetchColumn()!==63)throw new RuntimeException('Sandbox marker/inventory mismatch');
 if((int)$root->query("SELECT COUNT(*) FROM information_schema.schemata WHERE schema_name='pebisnis_business_pilot'")->fetchColumn()!==0||(int)$root->query("SELECT COUNT(*) FROM mysql.user WHERE User IN ('bp_pilot_web','bp_pilot_migrator')")->fetchColumn()!==0)throw new RuntimeException('Existing pilot refused; never overwrite');
 $root->exec("CREATE DATABASE pebisnis_business_pilot CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");$created=true;
 $root->exec("USE pebisnis_business_pilot");$root->exec("CREATE TABLE bp_environment(id TINYINT UNSIGNED PRIMARY KEY,instance_hash CHAR(64) NOT NULL) ENGINE=InnoDB");
 // Deterministic separate setup marker; rotate when creating the independent production application identity.
 $marker=hash('sha256','pebisnis-business-pilot-v1:'.$sandbox);$root->prepare('INSERT INTO bp_environment VALUES(1,?)')->execute([hash('sha256',$marker)]);
 $pw=bin2hex(random_bytes(32));$root->exec("CREATE USER 'bp_pilot_migrator'@'%' IDENTIFIED BY ".$root->quote($pw));$user=true;
 $root->exec("GRANT ALL PRIVILEGES ON pebisnis_business_pilot.* TO 'bp_pilot_migrator'@'%'");
 $env=['APP_ENV'=>'business-pilot','APP_DEBUG'=>'false','APP_KEY'=>'base64:'.base64_encode(random_bytes(32)),'DB_DATABASE'=>'pebisnis_business_pilot','DB_USERNAME'=>'bp_pilot_migrator','DB_PASSWORD'=>$pw,'BP_PILOT_SCHEMA_INSTALL'=>'1','BUSINESS_SCHEMA_INSTALL'=>'1','BP_PILOT_INSTANCE_ID'=>$marker,'BUSINESS_SEND_LIVE'=>'0','BUSINESS_PAYMENT_LIVE'=>'0'];
 foreach($env as $k=>$v)putenv($k.'='.$v);unset($pw,$env,$marker,$sandbox);
 passthru('php /var/www/html/artisan business:install-schema --no-interaction',$rc);if($rc!==0)throw new RuntimeException('Pilot migration failed');
 $root->exec("DROP USER 'bp_pilot_migrator'@'%'");$user=false;
 if((int)$root->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='pebisnis_business_pilot'")->fetchColumn()!==63||(int)$root->query('SELECT COUNT(*) FROM bp_migrations')->fetchColumn()!==23)throw new RuntimeException('Pilot inventory mismatch');
 foreach(['bp_business','bp_bot','bp_owner','bp_member','bp_progress','bp_manual_invoice','bp_qris_invoice','bp_buyer_access','bp_invoice_buyer','bp_sandbox_order','bp_notify_job','bp_campaign_job','bp_episode','bp_episode_current'] as $t)if((int)$root->query("SELECT COUNT(*) FROM $t")->fetchColumn()!==0)throw new RuntimeException('Pilot not empty');
 if((int)$root->query("SELECT COUNT(*) FROM bp_catalog WHERE id='5ce08925-d516-4d72-a2ee-10ca7a6dd301' AND status='DRAFT'")->fetchColumn()!==1||(int)$root->query('SELECT COUNT(*) FROM bp_admin_account WHERE activated_at IS NULL AND password_hash IS NULL')->fetchColumn()!==1)throw new RuntimeException('Pilot defaults incorrect');
 // Check sandbox application's existing credentials cannot access the pilot schema.
 $denied=false;try{$pdo=\Illuminate\Support\Facades\DB::connection()->getPdo();$pdo->query('SELECT COUNT(*) FROM pebisnis_business_pilot.bp_admin_account');}catch(PDOException){$denied=true;}if(!$denied)throw new RuntimeException('Sandbox privileges crossed');
 if((int)$root->query("SELECT COUNT(*) FROM mysql.user WHERE User IN ('bp_pilot_web','bp_pilot_migrator')")->fetchColumn()!==0)throw new RuntimeException('Pilot user still exists');
 echo "BP_PILOT_SCHEMA_PASS: 23 migrations, 63 separate tables, no copied buyers or mock orders, admin unactivated, sandbox access denied, migrator removed; LIVE OFF\n";
}catch(Throwable $x){echo 'BP_PILOT_SCHEMA_FAILED: '.get_class($x).' line '.$x->getLine()."\n";$failed=true;}
finally{
 if($user&&$root)$root->exec("DROP USER IF EXISTS 'bp_pilot_migrator'@'%'");
 if($failed&&$created&&$root)$root->exec('DROP DATABASE pebisnis_business_pilot');
}
if($failed)exit(1);
