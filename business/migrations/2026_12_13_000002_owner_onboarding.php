<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
return new class extends Migration{
 public function up():void{
  \App\Support\Business\RuntimeGuard::install();
  if(PHP_SAPI!=='cli'||!app()->environment('business-development')||DB::connection()->getDatabaseName()!=='pebisnis_business_dev'||getenv('BUSINESS_SCHEMA_INSTALL')!=='1')throw new RuntimeException('Business development only');
  if((int)DB::selectOne("SELECT COUNT(*) AS n FROM information_schema.tables WHERE table_schema=DATABASE() AND LEFT(table_name,3)='v2_'")->n!==0)throw new RuntimeException('Existing V2 forbidden');
  DB::statement("CREATE TABLE bp_owner_invite (id CHAR(36) PRIMARY KEY, business_id CHAR(36) NOT NULL, bot_id CHAR(36) NOT NULL, telegram_user_id BIGINT UNSIGNED NOT NULL, token_hash CHAR(64) NOT NULL UNIQUE, expires_at DATETIME(6) NOT NULL, used_at DATETIME(6) NULL, revoked_at DATETIME(6) NULL, created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6), INDEX bp_invite_scope(business_id,telegram_user_id), FOREIGN KEY(business_id,bot_id) REFERENCES bp_bot(business_id,id), FOREIGN KEY(business_id,telegram_user_id) REFERENCES bp_owner(business_id,telegram_user_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
 }
 public function down():void{throw new RuntimeException('Forward-only');}
};
