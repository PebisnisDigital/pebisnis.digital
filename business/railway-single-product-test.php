<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'||getenv('BP_SINGLE_PRODUCT_TEST')!=='1')exit(1);
require '/var/www/html/vendor/autoload.php';
$app=require '/var/www/html/bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use App\Support\Business\{SingleProduct,CentralProductDrafts,RuntimeGuard,BotMenu,LicenseSandbox,SandboxPayments,SandboxScheduler};
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
function ck(bool $ok,string $name):void{if(!$ok)throw new RuntimeException($name);echo "PASS $name\n";}
function deny(callable $f,int $status,string $name):void{try{$f();}catch(HttpExceptionInterface $e){ck($e->getStatusCode()===$status,$name);return;}throw new RuntimeException($name);}
function uid():string{return (string)Str::uuid();}
$level=0;$failed=false;
try{
 ck(RuntimeGuard::check('bp_web'),'isolated schema and LIVE OFF');
 ck(SingleProduct::exists(),'fixed central 365 catalog');
 $routes=collect(app('router')->getRoutes()->getRoutes())->map(fn($r)=>$r->uri());
 ck(!$routes->contains('admin/produk/simpan')&&!$routes->contains('admin/bisnis/katalog'),'multiproduct endpoints removed');
 ck(!method_exists(CentralProductDrafts::class,'catalog')&&!method_exists(CentralProductDrafts::class,'attach'),'multiproduct write methods removed');
 $before=DB::table('bp_catalog')->count();$level=DB::transactionLevel();DB::beginTransaction();
 $prefix='test-'.bin2hex(random_bytes(8));$c=SingleProduct::ID;$legacy=uid();
 DB::table('bp_catalog')->insert(['id'=>$legacy,'slug'=>$prefix.'-legacy','title'=>'Synthetic legacy','source'=>'ADMIN_DRAFT','expected_episodes'=>12,'status'=>'DRAFT']);
 $a=CentralProductDrafts::createBusiness(['name'=>'Synthetic A','slug'=>$prefix.'-a','kind'=>'FIRST_PARTY','days'=>30,'owner_id'=>'10001']);
 $b=CentralProductDrafts::createBusiness(['name'=>'Synthetic B','slug'=>$prefix.'-b','kind'=>'PARTNER','days'=>90,'owner_id'=>'10002']);
 ck(DB::table('bp_license')->whereIn('business_id',[$a,$b])->count()===2&&DB::table('bp_license')->whereIn('business_id',[$a,$b])->where('catalog_id',$c)->count()===2,'both businesses automatically share one product');
 deny(fn()=>CentralProductDrafts::createBusiness(['name'=>'Invalid','slug'=>$prefix.'-x','kind'=>'PARTNER','days'=>30,'catalog_id'=>$legacy]),422,'forged catalog rejected');
 ck(DB::table('bp_catalog')->where('id',$legacy)->exists(),'legacy retained');
 $at=now('UTC');$oa=uid();$ob=uid();$ol=uid();$ta=uid();$tb=uid();
 foreach([[$a,$ta,$oa,10001,100000,'a'],[$b,$tb,$ob,10002,150000,'b']] as [$biz,$bot,$offer,$owner,$amount,$suffix]){
  DB::table('bp_bot')->insert(['id'=>$bot,'business_id'=>$biz,'telegram_bot_id'=>random_int(200000000000,900000000000),'username'=>str_replace('-','',$prefix).$suffix.'bot','status'=>'VERIFIED','connection_state'=>'CONNECTED']);
  DB::table('bp_owner')->where(['business_id'=>$biz,'telegram_user_id'=>$owner])->update(['verified_at'=>$at]);
  DB::table('bp_offer')->insert(['business_id'=>$biz,'id'=>$offer,'catalog_id'=>$c,'currency'=>'IDR','status'=>'DRAFT']);
  DB::table('bp_price')->insert(['business_id'=>$biz,'offer_id'=>$offer,'revision'=>1,'normal_amount'=>$amount,'changed_by'=>$owner]);
  DB::table('bp_price_current')->insert(['business_id'=>$biz,'offer_id'=>$offer,'revision'=>1]);
 }
 $botA=DB::table('bp_bot')->where('id',$ta)->first();$bizA=DB::table('bp_business')->where('id',$a)->first();
 $ownA=DB::table('bp_owner')->where('business_id',$a)->first();$ownB=DB::table('bp_owner')->where('business_id',$b)->first();
 ck(BotMenu::role($botA,$bizA,$ownA,10001)==='OWNER'&&BotMenu::role($botA,$bizA,$ownB,10002)==='CUSTOMER','owner role scoped to own business');
 ck(BotMenu::role(DB::table('bp_bot')->where('id',$tb)->first(),$bizA,$ownA,10001)===null,'wrong bot cannot manage business');
 DB::table('bp_license')->insert(['business_id'=>$a,'catalog_id'=>$legacy,'starts_at'=>$at,'expires_at'=>$at->copy()->addDays(30),'status'=>'DRAFT']);
 DB::table('bp_offer')->insert(['business_id'=>$a,'id'=>$ol,'catalog_id'=>$legacy,'currency'=>'IDR','status'=>'DRAFT']);
 config(['business.payment_sandbox'=>true,'business.license_sandbox'=>false,'business.scheduler_sandbox'=>true]);
 ck(!LicenseSandbox::allows($a,$legacy,new DateTimeImmutable()),'legacy license cannot operate even with sandbox license flag off');
 deny(fn()=>SandboxPayments::checkout($a,$ol,uid()),404,'legacy checkout blocked');
 deny(fn()=>SandboxScheduler::fixture($a,$ta,$legacy,null,'NEW',0,true),422,'legacy scheduler blocked');
 $orderA=SandboxPayments::checkout($a,$oa,uid());$orderB=SandboxPayments::checkout($b,$ob,uid());
 ck((int)DB::table('bp_sandbox_order')->where(['business_id'=>$a,'id'=>$orderA])->value('amount')===100000&&(int)DB::table('bp_sandbox_order')->where(['business_id'=>$b,'id'=>$orderB])->value('amount')===150000,'prices and orders independently scoped');
 deny(fn()=>SandboxPayments::checkout($b,$oa,uid()),404,'cross business checkout blocked');
 deny(fn()=>SandboxPayments::settle($b,$orderA),404,'cross business payment ACC blocked');
 $tokenA=SandboxPayments::settle($a,$orderA);$tokenB=SandboxPayments::settle($b,$orderB);
 ck(DB::table('bp_sandbox_ledger')->where('business_id',$a)->count()===1&&DB::table('bp_sandbox_ledger')->where('business_id',$b)->count()===1,'separate sandbox ledger');
 $grantA=SandboxPayments::redeem($tokenA);$grantB=SandboxPayments::redeem($tokenB);
 ck($grantA['catalog_id']===$c&&$grantB['catalog_id']===$c&&$grantA['business_id']!==$grantB['business_id'],'magic links share catalog not tenant');
 ck(SandboxPayments::library($grantA)!==null&&SandboxPayments::library($grantB)!==null&&SandboxPayments::library(array_replace($grantA,['business_id'=>$b]))===null,'cross tenant library blocked');
 ck(SandboxPayments::library(array_replace($grantA,['catalog_id'=>$legacy]))===null,'legacy library blocked');
 $app['session']->driver()->start();$app['view']->share('errors',new \Illuminate\Support\ViewErrorBag());
 $html=view('business.admin',['tab'=>'tambah','menus'=>\App\Http\BusinessAdmin::MENUS,'email'=>'fixture@example.invalid'])->render();
 ck(str_contains($html,'365 Episode (tetap)')&&!str_contains($html,'name="catalog_id"')&&!str_contains($html,'Tambah Produk'),'business form fixed product');
 ck(!isset(\App\Http\BusinessAdmin::MENUS['produk']),'product management menu removed');
 DB::rollBack();
 ck(DB::table('bp_catalog')->count()===$before&&!DB::table('bp_business')->whereIn('id',[$a,$b])->exists(),'rollback restores inventory');
}catch(Throwable $e){$failed=true;echo 'FAIL '.($e instanceof RuntimeException?$e->getMessage():get_class($e)).' at '.basename($e->getFile()).':'.$e->getLine()."\n";}
finally{while(DB::transactionLevel()>$level)DB::rollBack();}
if($failed)exit(1);echo "BP_SINGLE_PRODUCT_PASS: shared catalog, tenant isolation, rollback, LIVE OFF\n";
