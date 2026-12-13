<?php
declare(strict_types=1);
namespace App\Support\Business;
final class CentralCsPolicy{
 public static function incoming(array $u,int $bot):?array{
  $id=$u['update_id']??null;if(!is_int($id)||$id<0)return null;
  $cb=$u['callback_query']??null;
  if(is_array($cb)){
   if(($cb['data']??null)!=='bp:c:help')return null;
   $m=$cb['message']??null;$f=$cb['from']??null;
   if(!is_array($m)||($m['from']['id']??null)!==$bot||($m['from']['is_bot']??null)!==true)return null;
   $kind='HELP';$body='Pelanggan memilih Tanya Admin Pusat.';$file=null;$mid=null;
  }else{
   $m=$u['message']??null;if(!is_array($m))return null;$f=$m['from']??null;
   $mid=$m['message_id']??null;if(!is_int($mid)||$mid<=0)return null;
   $body=$m['text']??$m['caption']??'';if(!is_string($body)||preg_match('/^\s*\//u',$body))return null;
   $file=null;$kind='TEXT';
   if(isset($m['photo'])&&is_array($m['photo'])&&count($m['photo'])>0){
    $p=end($m['photo']);$file=is_array($p)?($p['file_id']??null):null;$kind='PHOTO';
   }elseif(isset($m['document'])&&is_array($m['document'])){$kind='DOCUMENT';$file=$m['document']['file_id']??null;}
   elseif(!isset($m['text'])){$kind='UNSUPPORTED';$body='Jenis pesan belum didukung.';}
   if(in_array($kind,['PHOTO','DOCUMENT'],true)&&(!is_string($file)||strlen($file)>512||!preg_match('/^[A-Za-z0-9_-]+$/D',$file)))return null;
   if($kind==='TEXT'&&trim($body)==='')return null;
   if(strlen($body)>16384)return null;
   // Do not persist a pasted bearer token or payment credential in a support transcript.
   $body=preg_replace('/(?<![A-Za-z0-9_-])(?:[1-9][0-9]{5,15}:[A-Za-z0-9_-]{30,100}|[a-fA-F0-9]{64})(?![A-Za-z0-9_-])/','[KREDENSIAL DISEMBUNYIKAN]',$body);
  }
  $chat=$m['chat']??null;if(!is_array($chat)||!is_array($f)||($chat['type']??null)!=='private'||($f['is_bot']??null)!==false||!is_int($f['id']??null)||$f['id']<=0||($chat['id']??null)!==$f['id'])return null;
  $first=is_string($f['first_name']??null)?$f['first_name']:'';$last=is_string($f['last_name']??null)?$f['last_name']:'';
  return ['actor'=>$f['id'],'chat'=>$chat['id'],'update'=>$id,'message'=>$mid,'kind'=>$kind,'body'=>$body,'file'=>$file,'name'=>mb_substr(trim($first.' '.$last)?:'Pelanggan',0,200)];
 }
 public static function route(object $thread,object $bot,object $business):?array{
  if($thread->business_id!==$business->id||$bot->business_id!==$business->id||$thread->bot_id!==$bot->id||$bot->status!=='VERIFIED'||$bot->connection_state!=='CONNECTED'||!in_array($business->status,['DRAFT','ACTIVE'],true)||(int)$thread->telegram_user_id<=0||(int)$thread->private_chat_id!==(int)$thread->telegram_user_id)return null;
  return ['business_id'=>$business->id,'bot_id'=>$bot->id,'thread_id'=>$thread->id,'chat_id'=>(int)$thread->private_chat_id];
 }
}
