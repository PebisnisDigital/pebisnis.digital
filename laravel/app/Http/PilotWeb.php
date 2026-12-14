<?php
declare(strict_types=1);
namespace App\Http;
use App\Support\Business\PilotApp as P;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB,RateLimiter};
final class PilotWeb{
 private static function row(){P::guard();return DB::table('bp_admin_account')->where('id',1)->first();}
 private static function email():string{$v=strtolower(trim((string)getenv('BUSINESS_ADMIN_EMAIL')));abort_unless(filter_var($v,FILTER_VALIDATE_EMAIL),503);return $v;}
 private static function authed(Request $r):bool{$a=self::row();return $a!==null&&$a->activated_at!==null&&$a->email===self::email()&&is_string($a->password_hash)&&is_string($r->session()->get('pilot_admin'))&&hash_equals(hash_hmac('sha256',$a->email,$a->password_hash),$r->session()->get('pilot_admin'));}
 private static function guard(Request $r):void{abort_unless(self::authed($r),403);}
 public static function loginFor(Request $r,string $target){
  abort_unless(in_array($target,['/superadmin/mitra','/superadmin/kemitraan'],true),400);
  $r->session()->forget(['bp_cs_after_login','bp_transfer_after_login','bp_checkout_after_login']);
  $r->session()->put('bp_superadmin_after_login',$target);
  return redirect('/superadmin')->with('notice','Masuk sebagai Superadmin untuk membuka halaman ini.');
 }
 public static function bridgePrincipal(Request $r):string{self::guard($r);abort_unless(getenv('BUSINESS_SEND_LIVE')==='0'&&getenv('BUSINESS_PAYMENT_LIVE')==='0'&&getenv('BP_PILOT_SEND_FREE')==='0',409);return self::email();}
 private static function setupReady():bool{$code=(string)getenv('BP_PILOT_SETUP_CODE');$until=strtotime((string)getenv('BP_PILOT_SETUP_EXPIRES'));return strlen($code)>=32&&strlen($code)<=128&&$until!==false&&$until>time()&&$until<=time()+86400;}
 public function page(Request $r){
  $a=self::row();if(!self::authed($r))return view('business.pilot-login',['activated'=>$a->activated_at!==null,'setup'=>self::setupReady(),'email'=>self::email()]);
  $tab=$r->query('menu','dashboard');abort_unless(is_string($tab)&&in_array($tab,['dashboard','materi','member','pengaturan'],true),404);
  $registry=$this->migrationRegistry();
  $registryStatus=$registry->status();
  $episodes=collect();$memberPage=['rows'=>[],'total'=>0,'page'=>1,'pages'=>1,'state'=>$registryStatus['state']];
  if($tab==='materi')$episodes=DB::table('bp_episode as e')->join('bp_episode_current as p',fn($j)=>$j->on('p.catalog_id','=','e.catalog_id')->on('p.episode','=','e.episode')->on('p.revision','=','e.revision'))->where('e.catalog_id',\App\Support\Business\SingleProduct::ID)->orderBy('e.episode')->paginate(30,['e.episode','e.title','e.pillar','e.revision','e.published_at'],'page')->appends(['menu'=>'materi']);
  if($tab==='member'){$raw=$r->query('page','1');abort_unless(is_scalar($raw)&&preg_match('/^[1-9][0-9]{0,3}$/D',(string)$raw),422);$memberPage=$registry->adminPage((int)$raw);}
  $liveOps=in_array($tab,['dashboard','member','pengaturan'],true)?FastWeb::call(['action'=>'admin_snapshot','page'=>$tab==='member'?(int)$r->query('page',1):0]):[];
  $platform=$tab==='dashboard'?FastWeb::call(['action'=>'business_list']):[];$c=P::control();return view('business.pilot-web',['platform'=>$platform,'tab'=>$tab,'liveOps'=>$liveOps,'registryStatus'=>$registryStatus,'episodes'=>$episodes,'memberPage'=>$memberPage,'inventory'=>P::inventory(),'control'=>$c,'bot'=>P::bot($c),'deliveries'=>DB::table('bp_pilot_delivery')->orderBy('episode')->orderBy('part')->limit(50)->get(),'sourceImport'=>\App\Support\Business\PilotS3Import::status(),'sendEnabled'=>getenv('BP_PILOT_SEND_FREE')==='1','invite'=>$tab==='pengaturan'?$r->session()->pull('pilot_invite'):null]);
 }
 public function activate(Request $r){
  P::guard();abort_unless(self::setupReady(),403,'Kode aktivasi belum diatur atau kedaluwarsa.');
  $d=$r->validate(['setup_code'=>'required|string|max:128','password'=>'required|string|min:14|max:72|confirmed']);
  abort_if(RateLimiter::tooManyAttempts('pilot-activate',5),429);RateLimiter::hit('pilot-activate',600);
  abort_unless(hash_equals((string)getenv('BP_PILOT_SETUP_CODE'),$d['setup_code'])&&strlen($d['password'])<=72&&!str_contains($d['password'],"\0"),403,'Kode atau password tidak valid.');
  DB::transaction(function()use($d){$a=DB::table('bp_admin_account')->where('id',1)->lockForUpdate()->first();abort_unless($a&&$a->activated_at===null,409);DB::table('bp_admin_account')->where('id',1)->update(['email'=>self::email(),'password_hash'=>password_hash($d['password'],PASSWORD_BCRYPT),'activated_at'=>now('UTC')]);P::audit('PILOT_ADMIN_ACTIVATED');});
  RateLimiter::clear('pilot-activate');$r->session()->regenerate();return redirect('/superadmin')->with('notice','Akun aktif. Masuk dengan password baru; hapus kode aktivasi dari Railway.');
 }
 public function login(Request $r){
  $a=self::row();$d=$r->validate(['email'=>'required|email|max:190','password'=>'required|string|max:72']);
  abort_if(RateLimiter::tooManyAttempts('pilot-login',5),429);RateLimiter::hit('pilot-login',300);
  abort_unless($a->activated_at!==null&&is_string($a->password_hash)&&hash_equals(self::email(),strtolower($d['email']))&&strlen($d['password'])<=72&&!str_contains($d['password'],"\0")&&password_verify($d['password'],$a->password_hash),403,'Email atau password tidak sesuai.');
  RateLimiter::clear('pilot-login');$r->session()->regenerate();$r->session()->put('pilot_admin',hash_hmac('sha256',$a->email,$a->password_hash));$cs=$r->session()->pull('bp_cs_after_login',false)===true;$transfer=$r->session()->pull('bp_transfer_after_login',false)===true;$checkout=$r->session()->pull('bp_checkout_after_login',false)===true;$r->session()->forget(['bp_original_bot_admin','bp_partner_id','bp_partner_sig','bp_magic_business','bp_magic_epoch','bp_magic_until']);$target=$r->session()->pull('bp_superadmin_after_login');if(in_array($target,['/superadmin/mitra','/superadmin/kemitraan'],true))return redirect($target);return redirect($cs?'/admin/cs':($transfer?'/admin/transfer':($checkout?'/checkout?uji=1':'/superadmin')));
 }
 public function logout(Request $r){self::guard($r);$r->session()->invalidate();$r->session()->regenerateToken();return redirect('/superadmin');}
 public function import(Request $r){self::guard($r);abort_if(in_array(\App\Support\Business\PilotS3Import::status()['state'],['QUEUED','FAILED'],true),409,'Impor S3 sedang tersedia.');$r->validate(['bundle'=>'required|file|max:112640','confirm'=>'accepted']);P::import($r->file('bundle')->getRealPath());return redirect('/admin?menu=pengaturan')->with('notice','365 episode dan media berhasil diverifikasi dan dipublikasikan untuk pilot.');}
 public function sourceImport(Request $r){
  self::guard($r);$r->validate(['metadata'=>'required|file|max:4096','confirm'=>'accepted']);
  try{\App\Support\Business\PilotS3Import::start($r->file('metadata')->getRealPath());}
  catch(\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e){
   if(!in_array($e->getStatusCode(),[409,422],true))throw $e;
   return redirect('/admin?menu=pengaturan')->withErrors(['metadata'=>$e->getMessage()?:'Impor ditolak. Periksa file dan status S3.']);
  }
  return redirect('/admin?menu=pengaturan')->with('notice','Impor S3 dijadwalkan. Pantau status pada halaman ini.');
 }
 public static function isSignedIn(Request $r):bool{return self::authed($r);}
 public static function requireDemoAdmin(Request $r):void{self::guard($r);abort_unless(\App\Support\Business\CutoverRehearsal::liveLocked()&&getenv('BP_PILOT_SEND_FREE')==='0'&&getenv('BUSINESS_SEND_LIVE')==='0'&&getenv('BUSINESS_PAYMENT_LIVE')==='0'&&!P::control()->bot_id&&!P::control()->enabled&&P::inventory()===['episodes'=>365,'source'=>365],409);}
 private function migrationRegistry():\App\Support\Business\LegacyMemberRegistry{return new \App\Support\Business\LegacyMemberRegistry('/pilot-private/legacy-members');}
 private function migrationGuard(Request $r):void{
  self::guard($r);abort_unless(getenv('BP_PILOT_SEND_FREE')==='0'&&\App\Support\Business\PilotS3Import::status()['state']==='COMPLETE'&&P::inventory()===['episodes'=>365,'source'=>365]&&!P::control()->bot_id&&!P::control()->enabled,409,'Impor materi belum lengkap atau pilot tidak terkunci.');
 }
 private function parityReport():array{try{$p='/pilot-private/legacy-members/bot-parity-report.json';if(!is_file($p)||is_link($p))return [];return json_decode(file_get_contents($p),true,8,JSON_THROW_ON_ERROR);}catch(\Throwable){return [];}}
 public function migration(Request $r){self::guard($r);return view('business.pilot-legacy-members',['status'=>$this->migrationRegistry()->status(),'lookup'=>null,'searched'=>false,'center'=>$this->migrationRegistry()->controlCenter(),'cutover'=>$this->migrationRegistry()->cutoverReport(),'finalReadiness'=>$this->migrationRegistry()->finalReadiness(),'blockers'=>$this->migrationRegistry()->blockerReview(),'parity'=>$this->parityReport(),'ready'=>getenv('BP_PILOT_SEND_FREE')==='0'&&\App\Support\Business\PilotS3Import::status()['state']==='COMPLETE'&&P::inventory()===['episodes'=>365,'source'=>365]&&!P::control()->bot_id&&!P::control()->enabled]);}
 public function migrationLookup(Request $r){
  $this->migrationGuard($r);$d=$r->validate(['legacy_uid'=>'required|string|regex:/^[1-9][0-9]{0,15}$/D','simulate_episode'=>'nullable|integer|min:1|max:365','consent_command'=>'nullable|in:SETUJU MATERI HARIAN,STOP MATERI']);
  $registry=$this->migrationRegistry();
  return view('business.pilot-legacy-members',['status'=>$registry->status(),'ready'=>true,'searched'=>true,'lookup'=>$registry->previewMember($d['legacy_uid']),'center'=>$registry->controlCenter($d['legacy_uid'],isset($d['simulate_episode'])?(int)$d['simulate_episode']:null),'cutover'=>$registry->cutoverReport(),'finalReadiness'=>$registry->finalReadiness(),'blockers'=>$registry->blockerReview($d['legacy_uid'],$d['consent_command']??null),'parity'=>$this->parityReport()]);
 }
 public function migrationStage(Request $r){
  $this->migrationGuard($r);
  $v=\Illuminate\Support\Facades\Validator::make($r->all(),['members_csv'=>'required|file|max:11719','expected'=>'required|integer|min:1|max:10000','confirm'=>'accepted']);
  if($v->fails()){
   \Illuminate\Support\Facades\Log::warning('BP_LEGACY_IMPORT_REJECTED',['reason'=>'FORM_VALIDATION','fields'=>array_keys($v->failed())]);
   return redirect('/admin/migrasi-member')->with('legacy_import_result','Form belum valid. Pilih CSV, isi jumlah member, dan centang konfirmasi.')->withErrors($v);
  }
  $d=$v->validated();
  try{$snapshot=\App\Support\Business\LegacyMemberSnapshot::parse($r->file('members_csv')->getRealPath(),(int)$d['expected']);$s=$this->migrationRegistry()->stage($snapshot);P::audit('LEGACY_MEMBER_STAGED',['digest'=>$s['digest'],'counts'=>$s['counts']]);}
  catch(\InvalidArgumentException $e){
   \Illuminate\Support\Facades\Log::warning('BP_LEGACY_IMPORT_REJECTED',['reason'=>$e->getMessage()]);
   return redirect('/admin/migrasi-member')->with('legacy_import_result',$e->getMessage())->withErrors(['members_csv'=>$e->getMessage()]);
  }
  \Illuminate\Support\Facades\Log::info('BP_LEGACY_IMPORT_STAGED',['state'=>$s['state'],'counts'=>$s['counts']]);
  return redirect('/admin/migrasi-member')->with('legacy_import_result','CSV berhasil tersimpan dalam registry '.$s['state'].'. Periksa ringkasan sebelum konfirmasi.');
 }
 public function migrationDecision(Request $r){
  $this->migrationGuard($r);$d=$r->validate(['digest'=>'required|regex:/^[a-f0-9]{64}$/D','decision'=>'required|in:confirm,rollback','confirm'=>'accepted']);
  try{$registry=$this->migrationRegistry();$s=$d['decision']==='confirm'?$registry->confirm($d['digest']):$registry->rollback($d['digest']);P::audit('LEGACY_MEMBER_'.$s['state'],['digest'=>$s['digest'],'counts'=>$s['counts']]);}
  catch(\InvalidArgumentException $e){return redirect('/admin/migrasi-member')->withErrors(['decision'=>$e->getMessage()]);}
  return redirect('/admin/migrasi-member');
 }
 private function reauth(Request $r):void{$this->migrationGuard($r);$p=$r->input('current_password');abort_unless(is_string($p)&&strlen($p)<=72&&!str_contains($p,"\0")&&password_verify($p,self::row()->password_hash),403,'Password admin tidak sesuai.');}
 public function blockerApprove(Request $r){$this->reauth($r);$d=$r->validate(['evidence_digest'=>'required|regex:/^[a-f0-9]{64}$/D','updates'=>'nullable|array|max:1000','updates.*'=>'distinct|regex:/^[a-f0-9]{64}$/D','dead'=>'nullable|in:1','consent'=>'nullable|in:1','confirm'=>'accepted']);try{$this->migrationRegistry()->approveReview($d['evidence_digest'],$d['updates']??[],isset($d['dead']),isset($d['consent']));}catch(\InvalidArgumentException $e){return redirect('/admin/migrasi-member')->withErrors(['review'=>$e->getMessage()]);}P::audit('LEGACY_BLOCKER_REVIEW_HOLD');return redirect('/admin/migrasi-member')->with('legacy_import_result','Review tersimpan di pilot. Tidak ada update Original diubah; LIVE OFF.');}
 public function recoveryExport(Request $r){$this->reauth($r);$d=$r->validate(['recovery_passphrase'=>'required|string|min:20|max:256|confirmed','scope'=>'nullable|in:base,final','confirm'=>'accepted']);try{$raw=($d['scope']??'base')==='final'?$this->migrationRegistry()->finalRecoveryExport($d['recovery_passphrase']):$this->migrationRegistry()->recoveryExport($d['recovery_passphrase']);}catch(\InvalidArgumentException $e){return redirect('/admin/migrasi-member')->withErrors(['recovery'=>'Passphrase atau registry tidak valid.']);}P::audit('LEGACY_RECOVERY_PACKAGE_EXPORTED');return response($raw,200,['Content-Type'=>'application/octet-stream','Content-Disposition'=>'attachment; filename="'.(($d['scope']??'base')==='final'?'pebisnis-final-shadow-recovery.enc':'pebisnis-registry-recovery.enc').'"','Cache-Control'=>'no-store, private','Pragma'=>'no-cache']);}
 public function recoveryVerify(Request $r){$this->reauth($r);$d=$r->validate(['recovery_passphrase'=>'required|string|min:20|max:256','recovery_file'=>'required|file|max:23438','scope'=>'nullable|in:base,final','confirm'=>'accepted']);try{$raw=file_get_contents($r->file('recovery_file')->getRealPath());if(($d['scope']??'base')==='final')$this->migrationRegistry()->finalRecoveryVerify($raw,$d['recovery_passphrase']);else $this->migrationRegistry()->recoveryVerify($raw,$d['recovery_passphrase']);}catch(\Throwable){return redirect('/admin/migrasi-member')->withErrors(['recovery'=>'Paket atau passphrase tidak cocok.']);}P::audit('LEGACY_RECOVERY_PACKAGE_VERIFIED');return redirect('/admin/migrasi-member')->with('legacy_import_result','Paket pemulihan independen terverifikasi; simpan offline dan passphrase terpisah. LIVE OFF.');}
 public function connect(Request $r){self::guard($r);$d=$r->validate(['bot_token'=>'required|string|max:128','bot_id'=>'required|string|regex:/^[1-9][0-9]{5,15}$/D','confirm'=>'accepted']);P::connect($d['bot_token'],$d['bot_id']);return redirect('/admin?menu=pengaturan')->with('notice','Bot baru terhubung.');}
 public function invite(Request $r){self::guard($r);$d=$r->validate(['recipient'=>'required|string|regex:/^[1-9][0-9]{0,15}$/D','confirm'=>'accepted']);return redirect('/admin?menu=pengaturan')->with('pilot_invite',P::invite((int)$d['recipient']));}
 public function schedule(Request $r){self::guard($r);$d=$r->validate(['enabled'=>'required|in:0,1','hour'=>'required|integer|min:0|max:23','confirm'=>'accepted']);P::enable((string)$d['enabled']==='1',(int)$d['hour']);return redirect('/admin?menu=pengaturan');}
 public function webhook(Request $r,string $bot){abort_if(strlen($r->getContent())>65536,413);$u=json_decode($r->getContent(),true,16);abort_unless(is_array($u)&&is_array($u['message']??null)&&is_array($u['message']['from']??null)&&is_array($u['message']['chat']??null),422);P::webhook($bot,(string)$r->header('X-Telegram-Bot-Api-Secret-Token'),$u);return response()->json(['ok'=>true]);}
 public function health(){P::guard();return response()->json(['ok'=>true,'mode'=>'pilot','payment_live'=>false]);}
}
