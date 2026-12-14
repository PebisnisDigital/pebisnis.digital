<?php
declare(strict_types=1);
require '/var/www/html/vendor/autoload.php';$app=require '/var/www/html/bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\Http\{PilotMemberLibrary as L,SecurityHeaders};use App\Support\Business\{PilotApp,SingleProduct};
use Illuminate\Support\Facades\DB;use Illuminate\Http\Request;use Illuminate\Session\{Store,ArraySessionHandler};use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
function ck(bool $v,string $s):void{if(!$v)throw new RuntimeException($s);echo "PASS 24B8A4 $s\n";}
function req(Store $s,string $method='GET',string $path='/akses',array $data=[]):Request{$r=Request::create('https://pilot.invalid'.$path,$method,$data);$r->setLaravelSession($s);return $r;}
function deny(callable $fn,int $status,string $s):void{try{$fn();}catch(HttpExceptionInterface $e){ck($e->getStatusCode()===$status,$s);return;}throw new RuntimeException($s);}
if(!PilotApp::ready()||getenv('BP_PILOT_SEND_FREE')!=='0')exit(1);
$before=[DB::table('bp_member')->count(),DB::table('bp_pilot_delivery')->count()];
$a=DB::table('bp_admin_account')->where('id',1)->first();if(!$a||!$a->password_hash||!$a->activated_at)throw new RuntimeException('ADMIN_FIXTURE_NOT_AVAILABLE');
$s=new Store('pilot-test',new ArraySessionHandler(60));$s->start();$app->instance('session.store',$s);
$c=new L();deny(fn()=>$c->data(req($s)),403,'anonymous data denied');deny(fn()=>$c->image(req($s),1),403,'anonymous private media denied');
$s->put('pilot_admin',hash_hmac('sha256',$a->email,$a->password_hash));
deny(fn()=>$c->data(req($s)),403,'admin without demo grant denied');
$view=$c->page(req($s));$markup=$view->render();ck(str_contains($markup,'pilot-library.js')&&str_contains($markup,'episode-dialog')&&str_contains($markup,'viewport'),'responsive library shell renders');
foreach(['manual','qris','legacy','unpaid'] as $scenario){
 $v=$c->run(req($s,'POST','/pilot/demo-member/run',['scenario'=>$scenario]));$markup=$v->render();$r=$v->getData()['result'];ck(str_contains($markup,'Preview percakapan bot')&&$r['actual_sent']===0&&$r['actual_payments']===0,'journey '.$scenario.' renders');
 if($scenario==='unpaid'){ck($r['token']===null,'unpaid no magic link');deny(fn()=>$c->data(req($s)),403,'unpaid library locked');continue;}
 $token=$r['token'];ck(preg_match('/^[a-f0-9]{64}$/D',$token)===1&&$s->get('pilot_library_demo')['hash']===hash('sha256',$token)&&!str_contains(json_encode($s->all()),$token),'synthetic token hash only');
 ck($c->redeem(req($s,'POST','/pilot/library/redeem',['magic_token'=>str_repeat('0',64)]))->getStatusCode()===403,'wrong token rejected');
 ck($c->redeem(req($s,'POST','/pilot/library/redeem',['magic_token'=>$token]))->getStatusCode()===200,'valid demo token redeemed');
 $data=$c->data(req($s))->getData(true);ck(count($data['episodes'])===365&&$data['episodes'][0]['episode']===1&&$data['episodes'][364]['episode']===365&&count($data['episodes'][0]['parts'])>0,'actual 365 episodes authorized');
 foreach([1,100,365] as $n){$img=$c->image(req($s),$n);ck($img->getStatusCode()===200&&str_starts_with($img->headers->get('Content-Type'),'image/'),'private image EPS '.$n);}
 $g=$s->get('pilot_library_demo');$g['expires']=time()-1;$s->put('pilot_library_demo',$g);deny(fn()=>$c->data(req($s)),403,'expired demo session denied');
}
ck([DB::table('bp_member')->count(),DB::table('bp_pilot_delivery')->count()]===$before,'real pilot member/delivery tables unchanged');
echo 'BP_MEMBER_LIBRARY_PASS '.json_encode(['scenarios'=>4,'episodes'=>365,'actual_sent'=>0,'actual_payments'=>0,'live_locked'=>true,'checked_at'=>gmdate(DATE_ATOM)])."\n";
