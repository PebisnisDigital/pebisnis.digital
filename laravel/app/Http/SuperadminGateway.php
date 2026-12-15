<?php
declare(strict_types=1);
namespace App\Http;
use App\Support\Business\SuperadminBridge as Bridge;
use GuzzleHttp\Cookie\CookieJar;
use Illuminate\Http\{Request,UploadedFile};
use Illuminate\Support\Facades\Http;
final class SuperadminGateway{
 public const ORIGIN='https://pebisnis-v3-web-staging.up.railway.app';
 public const HOST='pebisnis-v3-web-staging.up.railway.app';
 public const PREFIX='/admin/modul';
 private const COOKIE='pebisnis_business_session';
 private const SESSION='bp_gateway_state';
 public static function link(string $url):?string{
  if(str_starts_with($url,'//'))return null;
  $u=parse_url($url);if($u===false)return null;
  if(isset($u['host'])&&(!in_array(strtolower($u['host']),[self::HOST],true)||(isset($u['user'])||isset($u['pass']))||isset($u['port'])||($u['scheme']??'')!=='https'))return null;
  if(isset($u['scheme'])&&!isset($u['host']))return null;
  $p=$u['path']??'';$suffix=(isset($u['query'])?'?'.$u['query']:'').(isset($u['fragment'])?'#'.$u['fragment']:'');
  if($p==='/login'||$p==='/logout')return $p==='/logout'?'/logout':'/admin';
  if($p==='/admin'||str_starts_with($p,'/admin/')){
   if(!Bridge::allowed('GET',$p))return '/admin?menu=pengaturan';
   return self::PREFIX.substr($p,6).$suffix;
  }
  return null;
 }
 public static function html(string $body,string $upstreamCsrf,string $pilotCsrf,?Request $context=null):string{
  $body=str_replace($upstreamCsrf,$pilotCsrf,$body);
  $body=preg_replace_callback('~\b(href|action|src|formaction)\s*=\s*(["\'])(.*?)\2~is',static function($m){
   $url=html_entity_decode($m[3],ENT_QUOTES|ENT_HTML5,'UTF-8');$mapped=self::link($url);
   return $mapped===null?$m[0]:$m[1].'='.$m[2].htmlspecialchars($mapped,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8').$m[2];
  },$body);
  // Consistent admin chrome; only presentation is changed.
  $body=str_replace('</head>','<link rel="stylesheet" href="/superadmin-clean.css"></head>',$body);
  $body=preg_replace_callback('~<body([^>]*)>~i',static function($m){
   $attrs=$m[1];
   if(preg_match('~class="([^"]*)"~',$attrs))$attrs=preg_replace('~class="([^"]*)"~','class="$1 clean-admin"',$attrs,1);
   else $attrs.=' class="admin-shell bp-shell clean-admin"';
   return '<body'.$attrs.'>';
  },$body,1);
  $context??=request();$menu=$context->query('menu','');$menu=is_string($menu)?$menu:'';
  $tab=match($menu){'mitra','tambah','saya','lisensi'=>'mitra','bot'=>'bot','cs'=>'cs','transaksi','pembayaran'=>'transaksi','broadcast','followup'=>'broadcast','materi','kalender'=>'materi','member'=>'member','statistik','pendapatan'=>'statistik',default=>str_ends_with($context->path(),'/analytics')?'statistik':'module'};
  $sidebar=view('business.superadmin-sidebar',['tab'=>$tab])->render();
  if(preg_match('~<aside class="sidebar">.*?</aside>~s',$body))$body=preg_replace_callback('~<aside class="sidebar">.*?</aside>~s',static fn()=>$sidebar,$body,1);
  else $body=preg_replace_callback('~(<body[^>]*>)~i',static fn($m)=>$m[1].$sidebar,$body,1);
  $bar='<nav aria-label="Superadmin utama" class="clean-module-back"><a href="/superadmin">← Dashboard Superadmin</a></nav>';
  if(preg_match('~<main\b[^>]*>~i',$body))$body=preg_replace('~(<main\b[^>]*>)~i','$1'.$bar,$body,1);
  return $body;
 }
 private static function flat(array $data,string $prefix=''):array{
  $out=[];foreach($data as $k=>$v){$n=$prefix===''?(string)$k:$prefix.'['.$k.']';if(is_array($v))$out=array_merge($out,self::flat($v,$n));else $out[$n]=$v;}return $out;
 }
 public function page(Request $r,?string $path=null){
  $email=PilotWeb::bridgePrincipal($r);
  // Retire the legacy platform CS module; customer conversations belong to Mitra.
  if($r->query('menu')==='cs'||$path==='cs'||(is_string($path)&&str_starts_with($path,'cs/'))){
   abort_unless($r->isMethod('GET'),403);
   return redirect('/mitra?menu=cs');
  }
  $key=(string)getenv('BP_SUPERADMIN_BRIDGE_KEY');
  abort_unless(preg_match('/^[a-f0-9]{64}$/D',$key),503,'Integrasi admin belum dikonfigurasi.');
  $method=$r->method();$target='/admin'.($path===null?'':'/'.$path);
  abort_unless(Bridge::allowed($method,$target),403,'Rute ini tidak tersedia selama LIVE OFF.');
  $query=$r->getQueryString();$uri=$target.($query?'?'.$query:'');abort_if(strlen($uri)>4096,414);
  $s=$r->session()->get(self::SESSION,[]);if(!is_array($s))$s=[];
  $cookie=is_string($s['cookie']??null)?$s['cookie']:null;
  $csrf=is_string($s['csrf']??null)?$s['csrf']:null;
  $jar=CookieJar::fromArray($cookie?[self::COOKIE=>$cookie]:[],self::HOST);
  $options=['cookies'=>$jar,'allow_redirects'=>false,'http_errors'=>false,'verify'=>true];
  if($method==='POST'){
   $local=$r->input('_token');abort_unless(is_string($local)&&hash_equals($r->session()->token(),$local),419);
   abort_unless(is_string($csrf)&&strlen($csrf)===40&&$cookie,409,'Sesi modul belum siap. Buka ulang formulir.');
   $data=$r->request->all();$data['_token']=$csrf;unset($data['_method']);
   $flat=self::flat($data);$files=self::flat($r->allFiles());
   if($files){
    $parts=[];$size=0;
    foreach($flat as $n=>$value)$parts[]=['name'=>$n,'contents'=>(string)($value??'')];
    foreach($files as $n=>$file){abort_unless($file instanceof UploadedFile&&$file->isValid(),422);$size+=$file->getSize();abort_if($size>6*1024*1024,413);$filename=basename($file->getClientOriginalName());abort_if(preg_match('/[\x00-\x1f\x7f]/',$filename),422);$parts[]=['name'=>$n,'contents'=>file_get_contents($file->getRealPath()),'filename'=>$filename];}
    $options['multipart']=$parts;
   }else{$options['form_params']=array_map(static fn($value)=>(string)($value??''),$flat);}
  }
  $time=(string)time();$nonce=bin2hex(random_bytes(16));$sig=Bridge::signature($key,$method,$uri,$email,$time,$nonce);
  try{$res=Http::withOptions($options)->withHeaders(['X-BP-Bridge-Email'=>$email,'X-BP-Bridge-Time'=>$time,'X-BP-Bridge-Nonce'=>$nonce,'X-BP-Bridge-Sig'=>$sig,'Accept'=>'text/html,application/json,image/*,*/*'])->connectTimeout(5)->timeout(20)->send($method,self::ORIGIN.$uri);}
  catch(\Throwable){abort(503,'Modul bisnis tidak tersedia. Tidak ada percobaan ulang otomatis.');}
  $remoteCsrf=$res->header('X-BP-Bridge-Csrf');$remoteCookie=$jar->getCookieByName(self::COOKIE)?->getValue();
  if(!is_string($remoteCsrf)||!preg_match('/^[A-Za-z0-9]{40}$/D',$remoteCsrf)||!is_string($remoteCookie)||$remoteCookie===''){
   $r->session()->forget(self::SESSION);abort($res->status()===419?409:503,'Sesi modul belum terverifikasi. Buka ulang halaman dari Superadmin utama.');
  }
  $r->session()->put(self::SESSION,['cookie'=>$remoteCookie,'csrf'=>$remoteCsrf]);
  $status=$res->status();
  if($status>=300&&$status<400){$loc=self::link((string)$res->header('Location'));abort_unless($loc&&str_starts_with($loc,self::PREFIX),502,'Redirect modul ditolak.');return redirect($loc,303);}
  abort_if($status>=500,503,'Modul bisnis mengalami gangguan.');
  $type=strtolower(trim(explode(';',(string)$res->header('Content-Type'),2)[0]));
  $body=$res->body();abort_if(strlen($body)>12*1024*1024,502);
  if($type==='text/html')return response(self::html($body,$remoteCsrf,$r->session()->token(),$r),$status,['Content-Type'=>'text/html; charset=UTF-8']);
  abort_unless(in_array($type,['image/png','image/jpeg','image/webp','application/vnd.openxmlformats-officedocument.spreadsheetml.sheet','application/octet-stream','application/json'],true),502);
  $response=response($body,$status,['Content-Type'=>$type]);$disposition=$res->header('Content-Disposition');if(is_string($disposition)&&$disposition!==''&&!preg_match('/[\r\n]/',$disposition))$response->headers->set('Content-Disposition',$disposition);
  return $response;
 }
}
