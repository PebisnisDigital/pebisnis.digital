<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
return new class extends Migration{
 public function up():void{
  \App\Support\Business\RuntimeGuard::install();
  if(PHP_SAPI!=='cli'||!app()->environment('business-development')||DB::connection()->getDatabaseName()!=='pebisnis_business_dev'||getenv('BUSINESS_SCHEMA_INSTALL')!=='1')throw new RuntimeException('Business development only');
  if((int)DB::selectOne("SELECT COUNT(*) AS n FROM information_schema.tables WHERE table_schema=DATABASE() AND LEFT(table_name,3)='v2_'")->n!==0)throw new RuntimeException('Existing V2 forbidden');
  DB::statement("ALTER TABLE bp_bot ADD connection_state ENUM('IDENTIFIED','CONNECTING','CONNECTED','REVIEW') NULL, ADD checked_at DATETIME(6) NULL, ADD pending_updates INT UNSIGNED NULL, ADD last_owner_update_at DATETIME(6) NULL");
 }
 public function down():void{throw new RuntimeException('Forward-only');}
};
