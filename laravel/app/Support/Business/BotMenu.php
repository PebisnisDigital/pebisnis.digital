<?php
declare(strict_types=1);
namespace App\Support\Business;
// Pure menu and input policy. Preview permission is NOT permission to operate a live business.
final class BotMenu{
 public const OWNER=['dashboard'=>'Dashboard','members'=>'Member','sales'=>'Penjualan','reportdaily'=>'Laporan Harian','reportweekly'=>'Laporan Mingguan','reportmonthly'=>'Laporan Bulanan','price'=>'Atur Harga','broadcast'=>'Broadcast','materials'=>'Materi','settings'=>'Pengaturan','license'=>'Lisensi Bisnis'];
 public const CUSTOMER=['daily'=>'Materi Harian','progress'=>'Progres Belajar','access'=>'Akses Pembeli','help'=>'Tanya Admin Pusat'];
 public static function input(array $u,int $botId):?array{
  $id=$u['update_id']??null;if(!is_int($id)||$id<0)return null;
  $cb=$u['callback_query']??null;$m=$u['message']??null;
  if(is_array($cb)){
   $m=$cb['message']??null;$f=$cb['from']??null;$raw=$cb['data']??null;
   if(!is_array($m)||($m['from']['id']??null)!==$botId||($m['from']['is_bot']??null)!==true||!is_string($raw)||!preg_match('/^bp:([oc]):([a-z]{1,16})$/D',$raw,$match))return null;
   $mode=$match[1]==='o'?'OWNER':'CUSTOMER';$menu=$match[2];$allowed=$mode==='OWNER'?self::OWNER:self::CUSTOMER;
   if($menu!=='home'&&!isset($allowed[$menu]))return null;
  }elseif(is_array($m)){
   $f=$m['from']??null;$raw=$m['text']??null;
   if(!is_string($raw)||!in_array($raw,['/start','/menu','/admin'],true))return null;
   $mode=$raw==='/admin'?'OWNER':null;$menu='home';
  }else return null;
  $chat=$m['chat']??null;
  if(!is_array($chat)||!is_array($f)||($chat['type']??null)!=='private'||($f['is_bot']??null)!==false||!is_int($f['id']??null)||$f['id']<=0||($chat['id']??null)!==$f['id'])return null;
  return ['update_id'=>$id,'actor'=>$f['id'],'requested_mode'=>$mode,'menu'=>$menu];
 }
 public static function role(object $bot,object $business,?object $owner,int $actor):?string{
  if($actor<=0||$bot->business_id!==$business->id||$bot->status!=='VERIFIED'||$bot->connection_state!=='CONNECTED'||!in_array($business->status,['DRAFT','ACTIVE'],true))return null;
  if($owner&&$owner->business_id===$business->id&&(int)$owner->telegram_user_id===$actor&&$owner->verified_at!==null&&$owner->revoked_at===null&&in_array($owner->role,['OWNER','OPERATOR'],true))return $owner->role;
  // An assigned but unverified/revoked owner is not treated as a customer.
  if($owner&&$owner->business_id===$business->id&&(int)$owner->telegram_user_id===$actor)return null;
  return 'CUSTOMER';
 }
 public static function resolve(string $role,array $input):?array{
  if(!in_array($role,['OWNER','OPERATOR','CUSTOMER'],true))return null;
  $mode=$role==='CUSTOMER'?'CUSTOMER':'OWNER';
  if($input['requested_mode']!==null&&$input['requested_mode']!==$mode)return null;
  $menu=$input['menu'];$items=$mode==='OWNER'?self::OWNER:self::CUSTOMER;
  if($menu!=='home'&&!isset($items[$menu]))return null;
  if($role==='OPERATOR'&&in_array($menu,['price','settings','sales','broadcast','reportdaily','reportweekly','reportmonthly','license'],true))return null;
  return ['mode'=>$mode,'menu'=>$menu];
 }
 public static function keyboard(string $role,string $menu):array{
  $owner=$role!=='CUSTOMER';$items=$owner?self::OWNER:self::CUSTOMER;$prefix=$owner?'bp:o:':'bp:c:';
  if($menu!=='home')return ['inline_keyboard'=>[[['text'=>'Kembali','callback_data'=>$prefix.'home']]]];
  if($role==='OPERATOR')foreach(['price','settings','sales','broadcast','reportdaily','reportweekly','reportmonthly','license'] as $k)unset($items[$k]);
  $buttons=[];foreach($items as $k=>$label)$buttons[]=['text'=>$label,'callback_data'=>$prefix.$k];
  return ['inline_keyboard'=>array_chunk($buttons,2)];
 }
}
