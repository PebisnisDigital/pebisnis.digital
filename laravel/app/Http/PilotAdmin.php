<?php
declare(strict_types=1);
namespace App\Http;
use App\Support\Business\PilotReadiness;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
final class PilotAdmin{
 public function page(Request $r){
  abort_unless(BusinessAdmin::canPreview($r),403);
  $report=PilotReadiness::configured();
  $centers=DB::table('bp_business as b')->leftJoin('bp_bot as t','t.business_id','=','b.id')->where(['b.kind'=>'FIRST_PARTY','b.status'=>'DRAFT'])->orderBy('b.name')->get(['b.id as business_id','b.name','t.id as bot_id','t.username','t.status','t.connection_state']);
  return view('business.pilot-readiness',compact('report','centers'));
 }
}
