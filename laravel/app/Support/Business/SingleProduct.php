<?php
declare(strict_types=1);
namespace App\Support\Business;
use Illuminate\Support\Facades\DB;
final class SingleProduct{
 public const ID='5ce08925-d516-4d72-a2ee-10ca7a6dd301';
 public const SLUG='pebisnis-original-365';
 public const EPISODES=365;
 public static function matches(string $id):bool{return $id===self::ID;}
 public static function require(string $id):void{abort_unless(self::matches($id),422,'Hanya produk pusat Pebisnis Digital.');}
 public static function exists():bool{return DB::table('bp_catalog')->where(['id'=>self::ID,'slug'=>self::SLUG,'expected_episodes'=>self::EPISODES,'source'=>'ORIGINAL_V1'])->exists();}
}
