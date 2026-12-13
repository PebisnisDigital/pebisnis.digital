<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
return new class extends Migration{
 public function up():void{
  \App\Support\Business\RuntimeGuard::install();
  if(PHP_SAPI!=='cli'||!app()->environment('business-development')||DB::connection()->getDatabaseName()!=='pebisnis_business_dev'||getenv('BUSINESS_SCHEMA_INSTALL')!=='1')throw new RuntimeException('Business development only');
  if((int)DB::selectOne("SELECT COUNT(*) AS n FROM information_schema.tables WHERE table_schema=DATABASE() AND LEFT(table_name,3)='v2_'")->n!==0)throw new RuntimeException('Existing V2 forbidden');
  foreach([
   "CREATE TABLE bp_cs_thread (business_id CHAR(36) NOT NULL, bot_id CHAR(36) NOT NULL, id CHAR(36) NOT NULL, telegram_user_id BIGINT UNSIGNED NOT NULL, private_chat_id BIGINT UNSIGNED NOT NULL, display_name VARCHAR(200) NOT NULL, status ENUM('OPEN','WAITING','CLOSED') NOT NULL DEFAULT 'OPEN', unread INT UNSIGNED NOT NULL DEFAULT 0, updated_at DATETIME(6) NOT NULL, PRIMARY KEY(business_id,bot_id,id), UNIQUE KEY bp_cs_identity(business_id,bot_id,telegram_user_id), KEY bp_cs_inbox(status,updated_at), FOREIGN KEY(business_id,bot_id) REFERENCES bp_bot(business_id,id), CHECK(telegram_user_id=private_chat_id))",
   "CREATE TABLE bp_cs_message (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, business_id CHAR(36) NOT NULL, bot_id CHAR(36) NOT NULL, thread_id CHAR(36) NOT NULL, direction ENUM('IN','OUT') NOT NULL, kind ENUM('TEXT','PHOTO','DOCUMENT','UNSUPPORTED','HELP') NOT NULL, body TEXT NOT NULL, file_id VARCHAR(512) NULL, update_id BIGINT UNSIGNED NULL, telegram_message_id BIGINT UNSIGNED NULL, request_id CHAR(36) NULL, delivery ENUM('RECEIVED','SIMULATED') NOT NULL, created_at DATETIME(6) NOT NULL, UNIQUE KEY bp_cs_update(business_id,bot_id,update_id), UNIQUE KEY bp_cs_request(business_id,bot_id,request_id), KEY bp_cs_history(business_id,bot_id,thread_id,id), FOREIGN KEY(business_id,bot_id,thread_id) REFERENCES bp_cs_thread(business_id,bot_id,id), CHECK((direction='IN' AND delivery='RECEIVED' AND update_id IS NOT NULL AND request_id IS NULL) OR (direction='OUT' AND delivery='SIMULATED' AND update_id IS NULL AND request_id IS NOT NULL)))",
   "CREATE TABLE bp_cs_template (id CHAR(36) PRIMARY KEY, title VARCHAR(100) NOT NULL, body TEXT NOT NULL, active TINYINT(1) NOT NULL DEFAULT 1, updated_at DATETIME(6) NOT NULL)"
  ] as $sql)DB::statement($sql." ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
  $at=now('UTC');DB::table('bp_cs_template')->insert([
   ['id'=>'d1a8b6a0-6000-4000-8000-000000000001','title'=>'Materi 24 jam','body'=>'Materi gratis tersedia selama 24 jam. Untuk akses lengkap, silakan gunakan menu pembelian di bot.','updated_at'=>$at],
   ['id'=>'d1a8b6a0-6000-4000-8000-000000000002','title'=>'Cek pembayaran','body'=>'Terima kasih. Kami akan memeriksa status pembayaran terlebih dahulu. Jangan kirim PIN, OTP atau kata sandi.','updated_at'=>$at],
   ['id'=>'d1a8b6a0-6000-4000-8000-000000000003','title'=>'Bantuan akses','body'=>'Mohon jelaskan kendala akses yang dialami. Kami bantu periksa.','updated_at'=>$at]
  ]);
 }
 public function down():void{throw new RuntimeException('Forward-only');}
};
