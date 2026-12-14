<?php
declare(strict_types=1);
namespace App\Http;
use App\Support\Business\PilotApp;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
final class ManualWeb{
 public const BANKS=['BCA'=>'1481034260','MANDIRI'=>'1770018657723'];
 public static function enabled():bool{return getenv('BP_FAST_MANUAL_PUBLIC')==='1'&&getenv('BUSINESS_SEND_LIVE')==='0'&&getenv('BUSINESS_PAYMENT_LIVE')==='0';}
 private function auth(Request $r):void{PilotApp::guard();abort_unless(PilotWeb::isSignedIn($r),403);}
 private function code(Request $r):?string{$c=$r->session()->get('bp_fast_code');return $r->session()->get('bp_fast_test')!==true&&is_string($c)&&preg_match('/^[a-f0-9]{32}$/D',$c)?$c:null;}
 private function proofCode(string $code):string{return substr(hash('sha256','pd-proof-v1:'.$code),0,32);}
 private function lookup(Request $r):array{$c=$this->code($r);return $c?FastWeb::call(['action'=>'lookup','access_hash'=>hash('sha256',$c)]):['ok'=>false,'error'=>'NO_ORDER'];}
 public function page(Request $r){PilotApp::guard();$c=$this->code($r);$o=$this->lookup($r)['order']??null;return view('business.manual-checkout',['enabled'=>self::enabled(),'banks'=>self::BANKS,'order'=>$o,'code'=>$c,'proofCode'=>$c?$this->proofCode($c):null]);}
 public function create(Request $r){PilotApp::guard();abort_unless(self::enabled(),503);
  $d=$r->validate(['name'=>'required|string|min:2|max:100','bank'=>'required|in:BCA,MANDIRI']);
  if(!$this->code($r)){$r->session()->regenerate();$r->session()->put('bp_fast_code',bin2hex(random_bytes(16)));$r->session()->put('bp_fast_order_id',(string)Str::uuid());$r->session()->put('bp_fast_test',false);}
  $c=$this->code($r);$id=$r->session()->get('bp_fast_order_id');
  if(!$id){return redirect('/daftar')->with('notice','Pesanan sebelumnya perlu diperiksa. Jangan transfer ulang.');}
  $result=FastWeb::call(['action'=>'manual_create','id'=>$id,'access_hash'=>hash('sha256',$c),'proof_hash'=>hash('sha256',$this->proofCode($c)),'name'=>$d['name'],'bank'=>$d['bank']]);
  return redirect('/daftar')->with('notice',($result['ok']??false)?'Pendaftaran berhasil. Ikuti instruksi transfer.':'Pesanan belum terkonfirmasi. Jangan transfer sebelum nomor pesanan muncul.');
 }
 public function admin(Request $r){PilotApp::guard();if(!PilotWeb::isSignedIn($r)){$r->session()->put('bp_transfer_after_login',true);$r->session()->forget('bp_checkout_after_login');return redirect('/admin');}$this->auth($r);$result=FastWeb::call(['action'=>'manual_list']);return view('business.manual-admin',['orders'=>$result['orders']??[],'available'=>($result['ok']??false)===true]);}
 public function proof(Request $r,string $id){$this->auth($r);$res=FastWeb::call(['action'=>'manual_proof','id'=>$id]);$url=$res['url']??null;abort_unless(($res['ok']??false)===true&&is_string($url)&&str_starts_with($url,'https://hufndpzanstcsvqdixgp.supabase.co/storage/v1/object/sign/payment-proofs/fast-web/'.$id.'/'),404);return redirect()->away($url)->header('Cache-Control','no-store')->header('Referrer-Policy','no-referrer');}
 public function approve(Request $r,string $id){$this->auth($r);$d=$r->validate(['bank'=>'required|in:BCA,MANDIRI','amount'=>'required|integer|in:100000','reference'=>'required|string|min:6|max:120','confirm'=>'accepted']);$result=FastWeb::call(['action'=>'manual_approve','id'=>$id,'bank'=>$d['bank'],'amount'=>(int)$d['amount'],'reference'=>$d['reference'],'confirm'=>true]);return redirect('/admin/transfer')->with('notice',($result['ok']??false)?'Pembayaran lunas. Akses pembeli aktif.':'Verifikasi ditolak. Periksa bukti, nominal, rekening dan referensi mutasi; jangan ulangi pembayaran.');}
}
