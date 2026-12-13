<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
return new class extends Migration{
 public function up():void{
  \App\Support\Business\RuntimeGuard::install();
  if(PHP_SAPI!=='cli'||!app()->environment('business-development')||DB::connection()->getDatabaseName()!=='pebisnis_business_dev'||getenv('BUSINESS_SCHEMA_INSTALL')!=='1')throw new RuntimeException('Business development only');
  if((int)DB::selectOne("SELECT COUNT(*) AS n FROM information_schema.tables WHERE table_schema=DATABASE() AND LEFT(table_name,3)='v2_'")->n!==0)throw new RuntimeException('Existing V2 forbidden');
  DB::statement("CREATE TABLE bp_catalog_source (catalog_id CHAR(36) NOT NULL, episode SMALLINT UNSIGNED NOT NULL, revision INT UNSIGNED NOT NULL, source_workspace_id CHAR(36) NOT NULL, source_post_id CHAR(36) NOT NULL, source_revision_id CHAR(36) NOT NULL, image_path VARCHAR(500) NOT NULL, manifest_sha256 CHAR(64) NOT NULL, media_bytes INT UNSIGNED NOT NULL, PRIMARY KEY(catalog_id,episode,revision), FOREIGN KEY(catalog_id,episode,revision) REFERENCES bp_episode(catalog_id,episode,revision)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
 }
 public function down():void{throw new RuntimeException('Forward-only');}
};
