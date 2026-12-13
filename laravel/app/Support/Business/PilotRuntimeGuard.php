<?php
declare(strict_types=1);
namespace App\Support\Business;
final class PilotRuntimeGuard{
 // Reserved independent production identity. This cannot open any existing sandbox route.
 public static function configuration(array $e):bool{
  return ($e['APP_ENV']??null)==='business-pilot'&&($e['DB_DATABASE']??null)==='pebisnis_business_pilot'&&($e['DB_USERNAME']??null)==='bp_pilot_web'&&($e['APP_DEBUG']??null)==='false'&&($e['BUSINESS_SEND_LIVE']??null)==='0'&&($e['BUSINESS_PAYMENT_LIVE']??null)==='0'&&($e['BP_PILOT_PREFLIGHT']??null)==='1'&&is_string($e['BP_PILOT_INSTANCE_ID']??null)&&preg_match('/^[a-f0-9]{64}$/D',$e['BP_PILOT_INSTANCE_ID'])===1&&is_string($e['BP_PILOT_BUSINESS_ID']??null)&&\Illuminate\Support\Str::isUuid($e['BP_PILOT_BUSINESS_ID'])&&is_string($e['BP_PILOT_BOT_ID']??null)&&\Illuminate\Support\Str::isUuid($e['BP_PILOT_BOT_ID']);
 }
 public static function installer():bool{
  if(PHP_SAPI!=='cli'||getenv('BP_PILOT_SCHEMA_INSTALL')!=='1'||getenv('BUSINESS_SCHEMA_INSTALL')!=='1'||getenv('APP_ENV')!=='business-pilot'||getenv('DB_DATABASE')!=='pebisnis_business_pilot'||getenv('DB_USERNAME')!=='bp_pilot_migrator'||getenv('APP_DEBUG')!=='false'||getenv('BUSINESS_SEND_LIVE')!=='0'||getenv('BUSINESS_PAYMENT_LIVE')!=='0'||!preg_match('/^[a-f0-9]{64}$/D',(string)getenv('BP_PILOT_INSTANCE_ID'))||!app()->environment('business-pilot')||config('app.debug')!==false)return false;
  try{
   $db=\Illuminate\Support\Facades\DB::connection();if($db->getDatabaseName()!=='pebisnis_business_pilot')return false;
   $who=$db->selectOne('SELECT CURRENT_USER() AS account,DATABASE() AS db');if(($who->db??null)!=='pebisnis_business_pilot'||!str_starts_with((string)($who->account??''),'bp_pilot_migrator@'))return false;
   $marker=$db->table('bp_environment')->where('id',1)->value('instance_hash');
   return is_string($marker)&&hash_equals($marker,hash('sha256',(string)getenv('BP_PILOT_INSTANCE_ID')))&&!(int)$db->selectOne("SELECT COUNT(*) AS n FROM information_schema.tables WHERE table_schema=DATABASE() AND LEFT(table_name,3)='v2_'")->n;
  }catch(\Throwable){return false;}
 }
 // No adapter in this release. Never interpret a mock settlement or job as real.
 public static function maySend():bool{return false;}
 public static function mayCharge():bool{return false;}
}
