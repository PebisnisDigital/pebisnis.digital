<?php
declare(strict_types=1);
namespace App\Support\Business;
use Illuminate\Support\Facades\DB;
final class PilotS3Import{
 private const ROOT='/pilot-private/media/.source-import';
 private const HEAD=['episode','source_workspace_id','source_post_id','source_revision_id','title','pillar','parts_json','image_path','source_image_size','source_image_updated_at'];
 public static function configured():bool{
  return in_array(rtrim((string)getenv('BP_SOURCE_S3_ENDPOINT'),'/'),['https://'.CatalogBundle::SOURCE.'.storage.supabase.co/storage/v1/s3','https://'.CatalogBundle::SOURCE.'.supabase.co/storage/v1/s3'],true)&&preg_match('/^[a-z0-9-]{3,40}$/D',(string)getenv('BP_SOURCE_S3_REGION'))===1&&strlen((string)getenv('BP_SOURCE_S3_ACCESS_KEY'))>=8&&strlen((string)getenv('BP_SOURCE_S3_SECRET_KEY'))>=16&&defined('CURLOPT_AWS_SIGV4');
 }
 private static function statePath():string{return self::ROOT.'/state.json';}
 private static function save(array $s):void{
  $path=self::statePath();$tmp=$path.'.tmp';$body=json_encode($s,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);if(file_put_contents($tmp,$body,LOCK_EX)!==strlen($body))throw new \RuntimeException('STATE_WRITE');chmod($tmp,0600);if(!rename($tmp,$path))throw new \RuntimeException('STATE_RENAME');
 }
 private static function state():?array{return is_file(self::statePath())?json_decode(file_get_contents(self::statePath()),true,32,JSON_THROW_ON_ERROR):null;}
 public static function status():array{
  $s=self::state();return ['configured'=>self::configured(),'state'=>$s['state']??'EMPTY','downloaded'=>count($s['done']??[]),'total'=>365,'error'=>$s['error']??null];
 }
 public static function readCsv(string $path):array{
  abort_unless(is_file($path)&&filesize($path)<=4000000,422,'CSV maksimal 4 MB.');
  $fp=fopen($path,'rb');abort_unless($fp,422);$rows=[];
  try{
   $h=fgetcsv($fp,0,',','"','');if(is_array($h)&&isset($h[0]))$h[0]=preg_replace('/^\xEF\xBB\xBF/','',$h[0]);
   $h=is_array($h)?array_map(fn($v)=>trim((string)$v),$h):[];
   abort_unless(count($h)===count(self::HEAD)&&count(array_unique($h))===count(self::HEAD)&&!array_diff(self::HEAD,$h),422,'Header CSV tidak cocok. Ekspor CSV langsung dari hasil SQL, jangan simpan ulang lewat Excel.');
   while(($row=fgetcsv($fp,0,',','"',''))!==false){
    if($row===[null]||$row===[''])continue;
    $line=count($rows)+2;
    abort_unless(count($row)===count(self::HEAD)&&count($rows)<365,422,'Format CSV salah pada baris '.$line.'.');
    $r=array_combine($h,$row);$r=array_replace(array_fill_keys(self::HEAD,''),$r);
    $r['episode']=trim((string)$r['episode']);$r['source_image_size']=trim((string)$r['source_image_size']);
    abort_unless(ctype_digit($r['episode'])&&ctype_digit($r['source_image_size']),422,'Nomor episode atau ukuran gambar salah pada baris '.$line.'.');
    $r['episode']=(int)$r['episode'];$r['source_image_size']=(int)$r['source_image_size'];
    $path=$r['image_path'];abort_unless(strlen($path)<=500&&str_starts_with($path,'9337ae4d-15f0-4f34-80b0-bb9b7a29c87d/')&&!preg_match('/[\x00-\x1f\x7f]/',$path)&&!array_intersect(explode('/',$path),['','.','..']),422,'Path gambar tidak sah.');
    $r['text_sha256']=hash('sha256',$r['parts_json']);$r['media_bytes']=$r['source_image_size'];$r['media_sha256']=str_repeat('0',64);$rows[]=$r;
   }
  }finally{fclose($fp);}
  abort_unless(count($rows)===365,422,'CSV berisi '.count($rows).'/365 episode. Pilih No limit atau 500/1000 rows di SQL Editor, RUN ulang, kemudian Export CSV.');
  try{$rows=CatalogBundle::validate(['version'=>1,'source_project'=>CatalogBundle::SOURCE,'episodes'=>$rows]);}
  catch(\Throwable $e){$reason=in_array($e->getMessage(),['Invalid episode','Invalid provenance','Multiple source workspaces','Invalid title or pillar','Invalid image source','Text hash mismatch','Invalid parts','Empty text part','Invalid media hash'],true)?$e->getMessage():'Format JSON materi tidak valid';abort(422,'Validasi metadata gagal: '.$reason.'.');}
  abort_if(array_sum(array_column($rows,'source_image_size'))>115*1024*1024,422,'Volume gambar melampaui batas.');
  return $rows;
 }
 public static function start(string $path):void{
  PilotApp::guard();abort_unless(self::configured()&&getenv('BP_PILOT_SEND_FREE')==='0'&&PilotApp::inventory()['episodes']===0,409,'S3 atau pilot belum siap.');
  $rows=self::readCsv($path);
  $lock=fopen('/pilot-private/cache/worker.lock','c');abort_unless($lock&&flock($lock,LOCK_EX|LOCK_NB),409,'Worker sedang memproses, coba lagi.');
  try{
   $old=self::state();abort_if($old&&$old['state']!=='FAILED',409,'Impor sudah dijadwalkan.');
   if($old){abort_unless(hash_equals($old['metadata_hash'],hash('sha256',json_encode($rows,JSON_THROW_ON_ERROR))),409,'CSV berbeda dari percobaan sebelumnya.');$old['state']='QUEUED';$old['error']=null;self::save($old);return;}
   if(!is_dir(self::ROOT)&&!mkdir(self::ROOT,0700))throw new \RuntimeException('IMPORT_DIRECTORY');
   self::save(['state'=>'QUEUED','rows'=>$rows,'metadata_hash'=>hash('sha256',json_encode($rows,JSON_THROW_ON_ERROR)),'done'=>[],'error'=>null]);
  }finally{flock($lock,LOCK_UN);fclose($lock);}
 }
 public static function download(string $path,int $size,string $dest):string{
  if(!self::configured()||$size<1||$size>20971520||!preg_match('~^9337ae4d-15f0-4f34-80b0-bb9b7a29c87d/[^/\\x00-\\x1f]+$~D',$path)||array_intersect(explode('/',$path),['','.','..']))throw new \RuntimeException('SOURCE_CONFIG_OR_PATH');
  $url=rtrim((string)getenv('BP_SOURCE_S3_ENDPOINT'),'/').'/channel-post-images/'.implode('/',array_map('rawurlencode',explode('/',$path)));
  $fp=fopen($dest,'xb');if(!$fp)throw new \RuntimeException('FILE_OPEN');$count=0;$ch=curl_init($url);
  try{
   curl_setopt_array($ch,[CURLOPT_HTTPGET=>true,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS,CURLOPT_CONNECTTIMEOUT=>8,CURLOPT_TIMEOUT=>25,CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,CURLOPT_AWS_SIGV4=>'aws:amz:'.getenv('BP_SOURCE_S3_REGION').':s3',CURLOPT_USERPWD=>getenv('BP_SOURCE_S3_ACCESS_KEY').':'.getenv('BP_SOURCE_S3_SECRET_KEY'),CURLOPT_HTTPHEADER=>['x-amz-content-sha256: '.hash('sha256','')],CURLOPT_WRITEFUNCTION=>function($c,$data)use($fp,$size,&$count){$count+=strlen($data);if($count>$size)return 0;return fwrite($fp,$data);}]);
   $ok=curl_exec($ch);$code=(int)curl_getinfo($ch,CURLINFO_RESPONSE_CODE);if($ok===false||$code!==200||$count!==$size)throw new \RuntimeException('S3_HTTP_'.$code.'_SIZE_OR_TRANSPORT');
  }finally{curl_close($ch);fclose($fp);}
  $sha=hash_file('sha256',$dest);CatalogBundle::image($dest,$sha,$size);return $sha;
 }
 public static function tick():array{
  PilotApp::guard();$s=self::state();if(!$s||$s['state']!=='QUEUED')return self::status();
  try{
   if(!self::configured()||getenv('BP_PILOT_SEND_FREE')!=='0'||PilotApp::inventory()['episodes']!==0)throw new \RuntimeException('IMPORT_GUARD');
   $start=microtime(true);$n=0;
   foreach($s['rows'] as $i=>$r){
    if(isset($s['done'][$i]))continue;
    $tmp=self::ROOT.'/download.tmp';if(is_file($tmp))unlink($tmp);
    $sha=self::download($r['image_path'],$r['source_image_size'],$tmp);$dest=self::ROOT.'/'.$sha;
    if(is_file($dest)){CatalogBundle::image($dest,$sha,$r['source_image_size']);unlink($tmp);}elseif(!rename($tmp,$dest))throw new \RuntimeException('MEDIA_RENAME');
    chmod($dest,0600);$s['done'][$i]=$sha;self::save($s);
    if(++$n>=16||microtime(true)-$start>40)break;
   }
   if(count($s['done'])===365){
    $rows=[];foreach($s['rows'] as $i=>$r){$r['media_sha256']=$s['done'][$i];unset($r['fingerprint']);$rows[]=$r;}
    $manifest=['version'=>1,'source_project'=>CatalogBundle::SOURCE,'episodes'=>$rows];$sha=hash('sha256',json_encode($manifest,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE));$rows=CatalogBundle::validate($manifest);
    PilotApp::publishVerified($rows,$sha,self::ROOT);$s=['state'=>'COMPLETE','done'=>array_fill(0,365,true),'error'=>null];self::save($s);
   }
  }catch(\Throwable $e){$msg=$e->getMessage();$s['state']='FAILED';$s['error']=preg_match('/^(?:S3_HTTP_[0-9]+_SIZE_OR_TRANSPORT|IMPORT_GUARD|SOURCE_CONFIG_OR_PATH|MEDIA_RENAME|FILE_OPEN)$/D',$msg)?$msg:'VALIDATION_OR_IMPORT_FAILED';self::save($s);if(is_file(self::ROOT.'/download.tmp'))unlink(self::ROOT.'/download.tmp');}
  return self::status();
 }
}
