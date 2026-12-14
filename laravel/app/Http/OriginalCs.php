<?php
declare(strict_types=1);
namespace App\Http;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Cache;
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
  if(!BotAdmin::originalSignedIn($r)){abort_if($r->session()->has('bp_magic_business')||$r->session()->has('bp_partner_id'),403);$r->session()->put('bp_cs_after_login',true);$r->session()->forget(['bp_transfer_after_login','bp_checkout_after_login']);return redirect('/admin');}
  BotAdmin::requireOriginal($r);
  $data=$r->validate(['thread'=>'nullable|uuid','filter'=>'nullable|in:all,unread,read,pending,replied']);$thread=$data['thread']??null;$filter=$data['filter']??'all';
  $inbox=self::call(['action'=>'inbox','thread'=>$thread]);
  // Telegram identity is verified again by the backend for every actual send.
  // Avoid a provider getMe request for each inbox navigation.
  $health=Cache::get('bp-cs-health-v2');
  if(!is_array($health)){
   $health=self::call(['action'=>'health']);
   if(($health['telegram_identity_verified']??false)===true)Cache::put('bp-cs-health-v2',$health,90);
  }
  $inbox['reply_ready']=($health['ok']??false)&&($health['telegram_identity_verified']??false);
  return view('business.original-cs',['inbox'=>$inbox,'requestId'=>(string)Str::uuid(),'filter'=>$filter,'super'=>PilotWeb::isSignedIn($r)]);
 }
 public function markRead(Request $r){
  BotAdmin::requireOriginal($r);
  $d=$r->validate(['thread'=>'required|uuid','source'=>'required|uuid','filter'=>'nullable|in:all,unread,read,pending,replied']);
  $result=self::call(['action'=>'mark_read','thread'=>$d['thread'],'source'=>$d['source']]);
  $ok=($result['ok']??false)===true;
  if($r->expectsJson())return response()->json(['ok'=>$ok,'unread'=>$ok?(int)($result['unread']??0):null],$ok?200:503)->header('Cache-Control','no-store');
  return redirect('/admin/cs?'.http_build_query(['thread'=>$d['thread'],'filter'=>$d['filter']??'all']))->with('notice',$ok?'Percakapan ditandai sudah dibaca.':'Status baca belum tersimpan. Silakan coba lagi.');
 }
 public function reply(Request $r){
  BotAdmin::requireOriginal($r);
  $d=$r->validate(['thread'=>'required|uuid','request_id'=>'required|uuid','body'=>'required|string|max:4096','filter'=>'nullable|in:all,unread,read,pending,replied']);
  $result=self::call(['action'=>'reply','thread'=>$d['thread'],'request_id'=>$d['request_id'],'body'=>$d['body']]);
  $msg=match($result['state']??''){
    'SENT'=>'Balasan berhasil diterima Telegram.',
    'FAILED'=>'Telegram menolak balasan. Periksa riwayat.',
    'UNKNOWN','PENDING'=>'Status pengiriman belum pasti. Jangan kirim ulang sebelum memeriksa Telegram.',
    default=>'Balasan belum terkonfirmasi. Periksa riwayat dan Telegram sebelum mencoba lagi.'
  };
  if($r->expectsJson())return response()->json(['ok'=>($result['state']??'')==='SENT','state'=>$result['state']??'UNKNOWN','notice'=>$msg])->header('Cache-Control','no-store');
  return redirect('/admin/cs?'.http_build_query(['thread'=>$d['thread'],'filter'=>$d['filter']??'all']))->with('notice',$msg);
 }
}
