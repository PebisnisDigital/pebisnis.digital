<?php
declare(strict_types=1);
namespace App\Support\Business;
use Illuminate\Support\Facades\DB;
final class ManualPaymentPreview{
 public static function process(string $botId,string $secret,array $u):bool{
  $cb=$u['callback_query']??null;$m=$u['message']??null;$data=$cb['data']??null;$raw=$m['text']??null;
  $isCb=is_string($data)&&str_starts_with($data,'bp:bank:');$isCmd=is_string($raw)&&preg_match('/^\/(?:rekening|invoice|review)(?: |$)/D',$raw);
  if(!$isCb&&!$isCmd)return false;
  if(!MenuPreview::enabled()||!ManualPayment::ready())return true;
  $msg=$isCb?($cb['message']??null):$m;$f=$isCb?($cb['from']??null):($m['from']??null);$uid=$f['id']??null;$update=$u['update_id']??null;
  if(!is_int($uid)||$uid<=0||!is_int($update)||$update<0||($f['is_bot']??null)!==false||($msg['chat']['type']??null)!=='private'||($msg['chat']['id']??null)!==$uid)return true;
  try{DB::transaction(function()use($botId,$secret,$uid,$update,$msg,$isCb,$data,$raw){
   $initial=DB::table('bp_bot')->where('id',$botId)->first(['business_id']);if(!$initial)return;
   $b=ManualPayment::scope($initial->business_id,$botId,$uid);$bot=DB::table('bp_bot')->where(['id'=>$botId,'business_id'=>$b->id])->lockForUpdate()->first();
   if(!BotConnectionPolicy::secretMatches($bot->webhook_secret_hash,$secret))return;
   if($isCb&&(($msg['from']['id']??null)!==(int)$bot->telegram_bot_id||($msg['from']['is_bot']??null)!==true))return;
   $key=['business_id'=>$b->id,'bot_id'=>$botId,'mode'=>'OWNER'];$prev=DB::table('bp_menu_preview')->where($key)->lockForUpdate()->first();
   if($prev&&(int)$prev->update_id>=$update&&\Carbon\CarbonImmutable::parse($prev->updated_at,'UTC')->gt(now('UTC')->subDays(7)))return;
   $kb=BotMenu::keyboard('OWNER','bank');$text='Gunakan /rekening BANK|NAMA|NOMOR, /invoice, atau /review ID-INVOICE. Hanya data sintetis.';
   if($isCb){
    if(!preg_match('/^bp:bank:([a-f0-9]{32})$/D',$data,$match))return;
    ManualPayment::bankConfirm($b->id,$botId,$uid,$match[1]);$text='Rekening draft tersimpan. Pembayaran nyata OFF.';
   }elseif(preg_match('/^\/rekening ([^|\r\n]{1,100})\|([^|\r\n]{1,160})\|([0-9]{5,34})$/uD',$raw,$match)){
    $p=ManualPayment::bankDraft($b->id,$botId,$uid,['bank_name'=>$match[1],'bank_holder'=>$match[2],'bank_account'=>$match[3]]);
    $text="Preview rekening draft\n".$p['bank_name'].' · '.$p['bank_holder'].' · '.$p['masked'];array_unshift($kb['inline_keyboard'],[['text'=>'Konfirmasi Rekening','callback_data'=>'bp:bank:'.$p['nonce']]]);
   }elseif($raw==='/invoice'){
    $p=ManualPayment::issue($b->id,$botId,$uid,'tg:'.$botId.':'.$update);
    $text=$p['token']?'Invoice uji dibuat: '.ManualPayment::link($p['id'],$p['token']):'Invoice telah dibuat sebelumnya.';
   }elseif(preg_match('/^\/review ([a-f0-9-]{36})$/D',$raw,$match)&&\Illuminate\Support\Str::isUuid($match[1])){
    $p=ManualPayment::reviewLink($b->id,$botId,$uid,$match[1]);$text='Link review pribadi sekali pakai, 15 menit. Jangan diteruskan: '.ManualPayment::link($match[1],$p,true);
   }
   DB::table('bp_menu_preview')->updateOrInsert($key,['actor_telegram_id'=>$uid,'update_id'=>$update,'menu'=>'bank','payload'=>json_encode(['text'=>"PREVIEW — PENGIRIMAN OFF\n".$text,'reply_markup'=>$kb],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),'updated_at'=>now('UTC')]);
  });}catch(\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface|\Illuminate\Validation\ValidationException $e){}
  return true;
 }
}
