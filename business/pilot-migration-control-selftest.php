<?php
declare(strict_types=1);
require '/var/www/html/vendor/autoload.php';
use App\Support\Business\MigrationControl as M;
function ck(bool $ok,string $label):void{if(!$ok)throw new RuntimeException($label);echo "PASS 24B6 $label\n";}
$members=[];$targets=[];$paid=[];
for($i=1;$i<=580;$i++){
 $uid=(string)(900000+$i);$c=[];$o=[];
 if($i<=7){$id='claim-'.$i;$c[]=['id'=>$id,'status'=>'DELIVERED','episode'=>null,'delivered_at'=>'2026-12-01','message_ids'=>[1]];$targets[]=hash('sha256',$id);}
 if($i===8||$i===9)for($j=1;$j<=2;$j++){$id="order-$i-$j";$o[]=['id'=>$id,'status'=>'PAID','amount_idr'=>100000,'is_test'=>false,'gateway_is_test'=>false,'paid_at'=>'2026-12-01','product_label'=>'PEBISNIS DIGITAL TELEGRAM'];$paid[]=['fingerprint'=>hash('sha256',$id),'access_sent'=>true,'valid_link'=>true,'approved_proof'=>$i===8&&$j===1];}
 if($i===10)$c[]=['id'=>'c10','status'=>'DELIVERED','episode'=>1,'delivered_at'=>'2026-12-01','message_ids'=>[1]];
 $members[$uid]=['telegram_user_id'=>$uid,'source_member_id'=>'m'.$i,'source_status'=>$i>=11&&$i<=15?'BLOCKED':'ACTIVE','status'=>$i>=11&&$i<=15?'BLOCKED':'HOLD','contact_status'=>$i>=11&&$i<=15?'BLOCKED':'CONTACTABLE','onboarding_status'=>'ACTIVE','source_marketing_subscribed'=>null,'source_marketing_opted_out_at'=>null,'payment'=>$o?'LEGACY_PAID_REVIEW':'UNVERIFIED','orders'=>$o,'claims'=>$c];
}
$s=['members'=>$members];$e=['version'=>1,'members'=>580,'source_digest'=>M::digest($members),'eps86'=>$targets,'paid'=>$paid,'observed_at'=>'2026-12-14'];$r=M::build($s,$e);
ck($r['verified']&&$r['stats']['members']===580,'source fingerprint and all members');
ck($r['stats']['recovered_claims']===7&&$r['stats']['recovered_members']===7&&$r['plans']['900001']['episodes']===[86],'seven exact claims EPS086');
ck(M::simulate($r['plans']['900001'],86)['result']==='DUPLICATE_BLOCKED','duplicate episode denied');
ck($r['stats']['paid_members']===2&&$r['stats']['paid_orders']===4&&$r['stats']['valid_link']===4&&$r['stats']['approved_proof']===1&&M::simulate($r['plans']['900008'],1)['result']==='PAID_NO_FREE_SEND','paid access hold');
ck($r['stats']['blocked']===5&&M::simulate($r['plans']['900011'],1)['result']==='BLOCKED','blocked remains blocked');
ck($r['plans']['900010']['next_candidate']===2&&M::simulate($r['plans']['900010'],2)['result']==='CANDIDATE_HOLD','next candidate is never permission');
ck($r['plans']['900016']['next_candidate']===null&&$r['stats']['send_eligible']===0&&$r['stats']['daily_consent']===0,'unknown and consent hold');
$e['source_digest']=str_repeat('0',64);$bad=M::build($s,$e);ck(!$bad['verified']&&$bad['stats']['recovered_claims']===0&&$bad['plans']['900010']['next_candidate']===null,'source drift fails closed');
echo "BP_MIGRATION_CONTROL_SELFTEST_PASS\n";
