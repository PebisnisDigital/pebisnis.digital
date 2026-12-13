<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'||getenv('BP_PILOT_SMOKE')!=='1'||getenv('BP_PILOT_SEND_FREE')!=='0')exit(1);
require '/var/www/html/vendor/autoload.php';
$app=require '/var/www/html/bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\Support\Business\{PilotApp as P,SingleProduct as S,RuntimeGuard};
use Illuminate\Support\Facades\{DB,Http};
use Illuminate\Support\Str;
function ck(bool $ok,string $s):void{if(!$ok)throw new RuntimeException($s);echo 'PASS '.$s."\n";}
function denied(callable $f,int $code,string $s):void{try{$f();}catch(\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e){ck($e->getStatusCode()===$code,$s);return;}throw new RuntimeException($s);}
$level=DB::transactionLevel();$file=null;$media=null;$failed=false;
try{
 ck(P::ready()&&!RuntimeGuard::check('bp_web'),'independent pilot runtime');
 ck(P::inventory()===['episodes'=>0,'source'=>0]&&DB::table('bp_member')->count()===0,'clean pilot before test');
 $routes=collect(app('router')->getRoutes()->getRoutes())->map(fn($r)=>$r->uri())->all();
 ck(!in_array('business/qris/mock/{biz}',$routes)&&!in_array('business/telegram/{bot}',$routes)&&!in_array('akses',$routes),'sandbox and payment routes absent');
 $denied=false;try{DB::select('SELECT COUNT(*) FROM pebisnis_business_dev.bp_admin_account');}catch(\Throwable){$denied=true;}ck($denied,'pilot denied sandbox access');
 DB::beginTransaction();
 $file=tempnam(sys_get_temp_dir(),'bp-pilot-test-');$image=imagecreatetruecolor(96,96);imagefill($image,0,0,imagecolorallocate($image,33,55,77));ob_start();imagejpeg($image);$bytes=ob_get_clean();imagedestroy($image);
 $hash=hash('sha256',$bytes);$media=P::ROOT.'/media/'.$hash;ck(!file_exists($media),'fixture media unique');
 $workspace=(string)Str::uuid();$rows=[];
 for($i=1;$i<=365;$i++){$parts=json_encode(['Synthetic test only, episode '.$i],JSON_THROW_ON_ERROR);$rows[]=['episode'=>$i,'title'=>'Fixture '.$i,'pillar'=>'PIKIR','source_workspace_id'=>$workspace,'source_post_id'=>(string)Str::uuid(),'source_revision_id'=>(string)Str::uuid(),'image_path'=>'fixture/'.$i.'.jpg','parts_json'=>$parts,'text_sha256'=>hash('sha256',$parts),'media_sha256'=>$hash,'media_bytes'=>strlen($bytes)];}
 $manifest=['version'=>1,'source_project'=>'hufndpzanstcsvqdixgp','episodes'=>$rows];$raw=json_encode($manifest,JSON_THROW_ON_ERROR);
 $z=new ZipArchive();$z->open($file,ZipArchive::CREATE|ZipArchive::OVERWRITE);$z->addFromString('manifest.json',$raw);$z->addFromString('manifest.sha256',str_repeat('0',64));$z->addFromString('media/'.$hash,$bytes);$z->close();
 denied(fn()=>P::import($file),422,'wrong manifest hash denied');
 $z=new ZipArchive();$z->open($file);$z->addFromString('manifest.sha256',hash('sha256',$raw));$z->close();
 ck(P::import($file)===365&&P::inventory()===['episodes'=>365,'source'=>365]&&hash_file('sha256',$media)===$hash,'365 fixture episodes and media imported');
 denied(fn()=>P::import($file),409,'no overwrite or duplicate import');
 $tg=random_int(200000000000,400000000000);$token=$tg.':'.str_repeat('a',35);$name='pilotfixture'.bin2hex(random_bytes(4)).'bot';$calls=[];$webhook=null;$secret=null;$message=0;
 Http::preventStrayRequests();Http::fake(function($r)use(&$calls,&$webhook,&$secret,&$message,$tg,$token,$name){
  if(!str_contains($r->url(),'/bot'.$token.'/'))throw new RuntimeException('Unexpected transport');$method=basename($r->url());$calls[]=$method;
  $out=match($method){'getMe'=>['id'=>$tg,'username'=>$name,'is_bot'=>true],'getWebhookInfo'=>['url'=>$webhook??'','pending_update_count'=>0],'sendMessage','sendPhoto'=>['message_id'=>++$message,'chat'=>['id'=>12345678]],'deleteMessage'=>true,'setWebhook'=>true,default=>throw new RuntimeException('Unexpected method')};
  if($method==='setWebhook'){$webhook=$r->data()['url'];$secret=$r->data()['secret_token'];if(($r->data()['drop_pending_updates']??null)!==false)throw new RuntimeException('Unsafe webhook');}
  return Http::response(['ok'=>true,'result'=>$out]);
 });
 denied(fn()=>P::connect('9215947496:'.str_repeat('a',35),'9215947496'),422,'Original bot protected');
 ck(P::connect($token,(string)$tg)===$name,'mock new bot connected');$b=P::bot(P::control());
 ck(P::botToken($b)===$token&&!str_contains($b->token_encrypted,$token),'bot token encrypted');
 $invite=P::invite(12345678);parse_str(parse_url($invite,PHP_URL_QUERY),$q);
 $u=['update_id'=>1,'message'=>['from'=>['id'=>12345679,'is_bot'=>false],'chat'=>['id'=>12345679,'type'=>'private'],'text'=>'/start '.$q['start']]];
 denied(fn()=>P::webhook($b->id,str_repeat('x',64),$u),403,'wrong webhook secret denied');
 P::webhook($b->id,$secret,$u);ck(P::control()->verified_at===null,'other recipient denied');
 $u['message']['from']['id']=12345678;$u['message']['chat']['id']=12345678;P::webhook($b->id,$secret,$u);
 ck(P::control()->verified_at!==null&&DB::table('bp_member')->count()===1,'one private recipient consented');
 denied(fn()=>P::enable(true,0),409,'send flag off cannot enable');
 ck(P::tick()['sent']===0&&count(array_filter($calls,fn($m)=>str_starts_with($m,'send')))===0,'preflight no sends');
 // Only this test process uses the send flag; all HTTP is faked.
 putenv('BP_PILOT_SEND_FREE=1');P::enable(true,0);$r=P::tick();
 ck($r['sent']===2&&DB::table('bp_pilot_delivery')->where('state','SENT')->count()===2,'mock photo and text receipt');
 ck(!P::control()->enabled&&P::tick()['sent']===0,'one episode only, no duplicate send');
 DB::table('bp_pilot_delivery')->update(['sent_at'=>now('UTC')->subHours(25)]);
 ck(P::tick()['deleted']===2&&DB::table('bp_pilot_delivery')->where('state','DELETED')->count()===2,'mock 24h deletion');
 $u['update_id']=2;$u['message']['text']='/stopmateri';P::webhook($b->id,$secret,$u);ck(!P::control()->enabled&&P::control()->verified_at===null,'stop revokes opt-in');
 putenv('BP_PILOT_SEND_FREE=0');
 ck(!array_diff($calls,['getMe','getWebhookInfo','setWebhook','sendPhoto','sendMessage','deleteMessage']),'only mocked Telegram methods');
 DB::rollBack();
 ck(P::inventory()===['episodes'=>0,'source'=>0]&&DB::table('bp_member')->count()===0&&DB::table('bp_bot')->count()===0&&DB::table('bp_pilot_delivery')->count()===0,'all fixture database rows rolled back');
 $app['session']->driver()->start();$app['view']->share('errors',new \Illuminate\Support\ViewErrorBag());$html=view('business.pilot-login',['activated'=>false,'setup'=>false,'email'=>'fixture@example.com'])->render();ck(str_contains($html,'Aktivasi belum tersedia'),'login setup screen renders');
}catch(Throwable $e){$failed=true;echo 'FAIL '.($e instanceof RuntimeException&&!($e instanceof \Illuminate\Database\QueryException)?$e->getMessage():get_class($e)).' at '.basename($e->getFile()).':'.$e->getLine()."\n";}
finally{putenv('BP_PILOT_SEND_FREE=0');while(DB::transactionLevel()>$level)DB::rollBack();if($file)@unlink($file);if($media)@unlink($media);}
if($failed)exit(1);echo "BP_PILOT_LIVE_SMOKE_PASS: private archive, isolated DB, one recipient, mocked photo/text/delete, rollback, no real send or charge\n";
