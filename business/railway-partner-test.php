<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'||getenv('BP_PARTNER_TEST')!=='1')exit(1);
require '/var/www/html/vendor/autoload.php';
$app=require '/var/www/html/bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use App\Support\Business\{PartnerProfile,RuntimeGuard,SingleProduct};
function ck(bool $ok,string $label):void{if(!$ok)throw new RuntimeException($label);echo "PASS $label\n";}
function invalid(callable $f,string $field,string $label):void{try{$f();}catch(ValidationException $e){ck(isset($e->errors()[$field]),$label);return;}throw new RuntimeException($label);}
function deny(callable $f,int $status,string $label):void{try{$f();}catch(HttpExceptionInterface $e){ck($e->getStatusCode()===$status,$label);return;}throw new RuntimeException($label);}
$level=0;$failed=false;
try{
 ck(RuntimeGuard::check('bp_web'),'dedicated DB and LIVE OFF');
 ck(PartnerProfile::ready()&&SingleProduct::exists(),'profile schema and fixed catalog');
 $before=DB::table('bp_partner_profile')->count();$level=DB::transactionLevel();DB::beginTransaction();
 $s=bin2hex(random_bytes(6));$tA=(string)random_int(200000000000,400000000000).':'.str_repeat('a',35);$tB=(string)random_int(500000000000,900000000000).':'.str_repeat('b',35);
 $base=['name'=>'Synthetic A','slug'=>'fixture-'.$s.'-a','kind'=>'PARTNER','contact_name'=>'Fixture Owner A','whatsapp'=>'081234567890','telegram_phone'=>'+6281234567890','telegram_username'=>'@fixture_a','owner_id'=>'10001','bot_name'=>'Fixture Bot','bot_username'=>'fixture'.$s.'abot','bot_token'=>$tA,'bank_name'=>'Bank A','bank_holder'=>'Fixture A','bank_account'=>'1234567890','qris_merchant'=>'fixture-a','qris_api_key'=>'fixture-secret-a','qris_webhook_secret'=>'fixture-webhook-a','initial_price'=>100000,'days'=>365];
 $a=PartnerProfile::save(null,$base);
 $b=PartnerProfile::save(null,array_replace($base,['name'=>'Synthetic B','slug'=>'fixture-'.$s.'-b','contact_name'=>'Fixture Owner B','owner_id'=>'10002','bot_username'=>'fixture'.$s.'bbot','bot_token'=>$tB,'bank_account'=>'9876543210','qris_merchant'=>'fixture-b','qris_api_key'=>'fixture-secret-b','qris_webhook_secret'=>'fixture-webhook-b','initial_price'=>150000,'days'=>90]));
 ck(DB::table('bp_partner_profile')->whereIn('business_id',[$a,$b])->count()===2,'create two distinct partners');
 $pa=DB::table('bp_partner_profile')->where('business_id',$a)->first();$pb=DB::table('bp_partner_profile')->where('business_id',$b)->first();
 ck($pa->contact_name==='Fixture Owner A'&&$pa->telegram_username==='fixture_a'&&$pa->whatsapp==='081234567890','contact persistence and normalization');
 ck((int)$pa->initial_price===100000&&(int)$pb->initial_price===150000,'separate initial prices');
 ck(DB::table('bp_license')->whereIn('business_id',[$a,$b])->where('catalog_id',SingleProduct::ID)->where('status','DRAFT')->count()===2,'shared product and separate draft licenses');
 ck(DB::table('bp_owner')->where(['business_id'=>$a,'telegram_user_id'=>'10001'])->whereNull('verified_at')->exists()&&DB::table('bp_owner')->where(['business_id'=>$b,'telegram_user_id'=>'10002'])->whereNull('verified_at')->exists(),'separate unverified owners');
 ck($pa->bot_token_encrypted!==$tA&&PartnerProfile::secret($a,'bot_token',$pa->bot_token_encrypted)===$tA,'bot token encrypted');
 ck($pa->bank_account_encrypted!=='1234567890'&&PartnerProfile::secret($a,'bank_account',$pa->bank_account_encrypted)==='1234567890','bank account encrypted');
 ck($pa->qris_key_encrypted!=='fixture-secret-a'&&PartnerProfile::secret($a,'qris_api_key',$pa->qris_key_encrypted)==='fixture-secret-a'&&PartnerProfile::secret($b,'qris_api_key',$pb->qris_key_encrypted)==='fixture-secret-b','distinct encrypted QRIS keys');
 ck(PartnerProfile::secret($a,'qris_webhook_secret',$pa->qris_secret_encrypted)==='fixture-webhook-a','webhook secret encrypted');
 deny(fn()=>PartnerProfile::secret($b,'qris_api_key',$pa->qris_key_encrypted),409,'cross tenant ciphertext rejected');
 deny(fn()=>PartnerProfile::secret($a,'bank_account',$pa->qris_key_encrypted),409,'cross field ciphertext rejected');
 $edit=['name'=>'Synthetic Edited A','contact_name'=>'Fixture Edited A','owner_id'=>'10001','initial_price'=>120000];
 PartnerProfile::save($a,$edit);
 $after=DB::table('bp_partner_profile')->where('business_id',$a)->first();
 ck($after->contact_name==='Fixture Edited A'&&(int)$after->initial_price===120000,'edit profile');
 ck($after->bot_token_encrypted===$pa->bot_token_encrypted&&$after->qris_key_encrypted===$pa->qris_key_encrypted&&$after->bank_account_encrypted===$pa->bank_account_encrypted,'blank secret preserves ciphertext');
 ck((int)DB::table('bp_partner_profile')->where('business_id',$b)->value('initial_price')===150000,'edit leaves other partner unchanged');
 invalid(fn()=>PartnerProfile::save($a,array_replace($edit,['owner_id'=>'10002'])),'owner_id','owner replacement rejected');
 invalid(fn()=>PartnerProfile::save($a,array_replace($edit,['initial_price'=>0])),'initial_price','invalid price rejected');
 invalid(fn()=>PartnerProfile::save($a,array_replace($edit,['whatsapp'=>'abc'])),'whatsapp','invalid phone rejected');
 invalid(fn()=>PartnerProfile::save($a,array_replace($edit,['bot_token'=>'invalid'])),'bot_token','invalid token rejected');
 invalid(fn()=>PartnerProfile::save($a,array_replace($edit,['bot_token'=>$tB,'bot_username'=>'fixture'.$s.'bbot'])),'bot_username','duplicate bot rejected');
 invalid(fn()=>PartnerProfile::save($a,array_replace($edit,['bot_token'=>'9215947496:'.str_repeat('z',35)])),'bot_token','Original bot protected');
 invalid(fn()=>PartnerProfile::save($a,array_replace($edit,['catalog_id'=>(string)Str::uuid()])),'catalog_id','extra product rejected');
 $form=PartnerProfile::form($a);
 ck($form['secretFlags']['bot_token']&&$form['ownerLocked']&&!str_contains(json_encode($form),$tA)&&!str_contains(json_encode($form),'fixture-secret-a'),'form data redacts secrets');
 $app['session']->driver()->start();$app['view']->share('errors',new \Illuminate\Support\ViewErrorBag());
 $html=view('business.partner-edit',$form)->render();
 ck(str_contains($html,'Simpan Profil Bisnis')&&!str_contains($html,$tA)&&!str_contains($html,'fixture-secret-a')&&!str_contains($html,'name="bank_account" value='),'edit view no plaintext credentials');
 $new=PartnerProfile::form(null);
 ck(str_contains(view('business.admin',['tab'=>'tambah','menus'=>\App\Http\BusinessAdmin::MENUS,'email'=>'fixture@example.invalid']+$new)->render(),'365 Episode (tetap)'),'full admin add form render');
 $req=\Illuminate\Http\Request::create('/admin/mitra','POST');$req->setLaravelSession($app['session']->driver());
 deny(fn()=>(new \App\Http\PartnerAdmin())->save($req),403,'anonymous save denied');
 deny(fn()=>(new \App\Http\PartnerAdmin())->edit($req,$a),403,'anonymous read denied');
 ck(DB::table('bp_bot')->whereIn('business_id',[$a,$b])->count()===0&&DB::table('bp_offer')->whereIn('business_id',[$a,$b])->count()===0,'no bot connection or active offer created');
 DB::rollBack();ck(DB::table('bp_partner_profile')->count()===$before&&!DB::table('bp_business')->whereIn('id',[$a,$b])->exists(),'fixture rollback');
}catch(Throwable $e){$failed=true;echo 'FAIL '.($e instanceof RuntimeException?$e->getMessage():get_class($e)).' at '.basename($e->getFile()).':'.$e->getLine()."\n";}
finally{while(DB::transactionLevel()>$level)DB::rollBack();}
if($failed)exit(1);echo "BP_PARTNER_PROFILE_PASS: encrypted tenant settings, validation, rollback, LIVE OFF\n";
