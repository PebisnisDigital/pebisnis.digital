<?php
declare(strict_types=1);
namespace App\Http;
use App\Support\Business\Notifications as N;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
final class NotificationAdmin{
 private static function guard(Request $r):void{abort_unless(BusinessAdmin::canPreview($r)&&N::ready(),403);}
 public function page(Request $r,string $id){self::guard($r);$b=DB::table('bp_business')->where('id',$id)->first();abort_unless($b,404);return view('business.notifications',['business'=>$b,'settings'=>N::settings($id),'jobs'=>N::rows($id),'logs'=>N::logs($id)]);}
 public function setting(Request $r,string $id){self::guard($r);$d=$r->validate(['key'=>'required|in:'.implode(',',array_keys(N::LABELS)),'enabled'=>'required|in:0,1','hour'=>'required|integer|min:0|max:23']);N::set($id,null,null,$d['key'],$d['enabled']==='1',(int)$d['hour']);return redirect('/admin/mitra/'.$id.'/notifikasi');}
 public function tick(Request $r,string $id){self::guard($r);$d=$r->validate(['mode'=>'required|in:success,fail','confirm'=>'accepted']);$out=N::tick($id,null,$d['mode']==='fail');return redirect('/admin/mitra/'.$id.'/notifikasi')->with('notice',json_encode($out,JSON_THROW_ON_ERROR));}
}
