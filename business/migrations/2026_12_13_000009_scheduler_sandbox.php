<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
return new class extends Migration{
 public function up():void{
  \App\Support\Business\RuntimeGuard::install();
  if(PHP_SAPI!=='cli'||!app()->environment('business-development')||DB::connection()->getDatabaseName()!=='pebisnis_business_dev'||getenv('BUSINESS_SCHEMA_INSTALL')!=='1')throw new RuntimeException('Business development only');
  if((int)DB::selectOne("SELECT COUNT(*) AS n FROM information_schema.tables WHERE table_schema=DATABASE() AND LEFT(table_name,3)='v2_'")->n!==0)throw new RuntimeException('Existing V2 forbidden');
  foreach([
   "CREATE TABLE bp_sb_clock (business_id CHAR(36) PRIMARY KEY, virtual_at DATETIME(6) NOT NULL, FOREIGN KEY(business_id) REFERENCES bp_business(id))",
   "CREATE TABLE bp_sb_schedule (business_id CHAR(36) NOT NULL, buyer_id CHAR(36) NOT NULL, catalog_id CHAR(36) NOT NULL, bot_id CHAR(36) NOT NULL, origin ENUM('NEW','VERIFIED_MEMBER','VERIFIED_GROUP','UNKNOWN') NOT NULL, last_completed SMALLINT UNSIGNED NOT NULL, state ENUM('READY','HOLD','COMPLETE') NOT NULL, next_due_at DATETIME(6) NULL, followup_due_at DATETIME(6) NULL, followup_seq INT UNSIGNED NOT NULL DEFAULT 0, PRIMARY KEY(business_id,buyer_id), UNIQUE KEY bp_sb_schedule_scope(business_id,buyer_id,bot_id), FOREIGN KEY(business_id,buyer_id,catalog_id) REFERENCES bp_sandbox_buyer(business_id,id,catalog_id), FOREIGN KEY(business_id,bot_id) REFERENCES bp_bot(business_id,id), CHECK(last_completed<=365), CHECK(state<>'READY' OR (origin<>'UNKNOWN' AND next_due_at IS NOT NULL AND last_completed<365)))",
   "CREATE TABLE bp_sb_job (business_id CHAR(36) NOT NULL, buyer_id CHAR(36) NOT NULL, bot_id CHAR(36) NOT NULL, kind ENUM('EPISODE','FOLLOWUP') NOT NULL, seq INT UNSIGNED NOT NULL, state ENUM('PENDING','RETRY','SIMULATED','FAILED','CANCELLED') NOT NULL DEFAULT 'PENDING', due_at DATETIME(6) NOT NULL, attempts TINYINT UNSIGNED NOT NULL DEFAULT 0, sent_at DATETIME(6) NULL, PRIMARY KEY(business_id,buyer_id,kind,seq), KEY bp_sb_job_due(business_id,state,due_at), FOREIGN KEY(business_id,buyer_id,bot_id) REFERENCES bp_sb_schedule(business_id,buyer_id,bot_id), CHECK(seq>0))",
   "CREATE TABLE bp_sb_message (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, business_id CHAR(36) NOT NULL, buyer_id CHAR(36) NOT NULL, kind ENUM('EPISODE','FOLLOWUP') NOT NULL, seq INT UNSIGNED NOT NULL, part_no SMALLINT UNSIGNED NOT NULL, part_kind ENUM('IMAGE','TEXT','FOLLOWUP') NOT NULL, simulated_at DATETIME(6) NOT NULL, delete_due_at DATETIME(6) NULL, deleted_at DATETIME(6) NULL, UNIQUE KEY bp_sb_message_part(business_id,buyer_id,kind,seq,part_no), KEY bp_sb_delete_due(business_id,deleted_at,delete_due_at), FOREIGN KEY(business_id,buyer_id,kind,seq) REFERENCES bp_sb_job(business_id,buyer_id,kind,seq))",
   "CREATE TABLE bp_sb_delivery_log (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, business_id CHAR(36) NOT NULL, buyer_id CHAR(36) NOT NULL, bot_id CHAR(36) NOT NULL, event VARCHAR(40) NOT NULL, kind VARCHAR(16) NOT NULL, seq INT UNSIGNED NOT NULL, virtual_at DATETIME(6) NOT NULL, KEY bp_sb_log_scope(business_id,id), FOREIGN KEY(business_id,buyer_id,bot_id) REFERENCES bp_sb_schedule(business_id,buyer_id,bot_id))"
  ] as $sql)DB::statement($sql." ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
 }
 public function down():void{throw new RuntimeException('Forward-only');}
};
