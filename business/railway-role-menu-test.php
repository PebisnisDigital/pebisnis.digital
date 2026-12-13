<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'||getenv('BP_ROLE_MENU_TEST')!=='1')exit(1);
require '/var/www/html/vendor/autoload.php';
$app=require '/var/www/html/bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\{DB,Http};
use Illuminate\Support\Str;
use App\Support\Business\{RuntimeGuard,PartnerProfile,SingleProduct,BotMenu,MenuPreview,OwnerCapture};
use App\Http\BusinessTelegramWebhook;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
function ck(bool $ok,string $label):void{if(!$ok)throw new RuntimeException($label);echo "PASS $label\n";}
function uid():string{return (string)Str::uuid();}
function message(int $i,int $actor,string $text='/start'):array{return ['update_id'=>$i,'message'=>['message_id'=>$i,'from'=>['id'=>$actor,'is_bot'=>false],'chat'=>['id'=>$actor,'type'=>'private'],'text'=>$text]];}
function callback(int $i,int $actor,int $bot,string $data):array{return ['update_id'=>$i,'callback_query'=>['from'=>['id'=>$actor,'is_bot'=>false],'message'=>['from'=>['id'=>$bot,'is_bot'=>true],'chat'=>['id'=>$actor,'type'=>'private']],'data'=>$data]];}
function webhook(string $bot,string $secret,array $u):int{
 $r=\Illuminate\Http\Request::create('/business/telegram/'.$bot,'POST',[],[],[],['HTTP_X_TELEGRAM_BOT_API_SECRET_TOKEN'=>$secret,'CONTENT_TYPE'=>'application/json'],json_encode($u,JSON_THROW_ON_ERROR));
 return (new BusinessTelegramWebhook())($r,$bot)->getStatusCode();
}
function preview(string $biz,string $bot,string $mode):?object{return DB::table('bp_menu_preview')->where(['business_id'=>$biz,'bot_id'=>$bot,'mode'=>$mode])->first();}
function payload(object $row):array{return json_decode($row->payload,true,512,JSON_THROW_ON_ERROR);}
function buttons(array $p):array{return array_merge(...$p['reply_markup']['inline_keyboard']);}
$level=0;$failed=false;
try{
 ck(RuntimeGuard::check('bp_web'),'isolated DB LIVE OFF');
 $before=DB::table('bp_menu_preview')->count();$level=DB::transactionLevel();DB::beginTransaction();
 $outbound=0;Http::preventStrayRequests();Http::fake(function()use(&$outbound){$outbound++;throw new RuntimeException('no outbound API allowed');});
 $s=bin2hex(random_bytes(6));$ta=uid();$tb=uid();$tgA=random_int(200000000000,400000000000);$tgB=random_int(500000000000,900000000000);$sa=bin2hex(random_bytes(32));$sb=bin2hex(random_bytes(32));
 $a=PartnerProfile::save(null,['name'=>'Synthetic Alpha','slug'=>'fixture-'.$s.'-a','kind'=>'PARTNER','contact_name'=>'Owner A','initial_price'=>123456,'bank_name'=>'Bank A','bank_holder'=>'Owner A','bank_account'=>'123456789012','qris_api_key'=>'fixture-qr-secret-a','days'=>365]);
 $b=PartnerProfile::save(null,['name'=>'Synthetic Beta','slug'=>'fixture-'.$s.'-b','kind'=>'PARTNER','contact_name'=>'Owner B','initial_price'=>654321,'days'=>365]);
 foreach([[$a,$ta,$tgA,$sa,'a'],[$b,$tb,$tgB,$sb,'b']] as [$biz,$bot,$tg,$sec,$suffix])DB::table('bp_bot')->insert(['id'=>$bot,'business_id'=>$biz,'telegram_bot_id'=>$tg,'username'=>'fixture'.$s.$suffix.'bot','status'=>'VERIFIED','connection_state'=>'CONNECTED','webhook_secret_hash'=>hash('sha256',$sec)]);
 config(['business.connection_enabled'=>true,'business.origin'=>'https://pebisnis-v3-web-staging.up.railway.app','business.new_bot_ids'=>$tgA.','.$tgB,'business.protected_bot_ids'=>'','business.menu_preview'=>true,'business.price_preview'=>false,'business.cs_preview'=>true,'business.report_sandbox'=>false,'business.license_sandbox'=>false]);
 ck(MenuPreview::enabled(),'preview gate enabled for synthetic bots');
 $link=OwnerCapture::issue($a,$ta);parse_str(parse_url($link['url'],PHP_URL_QUERY),$q);
 webhook($ta,$sa,message(1,10001,'/start '.$q['start']));
 webhook($ta,$sa,message(2,10001,'/admin'));ck(preview($a,$ta,'OWNER')===null,'claim cannot open OWNER menu before approval');
 OwnerCapture::approve($a,$link['id'],'10001');
 $link=OwnerCapture::issue($b,$tb);parse_str(parse_url($link['url'],PHP_URL_QUERY),$q);
 webhook($tb,$sb,message(1,10002,'/start '.$q['start']));OwnerCapture::approve($b,$link['id'],'10002');
 webhook($ta,$sa,message(3,10001));$p=payload(preview($a,$ta,'OWNER'));
 ck(str_contains($p['text'],'MENU OWNER')&&count(buttons($p))===count(BotMenu::OWNER),'OWNER home 17 buttons');
 ck(count(array_filter(buttons($p),fn($x)=>str_starts_with($x['text'],'🔒')))===14,'locked OWNER modules marked');
 webhook($ta,$sa,message(4,20001));$p=payload(preview($a,$ta,'CUSTOMER'));
 ck(str_contains($p['text'],'Selamat datang')&&count(buttons($p))===6,'END USER home six buttons');
 ck(count(array_filter(buttons($p),fn($x)=>str_starts_with($x['text'],'🔒')))===5,'locked END USER modules marked');
 $memberA=uid();$memberB=uid();
 DB::table('bp_member')->insert(['business_id'=>$a,'id'=>$memberA,'bot_id'=>$ta,'telegram_user_id'=>20001,'paid_status'=>'PAID']);
 DB::table('bp_member')->insert(['business_id'=>$b,'id'=>$memberB,'bot_id'=>$tb,'telegram_user_id'=>20001,'paid_status'=>'FREE']);
 DB::table('bp_progress')->insert(['business_id'=>$a,'member_id'=>$memberA,'catalog_id'=>SingleProduct::ID,'last_completed'=>12,'origin'=>'VERIFIED_MEMBER']);
 DB::table('bp_progress')->insert(['business_id'=>$b,'member_id'=>$memberB,'catalog_id'=>SingleProduct::ID,'last_completed'=>77,'origin'=>'VERIFIED_MEMBER']);
 $i=100;
 foreach(BotMenu::OWNER as $menu=>$label){
  webhook($ta,$sa,callback($i++,10001,$tgA,'bp:o:'.$menu));$row=preview($a,$ta,'OWNER');$p=payload($row);
  ck($row->menu===$menu&&str_contains($p['text'],'PREVIEW')&&buttons($p)[0]['callback_data']==='bp:o:home','OWNER menu '.$menu);
  if(in_array($menu,BotMenu::LOCKED,true)||in_array($menu,['price','license','reportdaily','reportweekly','reportmonthly'],true))ck(str_contains($p['text'],'🔒'),'OWNER locked '.$menu);
  if($menu==='price')ck(str_contains($p['text'],'123.456')&&!str_contains($p['text'],'654.321'),'owner price scoped');
  if($menu==='bank')ck(!str_contains($p['text'],'123456789012')&&!str_contains($p['text'],'fixture-qr-secret-a'),'bank and QRIS credentials hidden');
 }
 foreach(BotMenu::CUSTOMER as $menu=>$label){
  webhook($ta,$sa,callback($i++,20001,$tgA,'bp:c:'.$menu));$row=preview($a,$ta,'CUSTOMER');$p=payload($row);
  ck($row->menu===$menu&&str_contains($p['text'],'PREVIEW')&&buttons($p)[0]['callback_data']==='bp:c:home','END USER menu '.$menu);
  if(in_array($menu,BotMenu::LOCKED,true))ck(str_contains($p['text'],'🔒'),'END USER locked '.$menu);
  if($menu==='progress')ck(str_contains($p['text'],'12/365')&&!str_contains($p['text'],'77/365'),'progress scoped to tenant and actor');
 }
 webhook($tb,$sb,callback($i++,20001,$tgB,'bp:c:progress'));
 ck(str_contains(payload(preview($b,$tb,'CUSTOMER'))['text'],'77/365'),'same user on second bot has separate progress');
 webhook($tb,$sb,callback($i++,10002,$tgB,'bp:o:price'));ck(str_contains(payload(preview($b,$tb,'OWNER'))['text'],'654.321'),'second owner separate price');
 $oa=preview($a,$ta,'OWNER');$ca=preview($a,$ta,'CUSTOMER');$ob=preview($b,$tb,'OWNER');
 webhook($ta,$sa,callback($i++,20001,$tgA,'bp:o:bank'));ck(preview($a,$ta,'OWNER')->update_id===$oa->update_id,'customer forged OWNER callback rejected');
 webhook($tb,$sb,callback($i++,10001,$tgB,'bp:o:price'));ck(preview($b,$tb,'OWNER')->update_id===$ob->update_id,'owner from different business denied');
 webhook($ta,$sa,callback($i++,10001,$tgB,'bp:o:dashboard'));ck(preview($a,$ta,'OWNER')->update_id===$oa->update_id,'wrong bot message callback denied');
 webhook($ta,$sa,callback($i++,10001,$tgA,'bp:c:help'));ck(preview($a,$ta,'CUSTOMER')->update_id===$ca->update_id,'OWNER customer callback denied');
 $u=callback($i++,10001,$tgA,'bp:o:dashboard');$u['callback_query']['message']['chat']['type']='group';webhook($ta,$sa,$u);ck(preview($a,$ta,'OWNER')->update_id===$oa->update_id,'group callback denied');
 $u=callback($i++,10001,$tgA,'bp:o:dashboard');$u['callback_query']['message']['chat']['id']=20001;webhook($ta,$sa,$u);ck(preview($a,$ta,'OWNER')->update_id===$oa->update_id,'mismatched chat denied');
 webhook($ta,$sa,callback($i++,10001,$tgA,'bp:o:unknown'));ck(preview($a,$ta,'OWNER')->update_id===$oa->update_id,'unknown callback denied');
 webhook($ta,$sa,callback($i++,10001,$tgA,'bp:o:home'));$last=preview($a,$ta,'OWNER');webhook($ta,$sa,callback((int)$last->update_id,10001,$tgA,'bp:o:price'));ck(preview($a,$ta,'OWNER')->menu==='home','duplicate update denied');
 webhook($ta,$sa,callback((int)$last->update_id-1,10001,$tgA,'bp:o:price'));ck(preview($a,$ta,'OWNER')->menu==='home','stale update denied');
 DB::table('bp_owner')->where(['business_id'=>$a,'telegram_user_id'=>10001])->update(['revoked_at'=>now('UTC')]);
 webhook($ta,$sa,callback($i++,10001,$tgA,'bp:o:members'));ck(preview($a,$ta,'OWNER')->menu==='home','revoked owner denied');
 DB::table('bp_owner')->insert(['business_id'=>$a,'telegram_user_id'=>10003,'role'=>'OPERATOR','verified_at'=>now('UTC')]);
 webhook($ta,$sa,message($i++,10003));$p=payload(preview($a,$ta,'OWNER'));ck(str_contains($p['text'],'MENU OPERATOR')&&count(buttons($p))===3,'restricted operator home');
 webhook($ta,$sa,callback($i++,10003,$tgA,'bp:o:bank'));ck(preview($a,$ta,'OWNER')->menu==='home','operator bank denied');
 webhook($ta,$sa,callback($i++,10003,$tgA,'bp:o:members'));ck(preview($a,$ta,'OWNER')->menu==='members','operator member menu allowed');
 try{webhook($ta,$sb,message($i++,20001));throw new RuntimeException('bad secret accepted');}catch(HttpExceptionInterface $e){ck($e->getStatusCode()===403,'invalid webhook secret denied');}
 ck(DB::table('bp_cs_message')->whereIn('business_id',[$a,$b])->count()===0,'navigation never creates CS messages');
 ck(DB::table('bp_sandbox_order')->whereIn('business_id',[$a,$b])->count()===0&&DB::table('bp_offer')->whereIn('business_id',[$a,$b])->count()===0,'navigation never creates orders or offers');
 ck(DB::table('bp_member')->whereIn('business_id',[$a,$b])->count()===2,'navigation does not register members');
 ck($outbound===0&&Http::recorded()->isEmpty(),'zero outbound Telegram requests');
 DB::rollBack();ck(DB::table('bp_menu_preview')->count()===$before&&!DB::table('bp_business')->whereIn('id',[$a,$b])->exists(),'rollback restores data');
}catch(Throwable $e){$failed=true;echo 'FAIL '.($e instanceof RuntimeException?$e->getMessage():get_class($e)).' at '.basename($e->getFile()).':'.$e->getLine()."\n";}
finally{while(DB::transactionLevel()>$level)DB::rollBack();}
if($failed)exit(1);echo "BP_ROLE_MENU_PASS: role navigation, callback isolation, no outbound, rollback, LIVE OFF\n";
