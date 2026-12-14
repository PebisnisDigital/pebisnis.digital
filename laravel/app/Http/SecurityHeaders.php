<?php
namespace App\Http;
use Closure;
use Illuminate\Http\Request;
class SecurityHeaders {
 public function handle(Request $request,Closure $next) {
  return self::apply($request,$next($request));
 }
 public static function apply(Request $request,$response){
  $response->headers->set('Cache-Control','no-store, private');
  $response->headers->set('X-Robots-Tag','noindex, nofollow');
  $response->headers->set('X-Content-Type-Options','nosniff');
  $response->headers->set('X-Frame-Options','DENY');
  $response->headers->set('Referrer-Policy','no-referrer');
  $response->headers->set('Permissions-Policy','camera=(), microphone=(), geolocation=(), payment=()');
  $response->headers->set('Cross-Origin-Opener-Policy','same-origin');
  if($request->isSecure())$response->headers->set('Strict-Transport-Security','max-age=31536000');
  $response->headers->set('Content-Security-Policy',"default-src 'none'; style-src 'self'; img-src 'self'".($request->routeIs('bp.branding')?" data:":($request->routeIs('bp.original.access')&&$request->query('preview')==='1'&&BusinessAdmin::canPreview($request)?" https:":""))."; form-action 'self'; frame-ancestors 'none'; base-uri 'none'".($request->routeIs('bp.sandbox.access','bp.original.access','bp.admin.activation','bp.owner.capture','bp.price.schedule','bp.manual.enter','bp.manual.review.enter','bp.qris.enter')?"; script-src 'self'":""));
  // Only signed, verified backend requests get a server-side CSRF token. Never in a direct browser response.
  if($request->attributes->get('bp_bridge_verified')===true&&$request->hasSession())$response->headers->set('X-BP-Bridge-Csrf',$request->session()->token());
  return $response;
 }
}
