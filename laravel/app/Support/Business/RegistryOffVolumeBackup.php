<?php
declare(strict_types=1);
namespace App\Support\Business;
use Illuminate\Support\Facades\Crypt;
final class RegistryOffVolumeBackup{
 private static function url(string $key):string{
  $endpoint=rtrim((string)getenv('BP_BACKUP_S3_ENDPOINT'),'/');$bucket=(string)getenv('BP_BACKUP_S3_BUCKET');
  if($endpoint!=='https://t3.storageapi.dev'||!preg_match('/^[a-z0-9][a-z0-9-]{1,61}[a-z0-9]$/D',$bucket)||getenv('BP_BACKUP_S3_STYLE')!=='virtual-host'||getenv('BP_BACKUP_S3_REGION')!=='auto'||strlen((string)getenv('BP_BACKUP_S3_ACCESS_KEY'))<8||strlen((string)getenv('BP_BACKUP_S3_SECRET_KEY'))<16||!defined('CURLOPT_AWS_SIGV4')||!preg_match('~^registry/v1/[a-f0-9]{64}/[a-f0-9]{64}\.enc$~D',$key))throw new \RuntimeException('BACKUP_CONFIG_'.($endpoint!=='https://t3.storageapi.dev'?'ENDPOINT_':'').(!preg_match('/^[a-z0-9][a-z0-9-]{1,61}[a-z0-9]$/D',$bucket)?'BUCKET_':'').(getenv('BP_BACKUP_S3_STYLE')!=='virtual-host'?'STYLE_':'').(getenv('BP_BACKUP_S3_REGION')!=='auto'?'REGION_':'').(strlen((string)getenv('BP_BACKUP_S3_ACCESS_KEY'))<8?'ACCESS_':'').(strlen((string)getenv('BP_BACKUP_S3_SECRET_KEY'))<16?'SECRET_':'').(!defined('CURLOPT_AWS_SIGV4')?'SIGV4_':'').(!preg_match('~^registry/v1/[a-f0-9]{64}/[a-f0-9]{64}\.enc$~D',$key)?'KEY_':''));
  return 'https://'.$bucket.'.t3.storageapi.dev/'.$key;
 }
 private static function request(string $key,string $method,?string $body=null):array{
  $ch=curl_init(self::url($key));$data='';$overflow=false;
  try{
   $headers=['x-amz-content-sha256: '.hash('sha256',$body??'')];
   if($method==='PUT'){$headers[]='Content-Type: application/octet-stream';$headers[]='If-None-Match: *';}
   curl_setopt_array($ch,[CURLOPT_CUSTOMREQUEST=>$method,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS,CURLOPT_CONNECTTIMEOUT=>8,CURLOPT_TIMEOUT=>35,CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,CURLOPT_AWS_SIGV4=>'aws:amz:auto:s3',CURLOPT_USERPWD=>getenv('BP_BACKUP_S3_ACCESS_KEY').':'.getenv('BP_BACKUP_S3_SECRET_KEY'),CURLOPT_HTTPHEADER=>$headers,CURLOPT_WRITEFUNCTION=>function($ch,$chunk)use(&$data,&$overflow){if(strlen($data)+strlen($chunk)>24000000){$overflow=true;return 0;}$data.=$chunk;return strlen($chunk);}]);
   if($body!==null)curl_setopt($ch,CURLOPT_POSTFIELDS,$body);
   $ok=curl_exec($ch);$code=(int)curl_getinfo($ch,CURLINFO_RESPONSE_CODE);
   if($ok===false||$overflow)throw new \RuntimeException('BACKUP_TRANSPORT');
   return [$code,$data];
  }finally{curl_close($ch);}
 }
 public static function verifyBytes(string $raw,string $digest,array $snapshot):bool{
  try{$s=json_decode(Crypt::decryptString($raw),true,32,JSON_THROW_ON_ERROR);return hash_equals($digest,(string)($s['digest']??''))&&hash_equals($digest,hash('sha256',json_encode($s['snapshot']??null,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE)))&&($s['snapshot']??null)===$snapshot;}catch(\Throwable){return false;}
 }
 public static function archive(string $raw,string $digest,array $snapshot):array{
  if(strlen($raw)>24000000||!self::verifyBytes($raw,$digest,$snapshot))throw new \RuntimeException('BACKUP_LOCAL_INTEGRITY');
  $sha=hash('sha256',$raw);$key='registry/v1/'.$digest.'/'.$sha.'.enc';
  [$code,$data]=self::request($key,'GET');
  if($code===404){[$write,]=self::request($key,'PUT',$raw);if(!in_array($write,[200,201,204,412],true))throw new \RuntimeException('BACKUP_PUT_HTTP_'.$write);[$code,$data]=self::request($key,'GET');}
  if($code!==200)throw new \RuntimeException('BACKUP_GET_HTTP_'.$code);
  if(!hash_equals($sha,hash('sha256',$data))||!self::verifyBytes($data,$digest,$snapshot))throw new \RuntimeException('BACKUP_REMOTE_INTEGRITY');
  return ['verified'=>true,'remote_restore_rehearsed'=>true,'scope'=>'SEPARATE_RAILWAY_OBJECT_STORAGE','independent_provider'=>false,'recovery_key_escrow_verified'=>false,'bytes'=>strlen($data),'cipher_sha256'=>$sha,'checked_at'=>gmdate(DATE_ATOM)];
 }
}
