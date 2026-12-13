<?php
declare(strict_types=1);
namespace App\Support\Business;
// Pure menu and input policy. Preview permission is NOT permission to operate a live business.
final class BotMenu{
 public const OWNER=['dashboard'=>'Dashboard','members'=>'Data Member','sales'=>'Omzet & Profit','acc'=>'ACC Pembayaran','price'=>'Atur Harga','bank'=>'Rekening & QRIS','broadcast'=>'Broadcast','redaksi'=>'Redaksi Pesan','notify'=>'Notifikasi','settings'=>'Pengaturan Bot','license'=>'Lisensi Bisnis','materials'=>'Bank Materi','reportdaily'=>'Laporan Harian','reportweekly'=>'Laporan Mingguan','reportmonthly'=>'Laporan Bulanan','cs'=>'Customer Service','followup'=>'Follow Up'];
 public const CUSTOMER=['daily'=>'Materi Gratis','buy'=>'Beli Materi Lengkap','transfer'=>'Konfirmasi Transfer','access'=>'Akses Materi Saya','progress'=>'Progres Belajar','help'=>'Hubungi Admin'];
 public const OPERATOR=['dashboard','members','materials'];
 public const LOCKED=['sales','acc','bank','broadcast','redaksi','notify','settings','cs','followup','daily','buy','transfer','access','help'];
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
  if($role==='OPERATOR'&&$menu!=='home'&&!in_array($menu,self::OPERATOR,true))return null;
  return ['mode'=>$mode,'menu'=>$menu];
 }
 public static function keyboard(string $role,string $menu):array{
  $owner=$role!=='CUSTOMER';$items=$owner?self::OWNER:self::CUSTOMER;$prefix=$owner?'bp:o:':'bp:c:';
  if($menu!=='home')return ['inline_keyboard'=>[[['text'=>'Kembali','callback_data'=>$prefix.'home']]]];
  if($role==='OPERATOR')$items=array_intersect_key($items,array_flip(self::OPERATOR));
  $buttons=[];foreach($items as $k=>$label)$buttons[]=['text'=>(in_array($k,self::LOCKED,true)?'🔒 ':'').$label,'callback_data'=>$prefix.$k];
  return ['inline_keyboard'=>array_chunk($buttons,2)];
 }
}
