<?php
declare(strict_types=1);
namespace App\Http;
use App\Support\Business\MessageTemplates as T;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
final class MessageTemplateAdmin{
 private static function guard(Request $r):void{abort_unless(BusinessAdmin::canPreview($r)&&T::ready(),403);}
 public function page(Request $r,string $id){
  self::guard($r);$d=$r->validate(['key'=>'nullable|in:'.implode(',',array_keys(T::LABELS))]);$key=$d['key']??'welcome';$business=DB::table('bp_business')->where('id',$id)->first();abort_unless($business,404);$current=T::current($id,$key);$history=T::history($id,$key);$p=$r->session()->pull('bp_template_preview');$preview=is_array($p)&&($p['business']??null)===$id&&($p['key']??null)===$key?$p:null;
  return view('business.message-templates',compact('business','key','current','history','preview'));
 }
 public function draft(Request $r,string $id){
  self::guard($r);$d=$r->validate(['key'=>'required|in:'.implode(',',array_keys(T::LABELS)),'action'=>'required|in:edit,reset','body'=>'nullable|string|max:1000']);abort_if($d['action']==='edit'&&empty($d['body']),422);
  $p=T::draft($id,null,null,$d['key'],$d['action']==='reset'?null:$d['body']);return redirect('/admin/mitra/'.$id.'/redaksi?key='.$d['key'])->with('bp_template_preview',$p+['business'=>$id]);
 }
 public function confirm(Request $r,string $id){
  self::guard($r);$d=$r->validate(['key'=>'required|in:'.implode(',',array_keys(T::LABELS)),'nonce'=>'required|string|size:32','confirm'=>'accepted']);T::confirm($id,null,null,$d['key'],$d['nonce']);return redirect('/admin/mitra/'.$id.'/redaksi?key='.$d['key'])->with('notice','Redaksi tersimpan. Pengiriman tetap OFF.');
 }
}
