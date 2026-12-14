<?php
declare(strict_types=1);
namespace App\Support\Business;
final class RegistryRecoveryPackage{
 // Independent passphrase-protected snapshot, deliberately excludes APP_KEY and credentials.
 private const AAD='BPREGISTRY2';private const ITER=600000;
 public static function seal(array $s,string $pass):string{
  if(strlen($pass)<20||strlen($pass)>256)throw new \InvalidArgumentException('Passphrase minimal 20 karakter, maksimal 256 byte.');
  $plain=json_encode($s,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);$salt=random_bytes(16);$iv=random_bytes(12);$tag='';
  $key=hash_pbkdf2('sha256',$pass,$salt,self::ITER,32,true);
  $cipher=openssl_encrypt($plain,'aes-256-gcm',$key,OPENSSL_RAW_DATA,$iv,$tag,self::AAD,16);
  if($cipher===false||strlen($tag)!==16)throw new \RuntimeException('Recovery encryption failed');
  return self::AAD.$salt.$iv.$tag.$cipher;
 }
 public static function open(string $raw,string $pass):array{
  if(strlen($raw)<55||strlen($raw)>24000000||strlen($pass)<20||strlen($pass)>256||substr($raw,0,11)!==self::AAD)throw new \InvalidArgumentException('Paket atau passphrase tidak valid.');
  $key=hash_pbkdf2('sha256',$pass,substr($raw,11,16),self::ITER,32,true);
  $plain=openssl_decrypt(substr($raw,55),'aes-256-gcm',$key,OPENSSL_RAW_DATA,substr($raw,27,12),substr($raw,39,16),self::AAD);
  if($plain===false)throw new \InvalidArgumentException('Paket atau passphrase tidak valid.');
  $s=json_decode($plain,true,32,JSON_THROW_ON_ERROR);if(!is_array($s))throw new \InvalidArgumentException('Paket tidak valid.');return $s;
 }
}
