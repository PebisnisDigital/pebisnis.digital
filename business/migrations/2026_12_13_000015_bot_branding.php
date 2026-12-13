<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
return new class extends Migration{
 public function up():void{
  \App\Support\Business\RuntimeGuard::install();
  DB::statement("CREATE TABLE bp_bot_branding (business_id CHAR(36) NOT NULL, bot_id CHAR(36) NOT NULL, confirmed JSON NULL, draft JSON NULL, draft_actor VARCHAR(40) NULL, nonce_hash CHAR(64) NULL, expires_at DATETIME(6) NULL, revision INT UNSIGNED NOT NULL DEFAULT 0, last_update_id BIGINT UNSIGNED NULL, last_event_at DATETIME(6) NULL, updated_at DATETIME(6) NOT NULL, PRIMARY KEY(business_id,bot_id), FOREIGN KEY(business_id,bot_id) REFERENCES bp_bot(business_id,id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
 }
 public function down():void{throw new RuntimeException('Forward-only');}
};
