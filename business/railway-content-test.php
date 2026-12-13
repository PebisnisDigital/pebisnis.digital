<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'||getenv('BP_CONTENT_TEST')!=='1')exit(1);
require '/var/www/html/vendor/autoload.php';
$app=require '/var/www/html/bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\{DB,Http};
use Illuminate\Support\Str;
use Carbon\CarbonImmutable;
use App\Support\Business\{RuntimeGuard,PartnerProfile,SingleProduct,ContentXlsx as X,CentralContent as C,PriceSchedule,ManualPayment as M,BuyerAccess as A,OwnerCapture};
use App\Http\{BusinessTelegramWebhook,ContentAdmin};
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
function ck(bool $ok,string $label):void{if(!$ok)throw new RuntimeException($label);echo "PASS $label\n";}
function deny(callable $f,int $status,string $label):void{try{$f();}catch(HttpExceptionInterface $e){ck($e->getStatusCode()===$status,$label);return;}throw new RuntimeException($label);}
function id():string{return (string)Str::uuid();}
function hook(string $bot,string $secret,int $n,int $uid,string $text):void{$u=['update_id'=>$n,'message'=>['from'=>['id'=>$uid,'is_bot'=>false],'chat'=>['id'=>$uid,'type'=>'private'],'text'=>$text]];$r=\Illuminate\Http\Request::create('/business/telegram/'.$bot,'POST',[],[],[],['HTTP_X_TELEGRAM_BOT_API_SECRET_TOKEN'=>$secret,'CONTENT_TYPE'=>'application/json'],json_encode($u));(new BusinessTelegramWebhook())($r,$bot);}
function pg(string $biz,int $uid):object{return DB::table('bp_progress as p')->join('bp_member as m',fn($j)=>$j->on('m.business_id','=','p.business_id')->on('m.id','=','p.member_id'))->where(['p.business_id'=>$biz,'m.telegram_user_id'=>$uid,'p.catalog_id'=>SingleProduct::ID])->first(['p.*']);}
$level=0;$failed=false;$file=tempnam(sys_get_temp_dir(),'content-test-');
try{
 ck(RuntimeGuard::check('bp_web')&&C::ready(),'dedicated schema LIVE OFF');
 $inventory=C::inventory();echo 'ORIGINAL_INVENTORY '.json_encode($inventory)."\n";
 $original=hash('sha256',json_encode(DB::table('bp_catalog_source')->orderBy('catalog_id')->orderBy('episode')->orderBy('revision')->get(),JSON_THROW_ON_ERROR));$pointers=hash('sha256',json_encode(DB::table('bp_episode_current')->orderBy('catalog_id')->orderBy('episode')->get(),JSON_THROW_ON_ERROR));
 $before=DB::table('bp_episode')->count();$level=DB::transactionLevel();DB::beginTransaction();
 X::write($file);deny(fn()=>X::read($file),422,'blank template does not invent content');
 $z=new ZipArchive();$z->open($file);ck(str_contains($z->getFromName('xl/worksheets/sheet1.xml'),'A366'), '365 numbered placeholders');$z->close();
 X::write($file,[[1,'Fixture','PIKIR','Text','https://example.com/one.png'],[1,'Duplicate','PIKIR','Text','https://example.com/two.png']]);deny(fn()=>C::preview($file),422,'duplicate EPS rejected');
 X::write($file,[[366,'Fixture','PIKIR','Text','https://example.com/one.png']]);deny(fn()=>C::preview($file),422,'invalid EPS rejected');
 X::write($file,[[1,'Fixture','PIKIR','Text','http://example.com/one.png']]);deny(fn()=>C::preview($file),422,'invalid URL rejected');
 X::write($file,[[1,'Fixture','PIKIR','Text','https://example.com/one.png']]);$z=new ZipArchive();$z->open($file);$xml=$z->getFromName('xl/worksheets/sheet1.xml');$z->addFromString('xl/worksheets/sheet1.xml',str_replace('<row r="2">','<row r="2"><c r="A2"><f>1+1</f></c>',$xml));$z->close();deny(fn()=>X::read($file),422,'formula rejected');
 $rows=[[1,'Fixture EPS 001','PIKIR',"Paragraph A\n\nParagraph B",'https://example.com/one.png'],[2,'Fixture EPS 002','PRODUK','Text two','https://example.com/two.png']];
 X::write($file,$rows);$d=C::preview($file);$stale=C::preview($file);
 ck(count($d['items'])===2&&$d['items'][0]['parts']===['Paragraph A','Paragraph B']&&DB::table('bp_episode')->count()===$before,'preview validates but does not publish');
 deny(fn()=>C::confirm($d['id'],str_repeat('0',64)),409,'wrong nonce rejected');
 ck(C::confirm($d['id'],$d['nonce'])['changed']===2,'import two revisions');
 deny(fn()=>C::confirm($d['id'],$d['nonce']),409,'replay rejected');deny(fn()=>C::confirm($stale['id'],$stale['nonce']),409,'stale preview rejected');
 $d=C::preview($file);ck($d['counts']['same']===2&&C::confirm($d['id'],$d['nonce'])['changed']===0,'identical import idempotent');
 $rev=(int)C::latest()->where('e.episode',1)->value('e.revision');
 $rows[0][1]='Fixture revised';X::write($file,$rows);$d=C::preview($file);ck($d['counts']['revision']===1&&C::confirm($d['id'],$d['nonce'])['changed']===1,'new version appends');
 ck((int)C::latest()->where('e.episode',1)->value('e.revision')===$rev+1&&DB::table('bp_episode')->where(['catalog_id'=>SingleProduct::ID,'episode'=>1,'revision'=>$rev])->exists(),'old revision retained');
 ck(hash('sha256',json_encode(DB::table('bp_catalog_source')->orderBy('catalog_id')->orderBy('episode')->orderBy('revision')->get(),JSON_THROW_ON_ERROR))===$original&&hash('sha256',json_encode(DB::table('bp_episode_current')->orderBy('catalog_id')->orderBy('episode')->get(),JSON_THROW_ON_ERROR))===$pointers,'Original provenance and published pointers unchanged');
 ck(C::latest()->where('e.episode',1)->value('u.image_url')==='https://example.com/one.png','external URL reference only');
 $s=bin2hex(random_bytes(6));$base=['kind'=>'PARTNER','contact_name'=>'Fixture Owner','days'=>365,'initial_price'=>150000,'bank_name'=>'Fixture Bank','bank_holder'=>'Fixture Holder','bank_account'=>'1234567890'];
 $a=PartnerProfile::save(null,$base+['name'=>'Fixture A','slug'=>'fixture-'.$s.'-a']);$b=PartnerProfile::save(null,$base+['name'=>'Fixture B','slug'=>'fixture-'.$s.'-b']);
 $ta=id();$tb=id();$tgA=random_int(200000000000,400000000000);$tgB=random_int(500000000000,900000000000);$sa=bin2hex(random_bytes(32));$sb=bin2hex(random_bytes(32));
 foreach([[$a,$ta,$tgA,$sa,'a'],[$b,$tb,$tgB,$sb,'b']] as [$biz,$bot,$tg,$sec,$suffix])DB::table('bp_bot')->insert(['id'=>$bot,'business_id'=>$biz,'telegram_bot_id'=>$tg,'username'=>'fixture'.$s.$suffix.'bot','status'=>'VERIFIED','connection_state'=>'CONNECTED','webhook_secret_hash'=>hash('sha256',$sec)]);
 config(['business.connection_enabled'=>true,'business.origin'=>'https://pebisnis-v3-web-staging.up.railway.app','business.new_bot_ids'=>$tgA.','.$tgB,'business.protected_bot_ids'=>'','business.menu_preview'=>true,'business.price_preview'=>true,'business.cs_preview'=>false,'business.license_sandbox'=>false]);
 $outbound=0;Http::preventStrayRequests();Http::fake(function()use(&$outbound){$outbound++;throw new RuntimeException('outbound forbidden');});
 ck(C::settings($a,$ta)===['hour'=>7,'enabled'=>false],'schedule default OFF');
 deny(fn()=>C::set($a,$tb,null,8,true),403,'foreign bot denied');
 $link=OwnerCapture::issue($a,$ta);parse_str(parse_url($link['url'],PHP_URL_QUERY),$q);hook($ta,$sa,1,10001,'/start '.$q['start']);OwnerCapture::approve($a,$link['id'],'10001');
 hook($ta,$sa,2,10001,'/jadwalmateri 8 on');ck(C::settings($a,$ta)===['hour'=>8,'enabled'=>true]&&!C::settings($b,$tb)['enabled'],'owner sets own schedule');
 deny(fn()=>C::set($b,$tb,10001,9,true),403,'foreign owner denied');
 C::set($b,$tb,null,9,true);
 hook($ta,$sa,3,20001,'/materi');hook($tb,$sb,2,20001,'/materi');
 ck(pg($a,20001)->last_completed==0&&pg($b,20001)->last_completed==0,'separate progress for same Telegram ID');
 hook($ta,$sa,4,20002,'/materi');hook($ta,$sa,5,20002,'/stopmateri');hook($ta,$sa,4,20002,'/materi');ck(pg($a,20002)->state==='HOLD','stale opt in cannot reverse stop');
 $at=CarbonImmutable::parse(pg($a,20001)->next_due_at,'UTC');ck($at->setTimezone('Asia/Jakarta')->hour===8,'WIB due hour');
 ck(C::tick($a,$at->subSecond())['simulated']===0,'not before scheduled time');
 ck(C::tick($a,$at)['simulated']===1&&pg($a,20001)->last_completed==1&&pg($b,20001)->last_completed==0,'one central episode own tenant');
 ck(C::tick($a,$at)['simulated']===0,'repeat tick no duplicate');
 $next=CarbonImmutable::parse(pg($a,20001)->next_due_at,'UTC');ck(C::tick($a,$next)['simulated']===1&&pg($a,20001)->last_completed==2,'sequential daily progress');
 ck(DB::table('bp_content_delivery')->where(['business_id'=>$a,'episode'=>1])->whereNotNull('deleted_at')->exists(),'24h deletion simulated');
 $btime=CarbonImmutable::parse(pg($b,20001)->next_due_at,'UTC');ck(C::tick($b,$btime)['simulated']===1,'second bot same central content');
 ck(DB::table('bp_content_delivery')->where('episode',1)->distinct()->count('revision')===1,'same revision shared across tenants');
 $d=PriceSchedule::draft($a,null,null,['currency'=>'IDR','normal'=>150000]);PriceSchedule::confirm($a,null,null,'IDR',$d['nonce']);
 $i=M::issue($a,null,null,id());A::bind($a,$ta,20001,'MANUAL',$i['id'],$i['token']);$im=imagecreatetruecolor(200,100);ob_start();imagepng($im);$raw=ob_get_clean();imagedestroy($im);M::submit($i['id'],$i['token'],'TEST-CONTENT-'.$s,$raw);M::decide($a,null,null,$i['id'],'APPROVED');
 ck(pg($a,20001)->state==='HOLD'&&pg($a,20001)->next_due_at===null,'payment stops daily progression immediately');
 ck(C::tick($a,$next->addDay())['simulated']===0&&pg($a,20001)->last_completed==2,'no free delivery after paid');
 ck(DB::table('bp_content_delivery')->where(['business_id'=>$a,'episode'=>2])->whereNotNull('deleted_at')->exists(),'delete still processed after settlement');
 $app['session']->driver()->start();$app['view']->share('errors',new \Illuminate\Support\ViewErrorBag());$html=view('business.central-content',['rows'=>C::latest()->get(['e.episode','e.title','e.pillar','e.revision','u.image_url'])->keyBy('episode'),'inventory'=>C::inventory(),'preview'=>null,'history'=>collect(),'bots'=>collect(),'progress'=>collect(),'deliveries'=>collect()])->render();ck(str_contains($html,'Kalender 365 episode')&&str_contains($html,'Fixture revised'),'admin calendar renders');
 $req=\Illuminate\Http\Request::create('/admin/bank-materi','GET');$req->setLaravelSession($app['session']->driver());deny(fn()=>(new ContentAdmin())->page($req),403,'anonymous admin denied');
 ck($outbound===0&&Http::recorded()->isEmpty(),'zero outbound');
 DB::rollBack();ck(DB::table('bp_episode')->count()===$before&&C::inventory()===$inventory&&!DB::table('bp_business')->whereIn('id',[$a,$b])->exists(),'fixtures rolled back');
}catch(Throwable $e){$failed=true;echo 'FAIL '.($e instanceof RuntimeException&&!($e instanceof \Illuminate\Database\QueryException)?$e->getMessage():get_class($e)).' at '.basename($e->getFile()).':'.$e->getLine()."\n";}
finally{while(DB::transactionLevel()>$level)DB::rollBack();@unlink($file);}
if($failed)exit(1);echo "BP_CONTENT_PASS: XLSX revisions, original preserved, isolated progression, simulated deletion, paid stop, rollback, LIVE OFF\n";
