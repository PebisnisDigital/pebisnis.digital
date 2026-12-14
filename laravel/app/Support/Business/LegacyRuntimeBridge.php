<?php
declare(strict_types=1);
namespace App\Support\Business;
final class LegacyRuntimeBridge{
 // Read-only shadow. No writes to active member, orders, consent, entitlement, transport, or Original.
 public static function build(array $base,array $fresh,array $old):array{
  $d=OperationalClearance::delta($base,$fresh,['claims'=>$fresh['delta']??[]]);
  $baseProof=MigrationControl::build($base,$old);$s=$d['snapshot'];
  // Apply previously proven EPS86 mapping only after both base and current source match.
  $verified=$d['verified']&&$baseProof['verified'];
  $e=['version'=>1,'members'=>count($s['members']),'source_digest'=>$verified?MigrationControl::digest($s['members']):'', 'eps86'=>$old['eps86']??[],'paid'=>[],'observed_at'=>$fresh['observed_at']??null];
  foreach($fresh['paid_detail']??[] as $p)$e['paid'][]=['fingerprint'=>$p['ref'],'access_sent'=>$p['access_sent'],'valid_link'=>$p['valid_link'],'approved_proof'=>$p['approved_proof']];
  $c=MigrationControl::build($s,$e);$verified=$verified&&$c['verified'];
  $t=strtotime((string)($fresh['observed_at']??''));$age=$t===false?null:time()-$t;$freshEnough=$age!==null&&$age>=-60&&$age<=900;
  $counts=['members'=>0,'known'=>0,'blocked'=>0,'paid'=>0,'paid_orders'=>0,'valid_links'=>0,'marketing_explicit'=>0,'marketing_optout'=>0,'daily_consent'=>0,'send_eligible'=>0,'access_granted'=>0,'duplicate_checks'=>0,'unsafe'=>0,'claims'=>0,'orders'=>0,'test_paid_orders'=>0,'cancelled_orders'=>0,'no_rebill'=>0,'mapped'=>0,'gaps'=>0,'unknown'=>0,'contiguous'=>0,'candidate'=>0];$decisions=[];$plans=[];
  foreach($s['members'] as $uid=>$m){
   $uid=(string)$uid;$p=$c['plans'][$uid];$n=(int)$uid;
   $identity=LegacyMemberSnapshot::resolve($s,['message'=>['from'=>['id'=>$n,'is_bot'=>false],'chat'=>['id'=>$n,'type'=>'private'],'text'=>'Halo']]);
   $blocked=$identity['result']==='BLOCKED';$paid=$p['protect_original_access'];
   $decision=$blocked?'BLOCKED':($paid?'PAID_ACCESS_HOLD':(!$verified||!$freshEnough?'SOURCE_HOLD':$p['decision']));
   $counts['members']++;$counts['known']+=(int)in_array($identity['result'],['KNOWN_HOLD','BLOCKED'],true);$counts['blocked']+=(int)$blocked;$counts['paid']+=(int)$paid;$counts['paid_orders']+=$p['paid_orders'];$counts['valid_links']+=$p['valid_link'];$counts['marketing_explicit']+=(int)($m['marketing_evidence']==='EXPLICIT_RECORD');$counts['marketing_optout']+=(int)($m['marketing_evidence']==='OPTED_OUT');$counts['claims']+=count($m['claims']);$counts['orders']+=count($m['orders']);$counts['no_rebill']+=(int)$paid;
   foreach($m['orders'] as $o){$counts['test_paid_orders']+=(int)($o['status']==='PAID'&&($o['is_test']||$o['gateway_is_test']));$counts['cancelled_orders']+=(int)($o['status']==='CANCELLED');}
   $counts['mapped']+=(int)(bool)$p['episodes'];$counts['unknown']+=(int)!$p['episodes'];$counts['gaps']+=(int)($p['episodes']&&$p['contiguous']!==max($p['episodes']));$counts['contiguous']+=(int)($p['episodes']&&$p['contiguous']===max($p['episodes']));$counts['candidate']+=(int)($verified&&$freshEnough&&$p['next_candidate']!==null);
   foreach($p['episodes'] as $ep){$x=MigrationControl::simulate($p,$ep);$counts['duplicate_checks']++;$counts['unsafe']+=(int)($x['result']!=='DUPLICATE_BLOCKED'||$x['sent']||$x['access_changed']);}
   $counts['unsafe']+=(int)($identity['send_eligible']??true)+(int)($identity['access_granted']??true)+(int)!in_array($identity['result'],['KNOWN_HOLD','BLOCKED'],true);
   $decisions[$decision]=($decisions[$decision]??0)+1;
   $plans[$uid]=['identity'=>$identity['result'],'decision'=>$decision,'progress'=>$p['contiguous'],'episodes'=>$p['episodes'],'unmapped'=>$p['unmapped'],'candidate'=>$verified&&$freshEnough?$p['next_candidate']:null,'paid'=>$paid,'paid_orders'=>$p['paid_orders'],'valid_links'=>$p['valid_link'],'marketing'=>$m['marketing_evidence'],'blocked'=>$blocked,'onboarding'=>$m['onboarding_status'],'daily_consent'=>false,'send_eligible'=>false,'access_granted'=>false,'no_rebill'=>$paid];
  }
  return ['available'=>true,'verified'=>$verified,'fresh'=>$freshEnough,'observed_at'=>$fresh['observed_at']??null,'delta_count'=>$d['count'],'delta_reason'=>$d['reason'],'counts'=>$counts,'decisions'=>$decisions,'plans'=>$plans,'snapshot'=>$s,'live_locked'=>true,'actual_sent'=>0,'actual_payments'=>0,'actual_access_changed'=>0];
 }
 public static function decide(?array $p,string $action,?int $ep=null):array{
  $result=match(true){$p===null=>'UNKNOWN_HOLD',$p['blocked']=>'BLOCKED',$action==='checkout'&&$p['paid']=>'PAID_NO_REBILL',$action==='access'&&$p['paid']=>'PRESERVE_ORIGINAL_ACCESS',$action==='access'=>'ACCESS_HOLD',$action==='optout'=>'SIMULATED_OPT_OUT_HOLD',$action==='optin'&&$p['paid']=>'PAID_NO_FREE_SEND',$action==='optin'=>'EXPLICIT_CONSENT_PREVIEW_HOLD',$action==='episode'&&$ep!==null&&in_array($ep,$p['episodes'],true)=>'DUPLICATE_BLOCKED',$action==='episode'&&$p['paid']=>'PAID_NO_FREE_SEND',$action==='episode'&&$ep!==null&&$ep===$p['candidate']=>'CANDIDATE_HOLD',default=>$p['decision']};
  return ['result'=>$result,'sent'=>false,'payment_changed'=>false,'consent_changed'=>false,'access_changed'=>false,'start_required'=>false];
 }
}
