<?php
declare(strict_types=1);
namespace App\Http;
use App\Support\Business\Branding;
use Illuminate\Http\Request;
final class BrandingAdmin{
 private static function guard(Request $r):void{abort_unless(BusinessAdmin::canPreview($r),403);}
 public function page(Request $r,string $id,string $bot){
  self::guard($r);$d=Branding::page($id,$bot);$flash=$r->session()->pull('bp_branding_preview');$d['preview']=is_array($flash)&&($flash['business']??null)===$id&&($flash['bot']??null)===$bot?$flash:null;return view('business.branding',$d);
 }
 public function draft(Request $r,string $id,string $bot){
  self::guard($r);$r->validate(['photo'=>'nullable|file|max:2048']);$photo=$r->hasFile('photo')?Branding::image((string)file_get_contents($r->file('photo')->getRealPath())):null;
  $d=Branding::draft($id,$bot,null,$r->only(array_keys(Branding::FIELDS)),$photo);
  return redirect('/admin/mitra/'.$id.'/bot/'.$bot.'/branding')->with('bp_branding_preview',$d+['business'=>$id,'bot'=>$bot]);
 }
 public function confirm(Request $r,string $id,string $bot){
  self::guard($r);$d=$r->validate(['nonce'=>'required|string|size:32','confirm'=>'accepted']);Branding::confirm($id,$bot,null,$d['nonce']);
  return redirect('/admin/mitra/'.$id.'/bot/'.$bot.'/branding')->with('notice','Branding lokal tersimpan. Telegram belum diubah.');
 }
 public function photo(Request $r,string $id,string $bot){
  self::guard($r);$p=Branding::page($id,$bot)['profile'];abort_unless(!empty($p['photo']),404);return response(base64_decode($p['photo'],true),200,['Content-Type'=>'image/jpeg']);
 }
}
