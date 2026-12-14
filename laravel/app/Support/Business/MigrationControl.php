<?php
declare(strict_types=1);
namespace App\Support\Business;
final class MigrationControl{
 public static function digest(array $members):string{
  $lines=[];foreach($members as $m){
   $uid=$m['telegram_user_id'];$pref=$m['source_marketing_subscribed']??null;
   $lines[]=implode('|',['U',$uid,$m['source_member_id'],$m['source_status'],$m['contact_status'],$m['onboarding_status'],$pref===null?'?':($pref?'1':'0'),empty($m['source_marketing_opted_out_at'])?'0':'1']);
   foreach($m['claims'] as $c)$lines[]=implode('|',['C',$uid,$c['id'],$c['status'],$c['episode']??'-',empty($c['delivered_at'])?'0':'1',is_array($c['message_ids']??null)?count($c['message_ids']):0]);
   foreach($m['orders'] as $o)$lines[]=implode('|',['O',$uid,$o['id'],$o['status'],$o['amount_idr'],$o['is_test']?'1':'0',$o['gateway_is_test']?'1':'0',empty($o['paid_at'])?'0':'1',$o['product_label']??'']);
  }sort($lines,SORT_STRING);return hash('sha256',implode("\n",$lines));
 }
 public static function evidence():array{try{$e=json_decode((string)getenv('BP_RECONCILE_EVIDENCE'),true,16,JSON_THROW_ON_ERROR);return is_array($e)?$e:[];}catch(\Throwable){return [];}}
 public static function build(array $snapshot,array $e):array{
  $members=$snapshot['members'];$verified=($e['version']??null)===1&&($e['members']??null)===count($members)&&is_string($e['source_digest']??null)&&hash_equals($e['source_digest'],self::digest($members));
  $targets=[];$orders=[];$matched=[];$matchedOrders=[];
  if($verified){
   foreach($e['eps86']??[] as $h){if(!is_string($h)||!preg_match('/^[a-f0-9]{64}$/D',$h)||isset($targets[$h])){$verified=false;break;}$targets[$h]=true;}
   foreach($e['paid']??[] as $o){$h=$o['fingerprint']??null;if(!is_string($h)||!preg_match('/^[a-f0-9]{64}$/D',$h)||isset($orders[$h])||!is_bool($o['access_sent']??null)||!is_bool($o['valid_link']??null)||!is_bool($o['approved_proof']??null)){$verified=false;break;}$orders[$h]=$o;}
   foreach($members as $m){
    foreach($m['claims'] as $c){$h=hash('sha256',$c['id']);if(isset($targets[$h])&&($c['episode']??null)===null&&$c['status']==='DELIVERED'&&!empty($c['delivered_at'])&&!empty($c['message_ids']))$matched[$h]=true;}
    foreach($m['orders'] as $o){$h=hash('sha256',$o['id']);if(isset($orders[$h])&&$o['status']==='PAID'&&!$o['is_test']&&!$o['gateway_is_test'])$matchedOrders[$h]=true;}
   }
   $verified=$verified&&count($targets)===7&&count($matched)===7&&count($orders)===4&&count($matchedOrders)===4;
  }
  $stats=array_fill_keys(['members','blocked','paid_members','paid_orders','access_sent','valid_link','approved_proof','recovered_claims','recovered_members','mapped','unknown','gaps','contiguous','send_eligible','daily_consent'],0);$decisions=[];$plans=[];
  foreach($members as $m){
   $eps=[];$unmapped=0;$recovered=0;$delivered=0;$paidOrders=0;$access=0;$links=0;$proofs=0;
   foreach($m['claims'] as $c){
    if($c['status']!=='DELIVERED'||empty($c['delivered_at']))continue;
    $delivered++;$ep=$c['episode']??null;
    if($verified&&$ep===null&&isset($matched[hash('sha256',$c['id'])])){$ep=86;$recovered++;}
    if(is_int($ep)&&$ep>=1&&$ep<=365)$eps[$ep]=true;else $unmapped++;
   }
   foreach($m['orders'] as $o){if($o['status']!=='PAID'||$o['is_test']||$o['gateway_is_test'])continue;$paidOrders++;if($verified){$p=$orders[hash('sha256',$o['id'])]??null;if($p){$access+=(int)$p['access_sent'];$links+=(int)$p['valid_link'];$proofs+=(int)$p['approved_proof'];}}}
   $list=array_keys($eps);sort($list,SORT_NUMERIC);$contiguous=0;while(isset($eps[$contiguous+1]))$contiguous++;
   $blocked=$m['status']==='BLOCKED';$paid=$m['payment']==='LEGACY_PAID_REVIEW'||$paidOrders>0;$gap=count($list)>0&&$contiguous!==max($list);
   $decision=match(true){$blocked=>'BLOCKED',$paid=>'PAID_ACCESS_REVIEW',$m['onboarding_status']!=='ACTIVE'=>'ONBOARDING_HOLD',!$list=>'UNKNOWN_PROGRESS_HOLD',$gap=>'GAP_HOLD',$unmapped>0=>'UNMAPPED_CLAIM_HOLD',default=>'CONSENT_HOLD'};
   $next=$verified&&!$blocked&&!$paid&&$m['onboarding_status']==='ACTIVE'&&$list&&!$gap&&$unmapped===0&&$contiguous<365?$contiguous+1:null;
   $stats['members']++;$stats['blocked']+=(int)$blocked;$stats['paid_members']+=(int)$paid;$stats['paid_orders']+=$paidOrders;$stats['access_sent']+=$access;$stats['valid_link']+=$links;$stats['approved_proof']+=$proofs;$stats['recovered_claims']+=$recovered;$stats['recovered_members']+=(int)($recovered>0);$stats['mapped']+=(int)(bool)$list;$stats['unknown']+=(int)!$list;$stats['gaps']+=(int)$gap;$stats['contiguous']+=(int)($list&&!$gap);
   $decisions[$decision]=($decisions[$decision]??0)+1;
   $plans[$m['telegram_user_id']]=['decision'=>$decision,'episodes'=>$list,'contiguous'=>$contiguous,'unmapped'=>$unmapped,'recovered'=>$recovered,'delivered'=>$delivered,'paid_orders'=>$paidOrders,'protect_original_access'=>$paid,'access_sent'=>$access,'valid_link'=>$links,'approved_proof'=>$proofs,'next_candidate'=>$next,'daily_consent'=>false,'send_eligible'=>false];
  }
  return ['verified'=>$verified,'observed_at'=>$verified?($e['observed_at']??null):null,'stats'=>$stats,'decisions'=>$decisions,'plans'=>$plans];
 }
 public static function simulate(array $plan,?int $episode):array{
  $result=$episode!==null&&in_array($episode,$plan['episodes'],true)?'DUPLICATE_BLOCKED':($plan['decision']==='BLOCKED'?'BLOCKED':($plan['protect_original_access']?'PAID_NO_FREE_SEND':($episode!==null&&$episode===$plan['next_candidate']?'CANDIDATE_HOLD':'HOLD')));
  return ['result'=>$result,'requested'=>$episode,'sent'=>false,'access_changed'=>false];
 }
}
