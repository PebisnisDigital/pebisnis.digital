<?php
declare(strict_types=1);
namespace App\Support\Business;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
final class BuatQrisPreview{
 public static function process(string $botId,string $secret,array $u):bool{
  $m=$u['message']??null;$raw=$m['text']??null;
  if(!is_string($raw)||!preg_match('/^\/qris(?: |$)/D',$raw))return false;
  if(!MenuPreview::enabled()||!BuatQrisSandbox::ready())return true;
  $f=$m['from']??null;$uid=$f['id']??null;$update=$u['update_id']??null;
  if(!is_int($uid)||$uid<=0||!is_int($update)||$update<0||($f['is_bot']??null)!==false||($m['chat']['type']??null)!=='private'||($m['chat']['id']??null)!==$uid)return true;
  try{DB::transaction(function()use($botId,$secret,$uid,$update,$raw){
   $initial=DB::table('bp_bot')->where('id',$botId)->first(['business_id']);if(!$initial)return;
   $b=ManualPayment::scope($initial->business_id,$botId,$uid);$bot=DB::table('bp_bot')->where(['id'=>$botId,'business_id'=>$b->id])->lockForUpdate()->first();
   if(!BotConnectionPolicy::secretMatches($bot->webhook_secret_hash,$secret))return;
   $key=['business_id'=>$b->id,'bot_id'=>$botId,'mode'=>'OWNER'];$prev=DB::table('bp_menu_preview')->where($key)->lockForUpdate()->first();
   if($prev&&(int)$prev->update_id>=$update&&\Carbon\CarbonImmutable::parse($prev->updated_at,'UTC')->gt(now('UTC')->subDays(7)))return;
   $text="QRIS lokal uji. /qris buat untuk invoice uji, /qris status untuk daftar. Tidak ada pembayaran sungguhan.";
   if($raw==='/qris buat'){
    // Deterministic UUID derived from bot and update for request idempotency.
    $h=hash('sha256','qris:'.$botId.':'.$update);$request=substr($h,0,8).'-'.substr($h,8,4).'-4'.substr($h,13,3).'-a'.substr($h,17,3).'-'.substr($h,20,12);
    $p=BuatQrisSandbox::issue($b->id,$request,$botId,$uid);
    $text=$p['token']?'Link checkout QRIS simulasi: '.BuatQrisSandbox::link($p['id'],$p['token']):'Invoice sudah dibuat.';
   }elseif($raw==='/qris status'){
    $rows=BuatQrisSandbox::rows($b->id)->take(10);$text="10 invoice QRIS uji terakhir:\n".($rows->isEmpty()?'Belum ada invoice.':$rows->map(fn($r)=>$r->id.' · Rp'.number_format($r->total_amount,0,',','.').' · '.BuatQrisSandbox::status($r))->implode("\n"));
   }
   DB::table('bp_menu_preview')->updateOrInsert($key,['actor_telegram_id'=>$uid,'update_id'=>$update,'menu'=>'bank','payload'=>json_encode(['text'=>"PREVIEW — PENGIRIMAN OFF\n".$text,'reply_markup'=>BotMenu::keyboard('OWNER','bank')],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),'updated_at'=>now('UTC')]);
  });}catch(\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface|\Illuminate\Validation\ValidationException $e){}
  return true;
 }
}
