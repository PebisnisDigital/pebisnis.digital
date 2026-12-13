<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
return new class extends Migration{
 public function up():void{
  \App\Support\Business\RuntimeGuard::install();
  DB::statement("CREATE TABLE bp_partner_profile (business_id CHAR(36) PRIMARY KEY, contact_name VARCHAR(160) NOT NULL, whatsapp VARCHAR(20) NULL, telegram_username VARCHAR(32) NULL, telegram_phone VARCHAR(20) NULL, bot_name VARCHAR(128) NULL, bot_username VARCHAR(32) NULL UNIQUE, bot_telegram_id BIGINT UNSIGNED NULL UNIQUE, bot_token_encrypted TEXT NULL, bank_name VARCHAR(100) NULL, bank_holder VARCHAR(160) NULL, bank_account_encrypted TEXT NULL, qris_merchant VARCHAR(160) NULL, qris_key_encrypted TEXT NULL, qris_secret_encrypted TEXT NULL, initial_price BIGINT UNSIGNED NULL, updated_at DATETIME(6) NOT NULL, FOREIGN KEY(business_id) REFERENCES bp_business(id), CHECK(initial_price IS NULL OR initial_price>0)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
 }
 public function down():void{throw new RuntimeException('Forward-only');}
};
