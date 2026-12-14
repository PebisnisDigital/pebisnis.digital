<?php
declare(strict_types=1);
namespace App\Support\Business;
final class LegacyMemberSnapshot{
 const WORKSPACE='bfcf9177-45eb-4101-8050-ce9215173187';
 const BOT='8610341168';
 const HEAD=['snapshot_at','workspace_id','source_member_id','telegram_user_id','private_chat_id','user_status','contact_status','onboarding_status','first_seen_at','last_seen_at','marketing_subscribed','marketing_opted_out_at','orders','claims'];
 private static function need(bool $ok,string $message):void{if(!$ok)throw new \InvalidArgumentException($message);}
 private static function uuid(mixed $v):bool{return is_string($v)&&preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}$/D',$v)===1;}
 private static function date(mixed $v):bool{return is_string($v)&&preg_match('/^\d{4}-\d{2}-\d{2}[T ]\d{2}:\d{2}:\d{2}/D',$v)===1&&strtotime($v)!==false;}
 private static function bool(mixed $v):?bool{return match($v){'true','t','1',true=>true,'false','f','0',false=>false,'','null','NULL',null=>null,default=>throw new \InvalidArgumentException('Boolean CSV tidak sah.')};}
 public static function parse(string $path,int $expected):array{
  self::need($expected>0&&$expected<=10000&&is_file($path)&&filesize($path)<=12000000,'File atau jumlah member tidak valid (maksimal 12 MB).');
  $fp=fopen($path,'rb');self::need($fp!==false,'CSV tidak dapat dibaca.');$rows=[];
  try{
   $h=fgetcsv($fp,0,',','"','');if(is_array($h)&&isset($h[0]))$h[0]=preg_replace('/^\xEF\xBB\xBF/','',$h[0]);if(is_array($h))$h=array_map(fn($v)=>trim((string)$v),$h);
   self::need(is_array($h)&&count($h)===count(self::HEAD)&&count(array_unique($h))===count(self::HEAD)&&!array_diff(self::HEAD,$h),'Header CSV tidak sesuai SQL ekspor member.');
   while(($r=fgetcsv($fp,0,',','"',''))!==false){
    if($r===[null]||$r===[''])continue;
    self::need(count($r)===count($h)&&count($rows)<=$expected,'Format atau jumlah baris tidak cocok.');
    $x=array_combine($h,$r);$x['marketing_subscribed']=self::bool(strtolower(trim((string)$x['marketing_subscribed'])));$x['marketing_opted_out_at']=in_array($x['marketing_opted_out_at'],['','null','NULL',null],true)?null:$x['marketing_opted_out_at'];
    foreach(['orders','claims'] as $key){try{$x[$key]=json_decode($x[$key],true,24,JSON_THROW_ON_ERROR);if(is_string($x[$key]))$x[$key]=json_decode($x[$key],true,24,JSON_THROW_ON_ERROR);}catch(\Throwable){throw new \InvalidArgumentException('JSON riwayat '.$key.' tidak valid pada baris '.(count($rows)+2).'.');}}
    $rows[]=$x;
   }
  }finally{fclose($fp);}
  self::need(count($rows)===$expected,'CSV berisi '.count($rows).'/'.$expected.' member. Ekspor tanpa limit.');
  return self::reconcile($rows);
 }
 public static function reconcile(array $rows):array{
  self::need(count($rows)>0,'Snapshot kosong.');
  $snapshot=$rows[0]['snapshot_at']??null;self::need(self::date($snapshot),'Waktu snapshot tidak sah.');
  $ids=[];$sources=[];$orders=[];$claims=[];$members=[];
  $n=array_fill_keys(['members','blocked','paid_candidates','paid_orders','paid_amount','test_paid_orders','cancelled_orders','orders','claims','mapped_members','gap_members','unknown_members','marketing_explicit','opted_out'],0);
  foreach($rows as $r){
   self::need(($r['workspace_id']??null)===self::WORKSPACE&&($r['snapshot_at']??null)===$snapshot,'Workspace atau snapshot tidak konsisten.');
   $id=$r['source_member_id']??null;$uid=$r['telegram_user_id']??null;
   self::need(self::uuid($id)&&!isset($sources[$id])&&is_string($uid)&&preg_match('/^[1-9][0-9]{0,15}$/D',$uid)===1&&($r['private_chat_id']??null)===$uid&&!isset($ids[$uid]),'Identitas Telegram atau member ganda/tidak sah.');
   $ids[$uid]=true;$sources[$id]=true;
   self::need(in_array($r['user_status']??null,['ACTIVE','BLOCKED'],true)&&in_array($r['contact_status']??null,['CONTACTABLE','BLOCKED'],true)&&in_array($r['onboarding_status']??null,['ACTIVE','PENDING'],true),'Status member membutuhkan rekonsiliasi.');
   self::need(is_array($r['orders']??null)&&array_is_list($r['orders'])&&is_array($r['claims']??null)&&array_is_list($r['claims']),'Riwayat tidak lengkap.');
   $paid=false;$eps=[];$unmapped=0;
   foreach($r['orders'] as $o){
    $oid=$o['id']??null;self::need(self::uuid($oid)&&!isset($orders[$oid])&&($o['chat_matches']??null)===true&&is_int($o['amount_idr']??null)&&$o['amount_idr']>=0,'Konflik transaksi.');
    self::need(is_bool($o['is_test']??null)&&is_bool($o['gateway_is_test']??null)&&is_string($o['status']??null),'Status test transaksi tidak jelas.');
    $orders[$oid]=true;$n['orders']++;
    if($o['status']==='PAID'){
     if($o['is_test']||$o['gateway_is_test'])$n['test_paid_orders']++;
     else{self::need(self::date($o['paid_at']??null)&&($o['product_label']??null)==='PEBISNIS DIGITAL TELEGRAM'&&$o['amount_idr']>0,'Pembayaran perlu pemeriksaan manual.');$paid=true;$n['paid_orders']++;$n['paid_amount']+=$o['amount_idr'];}
    }elseif($o['status']==='CANCELLED')$n['cancelled_orders']++;
    else throw new \InvalidArgumentException('Ada status transaksi baru; rekonsiliasi dahulu.');
   }
   foreach($r['claims'] as $c){
    $cid=$c['id']??null;self::need(self::uuid($cid)&&!isset($claims[$cid])&&is_string($c['status']??null),'Konflik riwayat klaim.');$claims[$cid]=true;$n['claims']++;
    if($c['status']==='DELIVERED'){
     self::need(self::date($c['delivered_at']??null),'Waktu klaim tidak sah.');
     if(is_int($c['episode']??null)&&$c['episode']>=1&&$c['episode']<=365)$eps[$c['episode']]=true;else $unmapped++;
    }
   }
   $list=array_keys($eps);sort($list,SORT_NUMERIC);$contiguous=0;while(isset($eps[$contiguous+1]))$contiguous++;
   $blocked=$r['user_status']==='BLOCKED'||$r['contact_status']==='BLOCKED';$optout=($r['marketing_opted_out_at']??null)!==null||($r['marketing_subscribed']??null)===false;
   $marketing=($r['marketing_subscribed']??null)===true&&!$optout&&!$blocked;
   $n['members']++;$n['blocked']+=(int)$blocked;$n['paid_candidates']+=(int)$paid;$n['marketing_explicit']+=(int)$marketing;$n['opted_out']+=(int)$optout;$n['mapped_members']+=(int)(count($list)>0);$n['unknown_members']+=(int)(count($list)===0);$n['gap_members']+=(int)(count($list)>0&&$contiguous!==max($list));
   $members[$uid]=['source_member_id'=>$id,'telegram_user_id'=>$uid,'private_chat_id'=>$uid,'first_seen_at'=>$r['first_seen_at']??null,'last_seen_at'=>$r['last_seen_at']??null,'source_marketing_subscribed'=>$r['marketing_subscribed']??null,'source_marketing_opted_out_at'=>$r['marketing_opted_out_at']??null,'source_status'=>$r['user_status'],'contact_status'=>$r['contact_status'],'onboarding_status'=>$r['onboarding_status'],'status'=>$blocked?'BLOCKED':'HOLD','payment'=>$paid?'LEGACY_PAID_REVIEW':'UNVERIFIED','marketing_evidence'=>$optout?'OPTED_OUT':($marketing?'EXPLICIT_RECORD':'UNKNOWN'),'daily_consent'=>false,'send_eligible'=>false,'last_contiguous_claim'=>$contiguous,'claimed_episodes'=>$list,'unmapped_claims'=>$unmapped,'orders'=>$r['orders'],'claims'=>$r['claims']];
  }
  ksort($members,SORT_STRING);return ['version'=>1,'source_workspace'=>self::WORKSPACE,'source_bot'=>self::BOT,'snapshot_at'=>$snapshot,'counts'=>$n,'members'=>$members];
 }
 // Local-only simulation of an ordinary private chat. No webhook registration, no transport.
 public static function resolve(array $snapshot,array $u):array{
  $m=$u['message']??null;if(!is_array($m)||!is_array($m['from']??null)||!is_array($m['chat']??null))return ['result'=>'IGNORED'];
  $uid=$m['from']['id']??null;if(!is_int($uid)||$uid<=0||($m['from']['is_bot']??null)!==false||($m['chat']['type']??null)!=='private'||($m['chat']['id']??null)!==$uid||!is_string($m['text']??null))return ['result'=>'IGNORED'];
  $r=$snapshot['members'][(string)$uid]??null;
  return ['result'=>$r?($r['status']==='BLOCKED'?'BLOCKED':'KNOWN_HOLD'):'UNKNOWN','start_required_for_identity'=>false,'send_eligible'=>false,'access_granted'=>false];
 }
}
