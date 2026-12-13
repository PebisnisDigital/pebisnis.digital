<?php
declare(strict_types=1);
namespace App\Http;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use App\Support\Business\SingleProduct;
final class BusinessAdmin{
 public const MENUS=['dashboard'=>'Dashboard','saya'=>'Bisnis Saya','mitra'=>'Mitra Bisnis','tambah'=>'Tambah Bisnis','materi'=>'Bank Materi Pusat','lisensi'=>'Paket & Lisensi','bot'=>'Bot Telegram','statistik'=>'Statistik Global','pendapatan'=>'Pendapatan Platform','pembayaran'=>'Pembayaran Uji','cs'=>'Customer Service','scheduler'=>'Scheduler Uji','monitor'=>'Monitoring Sistem','pengaturan'=>'Pengaturan','member'=>'Data Member','transaksi'=>'Transaksi Uji','kalender'=>'Kalender Konten','riwayat'=>'Riwayat Kirim Uji','broadcast'=>'Preview Broadcast','followup'=>'Preview Follow Up'];
 public static function ready():bool{
  if(getenv('BUSINESS_ADMIN_ENABLED')!=='1'||!\App\Support\Business\RuntimeGuard::check('bp_web'))return false;
  try{
   if(!DB::getSchemaBuilder()->hasTable('bp_migrations'))return false;
   foreach(['bp_business','bp_bot','bp_owner','bp_catalog','bp_episode','bp_episode_current','bp_license','bp_offer','bp_price','bp_price_current','bp_member','bp_progress','bp_audit','bp_owner_invite','bp_menu_preview','bp_price_draft','bp_price_update','bp_cs_thread','bp_cs_message','bp_cs_template','bp_sandbox_buyer','bp_sandbox_order','bp_sandbox_ledger','bp_sandbox_entitlement','bp_sandbox_magic','bp_catalog_source','bp_sb_clock','bp_sb_schedule','bp_sb_job','bp_sb_message','bp_sb_delivery_log','bp_sb_report','bp_sb_license_plan','bp_sb_license_term','bp_sb_license_order','bp_sb_license_reminder','bp_admin_account','bp_partner_profile','bp_owner_capture','bp_bot_branding','bp_price_schedule_draft','bp_manual_invoice','bp_bank_change_draft','bp_qris_invoice','bp_qris_mock_provider','bp_buyer_access','bp_invoice_buyer','bp_message_template_revision','bp_message_template_draft','bp_notify_setting','bp_notify_job','bp_notify_log','bp_marketing_consent','bp_campaign','bp_followup_setting','bp_campaign_job','bp_campaign_log','bp_content_import','bp_content_url','bp_content_schedule','bp_content_delivery'] as $t)if(!DB::getSchemaBuilder()->hasTable($t))return false;
   if(!DB::getSchemaBuilder()->hasColumns('bp_bot',['connection_state','checked_at','pending_updates','last_owner_update_at']))return false;
   if(!SingleProduct::exists())return false;
   $who=DB::selectOne('SELECT CURRENT_USER() AS account');
   return is_string($who->account??null)&&str_starts_with($who->account,'bp_web@');
  }catch(\Throwable){return false;}
 }
 private static function gate():void{abort_unless(self::ready(),503,'Business Platform isolated database required.');}
 private static function credentials():array{
  $email=strtolower((string)config('business.admin_email'));abort_unless(filter_var($email,FILTER_VALIDATE_EMAIL),503);
  $row=DB::table('bp_admin_account')->where('id',1)->first();
  abort_unless($row,503);
  if($row->activated_at!==null){
   abort_unless(is_string($row->email)&&hash_equals($email,$row->email)&&is_string($row->password_hash)&&in_array(password_get_info($row->password_hash)['algoName'],['bcrypt','argon2id'],true),503);
   return [$email,$row->password_hash];
  }
  if(config('business.admin_setup_mode')===true||getenv('BP_CI_FIXTURE')!=='1')return [$email,null];
  $hash=(string)config('business.admin_password_hash');
  abort_unless(in_array(password_get_info($hash)['algoName'],['bcrypt','argon2id'],true),503);
  return [$email,$hash];
 }
 private static function authorized(Request $r):bool{
  [$email,$hash]=self::credentials();
  $s=$r->session()->get('bp_admin');
  return is_string($hash)&&is_string($s)&&hash_equals(hash_hmac('sha256',$email,$hash),$s);
 }
 public static function canPreview(Request $r):bool{return self::ready()&&self::authorized($r);}
 private static function owner(Request $r):void{self::gate();abort_unless(self::authorized($r),403);}
 public function loginPage(Request $r){
  self::gate();if(self::authorized($r))return redirect('/admin');
  return view('business.login');
 }
 public function login(Request $r){
  self::gate();[$email,$hash]=self::credentials();
  $d=$r->validate(['email'=>'required|string|email|max:190','password'=>'required|string|max:72']);
  $key='bp-login:'.hash('sha256',$email);
  abort_if(RateLimiter::tooManyAttempts($key,5),429);
  RateLimiter::hit($key,300);
  $valid=is_string($hash)&&strlen($d['password'])<=72&&!str_contains($d['password'],"\0")&&password_verify($d['password'],$hash);
  if(!$valid||!hash_equals($email,strtolower(trim($d['email']))))return response()->view('business.login',['error'=>'Email atau password tidak sesuai.'],422);
  $r->session()->regenerate();$r->session()->put('bp_admin',hash_hmac('sha256',$email,$hash));RateLimiter::clear($key);
  return redirect('/admin');
 }
 public function logout(Request $r){
  self::owner($r);$r->session()->invalidate();$r->session()->regenerateToken();return redirect('/login');
 }
 public function page(Request $r){
  self::gate();if(!self::authorized($r))return redirect('/login');
  if($r->query('menu')==='produk')return redirect('/admin?menu=materi');
  $tab=$r->query('menu','dashboard');abort_unless(is_string($tab)&&array_key_exists($tab,self::MENUS),404);
  $data=['tab'=>$tab,'menus'=>self::MENUS,'email'=>self::credentials()[0],'stats'=>[],'businesses'=>collect(),'catalogs'=>collect(),'licenses'=>collect(),'bots'=>collect(),'selected'=>null,'owners'=>collect(),'offers'=>collect(),'episodes'=>collect(),'audits'=>collect(),'eligibleBots'=>collect(),'invites'=>collect(),'ownerLink'=>null,'connectionEnabled'=>\App\Support\Business\BotConnection::enabled(),'businessBots'=>collect(),'menuPreviews'=>collect()];
  if($tab==='dashboard'){
   $data['stats']=['Total bisnis'=>DB::table('bp_business')->count(),'Mitra aktif'=>DB::table('bp_business')->where(['kind'=>'PARTNER','status'=>'ACTIVE'])->count(),'Bot terverifikasi'=>DB::table('bp_bot')->where('status','VERIFIED')->count(),'Member unik uji'=>\App\Support\Business\BusinessAnalytics::ready()?\App\Support\Business\BusinessAnalytics::snapshot(null)['members']['total']:DB::table('bp_member')->count()];
  }
  if(in_array($tab,['dashboard','saya','mitra'],true)){
   $filters=$r->validate(['q'=>'nullable|string|max:100','status'=>'nullable|in:DRAFT,ACTIVE,SUSPENDED']);
   $data['businessFilters']=$filters;
   $q=DB::table('bp_business as b')->select('b.id','b.slug','b.name','b.kind','b.status','b.timezone')->selectSub(DB::table('bp_member as m')->whereColumn('m.business_id','b.id')->selectRaw('COUNT(*)'),'members')->selectSub(DB::table('bp_bot as t')->whereColumn('t.business_id','b.id')->selectRaw('COUNT(*)'),'bots');
   if($tab==='saya')$q->where('b.kind','FIRST_PARTY');if($tab==='mitra')$q->where('b.kind','PARTNER');
   if(!empty($filters['q']))$q->where(function($query)use($filters){$query->where('b.name','like','%'.$filters['q'].'%')->orWhere('b.slug','like','%'.$filters['q'].'%');});
   if(!empty($filters['status']))$q->where('b.status',$filters['status']);
   $data['businesses']=$q->orderByDesc('b.created_at')->orderBy('b.id')->paginate(25)->appends(['menu'=>$tab]+$filters);
   if($r->has('bisnis')){
    $id=$r->query('bisnis');abort_unless(is_string($id)&&Str::isUuid($id),404);
    $selected=DB::table('bp_business')->where('id',$id);
    if($tab==='saya')$selected->where('kind','FIRST_PARTY');if($tab==='mitra')$selected->where('kind','PARTNER');
    $data['selected']=$selected->first();abort_unless($data['selected'],404);
    $data['businessLicenses']=DB::table('bp_license as l')->join('bp_catalog as c','c.id','=','l.catalog_id')->where('l.business_id',$id)->where('l.catalog_id',SingleProduct::ID)->get(['c.id','c.title','l.status','l.expires_at']);
    $data['owners']=DB::table('bp_owner')->where('business_id',$id)->get(['telegram_user_id','role','verified_at','revoked_at']);
    $data['menuPreviews']=DB::table('bp_menu_preview as p')->join('bp_bot as t',function($j){$j->on('t.id','=','p.bot_id')->on('t.business_id','=','p.business_id');})->where('p.business_id',$id)->orderByDesc('p.updated_at')->limit(20)->get(['t.username','p.bot_id','p.actor_telegram_id','p.mode','p.menu','p.payload','p.updated_at']);
    $profile=DB::table('bp_partner_profile')->where('business_id',$id)->first(['bot_username','bot_telegram_id','bot_token_encrypted']);
    $data['stagedBot']=['username'=>$profile->bot_username??null,'id'=>$profile->bot_telegram_id??null,'hasToken'=>!empty($profile->bot_token_encrypted),'allowed'=>!empty($profile->bot_telegram_id)&&\App\Support\Business\BotConnection::approved((string)$profile->bot_telegram_id)];
    $data['businessBots']=DB::table('bp_bot')->where('business_id',$id)->get(['id','username','telegram_bot_id','status','connection_state','checked_at','pending_updates','last_owner_update_at']);
    $data['eligibleBots']=$data['businessBots']->filter(fn($t)=>$t->status==='VERIFIED'&&$t->connection_state==='CONNECTED'&&\App\Support\Business\BotConnection::approved((string)$t->telegram_bot_id));
    $data['invites']=DB::table('bp_owner_invite')->where('business_id',$id)->orderByDesc('created_at')->limit(10)->get(['telegram_user_id','expires_at','used_at','revoked_at']);
    $link=$r->session()->pull('bp_owner_link');if(is_array($link)&&($link['business']??null)===$id)$data['ownerLink']=$link['url'];
    $data['offers']=DB::table('bp_offer as o')->join('bp_catalog as c','c.id','=','o.catalog_id')->leftJoin('bp_price_current as cur',function($j){$j->on('cur.business_id','=','o.business_id')->on('cur.offer_id','=','o.id');})->leftJoin('bp_price as p',function($j){$j->on('p.business_id','=','cur.business_id')->on('p.offer_id','=','cur.offer_id')->on('p.revision','=','cur.revision');})->where('o.business_id',$id)->where('o.catalog_id',SingleProduct::ID)->get(['c.title','o.currency','o.status','p.normal_amount','p.promo_amount']);
   }
  }
  if(in_array($tab,['materi','tambah','lisensi'],true))$data['catalogs']=DB::table('bp_catalog as c')->where('c.id',SingleProduct::ID)->select('c.id','c.title','c.status','c.expected_episodes')->selectSub(DB::table('bp_episode as e')->whereColumn('e.catalog_id','c.id')->selectRaw('COUNT(DISTINCT episode)'),'imported')->selectSub(DB::table('bp_episode_current as p')->whereColumn('p.catalog_id','c.id')->selectRaw('COUNT(*)'),'published')->orderBy('c.title')->get();
  if($tab==='tambah')$data+=\App\Support\Business\PartnerProfile::form(null);
  if($tab==='materi'){
   $id=$r->query('katalog',SingleProduct::ID);if($id!==null){abort_unless(is_string($id)&&Str::isUuid($id)&&$data['catalogs']->contains('id',$id),404);
    $data['episodes']=DB::table('bp_episode as e')->where('e.catalog_id',$id)->whereNotExists(function($q){$q->selectRaw('1')->from('bp_episode as n')->whereColumn('n.catalog_id','e.catalog_id')->whereColumn('n.episode','e.episode')->whereColumn('n.revision','>','e.revision');})->orderBy('e.episode')->get(['e.episode','e.title','e.pillar','e.revision','e.published_at']);
   }
  }
  if($tab==='lisensi')$data['licenses']=DB::table('bp_license as l')->join('bp_business as b','b.id','=','l.business_id')->join('bp_catalog as c','c.id','=','l.catalog_id')->where('l.catalog_id',SingleProduct::ID)->orderByDesc('l.expires_at')->paginate(25,['l.business_id','l.catalog_id','l.status','l.starts_at','l.expires_at','b.name','c.title'])->appends(['menu'=>'lisensi']);
  if($tab==='bot')$data['bots']=DB::table('bp_bot as t')->join('bp_business as b','b.id','=','t.business_id')->orderBy('b.name')->paginate(25,['b.name','t.username','t.telegram_bot_id','t.status','t.connection_state','t.checked_at','t.pending_updates','t.last_owner_update_at'])->appends(['menu'=>'bot']);
  if($tab==='monitor')$data['audits']=DB::table('bp_audit as a')->join('bp_business as b','b.id','=','a.business_id')->orderByDesc('a.id')->limit(50)->get(['b.name','a.action','a.created_at']);
  if($tab==='cs')$data+=self::csData($r);
  if($tab==='pembayaran'){
   $data['paymentEnabled']=\App\Support\Business\SandboxPayments::enabled();
   $data['paymentOffers']=DB::table('bp_offer as o')->join('bp_business as b','b.id','=','o.business_id')->join('bp_catalog as c','c.id','=','o.catalog_id')->join('bp_price_current as p',function($j){$j->on('p.business_id','=','o.business_id')->on('p.offer_id','=','o.id');})->where(['b.status'=>'DRAFT','o.status'=>'DRAFT','o.catalog_id'=>SingleProduct::ID])->get(['b.name','o.business_id','o.id','c.title','o.currency','p.revision']);
   $data['paymentOrders']=DB::table('bp_sandbox_order as o')->join('bp_business as b','b.id','=','o.business_id')->join('bp_sandbox_buyer as u',function($j){$j->on('u.business_id','=','o.business_id')->on('u.id','=','o.buyer_id');})->orderByDesc('o.created_at')->paginate(25,['o.*','b.name','u.daily_enabled','u.followup_enabled'])->appends(['menu'=>'pembayaran']);
   $data['paymentTotals']=DB::table('bp_sandbox_ledger')->groupBy('currency')->selectRaw('currency,COUNT(*) AS paid_count,SUM(amount) AS total')->get();
   $data['paymentLink']=$r->session()->pull('bp_sandbox_link');
  }
  if($tab==='scheduler'){
   $data['schedulerEnabled']=\App\Support\Business\SandboxScheduler::enabled();
   $data['scheduleBusinesses']=DB::table('bp_business')->where('status','DRAFT')->orderBy('name')->get(['id','name']);
   $data['scheduleBusiness']=$r->query('bisnis');abort_unless($data['scheduleBusiness']===null||(is_string($data['scheduleBusiness'])&&Str::isUuid($data['scheduleBusiness'])&&$data['scheduleBusinesses']->contains('id',$data['scheduleBusiness'])),404);
   $id=$data['scheduleBusiness'];
   $data['scheduleClock']=$id?DB::table('bp_sb_clock')->where('business_id',$id)->value('virtual_at'):null;
   $data['scheduleBots']=$id?DB::table('bp_bot')->where('business_id',$id)->get(['id','username']):collect();
   $data['scheduleCatalogs']=$id?DB::table('bp_license as l')->join('bp_catalog as c','c.id','=','l.catalog_id')->where(['l.business_id'=>$id,'l.status'=>'DRAFT','l.catalog_id'=>SingleProduct::ID])->get(['c.id','c.title']):collect();
   $data['scheduleBuyers']=$id?DB::table('bp_sandbox_buyer as u')->where('u.business_id',$id)->where('u.catalog_id',SingleProduct::ID)->whereNotExists(function($q){$q->selectRaw('1')->from('bp_sb_schedule as s')->whereColumn('s.business_id','u.business_id')->whereColumn('s.buyer_id','u.id');})->get(['u.id','u.catalog_id','u.status']):collect();
   $data['scheduleRows']=$id?DB::table('bp_sb_schedule as s')->join('bp_bot as t',function($j){$j->on('t.business_id','=','s.business_id')->on('t.id','=','s.bot_id');})->join('bp_sandbox_buyer as u',function($j){$j->on('u.business_id','=','s.business_id')->on('u.id','=','s.buyer_id');})->where('s.business_id',$id)->orderBy('s.buyer_id')->limit(100)->get(['s.*','t.username','u.status as buyer_status']):collect();
   $data['scheduleLogs']=$id?DB::table('bp_sb_delivery_log as l')->join('bp_bot as t',function($j){$j->on('t.business_id','=','l.business_id')->on('t.id','=','l.bot_id');})->where('l.business_id',$id)->orderByDesc('l.id')->limit(100)->get(['l.*','t.username']):collect();
   $data['scheduleResult']=$r->session()->pull('bp_scheduler_result');
  }
  if($tab==='statistik'){
   $d=$r->validate(['bisnis'=>'nullable|uuid','period'=>'nullable|in:daily,weekly,monthly','date'=>'nullable|date_format:Y-m-d']);
   $id=$d['bisnis']??null;$period=$d['period']??'daily';$date=$d['date']??now('Asia/Jakarta')->format('Y-m-d');
   $data['reportBusinesses']=DB::table('bp_business')->orderBy('name')->get(['id','name']);
   abort_unless($id===null||$data['reportBusinesses']->contains('id',$id),404);
   $data['reportFilters']=['bisnis'=>$id,'period'=>$period,'date'=>$date];
   $data['reportEnabled']=\App\Support\Business\SandboxReports::enabled();$data['report']=null;$data['reportHistory']=collect();
   if($data['reportEnabled']){
    $ref=new \DateTimeImmutable($date.' 12:00:00',new \DateTimeZone('Asia/Jakarta'));
    $data['report']=\App\Support\Business\SandboxReports::build($id,$period,$ref,false,true);
    $q=DB::table('bp_sb_report as r')->join('bp_business as b','b.id','=','r.business_id');if($id!==null)$q->where('r.business_id',$id);
    $data['reportHistory']=$q->where('r.period',$period)->orderByDesc('r.period_start')->orderBy('b.name')->limit(25)->get(['b.name','r.preview_text','r.generated_at','r.virtual_at']);
   }
  }
  if($tab==='lisensi'){
   $data['licenseEnabled']=\App\Support\Business\LicenseSandbox::enabled();
   $data['licensePlans']=DB::table('bp_sb_license_plan')->where('active',1)->orderBy('days')->get();
   $data['licenseTerms']=DB::table('bp_sb_license_term as t')->join('bp_business as b','b.id','=','t.business_id')->join('bp_catalog as c','c.id','=','t.catalog_id')->leftJoin('bp_sb_clock as k','k.business_id','=','t.business_id')->where('t.catalog_id',SingleProduct::ID)->get(['t.*','b.name','c.title','k.virtual_at']);
   $data['licenseOrders']=DB::table('bp_sb_license_order as o')->join('bp_business as b','b.id','=','o.business_id')->orderByDesc('o.created_at')->limit(50)->get(['o.*','b.name']);
   $data['licenseReminders']=DB::table('bp_sb_license_reminder as r')->join('bp_business as b','b.id','=','r.business_id')->orderByDesc('r.virtual_at')->limit(50)->get(['r.*','b.name']);
   $data['licenseTotal']=DB::table('bp_sb_license_order')->where('status','PAID')->sum('amount');
  }
  if(in_array($tab,MergerOperations::MENUS,true))$data+=MergerOperations::data($r,$tab);
  return view('business.admin',$data);
 }
 public function create(Request $r){
  self::owner($r);
  $d=$r->validate(['name'=>'required|string|max:160','slug'=>'required|regex:/^[a-z0-9][a-z0-9-]{2,79}$/D','kind'=>'required|in:FIRST_PARTY,PARTNER','catalog_id'=>'nullable|uuid','days'=>'required|integer|min:1|max:3650','owner_id'=>'nullable|regex:/^[1-9][0-9]{0,15}$/D']);
  abort_unless(trim($d['name'])!=='',422);
  if(isset($d['catalog_id']))SingleProduct::require($d['catalog_id']);
  $d['catalog_id']=SingleProduct::ID;
  $id=\App\Support\Business\CentralProductDrafts::createBusiness($d);
  return redirect('/admin?menu='.($d['kind']==='FIRST_PARTY'?'saya':'mitra').'&bisnis='.$id)->with('notice','Draft bisnis tersimpan. Bot dan lisensi belum aktif.');
 }
 public function draftLicense(Request $r){
  self::owner($r);$d=$r->validate(['business_id'=>'required|uuid','catalog_id'=>'required|uuid','days'=>'required|integer|min:1|max:3650']);
  SingleProduct::require($d['catalog_id']);
  DB::transaction(function()use($d){
   $b=DB::table('bp_business')->where('id',$d['business_id'])->lockForUpdate()->first();abort_unless($b&&$b->status==='DRAFT',409);
   $l=DB::table('bp_license')->where(['business_id'=>$b->id,'catalog_id'=>$d['catalog_id']])->lockForUpdate()->first();abort_unless($l&&$l->status==='DRAFT',409);
   $at=now('UTC');DB::table('bp_license')->where(['business_id'=>$b->id,'catalog_id'=>$l->catalog_id])->update(['starts_at'=>$at,'expires_at'=>$at->copy()->addDays((int)$d['days'])]);
   DB::table('bp_audit')->insert(['business_id'=>$b->id,'action'=>'LICENSE_DRAFT_UPDATED','details'=>json_encode(['by'=>'PLATFORM_SUPERADMIN','days'=>(int)$d['days']],JSON_THROW_ON_ERROR)]);
  });
  return redirect('/admin?menu=lisensi')->with('notice','Durasi draft diperbarui; belum aktif.');
 }
 public function assignOwner(Request $r){
  self::owner($r);$d=$r->validate(['business_id'=>'required|uuid','owner_id'=>'required|regex:/^[1-9][0-9]{0,15}$/D']);
  \App\Support\Business\Onboarding::assign($d['business_id'],$d['owner_id']);
  return redirect('/admin?menu=dashboard&bisnis='.$d['business_id'])->with('notice','ID pemilik ditetapkan; belum terverifikasi.');
 }
 public function issueInvite(Request $r){
  self::owner($r);$d=$r->validate(['business_id'=>'required|uuid','bot_id'=>'required|uuid','owner_id'=>'required|regex:/^[1-9][0-9]{0,15}$/D']);
  $url=\App\Support\Business\Onboarding::issue($d['business_id'],$d['bot_id'],$d['owner_id']);
  return redirect('/admin?menu=dashboard&bisnis='.$d['business_id'])->with('bp_owner_link',['business'=>$d['business_id'],'url'=>$url]);
 }

