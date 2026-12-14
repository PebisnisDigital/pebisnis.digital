<?php
declare(strict_types=1);
namespace App\Support\Business;
final class BlockerReview{
 public const POLICY='24B8A1-v1';
 public static function report(array $snapshot,array $e,array $review=[]):array{
  $match=is_string($e['source_digest']??null)&&hash_equals($e['source_digest'],MigrationControl::digest($snapshot['members']));
  $updates=[];$seen=[];
  foreach($e['updates_detail']??[] as $u){
   $ref=$u['ref']??null;if(!is_string($ref)||!preg_match('/^[a-f0-9]{64}$/D',$ref)||isset($seen[$ref]))continue;$seen[$ref]=true;
   $decision=($u['responses']??0)>0?'RESPONSE_EVIDENCE_NO_REPLAY':(($u['claims']??0)>0?'CLAIM_EVIDENCE_NO_REPLAY':'MANUAL_REVIEW_NO_REPLAY');
   $updates[]=['ref'=>$ref,'kind'=>$u['kind']??'other','received_at'=>$u['received_at']??null,'responses'=>$u['responses']??0,'claims'=>$u['claims']??0,'decision'=>$decision,'reviewed'=>($review['updates'][$ref]??false)===true];
  }
  $paid=[];$evidence=[];foreach($e['paid_detail']??[] as $o)$evidence[$o['ref']]=$o;
  $buyers=0;foreach($snapshot['members'] as $m){if($m['payment']!=='LEGACY_PAID_REVIEW')continue;$buyers++;
   foreach($m['orders'] as $o){if($o['status']!=='PAID'||$o['is_test']||$o['gateway_is_test'])continue;$h=hash('sha256',$o['id']);$p=$evidence[$h]??[];
    $paid[]=['ref'=>$h,'source_match'=>$match,'valid_link'=>$match&&($p['valid_link']??false),'access_sent'=>$match&&($p['access_sent']??false),'approved_proof'=>$match&&($p['approved_proof']??false),'decision'=>'KEEP_ORIGINAL_ACCESS_NO_REBILL','live_access_changed'=>false];
   }
  }
  $bound=($review['evidence_digest']??null)===self::evidenceDigest($e);
  if(!$bound)foreach($updates as &$u)$u['reviewed']=false;unset($u);
  return ['source_match'=>$match,'observed_at'=>$e['observed_at']??null,'updates'=>$updates,'updates_complete'=>count($updates)===($e['updates_pending']??-1),'buyers'=>$buyers,'paid'=>$paid,'review'=>$bound?$review:[],'reviewed_count'=>count(array_filter($updates,fn($u)=>$u['reviewed'])),'pending_delete'=>$e['pending_delete']??null,'due'=>$e['pending_delete_due']??null,'dead'=>$e['jobs_dead']??null,'daily_send_eligible'=>0,'live_locked'=>true];
 }
 public static function evidenceDigest(array $e):string{return hash('sha256',json_encode($e,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE));}
 // Pure compatibility contract: synthetic token only, never an Original token or public route.
 public static function magic(string $token,string $hash,array $order,int $expiry,int $now):bool{
  return preg_match('/^[a-f0-9]{64}$/D',$token)===1&&hash_equals($hash,hash('sha256',$token))&&$expiry>$now&&($order['status']??null)==='PAID'&&($order['product_label']??null)==='PEBISNIS DIGITAL TELEGRAM'&&($order['is_test']??null)===false&&($order['gateway_is_test']??null)===false;
 }
 // Simulates explicit opt-in from a verified private chat; no stored actual consent.
 public static function consent(array $snapshot,array $update):array{
  $identity=LegacyMemberSnapshot::resolve($snapshot,$update);$m=$update['message']??[];$uid=(string)($m['from']['id']??'');$r=$snapshot['members'][$uid]??null;
  $text=$m['text']??'';$decision='HOLD';
  if(($identity['result']??null)==='KNOWN_HOLD'&&$r){
   if(in_array($text,['STOP MATERI','/stopmateri','/stop'],true))$decision='SIMULATED_OPT_OUT';
   elseif($text==='SETUJU MATERI HARIAN'&&$r['onboarding_status']==='ACTIVE'&&$r['payment']!=='LEGACY_PAID_REVIEW')$decision='SIMULATED_EXPLICIT_OPT_IN_HOLD';
  }
  return ['decision'=>$decision,'start_required'=>false,'actual_consent_changed'=>false,'send_eligible'=>false];
 }
}
