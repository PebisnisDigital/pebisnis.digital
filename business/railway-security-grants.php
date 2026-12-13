<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'||getenv('BP_SECURITY_GRANTS_ONCE')!=='1'||getenv('APP_ENV')!=='business-development'||getenv('DB_DATABASE')!=='pebisnis_business_dev'||getenv('BUSINESS_SEND_LIVE')!=='0'||getenv('BUSINESS_PAYMENT_LIVE')!=='0'||getenv('APP_DEBUG')!=='false'||getenv('DB_USERNAME')!=='bp_web')exit(1);
$host=(string)getenv('DB_HOST');$marker=(string)getenv('BUSINESS_INSTANCE_ID');$root=(string)getenv('BP_TEMP_ROOT_PASSWORD');
if(!preg_match('/^[a-z0-9-]+\.railway\.internal$/D',$host)||!preg_match('/^[a-f0-9]{64}$/D',$marker)||$root==='')exit(1);
try{
 $db=new PDO('mysql:host='.$host.';port=3306;dbname=pebisnis_business_dev;charset=utf8mb4','root',$root,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_TIMEOUT=>5]);
 if(!hash_equals(hash('sha256',$marker),(string)$db->query('SELECT instance_hash FROM bp_environment WHERE id=1')->fetchColumn()))throw new RuntimeException('Wrong database');
 if((int)$db->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE()")->fetchColumn()!==63||(int)$db->query('SELECT COUNT(*) FROM bp_migrations')->fetchColumn()!==23)throw new RuntimeException('Unexpected inventory');
 $q=$db->query("SELECT PRIVILEGE_TYPE FROM information_schema.TABLE_PRIVILEGES WHERE GRANTEE=\"'bp_web'@'%'\" AND TABLE_SCHEMA='pebisnis_business_dev' AND TABLE_NAME='bp_audit'")->fetchAll(PDO::FETCH_COLUMN);
 foreach(['UPDATE','DELETE'] as $priv)if(in_array($priv,$q,true))$db->exec("REVOKE $priv ON pebisnis_business_dev.bp_audit FROM 'bp_web'@'%'");
 $q=$db->query("SELECT PRIVILEGE_TYPE FROM information_schema.TABLE_PRIVILEGES WHERE GRANTEE=\"'bp_web'@'%'\" AND TABLE_SCHEMA='pebisnis_business_dev' AND TABLE_NAME='bp_audit'")->fetchAll(PDO::FETCH_COLUMN);sort($q);
 if($q!==['INSERT','SELECT'])throw new RuntimeException('Unexpected audit grants');
 if((int)$db->query("SELECT COUNT(*) FROM mysql.user WHERE User='bp_migrator'")->fetchColumn()!==0)throw new RuntimeException('Migrator exists');
 echo "BP_SECURITY_GRANTS_PASS: dedicated audit append-only; no migrator; LIVE OFF\n";
}catch(Throwable $e){echo "FAIL ".get_class($e)."\n";exit(1);}
