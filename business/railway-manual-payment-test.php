<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'||getenv('BP_MANUAL_PAYMENT_TEST')!=='1')exit(1);
require '/var/www/html/vendor/autoload.php';
$app=require '/var/www/html/bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\{DB,Http};
use Illuminate\Support\Str;
use App\Support\Business\{RuntimeGuard,PartnerProfile,PriceSchedule,SingleProduct,OwnerCapture,ManualPayment as M};
use App\Http\{BusinessTelegramWebhook,ManualPaymentAdmin,ManualPaymentPublic};
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
function ck(bool $ok,string $label):void{if(!$ok)throw new RuntimeException($label);echo "PASS $label\n";}
function deny(callable $f,int $status,string $label):void{try{$f();}catch(HttpExceptionInterface $e){ck($e->getStatusCode()===$status,$label);return;}throw new RuntimeException($label);}
function mpMessage(int $n,int $uid,string $s):array{return ['update_id'=>$n,'message'=>['message_id'=>$n,'from'=>['id'=>$uid,'is_bot'=>false],'chat'=>['id'=>$uid,'type'=>'private'],'text'=>$s]];}
function mpCallback(int $n,int $uid,int $bot,string $s):array{return ['update_id'=>$n,'callback_query'=>['from'=>['id'=>$uid,'is_bot'=>false],'message'=>['from'=>['id'=>$bot,'is_bot'=>true],'chat'=>['id'=>$uid,'type'=>'private']],'data'=>$s]];}
function mpHook(string $bot,string $secret,array $u):int{$r=\Illuminate\Http\Request::create('/business/telegram/'.$bot,'POST',[],[],[],['HTTP_X_TELEGRAM_BOT_API_SECRET_TOKEN'=>$secret,'CONTENT_TYPE'=>'application/json'],json_encode($u));return (new BusinessTelegramWebhook())($r,$bot)->getStatusCode();}
function mpPreview(string $biz,string $bot):array{return json_decode(DB::table('bp_menu_preview')->where(['business_id'=>$biz,'bot_id'=>$bot,'mode'=>'OWNER'])->value('payload'),true,512,JSON_THROW_ON_ERROR);}
function mpImage(int $color):string{$im=imagecreatetruecolor(200,100);imagefill($im,0,0,imagecolorallocate($im,$color,20,30));ob_start();imagepng($im);$raw=ob_get_clean();imagedestroy($im);return $raw;}
$level=0;$failed=false;
try{
 ck(RuntimeGuard::check('bp_web')&&M::ready(),'isolated schema and LIVE OFF');
 $before=DB::table('bp_manual_invoice')->count();$level=DB::transactionLevel();DB::beginTransaction();
 $s=bin2hex(random_bytes(6));$a=PartnerProfile::save(null,['name'=>'Synthetic A','slug'=>'fixture-'.$s.'-a','kind'=>'PARTNER','contact_name'=>'Owner A','initial_price'=>150000,'days'=>365]);$b=PartnerProfile::save(null,['name'=>'Synthetic B','slug'=>'fixture-'.$s.'-b','kind'=>'PARTNER','contact_name'=>'Owner B','initial_price'=>200000,'days'=>365]);
 $ta=(string)Str::uuid();$tb=(string)Str::uuid();$tgA=random_int(200000000000,400000000000);$tgB=random_int(500000000000,900000000000);$sa=bin2hex(random_bytes(32));$sb=bin2hex(random_bytes(32));
 foreach([[$a,$ta,$tgA,$sa,'a'],[$b,$tb,$tgB,$sb,'b']] as [$biz,$bot,$tg,$secret,$suffix])DB::table('bp_bot')->insert(['id'=>$bot,'business_id'=>$biz,'telegram_bot_id'=>$tg,'username'=>'fixture'.$s.$suffix.'bot','status'=>'VERIFIED','connection_state'=>'CONNECTED','webhook_secret_hash'=>hash('sha256',$secret)]);
 config(['business.connection_enabled'=>true,'business.origin'=>'https://pebisnis-v3-web-staging.up.railway.app','business.new_bot_ids'=>$tgA.','.$tgB,'business.protected_bot_ids'=>'','business.menu_preview'=>true,'business.price_preview'=>true,'business.cs_preview'=>false,'business.payment_sandbox'=>true,'business.license_sandbox'=>false]);
 $outbound=0;Http::preventStrayRequests();Http::fake(function()use(&$outbound){$outbound++;throw new RuntimeException('outbound forbidden');});
 $d=M::bankDraft($a,null,null,['bank_name'=>'Test Bank A','bank_holder'=>'Fixture A','bank_account'=>'1234567890']);
 ck(M::bank($a)['masked']===null&&$d['masked']==='••••7890','bank draft preview masked');
 deny(fn()=>M::bankConfirm($b,null,null,$d['nonce']),409,'foreign bank draft denied');
 M::bankConfirm($a,null,null,$d['nonce']);ck(M::bank($a)['masked']==='••••7890','bank confirms');
 deny(fn()=>M::bankConfirm($a,null,null,$d['nonce']),409,'bank nonce replay denied');
 $enc=DB::table('bp_partner_profile')->where('business_id',$a)->value('bank_account_encrypted');ck(!str_contains($enc,'1234567890')&&PartnerProfile::secret($a,'bank_account',$enc)==='1234567890','bank account encrypted and bound');
 deny(fn()=>M::issue($a,null,null,'first'),409,'initial profile price not a confirmed quote');
 foreach([[$a,150000],[$b,200000]] as [$biz,$amount]){$p=PriceSchedule::draft($biz,null,null,['currency'=>'IDR','normal'=>$amount]);PriceSchedule::confirm($biz,null,null,'IDR',$p['nonce']);}
 $d=M::bankDraft($b,null,null,['bank_name'=>'Test Bank B','bank_holder'=>'Fixture B','bank_account'=>'1234561111']);M::bankConfirm($b,null,null,$d['nonce']);ck(M::bank($b)['masked']==='••••1111','independent bank account');
 $i=M::issue($a,null,null,'first');$r=M::invoice($i['id']);ck($r->amount==150000&&$r->status==='WAITING_PROOF'&&$r->catalog_id===SingleProduct::ID,'invoice snapshots confirmed central product price');
 ck(M::issue($a,null,null,'first')===['id'=>$i['id'],'token'=>null],'request idempotency');
 ck($r->token_hash===hash('sha256',$i['token'])&&!str_contains($r->bank_snapshot,'1234567890'),'token hashed and account masked');
 deny(fn()=>M::buyer($i['id'],str_repeat('0',64)),404,'wrong buyer token denied');
 $p=PriceSchedule::draft($a,null,null,['currency'=>'IDR','normal'=>180000]);PriceSchedule::confirm($a,null,null,'IDR',$p['nonce']);ck(M::invoice($i['id'])->amount==150000,'invoice amount immutable');
 deny(fn()=>M::submit($i['id'],$i['token'],'TEST-001','bad file'),422,'invalid image denied');
 $raw=mpImage(11);M::submit($i['id'],$i['token'],'TEST-001',$raw);$r=M::invoice($i['id']);ck($r->status==='PENDING'&&$r->proof_encrypted!==null,'proof moves invoice to pending');
 $img=M::image($r);$dim=getimagesizefromstring($img);ck($dim[0]===200&&$dim[1]===100&&$dim[2]===IMAGETYPE_JPEG&&!str_contains($r->proof_encrypted,base64_encode($img)),'encrypted normalized proof preserves dimensions');
 deny(fn()=>M::submit($i['id'],$i['token'],'TEST-001',$raw),409,'repeat upload denied');
 $j=M::issue($a,null,null,'second');ck(M::invoice($j['id'])->amount==180000,'new invoice gets revised price');
 deny(fn()=>M::submit($j['id'],$j['token'],'TEST-002',$raw),409,'duplicate proof denied within business');
 deny(fn()=>M::submit($j['id'],$j['token'],'test-001',mpImage(22)),409,'duplicate reference denied within business');
 $k=M::issue($b,null,null,'first');M::submit($k['id'],$k['token'],'TEST-001',$raw);ck(M::invoice($k['id'])->status==='PENDING','dedupe isolated per business');
 deny(fn()=>M::decide($b,null,null,$i['id'],'APPROVED'),409,'foreign invoice decision denied');
 deny(fn()=>M::decide($a,null,null,$j['id'],'APPROVED'),409,'cannot approve without proof');
 M::decide($b,null,null,$k['id'],'REJECTED');ck(M::invoice($k['id'])->status==='REJECTED'&&M::invoice($k['id'])->access_state==='LOCKED','admin rejection locks access');
 deny(fn()=>M::decide($b,null,null,$k['id'],'APPROVED'),409,'rejected invoice cannot be approved again');
 mpHook($ta,$sa,mpMessage(1,10001,'/rekening Test Bank|Owner|1234562222'));ck(M::bank($a)['masked']==='••••7890','customer bank command denied');
 $link=OwnerCapture::issue($a,$ta);parse_str(parse_url($link['url'],PHP_URL_QUERY),$q);mpHook($ta,$sa,mpMessage(2,10001,'/start '.$q['start']));mpHook($ta,$sa,mpMessage(3,10001,'/invoice'));ck(M::rows($a)->count()===2,'unapproved owner invoice denied');
 OwnerCapture::approve($a,$link['id'],'10001');
 mpHook($ta,$sa,mpMessage(4,10001,'/rekening Test Bank A|Fixture Owner|1234562222'));$p=mpPreview($a,$ta);$nonce=$p['reply_markup']['inline_keyboard'][0][0]['callback_data'];ck(str_starts_with($nonce,'bp:bank:')&&!str_contains($p['text'],'1234562222'),'owner bank preview masked');
 mpHook($ta,$sa,mpCallback(5,20001,$tgA,$nonce));ck(M::bank($a)['masked']==='••••7890','customer confirmation denied');
 mpHook($ta,$sa,mpCallback(6,10001,$tgB,$nonce));ck(M::bank($a)['masked']==='••••7890','wrong bot callback denied');
 mpHook($ta,$sa,mpCallback(7,10001,$tgA,$nonce));ck(M::bank($a)['masked']==='••••2222'&&M::bank($b)['masked']==='••••1111','owner confirms only own bank');
 ck(json_decode(M::invoice($i['id'])->bank_snapshot,true)['masked']==='••••7890','invoice bank snapshot immutable');
 mpHook($ta,$sa,mpMessage(8,10001,'/invoice'));ck(M::rows($a)->count()===3&&str_contains(mpPreview($a,$ta)['text'],'/uji/invoice/'),'owner creates checkout link in preview');
 mpHook($ta,$sa,mpMessage(9,10001,'/review '.$i['id']));$p=mpPreview($a,$ta);preg_match('/#token=([a-f0-9]{64})/',$p['text'],$m);ck(isset($m[1]),'owner gets private review link');
 $g=M::reviewRedeem($i['id'],$m[1]);ck(M::reviewGrant($g,$i['id'])->business_id===$a,'review grant scoped to approved owner and invoice');
 deny(fn()=>M::reviewRedeem($i['id'],$m[1]),404,'review link one time');
 deny(fn()=>M::reviewGrant($g,$k['id']),403,'review grant cannot read another invoice');
 M::decide($a,$ta,10001,$i['id'],'APPROVED',$g);$r=M::invoice($i['id']);ck($r->status==='APPROVED'&&$r->access_state==='AWAITING_STAGE15','owner ACC stages access only');
 deny(fn()=>M::decide($a,$ta,10001,$i['id'],'APPROVED',$g),409,'duplicate approval denied');
 M::submit($j['id'],$j['token'],'TEST-003',mpImage(33));$t=M::reviewLink($a,$ta,10001,$j['id']);$g2=M::reviewRedeem($j['id'],$t);
 DB::table('bp_owner')->where(['business_id'=>$a,'telegram_user_id'=>10001])->update(['revoked_at'=>now('UTC')]);deny(fn()=>M::reviewGrant($g2,$j['id']),403,'revoked owner grant denied');
 $expired=M::issue($b,null,null,'expired');DB::table('bp_manual_invoice')->where(['business_id'=>$b,'id'=>$expired['id']])->update(['expires_at'=>now('UTC')->subMinute()]);deny(fn()=>M::buyer($expired['id'],$expired['token']),410,'expired invoice denied');
 $app['session']->driver()->start();$app['view']->share('errors',new \Illuminate\Support\ViewErrorBag());
 $html=view('business.manual-invoice',['invoice'=>M::invoice($expired['id'])])->render();ck(str_contains($html,'JANGAN TRANSFER UANG')&&!str_contains($html,'1234561111'),'buyer view sandbox warning no real account');
 $html=view('business.manual-admin',['business'=>DB::table('bp_business')->where('id',$a)->first(),'bank'=>M::bank($a),'rows'=>M::rows($a),'flash'=>null])->render();ck(str_contains($html,'Buat Invoice Uji'),'admin invoice form renders');
 $req=\Illuminate\Http\Request::create('/admin/mitra/'.$a.'/pembayaran','GET');$req->setLaravelSession($app['session']->driver());deny(fn()=>(new ManualPaymentAdmin())->page($req,$a),403,'anonymous admin denied');deny(fn()=>(new ManualPaymentPublic())->detail($req,$i['id']),403,'anonymous invoice denied');
 ck(DB::table('bp_sandbox_entitlement')->whereIn('business_id',[$a,$b])->count()===0,'no entitlement or magic link created');
 ck(DB::table('bp_audit')->whereIn('business_id',[$a,$b])->whereIn('action',['MANUAL_APPROVED','MANUAL_REJECTED'])->count()===2,'decision audit log');
 ck($outbound===0&&Http::recorded()->isEmpty(),'no outbound requests');
 DB::rollBack();ck(DB::table('bp_manual_invoice')->count()===$before&&!DB::table('bp_business')->whereIn('id',[$a,$b])->exists(),'fixtures rolled back');
}catch(Throwable $e){$failed=true;echo 'FAIL '.($e instanceof \RuntimeException&&!($e instanceof \Illuminate\Database\QueryException)?$e->getMessage():get_class($e)).' at '.basename($e->getFile()).':'.$e->getLine()."\n";}
finally{while(DB::transactionLevel()>$level)DB::rollBack();}
if($failed)exit(1);echo "BP_MANUAL_PAYMENT_PASS: encrypted proof, tenant review, idempotent decisions, rollback, LIVE OFF\n";
