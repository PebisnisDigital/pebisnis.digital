<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
return new class extends Migration{
 public function up():void{
  \App\Support\Business\RuntimeGuard::install();
  DB::statement("CREATE TABLE bp_content_import (id CHAR(36) PRIMARY KEY,nonce_hash CHAR(64) NOT NULL UNIQUE,body MEDIUMTEXT NOT NULL,state ENUM('DRAFT','IMPORTED') NOT NULL,expires_at DATETIME(6) NOT NULL,created_at DATETIME(6) NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
  DB::statement("CREATE TABLE bp_content_url (catalog_id CHAR(36) NOT NULL,episode SMALLINT UNSIGNED NOT NULL,revision INT UNSIGNED NOT NULL,image_url VARCHAR(2048) NOT NULL,import_id CHAR(36) NOT NULL,fingerprint CHAR(64) NOT NULL,PRIMARY KEY(catalog_id,episode,revision),FOREIGN KEY(catalog_id,episode,revision) REFERENCES bp_episode(catalog_id,episode,revision),FOREIGN KEY(import_id) REFERENCES bp_content_import(id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
  DB::statement("CREATE TABLE bp_content_schedule (business_id CHAR(36) NOT NULL,bot_id CHAR(36) NOT NULL,hour_wib TINYINT UNSIGNED NOT NULL,enabled TINYINT(1) NOT NULL,PRIMARY KEY(business_id,bot_id),FOREIGN KEY(business_id,bot_id) REFERENCES bp_bot(business_id,id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
  DB::statement("CREATE TABLE bp_content_delivery (business_id CHAR(36) NOT NULL,member_id CHAR(36) NOT NULL,bot_id CHAR(36) NOT NULL,catalog_id CHAR(36) NOT NULL,episode SMALLINT UNSIGNED NOT NULL,revision INT UNSIGNED NOT NULL,simulated_at DATETIME(6) NOT NULL,delete_due_at DATETIME(6) NOT NULL,deleted_at DATETIME(6) NULL,PRIMARY KEY(business_id,member_id,episode),INDEX(business_id,delete_due_at),FOREIGN KEY(business_id,member_id) REFERENCES bp_member(business_id,id),FOREIGN KEY(business_id,bot_id) REFERENCES bp_bot(business_id,id),FOREIGN KEY(catalog_id,episode,revision) REFERENCES bp_episode(catalog_id,episode,revision)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
 }
 public function down():void{throw new RuntimeException('Forward-only');}
};
