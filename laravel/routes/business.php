<?php
use App\Http\BusinessAdmin;
use Illuminate\Support\Facades\Route;
Route::view('/','business.coming-soon')->name('bp.home');
Route::get('/up',static fn()=>BusinessAdmin::ready()?response()->json(['status'=>'ok','mode'=>'business-development']):response()->json(['status'=>'unavailable'],503));
Route::get('/login',[BusinessAdmin::class,'loginPage'])->name('login');
Route::post('/login',[BusinessAdmin::class,'login'])->middleware('throttle:10,1');
Route::post('/logout',[BusinessAdmin::class,'logout']);
Route::get('/admin',[BusinessAdmin::class,'page']);
Route::post('/admin/bisnis',[BusinessAdmin::class,'create'])->middleware('throttle:15,1');
Route::post('/admin/lisensi/draft',[BusinessAdmin::class,'draftLicense'])->middleware('throttle:15,1');
Route::post('/admin/onboarding/owner',[BusinessAdmin::class,'assignOwner'])->middleware('throttle:10,1');
Route::post('/admin/bot/register',[BusinessAdmin::class,'registerBot'])->middleware('throttle:3,1');
Route::post('/admin/bot/connect',[BusinessAdmin::class,'connectBot'])->middleware('throttle:3,1');
Route::post('/admin/bot/inspect',[BusinessAdmin::class,'inspectBot'])->middleware('throttle:5,1');
Route::post('/admin/cs/reply',[BusinessAdmin::class,'csReply'])->middleware('throttle:30,1');
Route::post('/admin/cs/status',[BusinessAdmin::class,'csStatus'])->middleware('throttle:30,1');
Route::post('/admin/cs/template',[BusinessAdmin::class,'csTemplate'])->middleware('throttle:10,1');
Route::post('/admin/sandbox/checkout',[BusinessAdmin::class,'sandboxCheckout'])->middleware('throttle:10,1');
Route::post('/admin/sandbox/settle',[BusinessAdmin::class,'sandboxSettle'])->middleware('throttle:10,1');
Route::post('/admin/sandbox/reissue',[BusinessAdmin::class,'sandboxReissue'])->middleware('throttle:5,1');
Route::get('/sandbox/access',[\App\Http\SandboxBuyer::class,'enter'])->name('bp.sandbox.access');
Route::post('/sandbox/access',[\App\Http\SandboxBuyer::class,'redeem'])->middleware('throttle:10,1');
Route::get('/sandbox/library',[\App\Http\SandboxBuyer::class,'library'])->name('bp.sandbox.library');
Route::get('/sandbox/library/image/{episode}',[\App\Http\SandboxBuyer::class,'image'])->whereNumber('episode')->middleware('throttle:120,1');
Route::post('/admin/sandbox/scheduler/fixture',[BusinessAdmin::class,'schedulerFixture'])->middleware('throttle:10,1');
Route::post('/admin/sandbox/scheduler/tick',[BusinessAdmin::class,'schedulerTick'])->middleware('throttle:10,1');
Route::post('/admin/sandbox/license/plan',[BusinessAdmin::class,'licensePlan'])->middleware('throttle:10,1');
Route::post('/admin/sandbox/license/checkout',[BusinessAdmin::class,'licenseCheckout'])->middleware('throttle:10,1');
Route::post('/admin/sandbox/license/settle',[BusinessAdmin::class,'licenseSettle'])->middleware('throttle:10,1');
Route::post('/admin/sandbox/license/suspend',[BusinessAdmin::class,'licenseSuspend'])->middleware('throttle:10,1');

Route::get('/akses',[\App\Http\SandboxBuyer::class,'access'])->name('bp.original.access');
Route::post('/akses',[\App\Http\SandboxBuyer::class,'redeem'])->middleware('throttle:10,1')->name('bp.original.redeem');
Route::post('/admin/marketing/preview',[\App\Http\MergerOperations::class,'preview'])->middleware('throttle:10,1');

Route::get('/admin/aktivasi',[\App\Http\AdminActivation::class,'form'])->name('bp.admin.activation');
Route::post('/admin/aktivasi',[\App\Http\AdminActivation::class,'activate'])->middleware('throttle:5,1');

Route::post('/admin/bisnis/edit',[\App\Http\CentralProducts::class,'editBusiness'])->middleware('throttle:15,1');

Route::post('/admin/mitra',[\App\Http\PartnerAdmin::class,'save'])->middleware('throttle:10,1');
Route::get('/admin/mitra/{id}/edit',[\App\Http\PartnerAdmin::class,'edit'])->whereUuid('id');
Route::post('/admin/mitra/{id}',[\App\Http\PartnerAdmin::class,'save'])->whereUuid('id')->middleware('throttle:10,1');

