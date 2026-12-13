<?php
declare(strict_types=1);
namespace App\Support\Business;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
final class Branding{
 public const FIELDS=['bot_name'=>64,'description'=>512,'short_description'=>120,'business_name'=>160,'welcome'=>1000];
 public static function ready():bool{return DB::getSchemaBuilder()->hasTable('bp_bot_branding');}
 public static function image(string $raw):string{
  abort_unless(strlen($raw)>0&&strlen($raw)<=2097152,422,'Foto maksimal 2 MB.');
  $info=@getimagesizefromstring($raw);abort_unless(is_array($info)&&in_array($info[2],[IMAGETYPE_JPEG,IMAGETYPE_PNG],true)&&$info[0]>=64&&$info[1]>=64&&$info[0]<=2048&&$info[1]<=2048,422,'JPG/PNG 64–2048 piksel.');
  $img=@imagecreatefromstring($raw);abort_unless($img!==false,422);
  $out=imagecreatetruecolor(512,512);$white=imagecolorallocate($out,255,255,255);imagefill($out,0,0,$white);
  $side=min($info[0],$info[1]);imagecopyresampled($out,$img,0,0,(int)(($info[0]-$side)/2),(int)(($info[1]-$side)/2),512,512,$side,$side);
  ob_start();imagejpeg($out,null,85);$jpg=ob_get_clean();imagedestroy($out);imagedestroy($img);
  abort_unless(is_string($jpg)&&strlen($jpg)<=262144,422);return base64_encode($jpg);
 }
 private static function scope(string $biz,string $bot,?int $actor):array{
  abort_unless(self::ready()&&RuntimeGuard::check('bp_web'),503);
  $b=DB::table('bp_business')->where(['id'=>$biz,'status'=>'DRAFT'])->lockForUpdate()->first();
  $t=DB::table('bp_bot')->where(['business_id'=>$biz,'id'=>$bot,'status'=>'VERIFIED','connection_state'=>'CONNECTED'])->lockForUpdate()->first();
  abort_unless($b&&$t&&BotConnection::approved((string)$t->telegram_bot_id),409,'Bot belum terverifikasi atau tidak diizinkan.');
  if($actor!==null){$o=DB::table('bp_owner')->where(['business_id'=>$biz,'telegram_user_id'=>$actor])->lockForUpdate()->first();abort_unless(BotMenu::role($t,$b,$o,$actor)==='OWNER',403);}
  return [$b,$t];
 }
 public static function current(string $biz,string $bot):array{
  if(!self::ready())return [];
  $raw=DB::table('bp_bot_branding')->where(['business_id'=>$biz,'bot_id'=>$bot])->value('confirmed');
  return $raw?json_decode($raw,true,512,JSON_THROW_ON_ERROR):[];
 }
 private static function audit(string $biz,string $bot,string $action,?int $actor):void{DB::table('bp_audit')->insert(['business_id'=>$biz,'actor_telegram_id'=>$actor,'action'=>$action,'details'=>json_encode(['bot_id'=>$bot,'source'=>$actor===null?'SUPERADMIN':'OWNER'],JSON_THROW_ON_ERROR)]);}
 private static function actor(?int $uid):string{return $uid===null?'SUPERADMIN':'OWNER:'.$uid;}
 private static function checkEvent(?object $r,?int $update):void{
  abort_if($update!==null&&$r&&$r->last_update_id!==null&&$update<=(int)$r->last_update_id&&\Carbon\CarbonImmutable::parse($r->last_event_at,'UTC')->gt(now('UTC')->subDays(7)),409,'Update sudah diproses.');
 }
 private static function event(?int $update):array{return $update===null?[]:['last_update_id'=>$update,'last_event_at'=>now('UTC')];}
 public static function draft(string $biz,string $bot,?int $actor,array $changes,?string $photo=null,?int $update=null):array{
  return DB::transaction(function()use($biz,$bot,$actor,$changes,$photo,$update){
   [$b,$t]=self::scope($biz,$bot,$actor);$key=['business_id'=>$biz,'bot_id'=>$bot];$r=DB::table('bp_bot_branding')->where($key)->lockForUpdate()->first();self::checkEvent($r,$update);
   $base=['bot_name'=>mb_substr($b->name,0,64),'description'=>'','short_description'=>'','business_name'=>$b->name,'welcome'=>'Selamat datang! Materi Pebisnis Digital 365 episode.','photo'=>null];
   if($r&&$r->confirmed)$base=array_replace($base,json_decode($r->confirmed,true,512,JSON_THROW_ON_ERROR));
   if($r&&$r->draft&&$r->draft_actor===self::actor($actor)&&\Carbon\CarbonImmutable::parse($r->expires_at,'UTC')->isFuture())$base=array_replace($base,json_decode($r->draft,true,512,JSON_THROW_ON_ERROR));
   $rules=[];foreach(self::FIELDS as $k=>$max)$rules[$k]=in_array($k,['bot_name','business_name','welcome'],true)?"sometimes|required|string|max:$max":"sometimes|nullable|string|max:$max";
   $d=Validator::make($changes,$rules)->validate();foreach($d as $k=>$v){$v=trim((string)$v);abort_if(preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u',$v),422);if(in_array($k,['bot_name','business_name','welcome'],true))abort_if($v==='',422);$base[$k]=$v;}
   abort_unless(count($d)>0||$photo!==null,422);
   if($photo!==null){$raw=base64_decode($photo,true);abort_unless(is_string($raw),422);$base['photo']=self::image($raw);}
   $nonce=bin2hex(random_bytes(16));DB::table('bp_bot_branding')->updateOrInsert($key,['draft'=>json_encode($base,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),'draft_actor'=>self::actor($actor),'nonce_hash'=>hash('sha256',$nonce),'expires_at'=>now('UTC')->addMinutes(10),'updated_at'=>now('UTC')]+self::event($update));
   self::audit($biz,$bot,'BRANDING_DRAFTED',$actor);return ['nonce'=>$nonce,'profile'=>$base];
  });
 }
 public static function confirm(string $biz,string $bot,?int $actor,string $nonce,?int $update=null):array{
  return DB::transaction(function()use($biz,$bot,$actor,$nonce,$update){
   self::scope($biz,$bot,$actor);$key=['business_id'=>$biz,'bot_id'=>$bot];$r=DB::table('bp_bot_branding')->where($key)->lockForUpdate()->first();self::checkEvent($r,$update);
   abort_unless($r&&$r->draft&&$r->draft_actor===self::actor($actor)&&preg_match('/^[a-f0-9]{32}$/D',$nonce)&&hash_equals((string)$r->nonce_hash,hash('sha256',$nonce))&&\Carbon\CarbonImmutable::parse($r->expires_at,'UTC')->isFuture(),409,'Draft kedaluwarsa atau bukan milik Anda.');
   $profile=json_decode($r->draft,true,512,JSON_THROW_ON_ERROR);
   DB::table('bp_bot_branding')->where($key)->update(['confirmed'=>$r->draft,'draft'=>null,'draft_actor'=>null,'nonce_hash'=>null,'expires_at'=>null,'revision'=>(int)$r->revision+1,'updated_at'=>now('UTC')]+self::event($update));
   self::audit($biz,$bot,'BRANDING_CONFIRMED_LOCAL',$actor);return $profile;
  });
 }
 public static function page(string $biz,string $bot):array{
  return DB::transaction(function()use($biz,$bot){
   [$b,$t]=self::scope($biz,$bot,null);$r=DB::table('bp_bot_branding')->where(['business_id'=>$biz,'bot_id'=>$bot])->first();
   return ['business'=>$b,'bot'=>$t,'profile'=>self::current($biz,$bot),'revision'=>(int)($r->revision??0)];
  });
 }
 public static function previewText(array $p):string{return "Nama bot: ".$p['bot_name']."\nNama bisnis: ".$p['business_name']."\nDeskripsi: ".$p['description']."\nDeskripsi singkat: ".$p['short_description']."\nSambutan: ".$p['welcome']."\nFoto: ".(!empty($p['photo'])?'Tersimpan JPG 512×512':'Belum diisi');}
 public static function receive(string $bot,string $secret,array $u):bool{
  $m=$u['message']??null;$cb=$u['callback_query']??null;$raw=$m['text']??$m['caption']??null;$data=$cb['data']??null;
  $isCommand=is_string($raw)&&preg_match('/^\/branding(?: |$)/D',$raw);$isCallback=is_string($data)&&str_starts_with($data,'bp:b:');
  if(!$isCommand&&!$isCallback)return false;
  if(!MenuPreview::enabled()||!self::ready())return true;
  $update=$u['update_id']??null;$msg=$isCallback?($cb['message']??null):$m;$from=$isCallback?($cb['from']??null):($m['from']??null);$actor=$from['id']??null;
  if(!is_int($update)||$update<0||!is_int($actor)||$actor<=0||($from['is_bot']??null)!==false||($msg['chat']['type']??null)!=='private'||($msg['chat']['id']??null)!==$actor)return true;
  $t=DB::table('bp_bot')->where('id',$bot)->first();if(!$t||!BotConnectionPolicy::secretMatches($t->webhook_secret_hash,$secret))return true;
  if($isCallback&&(($msg['from']['id']??null)!==(int)$t->telegram_bot_id||($msg['from']['is_bot']??null)!==true))return true;
  try{DB::transaction(function()use($t,$actor,$update,$isCallback,$data,$raw,$m){
   $biz=$t->business_id;$bot=$t->id;[, $locked]=self::scope($biz,$bot,$actor);$key=['business_id'=>$biz,'bot_id'=>$bot,'mode'=>'OWNER'];$prev=DB::table('bp_menu_preview')->where($key)->lockForUpdate()->first();
   if($prev&&(int)$prev->update_id>=$update&&\Carbon\CarbonImmutable::parse($prev->updated_at,'UTC')->gt(now('UTC')->subDays(7)))return;
   $kb=BotMenu::keyboard('OWNER','settings');
   if($isCallback){
    if(!preg_match('/^bp:b:([a-f0-9]{32})$/D',$data,$match))return;
    $p=self::confirm($biz,$bot,$actor,$match[1],$update);$text="Branding lokal disimpan. Telegram belum diubah.\n".self::previewText($p);
   }else{
    $map=['nama'=>'bot_name','deskripsi'=>'description','singkat'=>'short_description','bisnis'=>'business_name','sambutan'=>'welcome'];$photo=null;$changes=[];
    if($raw==='/branding foto'){
     $photos=$m['photo']??null;abort_unless(is_array($photos)&&count($photos)>0,422);$p=end($photos);abort_unless(is_array($p)&&is_string($p['file_id']??null),422);
     $photo=BrandingApi::photo($locked,$p['file_id']);
    }elseif(preg_match('/^\/branding (nama|deskripsi|singkat|bisnis|sambutan) ([\s\S]{1,4096})$/D',$raw,$match))$changes[$map[$match[1]]]=$match[2];
    else{$text='Format: /branding nama Nama Bot, /branding deskripsi Teks, /branding singkat Teks, /branding bisnis Nama, /branding sambutan Teks. Kirim foto dengan caption /branding foto.';}
    if($changes||$photo!==null){$d=self::draft($biz,$bot,$actor,$changes,$photo,$update);$text="Preview branding (belum diterapkan ke Telegram)\n".self::previewText($d['profile']);array_unshift($kb['inline_keyboard'],[['text'=>'Konfirmasi Branding Lokal','callback_data'=>'bp:b:'.$d['nonce']]]);}
   }
   DB::table('bp_menu_preview')->updateOrInsert($key,['actor_telegram_id'=>$actor,'update_id'=>$update,'menu'=>'settings','payload'=>json_encode(['text'=>"PREVIEW — PENGIRIMAN OFF\n".$text,'reply_markup'=>$kb],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),'updated_at'=>now('UTC')]);
  });}catch(\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface|\Illuminate\Validation\ValidationException $e){/* denied/invalid updates cannot mutate or send */}
  return true;
 }
}
