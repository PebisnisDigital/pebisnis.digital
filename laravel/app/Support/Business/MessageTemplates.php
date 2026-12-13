<?php
declare(strict_types=1);
namespace App\Support\Business;
use Illuminate\Support\Facades\DB;
final class MessageTemplates{
 public const VERSION=1;
 public const LABELS=['welcome'=>'Sambutan','intro'=>'Pengantar materi','offer'=>'Penawaran','payment'=>'Instruksi pembayaran','followup'=>'Follow up','paid'=>'Konfirmasi lunas','magic'=>'Magic Link','thanks'=>'Terima kasih'];
 public const DEFAULTS=[
 'welcome'=>'Selamat datang di {{nama_bisnis}}! Mari belajar bisnis digital melalui {{produk}}.',
 'intro'=>'Materi hari ini: EPS {{episode}} — {{judul}}. Selamat belajar!',
 'offer'=>'Ingin belajar lebih lengkap? {{produk}} tersedia dengan harga {{harga}}. Hubungi admin untuk informasi.',
 'payment'=>'Invoice {{invoice}} sebesar {{nominal}}. Ikuti instruksi di halaman checkout {{link_checkout}}.',
 'followup'=>'Invoice {{invoice}} masih menunggu pembayaran. Jika masih berminat, cek {{link_checkout}}. Abaikan jika sudah selesai.',
 'paid'=>'Pembayaran invoice {{invoice}} sebesar {{nominal}} sudah terverifikasi.',
 'magic'=>'Akses pribadi {{produk}}: {{magic_link}}. Link berlaku {{masa_link}} dan sekali pakai. Jangan bagikan.',
 'thanks'=>'Terima kasih telah belajar bersama {{nama_bisnis}}. Semoga materinya bermanfaat!'];
 public const VARS=[
 'welcome'=>['nama_bisnis','produk'],'intro'=>['nama_bisnis','produk','episode','judul'],'offer'=>['nama_bisnis','produk','harga'],
 'payment'=>['nama_bisnis','produk','invoice','nominal','link_checkout'],'followup'=>['nama_bisnis','produk','invoice','nominal','link_checkout'],
 'paid'=>['nama_bisnis','produk','invoice','nominal'],'magic'=>['nama_bisnis','produk','magic_link','masa_link'],'thanks'=>['nama_bisnis','produk']];
 public static function ready():bool{return DB::getSchemaBuilder()->hasTable('bp_message_template_revision')&&DB::getSchemaBuilder()->hasTable('bp_message_template_draft');}
 private static function guard():void{abort_unless(self::ready()&&RuntimeGuard::check('bp_web'),503);}
 private static function key(string $key):void{abort_unless(isset(self::DEFAULTS[$key]),422,'Jenis redaksi tidak tersedia.');}
 private static function actor(?int $uid):string{return $uid===null?'SUPERADMIN':'OWNER:'.$uid;}
 private static function audit(string $biz,?int $uid,string $action,string $key,int $revision):void{DB::table('bp_audit')->insert(['business_id'=>$biz,'actor_telegram_id'=>$uid,'action'=>$action,'details'=>json_encode(['template'=>$key,'revision'=>$revision,'source'=>self::actor($uid)],JSON_THROW_ON_ERROR)]);}
 public static function validate(string $key,string $body):string{
  self::key($key);$body=trim($body);
  abort_unless(mb_check_encoding($body,'UTF-8')&&mb_strlen($body)>=1&&mb_strlen($body)<=1000&&!preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u',$body),422,'Redaksi 1–1000 karakter.');
  preg_match_all('/\{\{([a-z_]+)\}\}/',$body,$m);
  abort_unless(!array_diff($m[1],self::VARS[$key])&&!preg_match('/[{}]/',preg_replace('/\{\{[a-z_]+\}\}/','',$body)),422,'Variabel tidak diizinkan atau format salah.');
  $required=match($key){'magic'=>['magic_link'],'payment'=>['invoice','nominal','link_checkout'],'intro'=>['episode','judul'],default=>[]};
  abort_unless(!array_diff($required,$m[1]),422,'Variabel wajib: '.implode(', ',$required));
  // Links are supplied by trusted context, never hardcoded into editable messages.
  abort_if(preg_match('~(?:https?://|tg://|www\.|t\.me/|mailto:)~iu',$body),422,'Gunakan variabel link yang disediakan.');
  return $body;
 }
 public static function render(string $key,string $body,array $values):string{
  $body=self::validate($key,$body);
  $out=preg_replace_callback('/\{\{([a-z_]+)\}\}/',function($m)use($values){
   abort_unless(isset($values[$m[1]])&&is_string($values[$m[1]])&&mb_strlen($values[$m[1]])<=1000,422,'Variabel belum tersedia: '.$m[1]);return $values[$m[1]];
  },$body);
  abort_unless(is_string($out)&&mb_strlen($out)<=3000,422,'Hasil redaksi terlalu panjang.');return $out;
 }
 public static function current(string $biz,string $key):array{
  self::guard();self::key($key);abort_unless(DB::table('bp_business')->where('id',$biz)->exists(),404);
  $r=DB::table('bp_message_template_revision')->where(['business_id'=>$biz,'template_key'=>$key])->orderByDesc('revision')->first();
  return ['body'=>$r->body??self::DEFAULTS[$key],'revision'=>(int)($r->revision??0),'default'=>$r===null||$r->body===null];
 }
 public static function examples(string $biz):array{
  $b=DB::table('bp_business')->where('id',$biz)->first(['name']);abort_unless($b,404);
  return ['nama_bisnis'=>$b->name,'produk'=>'Pebisnis Digital 365 Episode','episode'=>'001','judul'=>'Contoh judul (simulasi)','harga'=>'Rp150.000 (contoh)','invoice'=>'INVOICE-UJI','nominal'=>'Rp150.000 (contoh)','link_checkout'=>'[LINK CHECKOUT UJI]','magic_link'=>'[MAGIC LINK PRIBADI — UJI]','masa_link'=>'30 menit'];
 }
 public static function draft(string $biz,?string $bot,?int $uid,string $key,?string $body):array{
  self::guard();self::key($key);if($body!==null)$body=self::validate($key,$body);
  return DB::transaction(function()use($biz,$bot,$uid,$key,$body){
   ManualPayment::scope($biz,$bot,$uid);$base=self::current($biz,$key);$nonce=bin2hex(random_bytes(16));$preview=self::render($key,$body??self::DEFAULTS[$key],self::examples($biz));
   DB::table('bp_message_template_draft')->updateOrInsert(['business_id'=>$biz,'template_key'=>$key],['bot_id'=>$bot,'actor'=>self::actor($uid),'body'=>$body,'base_revision'=>$base['revision'],'default_version'=>self::VERSION,'nonce_hash'=>hash('sha256',$nonce),'expires_at'=>now('UTC')->addMinutes(10)]);
   self::audit($biz,$uid,'MESSAGE_TEMPLATE_DRAFTED',$key,$base['revision']);return ['key'=>$key,'nonce'=>$nonce,'preview'=>$preview,'body'=>$body??self::DEFAULTS[$key],'reset'=>$body===null];
  });
 }
 public static function confirm(string $biz,?string $bot,?int $uid,string $key,string $nonce):int{
  self::guard();self::key($key);
  return DB::transaction(function()use($biz,$bot,$uid,$key,$nonce){
   ManualPayment::scope($biz,$bot,$uid);$k=['business_id'=>$biz,'template_key'=>$key];$d=DB::table('bp_message_template_draft')->where($k)->lockForUpdate()->first();
   abort_unless($d&&$d->actor===self::actor($uid)&&$d->bot_id===$bot&&preg_match('/^[a-f0-9]{32}$/D',$nonce)&&hash_equals($d->nonce_hash,hash('sha256',$nonce))&&\Carbon\CarbonImmutable::parse($d->expires_at,'UTC')->isFuture()&&(int)$d->default_version===self::VERSION,409,'Draft tidak berlaku.');
   $base=self::current($biz,$key);abort_unless($base['revision']===(int)$d->base_revision,409,'Revisi berubah.');
   $rev=$base['revision']+1;DB::table('bp_message_template_revision')->insert($k+['revision'=>$rev,'body'=>$d->body,'default_version'=>self::VERSION,'actor'=>self::actor($uid),'created_at'=>now('UTC')]);
   DB::table('bp_message_template_draft')->where($k)->update(['expires_at'=>now('UTC'),'nonce_hash'=>hash('sha256',random_bytes(32))]);
   self::audit($biz,$uid,$d->body===null?'MESSAGE_TEMPLATE_RESET':'MESSAGE_TEMPLATE_CONFIRMED',$key,$rev);return $rev;
  });
 }
 public static function history(string $biz,string $key):object{self::guard();self::key($key);return DB::table('bp_message_template_revision')->where(['business_id'=>$biz,'template_key'=>$key])->orderByDesc('revision')->limit(30)->get();}
 public static function welcome(object $business,object $bot,array $branding):string{
  if(!self::ready())return $branding['welcome']??'Selamat datang! Materi Pebisnis Digital 365 episode.';
  $r=self::current($business->id,'welcome');
  if($r['revision']===0&&!empty($branding['welcome']))return $branding['welcome'];
  return self::render('welcome',$r['body'],['nama_bisnis'=>$branding['business_name']??$business->name,'produk'=>'Pebisnis Digital 365 Episode']);
 }
 public static function receive(string $botId,string $secret,array $u):bool{
  $m=$u['message']??null;$raw=$m['text']??null;$cb=$u['callback_query']??null;$data=$cb['data']??null;
  $isCb=is_string($data)&&str_starts_with($data,'bp:r:');
  if(!$isCb&&(!is_string($raw)||!preg_match('/^\/redaksi(?: |$)/D',$raw)))return false;
  if(!self::ready()||!MenuPreview::enabled())return true;
  $msg=$isCb?($cb['message']??null):$m;$f=$isCb?($cb['from']??null):($m['from']??null);$uid=$f['id']??null;$update=$u['update_id']??null;
  if(!is_int($uid)||$uid<=0||!is_int($update)||$update<0||($f['is_bot']??null)!==false||($msg['chat']['type']??null)!=='private'||($msg['chat']['id']??null)!==$uid)return true;
  try{DB::transaction(function()use($botId,$secret,$uid,$update,$isCb,$msg,$data,$raw){
   $initial=DB::table('bp_bot')->where('id',$botId)->first(['business_id']);if(!$initial)return;
   $b=ManualPayment::scope($initial->business_id,$botId,$uid);$bot=DB::table('bp_bot')->where(['id'=>$botId,'business_id'=>$b->id])->first();
   if(!BotConnectionPolicy::secretMatches($bot->webhook_secret_hash,$secret))return;
   if($isCb&&(($msg['from']['id']??null)!==(int)$bot->telegram_bot_id||($msg['from']['is_bot']??null)!==true))return;
   $k=['business_id'=>$b->id,'bot_id'=>$botId,'mode'=>'OWNER'];$prev=DB::table('bp_menu_preview')->where($k)->lockForUpdate()->first();
   if($prev&&(int)$prev->update_id>=$update&&\Carbon\CarbonImmutable::parse($prev->updated_at,'UTC')->gt(now('UTC')->subDays(7)))return;
   $kb=BotMenu::keyboard('OWNER','redaksi');$text="Redaksi: ".implode(', ',array_keys(self::LABELS))."\n/redaksi lihat KEY\n/redaksi edit KEY TEKS\n/redaksi reset KEY\n/redaksi riwayat KEY";
   if($isCb){
    if(!preg_match('/^bp:r:([a-z]+):([a-f0-9]{32})$/D',$data,$p))return;
    $rev=self::confirm($b->id,$botId,$uid,$p[1],$p[2]);$text='Redaksi tersimpan. Revisi '.$rev.'. Pengiriman OFF.';
   }elseif(preg_match('/^\/redaksi (edit|reset|lihat|riwayat) ([a-z]+)(?: ([\s\S]+))?$/D',$raw,$p)){
    self::key($p[2]);$key=$p[2];
    if($p[1]==='lihat'){$c=self::current($b->id,$key);$text=self::LABELS[$key].' · revisi '.$c['revision']."\n".$c['body']."\nVariabel: ".implode(', ',self::VARS[$key]);}
    elseif($p[1]==='riwayat'){$text='Riwayat '.$key."\n".self::history($b->id,$key)->take(10)->map(fn($r)=>'#'.$r->revision.' · '.$r->actor.' · '.$r->created_at.' UTC')->implode("\n");}
    else{
     if($p[1]==='edit'&&!isset($p[3]))return;
     $d=self::draft($b->id,$botId,$uid,$key,$p[1]==='reset'?null:$p[3]);$text="Preview contoh — bukan pesan terkirim\n".$d['preview'];
     array_unshift($kb['inline_keyboard'],[['text'=>'Konfirmasi Redaksi','callback_data'=>'bp:r:'.$key.':'.$d['nonce']]]);
    }
   }
   DB::table('bp_menu_preview')->updateOrInsert($k,['actor_telegram_id'=>$uid,'update_id'=>$update,'menu'=>'redaksi','payload'=>json_encode(['text'=>"PREVIEW — PENGIRIMAN OFF\n".$text,'reply_markup'=>$kb],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),'updated_at'=>now('UTC')]);
  });}catch(\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e){}
  return true;
 }
}