Route::get('/admin/mitra/{id}/user-id',[\App\Http\OwnerCaptureAdmin::class,'page'])->whereUuid('id')->name('bp.owner.capture');
Route::post('/admin/mitra/{id}/user-id',[\App\Http\OwnerCaptureAdmin::class,'issue'])->whereUuid('id')->middleware('throttle:5,1');
Route::post('/admin/mitra/{id}/user-id/{capture}/approve',[\App\Http\OwnerCaptureAdmin::class,'approve'])->whereUuid(['id','capture'])->middleware('throttle:5,1');
Route::post('/admin/mitra/{id}/user-id/{capture}/revoke',[\App\Http\OwnerCaptureAdmin::class,'revoke'])->whereUuid(['id','capture'])->middleware('throttle:5,1');

Route::get('/admin/mitra/{id}/bot/{bot}/branding',[\App\Http\BrandingAdmin::class,'page'])->whereUuid(['id','bot'])->name('bp.branding');
Route::post('/admin/mitra/{id}/bot/{bot}/branding',[\App\Http\BrandingAdmin::class,'draft'])->whereUuid(['id','bot'])->middleware('throttle:6,1');
Route::post('/admin/mitra/{id}/bot/{bot}/branding/confirm',[\App\Http\BrandingAdmin::class,'confirm'])->whereUuid(['id','bot'])->middleware('throttle:6,1');
Route::get('/admin/mitra/{id}/bot/{bot}/branding/photo',[\App\Http\BrandingAdmin::class,'photo'])->whereUuid(['id','bot']);

Route::get('/admin/mitra/{id}/harga',[\App\Http\PriceScheduleAdmin::class,'page'])->whereUuid('id')->name('bp.price.schedule');
Route::post('/admin/mitra/{id}/harga',[\App\Http\PriceScheduleAdmin::class,'draft'])->whereUuid('id')->middleware('throttle:10,1');
Route::post('/admin/mitra/{id}/harga/confirm',[\App\Http\PriceScheduleAdmin::class,'confirm'])->whereUuid('id')->middleware('throttle:10,1');

Route::get('/admin/mitra/{id}/pembayaran',[\App\Http\ManualPaymentAdmin::class,'page'])->whereUuid('id');
Route::post('/admin/mitra/{id}/pembayaran/bank',[\App\Http\ManualPaymentAdmin::class,'bankDraft'])->whereUuid('id')->middleware('throttle:6,1');
Route::post('/admin/mitra/{id}/pembayaran/bank/confirm',[\App\Http\ManualPaymentAdmin::class,'bankConfirm'])->whereUuid('id')->middleware('throttle:6,1');
Route::post('/admin/mitra/{id}/pembayaran/invoice',[\App\Http\ManualPaymentAdmin::class,'issue'])->whereUuid('id')->middleware('throttle:6,1');
Route::get('/admin/mitra/{id}/pembayaran/{invoice}',[\App\Http\ManualPaymentAdmin::class,'review'])->whereUuid(['id','invoice']);
Route::get('/admin/mitra/{id}/pembayaran/{invoice}/image',[\App\Http\ManualPaymentAdmin::class,'image'])->whereUuid(['id','invoice'])->middleware('throttle:30,1');
Route::post('/admin/mitra/{id}/pembayaran/{invoice}/decide',[\App\Http\ManualPaymentAdmin::class,'decide'])->whereUuid(['id','invoice'])->middleware('throttle:10,1');
Route::get('/uji/invoice/{id}',[\App\Http\ManualPaymentPublic::class,'enter'])->whereUuid('id')->name('bp.manual.enter');
Route::post('/uji/invoice/{id}',[\App\Http\ManualPaymentPublic::class,'redeem'])->whereUuid('id')->middleware('throttle:8,1');
Route::get('/uji/invoice/{id}/detail',[\App\Http\ManualPaymentPublic::class,'detail'])->whereUuid('id');
Route::post('/uji/invoice/{id}/proof',[\App\Http\ManualPaymentPublic::class,'upload'])->whereUuid('id')->middleware('throttle:4,1');
Route::get('/uji/review/{id}',[\App\Http\ManualPaymentPublic::class,'reviewEnter'])->whereUuid('id')->name('bp.manual.review.enter');
Route::post('/uji/review/{id}',[\App\Http\ManualPaymentPublic::class,'reviewRedeem'])->whereUuid('id')->middleware('throttle:8,1');
Route::get('/uji/review/{id}/detail',[\App\Http\ManualPaymentPublic::class,'review'])->whereUuid('id');
Route::get('/uji/review/{id}/image',[\App\Http\ManualPaymentPublic::class,'image'])->whereUuid('id')->middleware('throttle:30,1');
Route::post('/uji/review/{id}/decide',[\App\Http\ManualPaymentPublic::class,'decide'])->whereUuid('id')->middleware('throttle:6,1');

