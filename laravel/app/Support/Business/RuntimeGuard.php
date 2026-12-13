<?php
declare(strict_types=1);
namespace App\Support\Business;
use Illuminate\Support\Facades\DB;
final class RuntimeGuard{
 public static function flags(array $env):bool{
  return ($env['APP_ENV']??null)==='business-development'&&($env['DB_DATABASE']??null)==='pebisnis_business_dev'&&($env['BUSINESS_SEND_LIVE']??null)==='0'&&($env['BUSINESS_PAYMENT_LIVE']??null)==='0'&&($env['APP_DEBUG']??null)==='false'&&is_string($env['BUSINESS_INSTANCE_ID']??null)&&preg_match('/^[a-f0-9]{64}$/D',$env['BUSINESS_INSTANCE_ID'])===1
   &&!in_array('1',[$env['V2_LIVE_IBU']??null,$env['V2_BUATQRIS_TEST_ENABLED']??null],true)&&empty($env['V2_NEW_BOT_IDS']);
 }
 public static function check(string $role):bool{
  if(!in_array($role,['bp_web','bp_migrator','bp_import'],true)||!self::flags(getenv())||!app()->environment('business-development')||config('app.debug')!==false||DB::connection()->getDatabaseName()!=='pebisnis_business_dev')return false;
  try{
   $who=DB::selectOne('SELECT CURRENT_USER() AS account, DATABASE() AS db');
   if(($who->db??null)!=='pebisnis_business_dev'||!str_starts_with((string)($who->account??''),$role.'@'))return false;
   $n=DB::selectOne("SELECT COUNT(*) AS n FROM information_schema.tables WHERE table_schema=DATABASE() AND LEFT(table_name,3)='v2_'");
   if((int)$n->n!==0)return false;
   $marker=DB::table('bp_environment')->where('id',1)->value('instance_hash');
   return is_string($marker)&&hash_equals($marker,hash('sha256',(string)getenv('BUSINESS_INSTANCE_ID')));
  }catch(\Throwable){return false;}
 }
 public static function install():void{
  if(PilotRuntimeGuard::installer())return;
  if(PHP_SAPI!=='cli'||getenv('BUSINESS_SCHEMA_INSTALL')!=='1'||!self::check('bp_migrator'))throw new \RuntimeException('Dedicated Business schema installer refused');
 }
}
