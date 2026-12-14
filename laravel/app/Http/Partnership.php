<?php
declare(strict_types=1);
namespace App\Http;
use App\Support\Business\PilotApp;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
final class Partnership{
 private static function call(string $action,array $payload=[]):array{return FastWeb::call(['action'=>'partnership','change'=>$action,'payload'=>(object)$payload]);}
 private static function guard(Request $r):void{PilotWeb::bridgePrincipal($r);}
 private function access(Request $r):?string{$v=$r->session()->get('bp_partnership_access');return is_string($v)&&preg_match('/^[a-f0-9]{64}$/D',$v)?$v:null;}
 public function page(Request $r){
  PilotApp::guard();$code=$this->access($r);$o=$code?self::call('lookup',['access_hash'=>hash('sha256',$code)]):[];
  return view('business.partnership-public',['offer'=>self::call('quote'),'order'=>$o['order']??null,'lookupFailed'=>$code!==null&&!($o['ok']??false)]);
 }
 public function register(Request $r){
  PilotApp::guard();
  $d=$r->validate(['owner_name'=>'required|string|min:2|max:100','business_name'=>'required|string|min:2|max:100','email'=>'required|email|max:190','whatsapp'=>'required|regex:/^[0-9]{8,16}$/D','expected_at'=>'required|date','confirm'=>'accepted']);
  $code=$this->access($r);
  if($code){$prior=self::call('lookup',['access_hash'=>hash('sha256',$code)]);if(($prior['ok']??false)||($prior['error']??'')!=='NOT_FOUND')return redirect('/kemitraan')->with('notice','Periksa pendaftaran sebelumnya.');}
  $code=bin2hex(random_bytes(32));$r->session()->regenerate();$r->session()->put('bp_partnership_access',$code);
  $p=$d;$p['id']=(string)Str::uuid();$p['access_hash']=hash('sha256',$code);$p['confirm']=true;
  $res=self::call('create',$p);
  return redirect('/kemitraan')->with('notice',($res['ok']??false)?'Pendaftaran diterima. Ikuti instruksi pada pesanan ini.':'Pendaftaran belum terkonfirmasi. Jangan melakukan transfer sebelum pesanan muncul.');
 }
 public function admin(Request $r){if(!PilotWeb::isSignedIn($r))return PilotWeb::loginFor($r,'/superadmin/kemitraan');self::guard($r);return view('business.partnership-admin',['data'=>self::call('admin_list')]);}
 public function configure(Request $r){
  self::guard($r);
  $d=$r->validate(['price'=>'required|integer|min:1000|max:1000000000','bank'=>'required|string|min:2|max:40','account'=>'required|regex:/^[0-9]{5,30}$/D','holder'=>'required|string|min:2|max:100','expected_at'=>'required|date','enabled'=>'required|in:0,1','confirm'=>'accepted']);
  $d['enabled']=$d['enabled']==='1';$d['confirm']=true;
  $res=self::call('configure',$d);
  return redirect('/superadmin/kemitraan')->with('notice',($res['ok']??false)?'Pengaturan paket disimpan.':'Pengaturan ditolak atau sudah berubah.');
 }
 public function review(Request $r,string $id){
  self::guard($r);$d=$r->validate(['change'=>'required|in:approve,cancel,onboard','expected_at'=>'required|date','confirm'=>'accepted']);
  $p=['id'=>$id,'expected_at'=>$d['expected_at'],'confirm'=>true];
  if($d['change']==='approve'){
   $v=$r->validate(['amount'=>'required|integer|min:1000|max:1000000000','reference'=>'required|string|min:6|max:120']);
   $p+=['amount'=>(int)$v['amount'],'reference'=>preg_replace('/[^A-Z0-9]/','',strtoupper($v['reference']))];
  }elseif($d['change']==='onboard'){
   $p['business_id']=(string)Str::uuid();$p['password_hash']=password_hash(bin2hex(random_bytes(32)),PASSWORD_BCRYPT);
  }
  $res=self::call($d['change'],$p);
  if(($res['ok']??false)&&$d['change']==='onboard')return redirect('/superadmin/mitra')->with('notice','Akun mitra DRAFT dibuat. Terbitkan magic link pada kartu bisnis; mitra menghubungkan bot sendiri.');
  return redirect('/superadmin/kemitraan')->with('notice',($res['ok']??false)?'Status kemitraan diperbarui.':'Perubahan ditolak. Periksa status, nominal atau referensi.');
 }
}