Route::get('/admin/mitra/{id}/qris',[\App\Http\BuatQrisAdmin::class,'page'])->whereUuid('id');
Route::post('/admin/mitra/{id}/qris',[\App\Http\BuatQrisAdmin::class,'issue'])->whereUuid('id')->middleware('throttle:6,1');
Route::post('/admin/mitra/{id}/qris/{invoice}/simulate',[\App\Http\BuatQrisAdmin::class,'simulate'])->whereUuid(['id','invoice'])->middleware('throttle:6,1');
Route::get('/uji/qris/{id}',[\App\Http\BuatQrisPublic::class,'enter'])->whereUuid('id')->name('bp.qris.enter');
Route::post('/uji/qris/{id}',[\App\Http\BuatQrisPublic::class,'redeem'])->whereUuid('id')->middleware('throttle:8,1');
Route::get('/uji/qris/{id}/detail',[\App\Http\BuatQrisPublic::class,'detail'])->whereUuid('id');
Route::get('/uji/qris/{id}/image',[\App\Http\BuatQrisPublic::class,'image'])->whereUuid('id')->middleware('throttle:30,1');

Route::get('/admin/mitra/{id}/akses-pembeli',[\App\Http\BuyerAccessAdmin::class,'page'])->whereUuid('id');
Route::post('/admin/mitra/{id}/akses-pembeli/{grant}/issue',[\App\Http\BuyerAccessAdmin::class,'issue'])->whereUuid(['id','grant'])->middleware('throttle:6,1');
Route::post('/admin/mitra/{id}/akses-pembeli/{grant}/revoke',[\App\Http\BuyerAccessAdmin::class,'revoke'])->whereUuid(['id','grant'])->middleware('throttle:6,1');

Route::get('/admin/analytics',[\App\Http\BusinessAnalyticsAdmin::class,'page'])->middleware('throttle:30,1');

Route::get('/admin/mitra/{id}/redaksi',[\App\Http\MessageTemplateAdmin::class,'page'])->whereUuid('id');
Route::post('/admin/mitra/{id}/redaksi',[\App\Http\MessageTemplateAdmin::class,'draft'])->whereUuid('id')->middleware('throttle:10,1');
Route::post('/admin/mitra/{id}/redaksi/confirm',[\App\Http\MessageTemplateAdmin::class,'confirm'])->whereUuid('id')->middleware('throttle:10,1');

Route::get('/admin/mitra/{id}/notifikasi',[\App\Http\NotificationAdmin::class,'page'])->whereUuid('id');
Route::post('/admin/mitra/{id}/notifikasi/setting',[\App\Http\NotificationAdmin::class,'setting'])->whereUuid('id')->middleware('throttle:20,1');
Route::post('/admin/mitra/{id}/notifikasi/tick',[\App\Http\NotificationAdmin::class,'tick'])->whereUuid('id')->middleware('throttle:6,1');

Route::get('/admin/mitra/{id}/broadcast',[\App\Http\CampaignAdmin::class,'page'])->whereUuid('id');
Route::post('/admin/mitra/{id}/broadcast',[\App\Http\CampaignAdmin::class,'draft'])->whereUuid('id')->middleware('throttle:6,1');
Route::post('/admin/mitra/{id}/broadcast/confirm',[\App\Http\CampaignAdmin::class,'confirm'])->whereUuid('id')->middleware('throttle:6,1');
Route::post('/admin/mitra/{id}/broadcast/{campaign}/cancel',[\App\Http\CampaignAdmin::class,'cancel'])->whereUuid(['id','campaign'])->middleware('throttle:6,1');
Route::post('/admin/mitra/{id}/broadcast/setting',[\App\Http\CampaignAdmin::class,'setting'])->whereUuid('id')->middleware('throttle:6,1');
Route::post('/admin/mitra/{id}/broadcast/tick',[\App\Http\CampaignAdmin::class,'tick'])->whereUuid('id')->middleware('throttle:6,1');

Route::get('/admin/bank-materi',[\App\Http\ContentAdmin::class,'page']);
Route::get('/admin/bank-materi/template',[\App\Http\ContentAdmin::class,'template']);
Route::post('/admin/bank-materi/preview',[\App\Http\ContentAdmin::class,'preview'])->middleware('throttle:4,1');
Route::post('/admin/bank-materi/confirm',[\App\Http\ContentAdmin::class,'confirm'])->middleware('throttle:4,1');
Route::post('/admin/bank-materi/setting',[\App\Http\ContentAdmin::class,'setting'])->middleware('throttle:10,1');
Route::post('/admin/bank-materi/tick',[\App\Http\ContentAdmin::class,'tick'])->middleware('throttle:6,1');

Route::get('/admin/pilot',[\App\Http\PilotAdmin::class,'page'])->middleware('throttle:30,1');
