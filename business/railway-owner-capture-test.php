<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'||getenv('BP_OWNER_CAPTURE_TEST')!=='1')exit(1);
require '/var/www/html/vendor/autoload.php';
$app=require '/var/www/html/bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use App\Support\Business\{OwnerCapture,RuntimeGuard,CentralProductDrafts,BotMenu,Onboarding};
use App\Http\{BusinessTelegramWebhook,OwnerCaptureAdmin};
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
function ck(bool $ok,string $label):void{if(!$ok)throw new RuntimeException($label);echo "PASS $label\n";}
function deny(callable $f,int $status,string $label):void{try{$f();}catch(HttpExceptionInterface $e){ck($e->getStatusCode()===$status,$label);return;}throw new RuntimeException($label);}
function uid():string{return (string)Str::uuid();}
function token(array $link):string{parse_str(parse_url($link['url'],PHP_URL_QUERY),$q);return $q['start'];}
function update(string $token,int $user=10001,string $type='private',bool $isBot=false):array{return ['update_id'=>123,'message'=>['from'=>['id'=>$user,'is_bot'=>$isBot,'username'=>'fixture_user'],'chat'=>['id'=>$user,'type'=>$type],'text'=>'/start '.$token]];}
function webhook(string $bot,string $secret,array $u):int{
 $req=\Illuminate\Http\Request::create('/business/telegram/'.$bot,'POST',[],[],[],['HTTP_X_TELEGRAM_BOT_API_SECRET_TOKEN'=>$secret,'CONTENT_TYPE'=>'application/json'],json_encode($u,JSON_THROW_ON_ERROR));
 return (new BusinessTelegramWebhook())($req,$bot)->getStatusCode();
}
$level=0;$failed=false;
try{
 ck(RuntimeGuard::check('bp_web'),'isolated database and LIVE OFF');
 ck(OwnerCapture::ready(),'capture schema ready');
 $before=DB::table('bp_owner_capture')->count();$level=DB::transactionLevel();DB::beginTransaction();
 $s=bin2hex(random_bytes(7));$ta=uid();$tb=uid();$botA=(string)random_int(200000000000,400000000000);$botB=(string)random_int(500000000000,900000000000);$secretA=bin2hex(random_bytes(32));$secretB=bin2hex(random_bytes(32));
 $a=CentralProductDrafts::createBusiness(['name'=>'Fixture A','slug'=>'fixture-'.$s.'-a','kind'=>'PARTNER','days'=>365]);
 $b=CentralProductDrafts::createBusiness(['name'=>'Fixture B','slug'=>'fixture-'.$s.'-b','kind'=>'PARTNER','days'=>365,'owner_id'=>'10002']);
 foreach([[$a,$ta,$botA,$secretA,'a'],[$b,$tb,$botB,$secretB,'b']] as [$biz,$bot,$tg,$sec,$suffix])DB::table('bp_bot')->insert(['id'=>$bot,'business_id'=>$biz,'telegram_bot_id'=>$tg,'username'=>'fixture'.$s.$suffix.'bot','status'=>'VERIFIED','connection_state'=>'CONNECTED','webhook_secret_hash'=>hash('sha256',$sec)]);
 config(['business.connection_enabled'=>true,'business.origin'=>'https://pebisnis-v3-web-staging.up.railway.app','business.new_bot_ids'=>$botA.','.$botB,'business.protected_bot_ids'=>'','business.menu_preview'=>false,'business.price_preview'=>false,'business.cs_preview'=>false]);
 ck(OwnerCapture::enabled(),'synthetic allowlisted bot gate');
 deny(fn()=>OwnerCapture::issue($a,$tb),409,'cross business issue rejected');
 $link=OwnerCapture::issue($a,$ta);$t=token($link);$row=DB::table('bp_owner_capture')->where('id',$link['id'])->first();
 ck(strlen($t)===47&&$row->token_hash===hash('sha256',$t)&&$row->token_hash!==$t,'256-bit link stored as hash');
 ck($row->status==='PENDING'&&$row->expected_user_id===null,'unknown owner can request ID');
 deny(fn()=>OwnerCapture::approve($a,$link['id'],'10001'),409,'approval before claim denied');
 ck(!OwnerCapture::claim($tb,$secretB,update($t)),'wrong business bot cannot claim');
 deny(fn()=>webhook($ta,$secretB,update($t)),403,'wrong webhook secret rejected');
 ck(!OwnerCapture::claim($ta,$secretA,update($t,10001,'group')),'group claim denied');
 ck(!OwnerCapture::claim($ta,$secretA,update($t,10001,'private',true)),'bot actor denied');
 $invalid=update($t);$invalid['message']['chat']['id']=10002;ck(!OwnerCapture::claim($ta,$secretA,$invalid),'mismatched private chat denied');
 ck(webhook($ta,$secretA,update($t))===200,'webhook receives private START');
 $row=DB::table('bp_owner_capture')->where('id',$link['id'])->first();
 ck($row->status==='CLAIMED'&&(string)$row->claimed_user_id==='10001'&&$row->claimed_username==='fixture_user','ID automatically captured pending approval');
 ck(!DB::table('bp_owner')->where('business_id',$a)->exists(),'no owner created on claim');
 $bot=DB::table('bp_bot')->where('id',$ta)->first();$biz=DB::table('bp_business')->where('id',$a)->first();
 ck(BotMenu::role($bot,$biz,null,10001)==='CUSTOMER','claim alone cannot use owner menu');
 ck(!OwnerCapture::claim($ta,$secretA,update($t)),'one-time link replay rejected');
 deny(fn()=>OwnerCapture::approve($b,$link['id'],'10001'),409,'cross tenant approval denied');
 deny(fn()=>OwnerCapture::approve($a,$link['id'],'10002'),409,'wrong claimed user approval denied');
 $data=OwnerCapture::data($a);
 ck($data['captures']->count()===1&&$data['captures']->first()->display_status==='CLAIMED'&&!str_contains(json_encode($data),$t),'admin status omits raw token');
 $app['session']->driver()->start();$app['view']->share('errors',new \Illuminate\Support\ViewErrorBag());
 $html=view('business.owner-capture',$data+['captureLink'=>null])->render();ck(str_contains($html,'SETUJUI OWNER')&&str_contains($html,'10001')&&!str_contains($html,$t),'claimed state view renders');
 OwnerCapture::approve($a,$link['id'],'10001');
 $o=DB::table('bp_owner')->where('business_id',$a)->first();
 ck($o&&$o->verified_at!==null&&BotMenu::role($bot,$biz,$o,10001)==='OWNER','explicit approval activates verified owner role');
 ck(DB::table('bp_business')->where('id',$a)->value('status')==='DRAFT','business stays draft after approval');
 deny(fn()=>OwnerCapture::approve($a,$link['id'],'10001'),409,'approval replay denied');
 deny(fn()=>OwnerCapture::issue($a,$ta),409,'verified owner replacement blocked');
 $l1=OwnerCapture::issue($b,$tb);$l2=OwnerCapture::issue($b,$tb);
 ck(DB::table('bp_owner_capture')->where('id',$l1['id'])->value('status')==='REVOKED','new link revokes old pending link');
 ck(!OwnerCapture::claim($tb,$secretB,update(token($l1),10002)),'revoked link blocked');
 ck(!OwnerCapture::claim($tb,$secretB,update(token($l2),10001)),'preassigned ID mismatch blocked');
 DB::table('bp_owner_capture')->where('id',$l2['id'])->update(['expires_at'=>now('UTC')->subMinute()]);
 ck(!OwnerCapture::claim($tb,$secretB,update(token($l2),10002)),'expired link blocked');
 $l3=OwnerCapture::issue($b,$tb);ck(OwnerCapture::claim($tb,$secretB,update(token($l3),10002)),'preassigned matching ID captured');
 ck(DB::table('bp_owner')->where('business_id',$b)->whereNull('verified_at')->exists(),'assigned ID remains unverified');
 DB::table('bp_owner_capture')->where('id',$l3['id'])->update(['approval_expires_at'=>now('UTC')->subMinute()]);
 deny(fn()=>OwnerCapture::approve($b,$l3['id'],'10002'),409,'expired approval blocked');
 $l4=OwnerCapture::issue($b,$tb);$data=OwnerCapture::data($b);$html=view('business.owner-capture',$data+['captureLink'=>$l4['url']])->render();
 ck(str_contains($html,'Salin Link')&&str_contains($html,token($l4)),'private link copy UI renders');
 OwnerCapture::revoke($b,$l4['id']);ck(!OwnerCapture::claim($tb,$secretB,update(token($l4),10002)),'manual cancellation blocks claim');
 $old=Onboarding::issue($b,$tb,'10002');parse_str(parse_url($old,PHP_URL_QUERY),$q);
 ck(webhook($tb,$secretB,update($q['start'],10002))===200&&DB::table('bp_owner')->where('business_id',$b)->whereNull('verified_at')->exists(),'legacy webhook cannot bypass approval');
 $routes=collect(app('router')->getRoutes()->getRoutes())->map(fn($r)=>$r->uri());ck(!$routes->contains('admin/onboarding/invite'),'legacy invite route removed');
 $req=\Illuminate\Http\Request::create('/admin/mitra/'.$b.'/user-id','GET');$req->setLaravelSession($app['session']->driver());
 deny(fn()=>(new OwnerCaptureAdmin())->page($req,$b),403,'anonymous status denied');
 deny(fn()=>(new OwnerCaptureAdmin())->issue($req,$b),403,'anonymous issue denied');
 deny(fn()=>(new OwnerCaptureAdmin())->approve($req,$b,$l4['id']),403,'anonymous approval denied');
 DB::rollBack();ck(DB::table('bp_owner_capture')->count()===$before&&!DB::table('bp_business')->whereIn('id',[$a,$b])->exists(),'fixtures rolled back');
}catch(Throwable $e){$failed=true;echo 'FAIL '.($e instanceof RuntimeException?$e->getMessage():get_class($e)).' at '.basename($e->getFile()).':'.$e->getLine()."\n";}
finally{while(DB::transactionLevel()>$level)DB::rollBack();}
if($failed)exit(1);echo "BP_OWNER_CAPTURE_PASS: one-time scoped claim, approval gate, rollback, LIVE OFF\n";
