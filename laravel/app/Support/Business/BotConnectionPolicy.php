<?php
declare(strict_types=1);
namespace App\Support\Business;
final class BotConnectionPolicy{
 public static function tokenId(mixed $token):?string{
  return is_string($token)&&preg_match('/^([1-9][0-9]{5,15}):[A-Za-z0-9_-]{30,100}$/D',$token,$m)?$m[1]:null;
 }
 public static function allowed(string $id,string $allow,string $deny):bool{
  $ids=array_map('trim',explode(',',$allow));$blocked=array_merge(['9215947496','8610341168'],array_map('trim',explode(',',$deny)));
  return preg_match('/^[1-9][0-9]{5,15}$/D',$id)===1&&in_array($id,$ids,true)&&!in_array($id,$blocked,true);
 }
 public static function identity(array $r,string $expected):bool{
  return ($r['is_bot']??null)===true&&is_int($r['id']??null)&&(string)$r['id']===$expected&&is_string($r['username']??null)&&preg_match('/^[A-Za-z0-9_]{5,32}$/D',$r['username'])===1&&str_ends_with(strtolower($r['username']),'bot')&&strtolower($r['username'])!=='pebisnis_digital_bot';
 }
 public static function callback(string $origin,string $id):?string{
  if(!preg_match('~^https://[a-z0-9](?:[a-z0-9-]*[a-z0-9])?\.up\.railway\.app$~D',$origin)||$origin==='https://pebisnis-v2-web-staging.up.railway.app'||!preg_match('/^[a-f0-9-]{36}$/D',$id))return null;
  return $origin.'/business/telegram/'.$id;
 }
 public static function clean(array $info):bool{return ($info['url']??null)===''&&($info['pending_update_count']??null)===0;}
 public static function secretMatches(mixed $hash,mixed $secret):bool{
  return is_string($hash)&&preg_match('/^[a-f0-9]{64}$/D',$hash)===1&&is_string($secret)&&preg_match('/^[A-Za-z0-9_-]{32,256}$/D',$secret)===1&&hash_equals($hash,hash('sha256',$secret));
 }
 public static function health(array $info,string $expected):string{
  if(($info['url']??null)!==$expected)return 'MISMATCH';
  return is_int($info['pending_update_count']??null)&&$info['pending_update_count']>=0?'CONNECTED':'REVIEW';
 }
}
