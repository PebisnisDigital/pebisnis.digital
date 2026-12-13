<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
return new class extends Migration{
 public function up():void{
  \App\Support\Business\RuntimeGuard::install();
  DB::statement("CREATE TABLE bp_manual_invoice (business_id CHAR(36) NOT NULL,id CHAR(36) NOT NULL UNIQUE,request_key VARCHAR(100) NOT NULL,catalog_id CHAR(36) NOT NULL,offer_id CHAR(36) NOT NULL,price_revision INT UNSIGNED NOT NULL,amount BIGINT UNSIGNED NOT NULL,bank_snapshot JSON NOT NULL,token_hash CHAR(64) NOT NULL UNIQUE,status ENUM('WAITING_PROOF','PENDING','APPROVED','REJECTED','EXPIRED') NOT NULL,created_at DATETIME(6) NOT NULL,expires_at DATETIME(6) NOT NULL,proof_hash CHAR(64) NULL,reference_hash CHAR(64) NULL,proof_encrypted MEDIUMTEXT NULL,submitted_at DATETIME(6) NULL,review_actor VARCHAR(40) NULL,reviewed_at DATETIME(6) NULL,review_token_hash CHAR(64) NULL UNIQUE,review_bot CHAR(36) NULL,review_uid BIGINT UNSIGNED NULL,review_expires DATETIME(6) NULL,review_used_at DATETIME(6) NULL,access_state ENUM('LOCKED','AWAITING_STAGE15') NOT NULL DEFAULT 'LOCKED',PRIMARY KEY(business_id,id),UNIQUE(business_id,request_key),UNIQUE(business_id,proof_hash),UNIQUE(business_id,reference_hash),FOREIGN KEY(business_id,offer_id,catalog_id) REFERENCES bp_offer(business_id,id,catalog_id),FOREIGN KEY(business_id,offer_id,price_revision) REFERENCES bp_price(business_id,offer_id,revision),FOREIGN KEY(business_id,review_bot) REFERENCES bp_bot(business_id,id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
  DB::statement("CREATE TABLE bp_bank_change_draft (business_id CHAR(36) PRIMARY KEY,bot_id CHAR(36) NULL,actor VARCHAR(40) NOT NULL,bank_name VARCHAR(100) NOT NULL,bank_holder VARCHAR(160) NOT NULL,account_encrypted TEXT NOT NULL,base_hash CHAR(64) NOT NULL,nonce_hash CHAR(64) NOT NULL,expires_at DATETIME(6) NOT NULL,FOREIGN KEY(business_id) REFERENCES bp_business(id),FOREIGN KEY(business_id,bot_id) REFERENCES bp_bot(business_id,id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
 }
 public function down():void{throw new RuntimeException('Forward-only');}
};
