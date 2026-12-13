<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
return new class extends Migration{
 public function up():void{
  \App\Support\Business\RuntimeGuard::install();
  if(PHP_SAPI!=='cli'||!app()->environment('business-development')||DB::connection()->getDatabaseName()!=='pebisnis_business_dev'||getenv('BUSINESS_SCHEMA_INSTALL')!=='1')throw new RuntimeException('Business development only');
  if((int)DB::selectOne("SELECT COUNT(*) AS n FROM information_schema.tables WHERE table_schema=DATABASE() AND LEFT(table_name,3)='v2_'")->n!==0)throw new RuntimeException('Existing V2 forbidden');
  foreach([
   "CREATE TABLE bp_sandbox_buyer (business_id CHAR(36) NOT NULL, id CHAR(36) NOT NULL, catalog_id CHAR(36) NOT NULL, status ENUM('FREE','PENDING','PAID') NOT NULL DEFAULT 'FREE', daily_enabled TINYINT(1) NOT NULL DEFAULT 1, followup_enabled TINYINT(1) NOT NULL DEFAULT 0, created_at DATETIME(6) NOT NULL, PRIMARY KEY(business_id,id), UNIQUE KEY bp_sb_scope(business_id,id,catalog_id), FOREIGN KEY(business_id,catalog_id) REFERENCES bp_license(business_id,catalog_id))",
   "CREATE TABLE bp_sandbox_order (business_id CHAR(36) NOT NULL, id CHAR(36) NOT NULL, buyer_id CHAR(36) NOT NULL, catalog_id CHAR(36) NOT NULL, offer_id CHAR(36) NOT NULL, price_revision INT UNSIGNED NOT NULL, currency ENUM('IDR','XTR') NOT NULL, amount BIGINT UNSIGNED NOT NULL, status ENUM('PENDING','PAID','EXPIRED') NOT NULL DEFAULT 'PENDING', created_at DATETIME(6) NOT NULL, expires_at DATETIME(6) NOT NULL, paid_at DATETIME(6) NULL, PRIMARY KEY(business_id,id), UNIQUE KEY bp_sb_buyer_order(business_id,buyer_id), UNIQUE KEY bp_sb_order_scope(business_id,id,buyer_id,catalog_id), FOREIGN KEY(business_id,buyer_id,catalog_id) REFERENCES bp_sandbox_buyer(business_id,id,catalog_id), FOREIGN KEY(business_id,offer_id,catalog_id) REFERENCES bp_offer(business_id,id,catalog_id), FOREIGN KEY(business_id,offer_id,price_revision) REFERENCES bp_price(business_id,offer_id,revision), CHECK(amount>0))",
   "CREATE TABLE bp_sandbox_ledger (business_id CHAR(36) NOT NULL, order_id CHAR(36) NOT NULL, event_id CHAR(36) NOT NULL UNIQUE, currency ENUM('IDR','XTR') NOT NULL, amount BIGINT UNSIGNED NOT NULL, recorded_at DATETIME(6) NOT NULL, PRIMARY KEY(business_id,order_id), FOREIGN KEY(business_id,order_id) REFERENCES bp_sandbox_order(business_id,id), CHECK(amount>0))",
   "CREATE TABLE bp_sandbox_entitlement (business_id CHAR(36) NOT NULL, buyer_id CHAR(36) NOT NULL, catalog_id CHAR(36) NOT NULL, order_id CHAR(36) NOT NULL, granted_at DATETIME(6) NOT NULL, PRIMARY KEY(business_id,buyer_id,catalog_id), FOREIGN KEY(business_id,order_id,buyer_id,catalog_id) REFERENCES bp_sandbox_order(business_id,id,buyer_id,catalog_id))",
   "CREATE TABLE bp_sandbox_magic (business_id CHAR(36) NOT NULL, buyer_id CHAR(36) NOT NULL, catalog_id CHAR(36) NOT NULL, token_hash CHAR(64) NOT NULL UNIQUE, expires_at DATETIME(6) NOT NULL, used_at DATETIME(6) NULL, PRIMARY KEY(business_id,buyer_id,catalog_id), FOREIGN KEY(business_id,buyer_id,catalog_id) REFERENCES bp_sandbox_entitlement(business_id,buyer_id,catalog_id))"
  ] as $sql)DB::statement($sql." ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
 }
 public function down():void{throw new RuntimeException('Forward-only');}
};