 public function registerBot(Request $r){
  self::owner($r);$d=$r->validate(['business_id'=>'required|uuid','fresh'=>'accepted']);
  \App\Support\Business\BotConnection::registerStored($d['business_id']);
  return redirect('/admin?menu=dashboard&bisnis='.$d['business_id'])->with('notice','Identitas bot terverifikasi; webhook belum terhubung.');
 }
 public function connectBot(Request $r){
  self::owner($r);$d=$r->validate(['business_id'=>'required|uuid','bot_id'=>'required|uuid','fresh'=>'accepted']);
  \App\Support\Business\BotConnection::connect($d['business_id'],$d['bot_id']);
  return redirect('/admin?menu=dashboard&bisnis='.$d['business_id'])->with('notice','Webhook verifikasi terhubung. Pengiriman tetap OFF.');
 }
 public function inspectBot(Request $r){
  self::owner($r);$d=$r->validate(['business_id'=>'required|uuid','bot_id'=>'required|uuid']);
  \App\Support\Business\BotConnection::inspect($d['business_id'],$d['bot_id']);
  return redirect('/admin?menu=dashboard&bisnis='.$d['business_id'])->with('notice','Status koneksi diperiksa.');
 }

 private static function csData(Request $r):array{
  $filters=$r->validate(['bisnis'=>'nullable|uuid','bot'=>'nullable|uuid','status'=>'nullable|in:OPEN,WAITING,CLOSED','thread'=>'nullable|uuid']);
  $q=DB::table('bp_cs_thread as t')->join('bp_business as b','b.id','=','t.business_id')->join('bp_bot as bot',function($j){$j->on('bot.id','=','t.bot_id')->on('bot.business_id','=','t.business_id');});
  foreach(['bisnis'=>'t.business_id','bot'=>'t.bot_id','status'=>'t.status'] as $k=>$col)if(!empty($filters[$k]))$q->where($col,$filters[$k]);
  $cols=['t.*','b.name as business_name','bot.username'];
  $inbox=(clone $q)->orderByDesc('t.unread')->orderByDesc('t.updated_at')->paginate(30,$cols)->appends($r->only(['menu','bisnis','bot','status']));
  $thread=null;$messages=collect();$member=null;$progress=collect();
  if(!empty($filters['thread'])){
   abort_unless(!empty($filters['bisnis'])&&!empty($filters['bot']),422);
   $thread=(clone $q)->where('t.id',$filters['thread'])->first($cols);abort_unless($thread,404);
   $scope=['business_id'=>$thread->business_id,'bot_id'=>$thread->bot_id];
   $messages=DB::table('bp_cs_message')->where($scope+['thread_id'=>$thread->id])->orderByDesc('id')->paginate(50,['id','direction','kind','body','delivery','created_at'],'history')->appends($r->only(['menu','bisnis','bot','thread','status','page']));
   $member=DB::table('bp_member')->where($scope+['telegram_user_id'=>$thread->telegram_user_id])->first(['id','paid_status','status']);
   if($member)$progress=DB::table('bp_progress as p')->join('bp_catalog as c','c.id','=','p.catalog_id')->where(['p.business_id'=>$thread->business_id,'p.member_id'=>$member->id])->get(['c.title','p.last_completed','p.origin','p.state']);
  }
  return ['csInbox'=>$inbox,'csThread'=>$thread,'csMessages'=>$messages,'csMember'=>$member,'csProgress'=>$progress,'csFilters'=>$filters,'csBusinesses'=>DB::table('bp_business')->orderBy('name')->get(['id','name']),'csBots'=>DB::table('bp_bot as t')->join('bp_business as b','b.id','=','t.business_id')->orderBy('b.name')->get(['t.id','t.business_id','t.username','b.name']),'csTemplates'=>DB::table('bp_cs_template')->where('active',1)->orderBy('title')->get(['id','title','body']),'csEnabled'=>\App\Support\Business\CentralCs::enabled(),'csRequestId'=>(string)Str::uuid()];
 }
 public function csReply(Request $r){
  self::owner($r);
  $d=$r->validate(['business_id'=>'required|uuid','bot_id'=>'required|uuid','thread_id'=>'required|uuid','request_id'=>'required|uuid','body'=>'nullable|string|max:4096','template_id'=>'nullable|uuid']);
  $body=trim($d['body']??'');
  if($body===''&&!empty($d['template_id']))$body=(string)DB::table('bp_cs_template')->where(['id'=>$d['template_id'],'active'=>1])->value('body');
  \App\Support\Business\CentralCs::simulateReply($d['business_id'],$d['bot_id'],$d['thread_id'],$d['request_id'],$body);
  return redirect('/admin?menu=cs&bisnis='.$d['business_id'].'&bot='.$d['bot_id'].'&thread='.$d['thread_id'])->with('notice','Balasan simulasi tersimpan. Tidak dikirim ke Telegram.');
 }
 public function csStatus(Request $r){
  self::owner($r);$d=$r->validate(['business_id'=>'required|uuid','bot_id'=>'required|uuid','thread_id'=>'required|uuid','status'=>'required|in:OPEN,WAITING,CLOSED,READ']);
  \App\Support\Business\CentralCs::status($d['business_id'],$d['bot_id'],$d['thread_id'],$d['status']);
  return redirect('/admin?menu=cs&bisnis='.$d['business_id'].'&bot='.$d['bot_id'].'&thread='.$d['thread_id']);
 }
 public function csTemplate(Request $r){
  self::owner($r);$d=$r->validate(['id'=>'nullable|uuid','title'=>'required|string|max:100','body'=>'required|string|max:4096','active'=>'required|in:0,1']);
  if(!empty($d['id'])){abort_unless(DB::table('bp_cs_template')->where('id',$d['id'])->exists(),404);DB::table('bp_cs_template')->where('id',$d['id'])->update(['title'=>$d['title'],'body'=>$d['body'],'active'=>(int)$d['active'],'updated_at'=>now('UTC')]);}
  else DB::table('bp_cs_template')->insert(['id'=>(string)Str::uuid(),'title'=>$d['title'],'body'=>$d['body'],'active'=>(int)$d['active'],'updated_at'=>now('UTC')]);
  return redirect('/admin?menu=cs')->with('notice','Template tersimpan.');
 }

