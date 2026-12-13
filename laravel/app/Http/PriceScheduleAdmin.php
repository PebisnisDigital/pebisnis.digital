<?php
declare(strict_types=1);
namespace App\Http;
use App\Support\Business\PriceSchedule;
use Illuminate\Http\Request;
final class PriceScheduleAdmin{
 private static function guard(Request $r):void{abort_unless(BusinessAdmin::canPreview($r)&&PriceSchedule::ready(),403);}
 public function page(Request $r,string $id){
  self::guard($r);$d=PriceSchedule::data($id);$p=$r->session()->pull('bp_price_schedule_preview');return view('business.price-schedule',$d+['preview'=>is_array($p)&&($p['business']??null)===$id?$p:null]);
 }
 public function draft(Request $r,string $id){
  self::guard($r);$raw=$r->only(['normal','promo','start','end']);foreach(['start','end'] as $k)if(isset($raw[$k]))$raw[$k]=str_replace('T',' ',$raw[$k]);
  $d=PriceSchedule::draft($id,null,null,$raw+['currency'=>'IDR']);return redirect('/admin/mitra/'.$id.'/harga')->with('bp_price_schedule_preview',$d+['business'=>$id]);
 }
 public function confirm(Request $r,string $id){
  self::guard($r);$d=$r->validate(['nonce'=>'required|string|size:32','confirm'=>'accepted']);PriceSchedule::confirm($id,null,null,'IDR',$d['nonce']);return redirect('/admin/mitra/'.$id.'/harga')->with('notice','Harga draft tersimpan. Penjualan tetap OFF.');
 }
}
