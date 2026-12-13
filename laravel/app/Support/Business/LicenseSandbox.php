<?php
declare(strict_types=1);
namespace App\Support\Business;
use App\Http\BusinessAdmin;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Carbon\CarbonImmutable;
final class LicenseSandbox{
 public static function enabled():bool{return BusinessAdmin::ready()&&config('business.license_sandbox')===true&&getenv('BUSINESS_SEND_LIVE')!=='1'&&getenv('BUSINESS_PAYMENT_LIVE')!=='1';}
 private static function guard():void{abort_unless(self::enabled(),503,'Lisensi sandbox terkunci.');}
 private static function lock(string $business,string $catalog):void{
  SingleProduct::require($catalog);
  $b=DB::table('bp_business')->where('id',$business)->lockForUpdate()->first();abort_unless($b&&$b->status==='DRAFT',409);
  abort_unless(DB::table('bp_license')->where(['business_id'=>$business,'catalog_id'=>$catalog,'status'=>'DRAFT'])->exists(),404);
 }
 public static function clock(string $business):CarbonImmutable{
  $r=DB::table('bp_sb_clock')->where('business_id',$business)->first();
  return $r?CarbonImmutable::parse($r->virtual_at,'UTC'):CarbonImmutable::now('UTC');
 }
 public static function term(string $business,string $catalog):?object{return DB::table('bp_sb_license_term')->where(['business_id'=>$business,'catalog_id'=>$catalog])->first();}
 public static function allows(string $business,string $catalog,\DateTimeImmutable $at):bool{
  // Preserve earlier test workflows when this module is explicitly disabled.
  return SingleProduct::matches($catalog)&&(!self::enabled()||LicenseSandboxPolicy::canOperate(self::term($business,$catalog),$at));
 }
 public static function plan(string $name,int $days,int $amount):void{
  self::guard();abort_unless(trim($name)!==''&&$days>=1&&$days<=3650&&$amount>=1&&$amount<=999999999,422);
  DB::table('bp_sb_license_plan')->insert(['id'=>(string)Str::uuid(),'name'=>trim($name),'days'=>$days,'amount'=>$amount]);
 }
 public static function checkout(string $business,string $catalog,string $plan,string $request):void{
  self::guard();DB::transaction(function()use($business,$catalog,$plan,$request){
   self::lock($business,$catalog);
   $old=DB::table('bp_sb_license_order')->where(['business_id'=>$business,'id'=>$request])->first();
   if($old){abort_unless($old->catalog_id===$catalog&&$old->plan_id===$plan,409);return;}
   $p=DB::table('bp_sb_license_plan')->where(['id'=>$plan,'active'=>1])->first();abort_unless($p,404);
   $now=now('UTC');
   DB::table('bp_sb_license_order')->insert(['business_id'=>$business,'id'=>$request,'catalog_id'=>$catalog,'plan_id'=>$plan,'plan_name'=>$p->name,'days'=>$p->days,'amount'=>$p->amount,'created_at'=>$now,'expires_at'=>$now->copy()->addMinutes(30)]);
  });
 }
 public static function settle(string $business,string $catalog,string $id):void{
  self::guard();DB::transaction(function()use($business,$catalog,$id){
   self::lock($business,$catalog);$key=['business_id'=>$business,'catalog_id'=>$catalog];
   $o=DB::table('bp_sb_license_order')->where($key+['id'=>$id])->lockForUpdate()->first();abort_unless($o,404);
   if($o->status==='PAID')return;
   abort_unless($o->status==='PENDING'&&CarbonImmutable::parse($o->expires_at,'UTC')->gt(CarbonImmutable::now('UTC')),409,'Pesanan uji kedaluwarsa.');
   $at=self::clock($business);
   // Freeze a first virtual clock so expiry and later ticks share a single reference.
   if(!DB::table('bp_sb_clock')->where('business_id',$business)->exists())DB::table('bp_sb_clock')->insert(['business_id'=>$business,'virtual_at'=>$at]);
   $t=self::term($business,$catalog);$old=$t?CarbonImmutable::parse($t->expires_at,'UTC'):null;
   $end=LicenseSandboxPolicy::extend($old,$at,(int)$o->days);
   $starts=$old&&$old>$at?$t->starts_at:$at;
   DB::table('bp_sb_license_term')->updateOrInsert($key,['starts_at'=>$starts,'expires_at'=>$end,'suspended'=>$t?(int)$t->suspended:0]);
   DB::table('bp_sb_license_order')->where($key+['id'=>$id])->update(['status'=>'PAID','paid_at'=>now('UTC'),'previous_expiry'=>$old,'new_expiry'=>$end]);
   self::audit($business,'SB_LICENSE_RENEWED',$catalog);Notifications::license($business,'renew:'.$id,'Lisensi uji diperpanjang sampai '.$end->format('d/m/Y H:i').' UTC.');
  });
 }
 public static function suspend(string $business,string $catalog,bool $hold):void{
  self::guard();DB::transaction(function()use($business,$catalog,$hold){
   self::lock($business,$catalog);$t=self::term($business,$catalog);abort_unless($t,404);
   DB::table('bp_sb_license_term')->where(['business_id'=>$business,'catalog_id'=>$catalog])->update(['suspended'=>$hold?1:0]);
   self::audit($business,$hold?'SB_LICENSE_SUSPENDED':'SB_LICENSE_RESUMED',$catalog);if((bool)$t->suspended!==$hold)Notifications::license($business,'state:'.(string)Str::uuid(),$hold?'Lisensi uji ditangguhkan.':'Lisensi uji diaktifkan kembali.');
  });
 }
 public static function tick(string $business,\DateTimeImmutable $at):void{
  if(!self::enabled())return;
  foreach(DB::table('bp_sb_license_term')->where('business_id',$business)->where('catalog_id',SingleProduct::ID)->get() as $t){
   $expiry=new \DateTimeImmutable($t->expires_at,new \DateTimeZone('UTC'));$m=LicenseSandboxPolicy::reminder($expiry,$at);if(!$m)continue;
   $key=['business_id'=>$business,'catalog_id'=>$t->catalog_id,'expires_at'=>$t->expires_at,'milestone'=>$m];
   if(DB::table('bp_sb_license_reminder')->where($key)->exists())continue;
   $text='PREVIEW LISENSI · '.$m."\nBerakhir WIB: ".$expiry->setTimezone(new \DateTimeZone('Asia/Jakarta'))->format('d/m/Y H:i')."\nPerpanjang melalui Admin Pusat. Tidak ada pesan nyata.";
   DB::table('bp_sb_license_reminder')->insert($key+['preview_text'=>$text,'virtual_at'=>$at]);Notifications::license($business,'reminder:'.$t->expires_at.':'.$m,$text);
  }
 }
 private static function audit(string $business,string $action,string $catalog):void{
  DB::table('bp_audit')->insert(['business_id'=>$business,'action'=>$action,'details'=>json_encode(['catalog_id'=>$catalog,'mode'=>'SANDBOX'],JSON_THROW_ON_ERROR)]);
 }
}
