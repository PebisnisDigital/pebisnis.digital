<?php
declare(strict_types=1);
namespace App\Support\Business;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
final class SuperadminBridge{
 public static function present(Request $r):bool{return $r->headers->has('X-BP-Bridge-Sig')||$r->headers->has('X-BP-Bridge-Time')||$r->headers->has('X-BP-Bridge-Nonce')||$r->headers->has('X-BP-Bridge-Email');}
 public static function signature(string $key,string $method,string $uri,string $email,string $time,string $nonce):string{
  return hash_hmac('sha256',implode("\n",['BP-BRIDGE-V1',$method,$uri,$email,$time,$nonce]),hex2bin($key));
 }
 public static function allowed(string $method,string $path):bool{
  if(!in_array($method,['GET','POST'],true)||!preg_match('~^/admin(?:/[a-zA-Z0-9-]+)*$~D',$path)||strlen($path)>240)return false;
  if(in_array($path,['/admin/aktivasi','/admin/pilot'],true))return false;
  // No provider connection or webhook changes via the unified admin while LIVE OFF.
  return $method!=='POST'||!in_array($path,['/admin/bot/register','/admin/bot/connect','/admin/bot/inspect'],true);
 }
 public static function verify(Request $r):bool{
  if($r->attributes->get('bp_bridge_verified')===true)return true;
  $key=(string)getenv('BP_SUPERADMIN_BRIDGE_KEY');
  if(!preg_match('/^[a-f0-9]{64}$/D',$key)||getenv('BUSINESS_SEND_LIVE')!=='0'||getenv('BUSINESS_PAYMENT_LIVE')!=='0'||!RuntimeGuard::check('bp_web'))return false;
  $email=(string)$r->header('X-BP-Bridge-Email');$time=(string)$r->header('X-BP-Bridge-Time');$nonce=(string)$r->header('X-BP-Bridge-Nonce');$sig=(string)$r->header('X-BP-Bridge-Sig');
  if(!hash_equals(strtolower((string)config('business.admin_email')),$email)||!filter_var($email,FILTER_VALIDATE_EMAIL)||!preg_match('/^[0-9]{10}$/D',$time)||abs(time()-(int)$time)>30||!preg_match('/^[a-f0-9]{32}$/D',$nonce)||!preg_match('/^[a-f0-9]{64}$/D',$sig)||!self::allowed($r->method(),$r->getPathInfo()))return false;
  if(!hash_equals(self::signature($key,$r->method(),$r->getRequestUri(),$email,$time,$nonce),$sig))return false;
  if(!Cache::add('bp-bridge-nonce:'.$nonce,1,90))return false;
  $r->attributes->set('bp_bridge_verified',true);
  return true;
 }
}
