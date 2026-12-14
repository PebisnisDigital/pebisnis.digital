<?php
declare(strict_types=1);
namespace App\Http;
use App\Support\Business\SuperadminBridge;
use Closure;
use Illuminate\Http\Request;
final class SingleAdminEntry{
 public const PRIMARY='https://v3-pilot-preflight-staging.up.railway.app/admin';
 public function handle(Request $r,Closure $next){
  if(getenv('APP_ENV')!=='business-development'||getenv('BP_PILOT_APP')==='1')return $next($r);
  $p=$r->getPathInfo();
  if($p!=='/admin'&&!str_starts_with($p,'/admin/')&&!in_array($p,['/login','/logout'],true))return $next($r);
  if(SuperadminBridge::present($r)){
   abort_unless(SuperadminBridge::allowed($r->method(),$p)&&SuperadminBridge::verify($r),403);
   return $next($r);
  }
  // Direct browser entry retired. Never forward old cookies, query strings or POST bodies.
  if(in_array($r->method(),['GET','HEAD'],true))return redirect()->away(self::PRIMARY,302);
  abort(403,'Gunakan satu Superadmin Railway.');
 }
}
