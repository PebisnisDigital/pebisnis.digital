<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
return new class extends Migration{
 public function up():void{
  \App\Support\Business\RuntimeGuard::install();
  DB::statement("CREATE TABLE bp_buyer_access (business_id CHAR(36) NOT NULL,id CHAR(36) NOT NULL UNIQUE,bot_id CHAR(36) NOT NULL,telegram_user_id BIGINT UNSIGNED NOT NULL,catalog_id CHAR(36) NOT NULL,source_kind ENUM('MANUAL','QRIS') NOT NULL,source_invoice CHAR(36) NOT NULL,status ENUM('GRANTED','REVOKED') NOT NULL,granted_at DATETIME(6) NOT NULL,revoked_at DATETIME(6) NULL,token_hash CHAR(64) NULL UNIQUE,token_expires DATETIME(6) NULL,used_at DATETIME(6) NULL,session_expires DATETIME(6) NULL,PRIMARY KEY(business_id,id),UNIQUE(business_id,telegram_user_id,catalog_id),FOREIGN KEY(business_id,bot_id) REFERENCES bp_bot(business_id,id),FOREIGN KEY(catalog_id) REFERENCES bp_catalog(id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
  DB::statement("CREATE TABLE bp_invoice_buyer (business_id CHAR(36) NOT NULL,source_kind ENUM('MANUAL','QRIS') NOT NULL,invoice_id CHAR(36) NOT NULL,bot_id CHAR(36) NOT NULL,telegram_user_id BIGINT UNSIGNED NOT NULL,claimed_at DATETIME(6) NOT NULL,access_id CHAR(36) NULL,PRIMARY KEY(business_id,source_kind,invoice_id),FOREIGN KEY(business_id,bot_id) REFERENCES bp_bot(business_id,id),FOREIGN KEY(business_id,access_id) REFERENCES bp_buyer_access(business_id,id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
 }
 public function down():void{throw new RuntimeException('Forward-only');}
};
