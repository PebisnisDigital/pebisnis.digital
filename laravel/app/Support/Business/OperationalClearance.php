<?php
declare(strict_types=1);
namespace App\Support\Business;
final class OperationalClearance{
 public static function env(string $name):array{try{$v=json_decode((string)getenv($name),true,32,JSON_THROW_ON_ERROR);return is_array($v)?$v:[];}catch(\Throwable){return [];}}
 // Never replace the operator-approved base. Only exact, append-only claims may overlay it.
 public static function delta(array $base,array $fresh,array $delta):array{
  $bad=['verified'=>false,'count'=>0,'snapshot'=>$base,'reason'=>'SOURCE_DELTA_HOLD'];
  if(($fresh['version']??null)!==1||!is_string($fresh['source_digest']??null)||($fresh['members']??null)!==count($base['members'])||!is_array($delta['claims']??null))return $bad;
  $s=$base;$members=[];$ids=[];$orders=0;$claims=0;
  foreach($s['members'] as $uid=>$m){$members[hash('sha256',$m['source_member_id'])]=$uid;$orders+=count($m['orders']);foreach($m['claims'] as $c){$ids[$c['id']]=true;$claims++;}}
  if(($fresh['orders']??null)!==$orders)return $bad;
  if(hash_equals($fresh['source_digest'],MigrationControl::digest($base['members']))&&$fresh['claims']===$claims)return ['verified'=>true,'count'=>0,'snapshot'=>$base,'reason'=>'UNCHANGED'];
  if(count($delta['claims'])>100||$fresh['claims']!==$claims+count($delta['claims']))return $bad;
  foreach($delta['claims'] as $row){
   $uid=$members[$row['member_ref']??'']??null;$c=$row['claim']??[];
   if($uid===null||!is_string($c['id']??null)||!preg_match('/^[a-f0-9-]{36}$/D',$c['id'])||isset($ids[$c['id']])||($c['status']??null)!=='DELIVERED'||!is_int($c['episode']??null)||$c['episode']<1||$c['episode']>365||!is_string($c['delivered_at']??null)||strtotime($c['delivered_at'])===false||!is_array($c['message_ids']??null)||!count($c['message_ids']))return $bad;
   $ids[$c['id']]=true;$s['members'][$uid]['claims'][]=$c;
   $m=&$s['members'][$uid];$eps=$m['claimed_episodes'];$eps[]=$c['episode'];$eps=array_values(array_unique($eps));sort($eps,SORT_NUMERIC);$m['claimed_episodes']=$eps;$n=0;while(in_array($n+1,$eps,true))$n++;$m['last_contiguous_claim']=$n;unset($m);
  }
  if(!hash_equals($fresh['source_digest'],MigrationControl::digest($s['members'])))return $bad;
  // The exported aggregate must agree with the effective member rows.
  $s['counts']['claims']=$fresh['claims'];$s['counts']['mapped_members']=0;$s['counts']['unknown_members']=0;$s['counts']['gap_members']=0;
  foreach($s['members'] as $m){$eps=$m['claimed_episodes'];$s['counts']['mapped_members']+=(int)(bool)$eps;$s['counts']['unknown_members']+=(int)!$eps;$s['counts']['gap_members']+=(int)($eps&&$m['last_contiguous_claim']!==max($eps));}
  return ['verified'=>true,'count'=>count($delta['claims']),'snapshot'=>$s,'reason'=>'APPEND_ONLY_MATCH'];
 }
 public static function summary(array $base,array $old,array $fresh,array $detail,array $review,array $delta):array{
  $d=self::delta($base,$fresh,$delta);
  $bound=($review['evidence_digest']??null)===BlockerReview::evidenceDigest($old);
  $oldRows=[];foreach($old['updates_detail']??[] as $r)$oldRows[$r['ref']]=[$r['kind'],$r['responses'],$r['claims']];
  $oldDetail=[];foreach($detail['updates']??[] as $r){$a=$r['responses']??[];$b=$r['claims']??[];sort($a);sort($b);$oldDetail[$r['ref']]=[$a,$b,($r['confirmed_response']??false)===true,($r['confirmed_claim']??false)===true];}
  $newRows=[];$newDetail=[];foreach($fresh['updates_detail']??[] as $r){$newRows[$r['ref']]=[$r['kind'],$r['responses'],$r['claims']];$a=$r['response_statuses']??[];$b=$r['claim_statuses']??[];sort($a);sort($b);$newDetail[$r['ref']]=[$a,$b,($r['confirmed_response']??false)===true,($r['confirmed_claim']??false)===true];}
  foreach([&$oldRows,&$newRows,&$oldDetail,&$newDetail] as &$x)ksort($x);unset($x);
  $sameUpdates=$oldRows===$newRows&&$oldDetail===$newDetail&&array_keys($newRows)===array_keys($newDetail)&&count($newRows)===($fresh['updates_pending']??-1);
  $reviewed=0;foreach(array_keys($newRows) as $h)if(($review['updates'][$h]??false)===true)$reviewed++;
  $deadOld=$old['dead_by_type']??[];$deadNew=$fresh['dead_by_type']??[];ksort($deadOld);ksort($deadNew);$deadSame=$deadOld===$deadNew&&($old['jobs_dead']??null)===($fresh['jobs_dead']??-1);
  $policySame=true;foreach(['marketing_explicit','marketing_opted_out','no_preference','daily_consent_column'] as $k)if(($old[$k]??null)!==($fresh[$k]??-1))$policySame=false;
  $rec=$review['recovery_receipt']??[];$recovery=($rec['verified']??false)===true&&($rec['operator_attested_external_copy']??false)===true&&($rec['app_key_exported']??true)===false;
  $orders=[];foreach($base['members'] as $m)foreach($m['orders'] as $o)if($o['status']==='PAID'&&!$o['is_test']&&!$o['gateway_is_test'])$orders[hash('sha256',$o['id'])]=true;
  $admin=0;$proof=0;$links=0;$paidSeen=[];foreach($fresh['paid_detail']??[] as $p){$h=$p['ref']??'';if(!isset($orders[$h])||isset($paidSeen[$h]))continue;$paidSeen[$h]=true;$proof+=(int)(($p['approved_proof']??false)===true);$admin+=(int)(in_array('ORDER_MARKED_PAID',$p['audit_actions']??[],true));$links+=(int)(($p['valid_link']??false)===true&&($p['access_sent']??false)===true);}
  $paidMatched=count($orders)===count($paidSeen)&&count($orders)===($fresh['paid_orders']??-1);
  return ['source_delta_verified'=>$d['verified'],'delta_claims'=>$d['count'],'delta_reason'=>$d['reason'],'base_recovery_verified'=>$recovery,'delta_recovery_required'=>$d['count']>0,'operator_review_bound'=>$bound,'updates_unchanged'=>$sameUpdates,'updates_reviewed'=>$bound&&$sameUpdates?$reviewed:0,'updates_review_complete'=>$bound&&$sameUpdates&&$reviewed===count($newRows),'dead_approved'=>$bound&&$deadSame&&($review['dead_no_replay_approved']??false)===true,'consent_policy_approved'=>$bound&&$policySame&&($review['consent_policy_approved']??false)===true,'paid_orders_matched'=>$paidMatched,'paid_admin_marked'=>$admin,'paid_proofs'=>$proof,'paid_valid_access_records'=>$links,'snapshot'=>$d['snapshot']];
 }
}
