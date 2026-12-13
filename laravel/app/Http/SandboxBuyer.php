<?php
declare(strict_types=1);
namespace App\Http;
use App\Support\Business\SandboxPayments;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use App\Support\Business\CatalogBundle;
final class SandboxBuyer{
 public function enter(){abort_unless(SandboxPayments::enabled(),404);return view('business.sandbox-access',['library'=>null]);}
 public function access(Request $r){
  if($r->query('preview')==='1'&&\App\Support\Business\CentralContent::ready()&&BusinessAdmin::canPreview($r))return $this->centralPreview($r);
  if($r->query('redeem')==='1')return view('business.original-access');
  if(is_array($r->session()->get('bp_buyer_grant'))){
   if(\App\Support\Business\BuyerAccess::library($r->session()->get('bp_buyer_grant')))return $this->buyerFeed($r);
   $r->session()->forget(['bp_buyer_grant','bp_sandbox_access']);
   return view('business.original-access');
  }
  abort_unless(SandboxPayments::enabled()||\App\Support\Business\BuyerAccess::ready(),404);
  if(is_array($r->session()->get('bp_sandbox_access')))return $this->library($r);
  return view('business.original-access');
 }
 public function redeem(Request $r){
  $token=$r->input('magic_token');abort_unless(is_string($token)&&strlen($token)===64,422);
  if($r->routeIs('bp.original.redeem')&&\App\Support\Business\BuyerAccess::ready()){
   $new=\App\Support\Business\BuyerAccess::redeem($token);if($new){$r->session()->regenerate();$r->session()->forget('bp_sandbox_access');$r->session()->put('bp_buyer_grant',$new);return redirect('/akses');}
  }
  abort_unless(SandboxPayments::enabled(),403);
  $grant=SandboxPayments::redeem($token);abort_unless($grant,403,'Link uji tidak valid atau sudah digunakan.');
  $r->session()->regenerate();$r->session()->forget('bp_buyer_grant');$r->session()->put('bp_sandbox_access',$grant);return redirect($r->routeIs('bp.original.redeem')?'/akses':'/sandbox/library');
 }
 public function library(Request $r){
  $grant=$r->session()->get('bp_sandbox_access');abort_unless(is_array($grant),403);
  $library=SandboxPayments::library($grant);abort_unless($library,403);if(!self::previewAllowed($r))return view('business.sandbox-access',compact('library'));
  $filters=$r->validate(['pillar'=>'nullable|in:PIKIR,PRODUK,SISTEM,PEMBELI','q'=>'nullable|string|max:100','eps'=>'nullable|integer|min:1|max:365']);
  $query=self::episodes($grant['catalog_id']);
  if(!empty($filters['pillar']))$query->where('e.pillar',$filters['pillar']);
  if(!empty($filters['q'])){$term=$filters['q'];$query->where(function($q)use($term){$q->where('e.title','like','%'.$term.'%');if(ctype_digit($term))$q->orWhere('e.episode',(int)$term);});}
  $episodes=$query->orderBy('e.episode')->paginate(24,['e.episode','e.title','e.pillar','e.revision'])->appends($r->only(['pillar','q']));
  $selected=null;if(!empty($filters['eps']))$selected=self::episodes($grant['catalog_id'])->where('e.episode',$filters['eps'])->first(['e.episode','e.title','e.pillar','e.parts']);
  return view($r->routeIs('bp.original.access')?'business.original-feed':'business.catalog-preview',compact('library','episodes','selected','filters'));
 }

