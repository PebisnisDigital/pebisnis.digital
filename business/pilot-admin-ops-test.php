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
 ck(!str_contains($clean,'Mitra Saya')&&!str_contains($clean,'href="/mitra"')&&str_contains($clean,'/superadmin/mitra'),'Superadmin has one partner management entry point');
 // CS auto-read needs same-origin script and fetch; other admin pages remain script-denied.
 $csRoute=(new \Illuminate\Routing\Route(['GET'],'admin/cs',fn()=>null))->name('bp.pilot.original-cs');
 $csReq=req($s);$csReq->setRouteResolver(fn()=>$csRoute);
 $csCsp=\App\Http\SecurityHeaders::apply($csReq,response('ok'))->headers->get('Content-Security-Policy');
 ck(str_contains($csCsp,"script-src 'self'")&&str_contains($csCsp,"connect-src 'self'")&&str_contains($csCsp,"default-src 'none'")&&str_contains($csCsp,"frame-ancestors 'none'"),'CS same-origin auto-read script and fetch permitted');
 $otherRoute=(new \Illuminate\Routing\Route(['GET'],'admin',fn()=>null))->name('bp.test.other-admin');
 $otherReq=req($s);$otherReq->setRouteResolver(fn()=>$otherRoute);
 $otherCsp=\App\Http\SecurityHeaders::apply($otherReq,response('ok'))->headers->get('Content-Security-Policy');
 ck(!str_contains($otherCsp,'script-src')&&!str_contains($otherCsp,'connect-src'),'unrelated admin CSP unchanged');
 ck(is_file(public_path('cs-read-status.js'))&&str_contains(file_get_contents(public_path('cs-read-status.js')),'new FormData(form)')&&str_contains(file_get_contents(public_path('cs-read-status.js')),'history.pushState')&&str_contains(file_get_contents(public_path('cs-read-status.js')),'cache=new Map()'),'CS auto-read script present');
 echo "BP_CS_READ_CSP_PASS\n";
 // Live CS diagnostics: no actual send, provider status and unknown recipient only.
 $realCs=new \App\Http\OriginalCs();$anonCs=$realCs->page(req($anon));
 ck($anonCs->getStatusCode()===302&&$anon->pull('bp_cs_after_login')===true,'anonymous CS GET redirects to login');
 try{$realCs->reply(req($anon,'POST',[]));throw new RuntimeException('anonymous CS reply accepted');}catch(HttpExceptionInterface $e){ck($e->getStatusCode()===403,'anonymous CS reply denied');}
 $in=\App\Http\OriginalCs::call(['action'=>'inbox']);$h=\App\Http\OriginalCs::call(['action'=>'health']);
 $diag=static fn($v)=>is_string($v)&&preg_match('/^[A-Z0-9_]{1,64}$/D',$v)?$v:null;
 $selectedRendered=false;$unknownDenied=false;
 if(($in['ok']??false)&&!empty($in['threads'][0]['id'])){
  $request=req($s);$request->query->set('thread',$in['threads'][0]['id']);
  $render=$realCs->page($request)->render();$selectedRendered=str_contains($render,'tg-chat-history')&&str_contains($render,'tg-bubble')&&str_contains($render,'Belum dibaca')&&str_contains($render,'Belum dibalas')&&str_contains($render,'cs-read-status.js');
  $deny=\App\Http\OriginalCs::call(['action'=>'reply','thread'=>'00000000-0000-0000-0000-000000000000','request_id'=>(string)\Illuminate\Support\Str::uuid(),'body'=>'Negative recipient test']);
  $unknownDenied=($deny['error']??null)==='RECIPIENT_UNAVAILABLE';
 }
 echo 'BP_REAL_CS_STATUS '.json_encode(['inbox_ok'=>($in['ok']??false)===true,'threads'=>count($in['threads']??[]),'inbox_error'=>$diag($in['error']??null),'db_code'=>$diag($in['db_code']??null),'identity_verified'=>($h['telegram_identity_verified']??false)===true,'health_error'=>$diag($h['error']??null),'selected_rendered'=>$selectedRendered,'unknown_recipient_denied'=>$unknownDenied,'actual_sent'=>0])."\n";
 try{$realCs->markRead(req($anon,'POST',[]));throw new RuntimeException('anonymous CS read mark accepted');}catch(HttpExceptionInterface $e){ck($e->getStatusCode()===403,'anonymous CS read mark denied');}
 $readDeny=\App\Http\OriginalCs::call(['action'=>'mark_read','thread'=>'00000000-0000-0000-0000-000000000000','source'=>'00000000-0000-0000-0000-000000000000']);
 $readCounts=($in['ok']??false)===true&&count(array_filter($in['threads']??[],fn($t)=>array_key_exists('unread',$t)&&array_key_exists('needs_reply',$t)))===count($in['threads']??[]);
 echo 'BP_CS_READ_STATUS '.json_encode(['status_fields'=>$readCounts,'unknown_source_denied'=>($readDeny['error']??'')==='SOURCE_NOT_FOUND','actual_marked'=>0])."\n";
 $ops=\App\Http\FastWeb::call(['action'=>'admin_snapshot','page'=>1]);
 echo 'BP_ADMIN_LIVE_SNAPSHOT '.json_encode(['ok'=>($ops['ok']??false)===true,'members'=>$ops['members']??null,'rows'=>count($ops['rows']??[]),'error'=>$diag($ops['error']??null)])."\n";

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
  foreach(['dashboard','saya','mitra','tambah','bot','lisensi','member','transaksi','kalender','broadcast','followup','statistik','pembayaran'] as $menu){
   $resp=$gw->page(req($s,'GET',['menu'=>$menu]));$markup=$resp->getContent();
   ck($resp->getStatusCode()===200&&str_contains($markup,'Dashboard Superadmin')&&str_contains($markup,'superadmin-clean.css')&&str_contains($markup,'clean-brand')&&!str_contains($markup,'action="https://pebisnis-v3-web-staging.up.railway.app/admin'),'one admin module '.$menu);
  }
  $legacyCs=$gw->page(req($s,'GET',['menu'=>'cs']));
  ck($legacyCs->getStatusCode()===302&&str_ends_with($legacyCs->getTargetUrl(),'/mitra?menu=cs'),'old platform CS redirects to Mitra');
  try{$gw->page(req($s,'POST',['_token'=>$s->token()]),'cs/template');throw new RuntimeException('old platform CS mutation accepted');}catch(HttpExceptionInterface $e){ck($e->getStatusCode()===403,'old platform CS writes denied');}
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
 ck($loginRedirect->getStatusCode()===302&&str_ends_with($loginRedirect->getTargetUrl(),'/superadmin')&&$anon->pull('bp_checkout_after_login')===true,'anonymous sandbox GET redirects to admin login');

 if(\App\Http\ManualWeb::enabled()){
  ck($fast->checkout(req($anon))->getStatusCode()===302,'QRIS checkout redirected to transfer');
 }else{
  $public=$fast->checkout(req($anon))->render();ck(str_contains($public,'Pembayaran belum aktif')&&!str_contains($public,'action="/checkout/create"'),'website checkout public locked');
 }
 $manual=new \App\Http\ManualWeb();
 try{$manual->change(req($anon,'POST',[]),'00000000-0000-0000-0000-000000000000');throw new RuntimeException('anonymous order change accepted');}catch(HttpExceptionInterface $e){ck($e->getStatusCode()===403,'anonymous order change denied');}
 $invalidChange=\App\Http\FastWeb::call(['action'=>'admin_order_change','id'=>'00000000-0000-0000-0000-000000000000','change'=>'DELETE_TEST','expected_at'=>gmdate(DATE_ATOM),'confirm'=>true]);
 ck(($invalidChange['error']??null)==='ORDER_NOT_FOUND','unknown order deletion denied');
 echo "BP_ADMIN_ORDER_GUARD_PASS\n";
 $manualPage=$manual->page(req($anon))->render();
 $quote=\App\Http\FastWeb::call(['action'=>'public_quote']);
 ck(($quote['ok']??false)===true&&!empty($quote['banks']),'current Original quote available');
 foreach($quote['banks'] as $bank=>$dest)ck(str_contains($manualPage,$dest['account']),'configured transfer destination renders');
 $botAdmin=new \App\Http\BotAdmin();
 ck($botAdmin->page(req($anon))->name()==='business.bot-admin-login','anonymous bot admin login shell');
 $botOnly=new Store('bot-role-test',new ArraySessionHandler(60));$botOnly->start();
 $botOnly->put('bp_original_bot_admin',hash_hmac('sha256','bot-admin:'.$a->email,$a->password_hash));
 ck(\App\Http\BotAdmin::originalSignedIn(req($botOnly))&&!\App\Http\PilotWeb::isSignedIn(req($botOnly)),'Original admin role is separate from platform role');
 $botPage=$botAdmin->page(req($botOnly))->render();
 ck(str_contains($botPage,'Mitra')&&str_contains($botPage,'Harga Produk')&&!str_contains($botPage,'Mitra Bisnis'),'bot admin dashboard uses own navigation');
 $partnerGate=$botAdmin->partners(req($botOnly));ck($partnerGate->getStatusCode()===302&&str_ends_with($partnerGate->getTargetUrl(),'/superadmin')&&$botOnly->pull('bp_superadmin_after_login')==='/superadmin/mitra','bot admin redirected to Superadmin login without platform access');
 $anonGate=$botAdmin->partners(req($anon));ck($anonGate->getStatusCode()===302&&$anon->pull('bp_superadmin_after_login')==='/superadmin/mitra','anonymous partners redirects to login');
 $salesGate=(new \App\Http\Partnership())->admin(req($anon));ck($salesGate->getStatusCode()===302&&$anon->pull('bp_superadmin_after_login')==='/superadmin/kemitraan','anonymous partnership sales redirects to login');
 echo "BP_SUPERADMIN_LOGIN_REDIRECT_PASS\n";
  $ownInbox=$realCs->page(req($botOnly));
 ck($ownInbox instanceof \Illuminate\View\View&&$ownInbox->name()==='business.original-cs','Original bot admin can open own CS');
 $otherTenant=new Store('other-tenant-test',new ArraySessionHandler(60));$otherTenant->start();$otherTenant->put('bp_partner_id','00000000-0000-0000-0000-000000000001');$otherTenant->put('bp_partner_sig','invalid');
 try{$realCs->page(req($otherTenant));throw new RuntimeException('other tenant opened Original CS');}catch(HttpExceptionInterface $e){ck($e->getStatusCode()===403,'other tenant denied Original inbox');}
 try{$realCs->reply(req($otherTenant,'POST',[]));throw new RuntimeException('other tenant replied Original CS');}catch(HttpExceptionInterface $e){ck($e->getStatusCode()===403,'other tenant denied Original reply');}
 $memberFilter=\App\Http\FastWeb::call(['action'=>'original_members','page'=>1,'filter'=>'active']);
 ck(($memberFilter['ok']??false)===true&&$memberFilter['filtered_total']===$memberFilter['subscribers'],'active subscriber filter verified');
 ck(count(array_filter($memberFilter['rows']??[],fn($m)=>$m['subscription']!=='ACTIVE'))===0,'active subscriber rows scoped');
 $bcReq=req($botOnly);$bcReq->query->set('menu','broadcast');
 ck(str_contains($botAdmin->page($bcReq)->render(),'Riwayat broadcast'),'Original broadcast page rendered');
 try{$botAdmin->broadcast(req($otherTenant,'POST',[]));throw new RuntimeException('other tenant broadcast accepted');}catch(HttpExceptionInterface $e){ck($e->getStatusCode()===403,'other tenant denied Original broadcast');}
 $bcList=\App\Http\FastWeb::call(['action'=>'partner_broadcast','change'=>'list','id'=>\App\Http\BotAdmin::ORIGINAL]);
 ck(($bcList['ok']??false)===true&&isset($bcList['eligible']),'broadcast audience read-only');
 try{$botAdmin->qrisCheck(req($anon,'POST',[]));throw new RuntimeException('anonymous qris probe accepted');}catch(HttpExceptionInterface $e){ck($e->getStatusCode()===403,'anonymous qris probe denied');}
 $landingPreview=$botAdmin->landingPreview(req($botOnly))->render();
 ck(str_contains($landingPreview,'PREVIEW')&&!str_contains($landingPreview,'href="/daftar"')&&!str_contains($landingPreview,'href="/akses"'),'landing preview cannot route into checkout or buyer access');
 $publicLanding=(new \App\Http\ReleaseLanding())->partner('001')->render();
 ck(str_contains($publicLanding,'365 episode')&&str_contains($publicLanding,'href="https://t.me/pebisnis_digital_bot"'),'Original numbered public landing works');
 $materialReq=req($botOnly);$materialReq->query->set('menu','content');$materialReq->query->set('episode','1');
 ck(str_contains($botAdmin->page($materialReq)->render(),'Preview internal'),'shared catalog preview renders');
 try{$botAdmin->landingPreview(req($anon));throw new RuntimeException('anonymous landing preview accepted');}catch(HttpExceptionInterface $e){ck($e->getStatusCode()===403,'anonymous preview denied');}
 $pilotDenied=\App\Http\PartnerPilot::status(\App\Http\BotAdmin::ORIGINAL);
 ck(($pilotDenied['ok']??false)===false,'Original excluded from partner pilot');
 try{(new \App\Http\PartnerPilot())->manage(req($botOnly,'POST',[]));throw new RuntimeException('Original pilot accepted');}catch(HttpExceptionInterface $e){ck($e->getStatusCode()===403,'Original cannot activate pilot webhook');}
 echo "BP_PARTNER_PILOT_FENCE_PASS\n";
 echo "BP_WHITE_LABEL_LANDING_CONTENT_PASS\n";
 echo "BP_BROADCAST_PAYMENT_PASS\n";
 echo "BP_MITRA_CS_DASHBOARD_PASS\n";
 $partners=$botAdmin->partners(req($s))->render();
 ck(str_contains($partners,'Mitra Bisnis')&&str_contains($partners,'pebisnis_digital_bot'),'platform registry renders Original');
 try{$botAdmin->settings(req($anon,'POST',[]));throw new RuntimeException('anonymous settings accepted');}catch(HttpExceptionInterface $e){ck($e->getStatusCode()===403,'anonymous commercial settings denied');}
 ck($botAdmin->magicPage()->name()==='business.partner-magic','magic link landing available');
 try{$botAdmin->magicManage(req($botOnly,'POST',[]),\App\Http\BotAdmin::ORIGINAL);throw new RuntimeException('bot admin issued magic');}catch(HttpExceptionInterface $e){ck($e->getStatusCode()===403,'only superadmin can issue magic');}
 $badMagic=\App\Http\FastWeb::call(['action'=>'partner_magic','change'=>'redeem','token_hash'=>hash('sha256',random_bytes(32))]);
 ck(($badMagic['error']??null)==='MAGIC_UNAVAILABLE','unknown magic link rejected');
 $brandReq=req($botOnly);$brandReq->query->set('menu','branding');
 ck(str_contains($botAdmin->page($brandReq)->render(),'Simpan branding'),'brand form rendered for own business');
 try{$botAdmin->ownBot(req($botOnly,'POST',[]));throw new RuntimeException('Original bot replacement accepted');}catch(HttpExceptionInterface $e){ck($e->getStatusCode()===409,'Original replacement protected');}
 try{$botAdmin->branding(req($anon,'POST',[]));throw new RuntimeException('anonymous branding accepted');}catch(HttpExceptionInterface $e){ck($e->getStatusCode()===403,'anonymous branding denied');}
 echo "BP_WHITE_LABEL_PASS\n";
 echo "BP_PARTNER_MAGIC_PASS\n";
 echo "BP_ROLE_SPLIT_PASS\n";
 $transferLogin=$manual->admin(req($anon));
 ck($transferLogin->getStatusCode()===302&&str_ends_with($transferLogin->getTargetUrl(),'/admin')&&$anon->pull('bp_transfer_after_login')===true,'anonymous transfer GET redirects to login without disclosure');
 try{$manual->proof(req($anon),'00000000-0000-0000-0000-000000000000');throw new RuntimeException('anonymous proof accepted');}catch(HttpExceptionInterface $e){ck($e->getStatusCode()===403,'anonymous proof denied');}
 try{$manual->approve(req($anon,'POST',[]),'00000000-0000-0000-0000-000000000000');throw new RuntimeException('anonymous approval accepted');}catch(HttpExceptionInterface $e){ck($e->getStatusCode()===403,'anonymous transfer approval denied');}
 $salesPage=$manual->admin(req($botOnly))->render();
 ck(str_contains($salesPage,'Data Penjualan')&&str_contains($salesPage,'OMZET PENJUALAN LUNAS')&&str_contains($salesPage,'Export data'),'Mitra sales reference layout renders');
 echo "BP_MITRA_SALES_UI_PASS\n";
 echo "BP_FAST_MANUAL_UI_PASS\n";
 $access=$fast->page(req($anon))->render();ck(str_contains($access,'Kode akses cadangan'),'stable /akses recovery shell renders');
 try{$fast->data(req($anon));throw new RuntimeException('anonymous library accepted');}catch(HttpExceptionInterface $e){ck($e->getStatusCode()===403,'unpaid web catalog denied');}
 try{$fast->create(req($anon,'POST',['test'=>'1']));throw new RuntimeException('anonymous sandbox create accepted');}catch(HttpExceptionInterface $e){ck(in_array($e->getStatusCode(),[403,503],true),'sandbox QRIS admin only or held');}
 $health=\App\Http\FastWeb::call(['action'=>'health']);
 $code=$health['error']??null;echo 'BP_FAST_WEB_HEALTH '.json_encode(['ok'=>($health['ok']??false)===true,'mode'=>in_array($health['mode']??null,['HOLD','SANDBOX','LIVE','MANUAL'],true)?$health['mode']:null,'code'=>is_string($code)&&preg_match('/^[A-Z0-9_]{1,64}$/D',$code)?$code:null,'provider_verified'=>false,'public_enabled'=>\App\Http\FastWeb::publicEnabled()])."\n";
 // Read-only provider diagnostic; no new QRIS is created while held attempts are unreconciled.
 if(($health['mode']??null)==='SANDBOX'){
  $probe=\App\Http\FastWeb::call(['action'=>'provider_probe']);
  $code=$probe['error']??null;
  echo 'BP_FAST_QRIS_READ_ONLY '.json_encode(['ok'=>($probe['ok']??false)===true,'error'=>is_string($code)&&preg_match('/^[A-Z0-9_]{1,64}$/D',$code)?$code:null,'id_matches'=>($probe['id_matches']??false)===true,'test_confirmed'=>($probe['test_confirmed']??false)===true,'has_amount'=>($probe['has_amount']??false)===true,'has_total'=>($probe['has_total']??false)===true,'status'=>in_array($probe['status']??null,['pending','success','expired','failed','cancelled'],true)?$probe['status']:null])."\n";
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
}catch(\Throwable $e){$cause=$e;while($cause->getPrevious())$cause=$cause->getPrevious();echo 'BP_ADMIN_OPS_CAUSE '.get_class($cause).' '.basename($cause->getFile()).':'.$cause->getLine()."\n";echo 'BP_ADMIN_OPS_FAIL '.get_class($e).' '.($e instanceof \RuntimeException?$e->getMessage():'TEST_ERROR')."\n";exit(1);}finally{if(is_string($key))D::destroy($key);}
