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
 public function admin(Request $r){
  PilotApp::guard();if(!BotAdmin::originalSignedIn($r)){$r->session()->put('bp_transfer_after_login',true);$r->session()->forget('bp_checkout_after_login');return redirect('/admin');}$this->auth($r);
  $d=$r->validate(['q'=>'nullable|string|max:150','status'=>'nullable|in:all,paid,pending,hold,expired,test','limit'=>'nullable|integer|in:10,25,50,100','page'=>'nullable|integer|min:1|max:1000','export'=>'nullable|in:1']);
  $q=trim($d['q']??'');$status=$d['status']??'all';$limit=(int)($d['limit']??25);
  $result=FastWeb::call(['action'=>'manual_list']);$historical=FastWeb::call(['action'=>'original_sales']);$live=FastWeb::call(['action'=>'admin_snapshot','page'=>0]);
  $available=($result['ok']??false)===true&&($historical['ok']??false)===true;
  $orders=$result['orders']??[];$history=$historical['orders']??[];
  $rows=[];
  foreach($orders as $o){$o['source']='WEB';$o['display_name']=$o['buyer_name']??'—';$o['display_id']=$o['id'];$o['display_date']=$o['created_at'];$o['is_test']=($o['reporting_class']??'')==='TEST'||($o['mode']??'')!=='LIVE';$o['display_bank']=$o['transfer_bank']??'—';$rows[]=$o;}
  foreach($history as $h){$rows[]=['source'=>'HISTORY','display_name'=>$h['name']??'—','display_id'=>$h['order_number'],'display_date'=>$h['paid_at'],'amount'=>$h['amount'],'state'=>'PAID','is_test'=>false,'display_bank'=>'Historis'];}
  usort($rows,static fn($a,$b)=>strcmp((string)$b['display_date'],(string)$a['display_date']));
  $pending=0;foreach($rows as $o)if(!$o['is_test']&&$o['state']==='PENDING')$pending+=(int)$o['amount'];
  $stats=['paid'=>($live['ok']??false)&&($historical['ok']??false)?(int)$live['revenue']+(int)$historical['revenue']:null,'pending'=>$available?$pending:null,'sales'=>($live['ok']??false)&&($historical['ok']??false)?(int)$live['new_sales']+(int)$historical['sales']:null];
  $rows=array_values(array_filter($rows,static function($o)use($q,$status){
   if($status==='test'&&!$o['is_test'])return false;
   if(!in_array($status,['all','test'],true)&&($o['is_test']||strtolower($o['state'])!==$status))return false;
   return $q===''||mb_stripos(implode(' ',[$o['display_name'],$o['display_id'],$o['display_bank'],$o['telegram_user_id']??'',$o['bank_verified_reference']??'']),$q)!==false;
  }));
  if(($d['export']??null)==='1'){
   abort_unless($available,503,'Data belum lengkap. Muat ulang sebelum ekspor.');
   return response()->streamDownload(static function()use($rows){
    $f=fopen('php://output','w');fputcsv($f,['Order','Pembeli','Produk','Nominal IDR','Pembayaran','Status','Tanggal','Jenis'],';', '"','');
    $safe=static fn($v)=>preg_match('/^[\s]*[=+\-@\t\r\n]/u',(string)$v)?"'".$v:(string)$v;
    foreach($rows as $o)fputcsv($f,array_map($safe,[$o['display_id'],$o['display_name'],'365 Materi',$o['amount'],$o['display_bank'],$o['state'],$o['display_date'],$o['is_test']?'TES':'ASLI']),';','"','');fclose($f);
   },'penjualan-mitra-001.csv',['Content-Type'=>'text/csv; charset=UTF-8','Cache-Control'=>'private, no-store']);
  }
  $total=count($rows);$pages=max(1,(int)ceil($total/$limit));$page=min($pages,(int)($d['page']??1));
  return view('business.manual-admin',['rows'=>array_slice($rows,($page-1)*$limit,$limit),'available'=>$available,'stats'=>$stats,'q'=>$q,'status'=>$status,'limit'=>$limit,'page'=>$page,'pages'=>$pages,'total'=>$total,'capped'=>count($orders)>=100||count($history)>=100,'original'=>true,'super'=>PilotWeb::isSignedIn($r)]);
 }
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
