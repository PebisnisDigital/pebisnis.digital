<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'||getenv('BP_NOTIFY_TEST')!=='1')exit(1);
require '/var/www/html/vendor/autoload.php';
$app=require '/var/www/html/bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\{DB,Http};
use Illuminate\Support\Str;
use Carbon\CarbonImmutable;
use App\Support\Business\{RuntimeGuard,PartnerProfile,PriceSchedule,SingleProduct,ManualPayment as M,BuatQrisSandbox as Q,BuyerAccess as A,MessageTemplates as T,Notifications as N,OwnerCapture,LicenseSandbox as L};
use App\Http\{BusinessTelegramWebhook,NotificationAdmin};
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
function ck(bool $ok,string $label):void{if(!$ok)throw new RuntimeException($label);echo "PASS $label\n";}
function nid():string{return (string)Str::uuid();}
function nhook(string $bot,string $secret,int $n,int $uid,string $text):void{
 $u=['update_id'=>$n,'message'=>['message_id'=>$n,'from'=>['id'=>$uid,'is_bot'=>false],'chat'=>['id'=>$uid,'type'=>'private'],'text'=>$text]];
 $r=\Illuminate\Http\Request::create('/business/telegram/'.$bot,'POST',[],[],[],['HTTP_X_TELEGRAM_BOT_API_SECRET_TOKEN'=>$secret,'CONTENT_TYPE'=>'application/json'],json_encode($u));(new BusinessTelegramWebhook())($r,$bot);
}
function nq(string $biz,string $key){return DB::table('bp_notify_job')->where(['business_id'=>$biz,'event_key'=>$key]);}
function ni(int $color):string{$im=imagecreatetruecolor(200,100);imagefill($im,0,0,imagecolorallocate($im,$color,20,30));ob_start();imagepng($im);$raw=ob_get_clean();imagedestroy($im);return $raw;}
function deny(callable $f,int $status,string $label):void{try{$f();}catch(HttpExceptionInterface $e){ck($e->getStatusCode()===$status,$label);return;}throw new RuntimeException($label);}
$level=0;$failed=false;
try{
 ck(RuntimeGuard::check('bp_web')&&N::ready(),'isolated schema LIVE OFF');
 $before=DB::table('bp_notify_job')->count();$logBefore=DB::table('bp_notify_log')->count();$level=DB::transactionLevel();DB::beginTransaction();
 $s=bin2hex(random_bytes(6));$base=['kind'=>'PARTNER','contact_name'=>'Synthetic Owner','days'=>365,'initial_price'=>150000,'bank_name'=>'Fixture Bank','bank_holder'=>'Fixture Holder','bank_account'=>'1234567890'];
 $a=PartnerProfile::save(null,$base+['name'=>'Fixture Alpha','slug'=>'fixture-'.$s.'-a','qris_merchant'=>'fixture-a-'.$s,'qris_api_key'=>'fixture-key-a-'.$s,'qris_webhook_secret'=>'fixture-sign-a-'.$s]);
 $b=PartnerProfile::save(null,$base+['name'=>'Fixture Beta','slug'=>'fixture-'.$s.'-b','qris_merchant'=>'fixture-b-'.$s,'qris_api_key'=>'fixture-key-b-'.$s,'qris_webhook_secret'=>'fixture-sign-b-'.$s]);
 foreach([[$a,150000],[$b,200000]] as [$biz,$amount]){$p=PriceSchedule::draft($biz,null,null,['currency'=>'IDR','normal'=>$amount]);PriceSchedule::confirm($biz,null,null,'IDR',$p['nonce']);}
 $ta=nid();$tb=nid();$tgA=random_int(200000000000,400000000000);$tgB=random_int(500000000000,900000000000);$sa=bin2hex(random_bytes(32));$sb=bin2hex(random_bytes(32));
 foreach([[$a,$ta,$tgA,$sa,'a'],[$b,$tb,$tgB,$sb,'b']] as [$biz,$bot,$tg,$sec,$suffix])DB::table('bp_bot')->insert(['id'=>$bot,'business_id'=>$biz,'telegram_bot_id'=>$tg,'username'=>'fixture'.$s.$suffix.'bot','status'=>'VERIFIED','connection_state'=>'CONNECTED','webhook_secret_hash'=>hash('sha256',$sec)]);
 config(['business.connection_enabled'=>true,'business.origin'=>'https://pebisnis-v3-web-staging.up.railway.app','business.new_bot_ids'=>$tgA.','.$tgB,'business.protected_bot_ids'=>'','business.menu_preview'=>true,'business.price_preview'=>true,'business.cs_preview'=>false,'business.license_sandbox'=>true]);
 $outbound=0;Http::preventStrayRequests();Http::fake(function()use(&$outbound){$outbound++;throw new RuntimeException('outbound forbidden');});
 foreach([[$a,$ta,$sa,10001],[$b,$tb,$sb,10002]] as [$biz,$bot,$secret,$uid]){$link=OwnerCapture::issue($biz,$bot);parse_str(parse_url($link['url'],PHP_URL_QUERY),$q);nhook($bot,$secret,1,$uid,'/start '.$q['start']);OwnerCapture::approve($biz,$link['id'],(string)$uid);}
 ck(count(N::settings($a))===17&&N::settings($a)['owner_daily']['hour']===7,'17 defaults and default report hour');
 $d=T::draft($a,null,null,'welcome','Halo khusus {{nama_bisnis}}');T::confirm($a,null,null,'welcome',$d['nonce']);
 $d=T::draft($a,null,null,'paid','LUNAS KHUSUS {{invoice}} {{nominal}}');T::confirm($a,null,null,'paid',$d['nonce']);
 nhook($ta,$sa,2,20001,'/daftar');ck(nq($a,'owner_member')->count()===1&&nq($a,'customer_welcome')->count()===1,'explicit registration triggers two roles');
 ck(str_contains(nq($a,'customer_welcome')->value('body'),'Halo khusus Fixture Alpha'),'welcome uses tenant template');
 ck(DB::table('bp_member')->where(['business_id'=>$a,'telegram_user_id'=>20001,'status'=>'HOLD'])->whereNull('consent_at')->exists(),'registration not marketing consent');
 nhook($ta,$sa,3,20001,'/daftar');ck(nq($a,'owner_member')->count()===1,'repeat registration deduped');
 nhook($ta,$sa,4,20001,'/notifikasi owner_paid off');ck(N::settings($a)['owner_paid']['enabled'],'customer cannot change owner settings');
 nhook($ta,$sa,5,10001,'/notifikasi owner_daily on 9');ck(N::settings($a)['owner_daily']['hour']===9&&N::settings($b)['owner_daily']['hour']===7,'owner setting isolated');
 deny(fn()=>N::set($b,$tb,10001,'owner_paid',false),403,'foreign owner denied');
 $i=M::issue($a,null,null,nid());ck(nq($a,'owner_checkout')->count()===1&&nq($a,'customer_checkout')->count()===0,'unbound invoice owner only');
 A::bind($a,$ta,20001,'MANUAL',$i['id'],$i['token']);ck(nq($a,'customer_checkout')->count()===1&&nq($a,'owner_checkout')->count()===1,'bound customer checkout deduped');
 ck(!str_contains(nq($a,'customer_checkout')->value('body'),$i['token']),'checkout secret absent from queue');
 M::submit($i['id'],$i['token'],'TEST-NOTIFY-1',ni(11));ck(nq($a,'owner_proof')->count()===1&&nq($a,'customer_proof')->count()===1,'proof event');
 M::decide($a,null,null,$i['id'],'APPROVED');ck(nq($a,'owner_paid')->count()===1&&nq($a,'customer_paid')->count()===1&&nq($a,'customer_thanks')->count()===1,'manual paid and thanks');
 ck(str_contains(nq($a,'customer_paid')->value('body'),'LUNAS KHUSUS')&&str_contains(nq($a,'customer_paid')->value('body'),'Rp150.000'),'paid template actual invoice amount');
 $g=A::rows($a)->first();$magic=A::issue($a,$g->id);ck(nq($a,'owner_magic')->count()===1&&nq($a,'customer_magic')->count()===1,'magic issuance event');
 ck(!str_contains(nq($a,'customer_magic')->value('body'),$magic)&&str_contains(nq($a,'customer_magic')->value('body'),'PREVIEW'),'no bearer link in notification queue');
 $j=M::issue($a,null,null,nid());A::bind($a,$ta,20002,'MANUAL',$j['id'],$j['token']);M::submit($j['id'],$j['token'],'TEST-NOTIFY-2',ni(22));M::decide($a,null,null,$j['id'],'REJECTED');ck(nq($a,'owner_rejected')->count()===1&&nq($a,'customer_rejected')->count()===1,'manual rejection');
 $k=Q::issue($b,nid());A::bind($b,$tb,20001,'QRIS',$k['id'],$k['token']);Q::simulate($b,$k['id'],'success');ck(nq($b,'owner_paid')->count()===1&&nq($b,'customer_paid')->count()===1,'QRIS paid event');
 ck(nq($b,'customer_paid')->value('recipient')==20001&&nq($b,'customer_paid')->value('bot_id')===$tb&&!str_contains(nq($b,'customer_paid')->value('body'),'LUNAS KHUSUS'),'same identity across tenants separated');
 $f=Q::issue($b,nid());A::bind($b,$tb,20002,'QRIS',$f['id'],$f['token']);Q::simulate($b,$f['id'],'failed');ck(nq($b,'customer_rejected')->count()===1,'QRIS failed event');
 N::set($b,null,null,'owner_checkout',false);$u=Q::issue($b,nid());ck(nq($b,'owner_checkout')->count()===2,'disabled event not enqueued');
 L::plan('Fixture plan '.$s,30,10000);$plan=DB::table('bp_sb_license_plan')->where('name','Fixture plan '.$s)->value('id');$order=nid();L::checkout($a,SingleProduct::ID,$plan,$order);L::settle($a,SingleProduct::ID,$order);L::settle($a,SingleProduct::ID,$order);
 ck(nq($a,'owner_license')->count()===1,'license renewal deduped');L::suspend($a,SingleProduct::ID,true);L::suspend($a,SingleProduct::ID,true);ck(nq($a,'owner_license')->count()===2,'license state transition deduped');
 N::set($a,null,null,'customer_thanks',false);
 $at=CarbonImmutable::now('UTC')->addSecond();$bCount=N::rows($b)->count();$result=N::tick($a,$at,true);ck($result['retry']>0&&$result['skipped']>=1,'retry and disabled queued event skipped');
 ck(nq($a,'customer_thanks')->value('state')==='SKIPPED','switch checked during processing');
 ck(N::logs($b)->isEmpty()&&N::rows($b)->count()===$bCount,'tick scoped to one business');
 $at2=$at->addMinute();$r=N::tick($a,$at2,true);ck($r['retry']>0,'second attempt retry');
 $at3=$at2->addMinutes(5);$r=N::tick($a,$at3,true);ck($r['failed']>0&&nq($a,'owner_paid')->value('attempts')==3,'bounded third failure');
 ck(N::logs($a)->where('job_id',nq($a,'owner_paid')->value('id'))->count()===3,'append-only retry logs');
 $r=N::tick($b,$at3);ck($r['simulated']>0&&nq($b,'customer_paid')->value('state')==='SIMULATED','success is simulation only');
 $r=N::tick($b,$at3);ck($r['simulated']===0,'repeat tick no duplicate deliveries');
 $schedule=CarbonImmutable::parse('2027-02-01 10:00:00','Asia/Jakarta');N::tick($a,$schedule);$counts=[];foreach(['daily','weekly','monthly'] as $period){$counts[$period]=nq($a,'owner_'.$period)->count();ck($counts[$period]>=1,'scheduled '.$period.' report');}
 N::tick($a,$schedule);foreach($counts as $period=>$n)ck(nq($a,'owner_'.$period)->count()===$n,'dedupe '.$period.' report');
 $late=M::issue($a,null,null,nid());DB::table('bp_owner')->where(['business_id'=>$a,'telegram_user_id'=>10001])->update(['revoked_at'=>now('UTC')]);N::tick($a,$schedule->addHour());ck(nq($a,'owner_checkout')->where('state','SKIPPED')->exists(),'revoked owner skipped');
 $app['session']->driver()->start();$app['view']->share('errors',new \Illuminate\Support\ViewErrorBag());$html=view('business.notifications',['business'=>DB::table('bp_business')->where('id',$a)->first(),'settings'=>N::settings($a),'jobs'=>N::rows($a),'logs'=>N::logs($a)])->render();ck(str_contains($html,'Delivery log simulasi')&&str_contains($html,'Proses Uji'),'admin view rendered');
 $req=\Illuminate\Http\Request::create('/admin/mitra/'.$a.'/notifikasi','GET');$req->setLaravelSession($app['session']->driver());deny(fn()=>(new NotificationAdmin())->page($req,$a),403,'anonymous admin denied');
 ck($outbound===0&&Http::recorded()->isEmpty(),'zero outbound requests');
 DB::rollBack();ck(DB::table('bp_notify_job')->count()===$before&&DB::table('bp_notify_log')->count()===$logBefore&&!DB::table('bp_business')->whereIn('id',[$a,$b])->exists(),'fixtures rolled back');
}catch(Throwable $e){$failed=true;echo 'FAIL '.($e instanceof RuntimeException&&!($e instanceof \Illuminate\Database\QueryException)?$e->getMessage():get_class($e)).' at '.basename($e->getFile()).':'.$e->getLine()."\n";}
finally{while(DB::transactionLevel()>$level)DB::rollBack();}
if($failed)exit(1);echo "BP_NOTIFY_PASS: scoped event notifications, settings, report schedules, retry, rollback, LIVE OFF\n";
