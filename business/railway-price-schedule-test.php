<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'||getenv('BP_PRICE_SCHEDULE_TEST')!=='1')exit(1);
require '/var/www/html/vendor/autoload.php';
$app=require '/var/www/html/bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\{DB,Http};
use Illuminate\Support\Str;
use App\Support\Business\{RuntimeGuard,PartnerProfile,PriceSchedule,SingleProduct,OwnerCapture,SandboxPayments};
use App\Http\{BusinessTelegramWebhook,PriceScheduleAdmin};
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
function ck(bool $ok,string $label):void{if(!$ok)throw new RuntimeException($label);echo "PASS $label\n";}
function deny(callable $f,int $status,string $label):void{try{$f();}catch(HttpExceptionInterface $e){ck($e->getStatusCode()===$status,$label);return;}throw new RuntimeException($label);}
function message(int $n,int $uid,string $s):array{return ['update_id'=>$n,'message'=>['message_id'=>$n,'from'=>['id'=>$uid,'is_bot'=>false],'chat'=>['id'=>$uid,'type'=>'private'],'text'=>$s]];}
function callback(int $n,int $uid,int $bot,string $s):array{return ['update_id'=>$n,'callback_query'=>['from'=>['id'=>$uid,'is_bot'=>false],'message'=>['from'=>['id'=>$bot,'is_bot'=>true],'chat'=>['id'=>$uid,'type'=>'private']],'data'=>$s]];}
function hook(string $bot,string $secret,array $u):int{$r=\Illuminate\Http\Request::create('/business/telegram/'.$bot,'POST',[],[],[],['HTTP_X_TELEGRAM_BOT_API_SECRET_TOKEN'=>$secret,'CONTENT_TYPE'=>'application/json'],json_encode($u));return (new BusinessTelegramWebhook())($r,$bot)->getStatusCode();}
function menuPayload(string $biz,string $bot):array{return json_decode(DB::table('bp_menu_preview')->where(['business_id'=>$biz,'bot_id'=>$bot,'mode'=>'OWNER'])->value('payload'),true,512,JSON_THROW_ON_ERROR);}
$level=0;$failed=false;
try{
 ck(RuntimeGuard::check('bp_web')&&PriceSchedule::ready(),'isolated schema and LIVE OFF');
 $before=DB::table('bp_price')->count();$level=DB::transactionLevel();DB::beginTransaction();
 $s=bin2hex(random_bytes(6));$a=PartnerProfile::save(null,['name'=>'Synthetic A','slug'=>'fixture-'.$s.'-a','kind'=>'PARTNER','contact_name'=>'Owner A','initial_price'=>150000,'days'=>365]);$b=PartnerProfile::save(null,['name'=>'Synthetic B','slug'=>'fixture-'.$s.'-b','kind'=>'PARTNER','contact_name'=>'Owner B','initial_price'=>200000,'days'=>365]);
 $ta=(string)Str::uuid();$tb=(string)Str::uuid();$tgA=random_int(200000000000,400000000000);$tgB=random_int(500000000000,900000000000);$sa=bin2hex(random_bytes(32));$sb=bin2hex(random_bytes(32));
 foreach([[$a,$ta,$tgA,$sa,'a'],[$b,$tb,$tgB,$sb,'b']] as [$biz,$bot,$tg,$secret,$suffix])DB::table('bp_bot')->insert(['id'=>$bot,'business_id'=>$biz,'telegram_bot_id'=>$tg,'username'=>'fixture'.$s.$suffix.'bot','status'=>'VERIFIED','connection_state'=>'CONNECTED','webhook_secret_hash'=>hash('sha256',$secret)]);
 config(['business.connection_enabled'=>true,'business.origin'=>'https://pebisnis-v3-web-staging.up.railway.app','business.new_bot_ids'=>$tgA.','.$tgB,'business.protected_bot_ids'=>'','business.menu_preview'=>true,'business.price_preview'=>true,'business.cs_preview'=>false,'business.payment_sandbox'=>true,'business.license_sandbox'=>false]);
 Http::preventStrayRequests();$outbound=0;Http::fake(function()use(&$outbound){$outbound++;throw new RuntimeException('outbound forbidden');});
 ck(PriceSchedule::data($a)['amount']===150000&&PriceSchedule::data($a)['status']==='INITIAL_DRAFT','initial profile price prefill');
 ck(!DB::table('bp_offer')->where('business_id',$a)->exists(),'prefill not a sale offer');
 $tz=new DateTimeZone('Asia/Jakarta');$start=(new DateTimeImmutable('now',$tz))->modify('+1 day')->setTime(8,0);$end=$start->modify('+1 day');$raw=['currency'=>'IDR','normal'=>150000,'promo'=>75000,'start'=>$start->format('Y-m-d H:i'),'end'=>$end->format('Y-m-d H:i')];
 $d=PriceSchedule::draft($a,null,null,$raw);ck(PriceSchedule::data($a)['current']===null,'draft does not change current');
 deny(fn()=>PriceSchedule::confirm($b,null,null,'IDR',$d['nonce']),409,'cross tenant nonce denied');
 deny(fn()=>PriceSchedule::confirm($a,null,null,'IDR',str_repeat('0',32)),409,'wrong nonce denied');
 ck(PriceSchedule::confirm($a,null,null,'IDR',$d['nonce'])===1,'admin confirms without fake owner');
 $pa=PriceSchedule::data($a,'IDR',$start->modify('-1 second'));ck($pa['amount']===150000&&$pa['status']==='SCHEDULED'&&$pa['target']===$start->getTimestamp(),'normal before promo');
 ck(PriceSchedule::data($a,'IDR',$start)['amount']===75000,'promo at exact start');
 ck(PriceSchedule::data($a,'IDR',$end->modify('-1 second'))['amount']===75000,'promo before exact end');
 $expired=PriceSchedule::data($a,'IDR',$end);ck($expired['amount']===150000&&$expired['status']==='ENDED'&&$expired['target']===null,'normal at exact end without scheduler');
 ck($pa['current']->changed_by===null&&$pa['history']->count()===1,'admin revision attribution');
 deny(fn()=>PriceSchedule::confirm($a,null,null,'IDR',$d['nonce']),409,'nonce replay denied');
 deny(fn()=>PriceSchedule::draft($a,null,null,array_replace($raw,['promo'=>150000])),422,'invalid equal promo denied');
 deny(fn()=>PriceSchedule::draft($a,null,null,array_replace($raw,['end'=>$raw['start']])),422,'invalid period denied');
 deny(fn()=>PriceSchedule::draft($a,null,null,array_replace($raw,['start'=>'2027-02-30 08:00'])),422,'invalid calendar date denied');
 $d=PriceSchedule::draft($b,null,null,['currency'=>'IDR','normal'=>200000]);PriceSchedule::confirm($b,null,null,'IDR',$d['nonce']);
 ck(PriceSchedule::data($b)['amount']===200000&&PriceSchedule::data($a)['amount']===150000,'tenant price isolation');
 $offer=DB::table('bp_offer')->where(['business_id'=>$a,'catalog_id'=>SingleProduct::ID,'currency'=>'IDR'])->first();
 $order=SandboxPayments::checkout($a,$offer->id,(string)Str::uuid());ck((int)DB::table('bp_sandbox_order')->where(['business_id'=>$a,'id'=>$order])->value('amount')===150000,'sandbox checkout uses scheduled price');
 hook($ta,$sa,message(1,10001,'/harga IDR 99999'));ck(DB::table('bp_price')->where('business_id',$a)->count()===1,'customer cannot change price');
 $link=OwnerCapture::issue($a,$ta);parse_str(parse_url($link['url'],PHP_URL_QUERY),$q);hook($ta,$sa,message(2,10001,'/start '.$q['start']));hook($ta,$sa,message(3,10001,'/harga IDR 99999'));ck(DB::table('bp_price')->where('business_id',$a)->count()===1,'unapproved owner denied');
 OwnerCapture::approve($a,$link['id'],'10001');
 hook($ta,$sa,message(4,10001,'/harga IDR 180000 90000 7'));$p=menuPayload($a,$ta);$nonce=$p['reply_markup']['inline_keyboard'][0][0]['callback_data'];ck(str_starts_with($nonce,'bp:p:IDR:')&&PriceSchedule::data($a)['amount']===150000,'owner preview without mutation');
 hook($ta,$sa,callback(5,20001,$tgA,$nonce));ck(PriceSchedule::data($a)['amount']===150000,'customer confirmation denied');
 hook($tb,$sb,callback(6,10001,$tgB,$nonce));ck(PriceSchedule::data($b)['amount']===200000,'foreign tenant confirmation denied');
 hook($ta,$sa,callback(7,10001,$tgB,$nonce));ck(PriceSchedule::data($a)['amount']===150000,'foreign bot callback denied');
 hook($ta,$sa,callback(8,10001,$tgA,$nonce));$d=PriceSchedule::data($a);ck($d['amount']===90000&&$d['status']==='PROMO'&&(int)$d['current']->changed_by===10001,'owner confirms active test promo');
 ck($d['history']->count()===2,'immutable revision history');
 ck((int)DB::table('bp_sandbox_order')->where(['business_id'=>$a,'id'=>$order])->value('amount')===150000,'old checkout price immutable');
 $order2=SandboxPayments::checkout($a,$offer->id,(string)Str::uuid());ck((int)DB::table('bp_sandbox_order')->where(['business_id'=>$a,'id'=>$order2])->value('amount')===90000,'new checkout uses promo');
 hook($ta,$sa,callback(9,10001,$tgA,$nonce));ck(PriceSchedule::data($a)['history']->count()===2,'owner nonce replay denied');
 $d=PriceSchedule::draft($a,null,null,['currency'=>'IDR','normal'=>190000]);$new=PriceSchedule::draft($a,$ta,10001,['currency'=>'IDR','normal'=>175000]);deny(fn()=>PriceSchedule::confirm($a,null,null,'IDR',$d['nonce']),409,'new draft invalidates older admin draft');
 DB::table('bp_price_schedule_draft')->where(['business_id'=>$a,'currency'=>'IDR'])->update(['expires_at'=>now('UTC')->subMinute()]);deny(fn()=>PriceSchedule::confirm($a,$ta,10001,'IDR',$new['nonce']),409,'expired draft denied');
 $d=PriceSchedule::draft($a,null,null,['currency'=>'IDR','normal'=>160000]);PriceSchedule::confirm($a,null,null,'IDR',$d['nonce']);ck(PriceSchedule::data($a)['status']==='NORMAL'&&PriceSchedule::data($a)['amount']===160000,'remove promo with new revision');
 $start=(new DateTimeImmutable('now',$tz))->modify('+2 days')->setTime(10,0);$end=$start->modify('+2 hours');
 hook($ta,$sa,message(10,10001,'/harga IDR 160000 80000 '.$start->format('Y-m-d H:i').' '.$end->format('Y-m-d H:i')));$p=menuPayload($a,$ta);$nonce=$p['reply_markup']['inline_keyboard'][0][0]['callback_data'];hook($ta,$sa,callback(11,10001,$tgA,$nonce));ck(PriceSchedule::data($a,'IDR',$start)['amount']===80000&&PriceSchedule::data($a)['status']==='SCHEDULED','owner explicit local schedule');
 $app['session']->driver()->start();$app['view']->share('errors',new \Illuminate\Support\ViewErrorBag());
 $html=view('business.price-schedule',PriceSchedule::data($a)+['preview'=>null])->render();ck(str_contains($html,'price-countdown')&&str_contains($html,'Riwayat harga'),'admin countdown and history view');
 $req=\Illuminate\Http\Request::create('/admin/mitra/'.$a.'/harga','GET');$req->setLaravelSession($app['session']->driver());deny(fn()=>(new PriceScheduleAdmin())->page($req,$a),403,'anonymous admin denied');
 DB::table('bp_owner')->where(['business_id'=>$a,'telegram_user_id'=>10001])->update(['revoked_at'=>now('UTC')]);deny(fn()=>PriceSchedule::draft($a,$ta,10001,['currency'=>'IDR','normal'=>1]),403,'revoked owner denied');
 ck(DB::table('bp_offer')->whereIn('business_id',[$a,$b])->where('catalog_id','<>',SingleProduct::ID)->count()===0,'single catalog retained');
 ck(DB::table('bp_audit')->whereIn('business_id',[$a,$b])->where('action','PRICE_SCHEDULE_CONFIRMED')->count()===5,'confirmation audit trail');
 ck($outbound===0&&Http::recorded()->isEmpty(),'zero outbound requests');
 DB::rollBack();ck(DB::table('bp_price')->count()===$before&&!DB::table('bp_business')->whereIn('id',[$a,$b])->exists(),'fixtures rolled back');
}catch(Throwable $e){$failed=true;echo 'FAIL '.($e instanceof RuntimeException?$e->getMessage():get_class($e)).' at '.basename($e->getFile()).':'.$e->getLine()."\n";}
finally{while(DB::transactionLevel()>$level)DB::rollBack();}
if($failed)exit(1);echo "BP_PRICE_SCHEDULE_PASS: scheduled promo, scoped revisions, immutable checkout, rollback, LIVE OFF\n";
