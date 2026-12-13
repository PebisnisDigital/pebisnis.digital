<?php
declare(strict_types=1);
namespace App\Support\Business;
use App\Http\BusinessAdmin;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
final class SandboxPayments{
 public static function enabled():bool{return BusinessAdmin::ready()&&config('business.payment_sandbox')===true&&getenv('BUSINESS_SEND_LIVE')!=='1'&&getenv('BUSINESS_PAYMENT_LIVE')!=='1';}
 private static function guard():void{abort_unless(self::enabled(),503,'Sandbox pembayaran terkunci.');}
 private static function lockBusiness(string $id):object{
  $b=DB::table('bp_business')->where('id',$id)->lockForUpdate()->first();abort_unless($b&&$b->status==='DRAFT',409);return $b;
 }
 public static function checkout(string $business,string $offerId,string $requestId):string{
  self::guard();
  return DB::transaction(function()use($business,$offerId,$requestId){
   self::lockBusiness($business);
   $old=DB::table('bp_sandbox_order')->where(['business_id'=>$business,'id'=>$requestId])->first();
   if($old){abort_unless($old->offer_id===$offerId&&SingleProduct::matches($old->catalog_id),409);return $old->id;}
   $offer=DB::table('bp_offer')->where(['business_id'=>$business,'id'=>$offerId,'status'=>'DRAFT'])->lockForUpdate()->first();abort_unless($offer&&SingleProduct::matches($offer->catalog_id),404);
   $license=DB::table('bp_license')->where(['business_id'=>$business,'catalog_id'=>$offer->catalog_id,'status'=>'DRAFT'])->first();abort_unless($license,409);
   abort_unless(LicenseSandbox::allows($business,$offer->catalog_id,LicenseSandbox::clock($business)),409,'Lisensi uji tidak aktif.');
   $scope=['business_id'=>$business,'offer_id'=>$offerId];
   $cur=DB::table('bp_price_current')->where($scope)->first();abort_unless($cur,409,'Tetapkan harga draft dahulu.');
   $price=DB::table('bp_price')->where($scope+['revision'=>$cur->revision])->first();abort_unless($price,409);
   $at=now('UTC');$s=PricePolicy::snapshot($business,$offer,$price,new \DateTimeImmutable('now',new \DateTimeZone('UTC')));
   $buyer=(string)Str::uuid();
   DB::table('bp_sandbox_buyer')->insert(['business_id'=>$business,'id'=>$buyer,'catalog_id'=>$offer->catalog_id,'status'=>'PENDING','daily_enabled'=>1,'followup_enabled'=>1,'created_at'=>$at]);
   DB::table('bp_sandbox_order')->insert(['business_id'=>$business,'id'=>$requestId,'buyer_id'=>$buyer,'catalog_id'=>$offer->catalog_id,'offer_id'=>$offerId,'price_revision'=>$s['price_revision'],'currency'=>$s['currency'],'amount'=>$s['amount'],'created_at'=>$at,'expires_at'=>$at->copy()->addMinutes(30)]);
   self::audit($business,'SANDBOX_CHECKOUT_CREATED',$requestId);return $requestId;
  });
 }
 public static function settle(string $business,string $orderId):?string{
  self::guard();
  return DB::transaction(function()use($business,$orderId){
   self::lockBusiness($business);
   $o=DB::table('bp_sandbox_order')->where(['business_id'=>$business,'id'=>$orderId])->lockForUpdate()->first();abort_unless($o&&SingleProduct::matches($o->catalog_id),404);
   if($o->status==='PAID')return null;
   // Trusted local simulator constructs receipt from immutable order. No public callback or merchant credentials.
   $receipt=['mode'=>'SANDBOX','status'=>'PAID','business_id'=>$business,'order_id'=>$o->id,'currency'=>$o->currency,'amount'=>(int)$o->amount];
   abort_unless(SandboxPaymentPolicy::receipt($o,$receipt,new \DateTimeImmutable('now',new \DateTimeZone('UTC'))),409,'Pesanan tidak dapat dilunasi atau kedaluwarsa.');
   $buyer=['business_id'=>$business,'id'=>$o->buyer_id,'catalog_id'=>$o->catalog_id];
   $b=DB::table('bp_sandbox_buyer')->where($buyer)->lockForUpdate()->first();abort_unless($b&&$b->status==='PENDING',409);
   $at=now('UTC');
   DB::table('bp_sandbox_ledger')->insert(['business_id'=>$business,'order_id'=>$o->id,'event_id'=>(string)Str::uuid(),'currency'=>$o->currency,'amount'=>$o->amount,'recorded_at'=>$at]);
   DB::table('bp_sandbox_order')->where(['business_id'=>$business,'id'=>$o->id])->update(['status'=>'PAID','paid_at'=>$at]);
   DB::table('bp_sandbox_buyer')->where($buyer)->update(SandboxPaymentPolicy::paidState());
   SandboxScheduler::stopPaid($business,$o->buyer_id);
   $ent=['business_id'=>$business,'buyer_id'=>$o->buyer_id,'catalog_id'=>$o->catalog_id];
   DB::table('bp_sandbox_entitlement')->insert($ent+['order_id'=>$o->id,'granted_at'=>$at]);
   $token=self::issue($ent);
   self::audit($business,'SANDBOX_PAYMENT_VERIFIED',$o->id);return $token;
  });
 }
 private static function issue(array $ent):string{
  $token=SandboxPaymentPolicy::token();
  DB::table('bp_sandbox_magic')->updateOrInsert($ent,['token_hash'=>hash('sha256',$token),'expires_at'=>now('UTC')->addMinutes(30),'used_at'=>null]);return $token;
 }
 public static function reissue(string $business,string $orderId):string{
  self::guard();
  return DB::transaction(function()use($business,$orderId){
   self::lockBusiness($business);
   $o=DB::table('bp_sandbox_order')->where(['business_id'=>$business,'id'=>$orderId,'status'=>'PAID'])->lockForUpdate()->first();abort_unless($o&&SingleProduct::matches($o->catalog_id),404);
   $ent=['business_id'=>$business,'buyer_id'=>$o->buyer_id,'catalog_id'=>$o->catalog_id];
   abort_unless(DB::table('bp_sandbox_entitlement')->where($ent+['order_id'=>$o->id])->exists(),409);
   $token=self::issue($ent);self::audit($business,'SANDBOX_LINK_REISSUED',$o->id);return $token;
  });
 }
 public static function redeem(string $token):?array{
  self::guard();if(!SandboxPaymentPolicy::validToken($token))return null;
  return DB::transaction(function()use($token){
   $hash=hash('sha256',$token);
   $candidate=DB::table('bp_sandbox_magic')->where('token_hash',$hash)->first(['business_id']);if(!$candidate)return null;
   $b=DB::table('bp_business')->where('id',$candidate->business_id)->lockForUpdate()->first();if(!$b||$b->status!=='DRAFT')return null;
   $m=DB::table('bp_sandbox_magic')->where(['business_id'=>$b->id,'token_hash'=>$hash])->lockForUpdate()->first();
   if(!$m||!SingleProduct::matches($m->catalog_id)||!SandboxPaymentPolicy::redeemable($m,$token,new \DateTimeImmutable('now',new \DateTimeZone('UTC'))))return null;
   $key=['business_id'=>$m->business_id,'buyer_id'=>$m->buyer_id,'catalog_id'=>$m->catalog_id];
   $e=DB::table('bp_sandbox_entitlement')->where($key)->first();
   if(!$e||!DB::table('bp_sandbox_order')->where(['business_id'=>$m->business_id,'id'=>$e->order_id,'buyer_id'=>$m->buyer_id,'catalog_id'=>$m->catalog_id,'status'=>'PAID'])->exists())return null;
   DB::table('bp_sandbox_magic')->where($key)->update(['used_at'=>now('UTC')]);
   return $key+['grant_hash'=>$hash];
  });
 }
 public static function library(array $session):?object{
  self::guard();
  foreach(['business_id','buyer_id','catalog_id','grant_hash'] as $k)if(!is_string($session[$k]??null))return null;
  if(!SingleProduct::matches($session['catalog_id']))return null;
  $key=array_intersect_key($session,array_flip(['business_id','buyer_id','catalog_id']));
  $m=DB::table('bp_sandbox_magic')->where($key)->whereNotNull('used_at')->first();
  if(!$m||!hash_equals($m->token_hash,$session['grant_hash']))return null;
  return DB::table('bp_sandbox_entitlement as e')->join('bp_catalog as c','c.id','=','e.catalog_id')->join('bp_business as b','b.id','=','e.business_id')->join('bp_sandbox_order as o',function($j){$j->on('o.business_id','=','e.business_id')->on('o.id','=','e.order_id')->on('o.buyer_id','=','e.buyer_id')->on('o.catalog_id','=','e.catalog_id');})->where(['e.business_id'=>$key['business_id'],'e.buyer_id'=>$key['buyer_id'],'e.catalog_id'=>$key['catalog_id'],'b.status'=>'DRAFT','o.status'=>'PAID'])->first(['b.name','c.title','c.expected_episodes','o.amount','o.currency']);
 }
 private static function audit(string $business,string $action,string $order):void{
  DB::table('bp_audit')->insert(['business_id'=>$business,'action'=>$action,'details'=>json_encode(['order_id'=>$order,'mode'=>'SANDBOX'],JSON_THROW_ON_ERROR)]);
 }
}
