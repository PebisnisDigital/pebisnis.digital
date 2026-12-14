<?php
declare(strict_types=1);
require '/var/www/html/vendor/autoload.php';$app=require '/var/www/html/bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\Support\Business\{LegacyMemberRegistry,MockTransport,CutoverRehearsal,LegacyAdminEntitlement};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
try{
 MockTransport::guard();$before=[DB::table('bp_member')->count(),DB::table('bp_pilot_delivery')->count(),hash_file('sha256','/pilot-private/legacy-members/registry.enc')];
 $kernel=$app->make(\Illuminate\Contracts\Http\Kernel::class);$q=Request::create('https://pilot.invalid/','GET',[],[],[],['REMOTE_ADDR'=>'192.0.2.111']);$res=$kernel->handle($q);$html=$res->getContent();$kernel->terminate($q,$res);
 if($res->getStatusCode()!==200||!str_contains($html,'365 episode')||!(preg_match('/Rp[0-9.]+ sekali beli/',$html)||str_contains($html,'Lihat harga terbaru di halaman pendaftaran'))||!str_contains($html,'href="https://t.me/pebisnis_digital_bot"')||str_contains($html,'href="/checkout"')||(!\App\Http\ManualWeb::enabled()&&!str_contains($html,'Pendaftaran segera dibuka'))||(\App\Http\ManualWeb::enabled()&&!str_contains($html,'href="/daftar"')))throw new RuntimeException('LANDING_PREVIEW_FAILED');
 $r=(new LegacyMemberRegistry('/pilot-private/legacy-members'))->finalReadiness(false);$accepted=$r['legacy_admin_decision']??[];
 if(($accepted['accepted']??false)!==true||($accepted['orders']??0)!==3||($accepted['bank_proof_confirmed']??true)!==false||($r['paid']['approved_proofs']??-1)!==1||($r['checks']['LEGACY_ADMIN_PAYMENT_DISPOSITION_ACCEPTED']??false)!==true)throw new RuntimeException('ADMIN_EXCEPTION_NOT_MATCHED');
 if($before!==[DB::table('bp_member')->count(),DB::table('bp_pilot_delivery')->count(),hash_file('sha256','/pilot-private/legacy-members/registry.enc')]||!CutoverRehearsal::liveLocked())throw new RuntimeException('PRODUCTION_INVARIANT');
 echo "BP_RELEASE_RAILWAY_READY ".json_encode(['landing_http'=>200,'sales_cta'=>\App\Http\ManualWeb::enabled(),'manual_transfer'=>\App\Http\ManualWeb::enabled(),'free_bot_cta'=>true,'admin_disposition_orders'=>3,'bank_proof_confirmed'=>false,'existing_entitlements_preserved'=>true,'independent_backup'=>$r['operational_clearance']['latest_independent_recovery']??false,'full_v3_cutover'=>false,'provider_real_verified'=>false,'sender_fence_production_verified'=>false,'actual_sent'=>0,'actual_payments'=>0,'live_locked'=>true])."\n";
}catch(Throwable $e){echo "BP_RELEASE_RAILWAY_HOLD ".($e instanceof RuntimeException?$e->getMessage():'INTERNAL_ERROR')."\n";exit(1);}
