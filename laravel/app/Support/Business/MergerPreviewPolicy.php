<?php
declare(strict_types=1);
namespace App\Support\Business;
final class MergerPreviewPolicy{
 public static function normalize(array $d):?array{
  $kind=$d['kind']??'';$name=trim((string)($d['name']??''));$id=$d['business_id']??'';
  if(!in_array($kind,['broadcast','followup'],true)||!is_string($id)||!preg_match('/^[a-f0-9-]{36}$/D',$id)||strlen($name)<3||strlen($name)>160)return null;
  $raw=$d['parts']??null;if(!is_string($raw)||strlen($raw)>41000)return null;
  $parts=array_values(array_filter(array_map('trim',preg_split('/\\R\\s*---\\s*\\R/u',$raw)?:[]),fn($v)=>$v!==''));
  if(!$parts||count($parts)>($kind==='broadcast'?10:5))return null;
  foreach($parts as $p)if(strlen($p)>4096||($kind==='followup'&&strlen($p)<3))return null;
  $interval=filter_var($d['interval']??null,FILTER_VALIDATE_INT);
  if($interval===false||$interval<($kind==='broadcast'?10:1)||$interval>($kind==='broadcast'?60:10080))return null;
  $media=$d['media_type']??'NONE';$url=trim((string)($d['media_url']??''));
  if(!in_array($media,['NONE','PHOTO','VIDEO'],true)||($kind==='followup'&&$media!=='NONE'))return null;
  if($media==='NONE'&&$url!=='')return null;
  if($media!=='NONE'&&(!filter_var($url,FILTER_VALIDATE_URL)||strtolower((string)parse_url($url,PHP_URL_SCHEME))!=='https'||parse_url($url,PHP_URL_USER)!==null||strlen($url)>2048))return null;
  return ['kind'=>$kind,'business_id'=>$id,'name'=>$name,'parts'=>$parts,'media_type'=>$media,'media_url'=>$url,'interval'=>$interval];
 }
}
