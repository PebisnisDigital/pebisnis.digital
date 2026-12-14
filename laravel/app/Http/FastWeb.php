<?php
declare(strict_types=1);
namespace App\Http;
use App\Support\Business\{PilotApp,PilotMemberJourney,CatalogBundle,SingleProduct};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Http,Cache,DB};
use Illuminate\Support\Str;
final class FastWeb{
 private const ENDPOINT='https://hufndpzanstcsvqdixgp.supabase.co/functions/v1/bp-fast-web-checkout';
 public static function call(array $body):array{
  $key=(string)getenv('BP_FAST_WEB_KEY');if(!preg_match('/^[a-f0-9]{64}$/D',$key))return ['ok'=>false,'error'=>'NOT_CONFIGURED'];
  try{$r=Http::withOptions(['allow_redirects'=>false,'verify'=>true])->withHeaders(['X-BP-Fast-Key'=>$key])->asJson()->acceptJson()->connectTimeout(5)->timeout(24)->post(self::ENDPOINT,$body);$j=$r->json();return is_array($j)?$j:['ok'=>false,'error'=>'INVALID_RESPONSE'];}catch(\Throwable){return ['ok'=>false,'error'=>'UPSTREAM_HOLD'];}
 }
 public static function publicEnabled():bool{return getenv('BP_FAST_WEB_PUBLIC')==='1'&&getenv('BUSINESS_SEND_LIVE')==='0'&&getenv('BUSINESS_PAYMENT_LIVE')==='0';}
 private function code(Request $r):?string{$c=$r->session()->get('bp_fast_code');return is_string($c)&&preg_match('/^[a-f0-9]{32}$/D',$c)?$c:null;}
 private function order(Request $r,string $action='lookup'):array{$c=$this->code($r);return $c?self::call(['action'=>$action,'access_hash'=>hash('sha256',$c)]):['ok'=>false,'error'=>'NO_ORDER'];}
 public function checkout(Request $r){PilotApp::guard();if(ManualWeb::enabled()&&$r->query('uji')!=='1')return redirect('/daftar');$test=$r->query('uji')==='1'||$r->session()->get('bp_fast_test')===true;if($test){if(!PilotWeb::isSignedIn($r)){$r->session()->put('bp_checkout_after_login',true);return redirect('/superadmin');}PilotWeb::requireDemoAdmin($r);}$o=$this->order($r);return view('business.fast-checkout',['test'=>$test,'enabled'=>$test||self::publicEnabled(),'order'=>$o['order']??null,'code'=>$this->code($r),'error'=>$o['error']??null]);}
 public function create(Request $r){PilotApp::guard();abort_if(ManualWeb::enabled(),503,'QRIS sementara ditutup.');$test=$r->input('test')==='1';if($test)PilotWeb::requireDemoAdmin($r);else abort_unless(self::publicEnabled(),503);
  if(!$this->code($r)){$r->session()->regenerate();$r->session()->put('bp_fast_code',bin2hex(random_bytes(16)));$r->session()->put('bp_fast_order_id',(string)Str::uuid());$r->session()->put('bp_fast_test',$test);}
  abort_unless($r->session()->get('bp_fast_test')===$test,409);
  $id=$r->session()->get('bp_fast_order_id');abort_unless(is_string($id)&&Str::isUuid($id),409);
  $result=self::call(['action'=>'create','id'=>$id,'access_hash'=>hash('sha256',$this->code($r)),'mode'=>$test?'SANDBOX':'LIVE']);
  return redirect('/checkout'.($test?'?uji=1':''))->with('notice',($result['ok']??false)?'Pesanan tersedia.':'QRIS belum terkonfirmasi. Jangan membuat pesanan baru; muat ulang atau hubungi admin.');
 }
 public function check(Request $r){PilotApp::guard();$test=$r->session()->get('bp_fast_test')===true;if($test)PilotWeb::requireDemoAdmin($r);$result=$this->order($r,'check');$o=$result['order']??null;if(($o['paid']??false)===true&&($o['mode']??'')==='LIVE')return redirect('/akses');return redirect('/checkout'.($test?'?uji=1':''))->with('notice',($result['ok']??false)?'Status pembayaran diperbarui.':'Pembayaran belum terverifikasi. Periksa kembali.');
 }
 public function qr(Request $r){PilotApp::guard();if($r->session()->get('bp_fast_test')===true)PilotWeb::requireDemoAdmin($r);$o=$this->order($r)['order']??[];abort_unless(($o['state']??'')==='PENDING'&&strtotime((string)($o['expires_at']??''))>time(),404);
  $url=$o['qr_url']??'';abort_unless(is_string($url)&&preg_match('~^https://app\.buatqris\.site/[^\s]{1,980}$~D',$url),404);
  try{$res=Http::withOptions(['allow_redirects'=>false,'verify'=>true])->connectTimeout(5)->timeout(10)->get($url);}catch(\Throwable){abort(503);}
  $body=$res->body();$info=@getimagesizefromstring($body);abort_unless($res->ok()&&strlen($body)<2097152&&$info&&in_array($info['mime'],['image/png','image/jpeg','image/webp'],true),503);return response($body,200,['Content-Type'=>$info['mime'],'Cache-Control'=>'private, no-store']);
 }
 private function paid(Request $r):bool{$c=$this->code($r);if(!$c||$r->session()->get('bp_fast_test')===true)return false;$key='bp-fast-paid-'.hash('sha256',$c);if(Cache::get($key)===true)return true;$o=$this->order($r)['order']??[];$paid=($o['paid']??false)===true&&($o['state']??'')==='PAID'&&($o['mode']??'')==='LIVE';if($paid)Cache::put($key,true,120);return $paid;}
 public function page(Request $r){PilotApp::guard();if($this->paid($r))return view('business.pilot-member-library',['fastWeb'=>true]);return view('business.fast-access',['hasOrder'=>$this->code($r)!==null]);}
 public function recover(Request $r){PilotApp::guard();$d=$r->validate(['access_code'=>'required|string|regex:/^[a-fA-F0-9]{32}$/D']);$code=strtolower($d['access_code']);$o=self::call(['action'=>'lookup','access_hash'=>hash('sha256',$code)])['order']??[];if(($o['mode']??'')!=='LIVE')return back()->with('notice','Kode akses belum tersedia atau tidak valid.');$r->session()->regenerate();$r->session()->put('bp_fast_code',$code);$r->session()->put('bp_fast_test',false);$r->session()->forget('bp_fast_order_id');return redirect(($o['paid']??false)?'/akses':'/checkout');}
 public function logout(Request $r){$r->session()->forget(['bp_fast_code','bp_fast_test','bp_fast_order_id']);$r->session()->regenerate();return redirect('/akses');}
 public function data(Request $r){PilotApp::guard();abort_unless($this->paid($r),403);$rows=[];foreach(PilotMemberJourney::catalog() as $n=>$e){unset($e['media_sha256']);$e['image_url']='/akses/image/'.$n;$rows[]=$e;}return response()->json(['episodes'=>$rows]);}
 public function image(Request $r,int $episode){PilotApp::guard();abort_unless($this->paid($r),403);abort_unless($episode>=1&&$episode<=365,404);$row=DB::table('bp_episode as e')->join('bp_episode_current as p',fn($j)=>$j->on('p.catalog_id','=','e.catalog_id')->on('p.episode','=','e.episode')->on('p.revision','=','e.revision'))->where('e.catalog_id',SingleProduct::ID)->where('e.episode',$episode)->first(['e.media_sha256']);abort_unless($row&&CatalogBundle::sha($row->media_sha256),404);$path=PilotApp::ROOT.'/media/'.$row->media_sha256;abort_unless(is_file($path)&&!is_link($path)&&hash_equals($row->media_sha256,hash_file('sha256',$path)),404);$info=getimagesize($path);abort_unless($info&&in_array($info['mime'],['image/jpeg','image/png','image/webp'],true),404);return response()->file($path,['Content-Type'=>$info['mime'],'Cache-Control'=>'private, no-store']);}
}
