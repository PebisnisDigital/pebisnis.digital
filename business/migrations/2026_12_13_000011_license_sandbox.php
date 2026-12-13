<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
return new class extends Migration{
 public function up():void{
  \App\Support\Business\RuntimeGuard::install();
  if(PHP_SAPI!=='cli'||!app()->environment('business-development')||DB::connection()->getDatabaseName()!=='pebisnis_business_dev'||getenv('BUSINESS_SCHEMA_INSTALL')!=='1')throw new RuntimeException('Business development only');
  if((int)DB::selectOne("SELECT COUNT(*) AS n FROM information_schema.tables WHERE table_schema=DATABASE() AND LEFT(table_name,3)='v2_'")->n!==0)throw new RuntimeException('Existing V2 forbidden');
  foreach([
   "CREATE TABLE bp_sb_license_plan (id CHAR(36) PRIMARY KEY, name VARCHAR(120) NOT NULL, days SMALLINT UNSIGNED NOT NULL, amount BIGINT UNSIGNED NOT NULL, active TINYINT(1) NOT NULL DEFAULT 1, CHECK(days BETWEEN 1 AND 3650), CHECK(amount>0))",
   "CREATE TABLE bp_sb_license_term (business_id CHAR(36) NOT NULL, catalog_id CHAR(36) NOT NULL, starts_at DATETIME(6) NOT NULL, expires_at DATETIME(6) NOT NULL, suspended TINYINT(1) NOT NULL DEFAULT 0, PRIMARY KEY(business_id,catalog_id), FOREIGN KEY(business_id,catalog_id) REFERENCES bp_license(business_id,catalog_id), CHECK(expires_at>starts_at))",
   "CREATE TABLE bp_sb_license_order (business_id CHAR(36) NOT NULL, id CHAR(36) NOT NULL, catalog_id CHAR(36) NOT NULL, plan_id CHAR(36) NOT NULL, plan_name VARCHAR(120) NOT NULL, days SMALLINT UNSIGNED NOT NULL, amount BIGINT UNSIGNED NOT NULL, status ENUM('PENDING','PAID') NOT NULL DEFAULT 'PENDING', created_at DATETIME(6) NOT NULL, expires_at DATETIME(6) NOT NULL, paid_at DATETIME(6) NULL, previous_expiry DATETIME(6) NULL, new_expiry DATETIME(6) NULL, PRIMARY KEY(business_id,id), FOREIGN KEY(business_id,catalog_id) REFERENCES bp_license(business_id,catalog_id), FOREIGN KEY(plan_id) REFERENCES bp_sb_license_plan(id), CHECK(amount>0), CHECK(days BETWEEN 1 AND 3650))",
   "CREATE TABLE bp_sb_license_reminder (business_id CHAR(36) NOT NULL, catalog_id CHAR(36) NOT NULL, expires_at DATETIME(6) NOT NULL, milestone ENUM('D7','D3','D1','EXPIRED') NOT NULL, preview_text TEXT NOT NULL, virtual_at DATETIME(6) NOT NULL, PRIMARY KEY(business_id,catalog_id,expires_at,milestone), FOREIGN KEY(business_id,catalog_id) REFERENCES bp_sb_license_term(business_id,catalog_id))"
  ] as $sql)DB::statement($sql." ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
 }
 public function down():void{throw new RuntimeException('Forward-only');}
};
