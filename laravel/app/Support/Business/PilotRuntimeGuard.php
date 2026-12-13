<?php
declare(strict_types=1);
namespace App\Support\Business;
final class PilotRuntimeGuard{
 // Reserved independent production identity. This cannot open any existing sandbox route.
 public static function configuration(array $e):bool{
  return ($e['APP_ENV']??null)==='business-pilot'&&($e['DB_DATABASE']??null)==='pebisnis_business_pilot'&&($e['DB_USERNAME']??null)==='bp_pilot_web'&&($e['APP_DEBUG']??null)==='false'&&($e['BUSINESS_SEND_LIVE']??null)==='0'&&($e['BUSINESS_PAYMENT_LIVE']??null)==='0'&&($e['BP_PILOT_PREFLIGHT']??null)==='1'&&is_string($e['BP_PILOT_INSTANCE_ID']??null)&&preg_match('/^[a-f0-9]{64}$/D',$e['BP_PILOT_INSTANCE_ID'])===1&&is_string($e['BP_PILOT_BUSINESS_ID']??null)&&\Illuminate\Support\Str::isUuid($e['BP_PILOT_BUSINESS_ID'])&&is_string($e['BP_PILOT_BOT_ID']??null)&&\Illuminate\Support\Str::isUuid($e['BP_PILOT_BOT_ID']);
 }
 // No adapter in this release. Never interpret a mock settlement or job as real.
 public static function maySend():bool{return false;}
 public static function mayCharge():bool{return false;}
}
