<?php
declare(strict_types=1);
namespace App\Http;
use App\Support\Business\ManualPayment as M;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
final class ManualPaymentAdmin{
 private static function guard(Request $r):void{abort_unless(BusinessAdmin::canPreview($r),403);}
 public function page(Request $r,string $id){self::guard($r);$b=DB::table('bp_business')->where('id',$id)->first();abort_unless($b,404);$f=$r->session()->pull('bp_manual_flash');return view('business.manual-admin',['business'=>$b,'bank'=>M::bank($id),'rows'=>M::rows($id),'flash'=>is_array($f)&&($f['business']??null)===$id?$f:null]);}
 public function bankDraft(Request $r,string $id){self::guard($r);$p=M::bankDraft($id,null,null,$r->only(['bank_name','bank_holder','bank_account']));return redirect('/admin/mitra/'.$id.'/pembayaran')->with('bp_manual_flash',['business'=>$id,'bank'=>$p]);}
 public function bankConfirm(Request $r,string $id){self::guard($r);$d=$r->validate(['nonce'=>'required|string|size:32','confirm'=>'accepted']);M::bankConfirm($id,null,null,$d['nonce']);return redirect('/admin/mitra/'.$id.'/pembayaran')->with('notice','Rekening draft tersimpan.');}
 public function issue(Request $r,string $id){self::guard($r);$d=$r->validate(['request_key'=>'required|uuid']);$p=M::issue($id,null,null,$d['request_key']);return redirect('/admin/mitra/'.$id.'/pembayaran')->with('bp_manual_flash',['business'=>$id,'link'=>$p['token']?M::link($p['id'],$p['token']):null]);}
 private function row(string $id,string $invoice):object{$p=M::invoice($invoice);abort_unless($p->business_id===$id,404);return $p;}
 public function review(Request $r,string $id,string $invoice){self::guard($r);return view('business.manual-review',['invoice'=>$this->row($id,$invoice),'base'=>'/admin/mitra/'.$id.'/pembayaran/'.$invoice]);}
 public function image(Request $r,string $id,string $invoice){self::guard($r);return response(M::image($this->row($id,$invoice)),200,['Content-Type'=>'image/jpeg']);}
 public function decide(Request $r,string $id,string $invoice){self::guard($r);$d=$r->validate(['decision'=>'required|in:APPROVED,REJECTED','confirm'=>'accepted']);M::decide($id,null,null,$invoice,$d['decision']);return redirect('/admin/mitra/'.$id.'/pembayaran');}
}