 public function sandboxCheckout(Request $r){
  self::owner($r);$d=$r->validate(['business_id'=>'required|uuid','offer_id'=>'required|uuid','request_id'=>'required|uuid']);
  \App\Support\Business\SandboxPayments::checkout($d['business_id'],$d['offer_id'],$d['request_id']);
  return redirect('/admin?menu=pembayaran')->with('notice','Pesanan sandbox tersimpan; tidak ada pembayaran nyata.');
 }
 public function sandboxSettle(Request $r){
  self::owner($r);$d=$r->validate(['business_id'=>'required|uuid','order_id'=>'required|uuid','confirm'=>'accepted']);
  $token=\App\Support\Business\SandboxPayments::settle($d['business_id'],$d['order_id']);
  $response=redirect('/admin?menu=pembayaran')->with('notice',$token?'Pembayaran simulasi lunas. Hak akses uji diberikan.':'Pesanan sudah lunas; tidak ada transaksi ganda.');
  return $token?$response->with('bp_sandbox_link',url('/sandbox/access').'#'.$token):$response;
 }
 public function sandboxReissue(Request $r){
  self::owner($r);$d=$r->validate(['business_id'=>'required|uuid','order_id'=>'required|uuid','confirm'=>'accepted']);
  $token=\App\Support\Business\SandboxPayments::reissue($d['business_id'],$d['order_id']);
  return redirect('/admin?menu=pembayaran')->with('bp_sandbox_link',url('/sandbox/access').'#'.$token)->with('notice','Link uji baru diterbitkan; akses uji lama dicabut.');
 }

