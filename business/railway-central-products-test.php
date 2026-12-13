<?php
declare(strict_types=1);
// Private one-shot test, no DDL or root access; all fixtures rolled back.
if(PHP_SAPI!=='cli'||getenv('BP_CENTRAL_PRODUCTS_TEST')!=='1')exit(1);
require '/var/www/html/vendor/autoload.php';
$app=require '/var/www/html/bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\Support\Business\CentralProductDrafts as Draft;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
function ck(bool $ok,string $label):void{if(!$ok)throw new RuntimeException($label);echo "PASS $label\n";}
function denied(callable $f,int $status,string $label):void{try{$f();}catch(HttpExceptionInterface $e){ck($e->getStatusCode()===$status,$label);return;}throw new RuntimeException($label);}
$failed=false;$level=0;
try{
 ck(\App\Support\Business\RuntimeGuard::check('bp_web'),'dedicated DB and LIVE OFF');
 $level=DB::transactionLevel();DB::beginTransaction();
 $slug='test-'.bin2hex(random_bytes(8));$business=(string)Str::uuid();$other=(string)Str::uuid();
 $a=Draft::catalog(null,$slug.'-a','Synthetic A',12);$b=Draft::catalog(null,$slug.'-b','Synthetic B',365);
 ck(DB::table('bp_catalog')->where(['id'=>$a,'status'=>'DRAFT','source'=>'ADMIN_DRAFT'])->exists(),'create catalog draft');
 denied(fn()=>Draft::catalog(null,$slug.'-a','Duplicate',12),409,'duplicate slug rejected');
 Draft::catalog($a,$slug.'-a','Synthetic renamed',12);
 ck(DB::table('bp_catalog')->where(['id'=>$a,'title'=>'Synthetic renamed'])->exists(),'rename draft');
 denied(fn()=>Draft::catalog($a,$slug.'-a','Synthetic renamed',13),422,'episode target immutable');
 $original=DB::table('bp_catalog')->where('source','ORIGINAL_V1')->first();ck((bool)$original,'Original catalog shell present');
 denied(fn()=>Draft::catalog($original->id,$original->slug,'Not allowed',(int)$original->expected_episodes),409,'Original catalog protected');
 foreach([$business,$other] as $i=>$id)DB::table('bp_business')->insert(['id'=>$id,'slug'=>$slug.'-business-'.$i,'name'=>'Synthetic test','kind'=>'FIRST_PARTY','status'=>'DRAFT']);
 Draft::editBusiness($business,'Synthetic edited','Asia/Jakarta');
 ck(DB::table('bp_business')->where(['id'=>$business,'name'=>'Synthetic edited'])->exists(),'edit business draft');
 denied(fn()=>Draft::editBusiness($business,'Test','Invalid/Zone'),422,'invalid timezone rejected');
 Draft::attach($business,$a,30);Draft::attach($business,$b,90);
 ck(DB::table('bp_license')->where(['business_id'=>$business,'status'=>'DRAFT'])->count()===2,'multiple draft products');
 ck(DB::table('bp_license')->where('business_id',$other)->count()===0,'business isolation');
 denied(fn()=>Draft::attach($business,$a,30),409,'duplicate attachment rejected');
 DB::table('bp_business')->where('id',$other)->update(['status'=>'SUSPENDED']);
 denied(fn()=>Draft::attach($other,$a,30),409,'non-draft attachment rejected');
 denied(fn()=>Draft::editBusiness($other,'Test','Asia/Jakarta'),409,'non-draft edit rejected');
 $data=\App\Http\CentralProducts::data();
 ck($data['products']->total()>=3,'product inventory query');
 $app['session']->driver()->start();
 $app['view']->share('errors',new \Illuminate\Support\ViewErrorBag());
 $html=view('business.central-products',$data)->render();
 ck(str_contains($html,'Simpan Produk Draft'),'product Blade render');
 $adminData=['tab'=>'produk','menus'=>\App\Http\BusinessAdmin::MENUS,'email'=>'synthetic@example.invalid']+$data;
 ck(str_contains(view('business.admin',$adminData)->render(),'SUPERADMIN'),'full admin product view render');
}catch(Throwable $e){$failed=true;echo 'FAIL '.($e instanceof RuntimeException?$e->getMessage():get_class($e))."\n";}
finally{while(DB::transactionLevel()>$level)DB::rollBack();}
if($failed)exit(1);
echo "BP_CENTRAL_PRODUCTS_PASS: rollback complete; no LIVE operations\n";
