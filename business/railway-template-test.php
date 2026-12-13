<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'||getenv('BP_TEMPLATE_TEST')!=='1')exit(1);
require '/var/www/html/vendor/autoload.php';
$app=require '/var/www/html/bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\{DB,Http};
use Illuminate\Support\Str;
use App\Support\Business\{RuntimeGuard,PartnerProfile,MessageTemplates as T,OwnerCapture};
use App\Http\{BusinessTelegramWebhook,MessageTemplateAdmin};
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
function ck(bool $ok,string $label):void{if(!$ok)throw new RuntimeException($label);echo "PASS $label\n";}
function deny(callable $f,int $status,string $label):void{try{$f();}catch(HttpExceptionInterface $e){ck($e->getStatusCode()===$status,$label);return;}throw new RuntimeException($label);}
function thook(string $bot,string $secret,int $n,int $uid,string $text,?int $tg=null):void{
 $m=['from'=>['id'=>$uid,'is_bot'=>false],'chat'=>['id'=>$uid,'type'=>'private'],'text'=>$text];
 $u=$tg===null?['update_id'=>$n,'message'=>$m]:['update_id'=>$n,'callback_query'=>['from'=>$m['from'],'message'=>['from'=>['id'=>$tg,'is_bot'=>true],'chat'=>$m['chat']],'data'=>$text]];
 $r=\Illuminate\Http\Request::create('/business/telegram/'.$bot,'POST',[],[],[],['HTTP_X_TELEGRAM_BOT_API_SECRET_TOKEN'=>$secret,'CONTENT_TYPE'=>'application/json'],json_encode($u));(new BusinessTelegramWebhook())($r,$bot);
}
function tpreview(string $biz,string $bot,string $mode='OWNER'):array{return json_decode(DB::table('bp_menu_preview')->where(['business_id'=>$biz,'bot_id'=>$bot,'mode'=>$mode])->value('payload'),true,512,JSON_THROW_ON_ERROR);}
$level=0;$failed=false;
try{
 ck(RuntimeGuard::check('bp_web')&&T::ready(),'isolated schema LIVE OFF');
 $before=DB::table('bp_message_template_revision')->count();$episodeBefore=DB::table('bp_episode')->count();$level=DB::transactionLevel();DB::beginTransaction();
 $s=bin2hex(random_bytes(6));$base=['kind'=>'PARTNER','contact_name'=>'Synthetic Owner','days'=>365];
 $a=PartnerProfile::save(null,$base+['name'=>'Fixture Alpha','slug'=>'fixture-'.$s.'-a']);$b=PartnerProfile::save(null,$base+['name'=>'Fixture Beta','slug'=>'fixture-'.$s.'-b']);
 $ta=(string)Str::uuid();$tb=(string)Str::uuid();$tgA=random_int(200000000000,400000000000);$tgB=random_int(500000000000,900000000000);$sa=bin2hex(random_bytes(32));$sb=bin2hex(random_bytes(32));
 foreach([[$a,$ta,$tgA,$sa,'a'],[$b,$tb,$tgB,$sb,'b']] as [$biz,$bot,$tg,$sec,$suffix])DB::table('bp_bot')->insert(['id'=>$bot,'business_id'=>$biz,'telegram_bot_id'=>$tg,'username'=>'fixture'.$s.$suffix.'bot','status'=>'VERIFIED','connection_state'=>'CONNECTED','webhook_secret_hash'=>hash('sha256',$sec)]);
 config(['business.connection_enabled'=>true,'business.origin'=>'https://pebisnis-v3-web-staging.up.railway.app','business.new_bot_ids'=>$tgA.','.$tgB,'business.protected_bot_ids'=>'','business.menu_preview'=>true,'business.price_preview'=>true,'business.cs_preview'=>false]);
 $outbound=0;Http::preventStrayRequests();Http::fake(function()use(&$outbound){$outbound++;throw new RuntimeException('outbound forbidden');});
 ck(count(T::LABELS)===8,'eight templates');
 foreach(T::LABELS as $key=>$label){$p=T::current($a,$key);ck($p['default']&&$p['revision']===0&&!str_contains(T::render($key,$p['body'],T::examples($a)),'{{'),'default renders '.$key);}
 deny(fn()=>T::validate('welcome','Hello {{secret_token}}'),422,'secret variable denied');
 deny(fn()=>T::validate('welcome','{{nama_bisnis'),422,'malformed variable denied');
 deny(fn()=>T::validate('magic','Link tidak ada'),422,'required magic link denied');
 deny(fn()=>T::validate('intro','Judul {{judul}}'),422,'episode variable required');
 deny(fn()=>T::validate('payment','Bayar saja'),422,'payment fields required');
 deny(fn()=>T::validate('welcome','https://example.com'),422,'literal URL rejected');
 deny(fn()=>T::validate('welcome',str_repeat('x',1001)),422,'length bound');
 deny(fn()=>T::render('welcome','{{nama_bisnis}}',[]),422,'missing value fails closed');
 deny(fn()=>T::draft($a,null,null,'content','ubah materi'),422,'central content not editable');
 $d=T::draft($a,null,null,'welcome','Halo {{nama_bisnis}} - versi A');
 ck(str_contains($d['preview'],'Fixture Alpha')&&T::current($a,'welcome')['revision']===0,'preview does not publish');
 deny(fn()=>T::confirm($b,null,null,'welcome',$d['nonce']),409,'cross tenant nonce denied');
 deny(fn()=>T::confirm($a,null,null,'thanks',$d['nonce']),409,'cross template nonce denied');
 ck(T::confirm($a,null,null,'welcome',$d['nonce'])===1,'admin confirms revision');
 ck(T::current($a,'welcome')['body']==='Halo {{nama_bisnis}} - versi A'&&T::current($b,'welcome')['default'],'tenant overrides isolated');
 deny(fn()=>T::confirm($a,null,null,'welcome',$d['nonce']),409,'nonce replay denied');
 $p=T::draft($a,null,null,'welcome','Draft lama');$d=T::draft($a,null,null,'welcome','Draft baru');deny(fn()=>T::confirm($a,null,null,'welcome',$p['nonce']),409,'superseded draft denied');
 DB::table('bp_message_template_draft')->where(['business_id'=>$a,'template_key'=>'welcome'])->update(['expires_at'=>now('UTC')->subMinute()]);deny(fn()=>T::confirm($a,null,null,'welcome',$d['nonce']),409,'expired draft denied');
 $d=T::draft($a,null,null,'welcome',null);ck($d['reset'],'reset preview');T::confirm($a,null,null,'welcome',$d['nonce']);ck(T::current($a,'welcome')['default']&&T::history($a,'welcome')->count()===2,'reset preserves revision history');
 thook($ta,$sa,1,10001,'/redaksi edit welcome Customer');ck(T::current($a,'welcome')['revision']===2,'customer cannot edit');
 $link=OwnerCapture::issue($a,$ta);parse_str(parse_url($link['url'],PHP_URL_QUERY),$q);thook($ta,$sa,2,10001,'/start '.$q['start']);thook($ta,$sa,3,10001,'/redaksi edit welcome Unapproved');ck(T::current($a,'welcome')['revision']===2,'unapproved owner denied');
 OwnerCapture::approve($a,$link['id'],'10001');
 thook($ta,$sa,4,10001,'/redaksi edit welcome Selamat belajar {{nama_bisnis}}');$p=tpreview($a,$ta);$nonce=$p['reply_markup']['inline_keyboard'][0][0]['callback_data'];ck(str_starts_with($nonce,'bp:r:welcome:')&&str_contains($p['text'],'Fixture Alpha'),'owner preview');
 thook($ta,$sa,5,20001,$nonce,$tgA);ck(T::current($a,'welcome')['revision']===2,'customer forged confirm denied');
 thook($tb,$sb,6,10001,$nonce,$tgB);ck(T::current($b,'welcome')['revision']===0,'other business denied');
 thook($ta,$sa,7,10001,$nonce,$tgB);ck(T::current($a,'welcome')['revision']===2,'wrong bot denied');
 thook($ta,$sa,8,10001,$nonce,$tgA);ck(T::current($a,'welcome')['revision']===3,'verified owner confirms');
 thook($ta,$sa,9,20001,'/start');ck(str_contains(tpreview($a,$ta,'CUSTOMER')['text'],'Selamat belajar Fixture Alpha'),'confirmed welcome used in menu');
 thook($tb,$sb,1,20001,'/start');ck(!str_contains(tpreview($b,$tb,'CUSTOMER')['text'],'Selamat belajar Fixture Alpha'),'other bot welcome unchanged');
 thook($ta,$sa,10,10001,'/redaksi reset welcome');$p=tpreview($a,$ta);$nonce=$p['reply_markup']['inline_keyboard'][0][0]['callback_data'];thook($ta,$sa,11,10001,$nonce,$tgA);ck(T::current($a,'welcome')['default']&&T::history($a,'welcome')->count()===4,'owner reset preserves history');
 thook($ta,$sa,12,10001,'/redaksi riwayat welcome');ck(str_contains(tpreview($a,$ta)['text'],'#4'),'owner revision history');
 DB::table('bp_owner')->where(['business_id'=>$a,'telegram_user_id'=>10001])->update(['revoked_at'=>now('UTC')]);deny(fn()=>T::draft($a,$ta,10001,'welcome','Revoked'),403,'revoked owner denied');
 $app['session']->driver()->start();$app['view']->share('errors',new \Illuminate\Support\ViewErrorBag());$html=view('business.message-templates',['business'=>DB::table('bp_business')->where('id',$a)->first(),'key'=>'magic','current'=>T::current($a,'magic'),'history'=>T::history($a,'magic'),'preview'=>null])->render();ck(str_contains($html,'{{magic_link}}')&&str_contains($html,'Preview Reset Default'),'admin template view');
 $req=\Illuminate\Http\Request::create('/admin/mitra/'.$a.'/redaksi','GET');$req->setLaravelSession($app['session']->driver());deny(fn()=>(new MessageTemplateAdmin())->page($req,$a),403,'anonymous admin denied');
 ck(DB::table('bp_episode')->count()===$episodeBefore,'central episode data untouched');
 ck(DB::table('bp_audit')->where('business_id',$a)->whereIn('action',['MESSAGE_TEMPLATE_CONFIRMED','MESSAGE_TEMPLATE_RESET'])->count()===4,'revision audit');
 ck($outbound===0&&Http::recorded()->isEmpty(),'zero outbound requests');
 DB::rollBack();ck(DB::table('bp_message_template_revision')->count()===$before&&!DB::table('bp_business')->whereIn('id',[$a,$b])->exists(),'fixtures rolled back');
}catch(Throwable $e){$failed=true;echo 'FAIL '.($e instanceof RuntimeException&&!($e instanceof \Illuminate\Database\QueryException)?$e->getMessage():get_class($e)).' at '.basename($e->getFile()).':'.$e->getLine()."\n";}
finally{while(DB::transactionLevel()>$level)DB::rollBack();}
if($failed)exit(1);echo "BP_TEMPLATE_PASS: eight templates, variables, confirmation, reset, tenant isolation, rollback, LIVE OFF\n";
