<?php
declare(strict_types=1);
namespace App\Http;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
final class OriginalCs{
 private const ENDPOINT='https://hufndpzanstcsvqdixgp.supabase.co/functions/v1/bp-v3-original-cs';
 public static function call(array $data):array{
  $key=(string)getenv('BP_ORIGINAL_CS_KEY');if(!preg_match('/^[a-f0-9]{64}$/D',$key))return ['ok'=>false,'error'=>'NOT_CONFIGURED'];
  try{
   $r=Http::withOptions(['allow_redirects'=>false,'verify'=>true])->withHeaders(['X-BP-CS-Key'=>$key])->asJson()->acceptJson()->connectTimeout(5)->timeout(25)->post(self::ENDPOINT,$data);
   $j=$r->json();if(!is_array($j))return ['ok'=>false,'error'=>'INVALID_RESPONSE','http_status'=>$r->status()];
   $j['http_status']=$r->status();return $j;
  }catch(\Throwable){return ['ok'=>false,'error'=>'CONNECTION_UNKNOWN'];}
 }
 public function page(Request $r){
  if(!PilotWeb::isSignedIn($r)){$r->session()->put('bp_cs_after_login',true);$r->session()->forget(['bp_transfer_after_login','bp_checkout_after_login']);return redirect('/admin');}
  PilotWeb::bridgePrincipal($r);
  $data=$r->validate(['thread'=>'nullable|uuid']);$thread=$data['thread']??null;
  $inbox=self::call(['action'=>'inbox','thread'=>$thread]);
  $health=self::call(['action'=>'health']);
  $inbox['reply_ready']=($health['ok']??false)&&($health['telegram_identity_verified']??false);
  return view('business.original-cs',['inbox'=>$inbox,'requestId'=>(string)Str::uuid()]);
 }
 public function reply(Request $r){
  PilotWeb::bridgePrincipal($r);
  $d=$r->validate(['thread'=>'required|uuid','request_id'=>'required|uuid','body'=>'required|string|max:4096']);
  $result=self::call(['action'=>'reply']+$d);
  $msg=match($result['state']??''){
    'SENT'=>'Balasan berhasil diterima Telegram.',
    'FAILED'=>'Telegram menolak balasan. Periksa riwayat.',
    'UNKNOWN','PENDING'=>'Status pengiriman belum pasti. Jangan kirim ulang sebelum memeriksa Telegram.',
    default=>'Balasan belum terkonfirmasi. Periksa riwayat dan Telegram sebelum mencoba lagi.'
  };
  return redirect('/admin/cs?thread='.$d['thread'])->with('notice',$msg);
 }
}
