<?php
declare(strict_types=1);
namespace App\Http;
use App\Support\Business\PilotApp;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Cache;
final class ManualWeb{
 public const BANKS=['BCA'=>'1481034260','MANDIRI'=>'1770018657723'];
 public static function enabled():bool{return getenv('BP_FAST_MANUAL_PUBLIC')==='1'&&getenv('BUSINESS_SEND_LIVE')==='0'&&getenv('BUSINESS_PAYMENT_LIVE')==='0';}
 private function auth(Request $r):void{PilotApp::guard();BotAdmin::requireOriginal($r);}
 private function code(Request $r):?string{$c=$r->session()->get('bp_fast_code');return $r->session()->get('bp_fast_test')!==true&&is_string($c)&&preg_match('/^[a-f0-9]{32}$/D',$c)?$c:null;}
 private function proofCode(string $code):string{return substr(hash('sha256','pd-proof-v1:'.$code),0,32);}
 private function lookup(Request $r):array{$c=$this->code($r);return $c?FastWeb::call(['action'=>'lookup','access_hash'=>hash('sha256',$c)]):['ok'=>false,'error'=>'NO_ORDER'];}
 public function page(Request $r){PilotApp::guard();$c=$this->code($r);$o=$this->lookup($r)['order']??null;$quote=FastWeb::call(['action'=>'public_quote']);return view('business.manual-checkout',['enabled'=>self::enabled()&&($quote['ok']??false),'quote'=>$quote,'banks'=>$quote['banks']??[],'order'=>$o,'code'=>$c,'proofCode'=>$c?$this->proofCode($c):null]);}
 public function create(Request $r){PilotApp::guard();abort_unless(self::enabled(),503);
  $d=$r->validate(['name'=>'required|string|min:2|max:100','bank'=>'required|in:BCA,MANDIRI','expected_price'=>'nullable|integer|min:1000|max:100000000','expected_at'=>'nullable|date']);
  if($this->code($r)){
   $prior=$this->lookup($r);
   if(($prior['error']??'')==='NOT_FOUND'){$r->session()->forget(['bp_fast_code','bp_fast_order_id','bp_fast_test']);}
   elseif(!($prior['ok']??false))return redirect('/daftar')->with('notice','Pesanan sebelumnya belum dapat diperiksa. Jangan transfer ulang.');
  }
  if(!$this->code($r)){$r->session()->regenerate();$r->session()->put('bp_fast_code',bin2hex(random_bytes(16)));$r->session()->put('bp_fast_order_id',(string)Str::uuid());$r->session()->put('bp_fast_test',false);}
  $c=$this->code($r);$id=$r->session()->get('bp_fast_order_id');
  if(!$id){return redirect('/daftar')->with('notice','Pesanan sebelumnya perlu diperiksa. Jangan transfer ulang.');}
  $result=FastWeb::call(['action'=>'manual_create','id'=>$id,'access_hash'=>hash('sha256',$c),'proof_hash'=>hash('sha256',$this->proofCode($c)),'name'=>$d['name'],'bank'=>$d['bank'],'expected_price'=>$d['expected_price']??100000,'expected_at'=>$d['expected_at']??null]);
  return redirect('/daftar')->with('notice',($result['ok']??false)?'Pendaftaran berhasil. Ikuti instruksi transfer.':(($result['error']??'')==='QUOTE_CHANGED'?'Harga atau rekening telah berubah. Periksa informasi baru dan daftar ulang.':'Pesanan belum terkonfirmasi. Jangan transfer sebelum nomor pesanan muncul.'));
 }
 public function admin(Request $r){PilotApp::guard();if(!BotAdmin::originalSignedIn($r)){$r->session()->put('bp_transfer_after_login',true);$r->session()->forget('bp_checkout_after_login');return redirect('/admin');}$this->auth($r);$result=FastWeb::call(['action'=>'manual_list']);$historical=FastWeb::call(['action'=>'original_sales']);return view('business.manual-admin',['orders'=>$result['orders']??[],'available'=>($result['ok']??false)===true,'historical'=>$historical,'original'=>true,'super'=>PilotWeb::isSignedIn($r)]);}
 public function change(Request $r,string $id){
  $this->auth($r);
  $d=$r->validate(['change'=>'required|in:EDIT,HOLD,DELETE_TEST','expected_at'=>'required|date','name'=>'nullable|string|min:2|max:100','bank'=>'nullable|in:BCA,MANDIRI','confirm'=>'accepted']);
  $res=FastWeb::call(['action'=>'admin_order_change','id'=>$id,'change'=>$d['change'],'expected_at'=>$d['expected_at'],'name'=>$d['name']??null,'bank'=>$d['bank']??null,'confirm'=>true]);
  if(is_string($res['access_hash']??null)&&preg_match('/^[a-f0-9]{64}$/D',$res['access_hash']))Cache::forget('bp-fast-paid-'.$res['access_hash']);
  $notice=($res['ok']??false)?match($d['change']){'EDIT'=>'Pesanan diperbarui.','HOLD'=>'Pesanan ditahan; akses tidak dibuka.','DELETE_TEST'=>'Transaksi tes dan bukti berhasil dihapus.'}:match($res['error']??''){'ORDER_CHANGED'=>'Pesanan sudah berubah. Muat ulang sebelum melakukan perubahan.','REAL_ORDER_PROTECTED'=>'Transaksi asli tidak dapat dihapus permanen.','PROOF_CLEANUP_HOLD','PROOF_SCOPE_HOLD','DELETE_HOLD'=>'Pesanan tes sudah ditahan, tetapi pembersihan belum selesai. Periksa lagi sebelum menghapus.','EDIT_LOCKED'=>'Pesanan tidak bisa diedit setelah bukti dikirim atau akun terhubung.','HOLD_LOCKED'=>'Pesanan hanya bisa ditahan sebelum lunas.',default=>'Perubahan belum terkonfirmasi. Muat ulang dan periksa status.'};
  return redirect('/admin/transfer')->with('notice',$notice);
 }
 public function proof(Request $r,string $id){$this->auth($r);$res=FastWeb::call(['action'=>'manual_proof','id'=>$id]);$url=$res['url']??null;abort_unless(($res['ok']??false)===true&&is_string($url)&&str_starts_with($url,'https://hufndpzanstcsvqdixgp.supabase.co/storage/v1/object/sign/payment-proofs/fast-web/'.$id.'/'),404);return redirect()->away($url)->header('Cache-Control','no-store')->header('Referrer-Policy','no-referrer');}
 public function approve(Request $r,string $id){$this->auth($r);$d=$r->validate(['bank'=>'required|in:BCA,MANDIRI','amount'=>'required|integer|min:1000|max:100000000','reference'=>'required|string|min:6|max:120','confirm'=>'accepted']);$result=FastWeb::call(['action'=>'manual_approve','id'=>$id,'bank'=>$d['bank'],'amount'=>(int)$d['amount'],'reference'=>$d['reference'],'confirm'=>true]);return redirect('/admin/transfer')->with('notice',($result['ok']??false)?'Pembayaran lunas. Akses pembeli aktif.':'Verifikasi ditolak. Periksa bukti, nominal, rekening dan referensi mutasi; jangan ulangi pembayaran.');}
}
