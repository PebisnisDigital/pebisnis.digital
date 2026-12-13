<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'||getenv('BP_STORED_BOT_TEST')!=='1')exit(1);
require '/var/www/html/vendor/autoload.php';
$app=require '/var/www/html/bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\{DB,Http};
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use App\Support\Business\{RuntimeGuard,PartnerProfile,BotConnection,BotConnectionApi,OwnerCapture,BotMenu};
use App\Http\BusinessTelegramWebhook;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
function ck(bool $ok,string $label):void{if(!$ok)throw new RuntimeException($label);echo "PASS $label\n";}
function deny(callable $f,int $status,string $label):void{try{$f();}catch(HttpExceptionInterface $e){ck($e->getStatusCode()===$status,$label);return;}throw new RuntimeException($label);}
$level=0;$failed=false;
try{
 ck(RuntimeGuard::check('bp_web'),'isolated DB LIVE OFF');
 $before=DB::table('bp_bot')->count();$level=DB::transactionLevel();DB::beginTransaction();
 $s=bin2hex(random_bytes(6));$idA=(string)random_int(200000000000,400000000000);$idB=(string)random_int(500000000000,900000000000);$nameA='fixture'.$s.'abot';$nameB='fixture'.$s.'bbot';$tokA=$idA.':'.str_repeat('a',35);$tokB=$idB.':'.str_repeat('b',35);
 $base=['name'=>'Synthetic A','slug'=>'fixture-'.$s.'-a','kind'=>'PARTNER','contact_name'=>'Owner A','bot_username'=>$nameA,'bot_token'=>$tokA,'days'=>365];
 $a=PartnerProfile::save(null,$base);$b=PartnerProfile::save(null,array_replace($base,['name'=>'Synthetic B','slug'=>'fixture-'.$s.'-b','contact_name'=>'Owner B','bot_username'=>$nameB,'bot_token'=>$tokB]));
 config(['business.connection_enabled'=>true,'business.origin'=>'https://pebisnis-v3-web-staging.up.railway.app','business.new_bot_ids'=>$idA.','.$idB,'business.protected_bot_ids'=>'','business.menu_preview'=>false,'business.price_preview'=>false,'business.cs_preview'=>false]);
 $calls=[];$mode='clean';$urls=[];$secrets=[];
 Http::preventStrayRequests();
 Http::fake(function($req)use(&$calls,&$mode,&$urls,&$secrets,$tokA,$tokB,$idA,$idB,$nameA,$nameB){
  $url=$req->url();$who=str_contains($url,$tokA)?$idA:(str_contains($url,$tokB)?$idB:null);
  if(!$who)throw new RuntimeException('unexpected token');
  $method=basename($url);$calls[]=$method;
  if($method==='getMe')return Http::response(['ok'=>true,'result'=>['id'=>(int)$who,'is_bot'=>true,'username'=>$mode==='wrong_name'?'wrongnamebot':($who===$idA?$nameA:$nameB)]]);
  if($method==='getWebhookInfo')return Http::response(['ok'=>true,'result'=>['url'=>$mode==='foreign'?'https://unrelated.example/webhook':($urls[$who]??''),'pending_update_count'=>$mode==='queue'?3:0]]);
  if($method==='setWebhook'){$data=$req->data();if(($data['drop_pending_updates']??null)!==false||!is_string($data['secret_token']??null))throw new RuntimeException('unsafe webhook params');$urls[$who]=$data['url'];$secrets[$who]=$data['secret_token'];return Http::response(['ok'=>true,'result'=>true]);}
  throw new RuntimeException('unexpected transport');
 });
 config(['business.new_bot_ids'=>$idB]);deny(fn()=>BotConnection::registerStored($a),422,'unapproved ID rejected');ck(count($calls)===0,'no API call before allowlist');
 config(['business.new_bot_ids'=>$idA.','.$idB,'business.protected_bot_ids'=>$idA]);deny(fn()=>BotConnection::registerStored($a),422,'protected ID rejected');ck(count($calls)===0,'protected bot never contacted');
 config(['business.protected_bot_ids'=>'']);ck(!BotConnection::approved('9215947496'),'Original ID denied');
 $mode='wrong_name';deny(fn()=>BotConnection::registerStored($a),409,'getMe username mismatch rejected');
 $mode='foreign';deny(fn()=>BotConnection::registerStored($a),409,'existing webhook protected');
 $mode='queue';deny(fn()=>BotConnection::registerStored($a),409,'pending updates protected');
 ck(!in_array('setWebhook',$calls,true)&&!DB::table('bp_bot')->where('business_id',$a)->exists(),'failed verification creates no connection');
 $mode='clean';BotConnection::registerStored($a);$ta=DB::table('bp_bot')->where('business_id',$a)->first();
 ck($ta&&$ta->connection_state==='IDENTIFIED'&&$ta->status==='DRAFT'&&$ta->token_encrypted!==$tokA,'stored token verified and encrypted');
 deny(fn()=>BotConnection::registerStored($a),409,'duplicate registration rejected');
 deny(fn()=>BotConnection::connect($b,$ta->id),409,'cross business connect rejected');
 try{PartnerProfile::save($a,['name'=>'Synthetic A','contact_name'=>'Owner A','bot_username'=>$nameA,'bot_token'=>$tokB]);throw new RuntimeException('rotation should fail');}catch(ValidationException){ck(true,'registered token rotation blocked');}
 BotConnection::registerStored($b);$tb=DB::table('bp_bot')->where('business_id',$b)->first();ck($tb&&$tb->id!==$ta->id,'separate registered bots');
 BotConnection::connect($a,$ta->id);$ta=DB::table('bp_bot')->where('id',$ta->id)->first();
 ck($ta->status==='VERIFIED'&&$ta->connection_state==='CONNECTED','webhook connected');
 ck($urls[$idA]==='https://pebisnis-v3-web-staging.up.railway.app/business/telegram/'.$ta->id&&hash_equals($ta->webhook_secret_hash,hash('sha256',$secrets[$idA])),'scoped webhook URL and secret hash');
 ck(!isset($urls[$idB]),'other bot remains untouched');
 BotConnection::inspect($a,$ta->id);ck(DB::table('bp_bot')->where('id',$ta->id)->value('connection_state')==='CONNECTED','check connection healthy');
 $link=OwnerCapture::issue($a,$ta->id);parse_str(parse_url($link['url'],PHP_URL_QUERY),$q);
 $u=['update_id'=>1,'message'=>['from'=>['id'=>10001,'is_bot'=>false,'username'=>'fixture_owner'],'chat'=>['id'=>10001,'type'=>'private'],'text'=>'/start '.$q['start']]];
 $req=\Illuminate\Http\Request::create('/business/telegram/'.$ta->id,'POST',[],[],[],['HTTP_X_TELEGRAM_BOT_API_SECRET_TOKEN'=>$secrets[$idA],'CONTENT_TYPE'=>'application/json'],json_encode($u));
 ck((new BusinessTelegramWebhook())($req,$ta->id)->getStatusCode()===200,'webhook capture route integrated');
 ck(DB::table('bp_owner_capture')->where(['id'=>$link['id'],'status'=>'CLAIMED'])->exists()&&!DB::table('bp_owner')->where('business_id',$a)->exists(),'owner pending admin approval');
 OwnerCapture::approve($a,$link['id'],'10001');$owner=DB::table('bp_owner')->where('business_id',$a)->first();$biz=DB::table('bp_business')->where('id',$a)->first();
 ck(BotMenu::role($ta,$biz,$owner,10001)==='OWNER'&&$biz->status==='DRAFT','approved owner only draft access');
 $mode='foreign';BotConnection::inspect($a,$ta->id);ck(DB::table('bp_bot')->where('id',$ta->id)->value('connection_state')==='REVIEW','changed webhook fails closed');
 $mode='clean';BotConnection::inspect($a,$ta->id);ck(DB::table('bp_bot')->where('id',$ta->id)->value('connection_state')==='REVIEW','URL alone cannot restore trust');
 $mode='foreign';deny(fn()=>BotConnection::connect($b,$tb->id),409,'webhook conflict on connect denied');ck(!isset($urls[$idB]),'existing webhook not overwritten');
 try{BotConnectionApi::call($tokA,'sendMessage');throw new RuntimeException('send accepted');}catch(LogicException){ck(true,'message transport forbidden');}
 ck(count(array_diff($calls,['getMe','getWebhookInfo','setWebhook']))===0&&count(array_filter($calls,fn($c)=>$c==='setWebhook'))===1,'only permitted simulated API calls');
 DB::rollBack();ck(DB::table('bp_bot')->count()===$before&&!DB::table('bp_business')->whereIn('id',[$a,$b])->exists(),'rollback restores data');
}catch(Throwable $e){$failed=true;echo 'FAIL '.($e instanceof RuntimeException?$e->getMessage():get_class($e)).' at '.basename($e->getFile()).':'.$e->getLine()."\n";}
finally{while(DB::transactionLevel()>$level)DB::rollBack();}
if($failed)exit(1);echo "BP_STORED_BOT_PASS: fake transport, scoped connection, owner capture, rollback, LIVE OFF\n";
