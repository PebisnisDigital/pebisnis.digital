<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(1);
require '/var/www/html/vendor/autoload.php';
$app=require '/var/www/html/bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\Support\Business\{LegacyMemberSnapshot as S,LegacyMemberRegistry as R};
function ck(bool $ok,string $label){if(!$ok)throw new RuntimeException($label);echo "PASS $label\n";}
function deny(callable $f,string $label){try{$f();}catch(InvalidArgumentException){ck(true,$label);return;}throw new RuntimeException($label);}
function uuid(int $n):string{return sprintf('00000000-0000-4000-8000-%012d',$n);}
$dir=sys_get_temp_dir().'/bp-legacy-'.bin2hex(random_bytes(8));$file=tempnam(sys_get_temp_dir(),'bp-legacy-csv-');
$rows=[];for($i=1;$i<=580;$i++)$rows[]=['snapshot_at'=>'2026-12-14T00:00:00Z','workspace_id'=>S::WORKSPACE,'source_member_id'=>uuid($i),'telegram_user_id'=>(string)(100000+$i),'private_chat_id'=>(string)(100000+$i),'user_status'=>$i<=5?'BLOCKED':'ACTIVE','contact_status'=>$i<=5?'BLOCKED':'CONTACTABLE','onboarding_status'=>'ACTIVE','first_seen_at'=>'2026-08-01T00:00:00Z','last_seen_at'=>'2026-12-13T00:00:00Z','marketing_subscribed'=>null,'marketing_opted_out_at'=>null,'orders'=>[],'claims'=>[]];
$order=fn($n,$test=false)=>['id'=>uuid($n),'status'=>'PAID','amount_idr'=>100000,'paid_at'=>'2026-12-13T00:00:00Z','is_test'=>false,'gateway_is_test'=>$test,'product_label'=>'PEBISNIS DIGITAL TELEGRAM','chat_matches'=>true];
$rows[5]['orders']=[$order(1001),$order(1002)];$rows[6]['orders']=[$order(1003),$order(1004)];$rows[7]['orders']=[$order(1005,true)];
$rows[5]['claims']=[['id'=>uuid(2001),'episode'=>1,'status'=>'DELIVERED','delivered_at'=>'2026-12-13T00:00:00Z'],['id'=>uuid(2002),'episode'=>3,'status'=>'DELIVERED','delivered_at'=>'2026-12-13T00:00:00Z']];
$rows[8]['marketing_subscribed']=true;$rows[9]['marketing_subscribed']=true;$rows[9]['marketing_opted_out_at']='2026-12-13T00:00:00Z';
try{
 $fp=fopen($file,'wb');fputcsv($fp,S::HEAD,',','"','');foreach($rows as $r){foreach(['orders','claims'] as $k)$r[$k]=json_encode($r[$k],JSON_THROW_ON_ERROR);$r['marketing_subscribed']=$r['marketing_subscribed']===true?'TRUE':'null';if($r['marketing_opted_out_at']===null)$r['marketing_opted_out_at']='NULL';fputcsv($fp,array_map(fn($k)=>$r[$k],S::HEAD),',','"','');}fclose($fp);
 $s=S::parse($file,580);ck($s['counts']['members']===580&&$s['counts']['blocked']===5,'580 unique members and blocked state');
 ck($s['counts']['paid_candidates']===2&&$s['counts']['paid_amount']===400000&&$s['counts']['test_paid_orders']===1,'paid candidates separated from test');
 ck($s['members']['100006']['claimed_episodes']===[1,3]&&$s['members']['100006']['last_contiguous_claim']===1,'preserve gaps');
 ck($s['counts']['marketing_explicit']===1&&$s['counts']['opted_out']===1&&$s['members']['100009']['daily_consent']===false,'CSV null preference and uppercase boolean preserve no inferred daily consent');
 deny(fn()=>S::parse($file,579),'count mismatch rejected');
 deny(fn()=>S::reconcile([$rows[0],$rows[0]]),'duplicate member rejected');
 $bad=$rows[0];$bad['workspace_id']=uuid(999);deny(fn()=>S::reconcile([$bad]),'foreign workspace rejected');
 $reg=new R($dir);$p=$reg->stage($s);ck($p['state']==='STAGED'&&$reg->stage($s)===$p,'idempotent staging');
 ck(!str_contains(file_get_contents($dir.'/registry.enc'),'100006'),'private encrypted registry');
 deny(fn()=> $reg->confirm(str_repeat('0',64)),'stale preview rejected');
 $u=['message'=>['from'=>['id'=>100006,'is_bot'=>false],'chat'=>['id'=>100006,'type'=>'private'],'text'=>'Halo']];
 ck($reg->previewMember('100006')['claimed_episodes']===[1,3]&&$reg->previewMember('999999')===null,'private member history lookup');
 ck($reg->simulate($u)['result']==='NOT_CONFIRMED','unconfirmed registry cannot resolve');
 ck($reg->confirm($p['digest'])['state']==='CONFIRMED_HOLD','confirm HOLD only');
 $a=$reg->simulate($u);ck($a['result']==='KNOWN_HOLD'&&!$a['start_required_for_identity']&&!$a['send_eligible']&&!$a['access_granted'],'existing ordinary private chat recognized without START, no send');
 $u['message']['from']['id']=100001;$u['message']['chat']['id']=100001;ck($reg->simulate($u)['result']==='BLOCKED','blocked remains blocked');
 $u['message']['chat']['type']='group';ck($reg->simulate($u)['result']==='IGNORED','group denied');
 ck($reg->rollback($p['digest'])['state']==='ROLLED_BACK'&&$reg->simulate($u)['result']==='NOT_CONFIRMED','rollback removes registry identity');
 ck(!str_contains(\Illuminate\Support\Facades\Crypt::decryptString(file_get_contents($dir.'/registry.enc')),'source_member_id'),'rollback tombstone only');
 ck(!\App\Support\Business\BotConnectionPolicy::allowed('8610341168','8610341168',''),'actual Original bot protected');
 echo "BP_LEGACY_MEMBER_SELFTEST_PASS: 580 synthetic members, encrypted staging, rollback, no real webhook or transport\n";
}finally{@unlink($file);foreach(glob($dir.'/*')?:[] as $p)@unlink($p);@rmdir($dir);}
