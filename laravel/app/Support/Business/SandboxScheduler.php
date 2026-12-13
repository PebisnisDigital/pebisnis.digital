<?php
declare(strict_types=1);
namespace App\Support\Business;
use App\Http\BusinessAdmin;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Carbon\CarbonImmutable;
final class SandboxScheduler{
 public static function enabled():bool{return BusinessAdmin::ready()&&config('business.scheduler_sandbox')===true&&getenv('BUSINESS_SEND_LIVE')!=='1'&&getenv('BUSINESS_PAYMENT_LIVE')!=='1';}
 private static function guard():void{abort_unless(self::enabled(),503,'Scheduler sandbox terkunci.');}
 private static function business(string $id):void{
  $b=DB::table('bp_business')->where('id',$id)->lockForUpdate()->first();abort_unless($b&&$b->status==='DRAFT',409);
 }
 private static function clock(string $id):CarbonImmutable{
  $r=DB::table('bp_sb_clock')->where('business_id',$id)->lockForUpdate()->first();
  if($r)return CarbonImmutable::parse($r->virtual_at,'UTC');
  $at=CarbonImmutable::now('UTC');DB::table('bp_sb_clock')->insert(['business_id'=>$id,'virtual_at'=>$at]);return $at;
 }
 public static function fixture(string $business,string $botId,string $catalog,?string $buyerId,string $origin,?int $last,bool $consent):void{
  self::guard();SingleProduct::require($catalog);DB::transaction(function()use($business,$botId,$catalog,$buyerId,$origin,$last,$consent){
   self::business($business);$at=self::clock($business);
   $bot=DB::table('bp_bot')->where(['business_id'=>$business,'id'=>$botId])->first(['status','telegram_bot_id']);
   abort_unless($bot&&in_array($bot->status,['DRAFT','VERIFIED'],true)&&BotConnection::approved((string)$bot->telegram_bot_id),409,'Gunakan bot baru yang diizinkan.');
   abort_unless(DB::table('bp_license')->where(['business_id'=>$business,'catalog_id'=>$catalog,'status'=>'DRAFT'])->exists(),409);
   $id=$buyerId??(string)Str::uuid();$key=['business_id'=>$business,'id'=>$id];
   if($buyerId){$buyer=DB::table('bp_sandbox_buyer')->where($key+['catalog_id'=>$catalog])->lockForUpdate()->first();abort_unless($buyer,404);}
   else{$buyer=(object)['status'=>'FREE','followup_enabled'=>0];DB::table('bp_sandbox_buyer')->insert($key+['catalog_id'=>$catalog,'status'=>'FREE','daily_enabled'=>1,'followup_enabled'=>0,'created_at'=>now('UTC')]);}
   abort_if(DB::table('bp_sb_schedule')->where(['business_id'=>$business,'buyer_id'=>$id])->exists(),409,'Fixture sudah ada; progres tidak boleh di-reset.');
   try{$p=SchedulerPolicy::initial($origin,$last,$consent,$buyer->status==='PAID');}catch(\InvalidArgumentException){abort(422,'Progres fixture tidak valid.');}
   DB::table('bp_sb_schedule')->insert(['business_id'=>$business,'buyer_id'=>$id,'catalog_id'=>$catalog,'bot_id'=>$botId,'origin'=>$origin,'last_completed'=>$p['last_completed'],'state'=>$p['state'],'next_due_at'=>$p['state']==='READY'?$at:null,'followup_due_at'=>$p['state']!=='HOLD'&&$buyer->status==='PENDING'&&$consent?$at:null]);
  });
 }
 public static function tick(string $business,int $minutes,bool $fail=false):array{
  self::guard();abort_unless($minutes>=0&&$minutes<=1440,422);
  return DB::transaction(function()use($business,$minutes,$fail){
   self::business($business);$at=self::clock($business)->addMinutes($minutes);
   DB::table('bp_sb_clock')->where('business_id',$business)->update(['virtual_at'=>$at]);
   $result=['planned'=>0,'sent'=>0,'retried'=>0,'failed'=>0,'cancelled'=>0,'deleted'=>0];
   // Work only synthetic rows. No real chat IDs, token decrypt, media bytes, API or outbound queue.
   $schedules=DB::table('bp_sb_schedule as s')->join('bp_sandbox_buyer as u',function($j){$j->on('u.business_id','=','s.business_id')->on('u.id','=','s.buyer_id')->on('u.catalog_id','=','s.catalog_id');})->where('s.business_id',$business)->where('s.catalog_id',SingleProduct::ID)->where(function($q)use($at){$q->where('s.next_due_at','<=',$at)->orWhere('s.followup_due_at','<=',$at);});
   $schedules->whereIn('u.status',['FREE','PENDING'])->where(function($q)use($at){
    $q->where(function($q)use($at){$q->where('u.daily_enabled',1)->where('s.state','READY')->where('s.origin','<>','UNKNOWN')->where('s.next_due_at','<=',$at);})
      ->orWhere(function($q)use($at){$q->where('u.status','PENDING')->where('u.followup_enabled',1)->whereIn('s.state',['READY','COMPLETE'])->where('s.origin','<>','UNKNOWN')->where('s.followup_due_at','<=',$at);});
   });
   if(LicenseSandbox::enabled())$schedules->whereExists(function($q)use($at){$q->selectRaw('1')->from('bp_sb_license_term as t')->whereColumn('t.business_id','s.business_id')->whereColumn('t.catalog_id','s.catalog_id')->where('t.suspended',0)->where('t.starts_at','<=',$at)->where('t.expires_at','>',$at);});
   $schedules=$schedules->orderByRaw('LEAST(COALESCE(s.next_due_at, s.followup_due_at), COALESCE(s.followup_due_at,s.next_due_at))')->orderBy('s.buyer_id')->limit(100)->get(['s.*','u.status as buyer_status','u.daily_enabled','u.followup_enabled']);
   foreach($schedules as $s){
    if(!LicenseSandbox::allows($business,$s->catalog_id,$at))continue;
    $buyer=(object)['status'=>$s->buyer_status,'daily_enabled'=>$s->daily_enabled,'followup_enabled'=>$s->followup_enabled];
    foreach(['EPISODE','FOLLOWUP'] as $kind){
     $due=$kind==='EPISODE'?$s->next_due_at:$s->followup_due_at;
     if(!$due||CarbonImmutable::parse($due,'UTC')->gt($at)||!SchedulerPolicy::maySend($buyer,$s,$kind))continue;
     $seq=$kind==='EPISODE'?(int)$s->last_completed+1:(int)$s->followup_seq+1;
     $key=['business_id'=>$business,'buyer_id'=>$s->buyer_id,'kind'=>$kind,'seq'=>$seq];
     if(!DB::table('bp_sb_job')->where($key)->exists()){DB::table('bp_sb_job')->insert($key+['bot_id'=>$s->bot_id,'due_at'=>$due]);$result['planned']++;}
    }
   }
   $jobs=DB::table('bp_sb_job')->where('business_id',$business)->whereIn('state',['PENDING','RETRY'])->where('due_at','<=',$at);
   if(LicenseSandbox::enabled())$jobs->whereExists(function($q)use($at){$q->selectRaw('1')->from('bp_sb_schedule as s')->join('bp_sb_license_term as t',function($j){$j->on('t.business_id','=','s.business_id')->on('t.catalog_id','=','s.catalog_id');})->whereColumn('s.business_id','bp_sb_job.business_id')->whereColumn('s.buyer_id','bp_sb_job.buyer_id')->where('t.suspended',0)->where('t.starts_at','<=',$at)->where('t.expires_at','>',$at);});
   $jobs=$jobs->orderBy('due_at')->orderBy('buyer_id')->orderBy('kind')->limit(200)->lockForUpdate()->get();
   foreach($jobs as $j){
    $key=['business_id'=>$business,'buyer_id'=>$j->buyer_id,'kind'=>$j->kind,'seq'=>$j->seq];
    $sk=['business_id'=>$business,'buyer_id'=>$j->buyer_id];$s=DB::table('bp_sb_schedule')->where($sk+['bot_id'=>$j->bot_id])->lockForUpdate()->first();
    $u=DB::table('bp_sandbox_buyer')->where(['business_id'=>$business,'id'=>$j->buyer_id])->lockForUpdate()->first();
    $bot=DB::table('bp_bot')->where(['business_id'=>$business,'id'=>$j->bot_id])->first(['status','telegram_bot_id']);
    if($s&&!LicenseSandbox::allows($business,$s->catalog_id,$at))continue; // hold, do not cancel or advance
    $expected=$s?($j->kind==='EPISODE'?(int)$s->last_completed+1:(int)$s->followup_seq+1):0;
    if(!$s||!$u||!$bot||!in_array($bot->status,['DRAFT','VERIFIED'],true)||!BotConnection::approved((string)$bot->telegram_bot_id)||!SchedulerPolicy::maySend($u,$s,$j->kind)||(int)$j->seq!==$expected){
     DB::table('bp_sb_job')->where($key)->update(['state'=>'CANCELLED']);if($s&&(int)$j->seq===$expected)DB::table('bp_sb_schedule')->where($sk)->update($j->kind==='EPISODE'?['state'=>'HOLD','next_due_at'=>null]:['followup_due_at'=>null]);self::log($j,'CANCELLED',$at);$result['cancelled']++;continue;
    }
    $attempt=(int)$j->attempts+1;
    if($fail){
     $r=SchedulerPolicy::retry($attempt,$at);
     DB::table('bp_sb_job')->where($key)->update(['state'=>$r['state'],'due_at'=>$r['due'],'attempts'=>$attempt]);
     if($r['state']==='FAILED'){
      DB::table('bp_sb_schedule')->where($sk)->update($j->kind==='EPISODE'?['state'=>'HOLD','next_due_at'=>null]:['followup_due_at'=>null]);
      $result['failed']++;
     }else{
      DB::table('bp_sb_schedule')->where($sk)->update([$j->kind==='EPISODE'?'next_due_at':'followup_due_at'=>$r['due']]);$result['retried']++;
     }
     self::log($j,$r['state'],$at);continue;
    }
    $parts=$j->kind==='EPISODE'?['IMAGE','TEXT']:['FOLLOWUP'];
    foreach($parts as $i=>$part)DB::table('bp_sb_message')->insert($key+['part_no'=>$i+1,'part_kind'=>$part,'simulated_at'=>$at,'delete_due_at'=>$j->kind==='EPISODE'?SchedulerPolicy::deleteDue($at):null]);
    DB::table('bp_sb_job')->where($key)->update(['state'=>'SIMULATED','attempts'=>$attempt,'sent_at'=>$at]);
    $next=SchedulerPolicy::nextDaily($at);
    DB::table('bp_sb_schedule')->where($sk)->update($j->kind==='EPISODE'?['last_completed'=>$j->seq,'state'=>(int)$j->seq===365?'COMPLETE':'READY','next_due_at'=>(int)$j->seq===365?null:$next]:['followup_seq'=>$j->seq,'followup_due_at'=>$next]);
    self::log($j,'SEND_SIMULATED',$at);$result['sent']++;
   }
   // Delete every simulated episode part independently, even after settlement.
   $deletes=DB::table('bp_sb_message as m')->join('bp_sb_job as j',function($q){$q->on('j.business_id','=','m.business_id')->on('j.buyer_id','=','m.buyer_id')->on('j.kind','=','m.kind')->on('j.seq','=','m.seq');})->where('m.business_id',$business)->whereNull('m.deleted_at')->where('m.delete_due_at','<=',$at)->orderBy('m.id')->limit(500)->get(['m.id','j.business_id','j.buyer_id','j.bot_id','j.kind','j.seq']);
   foreach($deletes as $d){DB::table('bp_sb_message')->where(['business_id'=>$business,'id'=>$d->id])->whereNull('deleted_at')->update(['deleted_at'=>$at]);self::log($d,'DELETE_SIMULATED',$at);$result['deleted']++;}
   LicenseSandbox::tick($business,$at);
   SandboxReports::tick($business,$at);
   return $result;
  });
 }
 // Called inside the payment transaction, after the same business row lock.
 public static function stopPaid(string $business,string $buyer):void{
  $s=DB::table('bp_sb_schedule')->where(['business_id'=>$business,'buyer_id'=>$buyer])->first();if(!$s)return;
  $at=self::clock($business);
  $jobs=DB::table('bp_sb_job')->where(['business_id'=>$business,'buyer_id'=>$buyer])->whereIn('state',['PENDING','RETRY'])->lockForUpdate()->get();
  foreach($jobs as $j){DB::table('bp_sb_job')->where(['business_id'=>$business,'buyer_id'=>$buyer,'kind'=>$j->kind,'seq'=>$j->seq])->update(['state'=>'CANCELLED']);self::log($j,'PAID_CANCELLED',$at);}
  DB::table('bp_sb_schedule')->where(['business_id'=>$business,'buyer_id'=>$buyer])->update(['state'=>$s->state==='COMPLETE'?'COMPLETE':'HOLD','next_due_at'=>null,'followup_due_at'=>null]);
 }
 private static function log(object $j,string $event,\DateTimeInterface $at):void{
  DB::table('bp_sb_delivery_log')->insert(['business_id'=>$j->business_id,'buyer_id'=>$j->buyer_id,'bot_id'=>$j->bot_id,'kind'=>$j->kind,'seq'=>$j->seq,'event'=>$event,'virtual_at'=>$at]);
 }
}
