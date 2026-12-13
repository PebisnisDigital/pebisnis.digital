<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
return new class extends Migration{
 public function up():void{
  \App\Support\Business\RuntimeGuard::install();
  if(PHP_SAPI!=='cli'||!app()->environment('business-development')||DB::connection()->getDatabaseName()!=='pebisnis_business_dev'||getenv('BUSINESS_SCHEMA_INSTALL')!=='1')throw new RuntimeException('Business development only');
  if((int)DB::selectOne("SELECT COUNT(*) AS n FROM information_schema.tables WHERE table_schema=DATABASE() AND LEFT(table_name,3)='v2_'")->n!==0)throw new RuntimeException('Existing V2 forbidden');
  DB::statement("CREATE TABLE bp_sb_report (business_id CHAR(36) NOT NULL, period ENUM('daily','weekly','monthly') NOT NULL, period_start DATETIME NOT NULL, period_end DATETIME NOT NULL, payload JSON NOT NULL, preview_text TEXT NOT NULL, generated_at DATETIME(6) NOT NULL, virtual_at DATETIME(6) NOT NULL, PRIMARY KEY(business_id,period,period_start), FOREIGN KEY(business_id) REFERENCES bp_business(id), CHECK(period_end>period_start)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
 }
 public function down():void{throw new RuntimeException('Forward-only');}
};
