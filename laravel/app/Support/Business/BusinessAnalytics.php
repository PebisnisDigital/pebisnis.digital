<?php
declare(strict_types=1);
namespace App\Support\Business;
use Illuminate\Support\Facades\DB;
use DateTimeImmutable;
use DateTimeZone;
final class BusinessAnalytics{
 public static function ready():bool{return BuyerAccess::ready()&&ManualPayment::ready()&&BuatQrisSandbox::ready();}
 private static function guard(?string $biz):void{
  abort_unless(self::ready()&&RuntimeGuard::check('bp_web'),503);
  if($biz!==null)abort_unless(DB::table('bp_business')->where('id',$biz)->exists(),404);
 }
 private static function scoped(string $table,?string $biz,string $col='business_id'){
  $q=DB::table($table);if($biz!==null)$q->where($col,$biz);return $q;
 }
 private static function invoices(?string $biz,string $kind,string $now){
  $manual=$kind==='MANUAL';$table=$manual?'bp_manual_invoice':'bp_qris_invoice';
  $q=self::scoped($table.' as i',$biz,'i.business_id')->where('i.catalog_id',SingleProduct::ID)
   ->leftJoin('bp_invoice_buyer as b',function($j)use($kind){$j->on('b.business_id','=','i.business_id')->on('b.invoice_id','=','i.id')->where('b.source_kind',$kind);});
  $paid=$manual?"i.status='APPROVED' AND i.reviewed_at IS NOT NULL AND i.proof_encrypted IS NOT NULL AND i.access_state='AWAITING_STAGE15'":"i.status='PAID' AND i.paid_at IS NOT NULL AND i.provider_id LIKE 'MOCK-%' AND i.access_state='AWAITING_STAGE15' AND i.credit_amount IS NOT NULL AND i.admin_fee IS NOT NULL AND i.credit_amount+i.admin_fee=i.amount";
  $pending=$manual?"i.status='PENDING' OR (i.status='WAITING_PROOF' AND i.expires_at>?)":"i.status='PENDING' AND i.expires_at>?";
  $when=$manual?'i.reviewed_at':'i.paid_at';$total=$manual?'i.amount':'i.total_amount';$fee=$manual?'NULL':'i.admin_fee';$net=$manual?'i.amount':'i.credit_amount';
  return $q->select('i.business_id','i.id','i.created_at','b.telegram_user_id','b.access_id')
   ->selectRaw('? AS method, i.status AS raw_status, i.amount AS amount, '.$total.' AS billed, CASE WHEN '.$paid.' THEN '.$when.' ELSE NULL END AS settled_at, CASE WHEN '.$paid.' THEN '.$fee.' ELSE NULL END AS fee, CASE WHEN '.$paid.' THEN '.$net.' ELSE NULL END AS net, CASE WHEN '.$paid.' THEN \'PAID\' WHEN ('.$pending.') THEN \'PENDING\' WHEN i.status IN (\'WAITING_PROOF\',\'PENDING\',\'EXPIRED\') THEN \'EXPIRED\' WHEN i.status IN (\'APPROVED\',\'PAID\',\'REVIEW\') THEN \'REVIEW\' ELSE i.status END AS state',[$kind,$now]);
 }
 private static function tx(?string $biz,string $now){
  return DB::query()->fromSub(self::invoices($biz,'MANUAL',$now)->unionAll(self::invoices($biz,'QRIS',$now)),'t');
 }
 private static function identities(?string $biz,string $now){
  $members=self::scoped('bp_member',$biz)->select('business_id','telegram_user_id')->selectRaw("CASE paid_status WHEN 'PAID' THEN 3 WHEN 'PENDING' THEN 2 ELSE 1 END AS rank_value");
  $access=self::scoped('bp_buyer_access',$biz)->where('catalog_id',SingleProduct::ID)->select('business_id','telegram_user_id')->selectRaw('4 AS rank_value');
  $claims=self::tx($biz,$now)->whereNotNull('telegram_user_id')->select('business_id','telegram_user_id')->selectRaw("CASE state WHEN 'PAID' THEN 4 WHEN 'PENDING' THEN 2 ELSE 1 END AS rank_value");
  return DB::query()->fromSub($members->unionAll($access)->unionAll($claims),'u')->groupBy('business_id','telegram_user_id')->select('business_id','telegram_user_id')->selectRaw('MAX(rank_value) AS rank_value');
 }
 private static function members(?string $biz,string $now):array{
  $r=DB::query()->fromSub(self::identities($biz,$now),'m')->selectRaw('COUNT(*) AS total, SUM(rank_value=1) AS free, SUM(rank_value=2) AS pending, SUM(rank_value=3) AS legacy_paid, SUM(rank_value=4) AS paid')->first();
  $d=[];foreach(['total','free','pending','legacy_paid','paid'] as $k)$d[$k]=(int)$r->$k;
  $d['active_access']=self::scoped('bp_buyer_access',$biz)->where(['catalog_id'=>SingleProduct::ID,'status'=>'GRANTED'])->count();
  $d['revoked']=self::scoped('bp_buyer_access',$biz)->where(['catalog_id'=>SingleProduct::ID,'status'=>'REVOKED'])->count();
  $d['conversion']=ReportPolicy::rate($d['paid'],$d['total']);return $d;
 }
 private static function finance($q):array{
  $r=(clone $q)->where('state','PAID')->selectRaw("COUNT(*) AS paid_orders, COALESCE(SUM(amount),0) AS turnover, COALESCE(SUM(billed),0) AS billed, COALESCE(SUM(fee),0) AS fees, COALESCE(SUM(net),0) AS net, COALESCE(SUM(method='MANUAL'),0) AS manual_paid, COALESCE(SUM(method='QRIS'),0) AS qris_paid, COALESCE(SUM(telegram_user_id IS NULL),0) AS unbound_paid")->first();
  $d=[];foreach(['paid_orders','turnover','billed','fees','net','manual_paid','qris_paid','unbound_paid'] as $k)$d[$k]=(int)$r->$k;
  $d['unique_code']=$d['billed']-$d['turnover'];return $d;
 }
 public static function snapshot(?string $biz):array{
  self::guard($biz);$now=now('UTC')->format('Y-m-d H:i:s.u');$q=self::tx($biz,$now);
  $states=(clone $q)->selectRaw('state,COUNT(*) AS n')->groupBy('state')->pluck('n','state');
  $d=self::finance($q);$d['states']=$states->map(fn($v)=>(int)$v)->all();$d['orders']=array_sum($d['states']);$d['pending_orders']=$d['states']['PENDING']??0;
  $d['members']=self::members($biz,$now);
  $d['duplicate_paid']=DB::query()->fromSub((clone $q)->where('state','PAID')->whereNotNull('telegram_user_id')->groupBy('business_id','telegram_user_id')->selectRaw('COUNT(*)-1 AS duplicates'),'p')->sum('duplicates');
  return $d;
 }
 public static function report(?string $biz,string $period,DateTimeImmutable $at):array{
  self::guard($biz);abort_unless(in_array($period,['daily','weekly','monthly'],true),422);
  $w=ReportPolicy::window($period,$at);$now=$at->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s.u');$q=self::tx($biz,$now);
  $until=min($w['end'].'.000000',$now);
  $created=(clone $q)->where('created_at','>=',$w['start'])->where('created_at','<',$w['end'])->where('created_at','<=',$until);
  $settled=(clone $q)->where('settled_at','>=',$w['start'])->where('settled_at','<',$w['end'])->where('settled_at','<=',$until);
  $cohort=(clone $created)->whereNotNull('telegram_user_id')->groupBy('business_id','telegram_user_id')->select('business_id','telegram_user_id')->selectRaw('MAX(CASE WHEN state=\'PAID\' AND settled_at>=? AND settled_at<? AND settled_at<=? THEN 1 ELSE 0 END) AS converted',[$w['start'],$w['end'],$until]);
  $c=DB::query()->fromSub($cohort,'c')->selectRaw('COUNT(*) AS known_buyers, COALESCE(SUM(converted),0) AS converted')->first();
  $out=self::finance($settled);$out['window']=$w;$out['period']=$period;$out['orders']=$created->count();$out['known_buyers']=(int)$c->known_buyers;$out['converted']=(int)$c->converted;$out['conversion']=ReportPolicy::rate($out['converted'],$out['known_buyers']);return $out;
 }
 public static function history(?string $biz,int $limit=50):object{
  self::guard($biz);return self::tx($biz,now('UTC')->format('Y-m-d H:i:s.u'))->orderByDesc('created_at')->orderByDesc('id')->limit(max(1,min(100,$limit)))->get();
 }
 public static function rupiah(int $n):string{return 'Rp'.number_format($n,0,',','.');}
 public static function text(array $d,bool $money=true):string{
  $m=$d['members'];$s="Member unik: ".$m['total']."\nGratis: ".$m['free']."\nPending: ".$m['pending']."\nLunas terverifikasi: ".$m['paid']."\nLunas lama belum rekonsiliasi: ".$m['legacy_paid']."\nAkses aktif: ".$m['active_access']." · Dicabut: ".$m['revoked']."\nKonversi member: ".ReportPolicy::pct($m['conversion']);
  if($money)$s.="\nInvoice: ".$d['orders']." · Pending: ".$d['pending_orders']."\nTransaksi lunas: ".$d['paid_orders']."\nOmzet uji: ".self::rupiah($d['turnover'])."\nBiaya tercatat: ".self::rupiah($d['fees'])."\nSaldo bersih transaksi: ".self::rupiah($d['net'])."\nBelum dikurangi biaya operasional/biaya manual yang tidak tercatat. Bukan profit usaha final.\nLunas tanpa identitas: ".$d['unbound_paid']." · Pembayaran tambahan: ".$d['duplicate_paid'];
  return $s;
 }
 public static function reportText(array $d):string{return "LAPORAN UJI · ".strtoupper($d['period'])."\nPeriode WIB: ".$d['window']['label']."\nInvoice dibuat: ".$d['orders']."\nLunas dalam periode: ".$d['paid_orders']."\nKonversi cohort checkout: ".ReportPolicy::pct($d['conversion'])." (".$d['converted']."/".$d['known_buyers'].")\nOmzet: ".self::rupiah($d['turnover'])."\nBiaya tercatat: ".self::rupiah($d['fees'])."\nSaldo bersih transaksi: ".self::rupiah($d['net'])."\nBelum dikurangi biaya operasional/biaya manual tidak tercatat.";}
}
