<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
return new class extends Migration{
 public function up():void{
  \App\Support\Business\RuntimeGuard::install();
  DB::statement("CREATE TABLE bp_qris_invoice (business_id CHAR(36) NOT NULL,id CHAR(36) NOT NULL UNIQUE,request_key CHAR(36) NOT NULL,catalog_id CHAR(36) NOT NULL,offer_id CHAR(36) NOT NULL,price_revision INT UNSIGNED NOT NULL,account_hash CHAR(64) NOT NULL,credential_hash CHAR(64) NOT NULL,provider_id VARCHAR(80) NOT NULL UNIQUE,amount BIGINT UNSIGNED NOT NULL,total_amount BIGINT UNSIGNED NOT NULL,credit_amount BIGINT UNSIGNED NULL,admin_fee BIGINT UNSIGNED NULL,token_hash CHAR(64) NOT NULL UNIQUE,status ENUM('PENDING','PAID','EXPIRED','FAILED','REVIEW') NOT NULL,access_state ENUM('LOCKED','AWAITING_STAGE15') NOT NULL DEFAULT 'LOCKED',created_at DATETIME(6) NOT NULL,expires_at DATETIME(6) NOT NULL,paid_at DATETIME(6) NULL,PRIMARY KEY(business_id,id),UNIQUE(business_id,request_key),FOREIGN KEY(business_id,offer_id,catalog_id) REFERENCES bp_offer(business_id,id,catalog_id),FOREIGN KEY(business_id,offer_id,price_revision) REFERENCES bp_price(business_id,offer_id,revision)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
  DB::statement("CREATE TABLE bp_qris_mock_provider (business_id CHAR(36) NOT NULL,provider_id VARCHAR(80) NOT NULL UNIQUE,account_hash CHAR(64) NOT NULL,amount BIGINT UNSIGNED NOT NULL,total_amount BIGINT UNSIGNED NOT NULL,credit_amount BIGINT UNSIGNED NOT NULL,admin_fee BIGINT UNSIGNED NOT NULL,status ENUM('pending','success','expired','failed') NOT NULL,paid_at DATETIME(6) NULL,PRIMARY KEY(business_id,provider_id),FOREIGN KEY(business_id) REFERENCES bp_business(id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
 }
 public function down():void{throw new RuntimeException('Forward-only');}
};
