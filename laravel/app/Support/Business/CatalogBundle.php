<?php
declare(strict_types=1);
namespace App\Support\Business;
final class CatalogBundle{
 public const SOURCE='hufndpzanstcsvqdixgp';
 public const CATALOG='5ce08925-d516-4d72-a2ee-10ca7a6dd301';
 public static function sha(mixed $x):bool{return is_string($x)&&preg_match('/^[a-f0-9]{64}$/D',$x)===1;}
 public static function validate(array $m,int $expected=365):array{
  if(($m['version']??null)!==1||($m['source_project']??null)!==self::SOURCE||!is_array($m['episodes']??null)||count($m['episodes'])!==$expected)throw new \RuntimeException('Invalid bundle');
  $seen=[];$workspace=null;
  foreach($m['episodes'] as $r){
   if(!is_array($r)||!is_int($r['episode']??null)||$r['episode']<1||$r['episode']>$expected||isset($seen[$r['episode']]))throw new \RuntimeException('Invalid episode');
   foreach(['source_workspace_id','source_post_id','source_revision_id'] as $k)if(!is_string($r[$k]??null)||!preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}$/D',$r[$k]))throw new \RuntimeException('Invalid provenance');
   $workspace??=$r['source_workspace_id'];if($workspace!==$r['source_workspace_id'])throw new \RuntimeException('Multiple source workspaces');
   if(!is_string($r['title']??null)||trim($r['title'])===''||preg_match('//u',$r['title'])!==1||preg_match_all('/./us',$r['title'])>250||!in_array($r['pillar']??null,['PIKIR','PRODUK','SISTEM','PEMBELI'],true))throw new \RuntimeException('Invalid title or pillar');
   if(!is_string($r['image_path']??null)||strlen($r['image_path'])>500||$r['image_path']==='')throw new \RuntimeException('Invalid image source');
   if(!is_string($r['parts_json']??null)||strlen($r['parts_json'])>100000||!self::sha($r['text_sha256']??null)||!hash_equals($r['text_sha256'],hash('sha256',$r['parts_json'])))throw new \RuntimeException('Text hash mismatch');
   $parts=json_decode($r['parts_json'],true,16,JSON_THROW_ON_ERROR);
   if(!is_array($parts)||!array_is_list($parts)||!count($parts))throw new \RuntimeException('Invalid parts');
   foreach($parts as $p)if(!is_string($p)||trim($p)==='')throw new \RuntimeException('Empty text part');
   if(!self::sha($r['media_sha256']??null)||!is_int($r['media_bytes']??null)||$r['media_bytes']<1||$r['media_bytes']>20971520)throw new \RuntimeException('Invalid media hash');
   $r['fingerprint']=hash('sha256',json_encode([$r['source_workspace_id'],$r['source_post_id'],$r['source_revision_id'],$r['title'],$r['pillar'],$r['text_sha256'],$r['media_sha256'],$r['image_path']],JSON_THROW_ON_ERROR));
   $seen[$r['episode']]=$r;
  }
  ksort($seen);return array_values($seen);
 }
 public static function image(string $path,string $sha,int $size):string{
  if(!self::sha($sha)||!is_file($path)||is_link($path)||filesize($path)!==$size||$size>20971520||!hash_equals($sha,hash_file('sha256',$path)))throw new \RuntimeException('Image bytes/hash mismatch');
  $info=@getimagesize($path);
  if(!$info||$info[0]<1||$info[1]<1||$info[0]*$info[1]>25000000||!in_array($info['mime']??null,['image/png','image/jpeg','image/webp'],true))throw new \RuntimeException('Invalid image format');
  // Decode too; a header alone is not image validation.
  $im=@imagecreatefromstring(file_get_contents($path));if(!$im)throw new \RuntimeException('Image decode failed');imagedestroy($im);
  return $info['mime'];
 }
 public static function privateRoot(string $path):string{
  $root=realpath($path);$public=realpath(public_path());$app=realpath(base_path());
  if($path===''||$path[0]!=='/'||!$root||!is_dir($root)||!$public||!$app||$root==='/'||$root===$app||str_starts_with($root,$app.DIRECTORY_SEPARATOR)||str_starts_with($public,$root.DIRECTORY_SEPARATOR))throw new \RuntimeException('Dedicated private volume outside application required');
  return $root;
 }
}
