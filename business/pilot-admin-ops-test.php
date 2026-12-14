<?php
declare(strict_types=1);
require '/var/www/html/vendor/autoload.php';$app=require '/var/www/html/bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\Support\Business\{PilotAdminDemo as D,PilotApp};use App\Http\PilotAdminOperations as C;use Illuminate\Support\Facades\DB;use Illuminate\Http\Request;use Illuminate\Session\{Store,ArraySessionHandler};use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
function ck(bool $v,string $s):void{if(!$v)throw new RuntimeException($s);echo "PASS 24B8A5 $s\n";}
function req(Store $s,string $method='GET',array $data=[]):Request{$r=Request::create('https://pilot.invalid/admin/operasional',$method,$data);$r->setLaravelSession($s);return $r;}
if(!PilotApp::ready()||getenv('BP_PILOT_SEND_FREE')!=='0')exit(1);
$before=[DB::table('bp_member')->count(),DB::table('bp_pilot_delivery')->count()];
$a=DB::table('bp_admin_account')->where('id',1)->first();$s=new Store('ops-test',new ArraySessionHandler(60));$s->start();$app->instance('session.store',$s);$key=bin2hex(random_bytes(24));$c=new C($key);
try{
 try{$c->page(req($s));throw new RuntimeException('anonymous accepted');}catch(HttpExceptionInterface $e){ck($e->getStatusCode()===403,'anonymous admin denied');}
 $s->put('pilot_admin',hash_hmac('sha256',$a->email,$a->password_hash));$v=$c->page(req($s));$key=$s->get('pilot_ops_key');$html=$v->render();ck(str_contains($html,'Inbox Percakapan Bot')&&str_contains($html,'Emergency Stop')&&str_contains($html,'Transaksi')&&count($v->getData()['s']['members'])===4,'integrated dashboard renders four synthetic members');
 $super=new \App\Http\PilotWeb();$anon=new Store('super-anon',new ArraySessionHandler(60));$anon->start();ck($super->page(req($anon))->name()==='business.pilot-login','superadmin anonymous gets login');
 \Illuminate\Support\Facades\View::share('errors',new \Illuminate\Support\ViewErrorBag());
 $clean=$super->page(req($s))->render();ck(str_contains($clean,'superadmin-clean.css')&&str_contains($clean,'clean-welcome')&&str_contains($clean,'Aksi cepat')&&!str_contains($clean,'Migration Control Center'),'clean dashboard renders without technical clutter');
 // CS external diagnostics postponed for Fast Launch; existing simulation tests remain.

 $data=$super->page(req($s))->getData();ck($data['tab']==='dashboard'&&$data['inventory']['episodes']===365,'superadmin reads actual catalog count');
 $data=$super->page(req($s,'GET',['menu'=>'materi']))->getData();ck($data['episodes']->total()===365&&$data['episodes']->count()===30,'superadmin actual catalog paginated');
 $data=$super->page(req($s,'GET',['menu'=>'member']))->getData();$expected=in_array($data['registryStatus']['state'],['STAGED','CONFIRMED_HOLD'],true)?($data['registryStatus']['counts']['members']??0):0;ck($data['memberPage']['total']===$expected&&count($data['memberPage']['rows'])<=30,'superadmin reads registry without activating members');echo 'BP_SUPERADMIN_ACTUAL_REGISTRY '.json_encode(['members'=>$expected,'state'=>$data['registryStatus']['state']])."\n";
 $data=$super->page(req($s,'GET',['menu'=>'pengaturan']))->getData();ck($data['tab']==='pengaturan'&&!$data['sendEnabled'],'superadmin settings remains locked');
 if(getenv('BP_SUPERADMIN_BRIDGE_KEY')!==false){
  $gw=new \App\Http\SuperadminGateway();
  $direct=\Illuminate\Support\Facades\Http::withOptions(['allow_redirects'=>false])->connectTimeout(5)->timeout(20)->get(\App\Http\SuperadminGateway::ORIGIN.'/admin');
  ck($direct->status()===302&&$direct->header('Location')==='https://pebisnisdigital.up.railway.app/admin','single admin old browser entry redirects');
  $direct=\Illuminate\Support\Facades\Http::withOptions(['allow_redirects'=>false])->connectTimeout(5)->timeout(20)->post(\App\Http\SuperadminGateway::ORIGIN.'/admin/mitra',[]);
  ck($direct->status()===403,'single admin old direct writes denied');
  try{$gw->page(req($anon));throw new RuntimeException('anonymous gateway accepted');}catch(HttpExceptionInterface $e){ck($e->getStatusCode()===403,'one admin anonymous denied');}
  try{$gw->page(req($s,'POST',['_token'=>$s->token()]),'bot/connect');throw new RuntimeException('webhook path accepted');}catch(HttpExceptionInterface $e){ck($e->getStatusCode()===403,'one admin webhook changes fenced');}
  try{$gw->page(req($s,'POST',['_token'=>'wrong']),'mitra');throw new RuntimeException('bad csrf accepted');}catch(HttpExceptionInterface $e){ck($e->getStatusCode()===419,'one admin csrf denied');}
  ck(\App\Http\SuperadminGateway::link('https://pebisnis-v3-web-staging.up.railway.app/admin?menu=mitra')==='/admin/modul?menu=mitra'&&\App\Http\SuperadminGateway::link('https://other.example/admin')===null,'one admin redirect origin fenced');
  foreach(['dashboard','saya','mitra','tambah','bot','lisensi','member','transaksi','cs','kalender','broadcast','followup','statistik','pembayaran'] as $menu){
   $resp=$gw->page(req($s,'GET',['menu'=>$menu]));$markup=$resp->getContent();
   ck($resp->getStatusCode()===200&&str_contains($markup,'Dashboard Superadmin')&&str_contains($markup,'superadmin-clean.css')&&str_contains($markup,'clean-brand')&&!str_contains($markup,'action="https://pebisnis-v3-web-staging.up.railway.app/admin'),'one admin module '.$menu);
  }
  $csHtml=$gw->page(req($s,'GET',['menu'=>'cs']))->getContent();
  ck(str_contains($csHtml,'Pesan bot Original belum masuk'),'clean CS status remains explicit');
  ck(str_contains($csHtml,'data-cs-layout="telegram"')&&str_contains($csHtml,'/cs-clean.css')&&str_contains($csHtml,'tg-thread-list')&&str_contains($csHtml,'tg-conversation'),'telegram CS layout rendered through unified admin');
  ck(str_contains($csHtml,'/admin/modul/cs/template')&&!str_contains($csHtml,'action="/admin/cs/'),'telegram CS forms stay on unified origin');
  $resp=$gw->page(req($s),'analytics');ck($resp->getStatusCode()===200,'one admin analytics');
  $resp=$gw->page(req($s),'bank-materi');ck($resp->getStatusCode()===200,'one admin content module');
  $resp=$gw->page(req($s,'POST',['_token'=>$s->token()]),'mitra');ck($resp->getStatusCode()===303,'one admin form validation and redirect');
  $s->forget('bp_gateway_state');
 }
 $do=function(string $action,array $d=[])use($c,$s){$nonce=$s->get('pilot_ops_nonce');$r=$c->action(req($s,'POST',['action'=>$action,'nonce'=>$nonce,'confirm'=>'1']+$d));ck($r->getStatusCode()===302,'action '.$action.' redirects');return $c->page(req($s))->getData();};
 $v=$do('reply',['slot'=>0,'text'=>'Silakan buka materi berikutnya.']);ck(count($v['s']['inbox'][D::uid(0)]['messages'])===2,'reply stored in inbox');
 $v=$do('close',['slot'=>0]);ck($v['s']['inbox'][D::uid(0)]['state']==='RESOLVED','resolve conversation');
 $v=$do('receive',['slot'=>0,'text'=>'Terima kasih.']);ck($v['s']['inbox'][D::uid(0)]['state']==='OPEN','incoming reopens conversation');
 $v=$do('optin',['slot'=>0]);$v=$do('daily',['slot'=>0]);ck($v['s']['members'][D::uid(0)]['last']===3,'daily resumes episode 3');
 $v=$do('broadcast',['campaign'=>'1']);$n=count(array_filter($v['s']['events'],fn($e)=>$e['kind']==='BROADCAST'));$v=$do('broadcast',['campaign'=>'1']);ck($n===2&&count(array_filter($v['s']['events'],fn($e)=>$e['kind']==='BROADCAST'))===$n,'broadcast consent and dedup');
 $id=array_key_first($v['s']['orders']);$v=$do('approve',['slot'=>0,'order'=>$id,'revision'=>1]);ck($v['s']['orders'][$id]['status']==='PENDING_VERIFICATION','foreign order approval denied');
 $v=$do('reject',['slot'=>1,'order'=>$id,'revision'=>1]);ck($v['s']['orders'][$id]['proof']==='REJECTED','reject proof');$v=$do('proof',['slot'=>1,'order'=>$id]);$v=$do('approve',['slot'=>1,'order'=>$id,'revision'=>2]);ck($v['s']['orders'][$id]['status']==='PAID'&&$v['s']['members'][D::uid(1)]['paid']&&is_string($v['link']),'approve proof and scoped library link');
 $v=$do('magic',['slot'=>2]);ck(is_string($v['link'])&&str_starts_with($v['link'],'/admin/demo-library#token='),'legacy paid access link');$v=$do('block',['slot'=>2]);ck($v['s']['members'][D::uid(2)]['paid']&&$v['s']['members'][D::uid(2)]['status']==='BLOCKED'&&!$s->has('pilot_library_demo'),'block preserves entitlement and revokes demo session');
 $v=$do('unblock',['slot'=>2]);ck($v['s']['members'][D::uid(2)]['status']==='PENDING','unblock requires recheck');$v=$do('advance');ck($v['s']['deliveries'][D::uid(0).':3']['state']==='DELETED','24 hour virtual deletion');
 $v=$do('stop');$count=count($v['s']['events']);$v=$do('reply',['slot'=>0,'text'=>'Tidak boleh terkirim']);ck($v['s']['stop']&&count($v['s']['events'])===$count,'emergency prevents send');
 $fast=new \App\Http\FastWeb();
 $loginRequest=req($anon);$loginRequest->query->set('uji','1');$loginRedirect=$fast->checkout($loginRequest);
 ck($loginRedirect->getStatusCode()===302&&str_ends_with($loginRedirect->getTargetUrl(),'/admin')&&$anon->pull('bp_checkout_after_login')===true,'anonymous sandbox GET redirects to admin login');

 $public=$fast->checkout(req($anon))->render();ck(str_contains($public,'Pembayaran belum aktif')&&!str_contains($public,'action="/checkout/create"'),'website checkout public locked');
 $access=$fast->page(req($anon))->render();ck(str_contains($access,'Kode akses cadangan'),'stable /akses recovery shell renders');
 try{$fast->data(req($anon));throw new RuntimeException('anonymous library accepted');}catch(HttpExceptionInterface $e){ck($e->getStatusCode()===403,'unpaid web catalog denied');}
 try{$fast->create(req($anon,'POST',['test'=>'1']));throw new RuntimeException('anonymous sandbox create accepted');}catch(HttpExceptionInterface $e){ck($e->getStatusCode()===403,'sandbox QRIS admin only');}
 $health=\App\Http\FastWeb::call(['action'=>'health']);
 $code=$health['error']??null;echo 'BP_FAST_WEB_HEALTH '.json_encode(['ok'=>($health['ok']??false)===true,'mode'=>in_array($health['mode']??null,['HOLD','SANDBOX','LIVE'],true)?$health['mode']:null,'code'=>is_string($code)&&preg_match('/^[A-Z0-9_]{1,64}$/D',$code)?$code:null,'provider_verified'=>false,'public_enabled'=>\App\Http\FastWeb::publicEnabled()])."\n";
 // A single sandbox-only provider probe, explicitly enabled by environment.
 if(getenv('BP_FAST_WEB_SANDBOX_SMOKE')==='1'&&($health['mode']??null)==='SANDBOX'&&! \App\Http\FastWeb::publicEnabled()){
  $probeHash=hash('sha256','fast-launch-sandbox-provider-probe-2026-12-14-a');
  $probeId='7c253139-b594-4933-82f9-11b545ca86d1';
  $previous=\App\Http\FastWeb::call(['action'=>'lookup','access_hash'=>$probeHash]);
  $probe=($previous['ok']??false)?$previous:(($previous['error']??'')==='NOT_FOUND'?\App\Http\FastWeb::call(['action'=>'create','id'=>$probeId,'access_hash'=>$probeHash,'mode'=>'SANDBOX']):$previous);
  $order=$probe['order']??[];
  $valid=($order['mode']??null)==='SANDBOX'&&($order['amount']??null)===100000&&($order['paid']??null)===false;
  $qr=false;$qrStatus=0;$qrMime=null;
  if($valid&&($order['state']??null)==='PENDING'&&is_string($order['qr_url']??null)&&preg_match('~^https://app\.buatqris\.site/[^\s]{1,980}$~D',$order['qr_url'])){
   try{$img=\Illuminate\Support\Facades\Http::withOptions(['allow_redirects'=>false,'verify'=>true])->connectTimeout(5)->timeout(10)->get($order['qr_url']);$qrStatus=$img->status();$info=@getimagesizefromstring($img->body());$qrMime=$info['mime']??null;$qr=$img->ok()&&strlen($img->body())<2097152&&in_array($qrMime,['image/png','image/jpeg','image/webp'],true);}catch(\Throwable){}
  }
  $check=$valid&&($order['state']??null)==='PENDING'?\App\Http\FastWeb::call(['action'=>'check','access_hash'=>$probeHash]):[];
  $diag=static fn($v)=>is_string($v)&&preg_match('/^[A-Z0-9_]{1,64}$/D',$v)?$v:null;
  echo 'BP_FAST_QRIS_SANDBOX '.json_encode(['created'=>($probe['ok']??false)===true&&$valid&&in_array($order['state']??null,['PENDING','PAID'],true),'state'=>$diag($order['state']??null),'error'=>$diag($probe['error']??null),'qr_image'=>$qr,'qr_http'=>$qrStatus,'qr_mime'=>$qrMime,'status_check'=>($check['ok']??false)===true,'check_error'=>$diag($check['error']??null),'live_paid'=>false])."\n";
 }
 // Synthetic HTTP responses are confined to this test process. No real settlement is performed.
 $fixture=new Store('fast-web-fixture',new ArraySessionHandler(60));$fixture->start();
 $fixtureCode=bin2hex(random_bytes(16));$fixture->put('bp_fast_code',$fixtureCode);$fixture->put('bp_fast_test',false);
 $cacheName=\Illuminate\Support\Facades\Cache::getDefaultDriver();
 \Illuminate\Support\Facades\Cache::setDefaultDriver('array');
 try{
  \Illuminate\Support\Facades\Http::fake(['https://hufndpzanstcsvqdixgp.supabase.co/functions/v1/bp-fast-web-checkout'=>\Illuminate\Support\Facades\Http::response(['ok'=>true,'order'=>['mode'=>'LIVE','state'=>'PAID','paid'=>true]],200)]);
  $page=$fast->page(req($fixture))->render();ck(str_contains($page,'data-library-mode="web"'),'synthetic paid browser loads stable library');
  $episodes=$fast->data(req($fixture))->getData(true);ck(count($episodes['episodes'])===365&&$episodes['episodes'][0]['image_url']==='/akses/image/1','synthetic paid browser gets actual 365 catalog rows');
  ck($fast->image(req($fixture),1)->getStatusCode()===200,'synthetic paid browser gets protected episode image');
  $fixture->put('bp_fast_test',true);
  try{$fast->data(req($fixture));throw new RuntimeException('sandbox paid leaked catalog');}catch(HttpExceptionInterface $e){ck($e->getStatusCode()===403,'sandbox session cannot grant paid catalog');}
  echo "BP_FAST_ACCESS_SYNTHETIC_PASS\n";
 }finally{\Illuminate\Support\Facades\Cache::forget('bp-fast-paid-'.hash('sha256',$fixtureCode));\Illuminate\Support\Facades\Cache::setDefaultDriver($cacheName);}
 ck([DB::table('bp_member')->count(),DB::table('bp_pilot_delivery')->count()]===$before,'actual pilot tables unchanged');
 echo 'BP_ADMIN_OPS_PASS '.json_encode(['synthetic_members'=>4,'actual_sent'=>0,'actual_payments'=>0,'live_locked'=>true,'checked_at'=>gmdate(DATE_ATOM)])."\n";
}catch(\Throwable $e){echo 'BP_ADMIN_OPS_FAIL '.get_class($e).' '.($e instanceof \RuntimeException?$e->getMessage():'TEST_ERROR')."\n";exit(1);}finally{if(is_string($key))D::destroy($key);}
