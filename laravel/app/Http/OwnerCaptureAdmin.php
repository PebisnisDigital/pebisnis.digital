<?php
declare(strict_types=1);
namespace App\Http;
use App\Support\Business\OwnerCapture;
use Illuminate\Http\Request;
final class OwnerCaptureAdmin{
 private static function guard(Request $r):void{abort_unless(BusinessAdmin::canPreview($r),403);}
 public function page(Request $r,string $id){
  self::guard($r);$data=OwnerCapture::data($id);$flash=$r->session()->pull('bp_capture_link');
  $data['captureLink']=is_array($flash)&&($flash['business']??null)===$id&&$data['captures']->contains(fn($c)=>$c->id===($flash['id']??null)&&$c->display_status==='PENDING')?$flash['url']:null;
  return view('business.owner-capture',$data);
 }
 public function issue(Request $r,string $id){
  self::guard($r);$d=$r->validate(['bot_id'=>'required|uuid']);
  return redirect('/admin/mitra/'.$id.'/user-id')->with('bp_capture_link',OwnerCapture::issue($id,$d['bot_id']));
 }
 public function approve(Request $r,string $id,string $capture){
  self::guard($r);$d=$r->validate(['user_id'=>'required|string|regex:/^[1-9][0-9]{0,15}$/D','confirm'=>'accepted']);
  OwnerCapture::approve($id,$capture,$d['user_id']);
  return redirect('/admin/mitra/'.$id.'/user-id')->with('notice','OWNER disetujui. Penjualan dan pengiriman tetap OFF.');
 }
 public function revoke(Request $r,string $id,string $capture){
  self::guard($r);OwnerCapture::revoke($id,$capture);return redirect('/admin/mitra/'.$id.'/user-id')->with('notice','Permintaan dibatalkan.');
 }
}
