<?php
declare(strict_types=1);
namespace App\Http;
use App\Support\Business\MergerPreviewPolicy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
final class MergerOperations{
 public const MENUS=['member','transaksi','kalender','riwayat','broadcast','followup'];
 public static function data(Request $r,string $tab):array{
  abort_unless(BusinessAdmin::canPreview($r),403);
  $f=$r->validate(['bisnis'=>'nullable|uuid','katalog'=>'nullable|uuid','q'=>'nullable|string|max:100']);
  $businesses=DB::table('bp_business')->orderBy('name')->get(['id','name']);
  $catalogs=DB::table('bp_catalog')->where('id',\App\Support\Business\SingleProduct::ID)->orderBy('title')->get(['id','title','expected_episodes']);
  $id=$f['bisnis']??null;$cat=$f['katalog']??($tab==='kalender'?\App\Support\Business\SingleProduct::ID:null);
  abort_unless($id===null||$businesses->contains('id',$id),404);
  abort_unless($cat===null||$catalogs->contains('id',$cat),404);
  $data=['opBusinesses'=>$businesses,'opCatalogs'=>$catalogs,'opBusiness'=>$id,'opCatalog'=>$cat,'opQuery'=>$f['q']??'','opRows'=>collect(),'opCalendar'=>[],'opPreview'=>null];
  $scope=function($q,string $alias)use($id){if($id!==null)$q->where($alias.'.business_id',$id);return $q;};
  if($tab==='member'){
   $q=$scope(DB::table('bp_member as m')->join('bp_business as b','b.id','=','m.business_id')->join('bp_bot as t',function($j){$j->on('t.business_id','=','m.business_id')->on('t.id','=','m.bot_id');}),'m');
   if(ctype_digit($data['opQuery']))$q->where('m.telegram_user_id',$data['opQuery']);elseif($data['opQuery']!=='')$q->where('t.username','like','%'.$data['opQuery'].'%');
   $data['opRows']=$q->orderBy('b.name')->orderBy('m.id')->paginate(25,['m.id','m.telegram_user_id','m.paid_status','m.status','m.consent_at','b.name','t.username'])->appends($r->only(['menu','bisnis','q']));
  }
  if($tab==='transaksi'){
   $q=$scope(DB::table('bp_sandbox_order as o')->join('bp_business as b','b.id','=','o.business_id'),'o');
   $data['opRows']=$q->orderByDesc('o.created_at')->paginate(25,['o.id','o.status','o.amount','o.currency','o.created_at','b.name'])->appends($r->only(['menu','bisnis']));
  }
  if($tab==='kalender'&&$cat!==null){
   $rows=DB::table('bp_episode as e')->where('e.catalog_id',$cat)->whereNotExists(function($q){$q->selectRaw('1')->from('bp_episode as n')->whereColumn('n.catalog_id','e.catalog_id')->whereColumn('n.episode','e.episode')->whereColumn('n.revision','>','e.revision');})->get(['e.episode','e.title','e.pillar','e.revision','e.published_at'])->keyBy('episode');
   for($i=1;$i<=(int)$catalogs->firstWhere('id',$cat)->expected_episodes;$i++)$data['opCalendar'][]=['number'=>$i,'episode'=>$rows->get($i)];
  }
  if($tab==='riwayat'){
   $q=$scope(DB::table('bp_sb_delivery_log as l')->join('bp_business as b','b.id','=','l.business_id')->join('bp_bot as t',function($j){$j->on('t.business_id','=','l.business_id')->on('t.id','=','l.bot_id');}),'l');
   $data['opRows']=$q->orderByDesc('l.id')->paginate(25,['l.event','l.kind','l.seq','l.virtual_at','b.name','t.username'])->appends($r->only(['menu','bisnis']));
  }
  if(in_array($tab,['broadcast','followup'],true)){
   $p=$r->session()->pull('bp_merger_preview');
   if(is_array($p)&&($p['kind']??null)===$tab&&($p['business_id']??null)===$id)$data['opPreview']=$p;
  }
  return $data;
 }
 public function preview(Request $r){
  abort_unless(BusinessAdmin::canPreview($r),403);
  $d=$r->validate(['kind'=>'required|in:broadcast,followup','business_id'=>'required|uuid','name'=>'required|string|min:3|max:160','parts'=>'required|string|max:41000','media_type'=>'nullable|in:NONE,PHOTO,VIDEO','media_url'=>'nullable|string|max:2048','interval'=>'required|integer|min:1|max:10080']);
  abort_unless(DB::table('bp_business')->where(['id'=>$d['business_id'],'status'=>'DRAFT'])->exists(),404);
  $p=MergerPreviewPolicy::normalize($d);abort_unless($p!==null,422,'Periksa isi, media dan interval.');
  // Session preview only. No jobs, recipients, provider calls, or writes to live tables.
  $r->session()->flash('bp_merger_preview',$p);
  return redirect('/admin?menu='.$p['kind'].'&bisnis='.$p['business_id']);
 }
}
