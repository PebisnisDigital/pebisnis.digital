<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'||getenv('BP_BUYER_ACCESS_TEST')!=='1')exit(1);
require '/var/www/html/vendor/autoload.php';
$app=require '/var/www/html/bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\{DB,Http};
use Illuminate\Support\Str;
use App\Support\Business\{RuntimeGuard,PartnerProfile,PriceSchedule,SingleProduct,ManualPayment as M,BuatQrisSandbox as Q,BuyerAccess as A};
use App\Http\{BusinessTelegramWebhook,BuyerAccessAdmin,SandboxBuyer};
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
function ck(bool $ok,string $label):void{if(!$ok)throw new RuntimeException($label);echo "PASS $label\n";}
function deny(callable $f,int $status,string $label):void{try{$f();}catch(HttpExceptionInterface $e){ck($e->getStatusCode()===$status,$label);return;}throw new RuntimeException($label);}
function aid():string{return (string)Str::uuid();}
function accessHook(string $bot,string $secret,int $i,int $uid,string $text):int{$u=['update_id'=>$i,'message'=>['message_id'=>$i,'from'=>['id'=>$uid,'is_bot'=>false],'chat'=>['id'=>$uid,'type'=>'private'],'text'=>$text]];$r=\Illuminate\Http\Request::create('/business/telegram/'.$bot,'POST',[],[],[],['HTTP_X_TELEGRAM_BOT_API_SECRET_TOKEN'=>$secret,'CONTENT_TYPE'=>'application/json'],json_encode($u));return (new BusinessTelegramWebhook())($r,$bot)->getStatusCode();}
function accessPreview(string $biz,string $bot):array{return json_decode(DB::table('bp_menu_preview')->where(['business_id'=>$biz,'bot_id'=>$bot,'mode'=>'CUSTOMER'])->value('payload'),true,512,JSON_THROW_ON_ERROR);}
function accessImage():string{$im=imagecreatetruecolor(200,100);imagefill($im,0,0,imagecolorallocate($im,12,20,30));ob_start();imagepng($im);$raw=ob_get_clean();imagedestroy($im);return $raw;}
$level=0;$failed=false;
try{
 ck(RuntimeGuard::check('bp_web')&&A::ready(),'isolated schema LIVE OFF');
 $before=DB::table('bp_buyer_access')->count();$bindBefore=DB::table('bp_invoice_buyer')->count();$level=DB::transactionLevel();DB::beginTransaction();
 $s=bin2hex(random_bytes(6));$base=['kind'=>'PARTNER','contact_name'=>'Synthetic Owner','days'=>365,'initial_price'=>150000,'bank_name'=>'Fixture Bank','bank_holder'=>'Fixture Holder','bank_account'=>'1234567890'];
 $a=PartnerProfile::save(null,$base+['name'=>'Fixture A','slug'=>'fixture-'.$s.'-a','qris_merchant'=>'fixture-a-'.$s,'qris_api_key'=>'fixture-key-a-'.$s,'qris_webhook_secret'=>'fixture-sign-a-'.$s]);
 $b=PartnerProfile::save(null,$base+['name'=>'Fixture B','slug'=>'fixture-'.$s.'-b','qris_merchant'=>'fixture-b-'.$s,'qris_api_key'=>'fixture-key-b-'.$s,'qris_webhook_secret'=>'fixture-sign-b-'.$s]);
 foreach([[$a,150000],[$b,200000]] as [$biz,$amount]){$p=PriceSchedule::draft($biz,null,null,['currency'=>'IDR','normal'=>$amount]);PriceSchedule::confirm($biz,null,null,'IDR',$p['nonce']);}
 $ta=aid();$tb=aid();$tgA=random_int(200000000000,400000000000);$tgB=random_int(500000000000,900000000000);$sa=bin2hex(random_bytes(32));$sb=bin2hex(random_bytes(32));
 foreach([[$a,$ta,$tgA,$sa,'a'],[$b,$tb,$tgB,$sb,'b']] as [$biz,$bot,$tg,$sec,$suffix])DB::table('bp_bot')->insert(['id'=>$bot,'business_id'=>$biz,'telegram_bot_id'=>$tg,'username'=>'fixture'.$s.$suffix.'bot','status'=>'VERIFIED','connection_state'=>'CONNECTED','webhook_secret_hash'=>hash('sha256',$sec)]);
 config(['business.connection_enabled'=>true,'business.origin'=>'https://pebisnis-v3-web-staging.up.railway.app','business.new_bot_ids'=>$tgA.','.$tgB,'business.protected_bot_ids'=>'','business.menu_preview'=>true,'business.price_preview'=>true,'business.cs_preview'=>false,'business.catalog_preview'=>false]);
 $outbound=0;Http::preventStrayRequests();Http::fake(function()use(&$outbound){$outbound++;throw new RuntimeException('outbound forbidden');});
 $i=M::issue($a,null,null,aid());
 deny(fn()=>A::bind($a,$ta,20001,'MANUAL',$i['id'],str_repeat('0',64)),403,'wrong invoice token denied');
 deny(fn()=>A::bind($b,$tb,20001,'MANUAL',$i['id'],$i['token']),404,'foreign tenant invoice denied');
 deny(fn()=>A::bind($a,$tb,20001,'MANUAL',$i['id'],$i['token']),403,'foreign bot denied');
 ck(accessHook($ta,$sa,1,20001,'/klaim MANUAL '.$i['id'].' '.$i['token'])===200,'authenticated private claim update');
 ck(DB::table('bp_invoice_buyer')->where(['business_id'=>$a,'invoice_id'=>$i['id'],'telegram_user_id'=>20001,'bot_id'=>$ta])->exists(),'buyer identity bound to invoice and bot');
 deny(fn()=>A::bind($a,$ta,20002,'MANUAL',$i['id'],$i['token']),409,'second identity cannot claim invoice');
 A::bind($a,$ta,20001,'MANUAL',$i['id'],$i['token']);ck(DB::table('bp_invoice_buyer')->where('invoice_id',$i['id'])->count()===1,'claim retry idempotent');
 deny(fn()=>A::settled($a,'MANUAL',$i['id']),409,'unpaid invoice cannot grant');
 M::submit($i['id'],$i['token'],'TEST-ACCESS-1',accessImage());ck(A::rows($a)->isEmpty(),'proof alone cannot grant');
 M::decide($a,null,null,$i['id'],'APPROVED');$g=A::rows($a)->first();
 ck($g&&$g->status==='GRANTED'&&$g->source_kind==='MANUAL'&&(int)$g->telegram_user_id===20001,'manual approval automatically grants');
 ck(A::settled($a,'MANUAL',$i['id'])===$g->id&&A::rows($a)->count()===1,'settlement replay no duplicate');
 accessHook($ta,$sa,2,20002,'/akses');ck(!str_contains(accessPreview($a,$ta)['text'],'#token='),'other buyer cannot receive link');
 accessHook($ta,$sa,3,20001,'/akses');$p=accessPreview($a,$ta);$previewLink=A::previewLink($a,$ta,20001,$p);preg_match('/#token=([a-f0-9]{64})/',(string)$previewLink,$m);ck(isset($m[1])&&str_contains($p['text'],'PENGIRIMAN OFF'),'own bot magic link preview');
 $token=$m[1];ck(!str_contains(json_encode($p),$token)&&isset($p['magic_encrypted']),'preview token encrypted at rest');ck(A::previewLink($a,$ta,20002,$p)===null,'preview token scoped to buyer');$record=DB::table('bp_buyer_access')->where('id',$g->id)->first();ck($record->token_hash===hash('sha256',$token)&&$record->token_hash!==$token,'token stored as hash');
 ck(A::redeem(str_repeat('0',64))===null,'random magic token rejected');
 $grant=A::redeem($token);ck(is_array($grant)&&A::library($grant)->expected_episodes==365,'one-time link grants central catalog');
 ck(A::redeem($token)===null,'magic link replay denied');ck(A::previewLink($a,$ta,20001,$p)===null,'used preview link hidden');
 $bad=$grant;$bad['business_id']=$b;ck(A::library($bad)===null,'session cross tenant denied');
 $bad=$grant;$bad['grant_hash']=str_repeat('a',64);ck(A::library($bad)===null,'session hash mismatch denied');
 deny(fn()=>A::issue($b,$g->id),409,'admin cross tenant reissue denied');
 deny(fn()=>A::issue($a,$g->id,$ta,20002),403,'wrong buyer reissue denied');
 $new=A::issue($a,$g->id);ck(A::library($grant)===null&&A::redeem($token)===null,'reissue invalidates old session');
 DB::table('bp_buyer_access')->where('id',$g->id)->update(['token_expires'=>now('UTC')->subMinute()]);ck(A::redeem($new)===null,'expired link denied');
 $new=A::issue($a,$g->id);$grant=A::redeem($new);DB::table('bp_buyer_access')->where('id',$g->id)->update(['session_expires'=>now('UTC')->subMinute()]);ck(A::library($grant)===null,'expired session denied');
 $j=Q::issue($a,aid());A::bind($a,$ta,20001,'QRIS',$j['id'],$j['token']);Q::simulate($a,$j['id'],'success');
 ck(A::rows($a)->count()===1&&DB::table('bp_invoice_buyer')->where('invoice_id',$j['id'])->value('access_id')===$g->id,'manual and QRIS same buyer deduplicated');
 $k=Q::issue($b,aid());A::bind($b,$tb,20001,'QRIS',$k['id'],$k['token']);Q::simulate($b,$k['id'],'success');$gb=A::rows($b)->first();
 ck($gb&&$gb->id!==$g->id&&$gb->source_kind==='QRIS','QRIS independently grants same user in other tenant');
 $unbound=Q::issue($b,aid());Q::simulate($b,$unbound['id'],'success');ck(A::rows($b)->count()===1,'unbound paid invoice does not grant');
 deny(fn()=>A::bind($b,$tb,20003,'QRIS',$unbound['id'],$unbound['token']),409,'post settlement unbound claim denied');
 $fail=Q::issue($b,aid());A::bind($b,$tb,20003,'QRIS',$fail['id'],$fail['token']);Q::simulate($b,$fail['id'],'failed');ck(A::rows($b)->count()===1,'failed QRIS no grant');
 $new=A::issue($a,$g->id);$grant=A::redeem($new);
 $app['session']->driver()->start();$app['view']->share('errors',new \Illuminate\Support\ViewErrorBag());$req=\Illuminate\Http\Request::create('/akses','GET');$req->setLaravelSession($app['session']->driver());$req->session()->put('bp_buyer_grant',$grant);
 $fresh=\Illuminate\Http\Request::create('/akses?redeem=1','GET');$fresh->setLaravelSession($app['session']->driver());ck(str_contains((new SandboxBuyer())->access($fresh)->render(),'Kode magic link'),'new link entry works with existing session');$view=(new SandboxBuyer())->access($req);$html=$view->render();ck(str_contains($html,'AKSES PEMBELI UJI')&&str_contains($html,'ig-photo-grid')&&str_contains($html,'Materi asli tetap terkunci'),'Instagram shell with Original content locked');
 $req2=\Illuminate\Http\Request::create('/admin/mitra/'.$a.'/akses-pembeli','GET');$req2->setLaravelSession($app['session']->driver());deny(fn()=>(new BuyerAccessAdmin())->page($req2,$a),403,'anonymous admin denied');
 A::revoke($a,$g->id);ck(A::library($grant)===null,'revoke invalidates session');ck(str_contains((new SandboxBuyer())->access($req)->render(),'Kode magic link'),'revoked browser can reach entry');deny(fn()=>A::issue($a,$g->id),409,'revoked entitlement cannot reissue');
 $again=Q::issue($a,aid());A::bind($a,$ta,20001,'QRIS',$again['id'],$again['token']);Q::simulate($a,$again['id'],'success');ck(A::rows($a)->count()===1&&A::rows($a)->first()->status==='REVOKED','duplicate payment does not reinstate revoked access');
 ck(A::rows($b)->first()->status==='GRANTED','revocation isolated');
 ck(DB::table('bp_audit')->whereIn('business_id',[$a,$b])->where('action','BUYER_ACCESS_GRANTED')->count()===2,'grant audit exactly once per tenant');
 ck($outbound===0&&Http::recorded()->isEmpty(),'zero outbound requests');
 DB::rollBack();ck(DB::table('bp_buyer_access')->count()===$before&&DB::table('bp_invoice_buyer')->count()===$bindBefore&&!DB::table('bp_business')->whereIn('id',[$a,$b])->exists(),'fixtures rolled back');
}catch(Throwable $e){$failed=true;echo 'FAIL '.($e instanceof RuntimeException&&!($e instanceof \Illuminate\Database\QueryException)?$e->getMessage():get_class($e)).' at '.basename($e->getFile()).':'.$e->getLine()."\n";}
finally{while(DB::transactionLevel()>$level)DB::rollBack();}
if($failed)exit(1);echo "BP_BUYER_ACCESS_PASS: two payment paths, scoped buyer identity, secure link, revocation, rollback, LIVE OFF\n";
