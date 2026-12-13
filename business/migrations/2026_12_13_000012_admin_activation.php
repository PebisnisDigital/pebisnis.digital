<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
return new class extends Migration{
 public function up():void{
  \App\Support\Business\RuntimeGuard::install();
  DB::statement("CREATE TABLE bp_admin_account (id TINYINT UNSIGNED PRIMARY KEY, email VARCHAR(190) NULL, password_hash VARCHAR(255) NULL, activated_at DATETIME(6) NULL, CHECK(id=1)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
  DB::table('bp_admin_account')->insert(['id'=>1]);
 }
 public function down():void{throw new RuntimeException('Forward-only');}
};
