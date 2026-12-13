<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'||getenv('BP_QRIS_TEST')!=='1')exit(1);
require '/var/www/html/vendor/autoload.php';
$app=require '/var/www/html/bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\{DB,Http};
use Illuminate\Support\Str;
use App\Support\Business\{RuntimeGuard,PartnerProfile,PriceSchedule,SingleProduct,OwnerCapture,BuatQrisSandbox as Q};
use App\Http\{BusinessTelegramWebhook,BuatQrisPublic,BuatQrisAdmin};
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
function ck(bool $ok,string $label):void{if(!$ok)throw new RuntimeException($label);echo "PASS $label\n";}
function deny(callable $f,int $status,string $label):void{try{$f();}catch(HttpExceptionInterface $e){ck($e->getStatusCode()===$status,$label);return;}throw new RuntimeException($label);}
function qid():string{return (string)Str::uuid();}
function qrisEvent(object $r,string $state='success'):array{return ['event'=>'payment.'.$state,'status'=>$state,'transaction_id'=>$r->provider_id,'amount'=>(int)$r->amount,'total_amount'=>(int)$r->total_amount,'credit_amount'=>(int)$r->credit_amount,'admin_fee'=>(int)$r->admin_fee,'fee_by'=>'user','is_test'=>true,'paid_at'=>$r->paid_at];}
function signed(string $biz,array $v,string $secret):string{$raw=json_encode($v,JSON_THROW_ON_ERROR);return Q::webhook($biz,$raw,Q::signature($raw,$secret));}
function hook(string $bot,string $secret,int $i,int $uid,string $text):int{$u=['update_id'=>$i,'message'=>['message_id'=>$i,'from'=>['id'=>$uid,'is_bot'=>false],'chat'=>['id'=>$uid,'type'=>'private'],'text'=>$text]];$r=\Illuminate\Http\Request::create('/business/telegram/'.$bot,'POST',[],[],[],['HTTP_X_TELEGRAM_BOT_API_SECRET_TOKEN'=>$secret,'CONTENT_TYPE'=>'application/json'],json_encode($u));return (new BusinessTelegramWebhook())($r,$bot)->getStatusCode();}
$level=0;$failed=false;
try{
 ck(RuntimeGuard::check('bp_web')&&Q::ready(),'dedicated schema LIVE OFF');
 $before=DB::table('bp_qris_invoice')->count();$mockBefore=DB::table('bp_qris_mock_provider')->count();$level=DB::transactionLevel();DB::beginTransaction();
 $s=bin2hex(random_bytes(6));$secA='fixture-sign-a-'.$s;$secB='fixture-sign-b-'.$s;
 $base=['kind'=>'PARTNER','contact_name'=>'Synthetic Owner','days'=>365,'initial_price'=>150000];
 $a=PartnerProfile::save(null,$base+['name'=>'Fixture A','slug'=>'fixture-'.$s.'-a','qris_merchant'=>'fixture-a-'.$s,'qris_api_key'=>'fixture-key-a-'.$s,'qris_webhook_secret'=>$secA]);
 $b=PartnerProfile::save(null,$base+['name'=>'Fixture B','slug'=>'fixture-'.$s.'-b','qris_merchant'=>'fixture-b-'.$s,'qris_api_key'=>'fixture-key-b-'.$s,'qris_webhook_secret'=>$secB]);
 $c=PartnerProfile::save(null,$base+['name'=>'Fixture C','slug'=>'fixture-'.$s.'-c']);
 $outbound=0;Http::preventStrayRequests();Http::fake(function()use(&$outbound){$outbound++;throw new RuntimeException('outbound forbidden');});
 ck(Q::configured($a)&&Q::configured($b)&&!Q::configured($c),'separate complete credentials');
 $p=DB::table('bp_partner_profile')->where('business_id',$a)->first();ck(!str_contains($p->qris_key_encrypted,'fixture-key-a')&&PartnerProfile::secret($a,'qris_webhook_secret',$p->qris_secret_encrypted)===$secA,'encrypted signing secret');
 $req=Q::createRequest(['account_id'=>'fixture','secret_token'=>'fixture-key'],150000,qid(),$a);
 ck($req['action']==='api_create_qris'&&$req['test']==='1'&&$req['fee_by']==='user'&&str_ends_with($req['callback_url'],$a),'official create request contract with mandatory test');
 ck(Q::statusRequest(['account_id'=>'fixture','secret_token'=>'fixture-key'],'MOCK')['action']==='api_check_status','official check request contract');
 deny(fn()=>Q::issue($c,qid()),409,'missing credentials rejected');
 deny(fn()=>Q::issue($a,qid()),409,'unconfirmed profile price rejected');
 foreach([[$a,150000],[$b,200000]] as [$biz,$amount]){$d=PriceSchedule::draft($biz,null,null,['currency'=>'IDR','normal'=>$amount]);PriceSchedule::confirm($biz,null,null,'IDR',$d['nonce']);}
 $key=qid();$i=Q::issue($a,$key);$r=Q::row($a,$i['id']);ck((int)$r->amount===150000&&(int)$r->total_amount===150037&&$r->status==='PENDING'&&$r->catalog_id===SingleProduct::ID,'dynamic invoice snapshot amount and total');
 ck(Q::issue($a,$key)===['id'=>$i['id'],'token'=>null],'idempotent checkout');
 ck($r->token_hash===hash('sha256',$i['token']),'buyer token hashed');
 deny(fn()=>Q::buyer($i['id'],str_repeat('0',64)),404,'wrong buyer token');
 deny(fn()=>Q::row($b,$i['id']),404,'cross tenant invoice read denied');
 $qr=Q::qr($r);$dim=getimagesizefromstring($qr);ck($dim[2]===IMAGETYPE_PNG&&$dim[0]===$dim[1],'non-payment QR PNG generated');
 $j=Q::issue($b,qid());ck((int)Q::row($b,$j['id'])->amount===200000,'second tenant separate price');
 $d=PriceSchedule::draft($a,null,null,['currency'=>'IDR','normal'=>180000]);PriceSchedule::confirm($a,null,null,'IDR',$d['nonce']);ck((int)Q::row($a,$i['id'])->amount===150000,'existing invoice immutable');
 $m=DB::table('bp_qris_mock_provider')->where('provider_id',$r->provider_id)->first();$v=qrisEvent($m);$raw=json_encode($v,JSON_THROW_ON_ERROR);
 deny(fn()=>Q::webhook($a,$raw,'sha256='.str_repeat('0',64)),401,'invalid signature denied');
 deny(fn()=>signed($b,$v,$secA),401,'wrong tenant signature denied');
 deny(fn()=>signed($b,$v,$secB),404,'signed wrong tenant transaction denied');
 deny(fn()=>signed($a,array_replace($v,['is_test'=>false]),$secA),422,'real webhook rejected');
 deny(fn()=>signed($a,array_replace($v,['event'=>'withdrawal.approved']),$secA),422,'payout event rejected');
 deny(fn()=>signed($a,array_replace($v,['amount'=>149999]),$secA),409,'wrong amount rejected');
 deny(fn()=>signed($a,array_replace($v,['total_amount'=>150000]),$secA),409,'wrong total rejected');
 deny(fn()=>signed($a,$v,$secA),409,'signed success without provider success denied');
 ck(Q::row($a,$i['id'])->status==='PENDING','invalid callbacks do not settle');
 ck(Q::simulate($a,$i['id'],'success')==='PAID','simulation independently reconciles success');
 $r=Q::row($a,$i['id']);ck($r->access_state==='AWAITING_STAGE15'&&(int)$r->credit_amount+(int)$r->admin_fee===(int)$r->amount,'paid stages access and stores fee/net');
 $m=DB::table('bp_qris_mock_provider')->where('provider_id',$r->provider_id)->first();$v=qrisEvent($m);$raw=json_encode($v,JSON_THROW_ON_ERROR);
 $request=\Illuminate\Http\Request::create('/business/qris/mock/'.$a,'POST',[],[],[],['CONTENT_TYPE'=>'application/json','HTTP_X_BUATQRIS_SIGNATURE'=>Q::signature($raw,$secA)],$raw);
 $response=(new BuatQrisPublic())->webhook($request,$a);ck($response->getStatusCode()===200&&json_decode($response->getContent(),true)['status']==='DUPLICATE','HTTP webhook replay idempotent');
 deny(fn()=>signed($a,array_replace($v,['credit_amount'=>1]),$secA),409,'wrong net rejected');
 deny(fn()=>Q::simulate($a,$i['id'],'failed'),409,'terminal status cannot be overwritten');
 ck(DB::table('bp_audit')->where('business_id',$a)->where('action','QRIS_MOCK_PAID')->count()===1,'single settlement audit');
 ck(Q::simulate($b,$j['id'],'failed')==='FAILED'&&Q::row($b,$j['id'])->access_state==='LOCKED','failure cannot grant access');
 $k=Q::issue($a,qid());ck((int)Q::row($a,$k['id'])->amount===180000,'new invoice uses revised price');ck(Q::simulate($a,$k['id'],'expired')==='EXPIRED','expiry reconciled');
 $late=Q::issue($a,qid());DB::table('bp_qris_invoice')->where('id',$late['id'])->update(['expires_at'=>now('UTC')->subSecond()]);
 ck(Q::status(Q::row($a,$late['id']))==='EXPIRED','display expiry without scheduler');
 ck(Q::simulate($a,$late['id'],'success')==='REVIEW'&&Q::row($a,$late['id'])->access_state==='LOCKED','late payment requires review');
 $rotation=Q::issue($b,qid());PartnerProfile::save($b,['name'=>'Fixture B','contact_name'=>'Synthetic Owner','qris_api_key'=>'rotated-key-'.$s]);
 deny(fn()=>Q::simulate($b,$rotation['id'],'success'),409,'credential rotation fails closed');
 PartnerProfile::save($c,['name'=>'Fixture C','contact_name'=>'Synthetic Owner','qris_merchant'=>'fixture-a-'.$s,'qris_api_key'=>'fixture-key-c-'.$s,'qris_webhook_secret'=>'fixture-sign-c-'.$s]);
 ck(!Q::configured($c),'shared account ID refused');deny(fn()=>Q::issue($c,qid()),409,'duplicate account cannot issue');
 PartnerProfile::save($c,['name'=>'Fixture C','contact_name'=>'Synthetic Owner','qris_merchant'=>'fixture-c-'.$s]);
 $ta=qid();$tg=random_int(200000000000,400000000000);$sa=bin2hex(random_bytes(32));DB::table('bp_bot')->insert(['id'=>$ta,'business_id'=>$a,'telegram_bot_id'=>$tg,'username'=>'fixture'.$s.'bot','status'=>'VERIFIED','connection_state'=>'CONNECTED','webhook_secret_hash'=>hash('sha256',$sa)]);
 config(['business.connection_enabled'=>true,'business.origin'=>'https://pebisnis-v3-web-staging.up.railway.app','business.new_bot_ids'=>(string)$tg,'business.protected_bot_ids'=>'','business.menu_preview'=>true,'business.price_preview'=>true,'business.cs_preview'=>false]);
 $n=Q::rows($a)->count();hook($ta,$sa,1,10001,'/qris buat');ck(Q::rows($a)->count()===$n,'customer cannot issue owner QR');
 $link=OwnerCapture::issue($a,$ta);parse_str(parse_url($link['url'],PHP_URL_QUERY),$q);hook($ta,$sa,2,10001,'/start '.$q['start']);hook($ta,$sa,3,10001,'/qris buat');ck(Q::rows($a)->count()===$n,'unapproved owner denied');
 OwnerCapture::approve($a,$link['id'],'10001');hook($ta,$sa,4,10001,'/qris buat');ck(Q::rows($a)->count()===$n+1,'verified owner creates sandbox checkout');
 hook($ta,$sa,4,10001,'/qris buat');ck(Q::rows($a)->count()===$n+1,'owner update replay denied');
 $app['session']->driver()->start();$app['view']->share('errors',new \Illuminate\Support\ViewErrorBag());$html=view('business.qris-invoice',['invoice'=>Q::row($a,$i['id'])])->render();ck(str_contains($html,'TIDAK BISA DIBAYAR')&&!str_contains($html,$secA),'buyer view no credentials');
 $html=view('business.qris-admin',['business'=>DB::table('bp_business')->where('id',$a)->first(),'configured'=>true,'rows'=>Q::rows($a),'link'=>null])->render();ck(str_contains($html,'Buat QRIS Uji')&&!str_contains($html,$secA),'admin view no secret');
 $request=\Illuminate\Http\Request::create('/admin/mitra/'.$a.'/qris','GET');$request->setLaravelSession($app['session']->driver());deny(fn()=>(new BuatQrisAdmin())->page($request,$a),403,'anonymous admin denied');
 deny(fn()=>(new BuatQrisPublic())->detail($request,$i['id']),403,'anonymous checkout denied');
 ck(DB::table('bp_sandbox_entitlement')->whereIn('business_id',[$a,$b])->count()===0,'no entitlement created');
 ck($outbound===0&&Http::recorded()->isEmpty(),'zero outbound API requests');
 DB::rollBack();ck(DB::table('bp_qris_invoice')->count()===$before&&DB::table('bp_qris_mock_provider')->count()===$mockBefore&&!DB::table('bp_business')->whereIn('id',[$a,$b,$c])->exists(),'fixtures rolled back');
}catch(Throwable $e){$failed=true;echo 'FAIL '.($e instanceof RuntimeException&&!($e instanceof \Illuminate\Database\QueryException)?$e->getMessage():get_class($e)).' at '.basename($e->getFile()).':'.$e->getLine()."\n";}
finally{while(DB::transactionLevel()>$level)DB::rollBack();}
if($failed)exit(1);echo "BP_QRIS_PASS: mock dynamic checkout, signed reconciled callback, scoped accounts, rollback, LIVE OFF\n";
