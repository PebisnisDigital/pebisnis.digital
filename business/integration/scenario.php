<?php
declare(strict_types=1);
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use App\Http\BusinessAdmin;
use App\Support\Business\{RuntimeGuard,LicenseSandbox,SandboxPayments,SandboxScheduler,SandboxReports,PricePreview,CentralCs,Onboarding};
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
require '/var/www/html/vendor/autoload.php';
$app=require '/var/www/html/bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
set_exception_handler(static function(\Throwable $e):void{
 fwrite(STDERR,'Integration failure: '.get_class($e).' at '.basename($e->getFile()).':'.$e->getLine()."\n");
 if($e instanceof \Error && preg_match('/^Class "[A-Za-z0-9_\\\\]+" not found$/D',$e->getMessage()))fwrite(STDERR,$e->getMessage()."\n");
 if($e instanceof \RuntimeException && !($e instanceof \Illuminate\Database\QueryException))fwrite(STDERR,$e->getMessage()."\n");
 if($e instanceof \Illuminate\Database\QueryException)fwrite(STDERR,'SQLSTATE '.($e->errorInfo[0]??'unknown').' driver code '.($e->errorInfo[1]??'unknown')."\n");
 exit(1);
});
if(PHP_SAPI!=='cli'||getenv('BP_CI_FIXTURE')!=='1'||getenv('DB_HOST')!=='bp-ci-db')throw new RuntimeException('Isolated fixture only: CLI/env');
if(!RuntimeGuard::check('bp_web'))throw new RuntimeException('Isolated fixture only: database runtime guard');
if(!BusinessAdmin::ready())throw new RuntimeException('Isolated fixture only: admin readiness');
$n=0;function ck(bool $v,string $label):void{global $n;if(!$v)throw new RuntimeException('FAIL '.$label);$n++;echo "PASS $label\n";}
function reject(callable $f,int $code,string $label):void{try{$f();}catch(HttpExceptionInterface $e){ck($e->getStatusCode()===$code,$label);return;}throw new RuntimeException('Expected rejection '.$label);}
function uid():string{return (string)Str::uuid();}
$c='5ce08925-d516-4d72-a2ee-10ca7a6dd301';$a=uid();$b=uid();$ta=uid();$tb=uid();$secret=bin2hex(random_bytes(32));$secretB=bin2hex(random_bytes(32));$at=now('UTC');
foreach([[$a,$ta,1000000001,'Alpha',$secret],[$b,$tb,1000000002,'Beta',$secretB]] as [$biz,$bot,$id,$name,$sec]){
 DB::table('bp_business')->insert(['id'=>$biz,'slug'=>'fixture-'.strtolower($name),'name'=>'Fixture '.$name,'kind'=>'PARTNER']);
 DB::table('bp_license')->insert(['business_id'=>$biz,'catalog_id'=>$c,'starts_at'=>$at,'expires_at'=>$at->copy()->addDays(30)]);
 DB::table('bp_bot')->insert(['id'=>$bot,'business_id'=>$biz,'telegram_bot_id'=>$id,'username'=>'Fixture'.$name.'Bot','webhook_secret_hash'=>hash('sha256',$sec),'status'=>'VERIFIED','connection_state'=>'CONNECTED']);
 Onboarding::assign($biz,'10001');
 $url=Onboarding::issue($biz,$bot,'10001');parse_str(parse_url($url,PHP_URL_QUERY),$q);
 $u=['update_id'=>1,'message'=>['from'=>['id'=>10001,'is_bot'=>false],'chat'=>['id'=>10001,'type'=>'private'],'text'=>'/start '.$q['start']]];
 ck(Onboarding::claim($bot,$sec,$u)==='VERIFIED_DRAFT','owner verification '.$name);
 ck(Onboarding::claim($bot,$sec,$u)!=='VERIFIED_DRAFT','invite replay rejected '.$name);
}
function update(int $id,int $user,string $text):array{return ['update_id'=>$id,'message'=>['message_id'=>$id,'from'=>['id'=>$user,'is_bot'=>false,'first_name'=>'Fixture'],'chat'=>['id'=>$user,'type'=>'private'],'text'=>$text]];}
ck(PricePreview::process($ta,$secret,update(2,10001,'/harga IDR 150000 75000 7')),'price draft');
$p=DB::table('bp_menu_preview')->where(['business_id'=>$a,'bot_id'=>$ta,'mode'=>'OWNER'])->first();
$payload=json_decode($p->payload,true);$callback=$payload['reply_markup']['inline_keyboard'][0][0]['callback_data'];
$u=['update_id'=>3,'callback_query'=>['from'=>['id'=>10001,'is_bot'=>false],'message'=>['from'=>['id'=>1000000001,'is_bot'=>true],'chat'=>['type'=>'private','id'=>10001]],'data'=>$callback]];
PricePreview::process($ta,$secret,$u);PricePreview::process($ta,$secret,$u);
$o=DB::table('bp_offer')->where('business_id',$a)->first();ck(DB::table('bp_price')->where('business_id',$a)->count()===1,'price revision dedup');
PricePreview::process($tb,$secretB,$u);ck(DB::table('bp_price')->where('business_id',$b)->count()===0,'cross bot price denied');
LicenseSandbox::plan('Fixture 2 days',2,10000);$plan=DB::table('bp_sb_license_plan')->value('id');
foreach([$a,$b] as $biz){$id=uid();LicenseSandbox::checkout($biz,$c,$plan,$id);LicenseSandbox::settle($biz,$c,$id);LicenseSandbox::settle($biz,$c,$id);}
$order=uid();SandboxPayments::checkout($a,$o->id,$order);SandboxPayments::checkout($a,$o->id,$order);
$row=DB::table('bp_sandbox_order')->where(['business_id'=>$a,'id'=>$order])->first();
ck((int)$row->amount===75000&&DB::table('bp_sandbox_order')->count()===1,'checkout snapshot dedup');
reject(fn()=>SandboxPayments::checkout($b,$o->id,uid()),404,'cross business checkout rejected');
reject(fn()=>SandboxPayments::settle($b,$order),404,'cross business settlement rejected');
SandboxScheduler::fixture($a,$ta,$c,$row->buyer_id,'VERIFIED_MEMBER',85,true);
SandboxScheduler::fixture($b,$tb,$c,null,'NEW',0,true);
SandboxScheduler::fixture($a,$ta,$c,null,'UNKNOWN',null,true);
ck(SandboxScheduler::tick($a,0,true)['retried']===2,'retry episode and followup');
ck(SandboxScheduler::tick($a,4)['sent']===0,'retry waits');
ck(SandboxScheduler::tick($a,1)['sent']===2,'retry successful');
ck((int)DB::table('bp_sb_schedule')->where('buyer_id',$row->buyer_id)->value('last_completed')===86,'legacy resumes EPS086');
ck(SandboxScheduler::tick($a,0)['sent']===0,'no duplicate delivery');
ck(DB::table('bp_sb_job')->where('business_id',$b)->count()===0,'scheduler tenant isolation');
ck(SandboxScheduler::tick($b,0)['sent']===1,'new buyer EPS001');
$token=SandboxPayments::settle($a,$order);ck(is_string($token)&&SandboxPayments::settle($a,$order)===null,'settlement idempotent');
ck(DB::table('bp_sandbox_ledger')->count()===1,'single ledger');
$grant=SandboxPayments::redeem($token);ck(is_array($grant)&&SandboxPayments::redeem($token)===null,'magic token one-time');
ck(SandboxPayments::library($grant)!==null&&SandboxPayments::library(array_replace($grant,['business_id'=>$b]))===null,'library tenant isolation');
$token2=SandboxPayments::reissue($a,$order);ck(SandboxPayments::library($grant)===null,'reissue invalidates old grant');$grant=SandboxPayments::redeem($token2);
$r=SandboxScheduler::tick($a,1440);ck($r['sent']===0&&$r['deleted']===2,'paid stops future sends; deletes existing parts');
LicenseSandbox::suspend($a,$c,true);reject(fn()=>SandboxPayments::checkout($a,$o->id,uid()),409,'license blocks new sale');
ck(SandboxPayments::library($grant)!==null,'paid access retained despite suspension');
LicenseSandbox::suspend($a,$c,false);SandboxScheduler::tick($a,1440);ck(SandboxPayments::library($grant)!==null,'paid access retained despite expiry');
ck(CentralCs::receive($ta,$secret,update(4,10002,'Fixture question A')),'CS inbound A');
ck(CentralCs::receive($ta,$secret,update(4,10002,'Fixture question A')),'CS replay handled');
ck(CentralCs::receive($tb,$secretB,update(4,10002,'Fixture question B')),'CS inbound B');
ck(DB::table('bp_cs_message')->count()===2,'CS dedup per bot');
$t=DB::table('bp_cs_thread')->where('business_id',$a)->first();
reject(fn()=>CentralCs::simulateReply($b,$tb,$t->id,uid(),'Wrong scope'),409,'CS cross tenant route denied');
$rid=uid();CentralCs::simulateReply($a,$ta,$t->id,$rid,'Fixture reply');CentralCs::simulateReply($a,$ta,$t->id,$rid,'Fixture reply');
ck(DB::table('bp_cs_message')->where('direction','OUT')->where('delivery','SIMULATED')->count()===1,'CS simulated reply dedup');
CentralCs::status($a,$ta,$t->id,'CLOSED');CentralCs::receive($ta,$secret,update(5,10002,'Fixture reopened'));
ck(DB::table('bp_cs_thread')->where('id',$t->id)->value('status')==='OPEN','CS reopen');
$rep=SandboxReports::build($a,'daily',new DateTimeImmutable('now',new DateTimeZone('UTC')));
ck($rep['paid']===1&&$rep['money'][0]['total']==='75000','report scoped ledger');
ck(SandboxReports::build($b,'daily',new DateTimeImmutable('now',new DateTimeZone('UTC')))['paid']===0,'report tenant isolation');
ck(DB::table('bp_member')->count()===0,'no real member writes');
require __DIR__.'/http.php';
echo "INTEGRATION CHECKS PASS: $n\n";
