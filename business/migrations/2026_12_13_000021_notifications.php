<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
return new class extends Migration{
 public function up():void{
  \App\Support\Business\RuntimeGuard::install();
  DB::statement("CREATE TABLE bp_notify_setting (business_id CHAR(36) NOT NULL, event_key VARCHAR(32) NOT NULL, enabled TINYINT(1) NOT NULL, hour_wib TINYINT UNSIGNED NOT NULL DEFAULT 7, updated_at DATETIME(6) NOT NULL, PRIMARY KEY(business_id,event_key), FOREIGN KEY(business_id) REFERENCES bp_business(id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
  DB::statement("CREATE TABLE bp_notify_job (business_id CHAR(36) NOT NULL,id CHAR(36) NOT NULL,bot_id CHAR(36) NOT NULL,recipient BIGINT UNSIGNED NOT NULL,role ENUM('OWNER','CUSTOMER') NOT NULL,event_key VARCHAR(32) NOT NULL,event_hash CHAR(64) NOT NULL,body TEXT NOT NULL,state ENUM('QUEUED','RETRY','SIMULATED','FAILED','SKIPPED') NOT NULL,attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,due_at DATETIME(6) NOT NULL,created_at DATETIME(6) NOT NULL,PRIMARY KEY(business_id,id),UNIQUE(business_id,event_hash),INDEX(business_id,state,due_at),FOREIGN KEY(business_id,bot_id) REFERENCES bp_bot(business_id,id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
  DB::statement("CREATE TABLE bp_notify_log (business_id CHAR(36) NOT NULL,job_id CHAR(36) NOT NULL,attempt TINYINT UNSIGNED NOT NULL,result VARCHAR(24) NOT NULL,created_at DATETIME(6) NOT NULL,PRIMARY KEY(business_id,job_id,attempt),FOREIGN KEY(business_id,job_id) REFERENCES bp_notify_job(business_id,id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
 }
 public function down():void{throw new RuntimeException('Forward-only');}
};
