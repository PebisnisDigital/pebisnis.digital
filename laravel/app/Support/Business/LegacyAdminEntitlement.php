<?php
declare(strict_types=1);
namespace App\Support\Business;
final class LegacyAdminEntitlement{
 public static function evaluate(array $e,array $clearance,array $decision):array{
  $no=['accepted'=>false,'orders'=>0,'bank_proof_confirmed'=>false,'actual_payment_changed'=>false];
  if(($decision['version']??null)!==1||($decision['decision']??null)!=='PRESERVE_LEGACY_PAID_NO_REBILL'||($decision['operator_authorized']??false)!==true||($decision['scope']??null)!=='LEGACY_ADMIN_PAID_ONLY'||($decision['proof_confirmed']??true)!==false||($decision['actual_payment_changed']??true)!==false||($clearance['source_delta_verified']??false)!==true||($clearance['paid_orders_matched']??false)!==true)return $no;
  $refs=$decision['refs']??null;$rows=$e['paid_detail']??null;$paid=$e['paid_orders']??null;$proof=$e['approved_proof_orders']??null;
  if(!is_array($refs)||count($refs)!==3||count(array_unique($refs))!==3||!is_array($rows)||!is_int($paid)||!is_int($proof)||count($rows)!==$paid||$paid-$proof!==3)return $no;
  $matched=[];$seen=[];
  foreach($rows as $p){$id=$p['ref']??null;if(!is_string($id)||!preg_match('/^[a-f0-9]{64}$/D',$id)||isset($seen[$id])||($p['valid_link']??false)!==true||($p['access_sent']??false)!==true)return $no;$seen[$id]=true;
   if(($p['approved_proof']??false)===true)continue;
   if(!in_array('ORDER_MARKED_PAID',$p['audit_actions']??[],true)||!in_array($id,$refs,true))return $no;$matched[]=$id;
  }
  sort($refs,SORT_STRING);sort($matched,SORT_STRING);if($refs!==$matched)return $no;
  return ['accepted'=>true,'orders'=>count($matched),'bank_proof_confirmed'=>false,'actual_payment_changed'=>false,'policy'=>'PRESERVE_EXISTING_ENTITLEMENT_NO_REBILL'];
 }
}
