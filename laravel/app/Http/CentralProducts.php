<?php
declare(strict_types=1);
namespace App\Http;
use App\Support\Business\CentralProductDrafts;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
final class CentralProducts{
 public static function data():array{
  return ['products'=>DB::table('bp_catalog as c')->select('c.*')->selectSub(DB::table('bp_license as l')->whereColumn('l.catalog_id','c.id')->selectRaw('COUNT(*)'),'business_count')->selectSub(DB::table('bp_episode_current as e')->whereColumn('e.catalog_id','c.id')->selectRaw('COUNT(*)'),'published_count')->orderBy('c.title')->paginate(25)->appends(['menu'=>'produk'])];
 }
 private static function guard(Request $r):void{abort_unless(BusinessAdmin::canPreview($r),403);}
 public function editBusiness(Request $r){
  self::guard($r);$d=$r->validate(['business_id'=>'required|uuid','name'=>'required|string|max:160','timezone'=>'required|string|max:64']);
  CentralProductDrafts::editBusiness($d['business_id'],$d['name'],$d['timezone']);
  return redirect('/admin?menu=dashboard&bisnis='.$d['business_id'])->with('notice','Identitas draft diperbarui.');
 }
 public function saveCatalog(Request $r){
  self::guard($r);$d=$r->validate(['id'=>'nullable|uuid','slug'=>'required|string|regex:/^[a-z0-9][a-z0-9-]{2,79}$/D','title'=>'required|string|max:200','episodes'=>'required|integer|min:1|max:365']);
  CentralProductDrafts::catalog($d['id']??null,$d['slug'],$d['title'],(int)$d['episodes']);
  return redirect('/admin?menu=produk')->with('notice','Produk draft disimpan. Belum diterbitkan.');
 }
 public function attach(Request $r){
  self::guard($r);$d=$r->validate(['business_id'=>'required|uuid','catalog_id'=>'required|uuid','days'=>'required|integer|min:1|max:3650']);
  CentralProductDrafts::attach($d['business_id'],$d['catalog_id'],(int)$d['days']);
  return redirect('/admin?menu=dashboard&bisnis='.$d['business_id'])->with('notice','Produk draft ditambahkan. Lisensi belum aktif.');
 }
}
