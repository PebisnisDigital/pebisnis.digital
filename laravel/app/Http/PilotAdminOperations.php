<?php
declare(strict_types=1);
namespace App\Http;
use App\Support\Business\{PilotAdminDemo as D,BotParityEngine};
use Illuminate\Http\Request;
final class PilotAdminOperations{
 public function __construct(private ?string $testKey=null){if($testKey!==null&&PHP_SAPI!=='cli')throw new \RuntimeException('TEST_SCOPE_ONLY');}
 private function key(Request $r):string{$k=$this->testKey??D::runtimeKey();$r->session()->put('pilot_ops_key',$k);return $k;}
 public function page(Request $r){PilotWeb::requireDemoAdmin($r);$k=$this->key($r);$s=D::with($k,fn($e)=>$e->state());$nonce=bin2hex(random_bytes(16));$r->session()->put('pilot_ops_nonce',$nonce);return view('business.pilot-admin-operations',['s'=>$s,'names'=>D::NAMES,'nonce'=>$nonce,'notice'=>$r->session()->pull('pilot_ops_notice'),'link'=>$r->session()->pull('pilot_ops_link')]);}
 public function action(Request $r){
  PilotWeb::requireDemoAdmin($r);$d=$r->validate(['action'=>'required|in:receive,bot_update,reply,close,block,unblock,join,optin,optout,checkout,proof,approve,reject,qris,magic,followup,daily,advance,broadcast,stop,reset,checkpoint,rollback,tick','slot'=>'nullable|integer|min:0|max:3','text'=>'nullable|string|max:500','order'=>'nullable|regex:/^[a-f0-9]{32}$/D','revision'=>'nullable|integer|min:0|max:100','campaign'=>'nullable|in:1,2,3','nonce'=>'required|regex:/^[a-f0-9]{32}$/D','confirm'=>'accepted']);
  $nonce=$r->session()->pull('pilot_ops_nonce');abort_unless(is_string($nonce)&&hash_equals($nonce,$d['nonce']),409,'Form sudah dipakai. Refresh halaman.');
  $k=$this->key($r);
  if(in_array($d['action'],['block','stop','rollback','reset'],true))$r->session()->forget(['pilot_library_demo','pilot_ops_link']);
  $result=D::with($k,function(BotParityEngine $e)use($k,$d,$r){$result=$e->runtimeAction($d['nonce'],$d['action'],fn($engine)=>D::perform($engine,$k,$d));
   if(isset($result['token'])&&is_string($result['token'])&&count($e->library($result['token']))===365){$r->session()->put('pilot_library_demo',['hash'=>hash('sha256',$result['token']),'expires'=>time()+1800,'redeemed'=>false,'runtime_key'=>$k]);$r->session()->put('pilot_ops_link','/admin/demo-library#token='.$result['token']);unset($result['token']);}
   return $result;
  });
  $r->session()->put('pilot_ops_notice',json_encode($result,JSON_THROW_ON_ERROR));return redirect('/admin/operasional');
 }
}
