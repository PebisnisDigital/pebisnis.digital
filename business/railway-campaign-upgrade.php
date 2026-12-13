<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'||getenv('BP_CAMPAIGN_UPGRADE_ONCE')!=='1'||getenv('APP_ENV')!=='business-development'||getenv('DB_DATABASE')!=='pebisnis_business_dev'||getenv('BUSINESS_SEND_LIVE')!=='0'||getenv('BUSINESS_PAYMENT_LIVE')!=='0'||getenv('APP_DEBUG')!=='false'||getenv('DB_USERNAME')!=='bp_web')exit(1);
$host=(string)getenv('DB_HOST');$marker=(string)getenv('BUSINESS_INSTANCE_ID');$root=(string)getenv('BP_TEMP_ROOT_PASSWORD');$web=(string)getenv('DB_PASSWORD');$migr=bin2hex(random_bytes(32));
if(!preg_match('/^[a-z0-9-]+\.railway\.internal$/D',$host)||!preg_match('/^[a-f0-9]{64}$/D',$marker)||$root===''||$web==='')exit(1);
$db=null;$created=false;$failed=false;
function ck(bool $ok,string $label):void{if(!$ok)throw new RuntimeException($label);echo "PASS $label\n";}
try{
 $db=new PDO('mysql:host='.$host.';port=3306;dbname=pebisnis_business_dev;charset=utf8mb4','root',$root,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_TIMEOUT=>5]);
 ck(hash_equals(hash('sha256',$marker),(string)$db->query('SELECT instance_hash FROM bp_environment WHERE id=1')->fetchColumn()),'dedicated DB marker');
 ck((int)$db->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND LEFT(table_name,3)='v2_'")->fetchColumn()===0,'no retired V2 tables');
 $n=(int)$db->query('SELECT COUNT(*) FROM bp_migrations')->fetchColumn();
 if($n===21){
  ck((int)$db->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE()")->fetchColumn()===54,'prior inventory');
  ck((int)$db->query("SELECT COUNT(*) FROM mysql.user WHERE User='bp_migrator'")->fetchColumn()===0,'no existing migrator');
  $db->exec("CREATE USER 'bp_migrator'@'%' IDENTIFIED BY ".$db->quote($migr));$created=true;
  $db->exec("GRANT ALL PRIVILEGES ON pebisnis_business_dev.* TO 'bp_migrator'@'%'");
  putenv('DB_USERNAME=bp_migrator');putenv('DB_PASSWORD='.$migr);putenv('BUSINESS_SCHEMA_INSTALL=1');putenv('BP_TEMP_ROOT_PASSWORD');putenv('BP_CAMPAIGN_UPGRADE_ONCE');
  passthru('php /var/www/html/artisan business:install-schema',$rc);ck($rc===0,'campaign migration');
 }else ck($n===22,'already migrated');
 ck((int)$db->query('SELECT COUNT(*) FROM bp_migrations')->fetchColumn()===22,'22 migrations');
 ck((int)$db->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE()")->fetchColumn()===59,'59 tables');
  $db->exec("GRANT SELECT, INSERT ON pebisnis_business_dev.bp_campaign_log TO 'bp_web'@'%'");
 $db->exec("GRANT SELECT, INSERT, UPDATE ON pebisnis_business_dev.bp_marketing_consent TO 'bp_web'@'%'");
 $db->exec("GRANT SELECT, INSERT, UPDATE ON pebisnis_business_dev.bp_campaign_job TO 'bp_web'@'%'");
 foreach(['bp_campaign','bp_followup_setting'] as $t)$db->exec("GRANT SELECT, INSERT, UPDATE ON pebisnis_business_dev.$t TO 'bp_web'@'%'");
 if($created){$db->exec("DROP USER 'bp_migrator'@'%'");$created=false;}
 $p=new PDO('mysql:host='.$host.';port=3306;dbname=pebisnis_business_dev;charset=utf8mb4','bp_web',$web,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
 $p->query('SELECT business_id FROM bp_campaign_log LIMIT 1');ck(true,'web access with scoped grants');
}catch(Throwable $e){$failed=true;echo 'FAIL '.($e instanceof RuntimeException?$e->getMessage():get_class($e))."\n";}
finally{if($created&&$db){try{$db->exec("DROP USER 'bp_migrator'@'%'");}catch(Throwable){$failed=true;}}}
if($failed)exit(1);echo "BP_CAMPAIGN_SCHEMA_PASS: additive schema, migrator removed, LIVE OFF\n";
