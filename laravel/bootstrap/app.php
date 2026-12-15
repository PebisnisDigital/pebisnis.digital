<?php
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
return Application::configure(basePath: dirname(__DIR__))
 ->withRouting(using: static function():void{
  if(getenv('BP_PILOT_APP')==='1'&&getenv('APP_ENV')==='business-pilot'){
   Route::post('/partner/pilot/webhook/{business}',[\App\Http\PartnerPilot::class,'ingress'])->whereUuid('business')->middleware('throttle:120,1,partner-pilot-ingress');
   Route::post('/pilot/mock-webhook/{provider}',[\App\Http\PilotMockWebhook::class,'receive'])->whereIn('provider',['telegram','qris'])->middleware('throttle:30,1,mock-ingress');
   Route::get('/up',[\App\Http\PilotWeb::class,'health']);
   Route::post('/pilot/webhook/{bot}',[\App\Http\PilotWeb::class,'webhook'])->whereUuid('bot')->middleware('throttle:30,1');
   Route::middleware('web')->group(function(){
    Route::get('/',[\App\Http\ReleaseLanding::class,'page'])->name('bp.pilot.release');
    Route::get('/bisnis/{number}',[\App\Http\ReleaseLanding::class,'partner'])->where('number','[0-9]{1,9}')->middleware('throttle:60,1');
    Route::get('/bisnis/{number}/theme.css',[\App\Http\ReleaseLanding::class,'theme'])->where('number','[0-9]{1,9}')->middleware('throttle:60,1');
    Route::get('/bisnis/{number}/logo',[\App\Http\ReleaseLanding::class,'logo'])->where('number','[0-9]{1,9}')->middleware('throttle:60,1');
    Route::get('/admin/landing/preview',[\App\Http\BotAdmin::class,'landingPreview'])->middleware('throttle:30,1');
    Route::get('/admin/landing/theme.css',[\App\Http\BotAdmin::class,'landingTheme'])->middleware('throttle:60,1');
    Route::get('/kemitraan',[\App\Http\Partnership::class,'page'])->middleware('throttle:30,1');
    Route::post('/kemitraan',[\App\Http\Partnership::class,'register'])->middleware('throttle:4,1')->block(30,10);
    Route::get('/superadmin/kemitraan',[\App\Http\Partnership::class,'admin'])->middleware('throttle:40,1');
    Route::post('/superadmin/kemitraan/pengaturan',[\App\Http\Partnership::class,'configure'])->middleware('throttle:8,1');
    Route::post('/superadmin/kemitraan/{id}',[\App\Http\Partnership::class,'review'])->whereUuid('id')->middleware('throttle:10,1')->block(30,10);
    Route::get('/superadmin',[\App\Http\PilotWeb::class,'page']);
    Route::get('/mitra/masuk',[\App\Http\BotAdmin::class,'magicPage'])->name('bp.partner.magic');
    Route::post('/mitra/masuk',[\App\Http\BotAdmin::class,'magicRedeem'])->middleware('throttle:10,1')->block(30,10);
    Route::post('/superadmin/mitra/{id}/magic',[\App\Http\BotAdmin::class,'magicManage'])->whereUuid('id')->middleware('throttle:10,1');
    Route::get('/superadmin/mitra',[\App\Http\BotAdmin::class,'partners'])->middleware('throttle:40,1');
    Route::post('/superadmin/mitra',[\App\Http\BotAdmin::class,'add'])->middleware('throttle:8,1');
    Route::post('/superadmin/mitra/{id}/bot',[\App\Http\BotAdmin::class,'changeBot'])->whereUuid('id')->middleware('throttle:8,1');
    Route::post('/superadmin/mitra/{id}/pemilik',[\App\Http\BotAdmin::class,'owner'])->whereUuid('id')->middleware('throttle:8,1');
    Route::get('/mitra',[\App\Http\BotAdmin::class,'page']);
    Route::get('/admin',[\App\Http\BotAdmin::class,'page']);
    Route::post('/admin/login',[\App\Http\BotAdmin::class,'login'])->middleware('throttle:10,1');
    Route::post('/admin/logout',[\App\Http\BotAdmin::class,'logout']);
    Route::post('/admin/branding',[\App\Http\BotAdmin::class,'branding'])->middleware('throttle:10,1');
    Route::get('/admin/branding/logo',[\App\Http\BotAdmin::class,'logo'])->middleware('throttle:60,1');
    Route::post('/admin/bot/pilot',[\App\Http\PartnerPilot::class,'manage'])->middleware('throttle:4,1')->block(40,10);
    Route::post('/admin/bot/pilot/reply',[\App\Http\PartnerPilot::class,'reply'])->middleware('throttle:6,1')->block(40,10);
    Route::post('/admin/bot',[\App\Http\BotAdmin::class,'ownBot'])->middleware('throttle:8,1');
    Route::post('/admin/broadcast',[\App\Http\BotAdmin::class,'broadcast'])->middleware('throttle:6,1')->block(30,10);
    Route::post('/admin/qris/cek',[\App\Http\BotAdmin::class,'qrisCheck'])->middleware('throttle:5,1');
    Route::post('/admin/pembayaran',[\App\Http\BotAdmin::class,'settings'])->middleware('throttle:10,1');
    Route::get('/admin/cs',[\App\Http\OriginalCs::class,'page'])->middleware('throttle:60,1')->name('bp.pilot.original-cs');
    Route::post('/admin/cs/read',[\App\Http\OriginalCs::class,'markRead'])->middleware('throttle:60,1')->name('bp.pilot.original-cs.read');
    Route::post('/admin/cs/reply',[\App\Http\OriginalCs::class,'reply'])->middleware('throttle:20,1')->name('bp.pilot.original-cs.reply');
    Route::match(['GET','POST'],'/admin/modul/{path?}',[\App\Http\SuperadminGateway::class,'page'])->where('path','[a-zA-Z0-9/-]+')->middleware('throttle:120,1,superadmin-gateway')->name('bp.pilot.gateway')->block(30,10);
    Route::post('/activate',[\App\Http\PilotWeb::class,'activate'])->middleware('throttle:5,1');
    Route::post('/login',[\App\Http\PilotWeb::class,'login'])->middleware('throttle:5,1');
    Route::post('/logout',[\App\Http\PilotWeb::class,'logout']);
    Route::get('/admin/legacy-shadow',[\App\Http\PilotLegacyShadow::class,'page'])->middleware('throttle:20,1');
    Route::post('/pilot/legacy-shadow/lookup',[\App\Http\PilotLegacyShadow::class,'lookup'])->middleware('throttle:15,1');
    Route::get('/admin/operasional',[\App\Http\PilotAdminOperations::class,'page'])->middleware('throttle:30,1');
    Route::post('/pilot/operasional/action',[\App\Http\PilotAdminOperations::class,'action'])->middleware('throttle:20,1,ops-action');
    Route::get('/admin/demo-member',[\App\Http\PilotMemberLibrary::class,'demo'])->middleware('throttle:30,1')->name('bp.pilot.demo');
    Route::post('/pilot/demo-member/run',[\App\Http\PilotMemberLibrary::class,'run'])->middleware('throttle:6,1')->name('bp.pilot.demo.run');
    Route::get('/admin/demo-library',[\App\Http\PilotMemberLibrary::class,'page'])->middleware('throttle:30,1')->name('bp.pilot.library');
    Route::get('/checkout',[\App\Http\FastWeb::class,'checkout'])->middleware('throttle:30,1');
    Route::get('/daftar',[\App\Http\ManualWeb::class,'page'])->middleware('throttle:30,1');
    Route::post('/daftar',[\App\Http\ManualWeb::class,'create'])->middleware('throttle:4,1')->block(40,10);
    Route::get('/admin/transfer',[\App\Http\ManualWeb::class,'admin'])->middleware('throttle:40,1');
    Route::get('/admin/transfer/{id}/bukti',[\App\Http\ManualWeb::class,'proof'])->whereUuid('id')->middleware('throttle:30,1');
    Route::post('/admin/transfer/{id}/ubah',[\App\Http\ManualWeb::class,'change'])->whereUuid('id')->middleware('throttle:15,1')->block(40,10);
    Route::post('/admin/transfer/{id}/lunas',[\App\Http\ManualWeb::class,'approve'])->whereUuid('id')->middleware('throttle:15,1')->block(40,10);
    Route::post('/checkout/create',[\App\Http\FastWeb::class,'create'])->middleware('throttle:4,1')->block(40,10);
    Route::post('/checkout/check',[\App\Http\FastWeb::class,'check'])->middleware('throttle:8,1')->block(40,10);
    Route::get('/checkout/qr',[\App\Http\FastWeb::class,'qr'])->middleware('throttle:12,1');
    Route::get('/akses',[\App\Http\FastWeb::class,'page'])->middleware('throttle:30,1')->name('bp.fast.library');
    Route::post('/akses/masuk',[\App\Http\FastWeb::class,'recover'])->middleware('throttle:8,1')->block(30,10);
    Route::get('/akses/data',[\App\Http\FastWeb::class,'data'])->middleware('throttle:20,1');
    Route::get('/akses/image/{episode}',[\App\Http\FastWeb::class,'image'])->whereNumber('episode')->middleware('throttle:480,1');
    Route::post('/akses/keluar',[\App\Http\FastWeb::class,'logout'])->middleware('throttle:10,1');
    Route::post('/pilot/library/redeem',[\App\Http\PilotMemberLibrary::class,'redeem'])->middleware('throttle:8,1,library-redeem');
    Route::get('/pilot/library/data',[\App\Http\PilotMemberLibrary::class,'data'])->middleware('throttle:20,1,library-data');
    Route::get('/pilot/library/image/{episode}',[\App\Http\PilotMemberLibrary::class,'image'])->whereNumber('episode')->middleware('throttle:480,1,library-media');
    Route::post('/pilot/library/close',[\App\Http\PilotMemberLibrary::class,'close'])->middleware('throttle:10,1');
    Route::get('/admin/migrasi-member',[\App\Http\PilotWeb::class,'migration'])->middleware('throttle:30,1')->name('bp.pilot.migration');
    Route::post('/pilot/migration/lookup',[\App\Http\PilotWeb::class,'migrationLookup'])->middleware('throttle:20,1');
    Route::post('/pilot/migration/stage',[\App\Http\PilotWeb::class,'migrationStage'])->middleware('throttle:4,1');
    Route::post('/pilot/migration/review',[\App\Http\PilotWeb::class,'blockerApprove'])->middleware('throttle:4,1');
    Route::post('/pilot/migration/recovery/export',[\App\Http\PilotWeb::class,'recoveryExport'])->middleware('throttle:3,1');
    Route::post('/pilot/migration/recovery/verify',[\App\Http\PilotWeb::class,'recoveryVerify'])->middleware('throttle:3,1');
    Route::post('/pilot/migration/decision',[\App\Http\PilotWeb::class,'migrationDecision'])->middleware('throttle:4,1');
    Route::post('/pilot/source-import',[\App\Http\PilotWeb::class,'sourceImport'])->middleware('throttle:4,1');
    foreach(['import','bot','invite','schedule'] as $name)Route::post('/pilot/'.$name,[\App\Http\PilotWeb::class,$name==='bot'?'connect':$name])->middleware('throttle:4,1');
   });return;
  }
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
  $exceptions->dontFlash(['current_password','password','password_confirmation','token','bot_token','magic_token','setup_token','bank_account','qris_api_key','qris_webhook_secret','invoice_token','nonce','reference','body','media','proof','file','setup_code','bundle','members_csv','legacy_uid','text','recovery_passphrase','recovery_passphrase_confirmation','recovery_file','access_code','partner_password','partner_password_confirmation','qris_secret','qris_signing','qris_account_id']);
  // Query exceptions can include bindings (member data and credentials); log only type.
  $exceptions->report(static function(\Illuminate\Database\QueryException $e){\Illuminate\Support\Facades\Log::warning('V3 database operation failed',['type'=>get_class($e)]);return false;});
  $exceptions->respond(static function($response){return \App\Http\SecurityHeaders::apply(request(),$response);});
 })
 ->create();
