<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'||getenv('BP_PILOT_TEST')!=='1')exit(1);
require '/var/www/html/vendor/autoload.php';
$app=require '/var/www/html/bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\{DB,Http};
use Illuminate\Support\Str;
use App\Support\Business\{RuntimeGuard,PartnerProfile,OwnerCapture,PilotReadiness as P,PilotRuntimeGuard as G,CentralContent};
use App\Http\{BusinessTelegramWebhook,PilotAdmin};
function ck(bool $ok,string $label):void{if(!$ok)throw new RuntimeException($label);echo 'PASS '.$label."\n";}
$level=0;$failed=false;
try{
 ck(RuntimeGuard::check('bp_web'),'sandbox identity locked');
 $env=getenv();ck(!G::configuration($env),'sandbox cannot become pilot');
 $e=['APP_ENV'=>'business-pilot','DB_DATABASE'=>'pebisnis_business_pilot','DB_USERNAME'=>'bp_pilot_web','APP_DEBUG'=>'false','BUSINESS_SEND_LIVE'=>'0','BUSINESS_PAYMENT_LIVE'=>'0','BP_PILOT_PREFLIGHT'=>'1','BP_PILOT_INSTANCE_ID'=>str_repeat('a',64),'BP_PILOT_BUSINESS_ID'=>(string)Str::uuid(),'BP_PILOT_BOT_ID'=>(string)Str::uuid()];
 ck(G::configuration($e),'separate pilot configuration contract');
 ck(!G::configuration(array_replace($e,['DB_DATABASE'=>'pebisnis_business_dev'])),'pilot rejects sandbox database');
 ck(!G::configuration(array_replace($e,['DB_USERNAME'=>'bp_web'])),'pilot rejects sandbox account');
 ck(!G::configuration(array_replace($e,['BUSINESS_SEND_LIVE'=>'1']))&&!G::configuration(array_replace($e,['BUSINESS_PAYMENT_LIVE'=>'1'])),'pilot flags fail closed');
 ck(!G::maySend()&&!G::mayCharge(),'no production transport available');
 $before=CentralContent::inventory();$baseline=DB::table('bp_business')->count();
 $level=DB::transactionLevel();DB::beginTransaction();$s=bin2hex(random_bytes(6));$base=['contact_name'=>'Fixture','days'=>365];
 $center=PartnerProfile::save(null,$base+['kind'=>'FIRST_PARTY','name'=>'Pilot center '.$s,'slug'=>'pilot-'.$s.'-c']);
 $partner=PartnerProfile::save(null,$base+['kind'=>'PARTNER','name'=>'Pilot partner '.$s,'slug'=>'pilot-'.$s.'-p']);
 $a=(string)Str::uuid();$b=(string)Str::uuid();$ta=random_int(200000000000,400000000000);$tb=random_int(500000000000,800000000000);$sa=bin2hex(random_bytes(32));$sb=bin2hex(random_bytes(32));
 foreach([[$center,$a,$ta,$sa,'a'],[$partner,$b,$tb,$sb,'b']] as [$biz,$bot,$tg,$sec,$suffix])DB::table('bp_bot')->insert(['business_id'=>$biz,'id'=>$bot,'telegram_bot_id'=>$tg,'username'=>'fixture'.$s.$suffix.'bot','status'=>'VERIFIED','connection_state'=>'CONNECTED','webhook_secret_hash'=>hash('sha256',$sec)]);
 config(['business.connection_enabled'=>true,'business.origin'=>'https://pebisnis-v3-web-staging.up.railway.app','business.new_bot_ids'=>$ta.','.$tb,'business.protected_bot_ids'=>'','business.menu_preview'=>true,'business.cs_preview'=>false]);
 Http::preventStrayRequests();Http::fake(function(){throw new RuntimeException('Outbound forbidden');});
 ck(P::scope($center,$a)===null,'unverified owner denied');
 foreach([[$center,$a,$sa,10001],[$partner,$b,$sb,10002]] as [$biz,$bot,$secret,$uid]){
  $link=OwnerCapture::issue($biz,$bot);parse_str(parse_url($link['url'],PHP_URL_QUERY),$q);
  $u=['update_id'=>1,'message'=>['from'=>['id'=>$uid,'is_bot'=>false],'chat'=>['id'=>$uid,'type'=>'private'],'text'=>'/start '.$q['start']]];
  $r=\Illuminate\Http\Request::create('/business/telegram/'.$bot,'POST',[],[],[],['HTTP_X_TELEGRAM_BOT_API_SECRET_TOKEN'=>$secret,'CONTENT_TYPE'=>'application/json'],json_encode($u));(new BusinessTelegramWebhook())($r,$bot);OwnerCapture::approve($biz,$link['id'],(string)$uid);
 }
 ck(P::scope($center,$a)?->id===$a,'verified first-party pilot eligible for preflight');
 ck(P::scope($partner,$b)===null,'partner pilot denied');
 ck(P::scope($center,$b)===null,'foreign bot denied');
 ck(P::scope($center,null)===null,'missing bot denied');
 ck(P::scope("invalid",$a)===null,'invalid business denied');
 $report=P::report($center,$a);ck($report['pilot_scope_verified']&&$report['central_available']===$before['available']&&!$report['send_live']&&!$report['payment_live'],'actual scoped readiness metrics, live locked');
 $no=P::report($center,$b);ck(!$no['pilot_scope_verified']&&array_sum($no['queues'])===0,'no foreign queue metrics');
 ck(!array_key_exists('bot_token',$report)&&!str_contains(json_encode($report),$sa),'monitor excludes secret');
 DB::table('bp_owner')->where(['business_id'=>$center,'telegram_user_id'=>10001])->update(['revoked_at'=>now('UTC')]);ck(P::scope($center,$a)===null,'revoked owner denied');
 $app['session']->driver()->start();$app['view']->share('errors',new \Illuminate\Support\ViewErrorBag());$html=view('business.pilot-readiness',['report'=>$report,'centers'=>collect()])->render();ck(str_contains($html,'PILOT PRECHECK')&&str_contains($html,'LIVE OFF'),'admin readiness render');
 $r=\Illuminate\Http\Request::create('/admin/pilot','GET');$r->setLaravelSession($app['session']->driver());try{(new PilotAdmin())->page($r);throw new RuntimeException('anonymous allowed');}catch(\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $x){ck($x->getStatusCode()===403,'anonymous pilot page denied');}
 ck(Http::recorded()->isEmpty(),'zero outbound');
 DB::rollBack();ck(DB::table('bp_business')->count()===$baseline&&CentralContent::inventory()===$before,'fixtures rolled back');
}catch(Throwable $x){$failed=true;echo 'FAIL '.($x instanceof RuntimeException&&!($x instanceof \Illuminate\Database\QueryException)?$x->getMessage():get_class($x)).' at '.basename($x->getFile()).':'.$x->getLine()."\n";}
finally{while(DB::transactionLevel()>$level)DB::rollBack();}
if($failed)exit(1);echo "BP_PILOT_TEST_PASS: independent configuration and first-party preflight scope; no transport; rollback; LIVE OFF\n";
