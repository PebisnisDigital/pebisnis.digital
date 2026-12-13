<?php
declare(strict_types=1);
namespace App\Http;
use App\Support\Business\Campaigns as C;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
final class CampaignAdmin{
 private static function guard(Request $r):void{abort_unless(BusinessAdmin::canPreview($r)&&C::ready(),403);}
 public function page(Request $r,string $id){self::guard($r);$b=DB::table('bp_business')->where('id',$id)->first();abort_unless($b,404);$p=$r->session()->pull('bp_campaign_preview');return view('business.campaigns',['business'=>$b,'bots'=>DB::table('bp_bot')->where(['business_id'=>$id,'status'=>'VERIFIED','connection_state'=>'CONNECTED'])->get(['id','username']),'enabled'=>C::enabled($id),'rows'=>C::rows($id),'jobs'=>C::jobs($id),'logs'=>C::logs($id),'preview'=>is_array($p)&&($p['business']??null)===$id?$p:null]);}
 public function draft(Request $r,string $id){self::guard($r);$d=$r->validate(['bot'=>'required|uuid','segment'=>'required|in:FREE,PENDING,PAID','body'=>'nullable|string|max:1000','media'=>'nullable|string|max:2048','due'=>'required|date_format:Y-m-d\TH:i','template'=>'nullable|in:offer']);$p=C::draft($id,$d['bot'],null,$d['segment'],$d['body']??'',$d['media']??null,str_replace('T',' ',$d['due']),false,($d['template']??null)==='offer');return redirect('/admin/mitra/'.$id.'/broadcast')->with('bp_campaign_preview',$p+['business'=>$id]);}
 public function confirm(Request $r,string $id){self::guard($r);$d=$r->validate(['nonce'=>'required|string|size:32','confirm'=>'accepted']);$n=C::confirm($id,null,null,$d['nonce']);return redirect('/admin/mitra/'.$id.'/broadcast')->with('notice',$n.' penerima uji dijadwalkan.');}
 public function cancel(Request $r,string $id,string $campaign){self::guard($r);$r->validate(['confirm'=>'accepted']);C::cancel($id,null,null,$campaign);return redirect('/admin/mitra/'.$id.'/broadcast');}
 public function setting(Request $r,string $id){self::guard($r);$d=$r->validate(['enabled'=>'required|in:0,1']);C::set($id,null,null,(string)$d['enabled']==='1');return redirect('/admin/mitra/'.$id.'/broadcast');}
 public function tick(Request $r,string $id){self::guard($r);$d=$r->validate(['mode'=>'required|in:success,fail','confirm'=>'accepted']);return redirect('/admin/mitra/'.$id.'/broadcast')->with('notice',json_encode(C::tick($id,null,$d['mode']==='fail'),JSON_THROW_ON_ERROR));}
}