 public function schedulerFixture(Request $r){
  self::owner($r);$d=$r->validate(['business_id'=>'required|uuid','bot_id'=>'required|uuid','catalog_id'=>'required|uuid','buyer_id'=>'nullable|uuid','origin'=>'required|in:NEW,VERIFIED_MEMBER,VERIFIED_GROUP,UNKNOWN','last'=>'nullable|integer|min:0|max:365','consent'=>'nullable|in:1']);
  \App\Support\Business\SandboxScheduler::fixture($d['business_id'],$d['bot_id'],$d['catalog_id'],$d['buyer_id']??null,$d['origin'],isset($d['last'])?(int)$d['last']:null,($d['consent']??null)==='1');
  return redirect('/admin?menu=scheduler&bisnis='.$d['business_id'])->with('notice','Fixture sintetis tersimpan.');
 }
 public function schedulerTick(Request $r){
  self::owner($r);$d=$r->validate(['business_id'=>'required|uuid','minutes'=>'required|integer|min:0|max:1440','fail'=>'nullable|in:1']);
  $result=\App\Support\Business\SandboxScheduler::tick($d['business_id'],(int)$d['minutes'],($d['fail']??null)==='1');
  return redirect('/admin?menu=scheduler&bisnis='.$d['business_id'])->with('bp_scheduler_result',$result);
 }

