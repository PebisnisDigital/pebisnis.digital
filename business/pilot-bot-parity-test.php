<?php
declare(strict_types=1);
require '/var/www/html/vendor/autoload.php';
$app=require '/var/www/html/bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\Support\Business\{PilotApp,SingleProduct,BotParityEngine as E,CutoverRehearsal};
use Illuminate\Support\Facades\DB;
function ck(bool $v,string $label):void{if(!$v)throw new RuntimeException($label);echo "PASS 24B8A3 $label\n";}
function upd(int $n,int $uid,string $text='',array $extra=[]):array{return ['update_id'=>$n,'message'=>['from'=>['id'=>$uid,'is_bot'=>false],'chat'=>['id'=>$uid,'type'=>'private'],'text'=>$text]+$extra];}
function cb(int $n,int $uid,string $action):array{return ['update_id'=>$n,'callback_query'=>['from'=>['id'=>$uid,'is_bot'=>false],'message'=>['chat'=>['id'=>$uid,'type'=>'private']],'data'=>$action]];}
if(!PilotApp::ready()||!CutoverRehearsal::liveLocked()||PilotApp::control()->bot_id||PilotApp::control()->enabled||getenv('BP_PILOT_SEND_FREE')!=='0')exit(1);
$before=['members'=>DB::table('bp_member')->count(),'deliveries'=>DB::table('bp_pilot_delivery')->count()];$cat=[];$dir=sys_get_temp_dir().'/bp-parity-'.bin2hex(random_bytes(8));mkdir($dir,0700);$path=$dir.'/fixture.sqlite';$sign=bin2hex(random_bytes(32));
try{
 $rows=DB::table('bp_episode as e')->join('bp_episode_current as p',fn($j)=>$j->on('p.catalog_id','=','e.catalog_id')->on('p.episode','=','e.episode')->on('p.revision','=','e.revision'))->where('e.catalog_id',SingleProduct::ID)->orderBy('e.episode')->get(['e.episode','e.title','e.parts','e.media_sha256']);
 foreach($rows as $r){$ep=(int)$r->episode;$parts=json_decode($r->parts,true,16,JSON_THROW_ON_ERROR);$file=PilotApp::ROOT.'/media/'.$r->media_sha256;if(!is_file($file)||is_link($file)||!hash_equals($r->media_sha256,hash_file('sha256',$file))||!is_array($parts)||!$parts)throw new RuntimeException('CATALOG_MEDIA_MISMATCH');$cat[$ep]=['episode'=>$ep,'title'=>$r->title,'parts'=>$parts,'media_sha256'=>$r->media_sha256];}
 ck(count($cat)===365,'365 actual catalog rows and image hashes read-only');
 $e=new E($path,$cat,$sign);$a=E::FIXTURE_MIN;$b=$a+1;$c=$a+2;$d=$a+3;$g=$a+4;$q=$a+5;$z=$a+6;$h=$a+7;$new=$a+8;
 $e->fixture($a,'ACTIVE',2,[1,2]);$e->fixture($b,'BLOCKED');$e->fixture($c,'ACTIVE',null);$e->fixture($d,'ACTIVE',1,[1,3]);$e->fixture($g,'ACTIVE',0,[],true);$e->fixture($q);$e->fixture($z);$e->fixture($h);
 ck($e->ingest(upd(1,$a,'Halo'))['result']==='SUPPORT_REVIEW','existing private chat without START');
 ck($e->ingest(upd(1,$a,'Halo'))['result']==='DUPLICATE_UPDATE','duplicate update ignored');
 ck($e->ingest(upd(2,$b,'BELI'))['result']==='BLOCKED','blocked member cannot purchase');
 ck($e->ingest(upd(3,123456,'/start'))['result']==='SYNTHETIC_ONLY','non-fixture identity refused');
 ck($e->ingest(upd(4,$new,'/start'))['result']==='MEMBERSHIP_REQUIRED','new member onboarding');
 $e->membership($new,true);ck($e->ingest(cb(5,$new,'onboarding:check'))['result']==='ONBOARDING_ACTIVE','membership check');
 ck($e->ingest(upd(6,$a,'/subscribe'))['result']==='MARKETING_OPT_IN'&&$e->daily($a)['result']==='HOLD','marketing is not daily consent');
 ck($e->ingest(upd(7,$a,'SETUJU MATERI HARIAN'))['result']==='DAILY_OPT_IN'&&$e->daily($a)['episode']===3,'daily consent resumes next episode');
 ck($e->daily($a)['result']==='PROGRESS_OR_SCHEDULE_HOLD','daily schedule idempotent');
 $e->ingest(upd(8,$c,'SETUJU MATERI HARIAN'));$e->ingest(upd(9,$d,'SETUJU MATERI HARIAN'));ck($e->daily($c)['result']==='PROGRESS_OR_SCHEDULE_HOLD'&&$e->daily($d)['result']==='PROGRESS_OR_SCHEDULE_HOLD','unknown and gapped progress held');
 $e->thread(777,10);$group=['update_id'=>10,'message'=>['from'=>['id'=>$a,'is_bot'=>false],'chat'=>['type'=>'supergroup','id'=>-990000000000001],'text'=>'MAU','message_thread_id'=>777]];
 ck($e->ingest($group)['episode']===10,'group comment claim mapped to episode');$group['update_id']=11;ck($e->ingest($group)['result']==='DUPLICATE_OR_INVALID','duplicate claim denied');
 ck($e->ingest(upd(12,$a,'STOP MATERI'))['result']==='DAILY_OPT_OUT','daily opt-out');ck($e->broadcast('fixture-campaign')===1&&$e->broadcast('fixture-campaign')===0,'marketing broadcast idempotent');$e->ingest(cb(13,$a,'broadcast:unsubscribe'));ck($e->broadcast('fixture-campaign-2')===0,'broadcast unsubscribe');
 ck($e->ingest(upd(14,$g,'BELI'))['result']==='ALREADY_PAID_NO_REBILL','legacy paid member no rebill');$token=$e->ingest(upd(15,$g,'AKSES'))['token'];ck(count($e->library($token))===365&&count($e->library(str_repeat('0',64)))===0,'paid library all 365 wrong token denied');ck($e->ingest(upd(16,$q,'AKSES'))['result']==='ACCESS_DENIED','unpaid library denied');
 $e->ingest(upd(17,$q,'/subscribe'));$order=$e->ingest(upd(18,$q,'BELI FIXTURE10'));$id=$order['order'];ck($order['amount']===90000&&$e->ingest(upd(19,$q,'BELI'))['order']===$id,'coupon and idempotent pending checkout');ck($e->followup($id)['result']==='FOLLOWUP'&&$e->followup($id)['result']==='FOLLOWUP_HOLD','pending follow-up only once per interval');
 ck($e->ingest(cb(20,$z,'payment-proof:upload:'.$id))['result']==='PROOF_DENIED','foreign order proof denied');
 $p=$e->ingest(upd(21,$q,'',['photo'=>[['file_id'=>'synthetic']]]));ck($p['revision']===1&&$e->ingest(upd(22,$q,'AKSES'))['result']==='ACCESS_DENIED','proof alone no entitlement');
 ck($e->reviewProof($id,1,false)['result']==='PROOF_REJECTED','proof rejection');$p=$e->ingest(upd(23,$q,'',['document'=>['mime_type'=>'application/pdf','file_id'=>'synthetic']]));ck($p['revision']===2&&$e->reviewProof($id,1,true)['result']==='REVIEW_DENIED','stale proof denied');$r=$e->reviewProof($id,2,true);ck($r['result']==='ACCESS_LINK'&&count($e->library($r['token']))===365&&$e->reviewProof($id,2,true)['result']==='REVIEW_DENIED'&&$e->followup($id)['result']==='FOLLOWUP_HOLD','manual approval unlocks and stops follow-up');
 $o=$e->ingest(upd(24,$z,'/beli'));$id2=$o['order'];$sig=hash_hmac('sha256',$id2.'|100000|PAID',$sign);
 ck($e->mockQris($id2,100000,'PAID',str_repeat('0',64))['result']==='SIGNATURE_DENIED','invalid QRIS signature denied');ck($e->mockQris($id2,90000,'PAID',hash_hmac('sha256',$id2.'|90000|PAID',$sign))['result']==='QRIS_DENIED','wrong amount denied');ck($e->mockQris($id2,100000,'PAID',$sig)['result']==='ACCESS_LINK'&&$e->mockQris($id2,100000,'PAID',$sig)['result']==='ALREADY_SETTLED','signed mock QRIS settle once');
 $pending=$e->ingest(upd(25,$h,'BELI'))['order'];$e->ingest(upd(26,$h,'SETUJU MATERI HARIAN'));ck($e->daily($h,true)['result']==='UNCERTAIN_NO_RETRY'&&$e->daily($h)['result']==='DUPLICATE_OR_INVALID','ambiguous delivery never retried');
 ck($e->publish(100)&&!$e->publish(100),'channel publishing idempotency simulation');$r=$e->advance(86400);ck($r['deleted']===2&&$r['expired']===1&&$e->state()['orders'][$pending]['status']==='EXPIRED','24h expiry and pending order expiry');
 $e->advance(30*86400);ck(count($e->library($token))===0,'30-day magic link expiry');
 unset($e);$e=new E($path,$cat,$sign);ck($e->ingest(upd(1,$a,'Halo'))['result']==='DUPLICATE_UPDATE','database persists dedup across reopen');$e->stop();ck($e->ingest(upd(27,$a,'Halo'))['result']==='EMERGENCY_HOLD'&&$e->broadcast('after-stop')===0&&!$e->publish(101),'emergency stop');
 $s=$e->state();$events=count($s['events']);unset($e,$s);
 ck(DB::table('bp_member')->count()===$before['members']&&DB::table('bp_pilot_delivery')->count()===$before['deliveries'],'actual pilot member and delivery tables unchanged');
 $report=['passed'=>true,'catalog'=>365,'synthetic_events'=>$events,'tests'=>'BOT_PARITY_CORE','actual_sent'=>0,'actual_payments'=>0,'actual_members_changed'=>0,'live_locked'=>true,'checked_at'=>gmdate(DATE_ATOM)];
 $out='/pilot-private/legacy-members/bot-parity-report.json';$tmp=$out.'.tmp';$body=json_encode($report,JSON_THROW_ON_ERROR);if(is_link($out)||is_link($tmp)||file_put_contents($tmp,$body,LOCK_EX)!==strlen($body)||!chmod($tmp,0600)||!rename($tmp,$out))throw new RuntimeException('REPORT_WRITE');
 echo 'BP_BOT_PARITY_PASS '.json_encode($report,JSON_THROW_ON_ERROR)."\n";
}finally{unset($e);foreach(glob($dir.'/*')?:[] as $p)@unlink($p);@rmdir($dir);}
