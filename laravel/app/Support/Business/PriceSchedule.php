<?php
declare(strict_types=1);
namespace App\Support\Business;
use Illuminate\Support\Facades\{DB,Validator};
use Illuminate\Support\Str;
use DateTimeImmutable;
use DateTimeZone;
final class PriceSchedule{
 public static function ready():bool{return DB::getSchemaBuilder()->hasTable('bp_price_schedule_draft');}
 private static function scope(string $biz,?string $bot,?int $actor):object{
  abort_unless(self::ready()&&RuntimeGuard::check('bp_web'),503);
  $b=DB::table('bp_business')->where(['id'=>$biz,'status'=>'DRAFT'])->lockForUpdate()->first();abort_unless($b,409);
  abort_unless(DB::table('bp_license')->where(['business_id'=>$biz,'catalog_id'=>SingleProduct::ID,'status'=>'DRAFT'])->exists(),409,'Lisensi draft tidak tersedia.');
  if($actor!==null){
   abort_unless($bot!==null&&MenuPreview::enabled()&&config('business.price_preview')===true,403);
   $t=DB::table('bp_bot')->where(['business_id'=>$biz,'id'=>$bot])->lockForUpdate()->first();$o=DB::table('bp_owner')->where(['business_id'=>$biz,'telegram_user_id'=>$actor])->lockForUpdate()->first();
   abort_unless($t&&BotConnection::approved((string)$t->telegram_bot_id)&&BotMenu::role($t,$b,$o,$actor)==='OWNER',403);
  }else abort_unless($bot===null,403);
  return $b;
 }
 private static function actor(?int $a):string{return $a===null?'SUPERADMIN':'OWNER:'.$a;}
 private static function offer(string $biz,string $currency):?object{
  $rows=DB::table('bp_offer')->where(['business_id'=>$biz,'catalog_id'=>SingleProduct::ID,'currency'=>$currency])->lockForUpdate()->get();
  abort_unless($rows->count()<=1,409,'Penawaran ganda perlu audit.');$o=$rows->first();abort_if($o&&$o->status!=='DRAFT',409);return $o;
 }
 private static function rev(string $biz,?object $o):int{return $o?(int)(DB::table('bp_price_current')->where(['business_id'=>$biz,'offer_id'=>$o->id])->value('revision')??0):0;}
 private static function audit(string $biz,?int $actor,string $action,array $d):void{DB::table('bp_audit')->insert(['business_id'=>$biz,'actor_telegram_id'=>$actor,'action'=>$action,'details'=>json_encode($d+['source'=>self::actor($actor)],JSON_THROW_ON_ERROR)]);}
 public static function parseDate(string $s,string $tz):DateTimeImmutable{
  $v=DateTimeImmutable::createFromFormat('!Y-m-d H:i',$s,new DateTimeZone($tz));
  abort_unless($v&&$v->format('Y-m-d H:i')===$s,422,'Tanggal atau jam tidak valid.');
  return $v->setTimezone(new DateTimeZone('UTC'));
 }
 public static function draft(string $biz,?string $bot,?int $actor,array $raw):array{
  return DB::transaction(function()use($biz,$bot,$actor,$raw){
   $b=self::scope($biz,$bot,$actor);
   $d=Validator::make($raw,['currency'=>'required|in:IDR,XTR','normal'=>'required|integer|min:1|max:999999999','promo'=>'nullable|integer|min:1|max:999999999','start'=>'nullable|string|max:16','end'=>'nullable|string|max:16','days'=>'nullable|integer|min:1|max:365'])->validate();
   $currency=$d['currency'];$normal=(int)$d['normal'];$promo=isset($d['promo'])?(int)$d['promo']:null;
   abort_if($currency==='XTR'&&$normal>100000,422);$start=null;$end=null;$now=now('UTC');
   if($promo!==null){
    abort_unless($promo<$normal,422,'Harga promo harus lebih rendah dari harga normal.');
    if(isset($d['days'])){abort_if(isset($d['start'])||isset($d['end']),422);$start=$now->copy();$end=$now->copy()->addDays((int)$d['days']);}
    else{abort_unless(isset($d['start'],$d['end']),422,'Tentukan jadwal promo.');$start=self::parseDate($d['start'],$b->timezone);$end=self::parseDate($d['end'],$b->timezone);}
    abort_unless($end>$start&&$end>$now&&$end<=(clone $start)->modify('+365 days'),422,'Jadwal promo tidak valid atau telah berakhir.');
   }else abort_if(isset($d['start'])||isset($d['end'])||isset($d['days']),422,'Jadwal memerlukan harga promo.');
   $o=self::offer($biz,$currency);$nonce=bin2hex(random_bytes(16));$key=['business_id'=>$biz,'currency'=>$currency];
   $row=['actor'=>self::actor($actor),'bot_id'=>$bot,'base_offer'=>$o->id??null,'base_revision'=>self::rev($biz,$o),'normal_amount'=>$normal,'promo_amount'=>$promo,'promo_start'=>$start?->format('Y-m-d H:i:s'),'promo_end'=>$end?->format('Y-m-d H:i:s'),'nonce_hash'=>hash('sha256',$nonce),'expires_at'=>$now->copy()->addMinutes(10)];
   DB::table('bp_price_schedule_draft')->updateOrInsert($key,$row);self::audit($biz,$actor,'PRICE_SCHEDULE_DRAFTED',['currency'=>$currency]);
   return ['nonce'=>$nonce,'currency'=>$currency,'normal'=>$normal,'promo'=>$promo,'start'=>$row['promo_start'],'end'=>$row['promo_end'],'timezone'=>$b->timezone];
  });
 }
 public static function confirm(string $biz,?string $bot,?int $actor,string $currency,string $nonce):int{
  return DB::transaction(function()use($biz,$bot,$actor,$currency,$nonce){
   self::scope($biz,$bot,$actor);$key=['business_id'=>$biz,'currency'=>$currency];$d=DB::table('bp_price_schedule_draft')->where($key)->lockForUpdate()->first();$now=now('UTC');
   abort_unless($d&&$d->actor===self::actor($actor)&&$d->bot_id===$bot&&preg_match('/^[a-f0-9]{32}$/D',$nonce)&&hash_equals($d->nonce_hash,hash('sha256',$nonce))&&\Carbon\CarbonImmutable::parse($d->expires_at,'UTC')->gt($now),409,'Draft tidak berlaku atau bukan milik Anda.');
   $o=self::offer($biz,$currency);$rev=self::rev($biz,$o);abort_unless(($o->id??null)===$d->base_offer&&$rev===(int)$d->base_revision,409,'Harga sudah berubah. Buat preview baru.');
   abort_if($d->promo_end!==null&&\Carbon\CarbonImmutable::parse($d->promo_end,'UTC')->lte($now),409,'Promo sudah berakhir.');
   if(!$o){$id=(string)Str::uuid();DB::table('bp_offer')->insert(['business_id'=>$biz,'id'=>$id,'catalog_id'=>SingleProduct::ID,'currency'=>$currency,'status'=>'DRAFT']);}else $id=$o->id;
   $scope=['business_id'=>$biz,'offer_id'=>$id];$new=$rev+1;
   DB::table('bp_price')->insert($scope+['revision'=>$new,'normal_amount'=>$d->normal_amount,'promo_amount'=>$d->promo_amount,'promo_start'=>$d->promo_start,'promo_end'=>$d->promo_end,'changed_by'=>$actor]);
   DB::table('bp_price_current')->updateOrInsert($scope,['revision'=>$new]);
   DB::table('bp_price_schedule_draft')->where($key)->update(['expires_at'=>$now,'nonce_hash'=>hash('sha256',random_bytes(32))]);
   self::audit($biz,$actor,'PRICE_SCHEDULE_CONFIRMED',['currency'=>$currency,'offer_id'=>$id,'revision'=>$new]);
   return $new;
  });
 }
 public static function data(string $biz,string $currency='IDR',?DateTimeImmutable $at=null):array{
  $b=DB::table('bp_business')->where('id',$biz)->first();abort_unless($b,404);
  $at??=new DateTimeImmutable('now',new DateTimeZone('UTC'));
  $o=DB::table('bp_offer')->where(['business_id'=>$biz,'catalog_id'=>SingleProduct::ID,'currency'=>$currency])->get();
  abort_unless($o->count()<=1,409,'Penawaran ganda perlu audit.');$o=$o->first();$current=null;$history=collect();$status='UNSET';$amount=null;$target=null;
  if($o){$k=['business_id'=>$biz,'offer_id'=>$o->id];$rev=DB::table('bp_price_current')->where($k)->value('revision');$current=$rev?DB::table('bp_price')->where($k+['revision'=>$rev])->first():null;$history=DB::table('bp_price')->where($k)->orderByDesc('revision')->limit(30)->get();}
  $initial=$currency==='IDR'?DB::table('bp_partner_profile')->where('business_id',$biz)->value('initial_price'):null;
  if($current){$amount=PricePolicy::snapshot($biz,$o,$current,$at)['amount'];$status='NORMAL';
   if($current->promo_amount!==null){$start=new DateTimeImmutable($current->promo_start,new DateTimeZone('UTC'));$end=new DateTimeImmutable($current->promo_end,new DateTimeZone('UTC'));if($at<$start){$status='SCHEDULED';$target=$start->getTimestamp();}elseif($at<$end){$status='PROMO';$target=$end->getTimestamp();}else $status='ENDED';}
  }elseif($initial!==null){$status='INITIAL_DRAFT';$amount=(int)$initial;}
  return ['business'=>$b,'currency'=>$currency,'current'=>$current,'history'=>$history,'initial'=>$initial,'amount'=>$amount,'status'=>$status,'target'=>$target,'now'=>$at->getTimestamp()];
 }
 public static function text(array $d):string{
  $fmt=fn($n)=>$d['currency'].' '.number_format((int)$n,0,',','.');
  $s="Harga draft — penjualan OFF\nStatus: ".$d['status']."\nHarga saat ini (uji): ".($d['amount']===null?'Belum diisi':$fmt($d['amount']));
  if($d['current']){$p=$d['current'];$s.="\nNormal: ".$fmt($p->normal_amount);if($p->promo_amount!==null){$tz=new DateTimeZone($d['business']->timezone);$s.="\nPromo: ".$fmt($p->promo_amount)."\n".(new DateTimeImmutable($p->promo_start,new DateTimeZone('UTC')))->setTimezone($tz)->format('d/m/Y H:i')." – ".(new DateTimeImmutable($p->promo_end,new DateTimeZone('UTC')))->setTimezone($tz)->format('d/m/Y H:i').' '.$tz->getName();}}
  if($d['target']!==null){$left=max(0,$d['target']-$d['now']);$s.="\nSisa: ".intdiv($left,86400).' hari '.intdiv($left%86400,3600).' jam '.intdiv($left%3600,60).' menit (saat preview).';}
  $s.="\nRiwayat revisi:";foreach($d['history']->take(5) as $p)$s.="\n#".$p->revision.' '.$fmt($p->normal_amount).' · '.($p->changed_by===null?'Superadmin':'OWNER').' · '.$p->created_at.' UTC';
  return $s;
 }
}
