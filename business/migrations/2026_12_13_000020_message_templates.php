<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
return new class extends Migration{
 public function up():void{
  \App\Support\Business\RuntimeGuard::install();
  DB::statement("CREATE TABLE bp_message_template_revision (business_id CHAR(36) NOT NULL, template_key VARCHAR(24) NOT NULL, revision INT UNSIGNED NOT NULL, body TEXT NULL, default_version INT UNSIGNED NOT NULL, actor VARCHAR(40) NOT NULL, created_at DATETIME(6) NOT NULL, PRIMARY KEY(business_id,template_key,revision), FOREIGN KEY(business_id) REFERENCES bp_business(id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
  DB::statement("CREATE TABLE bp_message_template_draft (business_id CHAR(36) NOT NULL, template_key VARCHAR(24) NOT NULL, bot_id CHAR(36) NULL, actor VARCHAR(40) NOT NULL, body TEXT NULL, base_revision INT UNSIGNED NOT NULL, default_version INT UNSIGNED NOT NULL, nonce_hash CHAR(64) NOT NULL, expires_at DATETIME(6) NOT NULL, PRIMARY KEY(business_id,template_key), FOREIGN KEY(business_id) REFERENCES bp_business(id), FOREIGN KEY(business_id,bot_id) REFERENCES bp_bot(business_id,id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
 }
 public function down():void{throw new RuntimeException('Forward-only');}
};