 public function licensePlan(Request $r){
  self::owner($r);$d=$r->validate(['name'=>'required|string|max:120','days'=>'required|integer|min:1|max:3650','amount'=>'required|integer|min:1|max:999999999']);
  \App\Support\Business\LicenseSandbox::plan($d['name'],(int)$d['days'],(int)$d['amount']);return redirect('/admin?menu=lisensi');
 }
 public function licenseCheckout(Request $r){
  self::owner($r);$d=$r->validate(['business_id'=>'required|uuid','catalog_id'=>'required|uuid','plan_id'=>'required|uuid','request_id'=>'required|uuid']);
  \App\Support\Business\LicenseSandbox::checkout($d['business_id'],$d['catalog_id'],$d['plan_id'],$d['request_id']);return redirect('/admin?menu=lisensi');
 }
 public function licenseSettle(Request $r){
  self::owner($r);$d=$r->validate(['business_id'=>'required|uuid','catalog_id'=>'required|uuid','order_id'=>'required|uuid','confirm'=>'accepted']);
  \App\Support\Business\LicenseSandbox::settle($d['business_id'],$d['catalog_id'],$d['order_id']);return redirect('/admin?menu=lisensi')->with('notice','Perpanjangan sandbox diproses. Tidak ada uang nyata.');
 }
 public function licenseSuspend(Request $r){
  self::owner($r);$d=$r->validate(['business_id'=>'required|uuid','catalog_id'=>'required|uuid','hold'=>'required|in:0,1']);
  \App\Support\Business\LicenseSandbox::suspend($d['business_id'],$d['catalog_id'],$d['hold']==='1');return redirect('/admin?menu=lisensi');
 }
}
