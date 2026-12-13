<?php
declare(strict_types=1);
namespace App\Http;
use App\Support\Business\BuatQrisSandbox as Q;
use Illuminate\Http\Request;
final class BuatQrisPublic{
 public function enter(Request $r,string $id){abort_unless(Q::ready(),503);return view('business.manual-enter',['id'=>$id,'mode'=>'qris']);}
 public function redeem(Request $r,string $id){$d=$r->validate(['invoice_token'=>'required|string|size:64']);Q::buyer($id,$d['invoice_token']);$r->session()->regenerate();$r->session()->put('bp_qris_buyer',['id'=>$id,'token'=>$d['invoice_token']]);return redirect('/uji/qris/'.$id.'/detail');}
 private function invoice(Request $r,string $id):object{$g=$r->session()->get('bp_qris_buyer');abort_unless(is_array($g)&&($g['id']??null)===$id&&is_string($g['token']??null),403);return Q::buyer($id,$g['token']);}
 public function detail(Request $r,string $id){return view('business.qris-invoice',['invoice'=>$this->invoice($r,$id)]);}
 public function image(Request $r,string $id){$p=$this->invoice($r,$id);abort_unless(Q::status($p)==='PENDING',409);return response(Q::qr($p),200,['Content-Type'=>'image/png']);}
 public function webhook(Request $r,string $biz){$sig=$r->header('X-BuatQris-Signature');abort_unless(is_string($sig),401);$status=Q::webhook($biz,$r->getContent(),$sig);return response()->json(['ok'=>true,'status'=>$status]);}
}
