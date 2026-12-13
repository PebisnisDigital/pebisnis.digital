<?php
declare(strict_types=1);
namespace App\Http;
use App\Support\Business\BuatQrisSandbox as Q;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
final class BuatQrisAdmin{
 private static function guard(Request $r):void{abort_unless(BusinessAdmin::canPreview($r),403);}
 public function page(Request $r,string $id){self::guard($r);$b=DB::table('bp_business')->where('id',$id)->first();abort_unless($b,404);$f=$r->session()->pull('bp_qris_flash');return view('business.qris-admin',['business'=>$b,'configured'=>Q::configured($id),'rows'=>Q::rows($id),'link'=>is_array($f)&&($f['business']??null)===$id?$f['link']:null]);}
 public function issue(Request $r,string $id){self::guard($r);$d=$r->validate(['request_key'=>'required|uuid']);$p=Q::issue($id,$d['request_key']);return redirect('/admin/mitra/'.$id.'/qris')->with('bp_qris_flash',['business'=>$id,'link'=>$p['token']?Q::link($p['id'],$p['token']):null]);}
 public function simulate(Request $r,string $id,string $invoice){self::guard($r);$d=$r->validate(['state'=>'required|in:success,expired,failed','confirm'=>'accepted']);Q::simulate($id,$invoice,$d['state']);return redirect('/admin/mitra/'.$id.'/qris');}
}
