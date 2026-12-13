<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'||getenv('BP_INTEGRATION_TEST')!=='1')exit(1);
require '/var/www/html/vendor/autoload.php';
$app=require '/var/www/html/bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\{DB,Http,Route};
use Illuminate\Support\Str;
use Carbon\CarbonImmutable;
use App\Support\Business\{RuntimeGuard,SingleProduct,PartnerProfile,BotConnection,OwnerCapture,BotMenu,Branding,PriceSchedule,ManualPayment as M,BuatQrisSandbox as Q,BuyerAccess as A,BusinessAnalytics as B,MessageTemplates as T,Notifications as N,Campaigns as K,CentralContent as C,ContentXlsx as X,LicenseSandbox as L};
use App\Http\{BusinessAdmin,BusinessTelegramWebhook,SandboxBuyer,ContentAdmin};
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
function ck(bool $ok,string $label):void{if(!$ok)throw new RuntimeException($label);echo "PASS $label\n";}
function id():string{return (string)Str::uuid();}
function deny(callable $f,int $status,string $label):void{try{$f();}catch(HttpExceptionInterface $e){ck($e->getStatusCode()===$status,$label);return;}throw new RuntimeException($label);}
function hook(array $t,int $n,int $uid,string $text,bool $cb=false):void{
 $f=['id'=>$uid,'is_bot'=>false];$chat=['id'=>$uid,'type'=>'private'];
 $u=$cb?['update_id'=>$n,'callback_query'=>['from'=>$f,'message'=>['from'=>['id'=>$t['tg'],'is_bot'=>true],'chat'=>$chat],'data'=>$text]]:['update_id'=>$n,'message'=>['from'=>$f,'chat'=>$chat,'text'=>$text]];
 $r=\Illuminate\Http\Request::create('/business/telegram/'.$t['bot'],'POST',[],[],[],['HTTP_X_TELEGRAM_BOT_API_SECRET_TOKEN'=>$t['secret'],'CONTENT_TYPE'=>'application/json'],json_encode($u));ck((new BusinessTelegramWebhook())($r,$t['bot'])->getStatusCode()===200,'webhook accepted '.$n.' '.$t['kind']);
}
function preview(array $t,string $mode):array{return json_decode(DB::table('bp_menu_preview')->where(['business_id'=>$t['biz'],'bot_id'=>$t['bot'],'mode'=>$mode])->value('payload'),true,512,JSON_THROW_ON_ERROR);}
function member(array $t,int $uid):object{return DB::table('bp_member')->where(['business_id'=>$t['biz'],'bot_id'=>$t['bot'],'telegram_user_id'=>$uid])->first();}
function progress(array $t,int $uid):object{return DB::table('bp_progress')->where(['business_id'=>$t['biz'],'member_id'=>member($t,$uid)->id,'catalog_id'=>SingleProduct::ID])->first();}
function proof(int $color):string{$im=imagecreatetruecolor(200,100);imagefill($im,0,0,imagecolorallocate($im,$color,30,50));ob_start();imagepng($im);$raw=ob_get_clean();imagedestroy($im);return $raw;}
function adminRequest(string $url):\Illuminate\Http\Request{$r=\Illuminate\Http\Request::create($url,'GET');$r->setLaravelSession(app('session')->driver());app()->instance('request',$r);return $r;}
function renderResponse($v):string{return $v instanceof \Illuminate\View\View?$v->render():($v instanceof \Illuminate\Http\Response?$v->getContent():'');}
$level=0;$failed=false;$file=tempnam(sys_get_temp_dir(),'bp-int-');
try{
 ck(RuntimeGuard::check('bp_web')&&BusinessAdmin::ready(),'dedicated schema and all modules ready');
 $inventory=C::inventory();$baseline=B::snapshot(null);
 $tables=DB::select("SELECT table_name AS name FROM information_schema.tables WHERE table_schema=DATABASE() ORDER BY table_name");ck(count($tables)===63&&DB::table('bp_migrations')->count()===23,'63 tables 23 migrations');
 $counts=[];foreach($tables as $t){$n=$t->name;if(preg_match('/^bp_[a-z0-9_]+$/D',$n))$counts[$n]=DB::table($n)->count();}
 $provenance=hash('sha256',json_encode(DB::table('bp_catalog_source')->orderBy('catalog_id')->orderBy('episode')->orderBy('revision')->get(),JSON_THROW_ON_ERROR));
 $level=DB::transactionLevel();DB::beginTransaction();
 $s=bin2hex(random_bytes(6));$tokens=[];$fixtures=[];$urls=[];$secrets=[];$calls=[];
 foreach([['FIRST_PARTY',100000],['PARTNER',200000],['PARTNER',300000]] as $i=>[$kind,$amount]){
  $tg=random_int(200000000000+$i*200000000000,300000000000+$i*200000000000);$name='fixture'.$s.$i.'bot';$token=$tg.':'.str_repeat(chr(97+$i),35);$tokens[$token]=['id'=>$tg,'username'=>$name];$fixtures[]=['kind'=>$kind,'amount'=>$amount,'tg'=>$tg,'name'=>$name,'token'=>$token,'owner'=>10001+$i];
 }
 config(['business.connection_enabled'=>true,'business.origin'=>'https://pebisnis-v3-web-staging.up.railway.app','business.new_bot_ids'=>implode(',',array_column($fixtures,'tg')),'business.protected_bot_ids'=>'','business.menu_preview'=>true,'business.price_preview'=>true,'business.cs_preview'=>true,'business.license_sandbox'=>true,'business.scheduler_sandbox'=>true,'business.report_sandbox'=>true,'business.payment_sandbox'=>true]);
 Http::preventStrayRequests();
 Http::fake(function($req)use(&$calls,&$urls,&$secrets,$tokens){
  $who=null;foreach($tokens as $token=>$identity)if(str_contains($req->url(),$token))$who=$identity;
  if(!$who)throw new RuntimeException('Unexpected outbound attempt');$method=basename($req->url());$calls[]=$method;$tg=$who['id'];
  if($method==='getMe')return Http::response(['ok'=>true,'result'=>['id'=>$tg,'username'=>$who['username'],'is_bot'=>true]]);
  if($method==='getWebhookInfo')return Http::response(['ok'=>true,'result'=>['url'=>$urls[$tg]??'','pending_update_count'=>0]]);
  if($method==='setWebhook'){$d=$req->data();if(($d['drop_pending_updates']??null)!==false)throw new RuntimeException('unsafe connect');$urls[$tg]=$d['url'];$secrets[$tg]=$d['secret_token'];return Http::response(['ok'=>true,'result'=>true]);}
  throw new RuntimeException('unexpected transport '.$method);
 });
 ck(!BotConnection::approved('9215947496'),'Original bot protected');
 L::plan('Fixture '.$s,365,50000);$plan=DB::table('bp_sb_license_plan')->where('name','Fixture '.$s)->value('id');
 foreach($fixtures as $i=>&$t){
  $biz=PartnerProfile::save(null,['kind'=>$t['kind'],'name'=>'Integration '.$s.' '.$i,'slug'=>'int-'.$s.'-'.$i,'contact_name'=>'Fixture','days'=>365,'initial_price'=>$t['amount'],'bot_username'=>$t['name'],'bot_token'=>$t['token'],'bank_name'=>'Fixture Bank','bank_holder'=>'Fixture Holder','bank_account'=>'1234567890','qris_merchant'=>'int-'.$s.'-'.$i,'qris_api_key'=>'fixture-key-'.$s.$i,'qris_webhook_secret'=>'fixture-sign-'.$s.$i]);
  BotConnection::registerStored($biz);$bot=DB::table('bp_bot')->where('business_id',$biz)->first()->id;BotConnection::connect($biz,$bot);
  $t['biz']=$biz;$t['bot']=$bot;$t['secret']=$secrets[$t['tg']];$t['n']=1;
  ck(DB::table('bp_bot')->where(['business_id'=>$biz,'id'=>$bot,'connection_state'=>'CONNECTED'])->exists(),'simulated bot connection '.$i);
  $link=OwnerCapture::issue($biz,$bot);parse_str(parse_url($link['url'],PHP_URL_QUERY),$qp);hook($t,$t['n']++,$t['owner'],'/start '.$qp['start']);OwnerCapture::approve($biz,$link['id'],(string)$t['owner']);
  hook($t,$t['n']++,$t['owner'],'/admin');ck(str_contains(preview($t,'OWNER')['text'],'MENU OWNER'),'verified owner '.$i);
  $d=Branding::draft($biz,$bot,$t['owner'],['business_name'=>'Brand '.$i,'bot_name'=>'Brand Bot '.$i]);Branding::confirm($biz,$bot,$t['owner'],$d['nonce']);
  $d=T::draft($biz,$bot,$t['owner'],'welcome','Halo {{nama_bisnis}}');T::confirm($biz,$bot,$t['owner'],'welcome',$d['nonce']);
  $d=PriceSchedule::draft($biz,$bot,$t['owner'],['currency'=>'IDR','normal'=>$t['amount'],'promo'=>$t['amount']-10000,'days'=>1]);PriceSchedule::confirm($biz,$bot,$t['owner'],'IDR',$d['nonce']);
  ck(PriceSchedule::data($biz)['amount']===$t['amount']-10000&&PriceSchedule::data($biz,'IDR',CarbonImmutable::now('UTC')->addDays(2))['amount']===$t['amount'],'promo and expiry '.$i);
  $order=id();L::checkout($biz,SingleProduct::ID,$plan,$order);L::settle($biz,SingleProduct::ID,$order);
  C::set($biz,$bot,$t['owner'],7+$i,true);K::set($biz,$bot,$t['owner'],true);
  hook($t,$t['n']++,20001,'/start');ck(str_contains(preview($t,'CUSTOMER')['text'],'Halo Brand '.$i),'custom branding and welcome '.$i);
  hook($t,$t['n']++,20001,'/langganan');hook($t,$t['n']++,20001,'/materi');
  ck(member($t,20001)->status==='ACTIVE'&&progress($t,20001)->state==='READY','consent and daily subscription '.$i);
 }unset($t);
 [$center,$a,$b]=$fixtures;
 deny(fn()=>K::set($b['biz'],$b['bot'],$a['owner'],true),403,'cross-tenant owner denied');
 ck(count(array_filter($calls,fn($v)=>$v==='setWebhook'))===3,'exactly three mocked connections');
 X::write($file,[[1,'Integration EPS 001','PIKIR','Test only','https://example.com/int-one.png'],[2,'Integration EPS 002','PRODUK','Test only','https://example.com/int-two.png']]);$d=C::preview($file);ck(C::confirm($d['id'],$d['nonce'])['changed']===2,'central XLSX import');
 foreach($fixtures as $t){$at=CarbonImmutable::parse(progress($t,20001)->next_due_at,'UTC');ck(C::tick($t['biz'],$at)['simulated']===1,'daily delivery '.$t['kind'].' '.$t['amount']);}
 ck(DB::table('bp_content_delivery')->whereIn('business_id',array_column($fixtures,'biz'))->where('episode',1)->distinct()->count('revision')===1,'three businesses one central revision');
 // A renewed license must override stale original draft expiry; a suspended term must hold.
 $at=CarbonImmutable::parse(progress($center,20001)->next_due_at,'UTC');DB::table('bp_license')->where(['business_id'=>$center['biz'],'catalog_id'=>SingleProduct::ID])->update(['expires_at'=>CarbonImmutable::now('UTC')->addMinute()]);
 L::suspend($center['biz'],SingleProduct::ID,true);ck(C::tick($center['biz'],$at)['simulated']===0,'suspended license holds daily delivery');
 L::suspend($center['biz'],SingleProduct::ID,false);ck(C::tick($center['biz'],$at)['simulated']===1,'renewed term permits daily despite stale draft expiry');
 $due=CarbonImmutable::now('Asia/Jakarta')->format('Y-m-d H:i');$d=K::draft($a['biz'],$a['bot'],$a['owner'],'FREE','Offer fixture',null,$due,false,true);ck($d['count']===1&&K::confirm($a['biz'],$a['bot'],$a['owner'],$d['nonce'])===1,'campaign consent and current promo');
 $r=K::tick($a['biz']);ck($r['simulated']===1,'broadcast simulated');
 $i=M::issue($a['biz'],$a['bot'],$a['owner'],id());hook($a,$a['n']++,20001,'/klaim MANUAL '.$i['id'].' '.$i['token']);
 $q=Q::issue($b['biz'],id(),$b['bot'],$b['owner']);hook($b,$b['n']++,20001,'/klaim QRIS '.$q['id'].' '.$q['token']);
 $t0=CarbonImmutable::now('UTC');
 ck(K::tick($a['biz'],$t0->addMinutes(65),true)['retry']===1,'manual followup queued');
 ck(K::tick($b['biz'],$t0->addMinutes(12),true)['retry']===1,'QRIS followup queued');
 M::submit($i['id'],$i['token'],'INT-'.$s,proof(81));$review=M::reviewLink($a['biz'],$a['bot'],$a['owner'],$i['id']);$grant=M::reviewRedeem($i['id'],$review);M::decide($a['biz'],$a['bot'],$a['owner'],$i['id'],'APPROVED',$grant);Q::simulate($b['biz'],$q['id'],'success');
 foreach([$a,$b] as $t){ck(member($t,20001)->paid_status==='PAID'&&progress($t,20001)->state==='HOLD','settlement sync and stop '.$t['amount']);ck(A::rows($t['biz'])->count()===1,'single entitlement '.$t['amount']);}
 ck(K::tick($a['biz'],$t0->addMinutes(66))['skipped']===1&&K::tick($b['biz'],$t0->addMinutes(13))['skipped']===1,'paid followup retries skipped');
 ck(member($center,20001)->paid_status==='FREE'&&progress($center,20001)->state==='READY'&&A::rows($center['biz'])->isEmpty(),'same user center remains unpaid');
 foreach([$a,$b] as $t){
  hook($t,$t['n']++,20001,'/akses');$p=preview($t,'CUSTOMER');$link=A::previewLink($t['biz'],$t['bot'],20001,$p);preg_match('/#token=([a-f0-9]{64})/',$link??'',$m);ck(isset($m[1]),'magic preview '.$t['amount']);$grant=A::redeem($m[1]);ck($grant&&A::library($grant)->expected_episodes===365&&A::redeem($m[1])===null,'magic one-time library '.$t['amount']);
  $x=B::snapshot($t['biz']);ck($x['members']['paid']===1&&$x['turnover']===$t['amount']-10000,'analytics reconciled '.$t['amount']);
  ck(N::rows($t['biz'])->where('event_key','customer_paid')->count()===1&&N::rows($t['biz'])->where('event_key','customer_magic')->count()===1,'notification events '.$t['amount']);
  ck(N::tick($t['biz'],CarbonImmutable::now('UTC')->addSecond())['simulated']>0,'notification simulated '.$t['amount']);
  ck(C::tick($t['biz'],CarbonImmutable::parse(progress($center,20001)->next_due_at,'UTC')->addDay())['simulated']===0,'free delivery stopped '.$t['amount']);
  hook($t,$t['n']++,$t['owner'],'bp:o:sales',true);ck(str_contains(preview($t,'OWNER')['text'],B::rupiah($t['amount']-10000)),'owner financial menu '.$t['amount']);
 }
 ck(B::snapshot(null)['turnover']-$baseline['turnover']===480000,'global reconciles both settlements');
 // Authenticated route/controller and Blade render audit, no password or session secret printed.
 $app['session']->driver()->start();$app['view']->share('errors',new \Illuminate\Support\ViewErrorBag());
 $account=DB::table('bp_admin_account')->where('id',1)->first();ck($account&&$account->activated_at!==null,'activated superadmin exists');
 $app['session']->driver()->put('bp_admin',hash_hmac('sha256',strtolower((string)config('business.admin_email')),$account->password_hash));unset($account);
 ck(BusinessAdmin::canPreview(adminRequest('/admin')),'internal authenticated render fixture');
 foreach(BusinessAdmin::MENUS as $key=>$label){
  $r=adminRequest('/admin?menu='.$key.(in_array($key,['dashboard','mitra','scheduler','statistik','member','transaksi','kalender','riwayat','broadcast','followup'],true)?'&bisnis='.$a['biz']:($key==='saya'?'&bisnis='.$center['biz']:'')));
  echo 'CHECK ADMIN '.$key."\n";$html=renderResponse((new BusinessAdmin())->page($r));ck(strlen($html)>500&&str_contains($html,'PEBISNIS.DIGITAL'),'admin menu renders '.$key);
 }
 $pages=[
  ['/admin/analytics?business='.$a['biz'],\App\Http\BusinessAnalyticsAdmin::class,'page',[]],
  ['/admin/bank-materi',ContentAdmin::class,'page',[]],
  ['/admin/mitra/'.$a['biz'].'/edit',\App\Http\PartnerAdmin::class,'edit',[$a['biz']]],
  ['/admin/mitra/'.$a['biz'].'/user-id',\App\Http\OwnerCaptureAdmin::class,'page',[$a['biz']]],
  ['/admin/mitra/'.$a['biz'].'/bot/'.$a['bot'].'/branding',\App\Http\BrandingAdmin::class,'page',[$a['biz'],$a['bot']]],
  ['/admin/mitra/'.$a['biz'].'/harga',\App\Http\PriceScheduleAdmin::class,'page',[$a['biz']]],
  ['/admin/mitra/'.$a['biz'].'/pembayaran',\App\Http\ManualPaymentAdmin::class,'page',[$a['biz']]],
  ['/admin/mitra/'.$a['biz'].'/qris',\App\Http\BuatQrisAdmin::class,'page',[$a['biz']]],
  ['/admin/mitra/'.$a['biz'].'/akses-pembeli',\App\Http\BuyerAccessAdmin::class,'page',[$a['biz']]],
  ['/admin/mitra/'.$a['biz'].'/redaksi',\App\Http\MessageTemplateAdmin::class,'page',[$a['biz']]],
  ['/admin/mitra/'.$a['biz'].'/notifikasi',\App\Http\NotificationAdmin::class,'page',[$a['biz']]],
  ['/admin/mitra/'.$a['biz'].'/broadcast',\App\Http\CampaignAdmin::class,'page',[$a['biz']]],
  ['/akses?preview=1',SandboxBuyer::class,'access',[]]
 ];
 foreach($pages as [$url,$class,$method,$args]){$r=adminRequest($url);$route=app('router')->getRoutes()->match($r);$r->setRouteResolver(fn()=>$route);echo 'CHECK DETAIL '.$class."\n";$html=renderResponse((new $class())->$method($r,...$args));ck(strlen($html)>500,'detail renders '.basename(parse_url($url,PHP_URL_PATH)));}
 $r=adminRequest('/akses?preview=1&eps=1');$html=renderResponse((new SandboxBuyer())->access($r));ck(str_contains($html,'Integration EPS 001')&&str_contains($html,'Test only'),'central selected episode render');
 $app['session']->driver()->forget('bp_admin');
 deny(fn()=>(new ContentAdmin())->page(adminRequest('/admin/bank-materi')),403,'anonymous content denied');
 ck(!str_contains(renderResponse((new SandboxBuyer())->access(adminRequest('/akses?preview=1'))),'Integration EPS 001'),'anonymous feed hides drafts');
 ck(hash('sha256',json_encode(DB::table('bp_catalog_source')->orderBy('catalog_id')->orderBy('episode')->orderBy('revision')->get(),JSON_THROW_ON_ERROR))===$provenance,'Original provenance unchanged');
 ck(!array_diff($calls,['getMe','getWebhookInfo','setWebhook']),'only mocked connection API; no send/payment transport');
 DB::rollBack();foreach($counts as $table=>$n)ck(DB::table($table)->count()===$n,'rollback '.$table);
 ck(C::inventory()===$inventory&&B::snapshot(null)['turnover']===$baseline['turnover'],'baseline inventory and turnover restored');
}catch(Throwable $e){$failed=true;echo 'FAIL '.($e instanceof RuntimeException&&!($e instanceof \Illuminate\Database\QueryException)?$e->getMessage():get_class($e)).' at '.basename($e->getFile()).':'.$e->getLine().($e instanceof HttpExceptionInterface?' HTTP '.$e->getStatusCode():'')."\n";$cause=$e;while($cause->getPrevious())$cause=$cause->getPrevious();echo 'CAUSE '.get_class($cause).' '.basename($cause->getFile()).':'.$cause->getLine()."\n";foreach(['Undefined variable','Undefined array key','syntax error','unexpected token','Attempt to read property','Call to undefined','Unclosed'] as $category)if(str_contains($cause->getMessage(),$category))echo 'CATEGORY '.$category."\n";foreach(array_slice($e->getTrace(),0,6) as $frame)echo 'TRACE '.basename($frame['file']??'').':'.($frame['line']??0).' '.($frame['function']??'')."\n";}
finally{while(DB::transactionLevel()>$level)DB::rollBack();@unlink($file);}
if($failed)exit(1);echo "BP_INTEGRATION_PASS: 3 tenants, onboarding, content, payments, access, notifications, campaigns, license and admin renders; rollback; LIVE OFF\n";
