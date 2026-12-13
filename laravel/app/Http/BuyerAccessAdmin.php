<?php
declare(strict_types=1);
namespace App\Http;
use App\Support\Business\BuyerAccess as A;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
final class BuyerAccessAdmin{
 private static function guard(Request $r):void{abort_unless(BusinessAdmin::canPreview($r),403);}
 public function page(Request $r,string $id){self::guard($r);$b=DB::table('bp_business')->where('id',$id)->first();abort_unless($b,404);$f=$r->session()->pull('bp_buyer_access_flash');return view('business.buyer-access-admin',['business'=>$b,'rows'=>A::rows($id),'flash'=>is_array($f)&&($f['business']??null)===$id?$f:null]);}
 public function issue(Request $r,string $id,string $grant){self::guard($r);$r->validate(['confirm'=>'accepted']);$token=A::issue($id,$grant);return redirect('/admin/mitra/'.$id.'/akses-pembeli')->with('bp_buyer_access_flash',['business'=>$id,'link'=>A::link($token)]);}
 public function revoke(Request $r,string $id,string $grant){self::guard($r);$r->validate(['confirm'=>'accepted']);A::revoke($id,$grant);return redirect('/admin/mitra/'.$id.'/akses-pembeli');}
}
