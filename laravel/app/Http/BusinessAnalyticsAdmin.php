<?php
declare(strict_types=1);
namespace App\Http;
use App\Support\Business\BusinessAnalytics as A;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
final class BusinessAnalyticsAdmin{
 public function page(Request $r){
  abort_unless(BusinessAdmin::canPreview($r),403);
  $d=$r->validate(['business'=>'nullable|uuid','period'=>'nullable|in:daily,weekly,monthly']);$biz=$d['business']??null;$period=$d['period']??'daily';
  $businesses=DB::table('bp_business')->orderBy('name')->get(['id','name']);$selected=$biz===null?null:$businesses->firstWhere('id',$biz);abort_if($biz!==null&&!$selected,404);
  $snapshot=A::snapshot($biz);$report=A::report($biz,$period,new \DateTimeImmutable('now',new \DateTimeZone('UTC')));$history=A::history($biz);
  return view('business.business-analytics',compact('businesses','selected','snapshot','report','history','period'));
 }
}
