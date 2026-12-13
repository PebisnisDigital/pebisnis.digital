<?php
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
return Application::configure(basePath: dirname(__DIR__))
 ->withRouting(using: static function():void{
  // This branch cannot register Original/V2 bot, payment, or admin routes.
  Route::post('/business/telegram/{bot}',\App\Http\BusinessTelegramWebhook::class)->whereUuid('bot')->middleware('throttle:60,1');
  Route::post('/business/qris/mock/{biz}',[\App\Http\BuatQrisPublic::class,'webhook'])->whereUuid('biz')->middleware('throttle:30,1');
  Route::middleware('web')->group(base_path('routes/business.php'));
 },commands:__DIR__.'/../routes/business-console.php')
 ->withMiddleware(static function(Middleware $middleware):void{
  $middleware->trustProxies(at:'*',headers:Request::HEADER_X_FORWARDED_PROTO);
  $middleware->append(\App\Http\SecurityHeaders::class);
 })
 ->withExceptions(static function($exceptions):void{
  $exceptions->dontFlash(['current_password','password','password_confirmation','token','bot_token','magic_token','setup_token','bank_account','qris_api_key','qris_webhook_secret','invoice_token','nonce','reference','body','media','proof','file']);
  // Query exceptions can include bindings (member data and credentials); log only type.
  $exceptions->report(static function(\Illuminate\Database\QueryException $e){\Illuminate\Support\Facades\Log::warning('V3 database operation failed',['type'=>get_class($e)]);return false;});
  $exceptions->respond(static function($response){return \App\Http\SecurityHeaders::apply(request(),$response);});
 })
 ->create();
