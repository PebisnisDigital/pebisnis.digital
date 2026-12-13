<?php
declare(strict_types=1);
namespace App\Support\Business;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
final class BuatQrisSandbox{
 public const API='https://app.buatqris.site/api';
 public static function ready():bool{return DB::getSchemaBuilder()->hasTable('bp_qris_invoice')&&DB::getSchemaBuilder()->hasTable('bp_qris_mock_provider');}
 private static function guard():void{abort_unless(self::ready()&&RuntimeGuard::check('bp_web'),503);}
 private static function scope(string $biz,?string $bot=null,?int $uid=null):object{self::guard();return ManualPayment::scope($biz,$bot,$uid);}
 private static function credentials(string $biz):array{
  $p=DB::table('bp_partner_profile')->where('business_id',$biz)->first();
  abort_unless($p&&!empty($p->qris_merchant)&&!empty($p->qris_key_encrypted)&&!empty($p->qris_secret_encrypted),409,'Isi Account ID, Secret Token, dan Signing Secret di profil mitra.');
  $account=trim($p->qris_merchant);abort_unless(preg_match('/^[A-Za-z0-9_-]{1,160}$/D',$account),422,'Account ID tidak valid.');
  $key=PartnerProfile::secret($biz,'qris_api_key',$p->qris_key_encrypted);$secret=PartnerProfile::secret($biz,'qris_webhook_secret',$p->qris_secret_encrypted);
  abort_unless(strlen($key)>=8&&strlen($secret)>=16,422,'Kredensial belum lengkap.');
  // Independent accounts only. Shared parent accounts are outside this design.
  abort_if(DB::table('bp_partner_profile')->where('business_id','<>',$biz)->where('qris_merchant',$account)->exists(),409,'Account ID harus berbeda untuk setiap bisnis.');
  return ['account_id'=>$account,'secret_token'=>$key,'signing_secret'=>$secret,'account_hash'=>hash('sha256',strtolower($account)),'credential_hash'=>hash_hmac('sha256',json_encode([$account,$key,$secret],JSON_THROW_ON_ERROR),(string)config('app.key'))];
 }
 private static function audit(string $biz,string $action,?int $uid=null,array $data=[]):void{DB::table('bp_audit')->insert(['business_id'=>$biz,'actor_telegram_id'=>$uid,'action'=>$action,'details'=>json_encode($data+['mode'=>'MOCK_ONLY'],JSON_THROW_ON_ERROR)]);}
 public static function createRequest(array $c,int $amount,string $id,string $biz):array{
  return ['action'=>'api_create_qris','account_id'=>$c['account_id'],'secret_token'=>$c['secret_token'],'amount'=>(string)$amount,'description'=>'Sandbox invoice '.$id,'qris_method'=>'qris_two','fee_by'=>'user','test'=>'1','callback_url'=>'https://pebisnis-v3-web-staging.up.railway.app/business/qris/mock/'.$biz];
 }
 public static function statusRequest(array $c,string $provider):array{return ['action'=>'api_check_status','account_id'=>$c['account_id'],'secret_token'=>$c['secret_token'],'transaction_id'=>$provider];}
 // In-process mock of the documented form POST. No HTTP client or network path exists.
 private static function transport(string $biz,array $c,array $request):array{
  abort_unless(hash_equals($c['account_id'],(string)($request['account_id']??''))&&hash_equals($c['secret_token'],(string)($request['secret_token']??'')),403);
  if(($request['action']??null)==='api_create_qris'){
   abort_unless(($request['test']??null)==='1'&&($request['fee_by']??null)==='user'&&($request['qris_method']??null)==='qris_two',422);
   $amount=(int)$request['amount'];$provider='MOCK-'.bin2hex(random_bytes(16));$total=$amount+37;$fee=max(1,(int)ceil($amount/100));
   DB::table('bp_qris_mock_provider')->insert(['business_id'=>$biz,'provider_id'=>$provider,'account_hash'=>$c['account_hash'],'amount'=>$amount,'total_amount'=>$total,'credit_amount'=>$amount-$fee,'admin_fee'=>$fee,'status'=>'pending']);
   return ['success'=>true,'data'=>['transaction_id'=>$provider,'amount'=>$amount,'total_amount'=>$total,'status'=>'pending','is_test'=>true]];
  }
  abort_unless(($request['action']??null)==='api_check_status',422);
  $r=DB::table('bp_qris_mock_provider')->where(['business_id'=>$biz,'provider_id'=>$request['transaction_id']??null,'account_hash'=>$c['account_hash']])->first();abort_unless($r,404);
  return ['success'=>true,'data'=>['transaction_id'=>$r->provider_id,'amount'=>(int)$r->amount,'total_amount'=>(int)$r->total_amount,'credit_amount'=>(int)$r->credit_amount,'admin_fee'=>(int)$r->admin_fee,'status'=>$r->status,'is_test'=>true,'paid_at'=>$r->paid_at,'fee_by'=>'user','qris_method'=>'qris_two']];
 }
 public static function issue(string $biz,string $request,?string $bot=null,?int $uid=null):array{
  return DB::transaction(function()use($biz,$request,$bot,$uid){
   self::scope($biz,$bot,$uid);abort_unless(Str::isUuid($request),422);
   $old=DB::table('bp_qris_invoice')->where(['business_id'=>$biz,'request_key'=>$request])->first();if($old)return ['id'=>$old->id,'token'=>null];
   $c=self::credentials($biz);
   abort_unless(DB::table('bp_license')->where(['business_id'=>$biz,'catalog_id'=>SingleProduct::ID,'status'=>'DRAFT'])->exists(),409);
   $offers=DB::table('bp_offer')->where(['business_id'=>$biz,'catalog_id'=>SingleProduct::ID,'currency'=>'IDR','status'=>'DRAFT'])->get();abort_unless($offers->count()===1,409,'Konfirmasi harga IDR dahulu.');
   $o=$offers->first();$k=['business_id'=>$biz,'offer_id'=>$o->id];$p=DB::table('bp_price')->where($k+['revision'=>DB::table('bp_price_current')->where($k)->value('revision')])->first();abort_unless($p,409);
   $quote=PricePolicy::snapshot($biz,$o,$p,new \DateTimeImmutable('now',new \DateTimeZone('UTC')));$amount=$quote['amount'];abort_unless($amount>=100&&$amount<=10000000,422,'Batas nominal simulasi Rp100–Rp10 juta.');
   $id=(string)Str::uuid();$token=bin2hex(random_bytes(32));$res=self::transport($biz,$c,self::createRequest($c,$amount,$id,$biz));$d=$res['data']??[];
   abort_unless(($res['success']??null)===true&&($d['is_test']??null)===true&&($d['status']??null)==='pending'&&($d['amount']??null)===$amount&&is_int($d['total_amount']??null)&&$d['total_amount']>=$amount&&preg_match('/^MOCK-[a-f0-9]{32}$/D',$d['transaction_id']??''),409);
   $at=now('UTC');DB::table('bp_qris_invoice')->insert(['business_id'=>$biz,'id'=>$id,'request_key'=>$request,'catalog_id'=>SingleProduct::ID,'offer_id'=>$o->id,'price_revision'=>$quote['price_revision'],'account_hash'=>$c['account_hash'],'credential_hash'=>$c['credential_hash'],'provider_id'=>$d['transaction_id'],'amount'=>$amount,'total_amount'=>$d['total_amount'],'token_hash'=>hash('sha256',$token),'status'=>'PENDING','created_at'=>$at,'expires_at'=>$at->copy()->addMinutes(30)]);
   self::audit($biz,'QRIS_MOCK_ISSUED',$uid,['invoice_id'=>$id]);Notifications::invoice($biz,'QRIS',$id,'checkout');return compact('id','token');
  });
 }
 public static function row(string $biz,string $id):object{self::guard();$r=DB::table('bp_qris_invoice')->where(['business_id'=>$biz,'id'=>$id,'catalog_id'=>SingleProduct::ID])->first();abort_unless($r,404);return $r;}
 public static function buyer(string $id,string $token):object{
  self::guard();$r=DB::table('bp_qris_invoice')->where(['id'=>$id,'catalog_id'=>SingleProduct::ID])->first();
  abort_unless($r&&preg_match('/^[a-f0-9]{64}$/D',$token)&&hash_equals($r->token_hash,hash('sha256',$token)),404);
  // Status may still be read after expiry, for 24 hours.
  abort_unless(\Carbon\CarbonImmutable::parse($r->created_at,'UTC')->addHours(24)->isFuture(),410);return $r;
 }
 public static function status(object $r):string{return $r->status==='PENDING'&&\Carbon\CarbonImmutable::parse($r->expires_at,'UTC')->isPast()?'EXPIRED':$r->status;}
 public static function signature(string $raw,string $secret):string{return 'sha256='.hash_hmac('sha256',$raw,$secret);}
 private static function verifySnapshot(object $r,array $c):void{abort_unless(hash_equals($r->account_hash,$c['account_hash'])&&hash_equals($r->credential_hash,$c['credential_hash']),409,'Kredensial berubah, perlu rekonsiliasi.');}
 public static function webhook(string $biz,string $raw,string $signature):string{
  self::guard();abort_if(strlen($raw)>16384,413);
  return DB::transaction(function()use($biz,$raw,$signature){
   self::scope($biz);$c=self::credentials($biz);
   abort_unless(preg_match('/^sha256=[a-f0-9]{64}$/D',$signature)&&hash_equals(self::signature($raw,$c['signing_secret']),$signature),401);
   $v=json_decode($raw,true,16);abort_unless(is_array($v)&&($v['is_test']??null)===true&&is_string($v['transaction_id']??null)&&preg_match('/^MOCK-[a-f0-9]{32}$/D',$v['transaction_id']),422);
   $map=['payment.success'=>'success','payment.expired'=>'expired','payment.failed'=>'failed'];$event=$v['event']??null;abort_unless(is_string($event)&&isset($map[$event])&&($v['status']??null)===$map[$event],422);
   $r=DB::table('bp_qris_invoice')->where(['business_id'=>$biz,'provider_id'=>$v['transaction_id'],'catalog_id'=>SingleProduct::ID])->lockForUpdate()->first();abort_unless($r,404);
   self::verifySnapshot($r,$c);
   abort_unless(($v['amount']??null)===(int)$r->amount&&($v['total_amount']??null)===(int)$r->total_amount,409,'Nominal callback berbeda.');
   $res=self::transport($biz,$c,self::statusRequest($c,$r->provider_id));$d=$res['data']??[];
   abort_unless(($res['success']??null)===true&&($d['is_test']??null)===true&&$d['transaction_id']===$r->provider_id&&$d['amount']===(int)$r->amount&&$d['total_amount']===(int)$r->total_amount&&$d['status']===$map[$event],409,'Status provider simulasi belum cocok.');
   $target=match($d['status']){'success'=>'PAID','expired'=>'EXPIRED','failed'=>'FAILED'};
   if($target==='PAID'){
    abort_unless(is_int($v['credit_amount']??null)&&is_int($v['admin_fee']??null)&&$v['credit_amount']===$d['credit_amount']&&$v['admin_fee']===$d['admin_fee']&&$d['credit_amount']>=0&&$d['admin_fee']>=0&&$d['credit_amount']+$d['admin_fee']===(int)$r->amount&&($v['fee_by']??null)==='user'&&($v['paid_at']??null)===$d['paid_at']&&is_string($d['paid_at']),409,'Data pembayaran tidak cocok.');
    $paid=\Carbon\CarbonImmutable::parse($d['paid_at'],'UTC');abort_unless($paid->gte(\Carbon\CarbonImmutable::parse($r->created_at,'UTC'))&&$paid->lte(now('UTC')),409);
    if($paid->gt(\Carbon\CarbonImmutable::parse($r->expires_at,'UTC')))$target='REVIEW';
   }
   if($r->status===$target)return 'DUPLICATE';
   abort_unless($r->status==='PENDING',409,'Status final tidak dapat ditimpa.');
   $fields=['status'=>$target,'access_state'=>$target==='PAID'?'AWAITING_STAGE15':'LOCKED'];
   if(in_array($target,['PAID','REVIEW'],true))$fields+=['credit_amount'=>$d['credit_amount'],'admin_fee'=>$d['admin_fee'],'paid_at'=>$paid->setTimezone('UTC')->format('Y-m-d H:i:s.u')];
   DB::table('bp_qris_invoice')->where(['business_id'=>$biz,'id'=>$r->id])->update($fields);self::audit($biz,'QRIS_MOCK_'.$target,null,['invoice_id'=>$r->id]);if($target==='PAID')BuyerAccess::settled($biz,'QRIS',$r->id);if(in_array($target,['PAID','FAILED'],true))Notifications::invoice($biz,'QRIS',$r->id,$target==='PAID'?'paid':'rejected');return $target;
  });
 }
 // Only Superadmin controller may invoke this fixture mutation; never a public pay endpoint.
 public static function simulate(string $biz,string $id,string $state):string{
  abort_unless(in_array($state,['success','expired','failed'],true),422);
  return DB::transaction(function()use($biz,$id,$state){
   self::scope($biz);$r=DB::table('bp_qris_invoice')->where(['business_id'=>$biz,'id'=>$id])->lockForUpdate()->first();abort_unless($r&&$r->status==='PENDING',409);
   $c=self::credentials($biz);self::verifySnapshot($r,$c);
   $mock=DB::table('bp_qris_mock_provider')->where(['business_id'=>$biz,'provider_id'=>$r->provider_id,'status'=>'pending'])->lockForUpdate()->first();abort_unless($mock,409);
   $at=$state==='success'?now('UTC'):null;
   DB::table('bp_qris_mock_provider')->where(['business_id'=>$biz,'provider_id'=>$r->provider_id])->update(['status'=>$state,'paid_at'=>$at]);
   $d=self::transport($biz,$c,self::statusRequest($c,$r->provider_id))['data'];$d['event']='payment.'.$state;
   $raw=json_encode($d,JSON_THROW_ON_ERROR);$out=self::webhook($biz,$raw,self::signature($raw,$c['signing_secret']));self::audit($biz,'QRIS_MOCK_SIMULATED',null,['invoice_id'=>$id]);return $out;
  });
 }
 public static function rows(string $biz):object{self::guard();return DB::table('bp_qris_invoice')->where('business_id',$biz)->orderByDesc('created_at')->limit(50)->get(['id','amount','total_amount','status','access_state','expires_at','credit_amount','admin_fee']);}
 public static function configured(string $biz):bool{try{self::credentials($biz);return true;}catch(\Throwable){return false;}}
 public static function link(string $id,string $token):string{return 'https://pebisnis-v3-web-staging.up.railway.app/uji/qris/'.$id.'#token='.$token;}
 public static function qr(object $r):string{
  // Non-payment QR, never EMVCo or a provider payment URL.
  $payload='PEBISNIS-SANDBOX-NOT-PAYABLE:'.$r->provider_id.':IDR:'.$r->total_amount;
  $proc=proc_open(['/usr/bin/qrencode','-t','PNG','-o','-','-s','5','-m','4'],[['pipe','r'],['pipe','w'],['pipe','w']],$pipes);abort_unless(is_resource($proc),503);
  fwrite($pipes[0],$payload);fclose($pipes[0]);$png=stream_get_contents($pipes[1],262144);fclose($pipes[1]);fclose($pipes[2]);$code=proc_close($proc);
  abort_unless($code===0&&is_string($png)&&str_starts_with($png,"\x89PNG\r\n\x1a\n"),503);return $png;
 }
}
