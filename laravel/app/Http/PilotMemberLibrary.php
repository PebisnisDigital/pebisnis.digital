<?php
declare(strict_types=1);
namespace App\Http;
use App\Support\Business\{PilotMemberJourney as J,PilotApp,CatalogBundle};
use Illuminate\Http\Request;
final class PilotMemberLibrary{
 private function guard(Request $r):void{PilotWeb::requireDemoAdmin($r);}
 private function runtimeGrant(array $g):bool{return !isset($g['runtime_key'])||\App\Support\Business\PilotAdminDemo::accessValid($g['runtime_key'],(string)($g['hash']??''));}
 private function grant(Request $r):bool{$g=$r->session()->get('pilot_library_demo');return is_array($g)&&($g['redeemed']??false)===true&&is_int($g['expires']??null)&&$g['expires']>time()&&$this->runtimeGrant($g);}
 public function demo(Request $r){$this->guard($r);return view('business.pilot-member-demo',['result'=>null]);}
 public function run(Request $r){$this->guard($r);$v=$r->validate(['scenario'=>'required|in:manual,qris,legacy,unpaid']);$r->session()->forget('pilot_library_demo');$result=J::run($v['scenario']);if($result['token'])$r->session()->put('pilot_library_demo',['hash'=>hash('sha256',$result['token']),'expires'=>time()+1800,'redeemed'=>false]);return view('business.pilot-member-demo',['result'=>$result]);}
 public function page(Request $r){$this->guard($r);return view('business.pilot-member-library');}
 public function redeem(Request $r){$this->guard($r);$t=$r->input('magic_token');$g=$r->session()->get('pilot_library_demo');if(!is_string($t)||!preg_match('/^[a-f0-9]{64}$/D',$t)||!is_array($g)||!is_string($g['hash']??null)||!is_int($g['expires']??null)||$g['expires']<=time()||!hash_equals($g['hash'],hash('sha256',$t))||!$this->runtimeGrant($g))return response()->json(['error'=>'DEMO_LINK_INVALID'],403);$g['redeemed']=true;$r->session()->put('pilot_library_demo',$g);return response()->json(['ok'=>true]);}
 public function data(Request $r){$this->guard($r);abort_unless($this->grant($r),403);$rows=[];foreach(J::catalog() as $n=>$e){unset($e['media_sha256']);$e['image_url']='/pilot/library/image/'.$n;$rows[]=$e;}return response()->json(['episodes'=>$rows,'demo'=>true]);}
 public function image(Request $r,int $episode){$this->guard($r);abort_unless($this->grant($r),403);abort_unless($episode>=1&&$episode<=365,404);$row=\Illuminate\Support\Facades\DB::table('bp_episode as e')->join('bp_episode_current as p',fn($j)=>$j->on('p.catalog_id','=','e.catalog_id')->on('p.episode','=','e.episode')->on('p.revision','=','e.revision'))->where('e.catalog_id',\App\Support\Business\SingleProduct::ID)->where('e.episode',$episode)->first(['e.media_sha256']);abort_unless($row&&CatalogBundle::sha($row->media_sha256),404);$path=PilotApp::ROOT.'/media/'.$row->media_sha256;abort_unless(is_file($path)&&!is_link($path)&&hash_equals($row->media_sha256,hash_file('sha256',$path)),404);$info=getimagesize($path);abort_unless($info&&in_array($info['mime'],['image/jpeg','image/png','image/webp'],true),404);return response()->file($path,['Content-Type'=>$info['mime'],'Cache-Control'=>'no-store, private']);}
 public function close(Request $r){$this->guard($r);$r->session()->forget('pilot_library_demo');return redirect('/admin/demo-member');}
}
