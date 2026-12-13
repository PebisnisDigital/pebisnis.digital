<?php
declare(strict_types=1);
namespace App\Support\Business;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
final class PricePreview{
 public static function process(string $botId,string $secret,array $u):bool{
  if(!MenuPreview::enabled()||config('business.price_preview')!==true)return false;
  $m=$u['message']??null;$cb=$u['callback_query']??null;$cmd=null;$confirm=null;
  if(is_array($cb)){
   $m=$cb['message']??null;$actor=$cb['from']??null;$data=$cb['data']??null;
   if(!is_string($data)||!preg_match('/^bp:p:([a-f0-9]{32})$/D',$data,$match))return false;
   $confirm=$match[1];
  }else{
   if(!is_array($m)||!is_string($m['text']??null)||!str_starts_with($m['text'],'/harga '))return false;
   $actor=$m['from']??null;$cmd=PricePolicy::parse($m['text']);
  }
  if(!is_array($m))return true;
  $chat=$m['chat']??null;$update=$u['update_id']??null;
  if(!is_array($actor)||!is_array($chat)||($actor['is_bot']??null)!==false||!is_int($actor['id']??null)||$actor['id']<=0||($chat['type']??null)!=='private'||($chat['id']??null)!==$actor['id']||!is_int($update)||$update<0)return true;
  DB::transaction(function()use($botId,$secret,$actor,$update,$cmd,$confirm,$m){
   $initial=DB::table('bp_bot')->where('id',$botId)->first(['business_id']);if(!$initial)return;
   $business=DB::table('bp_business')->where('id',$initial->business_id)->lockForUpdate()->first();
   $bot=DB::table('bp_bot')->where(['id'=>$botId,'business_id'=>$initial->business_id])->lockForUpdate()->first();
   if(!$business||$business->status!=='DRAFT'||!$bot||!BotConnection::approved((string)$bot->telegram_bot_id)||!BotConnectionPolicy::secretMatches($bot->webhook_secret_hash,$secret))return;
   $uid=$actor['id'];$owner=DB::table('bp_owner')->where(['business_id'=>$business->id,'telegram_user_id'=>$uid])->lockForUpdate()->first();
   if(BotMenu::role($bot,$business,$owner,$uid)!=='OWNER')return;
   if($confirm!==null&&(($m['from']['id']??null)!==(int)$bot->telegram_bot_id||($m['from']['is_bot']??null)!==true))return;
   $event=['business_id'=>$business->id,'bot_id'=>$botId,'update_id'=>$update];
   if(DB::table('bp_price_update')->where($event)->exists())return;
   DB::table('bp_price_update')->insert($event);
   $key=['business_id'=>$business->id,'bot_id'=>$botId,'telegram_user_id'=>$uid];
   $now=now('UTC');$text='Format: /harga IDR 150000 75000 7 atau /harga XTR 100. Tanpa promo: cukup nominal normal.';
   $keyboard=BotMenu::keyboard('OWNER','price');
   if($cmd!==null){
    $license=DB::table('bp_license as l')->join('bp_catalog as c','c.id','=','l.catalog_id')->where(['l.business_id'=>$business->id,'l.status'=>'DRAFT','c.id'=>SingleProduct::ID])->first(['l.catalog_id']);
    if(!$license){self::save($key,$update,'Katalog atau lisensi draft belum tersedia.',$keyboard);return;}
    $offer=DB::table('bp_offer')->where(['business_id'=>$business->id,'catalog_id'=>$license->catalog_id,'currency'=>$cmd['currency']])->first();
    if(!$offer){$id=(string)Str::uuid();DB::table('bp_offer')->insert(['business_id'=>$business->id,'id'=>$id,'catalog_id'=>$license->catalog_id,'currency'=>$cmd['currency'],'status'=>'DRAFT']);$offer=(object)['id'=>$id,'status'=>'DRAFT'];}
    if($offer->status!=='DRAFT')return;
    $rev=(int)(DB::table('bp_price_current')->where(['business_id'=>$business->id,'offer_id'=>$offer->id])->value('revision')??0);
    $nonce=bin2hex(random_bytes(16));
    DB::table('bp_price_draft')->updateOrInsert($key,['offer_id'=>$offer->id,'base_revision'=>$rev,'normal_amount'=>$cmd['normal'],'promo_amount'=>$cmd['promo'],'promo_days'=>$cmd['days'],'nonce_hash'=>hash('sha256',$nonce),'expires_at'=>$now->copy()->addMinutes(10),'used_at'=>null]);
    $text="Konfirmasi harga draft\n".$cmd['currency'].' '.$cmd['normal'].($cmd['promo']!==null?"\nPromo: ".$cmd['currency'].' '.$cmd['promo'].' selama '.$cmd['days'].' hari':"\nTanpa promo")."\nKonfirmasi berlaku 10 menit.";
    $keyboard=['inline_keyboard'=>[[['text'=>'Simpan Harga','callback_data'=>'bp:p:'.$nonce]],[['text'=>'Kembali','callback_data'=>'bp:o:home']]]];
   }elseif($confirm!==null){
    $d=DB::table('bp_price_draft')->where($key)->lockForUpdate()->first();
    $text='Konfirmasi tidak berlaku. Buat draft harga baru.';
    if($d){
     $offer=DB::table('bp_offer')->where(['business_id'=>$business->id,'id'=>$d->offer_id,'status'=>'DRAFT'])->lockForUpdate()->first();
     $scope=['business_id'=>$business->id,'offer_id'=>$d->offer_id];$current=DB::table('bp_price_current')->where($scope)->lockForUpdate()->first();$rev=(int)($current->revision??0);
     if($offer&&SingleProduct::matches($offer->catalog_id)&&PricePolicy::confirmable($d,$business->id,$botId,$uid,$confirm,$rev,new \DateTimeImmutable('now',new \DateTimeZone('UTC')))){
      $license=DB::table('bp_license')->where(['business_id'=>$business->id,'catalog_id'=>$offer->catalog_id,'status'=>'DRAFT'])->first();
      if(!$license)return;
      $new=$rev+1;$promo=$d->promo_amount!==null;
      DB::table('bp_price')->insert($scope+['revision'=>$new,'normal_amount'=>$d->normal_amount,'promo_amount'=>$d->promo_amount,'promo_start'=>$promo?$now:null,'promo_end'=>$promo?$now->copy()->addDays((int)$d->promo_days):null,'changed_by'=>$uid]);
      DB::table('bp_price_current')->updateOrInsert($scope,['revision'=>$new]);
      DB::table('bp_price_draft')->where($key)->update(['used_at'=>$now]);
      DB::table('bp_audit')->insert(['business_id'=>$business->id,'actor_telegram_id'=>$uid,'action'=>'DRAFT_PRICE_CONFIRMED','details'=>json_encode(['offer_id'=>$d->offer_id,'revision'=>$new],JSON_THROW_ON_ERROR)]);
      $text='Harga draft tersimpan. Revisi '.$new.'. Penjualan tetap OFF. Promo uji dimulai saat konfirmasi; jadwalkan ulang saat aktivasi.';
     }
    }
   }
   self::save($key,$update,$text,$keyboard);
  });
  return true;
 }
 private static function save(array $key,int $update,string $text,array $keyboard):void{
  DB::table('bp_menu_preview')->updateOrInsert(['business_id'=>$key['business_id'],'bot_id'=>$key['bot_id'],'mode'=>'OWNER'],['actor_telegram_id'=>$key['telegram_user_id'],'update_id'=>$update,'menu'=>'price','payload'=>json_encode(['text'=>"PREVIEW — PENGIRIMAN OFF\n".$text,'reply_markup'=>$keyboard],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),'updated_at'=>now('UTC')]);
 }
}
