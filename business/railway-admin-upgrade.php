<?php
declare(strict_types=1);
// Dedicated, temporary PRIVATE Railway service. Do not attach a domain or run in web startup.
if(PHP_SAPI!=='cli'||getenv('BP_ADMIN_UPGRADE_ONCE')!=='1'||getenv('APP_ENV')!=='business-development'||getenv('DB_DATABASE')!=='pebisnis_business_dev'||getenv('BUSINESS_SEND_LIVE')!=='0'||getenv('BUSINESS_PAYMENT_LIVE')!=='0'||getenv('APP_DEBUG')!=='false')exit(1);
$host=(string)getenv('DB_HOST');$marker=(string)getenv('BUSINESS_INSTANCE_ID');$migr=(string)getenv('BP_TEMP_MIGRATOR_PASSWORD');$root=(string)getenv('BP_TEMP_ROOT_PASSWORD');$web=(string)getenv('DB_PASSWORD');
if(!preg_match('/^[a-z0-9-]+\\.railway\\.internal$/D',$host)||!preg_match('/^[a-f0-9]{64}$/D',$marker)||!preg_match('/^[a-f0-9]{64}$/D',$migr)||$root===''||$web===''||getenv('DB_USERNAME')!=='bp_web')exit(1);
$dsn='mysql:host='.$host.';port=3306;dbname=pebisnis_business_dev;charset=utf8mb4';
$db=null;$proc=null;$created=false;$testPassword=null;$failed=false;$step='initial guard';
function ck(bool $ok,string $label):void{if(!$ok)throw new RuntimeException($label);echo "PASS $label\n";}
function request(string $path,array &$jar,string $method='GET',array $form=[]):array{
 $headers=['Host: localhost','X-Forwarded-Proto: https','Accept: text/html'];if($jar)$headers[]='Cookie: '.implode('; ',array_map(fn($k,$v)=>$k.'='.$v,array_keys($jar),$jar));
 $body='';if($method==='POST'){$headers[]='Content-Type: application/x-www-form-urlencoded';$body=http_build_query($form);}
 $ctx=stream_context_create(['http'=>['method'=>$method,'header'=>implode("\r\n",$headers),'content'=>$body,'ignore_errors'=>true,'follow_location'=>0,'timeout'=>20]]);
 $f=@fopen('http://127.0.0.1:8081'.$path,'rb',false,$ctx);if(!$f)return [0,'',[]];$h=stream_get_meta_data($f)['wrapper_data']??[];$b=stream_get_contents($f);fclose($f);$status=0;
 foreach($h as $line){if(preg_match('/^HTTP\/\S+\s+(\d{3})/',$line,$m))$status=(int)$m[1];if(preg_match('/^Set-Cookie:\s*([^=;]+)=([^;]*)/i',$line,$m))$jar[$m[1]]=$m[2];}
 return [$status,(string)$b,$h];
}
function csrf(string $html):string{if(!preg_match('/name="_token"\s+value="([^"]+)"/',$html,$m))throw new RuntimeException('Missing CSRF');return html_entity_decode($m[1],ENT_QUOTES);}
try{
 $db=new PDO($dsn,'root',$root,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_TIMEOUT=>5]);
 ck(hash_equals(hash('sha256',$marker),(string)$db->query('SELECT instance_hash FROM bp_environment WHERE id=1')->fetchColumn()),'dedicated DB marker');
 ck((int)$db->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND LEFT(table_name,3)='v2_'")->fetchColumn()===0,'no retired V2 tables');
 $count=(int)$db->query('SELECT COUNT(*) FROM bp_migrations')->fetchColumn();
 if($count===11){
  $step='schema upgrade';
  ck((int)$db->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE()")->fetchColumn()===38,'expected schema before upgrade');
  ck((int)$db->query("SELECT COUNT(*) FROM mysql.user WHERE User='bp_migrator'")->fetchColumn()===0,'no existing migrator');
  $db->exec("CREATE USER 'bp_migrator'@'%' IDENTIFIED BY ".$db->quote($migr));$created=true;
  $db->exec("GRANT ALL PRIVILEGES ON pebisnis_business_dev.* TO 'bp_migrator'@'%'");
  putenv('DB_USERNAME=bp_migrator');putenv('DB_PASSWORD='.$migr);putenv('BUSINESS_SCHEMA_INSTALL=1');
  foreach(['BP_TEMP_ROOT_PASSWORD','BP_TEMP_MIGRATOR_PASSWORD','BP_ADMIN_UPGRADE_ONCE'] as $k)putenv($k);
  passthru('php /var/www/html/artisan business:install-schema',$rc);ck($rc===0,'admin schema migration');
  $db->exec("GRANT SELECT, UPDATE ON pebisnis_business_dev.bp_admin_account TO 'bp_web'@'%'");
  $db->exec("DROP USER 'bp_migrator'@'%'");$created=false;
 }else ck($count===12,'schema already upgraded');
 ck((int)$db->query('SELECT COUNT(*) FROM bp_migrations')->fetchColumn()===12,'12 migrations');
 ck((int)$db->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE()")->fetchColumn()===39,'39 tables');
 ck((int)$db->query("SELECT COUNT(*) FROM bp_admin_account WHERE id=1 AND activated_at IS NULL AND password_hash IS NULL")->fetchColumn()===1,'unused admin slot');
 foreach(['BP_TEMP_ROOT_PASSWORD','BP_TEMP_MIGRATOR_PASSWORD','BP_ADMIN_UPGRADE_ONCE','BUSINESS_SCHEMA_INSTALL','BUSINESS_ADMIN_PASSWORD_HASH'] as $k)putenv($k);
 putenv('DB_USERNAME=bp_web');putenv('DB_PASSWORD='.$web);
 $testToken=bin2hex(random_bytes(32));$testPassword=bin2hex(random_bytes(24));putenv('BUSINESS_ADMIN_SETUP_MODE=1');putenv('BUSINESS_ADMIN_SETUP_HASH='.hash('sha256',$testToken));putenv('BUSINESS_ADMIN_SETUP_EXPIRY='.(time()+600));
 $step='private HTTP test';
 $proc=proc_open(['php','-S','127.0.0.1:8081','-t','/var/www/html/public'],[0=>['file','/dev/null','r'],1=>['file','/tmp/bp-admin-test.log','w'],2=>['file','/tmp/bp-admin-test.log','a']],$pipes,'/var/www/html');
 ck(is_resource($proc),'private HTTP server');
 $jar=[];for($i=0;$i<15;$i++){[$s]=request('/up',$jar);if($s===200)break;usleep(300000);}ck($s===200,'HTTP readiness');
 [$s,$html]=request('/admin',$jar);ck($s===302,'anonymous admin denied');
 [$s,$html]=request('/admin/aktivasi',$jar);ck($s===200,'activation page');
 [$s]=request('/admin/aktivasi',$jar,'POST',['setup_token'=>$testToken,'password'=>$testPassword,'password_confirmation'=>$testPassword]);ck($s===419,'activation CSRF');
 [$s]=request('/admin/aktivasi',$jar,'POST',['_token'=>csrf($html),'setup_token'=>str_repeat('a',64),'password'=>$testPassword,'password_confirmation'=>$testPassword]);ck($s===403,'invalid activation token denied');
 [$s,$html]=request('/admin/aktivasi',$jar);ck($s===200,'activation still available');
 [$s]=request('/admin/aktivasi',$jar,'POST',['_token'=>csrf($html),'setup_token'=>$testToken,'password'=>$testPassword,'password_confirmation'=>$testPassword]);ck($s===302,'set password with one-time token');
 [$s]=request('/admin/aktivasi',$jar);ck($s===404,'activation locked after use');
 [$s,$html,$heads]=request('/login',$jar);ck($s===200,'login form status '.$s);
 $cookieLines=implode("\n",array_filter($heads,fn($h)=>stripos($h,'Set-Cookie: pebisnis_business_session=')===0));
 ck(stripos($cookieLines,'secure')!==false&&stripos($cookieLines,'httponly')!==false&&stripos($cookieLines,'samesite=lax')!==false,'secure HttpOnly SameSite session cookie');
 $before=$jar;[$s]=request('/login',$jar,'POST',['_token'=>csrf($html),'email'=>getenv('BUSINESS_ADMIN_EMAIL'),'password'=>'invalid-fixture-password']);ck($s===422,'wrong password denied status '.$s);
 [$s,$html]=request('/login',$jar);ck($s===200,'login retry form');
 [$s]=request('/login',$jar,'POST',['_token'=>csrf($html),'email'=>getenv('BUSINESS_ADMIN_EMAIL'),'password'=>$testPassword]);ck($s===302,'valid password login status '.$s);
 [$s]=request('/admin',$before);ck($s===302,'prelogin session cannot access admin');
 $menus=['dashboard','saya','mitra','tambah','materi','lisensi','bot','statistik','pendapatan','pembayaran','cs','scheduler','monitor','pengaturan','member','transaksi','kalender','riwayat','broadcast','followup'];
 foreach($menus as $menu){[$s,$html]=request('/admin?menu='.$menu,$jar);ck($s===200&&str_contains($html,'SUPERADMIN'),'admin menu '.$menu.' status '.$s);}
 [$s,$html]=request('/admin',$jar);ck($s===200,'dashboard session');
 [$s]=request('/logout',$jar,'POST',[]);ck($s===419,'logout CSRF');
 $old=$jar;[$s]=request('/logout',$jar,'POST',['_token'=>csrf($html)]);ck($s===302,'logout');
 [$s]=request('/admin',$jar);ck($s===302,'logged out denied');
 [$s]=request('/admin',$old);ck($s===302,'old session invalidated');
 $step='test complete';
}catch(Throwable $x){$failed=true;fwrite(STDERR,"BP_ADMIN_TEST_FAILED at ".$step.": ".($x instanceof RuntimeException?$x->getMessage():get_class($x))."\n");}
finally{
 if(is_resource($proc)){proc_terminate($proc);proc_close($proc);}
 if($created&&$db){try{$db->exec("DROP USER 'bp_migrator'@'%'");}catch(Throwable){$failed=true;}}
 if($db&&is_string($testPassword)){
  try{$h=$db->query('SELECT password_hash FROM bp_admin_account WHERE id=1')->fetchColumn();if(is_string($h)&&password_verify($testPassword,$h)){$db->prepare('UPDATE bp_admin_account SET email=NULL,password_hash=NULL,activated_at=NULL WHERE id=1 AND password_hash=?')->execute([$h]);}ck((int)$db->query('SELECT COUNT(*) FROM bp_admin_account WHERE id=1 AND activated_at IS NULL AND password_hash IS NULL')->fetchColumn()===1,'synthetic admin removed; activation unclaimed');}catch(Throwable){$failed=true;}
 }
 if($failed&&is_readable('/tmp/bp-admin-test.log')){ $log=file_get_contents('/tmp/bp-admin-test.log'); if(preg_match_all('/(?:production|business-development)\\.ERROR: ([^\\r\\n]{1,180})/',$log,$m)) {foreach($m[1] as $line){if(preg_match('/syntax error|unexpected|Unmatched|undefined variable/i',$line))echo 'View diagnostic: '.substr($line,0,120)."\n";}} }
 @unlink('/tmp/bp-admin-test.log');
}
if($failed)exit(1);echo "BP_ADMIN_STAGE05_PASS: 20 admin menus; setup, login, logout and session checks; no live operations\n";
