<?php
declare(strict_types=1);
namespace App\Http;
use App\Support\Business\ManualPayment as M;
use Illuminate\Http\Request;
final class ManualPaymentPublic{
 private function token(Request $r,string $id):string{$g=$r->session()->get('bp_manual_buyer');abort_unless(is_array($g)&&($g['id']??null)===$id&&is_string($g['token']??null),403);return $g['token'];}
 public function enter(Request $r,string $id){M::guard();return view('business.manual-enter',['id'=>$id,'mode'=>'invoice']);}
 public function redeem(Request $r,string $id){$d=$r->validate(['invoice_token'=>'required|string|size:64']);M::buyer($id,$d['invoice_token']);$r->session()->regenerate();$r->session()->put('bp_manual_buyer',['id'=>$id,'token'=>$d['invoice_token']]);return redirect('/uji/invoice/'.$id.'/detail');}
 public function detail(Request $r,string $id){return view('business.manual-invoice',['invoice'=>M::buyer($id,$this->token($r,$id))]);}
 public function upload(Request $r,string $id){$token=$this->token($r,$id);M::buyer($id,$token);$d=$r->validate(['reference'=>'required|string|max:80','proof'=>'required|file|max:2048']);M::submit($id,$token,$d['reference'],(string)file_get_contents($r->file('proof')->getRealPath()));return redirect('/uji/invoice/'.$id.'/detail');}
 public function reviewEnter(Request $r,string $id){M::guard();return view('business.manual-enter',['id'=>$id,'mode'=>'review']);}
 public function reviewRedeem(Request $r,string $id){$d=$r->validate(['invoice_token'=>'required|string|size:64']);$g=M::reviewRedeem($id,$d['invoice_token']);$r->session()->regenerate();$r->session()->put('bp_manual_review',$g);return redirect('/uji/review/'.$id.'/detail');}
 private function grant(Request $r):array{$g=$r->session()->get('bp_manual_review');abort_unless(is_array($g),403);return $g;}
 public function review(Request $r,string $id){return view('business.manual-review',['invoice'=>M::reviewGrant($this->grant($r),$id),'base'=>'/uji/review/'.$id]);}
 public function image(Request $r,string $id){return response(M::image(M::reviewGrant($this->grant($r),$id)),200,['Content-Type'=>'image/jpeg']);}
 public function decide(Request $r,string $id){$g=$this->grant($r);$p=M::reviewGrant($g,$id);$d=$r->validate(['decision'=>'required|in:APPROVED,REJECTED','confirm'=>'accepted']);M::decide($p->business_id,$g['bot'],$g['uid'],$id,$d['decision'],$g);return redirect('/uji/review/'.$id.'/detail');}
}
