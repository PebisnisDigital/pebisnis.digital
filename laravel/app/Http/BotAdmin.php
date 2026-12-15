<?php
declare(strict_types=1);
namespace App\Http;
use App\Support\Business\PilotApp;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB,RateLimiter,Crypt,Http};
use Illuminate\Support\Str;
final class BotAdmin{
 public const ORIGINAL='6dd76a1e-40c2-4f77-918d-3ab30af1d201';
 private static function call(array $p):array{return FastWeb::call($p);}
 private static function magicPrincipal(Request $r):?array{
  $id=$r->session()->get('bp_magic_business');$epoch=$r->session()->get('bp_magic_epoch');$until=$r->session()->get('bp_magic_until');
  if(!is_string($id)||!Str::isUuid($id)||!is_int($epoch)||!is_int($until)||$until<=time())return null;
  $res=self::call(['action'=>'partner_magic','change'=>'validate','id'=>$id,'epoch'=>$epoch]);$b=$res['business']??null;
  return ($res['ok']??false)===true&&is_array($b)&&($b['id']??null)===$id&&($b['admin_enabled']??false)===true?$b:null;
 }
 public static function originalSignedIn(Request $r):bool{
  if(PilotWeb::isSignedIn($r))return true;
  if($r->session()->has('bp_magic_business'))return (self::magicPrincipal($r)['id']??null)===self::ORIGINAL;
  $v=$r->session()->get('bp_original_bot_admin');if(!is_string($v))return false;
  $a=DB::table('bp_admin_account')->where('id',1)->first();
  return $a&&$a->activated_at&&is_string($a->password_hash)&&hash_equals(strtolower(trim((string)getenv('BUSINESS_ADMIN_EMAIL'))),$a->email)&&hash_equals(hash_hmac('sha256','bot-admin:'.$a->email,$a->password_hash),$v);
 }
 private static function principal(Request $r):?array{
  PilotApp::guard();
  if($r->session()->has('bp_magic_business'))return self::magicPrincipal($r);
  if(self::originalSignedIn($r)){return self::call(['action'=>'business_get','id'=>self::ORIGINAL])['business']??null;}
  $id=$r->session()->get('bp_partner_id');$sig=$r->session()->get('bp_partner_sig');
  if(!is_string($id)||!Str::isUuid($id)||$id===self::ORIGINAL||!is_string($sig))return null;
  $res=self::call(['action'=>'business_auth','id'=>$id]);$b=$res['business']??null;$h=$res['password_hash']??null;
  if(!is_array($b)||!is_string($h)||($b['kind']??null)!=='PARTNER'||($b['admin_enabled']??false)!==true||!hash_equals(hash_hmac('sha256',$id.':'.$b['admin_email'],$h),$sig))return null;
  return $b;
 }
 public static function currentBusiness(Request $r):?array{return self::principal($r);}
 public static function requireOriginal(Request $r):void{PilotApp::guard();abort_unless(self::originalSignedIn($r),403);}
 private static function super(Request $r):void{PilotWeb::bridgePrincipal($r);}
 public function page(Request $r){
  PilotApp::guard();$tab=$r->query('menu','dashboard');
  if(in_array($tab,['materi','pengaturan'],true)&&PilotWeb::isSignedIn($r))return redirect('/superadmin?menu='.$tab);
  abort_unless(is_string($tab)&&in_array($tab,['dashboard','member','transaksi','harga','rekening','qris','branding','bot','cs','broadcast','landing','content'],true),404);
  $b=self::principal($r);if(!$b)return view('business.bot-admin-login');
  $original=$b['id']===self::ORIGINAL&&$b['kind']==='ORIGINAL';
  if($original&&$tab==='transaksi')return redirect('/admin/transfer');
  if($original&&$tab==='cs')return redirect('/admin/cs');
  $filter=$r->query('filter','all');abort_unless(is_string($filter)&&in_array($filter,['all','active','subscribed','paid'],true),422);
  $live=$original?match($tab){'member'=>self::call(['action'=>'original_members','page'=>max(1,min(1000,(int)$r->query('page',1))),'filter'=>$filter]),'dashboard'=>self::call(['action'=>'admin_snapshot','page'=>0]),default=>[]}:[];
  $historical=$original&&$tab==='dashboard'?self::call(['action'=>'original_sales']):[];
  $broadcast=$original&&$tab==='broadcast'?self::call(['action'=>'partner_broadcast','change'=>'list','id'=>$b['id']]):[];
  $brand=self::call(['action'=>'business_brand_get','id'=>$b['id']])['brand']??[];
  $pilot=!$original&&in_array($tab,['bot','cs'],true)?PartnerPilot::status($b['id']):[];
  $sample=null;
  if($tab==='content'){
   $episode=$r->validate(['episode'=>'nullable|integer|min:1|max:365'])['episode']??1;
   $catalog=\App\Support\Business\PilotMemberJourney::catalog();$sample=$catalog[(int)$episode]??null;
  }
  return view('business.bot-admin',['business'=>$b,'brand'=>$brand,'sample'=>$sample,'pilot'=>$pilot,'tab'=>$tab,'original'=>$original,'live'=>$live,'historical'=>$historical,'broadcast'=>$broadcast,'filter'=>$filter,'super'=>PilotWeb::isSignedIn($r)]);
 }
 public function login(Request $r){
  PilotApp::guard();$d=$r->validate(['email'=>'required|email|max:190','password'=>'required|string|max:72']);
  $email=strtolower(trim($d['email']));$pw=$d['password'];
  abort_if(strlen($pw)>72||str_contains($pw,"\0"),403);$rate='bot-login:'.hash('sha256',$r->ip().':'.$email);
  abort_if(RateLimiter::tooManyAttempts($rate,5),429);RateLimiter::hit($rate,600);
  $a=DB::table('bp_admin_account')->where('id',1)->first();
  $r->session()->forget(['pilot_admin','bp_original_bot_admin','bp_partner_id','bp_partner_sig','bp_magic_business','bp_magic_epoch','bp_magic_until']);
  if($a&&$a->activated_at&&$email===strtolower(trim((string)getenv('BUSINESS_ADMIN_EMAIL')))&&$email===$a->email&&is_string($a->password_hash)&&password_verify($pw,$a->password_hash)){
   $r->session()->regenerate();$r->session()->put('bp_original_bot_admin',hash_hmac('sha256','bot-admin:'.$a->email,$a->password_hash));
  }else{
   $x=self::call(['action'=>'business_auth','email'=>$email]);$b=$x['business']??null;$h=$x['password_hash']??null;
   abort_unless(is_array($b)&&($b['kind']??null)==='PARTNER'&&($b['admin_enabled']??false)===true&&is_string($h)&&password_verify($pw,$h),403,'Email atau password tidak sesuai.');
   $r->session()->regenerate();$r->session()->put(['bp_partner_id'=>$b['id'],'bp_partner_sig'=>hash_hmac('sha256',$b['id'].':'.$b['admin_email'],$h)]);
  }
  RateLimiter::clear($rate);$transfer=$r->session()->pull('bp_transfer_after_login',false)===true;$cs=$r->session()->pull('bp_cs_after_login',false)===true;return redirect(self::originalSignedIn($r)?($cs?'/admin/cs':($transfer?'/admin/transfer':'/mitra')):'/mitra');
 }
 public function magicPage(){PilotApp::guard();return view('business.partner-magic');}
 public function magicRedeem(Request $r){
  PilotApp::guard();$d=$r->validate(['magic_token'=>'required|string|regex:/^[a-f0-9]{64}$/D']);
  $res=self::call(['action'=>'partner_magic','change'=>'redeem','token_hash'=>hash('sha256',$d['magic_token'])]);$b=$res['business']??null;
  if(!($res['ok']??false)||!is_array($b)||!Str::isUuid($b['id']??'')||!is_numeric($res['epoch']??null))return redirect('/mitra/masuk')->with('notice','Link tidak berlaku, sudah digunakan, atau kedaluwarsa. Minta link baru.');
  // Do not retain any platform session or other tenant access.
  $r->session()->invalidate();$r->session()->regenerateToken();
  $r->session()->put(['bp_magic_business'=>$b['id'],'bp_magic_epoch'=>(int)$res['epoch'],'bp_magic_until'=>time()+7*86400]);
  return redirect('/mitra');
 }
 public function magicManage(Request $r,string $id){
  self::super($r);$d=$r->validate(['change'=>'required|in:issue,revoke','confirm'=>'accepted']);
  $token=bin2hex(random_bytes(32));$p=['action'=>'partner_magic','change'=>$d['change'],'id'=>$id];
  if($d['change']==='issue')$p['token_hash']=hash('sha256',$token);
  $res=self::call($p);if(!($res['ok']??false))return redirect('/superadmin/mitra')->with('notice','Link gagal diproses. Periksa status akses mitra.');
  if($d['change']==='revoke')return redirect('/superadmin/mitra')->with('notice','Magic link dan seluruh sesi magic link mitra dicabut.');
  return redirect('/superadmin/mitra')->with('partner_magic_once',['id'=>$id,'url'=>'https://pebisnisdigital.up.railway.app/mitra/masuk#'.$token,'expires'=>$res['expires_at']??null]);
 }
 public function logout(Request $r){$r->session()->invalidate();$r->session()->regenerateToken();return redirect('/mitra');}
 public function branding(Request $r){
  $b=self::principal($r);abort_unless($b,403);
  $d=$r->validate(['brand_name'=>'required|string|min:2|max:100','brand_sender'=>'required|string|min:2|max:100','brand_color'=>'required|regex:/^#[A-Fa-f0-9]{6}$/D','brand_welcome'=>'nullable|string|max:1200','logo'=>'nullable|file|mimetypes:image/png,image/jpeg,image/webp|max:256','remove_logo'=>'nullable|in:1','expected_at'=>'required|date','confirm'=>'accepted']);
  $p=['action'=>'business_brand_save','id'=>$b['id'],'expected_at'=>$d['expected_at'],'brand_name'=>trim($d['brand_name']),'brand_sender'=>trim($d['brand_sender']),'brand_color'=>$d['brand_color'],'brand_welcome'=>$d['brand_welcome']??''];
  if($r->hasFile('logo')){
   $file=$r->file('logo');$info=@getimagesize($file->getRealPath());abort_unless($info&&in_array($info['mime'],['image/png','image/jpeg','image/webp'],true)&&$info[0]>0&&$info[1]>0&&$info[0]<=1500&&$info[1]<=1500,422,'Logo harus PNG, JPG atau WebP, maksimal 1500 × 1500 px.');
   $p['logo']=base64_encode(file_get_contents($file->getRealPath()));$p['logo_type']=$info['mime'];
  }elseif(($d['remove_logo']??null)==='1')$p['remove_logo']=true;
  $res=self::call($p);return redirect('/admin?menu=branding')->with('notice',($res['ok']??false)?'Branding tersimpan. Dashboard, preview dan landing page mengikuti identitas bisnis. Original menerapkan nama merek dan pengirim pada materi baru.':'Branding belum tersimpan. Muat ulang dan periksa isian.');
 }
 public function logo(Request $r){
  $b=self::principal($r);abort_unless($b,403);$res=self::call(['action'=>'business_brand_logo','id'=>$b['id']]);
  $mime=$res['type']??'';$raw=is_string($res['logo']??null)?base64_decode($res['logo'],true):false;
  abort_unless(($res['ok']??false)===true&&is_string($raw)&&strlen($raw)<=262144&&in_array($mime,['image/png','image/jpeg','image/webp'],true),404);
  return response($raw,200,['Content-Type'=>$mime,'Cache-Control'=>'no-store, private','X-Content-Type-Options'=>'nosniff']);
 }
 public function ownBot(Request $r){
  $b=self::principal($r);abort_unless($b,403);abort_unless($b['id']!==self::ORIGINAL&&$b['kind']==='PARTNER'&&$b['state']==='DRAFT',409,'Bot produksi dilindungi. Penggantian perlu prosedur migrasi.');
  $d=$r->validate(['expected_at'=>'required|date','bot_token'=>'required|string|regex:/^[1-9][0-9]{5,15}:[A-Za-z0-9_-]{25,100}$/D','confirm'=>'accepted']);
  try{$res=Http::withOptions(['allow_redirects'=>false,'verify'=>true])->connectTimeout(5)->timeout(10)->get('https://api.telegram.org/bot'.$d['bot_token'].'/getMe');$identity=$res->json('result');}catch(\Throwable){$identity=null;}
  if(!is_array($identity)||($identity['is_bot']??false)!==true||!is_string($identity['username']??null)||strtolower($identity['username'])==='pebisnis_digital_bot'||in_array((string)($identity['id']??''),['9215947496','8610341168'],true)||!str_starts_with($d['bot_token'],(string)$identity['id'].':'))return redirect('/admin?menu=bot')->with('notice','Token tidak valid atau bot Original dilindungi.');
  $res=self::call(['action'=>'business_bot','id'=>$b['id'],'expected_at'=>$d['expected_at'],'bot_username'=>strtolower($identity['username']),'bot_id'=>(string)$identity['id'],'bot_token_enc'=>Crypt::encryptString(json_encode(['id'=>$b['id'],'token'=>$d['bot_token']],JSON_THROW_ON_ERROR))]);
  return redirect('/admin?menu=bot')->with('notice',($res['ok']??false)?'Identitas bot terverifikasi dan tersimpan. Webhook tidak diubah.':'Bot gagal disimpan. Bot mungkin sudah digunakan atau data berubah.');
 }
 public function landingPreview(Request $r){
  $b=self::principal($r);abort_unless($b,403);
  $rb=self::call(['action'=>'business_brand_get','id'=>$b['id']]);abort_unless(($rb['ok']??false)===true,503);$brand=$rb['brand'];
  return view('business.release-landing',['commerce'=>false,'quote'=>['ok'=>true,'price'=>$b['price']],'brand'=>['name'=>$brand['brand_name']??$b['name'],'color'=>$brand['brand_color']??'#171717','has_logo'=>$brand['has_logo']??false,'bot_username'=>$b['bot_username']],'preview'=>true,'home'=>'/admin?menu=landing','theme'=>'/admin/landing/theme.css','logoUrl'=>'/admin/branding/logo']);
 }
 public function landingTheme(Request $r){
  $b=self::principal($r);abort_unless($b,403);$res=self::call(['action'=>'business_brand_get','id'=>$b['id']]);abort_unless(($res['ok']??false)===true,503);
  return ReleaseLanding::themeResponse($res['brand']['brand_color']??'#171717');
 }
 public function broadcast(Request $r){
  $b=self::principal($r);abort_unless($b&&$b['id']===self::ORIGINAL,403);
  $d=$r->validate(['change'=>'required|in:create,cancel','campaign_id'=>'required|uuid','confirm'=>'accepted']);
  $p=['action'=>'partner_broadcast','id'=>$b['id'],'change'=>$d['change'],'campaign_id'=>$d['campaign_id']];
  if($d['change']==='create'){
   $v=$r->validate(['body'=>'required|string|max:4096','media_type'=>'required|in:TEXT,PHOTO,VIDEO','media_url'=>'nullable|url:https|max:1000','expected'=>'required|integer|min:1|max:1000']);
   if($v['media_type']!=='TEXT')abort_unless(!empty($v['media_url'])&&mb_strlen($v['body'])<=1024,422,'Media memerlukan URL HTTPS dan caption maksimal 1024 karakter.');
   $p+=['body'=>$v['body'],'media_type'=>$v['media_type'],'media_url'=>$v['media_type']==='TEXT'?null:$v['media_url'],'expected'=>(int)$v['expected']];
  }
  $res=self::call($p);return redirect('/admin?menu=broadcast')->with('notice',($res['ok']??false)?($d['change']==='create'?'Broadcast masuk antrean. Pantau status pengiriman.':'Antrean yang belum terkirim dibatalkan.'):'Permintaan ditolak. Periksa jumlah penerima, status dan format media; jangan kirim ulang tanpa memeriksa riwayat.');
 }
 public function qrisCheck(Request $r){
  $b=self::principal($r);abort_unless($b,403);
  $d=$r->validate(['transaction_id'=>'required|string|regex:/^[A-Za-z0-9_-]{6,128}$/D','confirm'=>'accepted']);
  $res=self::call(['action'=>'business_qris_config','id'=>$b['id']]);$enc=$res['encrypted']??null;
  if(!is_string($enc))return redirect('/admin?menu=qris')->with('notice','Simpan kredensial BuatQRIS terlebih dahulu.');
  try{
   $decoded=json_decode(Crypt::decryptString($enc),true,16,JSON_THROW_ON_ERROR);
   if(($decoded['id']??null)!==$b['id'])throw new \RuntimeException('SCOPE');
   $c=$decoded['config'];
   $response=Http::withOptions(['allow_redirects'=>false,'verify'=>true])->asForm()->acceptJson()->connectTimeout(5)->timeout(18)->post('https://api.buatqris.site',['action'=>'api_check_status','account_id'=>$c['qris_account_id'],'secret_token'=>$c['qris_secret'],'transaction_id'=>$d['transaction_id']]);
   $data=$response->json();$ok=$response->successful()&&($data['success']??false)===true&&($data['data']['transaction_id']??null)===$d['transaction_id'];
  }catch(\Throwable){$ok=false;}
  return redirect('/admin?menu=qris')->with('notice',$ok?'Pemeriksaan status transaksi berhasil. Ini hanya pemeriksaan koneksi baca; QRIS tetap belum diaktifkan.':'Pemeriksaan BuatQRIS gagal. Periksa kredensial, ID transaksi milik bisnis dan status layanan. Pembayaran tidak diubah.');
 }
 public function settings(Request $r){
  $b=self::principal($r);abort_unless($b,403);
  $d=$r->validate(['section'=>'required|in:payment,qris','expected_at'=>'required|date','confirm'=>'accepted']);
  $p=['action'=>'business_settings','id'=>$b['id'],'expected_at'=>$d['expected_at'],'section'=>$d['section']];
  if($d['section']==='payment'){
   $v=$r->validate(['price'=>'required|integer|min:1000|max:100000000','bca_account'=>'nullable|regex:/^[0-9]{5,30}$/D','bca_holder'=>'nullable|string|min:2|max:100','mandiri_account'=>'nullable|regex:/^[0-9]{5,30}$/D','mandiri_holder'=>'nullable|string|min:2|max:100']);
   $banks=[];foreach(['BCA','MANDIRI'] as $bank){$key=strtolower($bank);$account=$v[$key.'_account']??null;$holder=$v[$key.'_holder']??null;if($account||$holder){abort_unless($account&&$holder,422,'Nomor dan nama rekening wajib lengkap.');$banks[$bank]=['account'=>$account,'holder'=>trim($holder)];}}
   abort_unless($banks,422,'Minimal satu rekening diperlukan.');$p+=['price'=>(int)$v['price'],'banks'=>$banks];
  }else{
   $v=$r->validate(['qris_account_id'=>'required|string|max:150','qris_secret'=>'required|string|min:8|max:500','qris_signing'=>'required|string|min:8|max:500','qris_method'=>'required|in:qris_one,qris_two,qris_three,qris_four']);
   $p['qris_enc']=Crypt::encryptString(json_encode(['id'=>$b['id'],'config'=>$v],JSON_THROW_ON_ERROR));
  }
  $res=self::call($p);return redirect('/admin?menu='.($d['section']==='qris'?'qris':'harga'))->with('notice',($res['ok']??false)?($d['section']==='qris'?'Konfigurasi BuatQRIS tersimpan terenkripsi. Aktivasi menunggu verifikasi.':'Harga dan rekening diperbarui. Order lama tidak berubah.'):'Perubahan ditolak atau sudah berubah. Muat ulang dan coba lagi.');
 }
 public function partners(Request $r){
  if(!PilotWeb::isSignedIn($r))return PilotWeb::loginFor($r,'/superadmin/mitra');
  self::super($r);$res=self::call(['action'=>'business_list']);
  return view('business.platform-partners',['businesses'=>$res['businesses']??[],'available'=>($res['ok']??false)===true,'magic'=>$r->session()->pull('partner_magic_once')]);
 }
 public function add(Request $r){
  self::super($r);
  $d=$r->validate(['name'=>'required|string|min:2|max:100','owner_name'=>'required|string|min:2|max:100','admin_email'=>'required|email|max:190','bot_token'=>'required|string|regex:/^[1-9][0-9]{5,15}:[A-Za-z0-9_-]{25,100}$/D','confirm'=>'accepted']);
  try{$res=Http::withOptions(['allow_redirects'=>false,'verify'=>true])->connectTimeout(5)->timeout(10)->get('https://api.telegram.org/bot'.$d['bot_token'].'/getMe');$bot=$res->json('result');}catch(\Throwable){$bot=null;}
  if(!is_array($bot)||($bot['is_bot']??false)!==true||!is_string($bot['username']??null)||strtolower($bot['username'])==='pebisnis_digital_bot'||in_array((string)($bot['id']??''),['9215947496','8610341168'],true)||!str_starts_with($d['bot_token'],(string)$bot['id'].':'))return redirect('/superadmin/mitra')->with('notice','Token bot tidak valid atau bot Original dilindungi. Gunakan bot baru.');
  $id=(string)Str::uuid();
  $x=self::call(['action'=>'business_create','id'=>$id,'name'=>trim($d['name']),'owner_name'=>trim($d['owner_name']),'admin_email'=>strtolower(trim($d['admin_email'])),'password_hash'=>password_hash(bin2hex(random_bytes(32)),PASSWORD_BCRYPT),'bot_username'=>strtolower($bot['username']),'bot_id'=>(string)$bot['id'],'bot_token_enc'=>Crypt::encryptString(json_encode(['id'=>$id,'token'=>$d['bot_token']],JSON_THROW_ON_ERROR))]);
  return redirect('/superadmin/mitra')->with('notice',($x['ok']??false)?'Mitra dan identitas bot terdaftar. Buat magic link pada kartu mitra. Pengiriman dan penjualan tetap DRAFT.':'Mitra tidak tersimpan. Periksa email atau bot yang sudah terdaftar.');
 }
 public function changeBot(Request $r,string $id){
  self::super($r);abort_if($id===self::ORIGINAL,403);
  $d=$r->validate(['expected_at'=>'required|date','bot_token'=>'required|string|regex:/^[1-9][0-9]{5,15}:[A-Za-z0-9_-]{25,100}$/D','confirm'=>'accepted']);
  try{$res=Http::withOptions(['allow_redirects'=>false,'verify'=>true])->connectTimeout(5)->timeout(10)->get('https://api.telegram.org/bot'.$d['bot_token'].'/getMe');$identity=$res->json('result');}catch(\Throwable){$identity=null;}
  if(!is_array($identity)||($identity['is_bot']??false)!==true||!is_string($identity['username']??null)||strtolower($identity['username'])==='pebisnis_digital_bot'||in_array((string)($identity['id']??''),['9215947496','8610341168'],true)||!str_starts_with($d['bot_token'],(string)$identity['id'].':'))return redirect('/superadmin/mitra')->with('notice','Token bot tidak valid atau bot Original dilindungi.');
  $res=self::call(['action'=>'business_bot','id'=>$id,'expected_at'=>$d['expected_at'],'bot_username'=>strtolower($identity['username']),'bot_id'=>(string)$identity['id'],'bot_token_enc'=>Crypt::encryptString(json_encode(['id'=>$id,'token'=>$d['bot_token']],JSON_THROW_ON_ERROR))]);
  return redirect('/superadmin/mitra')->with('notice',($res['ok']??false)?'Identitas bot DRAFT diperbarui. Webhook tetap tidak diubah.':'Perubahan ditolak. Bot mungkin telah digunakan atau data berubah.');
 }
 public function owner(Request $r,string $id){
  self::super($r);abort_if($id===self::ORIGINAL,403);
  $d=$r->validate(['owner_name'=>'required|string|min:2|max:100','admin_email'=>'required|email|max:190','admin_enabled'=>'required|in:0,1','partner_password'=>'nullable|string|min:14|max:72|confirmed','expected_at'=>'required|date','confirm'=>'accepted']);
  $p=['action'=>'business_owner','id'=>$id,'owner_name'=>trim($d['owner_name']),'admin_email'=>strtolower(trim($d['admin_email'])),'admin_enabled'=>$d['admin_enabled']==='1','expected_at'=>$d['expected_at']];
  if(!empty($d['partner_password'])){abort_if(strlen($d['partner_password'])>72||str_contains($d['partner_password'],"\0"),422);$p['password_hash']=password_hash($d['partner_password'],PASSWORD_BCRYPT);}
  $res=self::call($p);return redirect('/superadmin/mitra')->with('notice',($res['ok']??false)?'Pemilik dan akses admin diperbarui.':'Perubahan gagal atau data sudah berubah.');
 }
}