 private function centralPreview(Request $r){
  $library=DB::table('bp_catalog')->where('id',\App\Support\Business\SingleProduct::ID)->first();
  $filters=$r->validate(['pillar'=>'nullable|in:PIKIR,PRODUK,SISTEM,PEMBELI','q'=>'nullable|string|max:100','eps'=>'nullable|integer|min:1|max:365']);
  $query=\App\Support\Business\CentralContent::latest();
  if(!empty($filters['pillar']))$query->where('e.pillar',$filters['pillar']);
  if(!empty($filters['q']))$query->where(fn($q)=>$q->where('e.title','like','%'.$filters['q'].'%')->orWhere('e.episode',ctype_digit($filters['q'])?(int)$filters['q']:0));
  $selected=!empty($filters['eps'])?(clone $query)->where('e.episode',$filters['eps'])->first(['e.episode','e.title','e.pillar','e.parts','u.image_url']):null;
  $episodes=$query->orderBy('e.episode')->paginate(24,['e.episode','e.title','e.pillar','e.revision','u.image_url'])->appends($r->only(['preview','pillar','q']));
  return view('business.original-feed',compact('library','episodes','selected','filters')+['centralPreview'=>true]);
 }
 private function buyerFeed(Request $r){
  $grant=$r->session()->get('bp_buyer_grant');$library=\App\Support\Business\BuyerAccess::library($grant);abort_unless($library,403,'Akses kedaluwarsa atau dicabut. Minta link baru.');
  $filters=$r->validate(['pillar'=>'nullable|in:PIKIR,PRODUK,SISTEM,PEMBELI','q'=>'nullable|string|max:100','eps'=>'nullable|integer|min:1|max:365']);
  // Staging cannot disclose Original content to synthetic paid customers.
  $query=self::episodes(\App\Support\Business\SingleProduct::ID);
  if(!self::previewAllowed($r))$query->whereRaw('1=0');
  if(!empty($filters['pillar']))$query->where('e.pillar',$filters['pillar']);
  if(!empty($filters['q']))$query->where('e.title','like','%'.$filters['q'].'%');
  $selected=!empty($filters['eps'])?(clone $query)->where('e.episode',$filters['eps'])->first(['e.episode','e.title','e.pillar','e.parts']):null;
  $episodes=$query->orderBy('e.episode')->paginate(24,['e.episode','e.title','e.pillar','e.revision'])->appends($r->only(['pillar','q']));
  return view('business.original-feed',compact('library','episodes','selected','filters')+['buyerSandbox'=>true]);
 }
 private static function previewAllowed(Request $r):bool{
  // Real Original content in sandbox is admin-only, even with a synthetic paid token.
  return config('business.catalog_preview')===true&&BusinessAdmin::canPreview($r);
 }
 private static function episodes(string $catalog){
  return DB::table('bp_episode as e')->join('bp_catalog_source as s',function($j){$j->on('s.catalog_id','=','e.catalog_id')->on('s.episode','=','e.episode')->on('s.revision','=','e.revision');})->where('e.catalog_id',$catalog)->whereNotExists(function($q){$q->selectRaw('1')->from('bp_episode as n')->whereColumn('n.catalog_id','e.catalog_id')->whereColumn('n.episode','e.episode')->whereColumn('n.revision','>','e.revision');});
 }
 public function image(Request $r,int $episode){
  abort_unless(self::previewAllowed($r),403);$g=$r->session()->get('bp_sandbox_access');$new=$r->session()->get('bp_buyer_grant');if(is_array($new)){abort_unless(\App\Support\Business\BuyerAccess::library($new),403);$g=['catalog_id'=>\App\Support\Business\SingleProduct::ID];}else abort_unless(is_array($g)&&SandboxPayments::library($g),403);
  $e=self::episodes($g['catalog_id'])->where('e.episode',$episode)->first(['e.media_object_key','e.media_sha256','s.media_bytes']);abort_unless($e&&CatalogBundle::sha($e->media_object_key)&&$e->media_object_key===$e->media_sha256,404);
  try{$root=CatalogBundle::privateRoot((string)config('business.media_root'));$path=$root.'/'.$e->media_object_key;$mime=CatalogBundle::image($path,$e->media_sha256,(int)$e->media_bytes);}catch(\Throwable){abort(404);}
  return response()->file($path,['Content-Type'=>$mime,'Cache-Control'=>'private, no-store','Content-Disposition'=>'inline']);
 }
}
