<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'||getenv('BP_ANALYTICS_TEST')!=='1')exit(1);
require '/var/www/html/vendor/autoload.php';
$app=require '/var/www/html/bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\{DB,Http};
use Illuminate\Support\Str;
use App\Support\Business\{RuntimeGuard,PartnerProfile,PriceSchedule,SingleProduct,ManualPayment as M,BuatQrisSandbox as Q,BuyerAccess as A,BusinessAnalytics as B,OwnerCapture};
use App\Http\{BusinessTelegramWebhook,BusinessAnalyticsAdmin};
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
function ck(bool $ok,string $label):void{if(!$ok)throw new RuntimeException($label);echo "PASS $label\n";}
function aid():string{return (string)Str::uuid();}
function ahook(string $bot,string $secret,int $i,int $uid,string $text):int{$u=['update_id'=>$i,'message'=>['message_id'=>$i,'from'=>['id'=>$uid,'is_bot'=>false],'chat'=>['id'=>$uid,'type'=>'private'],'text'=>$text]];$r=\Illuminate\Http\Request::create('/business/telegram/'.$bot,'POST',[],[],[],['HTTP_X_TELEGRAM_BOT_API_SECRET_TOKEN'=>$secret,'CONTENT_TYPE'=>'application/json'],json_encode($u));return (new BusinessTelegramWebhook())($r,$bot)->getStatusCode();}
function acallback(string $bot,string $secret,int $i,int $uid,int $tg,string $menu):void{$u=['update_id'=>$i,'callback_query'=>['from'=>['id'=>$uid,'is_bot'=>false],'message'=>['from'=>['id'=>$tg,'is_bot'=>true],'chat'=>['id'=>$uid,'type'=>'private']],'data'=>'bp:o:'.$menu]];$r=\Illuminate\Http\Request::create('/business/telegram/'.$bot,'POST',[],[],[],['HTTP_X_TELEGRAM_BOT_API_SECRET_TOKEN'=>$secret,'CONTENT_TYPE'=>'application/json'],json_encode($u));(new BusinessTelegramWebhook())($r,$bot);}
function apreview(string $biz,string $bot):string{return json_decode(DB::table('bp_menu_preview')->where(['business_id'=>$biz,'bot_id'=>$bot,'mode'=>'OWNER'])->value('payload'),true,512,JSON_THROW_ON_ERROR)['text'];}
function aimage(int $color):string{$im=imagecreatetruecolor(200,100);imagefill($im,0,0,imagecolorallocate($im,$color,20,30));ob_start();imagepng($im);$raw=ob_get_clean();imagedestroy($im);return $raw;}
$level=0;$failed=false;
try{
 ck(RuntimeGuard::check('bp_web')&&B::ready(),'isolated schema LIVE OFF');
 $baseline=B::snapshot(null);$level=DB::transactionLevel();DB::beginTransaction();
 $s=bin2hex(random_bytes(6));$base=['kind'=>'PARTNER','contact_name'=>'Synthetic Owner','days'=>365,'initial_price'=>150000,'bank_name'=>'Fixture Bank','bank_holder'=>'Fixture Holder','bank_account'=>'1234567890'];
 $a=PartnerProfile::save(null,$base+['name'=>'Fixture Alpha','slug'=>'fixture-'.$s.'-a','qris_merchant'=>'fixture-a-'.$s,'qris_api_key'=>'fixture-key-a-'.$s,'qris_webhook_secret'=>'fixture-sign-a-'.$s]);
 $b=PartnerProfile::save(null,$base+['name'=>'Fixture Beta','slug'=>'fixture-'.$s.'-b','qris_merchant'=>'fixture-b-'.$s,'qris_api_key'=>'fixture-key-b-'.$s,'qris_webhook_secret'=>'fixture-sign-b-'.$s]);
 foreach([[$a,150000],[$b,200000]] as [$biz,$amount]){$p=PriceSchedule::draft($biz,null,null,['currency'=>'IDR','normal'=>$amount]);PriceSchedule::confirm($biz,null,null,'IDR',$p['nonce']);}
 $ta=aid();$tb=aid();$tgA=random_int(200000000000,400000000000);$tgB=random_int(500000000000,900000000000);$sa=bin2hex(random_bytes(32));$sb=bin2hex(random_bytes(32));
 foreach([[$a,$ta,$tgA,$sa,'a'],[$b,$tb,$tgB,$sb,'b']] as [$biz,$bot,$tg,$sec,$suffix])DB::table('bp_bot')->insert(['id'=>$bot,'business_id'=>$biz,'telegram_bot_id'=>$tg,'username'=>'fixture'.$s.$suffix.'bot','status'=>'VERIFIED','connection_state'=>'CONNECTED','webhook_secret_hash'=>hash('sha256',$sec)]);
 config(['business.connection_enabled'=>true,'business.origin'=>'https://pebisnis-v3-web-staging.up.railway.app','business.new_bot_ids'=>$tgA.','.$tgB,'business.protected_bot_ids'=>'','business.menu_preview'=>true,'business.price_preview'=>true,'business.cs_preview'=>false]);
 $outbound=0;Http::preventStrayRequests();Http::fake(function()use(&$outbound){$outbound++;throw new RuntimeException('outbound forbidden');});
 $empty=B::snapshot($a);ck($empty['members']['total']===0&&$empty['members']['conversion']===null&&$empty['turnover']===0,'empty business no fake data');
 foreach([[20001,'FREE'],[20002,'FREE'],[20003,'PENDING'],[20004,'PAID']] as [$uid,$state])DB::table('bp_member')->insert(['business_id'=>$a,'id'=>aid(),'bot_id'=>$ta,'telegram_user_id'=>$uid,'paid_status'=>$state]);
 $i=M::issue($a,null,null,aid());A::bind($a,$ta,20001,'MANUAL',$i['id'],$i['token']);M::submit($i['id'],$i['token'],'TEST-ANALYTICS-A',aimage(11));M::decide($a,null,null,$i['id'],'APPROVED');
 $j=Q::issue($a,aid());A::bind($a,$ta,20001,'QRIS',$j['id'],$j['token']);Q::simulate($a,$j['id'],'success');
 $p=M::issue($a,null,null,aid());A::bind($a,$ta,20002,'MANUAL',$p['id'],$p['token']);M::submit($p['id'],$p['token'],'TEST-ANALYTICS-P',aimage(22));
 $q=Q::issue($a,aid());A::bind($a,$ta,20005,'QRIS',$q['id'],$q['token']);Q::simulate($a,$q['id'],'failed');
 $u=Q::issue($a,aid());Q::simulate($a,$u['id'],'success');
 $e=Q::issue($a,aid());A::bind($a,$ta,20006,'QRIS',$e['id'],$e['token']);DB::table('bp_qris_invoice')->where('id',$e['id'])->update(['expires_at'=>now('UTC')->subMinute()]);
 $z=Q::issue($b,aid());A::bind($b,$tb,20001,'QRIS',$z['id'],$z['token']);Q::simulate($b,$z['id'],'success');
 $x=B::snapshot($a);$y=B::snapshot($b);
 ck($x['members']['total']===6,'deduplicated member and buyer identities');
 ck($x['members']['paid']===1&&$x['members']['legacy_paid']===1,'verified versus legacy paid');
 ck($x['members']['pending']===2&&$x['members']['free']===2,'pending and free classifications');
 ck($x['members']['conversion']===16.67,'member conversion denominator');
 ck($x['paid_orders']===3&&$x['manual_paid']===1&&$x['qris_paid']===2,'both payment paths counted');
 ck($x['turnover']===450000&&$x['billed']===450074,'gross versus billed');
 ck($x['fees']===3000&&$x['net']===447000&&$x['unique_code']===74,'recorded fees and net');
 ck($x['unbound_paid']===1&&$x['duplicate_paid']==1,'unbound and additional payments distinct');
 ck($x['orders']===6&&$x['pending_orders']===1&&($x['states']['EXPIRED']??0)===1&&($x['states']['FAILED']??0)===1,'invoice status counts');
 ck($y['turnover']===200000&&$y['net']===198000&&$y['members']['total']===1&&$y['members']['paid']===1,'tenant isolation');
 $all=B::snapshot(null);ck($all['turnover']-$baseline['turnover']===650000&&$all['members']['total']-$baseline['members']['total']===7,'global sums tenant identities');
 ck(B::history($a)->count()===6&&B::history($a)->every(fn($t)=>$t->business_id===$a),'history scoped');
 $r=B::history($a)->firstWhere('id',$i['id']);ck($r->fee===null&&(int)$r->net===150000,'manual fee explicitly unknown');
 $at=new DateTimeImmutable('now',new DateTimeZone('UTC'));
 foreach(['daily','weekly','monthly'] as $period){$r=B::report($a,$period,$at);ck($r['turnover']===450000&&$r['paid_orders']===3&&$r['known_buyers']===4&&$r['converted']===1&&$r['conversion']===25.0,'report '.$period);}
 $prior=$at->setTimezone(new DateTimeZone('Asia/Jakarta'))->setTime(0,0)->modify('-1 second');
 ck(B::report($a,'daily',$prior)['turnover']===0,'prior day no future settlement');
 $start=$at->setTimezone(new DateTimeZone('Asia/Jakarta'))->setTime(0,0)->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
 DB::table('bp_manual_invoice')->where('id',$i['id'])->update(['created_at'=>(new DateTimeImmutable($start,new DateTimeZone('UTC')))->modify('-1 second')->format('Y-m-d H:i:s')]);
 $r=B::report($a,'daily',$at);ck($r['orders']===5&&$r['turnover']===450000,'period revenue by settlement not creation');
 $g=A::rows($a)->first();A::revoke($a,$g->id);$x=B::snapshot($a);ck($x['members']['paid']===1&&$x['members']['revoked']===1&&$x['members']['active_access']===0&&$x['turnover']===450000,'revocation preserves revenue and paid history');
 $link=OwnerCapture::issue($a,$ta);parse_str(parse_url($link['url'],PHP_URL_QUERY),$qp);ahook($ta,$sa,1,10001,'/start '.$qp['start']);OwnerCapture::approve($a,$link['id'],'10001');
 acallback($ta,$sa,2,10001,$tgA,'dashboard');ck(str_contains(apreview($a,$ta),'Rp450.000')&&!str_contains(apreview($a,$ta),'Rp650.000'),'owner sees own dashboard');
 acallback($ta,$sa,3,10001,$tgA,'sales');ck(str_contains(apreview($a,$ta),'Rp447.000')&&str_contains(apreview($a,$ta),'5 invoice terakhir'),'owner sees own finance history');
 acallback($ta,$sa,4,10001,$tgA,'reportdaily');ck(str_contains(apreview($a,$ta),'LAPORAN UJI')&&str_contains(apreview($a,$ta),'Rp450.000'),'owner daily report');
 acallback($ta,$sa,5,20001,$tgA,'sales');ck(str_contains(apreview($a,$ta),'LAPORAN UJI'),'customer forged callback ignored');
 acallback($tb,$sb,6,10001,$tgB,'sales');ck(!DB::table('bp_menu_preview')->where(['business_id'=>$b,'mode'=>'OWNER'])->exists(),'foreign owner denied');
 $app['session']->driver()->start();$app['view']->share('errors',new \Illuminate\Support\ViewErrorBag());
 $html=view('business.business-analytics',['businesses'=>DB::table('bp_business')->whereIn('id',[$a,$b])->get(['id','name']),'selected'=>DB::table('bp_business')->where('id',$a)->first(),'snapshot'=>B::snapshot($a),'report'=>B::report($a,'daily',$at),'history'=>B::history($a),'period'=>'daily'])->render();ck(str_contains($html,'Rp450.000')&&str_contains($html,'Profit bersih usaha belum'),'admin view renders with honest profit label');
 $req=\Illuminate\Http\Request::create('/admin/analytics','GET');$req->setLaravelSession($app['session']->driver());try{(new BusinessAnalyticsAdmin())->page($req);throw new RuntimeException('anonymous admin allowed');}catch(HttpExceptionInterface $ex){ck($ex->getStatusCode()===403,'anonymous admin denied');}
 ck($outbound===0&&Http::recorded()->isEmpty(),'zero outbound requests');
 DB::rollBack();ck(B::snapshot(null)['turnover']===$baseline['turnover']&&!DB::table('bp_business')->whereIn('id',[$a,$b])->exists(),'fixtures rolled back');
}catch(Throwable $e){$failed=true;echo 'FAIL '.($e instanceof RuntimeException&&!($e instanceof \Illuminate\Database\QueryException)?$e->getMessage():get_class($e)).' at '.basename($e->getFile()).':'.$e->getLine()."\n";}
finally{while(DB::transactionLevel()>$level)DB::rollBack();}
if($failed)exit(1);echo "BP_ANALYTICS_PASS: scoped actual sandbox member and invoice metrics, periods, role security, rollback, LIVE OFF\n";
