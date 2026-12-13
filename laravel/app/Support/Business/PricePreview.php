<?php
declare(strict_types=1);
namespace App\Support\Business;
use Illuminate\Support\Facades\DB;
final class PricePreview{
 public static function process(string $botId,string $secret,array $u):bool{
  $cb=$u['callback_query']??null;$m=$u['message']??null;$data=$cb['data']??null;$raw=$m['text']??null;
  $isCb=is_string($data)&&str_starts_with($data,'bp:p:');$isCmd=is_string($raw)&&preg_match('/^\/harga(?: |$)/D',$raw);
  if(!$isCb&&!$isCmd)return false;
  if(!MenuPreview::enabled()||!PriceSchedule::ready()||config('business.price_preview')!==true)return true;
  $msg=$isCb?($cb['message']??null):$m;$f=$isCb?($cb['from']??null):($m['from']??null);$uid=$f['id']??null;$update=$u['update_id']??null;
  if(!is_int($uid)||$uid<=0||!is_int($update)||$update<0||($f['is_bot']??null)!==false||($msg['chat']['type']??null)!=='private'||($msg['chat']['id']??null)!==$uid)return true;
  try{DB::transaction(function()use($botId,$secret,$uid,$update,$msg,$isCb,$data,$raw){
   $initial=DB::table('bp_bot')->where('id',$botId)->first(['business_id']);if(!$initial)return;
   $b=DB::table('bp_business')->where('id',$initial->business_id)->lockForUpdate()->first();$bot=DB::table('bp_bot')->where(['id'=>$botId,'business_id'=>$initial->business_id])->lockForUpdate()->first();
   if(!$b||$b->status!=='DRAFT'||!$bot||!BotConnection::approved((string)$bot->telegram_bot_id)||!BotConnectionPolicy::secretMatches($bot->webhook_secret_hash,$secret))return;
   $owner=DB::table('bp_owner')->where(['business_id'=>$b->id,'telegram_user_id'=>$uid])->lockForUpdate()->first();if(BotMenu::role($bot,$b,$owner,$uid)!=='OWNER')return;
   if($isCb&&(($msg['from']['id']??null)!==(int)$bot->telegram_bot_id||($msg['from']['is_bot']??null)!==true))return;
   $event=['business_id'=>$b->id,'bot_id'=>$botId,'update_id'=>$update];if(DB::table('bp_price_update')->where($event)->exists())return;
   $key=['business_id'=>$b->id,'bot_id'=>$botId,'mode'=>'OWNER'];$prev=DB::table('bp_menu_preview')->where($key)->first();
   if($prev&&(int)$prev->update_id>=$update&&\Carbon\CarbonImmutable::parse($prev->updated_at,'UTC')->gt(now('UTC')->subDays(7)))return;
   DB::table('bp_price_update')->insert($event);$kb=BotMenu::keyboard('OWNER','price');
   if($isCb){
    if(!preg_match('/^bp:p:(IDR|XTR):([a-f0-9]{32})$/D',$data,$match))return;
    $rev=PriceSchedule::confirm($b->id,$botId,$uid,$match[1],$match[2]);$text='Harga draft tersimpan. Revisi '.$rev.'. Penjualan tetap OFF.';
   }else{
    $d=null;$old=PricePolicy::parse($raw);
    if($old)$d=['currency'=>$old['currency'],'normal'=>$old['normal'],'promo'=>$old['promo'],'days'=>$old['days']];
    elseif(preg_match('/^\/harga (IDR|XTR) ([1-9][0-9]{0,8}) ([1-9][0-9]{0,8}) (\d{4}-\d{2}-\d{2} \d{2}:\d{2}) (\d{4}-\d{2}-\d{2} \d{2}:\d{2})$/D',$raw,$m))$d=['currency'=>$m[1],'normal'=>$m[2],'promo'=>$m[3],'start'=>$m[4],'end'=>$m[5]];
    if(!$d)$text='Format: /harga IDR 150000 atau /harga IDR 150000 75000 7 atau jadwal YYYY-MM-DD HH:MM untuk mulai dan akhir.';
    else{$p=PriceSchedule::draft($b->id,$botId,$uid,$d);$text="Konfirmasi harga draft\n".$p['currency'].' '.$p['normal']."\nPromo: ".($p['promo']??'Tidak ada')."\nJadwal UTC: ".($p['start']??'—').' – '.($p['end']??'—')."\nKonfirmasi berlaku 10 menit.";array_unshift($kb['inline_keyboard'],[['text'=>'Konfirmasi Harga','callback_data'=>'bp:p:'.$p['currency'].':'.$p['nonce']]]);}
   }
   DB::table('bp_menu_preview')->updateOrInsert($key,['actor_telegram_id'=>$uid,'update_id'=>$update,'menu'=>'price','payload'=>json_encode(['text'=>"PREVIEW — PENGIRIMAN OFF\n".$text,'reply_markup'=>$kb],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),'updated_at'=>now('UTC')]);
  });}catch(\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface|\Illuminate\Validation\ValidationException $e){}
  return true;
 }
}
