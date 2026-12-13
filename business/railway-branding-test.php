<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'||getenv('BP_BRANDING_TEST')!=='1')exit(1);
require '/var/www/html/vendor/autoload.php';
$app=require '/var/www/html/bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\{DB,Http,Crypt};
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use App\Support\Business\{RuntimeGuard,PartnerProfile,Branding,BrandingApi,MenuPreview,OwnerCapture};
use App\Http\{BusinessTelegramWebhook,BrandingAdmin};
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
function ck(bool $ok,string $label):void{if(!$ok)throw new RuntimeException($label);echo "PASS $label\n";}
function deny(callable $f,int $status,string $label):void{try{$f();}catch(HttpExceptionInterface $e){ck($e->getStatusCode()===$status,$label);return;}throw new RuntimeException($label);}
function msg(int $i,int $uid,string $text):array{return ['update_id'=>$i,'message'=>['message_id'=>$i,'from'=>['id'=>$uid,'is_bot'=>false],'chat'=>['id'=>$uid,'type'=>'private'],'text'=>$text]];}
function cb(int $i,int $uid,int $bot,string $data):array{return ['update_id'=>$i,'callback_query'=>['from'=>['id'=>$uid,'is_bot'=>false],'message'=>['from'=>['id'=>$bot,'is_bot'=>true],'chat'=>['id'=>$uid,'type'=>'private']],'data'=>$data]];}
function hook(string $bot,string $secret,array $u):int{$r=\Illuminate\Http\Request::create('/business/telegram/'.$bot,'POST',[],[],[],['HTTP_X_TELEGRAM_BOT_API_SECRET_TOKEN'=>$secret,'CONTENT_TYPE'=>'application/json'],json_encode($u));return (new BusinessTelegramWebhook())($r,$bot)->getStatusCode();}
function brandingPreview(string $a,string $bot):array{return json_decode(DB::table('bp_menu_preview')->where(['business_id'=>$a,'bot_id'=>$bot,'mode'=>'OWNER'])->value('payload'),true,512,JSON_THROW_ON_ERROR);}
$level=0;$failed=false;
try{
 ck(RuntimeGuard::check('bp_web')&&Branding::ready(),'isolated schema and LIVE OFF');
 $before=DB::table('bp_bot_branding')->count();$level=DB::transactionLevel();DB::beginTransaction();
 $s=bin2hex(random_bytes(6));$a=PartnerProfile::save(null,['name'=>'Synthetic A','slug'=>'fixture-'.$s.'-a','kind'=>'PARTNER','contact_name'=>'Owner A','days'=>365]);$b=PartnerProfile::save(null,['name'=>'Synthetic B','slug'=>'fixture-'.$s.'-b','kind'=>'PARTNER','contact_name'=>'Owner B','days'=>365]);
 $ta=(string)Str::uuid();$tb=(string)Str::uuid();$tgA=random_int(200000000000,400000000000);$tgB=random_int(500000000000,900000000000);$tokA=$tgA.':'.str_repeat('a',35);$tokB=$tgB.':'.str_repeat('b',35);$sa=bin2hex(random_bytes(32));$sb=bin2hex(random_bytes(32));$na='fixture'.$s.'abot';$nb='fixture'.$s.'bbot';
 foreach([[$a,$ta,$tgA,$tokA,$sa,$na],[$b,$tb,$tgB,$tokB,$sb,$nb]] as [$biz,$bot,$tg,$tok,$sec,$name])DB::table('bp_bot')->insert(['id'=>$bot,'business_id'=>$biz,'telegram_bot_id'=>$tg,'username'=>$name,'token_encrypted'=>Crypt::encryptString($tok),'status'=>'VERIFIED','connection_state'=>'CONNECTED','webhook_secret_hash'=>hash('sha256',$sec)]);
 config(['business.connection_enabled'=>true,'business.origin'=>'https://pebisnis-v3-web-staging.up.railway.app','business.new_bot_ids'=>$tgA.','.$tgB,'business.protected_bot_ids'=>'','business.menu_preview'=>true,'business.price_preview'=>false,'business.cs_preview'=>false]);
 $img=imagecreatetruecolor(128,256);imagefill($img,0,0,imagecolorallocate($img,50,100,150));ob_start();imagepng($img);$png=ob_get_clean();imagedestroy($img);
 $jpg=Branding::image($png);$info=getimagesizefromstring(base64_decode($jpg,true));ck($info[0]===512&&$info[1]===512&&$info[2]===IMAGETYPE_JPEG,'photo normalized to 512 JPG');
 deny(fn()=>Branding::image('not an image'),422,'invalid image rejected');
 deny(fn()=>Branding::image(str_repeat('x',2097153)),422,'oversize image rejected');
 $calls=[];Http::preventStrayRequests();Http::fake(function($req)use(&$calls,$tokA,$tgA,$na,$ta,$png){
  $url=$req->url();if(!str_contains($url,$tokA))throw new RuntimeException('unexpected bot');
  $method=basename($url);$calls[]=$method;
  if($method==='getMe')return Http::response(['ok'=>true,'result'=>['id'=>$tgA,'is_bot'=>true,'username'=>$na]]);
  if($method==='getWebhookInfo')return Http::response(['ok'=>true,'result'=>['url'=>'https://pebisnis-v3-web-staging.up.railway.app/business/telegram/'.$ta,'pending_update_count'=>0]]);
  if($method==='getFile')return Http::response(['ok'=>true,'result'=>['file_path'=>'photos/file_1.jpg','file_size'=>strlen($png)]]);
  if($method==='file_1.jpg')return Http::response($png,200,['Content-Type'=>'image/png']);
  if(in_array($method,['setMyName','setMyDescription','setMyShortDescription','setMyProfilePhoto'],true))return Http::response(['ok'=>true,'result'=>true]);
  throw new RuntimeException('unexpected API');
 });
 $d=Branding::draft($a,$ta,null,['bot_name'=>'Brand A','business_name'=>'Shop A','description'=>'Description A','short_description'=>'Short A','welcome'=>'Welcome A'],$jpg);
 ck(Branding::current($a,$ta)===[],'draft does not alter confirmed settings');
 deny(fn()=>Branding::confirm($a,$ta,null,str_repeat('0',32)),409,'wrong confirmation rejected');
 deny(fn()=>Branding::confirm($b,$ta,null,$d['nonce']),409,'cross tenant confirm denied');
 $app['session']->driver()->start();$app['view']->share('errors',new \Illuminate\Support\ViewErrorBag());$html=view('business.branding',Branding::page($a,$ta)+['preview'=>$d])->render();
 ck(str_contains($html,'Konfirmasi Branding')&&str_contains($html,'data:image/jpeg;base64,')&&!str_contains($html,$tokA),'admin form preview rendered without token');
 Branding::confirm($a,$ta,null,$d['nonce']);ck(Branding::current($a,$ta)['bot_name']==='Brand A','admin local confirm');
 deny(fn()=>Branding::confirm($a,$ta,null,$d['nonce']),409,'confirmation replay denied');
 ck(count($calls)===0,'admin confirmation no remote API');
 $d=Branding::draft($b,$tb,null,['bot_name'=>'Brand B','welcome'=>'Welcome B']);Branding::confirm($b,$tb,null,$d['nonce']);
 ck(Branding::current($b,$tb)['bot_name']==='Brand B'&&Branding::current($a,$ta)['bot_name']==='Brand A','independent bot profiles');
 try{Branding::draft($a,$ta,null,['bot_name'=>str_repeat('x',65)]);throw new RuntimeException('invalid name accepted');}catch(ValidationException){ck(true,'Telegram name limit');}
 try{Branding::draft($a,$ta,null,['description'=>str_repeat('x',513)]);throw new RuntimeException('invalid desc accepted');}catch(ValidationException){ck(true,'Telegram description limit');}
 try{Branding::draft($a,$ta,null,['short_description'=>str_repeat('x',121)]);throw new RuntimeException('invalid short desc accepted');}catch(ValidationException){ck(true,'Telegram short description limit');}
 $d=Branding::draft($a,$ta,null,['bot_name'=>'Expired']);DB::table('bp_bot_branding')->where(['business_id'=>$a,'bot_id'=>$ta])->update(['expires_at'=>now('UTC')->subMinute()]);deny(fn()=>Branding::confirm($a,$ta,null,$d['nonce']),409,'expired draft rejected');
 hook($ta,$sa,msg(1,10001,'/branding nama Not owner'));ck(Branding::current($a,$ta)['bot_name']==='Brand A','customer cannot edit');
 $link=OwnerCapture::issue($a,$ta);parse_str(parse_url($link['url'],PHP_URL_QUERY),$q);hook($ta,$sa,msg(2,10001,'/start '.$q['start']));hook($ta,$sa,msg(3,10001,'/branding nama Unapproved'));ck(Branding::current($a,$ta)['bot_name']==='Brand A','unapproved claim cannot edit');
 OwnerCapture::approve($a,$link['id'],'10001');
 hook($ta,$sa,msg(4,10001,'/branding nama Owner Name'));$p=brandingPreview($a,$ta);$nonce=$p['reply_markup']['inline_keyboard'][0][0]['callback_data'];
 ck(str_contains($p['text'],'Owner Name')&&str_starts_with($nonce,'bp:b:')&&Branding::current($a,$ta)['bot_name']==='Brand A','owner draft preview only');
 hook($ta,$sa,cb(5,20001,$tgA,$nonce));ck(Branding::current($a,$ta)['bot_name']==='Brand A','customer cannot confirm owner nonce');
 hook($tb,$sb,cb(6,10001,$tgB,$nonce));ck(Branding::current($b,$tb)['bot_name']==='Brand B','foreign bot owner denied');
 hook($ta,$sa,cb(7,10001,$tgB,$nonce));ck(Branding::current($a,$ta)['bot_name']==='Brand A','forged callback bot denied');
 hook($ta,$sa,cb(8,10001,$tgA,$nonce));ck(Branding::current($a,$ta)['bot_name']==='Owner Name','owner confirms own bot');
 $photo=msg(9,10001,'');unset($photo['message']['text']);$photo['message']['caption']='/branding foto';$photo['message']['photo']=[['file_id'=>'fixture_photo']];
 hook($ta,$sa,$photo);$p=brandingPreview($a,$ta);$nonce=$p['reply_markup']['inline_keyboard'][0][0]['callback_data'];ck(str_contains($p['text'],'JPG 512')&&$calls===['getFile','file_1.jpg'],'owner photo fetched via bounded simulated API');
 hook($ta,$sa,cb(10,10001,$tgA,$nonce));ck(!empty(Branding::current($a,$ta)['photo']),'owner photo confirmed');
 hook($ta,$sa,msg(11,20001,'/start'));$p=json_decode(DB::table('bp_menu_preview')->where(['business_id'=>$a,'bot_id'=>$ta,'mode'=>'CUSTOMER'])->value('payload'),true);ck(str_contains($p['text'],'Shop A')&&str_contains($p['text'],'Welcome A'),'confirmed welcome and business label used');
 $bot=DB::table('bp_bot')->where('id',$ta)->first();$done=BrandingApi::simulate($bot,Branding::current($a,$ta));ck($done===['setMyName','setMyDescription','setMyShortDescription','setMyProfilePhoto'],'four official Telegram methods simulated');
 ck(!in_array('sendMessage',$calls,true)&&!in_array('setWebhook',$calls,true),'no send or webhook mutation');
 DB::table('bp_owner')->where(['business_id'=>$a,'telegram_user_id'=>10001])->update(['revoked_at'=>now('UTC')]);hook($ta,$sa,msg(12,10001,'/branding nama Revoked'));ck(Branding::current($a,$ta)['bot_name']==='Owner Name','revoked owner denied');
 $req=\Illuminate\Http\Request::create('/admin/mitra/'.$a.'/bot/'.$ta.'/branding','GET');$req->setLaravelSession($app['session']->driver());deny(fn()=>(new BrandingAdmin())->page($req,$a,$ta),403,'anonymous admin denied');
 ck(DB::table('bp_audit')->whereIn('business_id',[$a,$b])->where('action','BRANDING_CONFIRMED_LOCAL')->count()===4,'local confirmation audit trail');
 DB::rollBack();ck(DB::table('bp_bot_branding')->count()===$before&&!DB::table('bp_business')->whereIn('id',[$a,$b])->exists(),'fixtures rolled back');
}catch(Throwable $e){$failed=true;echo 'FAIL '.($e instanceof RuntimeException?$e->getMessage():get_class($e)).' at '.basename($e->getFile()).':'.$e->getLine()."\n";}
finally{while(DB::transactionLevel()>$level)DB::rollBack();}
if($failed)exit(1);echo "BP_BRANDING_PASS: per-bot preview, scoped confirmation, fake API, rollback, LIVE OFF\n";
