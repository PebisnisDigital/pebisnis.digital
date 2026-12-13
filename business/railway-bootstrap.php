<?php
declare(strict_types=1);
// Explicit one-time installer service ONLY; never use this command as web startup.
if(PHP_SAPI!=='cli'||getenv('BP_BOOTSTRAP_ONCE')!=='1'||getenv('APP_ENV')!=='business-development'||getenv('DB_DATABASE')!=='pebisnis_business_dev'||getenv('BUSINESS_SEND_LIVE')!=='0'||getenv('BUSINESS_PAYMENT_LIVE')!=='0'||getenv('APP_DEBUG')!=='false')exit(1);
$host=(string)getenv('DB_HOST');$marker=(string)getenv('BUSINESS_INSTANCE_ID');$web=(string)getenv('BP_BOOTSTRAP_WEB_PASSWORD');$migr=(string)getenv('BP_BOOTSTRAP_MIGRATOR_PASSWORD');$root=(string)getenv('BP_BOOTSTRAP_ROOT_PASSWORD');
if(!preg_match('/^[a-z0-9-]+\\.railway\\.internal$/D',$host)||!preg_match('/^[a-f0-9]{64}$/D',$marker)||!preg_match('/^[a-f0-9]{64}$/D',$web)||!preg_match('/^[a-f0-9]{64}$/D',$migr)||$root===''||$web===$migr)exit(1);
try{
 $db=new PDO('mysql:host='.$host.';port=3306;dbname=pebisnis_business_dev;charset=utf8mb4','root',$root,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_TIMEOUT=>5]);
 if((int)$db->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE()")->fetchColumn()!==0)throw new RuntimeException('Schema not empty; bootstrap refused');
 if((int)$db->query("SELECT COUNT(*) FROM mysql.user WHERE User IN ('bp_migrator','bp_web')")->fetchColumn()!==0)throw new RuntimeException('Existing roles; bootstrap refused');
 $db->exec("CREATE TABLE bp_environment(id TINYINT UNSIGNED PRIMARY KEY,instance_hash CHAR(64) NOT NULL) ENGINE=InnoDB");
 $db->prepare("INSERT INTO bp_environment VALUES(1,?)")->execute([hash('sha256',$marker)]);
 $db->exec("CREATE USER 'bp_migrator'@'%' IDENTIFIED BY ".$db->quote($migr));
 $db->exec("CREATE USER 'bp_web'@'%' IDENTIFIED BY ".$db->quote($web));
 $db->exec("GRANT ALL PRIVILEGES ON pebisnis_business_dev.* TO 'bp_migrator'@'%'");
 foreach(['BP_BOOTSTRAP_ROOT_PASSWORD','BP_BOOTSTRAP_WEB_PASSWORD','BP_BOOTSTRAP_MIGRATOR_PASSWORD','BP_BOOTSTRAP_ONCE'] as $k)putenv($k);
 putenv('DB_USERNAME=bp_migrator');putenv('DB_PASSWORD='.$migr);putenv('BUSINESS_SCHEMA_INSTALL=1');
 passthru('php /var/www/html/artisan business:install-schema',$rc);
 if($rc!==0)throw new RuntimeException('Migration failed');
 $tables=$db->query("SELECT table_name FROM information_schema.tables WHERE table_schema=DATABASE() ORDER BY table_name")->fetchAll(PDO::FETCH_COLUMN);
 if(count($tables)!==63||(int)$db->query("SELECT COUNT(*) FROM bp_migrations")->fetchColumn()!==23)throw new RuntimeException('Unexpected schema inventory');
 foreach($tables as $t){
  if(!preg_match('/^bp_[a-z0-9_]+$/D',$t))throw new RuntimeException('Unexpected table');
  $priv=in_array($t,['bp_environment','bp_migrations'],true)?'SELECT':($t==='bp_admin_account'?'SELECT, UPDATE':(in_array($t,['bp_partner_profile','bp_owner_capture','bp_bot_branding','bp_price_schedule_draft','bp_manual_invoice','bp_bank_change_draft','bp_qris_invoice','bp_qris_mock_provider','bp_buyer_access','bp_invoice_buyer','bp_message_template_draft','bp_notify_setting','bp_notify_job','bp_marketing_consent','bp_campaign','bp_followup_setting','bp_campaign_job','bp_content_import','bp_content_delivery','bp_content_schedule'],true)?'SELECT, INSERT, UPDATE':'SELECT, INSERT, UPDATE, DELETE'));
  $priv=in_array($t,['bp_audit','bp_message_template_revision','bp_notify_log','bp_campaign_log','bp_content_url'],true)?'SELECT, INSERT':$priv;
  $db->exec("GRANT $priv ON pebisnis_business_dev.`$t` TO 'bp_web'@'%'");
 }
 $db->exec("DROP USER 'bp_migrator'@'%'");
 $check=new PDO('mysql:host='.$host.';port=3306;dbname=pebisnis_business_dev;charset=utf8mb4','bp_web',$web,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
 if(!hash_equals(hash('sha256',$marker),(string)$check->query("SELECT instance_hash FROM bp_environment WHERE id=1")->fetchColumn()))throw new RuntimeException('Marker mismatch');
 echo "BP_BOOTSTRAP_SUCCESS: 23 migrations; 63 tables; web grants; migrator removed; LIVE OFF\n";
}catch(Throwable $e){fwrite(STDERR,"BP_BOOTSTRAP_FAILED: ".get_class($e)." — inspect isolated database before retry.\n");exit(1);}
