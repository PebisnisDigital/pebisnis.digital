<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'||getenv('BP_CAMPAIGN_TEST')!=='1')exit(1);
require '/var/www/html/vendor/autoload.php';
$app=require '/var/www/html/bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\{DB,Http};
use Illuminate\Support\Str;
use Carbon\CarbonImmutable;
use App\Support\Business\{RuntimeGuard,PartnerProfile,PriceSchedule,ManualPayment as M,BuatQrisSandbox as Q,BuyerAccess as A,MessageTemplates as T,Notifications as N,Campaigns as C,OwnerCapture};
use App\Http\{BusinessTelegramWebhook,CampaignAdmin};
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
function ck(bool $ok,string $label):void{if(!$ok)throw new RuntimeException($label);echo "PASS $label\n";}
function cid():string{return (string)Str::uuid();}
function deny(callable $f,int $status,string $label):void{try{$f();}catch(HttpExceptionInterface $e){ck($e->getStatusCode()===$status,$label);return;}throw new RuntimeException($label);}
function chook(string $bot,string $secret,int $n,int $uid,string $text,?int $tg=null,bool $photo=false):void{
 $m=['from'=>['id'=>$uid,'is_bot'=>false],'chat'=>['id'=>$uid,'type'=>'private']];
 if($photo){$m['caption']=$text;$m['photo']=[['file_id'=>'fixture_photo_file_123']];}else $m['text']=$text;
 $u=$tg===null?['update_id'=>$n,'message'=>$m]:['update_id'=>$n,'callback_query'=>['from'=>$m['from'],'message'=>['from'=>['id'=>$tg,'is_bot'=>true],'chat'=>$m['chat']],'data'=>$text]];
 $r=\Illuminate\Http\Request::create('/business/telegram/'.$bot,'POST',[],[],[],['HTTP_X_TELEGRAM_BOT_API_SECRET_TOKEN'=>$secret,'CONTENT_TYPE'=>'application/json'],json_encode($u));(new BusinessTelegramWebhook())($r,$bot);
}
function cp(string $biz,string $bot):array{return json_decode(DB::table('bp_menu_preview')->where(['business_id'=>$biz,'bot_id'=>$bot,'mode'=>'OWNER'])->value('payload'),true,512,JSON_THROW_ON_ERROR);}
function cj(string $biz,string $kind='BROADCAST'){return DB::table('bp_campaign_job')->where(['business_id'=>$biz,'kind'=>$kind]);}
function ci():string{$im=imagecreatetruecolor(200,100);imagefill($im,0,0,imagecolorallocate($im,12,20,30));ob_start();imagepng($im);$raw=ob_get_clean();imagedestroy($im);return $raw;}
$level=0;$failed=false;
try{
 ck(RuntimeGuard::check('bp_web')&&C::ready(),'isolated schema LIVE OFF');
 $before=DB::table('bp_campaign_job')->count();$logs=DB::table('bp_campaign_log')->count();$level=DB::transactionLevel();DB::beginTransaction();
 $s=bin2hex(random_bytes(6));$base=['kind'=>'PARTNER','contact_name'=>'Synthetic Owner','days'=>365,'initial_price'=>150000,'bank_name'=>'Fixture Bank','bank_holder'=>'Fixture Holder','bank_account'=>'1234567890'];
 $a=PartnerProfile::save(null,$base+['name'=>'Fixture Alpha','slug'=>'fixture-'.$s.'-a','qris_merchant'=>'fixture-a-'.$s,'qris_api_key'=>'fixture-key-a-'.$s,'qris_webhook_secret'=>'fixture-sign-a-'.$s]);
 $b=PartnerProfile::save(null,$base+['name'=>'Fixture Beta','slug'=>'fixture-'.$s.'-b','qris_merchant'=>'fixture-b-'.$s,'qris_api_key'=>'fixture-key-b-'.$s,'qris_webhook_secret'=>'fixture-sign-b-'.$s]);
 foreach([[$a,150000],[$b,200000]] as [$biz,$amount]){$p=PriceSchedule::draft($biz,null,null,['currency'=>'IDR','normal'=>$amount]);PriceSchedule::confirm($biz,null,null,'IDR',$p['nonce']);}
 $ta=cid();$tb=cid();$tgA=random_int(200000000000,400000000000);$tgB=random_int(500000000000,900000000000);$sa=bin2hex(random_bytes(32));$sb=bin2hex(random_bytes(32));
 foreach([[$a,$ta,$tgA,$sa,'a'],[$b,$tb,$tgB,$sb,'b']] as [$biz,$bot,$tg,$sec,$suffix])DB::table('bp_bot')->insert(['id'=>$bot,'business_id'=>$biz,'telegram_bot_id'=>$tg,'username'=>'fixture'.$s.$suffix.'bot','status'=>'VERIFIED','connection_state'=>'CONNECTED','webhook_secret_hash'=>hash('sha256',$sec)]);
 config(['business.connection_enabled'=>true,'business.origin'=>'https://pebisnis-v3-web-staging.up.railway.app','business.new_bot_ids'=>$tgA.','.$tgB,'business.protected_bot_ids'=>'','business.menu_preview'=>true,'business.price_preview'=>true,'business.cs_preview'=>false]);
 $outbound=0;Http::preventStrayRequests();Http::fake(function()use(&$outbound){$outbound++;throw new RuntimeException('outbound forbidden');});
 foreach([[$a,$ta,$sa,10001],[$b,$tb,$sb,10002]] as [$biz,$bot,$secret,$uid]){$link=OwnerCapture::issue($biz,$bot);parse_str(parse_url($link['url'],PHP_URL_QUERY),$q);chook($bot,$secret,1,$uid,'/start '.$q['start']);OwnerCapture::approve($biz,$link['id'],(string)$uid);}
 $at=CarbonImmutable::now('UTC');$due=$at->setTimezone('Asia/Jakarta')->format('Y-m-d H:i');
 ck(!C::enabled($a)&&!C::enabled($b),'followup default off');
 N::member($a,$ta,20001);$d=C::draft($a,$ta,null,'FREE','No consent',null,$due);ck($d['count']===0,'registration not consent');
 chook($ta,$sa,2,20001,'/langganan');chook($ta,$sa,3,20002,'/langganan');chook($tb,$sb,2,20001,'/langganan');
 ck(DB::table('bp_marketing_consent')->where(['business_id'=>$a,'allowed'=>1])->count()===2,'explicit opt in');
 chook($ta,$sa,4,20002,'/stop');chook($ta,$sa,3,20002,'/langganan');
 ck(DB::table('bp_marketing_consent')->where(['business_id'=>$a,'telegram_user_id'=>20002])->value('allowed')==0,'stale opt in cannot override stop');
 $d=C::draft($a,$ta,null,'FREE','Sandbox media','https://example.com/test.png',$due);ck($d['count']===1&&$d['media']==='https://example.com/test.png'&&cj($a)->count()===0,'preview scoped audience and media');
 deny(fn()=>C::confirm($b,null,null,$d['nonce']),409,'foreign nonce denied');
 deny(fn()=>C::draft($a,$tb,null,'FREE','Wrong bot',null,$due),403,'foreign bot denied');
 deny(fn()=>C::draft($a,$ta,null,'FREE','Invalid','http://example.com/x',$due),422,'invalid media denied');
 ck(C::confirm($a,null,null,$d['nonce'])===1,'confirm queues one recipient');
 deny(fn()=>C::confirm($a,null,null,$d['nonce']),409,'replay confirmation denied');
 ck(cj($a)->value('recipient')==20001&&cj($a)->value('bot_id')===$ta&&cj($b)->count()===0,'queue tenant and recipient scoped');
 chook($ta,$sa,5,20001,'/stop');$r=C::tick($a,$at->addMinute());ck($r['skipped']===1&&$r['simulated']===0,'opt out after confirmation skipped');
 ck(DB::table('bp_marketing_consent')->where(['business_id'=>$b,'telegram_user_id'=>20001])->value('allowed')==1,'stop isolated to own bot');
 chook($ta,$sa,6,20001,'/langganan');
 $p=T::draft($a,null,null,'offer','Penawaran khusus {{nama_bisnis}} {{harga}}');T::confirm($a,null,null,'offer',$p['nonce']);
 $d=C::draft($a,$ta,null,'FREE','',null,$due,false,true);ck(str_contains($d['body'],'Penawaran khusus Fixture Alpha Rp150.000'),'offer template actual price');
 C::confirm($a,null,null,$d['nonce']);C::cancel($a,null,null,$d['id']);$r=C::tick($a,$at->addMinutes(2));ck($r['skipped']===1,'cancel skips remaining queue');
 $dueFuture=$at->addMinutes(10)->setTimezone('Asia/Jakarta')->format('Y-m-d H:i');
 chook($ta,$sa,7,10001,'/broadcast FREE '.$dueFuture.' Foto uji',null,true);$p=cp($a,$ta);$nonce=$p['reply_markup']['inline_keyboard'][0][0]['callback_data'];
 ck(str_starts_with($nonce,'bp:bc:')&&str_contains($p['text'],'Media foto'),'owner photo draft preview');
 chook($ta,$sa,8,20001,$nonce,$tgA);ck(cj($a)->count()===2,'customer cannot confirm owner draft');
 chook($tb,$sb,9,10001,$nonce,$tgB);ck(cj($b)->count()===0,'foreign owner callback denied');
 chook($ta,$sa,10,10001,$nonce,$tgA);ck(cj($a)->where('media_ref','TG:fixture_photo_file_123')->count()===1,'owner photo reference confirmed');
 $r=C::tick($a,$at->addMinutes(3));ck($r['simulated']===0,'future campaign not due');
 $r=C::tick($a,$at->addMinutes(11),true);ck($r['retry']===1,'failed first attempt retries');
 $r=C::tick($a,$at->addMinutes(12),true);ck($r['retry']===1,'failed second attempt retries');
 $r=C::tick($a,$at->addMinutes(17),true);ck($r['failed']===1,'third failure terminal');
 ck(DB::table('bp_campaign_log')->where('job_id',cj($a)->where('media_ref','TG:fixture_photo_file_123')->value('id'))->count()===3,'retry log append only');
 $i=M::issue($a,null,null,cid());A::bind($a,$ta,20001,'MANUAL',$i['id'],$i['token']);
 ck(C::segment($a,20001,$at)==='PENDING'&&C::segment($b,20001,$at)==='FREE','pending segment isolated');
 chook($ta,$sa,11,10001,'/followup on');ck(C::enabled($a)&&!C::enabled($b),'owner followup switch isolated');
 deny(fn()=>C::set($b,$tb,10001,true),403,'foreign owner settings denied');
 $p=T::draft($a,null,null,'followup','Pengingat khusus {{invoice}} {{nominal}} {{link_checkout}}');T::confirm($a,null,null,'followup',$p['nonce']);
 $r=C::tick($a,$at->addMinutes(65),true);ck($r['retry']===1&&cj($a,'FOLLOWUP')->count()===1,'automatic followup scheduled and retried');
 ck(str_contains(cj($a,'FOLLOWUP')->value('body'),'Pengingat khusus')&&!str_contains(cj($a,'FOLLOWUP')->value('body'),$i['token']),'followup template no secret');
 M::submit($i['id'],$i['token'],'TEST-CAMPAIGN-A',ci());M::decide($a,null,null,$i['id'],'APPROVED');
 $r=C::tick($a,$at->addMinutes(66));ck($r['skipped']===1&&C::segment($a,20001,$at)==='PAID','paid manual stops queued reminder');
 C::tick($a,$at->addHours(2));ck(cj($a,'FOLLOWUP')->count()===1,'paid buyer no more followup');
 $d=C::draft($a,$ta,null,'PAID','Info pembeli',null,$due);ck($d['count']===1,'paid segment available');
 C::confirm($a,null,null,$d['nonce']);$r=C::tick($a,$at->addHours(3));ck($r['simulated']===1,'paid broadcast permitted with consent');
 $q=Q::issue($b,cid());A::bind($b,$tb,20001,'QRIS',$q['id'],$q['token']);C::set($b,null,null,true);
 $r=C::tick($b,$at->addMinutes(12),true);ck($r['retry']===1&&cj($b,'FOLLOWUP')->count()===1,'QRIS reminder before expiry');
 Q::simulate($b,$q['id'],'success');$r=C::tick($b,$at->addMinutes(13));ck($r['skipped']===1&&C::segment($b,20001,$at)==='PAID','QRIS paid stops retry');
 for($n=30001;$n<=30025;$n++)C::consent($b,$tb,$n,true,$n);
 $d=C::draft($b,$tb,null,'FREE','Rate limit test',null,$due);ck(C::confirm($b,null,null,$d['nonce'])===25,'25 opted in recipients');
 $r=C::tick($b,$at->addHours(1));ck($r['simulated']===20,'20 per minute limit');
 $r=C::tick($b,$at->addHours(1));ck($r['simulated']===0,'repeat tick cannot bypass rate');
 $r=C::tick($b,$at->addHours(1)->addMinute());ck($r['simulated']===5,'remaining recipients next minute');
 $app['session']->driver()->start();$app['view']->share('errors',new \Illuminate\Support\ViewErrorBag());
 $html=view('business.campaigns',['business'=>DB::table('bp_business')->where('id',$a)->first(),'bots'=>DB::table('bp_bot')->where('business_id',$a)->get(),'enabled'=>C::enabled($a),'rows'=>C::rows($a),'jobs'=>C::jobs($a),'logs'=>C::logs($a),'preview'=>null])->render();ck(str_contains($html,'Delivery log sandbox')&&str_contains($html,'Buat Preview'),'admin view renders');
 $req=\Illuminate\Http\Request::create('/admin/mitra/'.$a.'/broadcast','GET');$req->setLaravelSession($app['session']->driver());deny(fn()=>(new CampaignAdmin())->page($req,$a),403,'anonymous admin denied');
 ck($outbound===0&&Http::recorded()->isEmpty(),'zero outbound requests');
 DB::rollBack();ck(DB::table('bp_campaign_job')->count()===$before&&DB::table('bp_campaign_log')->count()===$logs&&!DB::table('bp_business')->whereIn('id',[$a,$b])->exists(),'fixtures rolled back');
}catch(Throwable $e){$failed=true;echo 'FAIL '.($e instanceof RuntimeException&&!($e instanceof \Illuminate\Database\QueryException)?$e->getMessage():get_class($e)).' at '.basename($e->getFile()).':'.$e->getLine()."\n";}
finally{while(DB::transactionLevel()>$level)DB::rollBack();}
if($failed)exit(1);echo "BP_CAMPAIGN_PASS: consent, segments, scoped campaign, media refs, paid stop, retry, limits, rollback, LIVE OFF\n";
