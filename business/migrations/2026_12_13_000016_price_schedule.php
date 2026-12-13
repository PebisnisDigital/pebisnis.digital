<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
return new class extends Migration{
 public function up():void{
  \App\Support\Business\RuntimeGuard::install();
  DB::statement("ALTER TABLE bp_price MODIFY changed_by BIGINT UNSIGNED NULL");
  DB::statement("CREATE TABLE bp_price_schedule_draft (business_id CHAR(36) NOT NULL, currency ENUM('IDR','XTR') NOT NULL, actor VARCHAR(40) NOT NULL, bot_id CHAR(36) NULL, base_offer CHAR(36) NULL, base_revision INT UNSIGNED NOT NULL, normal_amount BIGINT UNSIGNED NOT NULL, promo_amount BIGINT UNSIGNED NULL, promo_start DATETIME(6) NULL, promo_end DATETIME(6) NULL, nonce_hash CHAR(64) NOT NULL, expires_at DATETIME(6) NOT NULL, PRIMARY KEY(business_id,currency), FOREIGN KEY(business_id) REFERENCES bp_business(id), FOREIGN KEY(business_id,bot_id) REFERENCES bp_bot(business_id,id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
 }
 public function down():void{throw new RuntimeException('Forward-only');}
};
