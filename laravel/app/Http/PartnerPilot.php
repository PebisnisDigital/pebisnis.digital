<?php
declare(strict_types=1);
namespace App\Http;
use App\Support\Business\PilotApp;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Crypt,Http};
final class PartnerPilot{
 private const BASE='https://pebisnisdigital.up.railway.app/partner/pilot/webhook/';
 private static function call(string $action,array $p,bool $reply=false):array{return FastWeb::call(['action'=>$reply?'partner_pilot_reply':'partner_pilot','change'=>$action,'payload'=>(object)$p]);}
 public static function status(string $id):array{
  $r=self::call('status',['id'=>$id]);if(($r['ok']??false)&&($r['state']??'')==='PILOT')$r['replies']=self::call('list',['id'=>$id],true)['rows']??[];return $r;
 }
 private static function owner(Request $r):array{
  $b=BotAdmin::currentBusiness($r);abort_unless($b&&$b['id']!==BotAdmin::ORIGINAL&&$b['kind']==='PARTNER'&&$b['state']==='DRAFT'&&$b['admin_enabled'],403);return $b;
 }
 private static function telegram(string $token,string $method,array $body=[]):array{
  try{$r=Http::withOptions(['allow_redirects'=>false,'verify'=>true])->asJson()->acceptJson()->connectTimeout(5)->timeout(10)->post('https://api.telegram.org/bot'.$token.'/'.$method,$body);$j=$r->json();return is_array($j)&&$r->successful()&&($j['ok']??false)===true?['ok'=>true,'result'=>$j['result']??null]:['ok'=>false,'known_failure'=>$r->clientError()];}catch(\Throwable){return ['ok'=>false,'known_failure'=>false];}
 }
 private static function identity(array $b):?array{
  $res=FastWeb::call(['action'=>'partner_pilot_token','id'=>$b['id']]);$v=$res['bot']??null;
  if(!is_array($v)||($v['id']??null)!==$b['id']||!is_string($v['bot_token_enc']??null))return null;
  try{$decoded=json_decode(Crypt::decryptString($v['bot_token_enc']),true,16,JSON_THROW_ON_ERROR);$token=$decoded['token']??null;if(($decoded['id']??null)!==$b['id']||!is_string($token)||!preg_match('/^[1-9][0-9]{5,15}:[A-Za-z0-9_-]{25,100}$/D',$token)||!str_starts_with($token,$v['bot_id'].':'))return null;}catch(\Throwable){return null;}
  $m=self::telegram($token,'getMe')['result']??null;
  if(!is_array($m)||($m['is_bot']??false)!==true||(string)($m['id']??'')!==$v['bot_id']||strtolower((string)($m['username']??''))!==$v['bot_username']||in_array($v['bot_id'],['9215947496','8610341168'],true)||$v['bot_username']==='pebisnis_digital_bot')return null;
  return ['token'=>$token,'bot_id'=>$v['bot_id'],'updated_at'=>$v['updated_at']];
 }
 public function manage(Request $r){
  $b=self::owner($r);$d=$r->validate(['change'=>'required|in:check,start,hold','chat_id'=>'required_if:change,start|nullable|regex:/^[1-9][0-9]{5,15}$/D','confirm'=>'accepted']);$p=['id'=>$b['id']];$back='/admin?menu=bot';
  if($d['change']==='hold'){$ok=self::call('hold',$p);return redirect($back)->with('notice',($ok['ok']??false)?'Pilot ditahan. Webhook tidak dihapus.':'Pilot belum terkonfirmasi ditahan.');}
  $identity=self::identity($b);if(!$identity)return redirect($back)->with('notice','Identitas token tidak terverifikasi. Tidak ada webhook yang diubah.');
  $info=self::telegram($identity['token'],'getWebhookInfo')['result']??null;
  if(!is_array($info)||!is_string($info['url']??null)||!is_int($info['pending_update_count']??null))return redirect($back)->with('notice','Status webhook tidak dapat diverifikasi.');
  if($d['change']==='check')return redirect($back)->with('notice','Identitas Telegram terverifikasi. '.($info['url']===''?'Webhook kosong.':'Webhook sudah terpasang; tidak diubah.').' Update tertunda: '.$info['pending_update_count'].'.');
  if($info['url']!==''||$info['pending_update_count']!==0)return redirect($back)->with('notice','Pilot hanya memakai bot baru dengan webhook kosong dan nol update tertunda. Tidak ada perubahan.');
  $secret=bin2hex(random_bytes(32));$p+=['bot_id'=>$identity['bot_id'],'expected_at'=>$identity['updated_at'],'secret_hash'=>hash('sha256',$secret),'chat_id'=>$d['chat_id']];
  $prepared=self::call('prepare',$p);
  if(!($prepared['ok']??false))return redirect($back)->with('notice','Persiapan pilot ditolak. Muat ulang dan periksa status.');
  $url=self::BASE.$b['id'];
  $set=self::telegram($identity['token'],'setWebhook',['url'=>$url,'secret_token'=>$secret,'allowed_updates'=>['message'],'drop_pending_updates'=>false,'max_connections'=>1]);
  $confirmed=self::telegram($identity['token'],'getWebhookInfo')['result']??null;
  if(($set['ok']??false)&&is_array($confirmed)&&($confirmed['url']??null)===$url&& (self::call('pilot',$p)['ok']??false))return redirect($back)->with('notice','Pilot aktif untuk satu chat penguji. Kirim pesan pribadi ke bot baru, lalu buka CS.');
  self::call('hold',['id'=>$b['id']]);return redirect($back)->with('notice','Aktivasi belum terkonfirmasi; pilot ditahan. Periksa webhook sebelum mengulang. Jangan hapus webhook bot lain.');
 }
 public function ingress(Request $r,string $business){
  PilotApp::guard();$secret=$r->header('X-Telegram-Bot-Api-Secret-Token','');abort_unless(is_string($secret)&&preg_match('/^[a-f0-9]{64}$/D',$secret),403);
  abort_if(strlen($r->getContent())>32768,413);$u=$r->json()->all();$m=$u['message']??null;
  if(!is_array($m)||($m['chat']['type']??'')!=='private'||($m['from']['is_bot']??true)!==false||!is_int($u['update_id']??null)||$u['update_id']<0||!is_int($m['chat']['id']??null)||$m['chat']['id']<=0||($m['from']['id']??null)!==$m['chat']['id']||!is_string($m['text']??null))return response()->json(['ok'=>true]);
  $res=self::call('ingest',['id'=>$business,'secret_hash'=>hash('sha256',$secret),'chat_id'=>(string)$m['chat']['id'],'update_id'=>$u['update_id'],'body'=>mb_substr($m['text'],0,4096)]);
  return response()->json(['ok'=>($res['ok']??false)===true],($res['ok']??false)?200:403);
 }
 public function reply(Request $r){
  $b=self::owner($r);$d=$r->validate(['request_id'=>'required|uuid','body'=>'required|string|max:4096','confirm'=>'accepted']);
  $identity=self::identity($b);if(!$identity)return redirect('/admin?menu=cs')->with('notice','Bot tidak terverifikasi. Tidak ada pesan dikirim.');
  $p=['id'=>$b['id'],'request_id'=>$d['request_id'],'body'=>$d['body']];
  $reserved=self::call('reserve',$p,true);$chat=$reserved['chat_id']??null;
  if(!($reserved['ok']??false)||!is_numeric($chat)||(int)$chat<=0)return redirect('/admin?menu=cs')->with('notice','Balasan uji tidak dapat diantrekan. Periksa status.');
  $sent=self::telegram($identity['token'],'sendMessage',['chat_id'=>(int)$chat,'text'=>$d['body']]);$mid=$sent['result']['message_id']??null;
  $state=($sent['ok']??false)&&is_int($mid)&&$mid>0?'SENT':(($sent['known_failure']??false)?'FAILED':'UNKNOWN');
  $saved=self::call('finish',['id'=>$b['id'],'request_id'=>$d['request_id'],'state'=>$state,'message_id'=>$mid],true);
  return redirect('/admin?menu=cs')->with('notice',($saved['ok']??false)&&$state==='SENT'?'Balasan uji terkirim.':'Balasan belum terkonfirmasi. Jangan kirim ulang tanpa memeriksa Telegram.');
 }
}
