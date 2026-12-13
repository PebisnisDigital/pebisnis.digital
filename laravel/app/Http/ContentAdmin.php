<?php
declare(strict_types=1);
namespace App\Http;
use App\Support\Business\{CentralContent as C,ContentXlsx,SingleProduct};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
final class ContentAdmin{
 private static function guard(Request $r):void{abort_unless(BusinessAdmin::canPreview($r)&&C::ready(),403);}
 public function page(Request $r){self::guard($r);$p=$r->session()->pull('bp_content_preview');if(is_array($p)){$draft=DB::table('bp_content_import')->where(['id'=>$p['id'],'state'=>'DRAFT'])->first();$p=$draft?$p+['items'=>json_decode($draft->body,true,16,JSON_THROW_ON_ERROR)]:null;}$rows=C::latest()->orderBy('e.episode')->get(['e.episode','e.title','e.pillar','e.revision','u.image_url'])->keyBy('episode');$history=DB::table('bp_content_import')->where('state','IMPORTED')->orderByDesc('created_at')->limit(20)->get(['id','body','created_at']);$bots=DB::table('bp_bot as t')->join('bp_business as b','b.id','=','t.business_id')->where(['b.status'=>'DRAFT','t.status'=>'VERIFIED','t.connection_state'=>'CONNECTED'])->get(['t.id','t.business_id','t.username','b.name']);return view('business.central-content',['rows'=>$rows,'inventory'=>C::inventory(),'preview'=>$p,'history'=>$history,'bots'=>$bots]);}
 public function template(Request $r){self::guard($r);$p=tempnam(sys_get_temp_dir(),'bp-xlsx-');ContentXlsx::write($p);return response()->download($p,'template-materi-365.xlsx',['Content-Type'=>'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'])->deleteFileAfterSend(true);}
 public function preview(Request $r){self::guard($r);$r->validate(['file'=>'required|file|max:5120']);$p=C::preview($r->file('file')->getRealPath());$r->session()->put('bp_content_preview',['id'=>$p['id'],'nonce'=>$p['nonce'],'counts'=>$p['counts']]);return redirect('/admin/bank-materi');}
 public function confirm(Request $r){self::guard($r);$d=$r->validate(['id'=>'required|uuid','nonce'=>'required|string|size:64','confirm'=>'accepted']);$out=C::confirm($d['id'],$d['nonce']);return redirect('/admin/bank-materi')->with('notice',json_encode($out,JSON_THROW_ON_ERROR));}
 public function setting(Request $r){self::guard($r);$d=$r->validate(['business'=>'required|uuid','bot'=>'required|uuid','hour'=>'required|integer|min:0|max:23','enabled'=>'required|in:0,1']);C::set($d['business'],$d['bot'],null,(int)$d['hour'],(string)$d['enabled']==='1');return redirect('/admin/bank-materi');}
 public function tick(Request $r){self::guard($r);$d=$r->validate(['business'=>'required|uuid','confirm'=>'accepted']);return redirect('/admin/bank-materi')->with('notice',json_encode(C::tick($d['business']),JSON_THROW_ON_ERROR));}
}
