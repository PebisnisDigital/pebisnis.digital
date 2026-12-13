<?php
declare(strict_types=1);
namespace App\Support\Business;
use App\Http\BusinessAdmin;
use Illuminate\Support\Facades\DB;
final class SandboxReports{
 public static function enabled():bool{return BusinessAdmin::ready()&&config('business.report_sandbox')===true&&getenv('BUSINESS_SEND_LIVE')!=='1'&&getenv('BUSINESS_PAYMENT_LIVE')!=='1';}
 private static function scope(string $table,?string $business){
  $q=DB::table($table);if($business!==null)$q->where('business_id',$business);return $q;
 }
 private static function between($q,string $column,array $w){return $q->where($column,'>=',$w['start'])->where($column,'<',$w['end']);}
 public static function build(?string $business,string $period,\DateTimeImmutable $reference,bool $closed=false,bool $trend=false):array{
  abort_unless(self::enabled(),503,'Laporan sandbox terkunci.');
  $w=ReportPolicy::window($period,$reference,$closed);
  if($business!==null)abort_unless(DB::table('bp_business')->where('id',$business)->exists(),404);
  // Buyer/order/ledger dates are wall-clock UTC. Delivery dates are virtual UTC.
  // Never use a simulated delivery timestamp as proof of conversion attribution.
  $buyers=self::scope('bp_sandbox_buyer',$business);
  $new=self::between(clone $buyers,'created_at',$w)->count();
  $prior=(clone $buyers)->where('created_at','<',$w['start'])->count();
  $end=(clone $buyers)->where('created_at','<',$w['end'])->count();
  $cohort=DB::table('bp_sandbox_buyer as u')->join('bp_sandbox_order as o',function($j){$j->on('o.business_id','=','u.business_id')->on('o.buyer_id','=','u.id')->on('o.catalog_id','=','u.catalog_id');})->join('bp_sandbox_ledger as l',function($j){$j->on('l.business_id','=','o.business_id')->on('l.order_id','=','o.id');})->where('o.status','PAID');
  if($business!==null)$cohort->where('u.business_id',$business);
  self::between($cohort,'u.created_at',$w);self::between($cohort,'l.recorded_at',$w);
  $converted=$cohort->count();
  $orders=self::between(self::scope('bp_sandbox_order',$business),'created_at',$w)->count();
  $ledger=self::between(self::scope('bp_sandbox_ledger',$business),'recorded_at',$w);
  $money=(clone $ledger)->groupBy('currency')->selectRaw('currency,COUNT(*) AS sales,SUM(amount) AS total')->get()->map(fn($r)=>['currency'=>$r->currency,'sales'=>(int)$r->sales,'total'=>(string)$r->total])->all();
  $paid=(clone $ledger)->count();
  $events=self::between(self::scope('bp_sb_delivery_log',$business),'virtual_at',$w)->groupBy('kind','event')->selectRaw('kind,event,COUNT(*) AS n')->get();
  $delivery=[];foreach($events as $e)$delivery[$e->kind][$e->event]=(int)$e->n;
  $snap=(clone $buyers)->groupBy('status')->selectRaw('status,COUNT(*) AS n')->pluck('n','status')->map(fn($n)=>(int)$n)->all();
  $series=[];
  if($trend){
   // WIB has fixed UTC+7. Aggregate in DB rather than loading private records.
   $members=self::between(clone $buyers,'created_at',$w)->groupByRaw('DATE(DATE_ADD(created_at, INTERVAL 7 HOUR))')->selectRaw('DATE(DATE_ADD(created_at, INTERVAL 7 HOUR)) AS day,COUNT(*) AS n')->pluck('n','day');
   $sales=(clone $ledger)->groupByRaw('DATE(DATE_ADD(recorded_at, INTERVAL 7 HOUR))')->selectRaw('DATE(DATE_ADD(recorded_at, INTERVAL 7 HOUR)) AS day,COUNT(*) AS n')->pluck('n','day');
   $tz=new \DateTimeZone('Asia/Jakarta');$utc=new \DateTimeZone('UTC');
   $d=(new \DateTimeImmutable($w['start'],$utc))->setTimezone($tz);$stop=(new \DateTimeImmutable($w['end'],$utc))->setTimezone($tz);
   for(;$d<$stop;$d=$d->modify('+1 day')){$key=$d->format('Y-m-d');$series[]=['day'=>$key,'members'=>(int)($members[$key]??0),'sales'=>(int)($sales[$key]??0)];}
  }
  return ['window'=>$w,'period'=>$period,'new'=>$new,'prior'=>$prior,'end'=>$end,'growth'=> $prior>0?round(100*$new/$prior,2):null,'converted'=>$converted,'conversion'=>ReportPolicy::rate($converted,$new),'orders'=>$orders,'paid'=>$paid,'money'=>$money,'delivery'=>$delivery,'snapshot'=>$snap,'series'=>$series];
 }
 public static function text(array $r):string{
  $s=$r['snapshot'];$d=$r['delivery'];$lines=['LAPORAN UJI · '.strtoupper($r['period']),'Periode WIB: '.$r['window']['label'],'Member baru: '.$r['new'],'Total akhir periode: '.$r['end'],'Pertumbuhan: '.ReportPolicy::pct($r['growth']),'Checkout: '.$r['orders'],'Transaksi lunas: '.$r['paid'],'Konversi member baru dalam periode: '.ReportPolicy::pct($r['conversion']).' ('.$r['converted'].'/'.$r['new'].')','Omzet simulasi:'];
  foreach($r['money'] as $m)$lines[]=$m['currency'].' '.$m['total'].' ('.$m['sales'].' transaksi)';
  if(!$r['money'])$lines[]='Belum ada transaksi simulasi.';
  $lines[]='Materi simulasi: '.($d['EPISODE']['SEND_SIMULATED']??0);$lines[]='Follow up simulasi: '.($d['FOLLOWUP']['SEND_SIMULATED']??0);
  $lines[]='Gagal final: '.(($d['EPISODE']['FAILED']??0)+($d['FOLLOWUP']['FAILED']??0));
  $lines[]='Status saat laporan dibuat — gratis '.($s['FREE']??0).', pending '.($s['PENDING']??0).', lunas '.($s['PAID']??0);
  $lines[]='Pembayaran/waktu daftar: waktu nyata sandbox. Delivery: waktu virtual. Tidak ada atribusi follow up ke penjualan.';
  return implode("\n",$lines);
 }
 // Generate only closed periods on a virtual tick. Called under the business lock.
 public static function tick(string $business,\DateTimeImmutable $reference):void{
  if(!self::enabled())return;
  foreach(['daily','weekly','monthly'] as $period){
   $w=ReportPolicy::window($period,$reference,true);
   $key=['business_id'=>$business,'period'=>$period,'period_start'=>$w['start']];
   if(DB::table('bp_sb_report')->where($key)->exists())continue;
   $r=self::build($business,$period,$reference,true);
   DB::table('bp_sb_report')->insert($key+['period_end'=>$w['end'],'payload'=>json_encode($r,JSON_THROW_ON_ERROR),'preview_text'=>self::text($r),'generated_at'=>now('UTC'),'virtual_at'=>$reference]);
  }
 }
}
