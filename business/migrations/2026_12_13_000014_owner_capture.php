<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
return new class extends Migration{
 public function up():void{
  \App\Support\Business\RuntimeGuard::install();
  DB::statement("CREATE TABLE bp_owner_capture (id CHAR(36) PRIMARY KEY, business_id CHAR(36) NOT NULL, bot_id CHAR(36) NOT NULL, token_hash CHAR(64) NOT NULL UNIQUE, expected_user_id BIGINT UNSIGNED NULL, claimed_user_id BIGINT UNSIGNED NULL, claimed_username VARCHAR(32) NULL, status ENUM('PENDING','CLAIMED','APPROVED','REVOKED') NOT NULL DEFAULT 'PENDING', expires_at DATETIME(6) NOT NULL, claimed_at DATETIME(6) NULL, approval_expires_at DATETIME(6) NULL, approved_at DATETIME(6) NULL, created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6), INDEX(business_id,created_at), FOREIGN KEY(business_id,bot_id) REFERENCES bp_bot(business_id,id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
 }
 public function down():void{throw new RuntimeException('Forward-only');}
};
