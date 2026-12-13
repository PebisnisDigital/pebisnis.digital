<?php
declare(strict_types=1);
// CLI only. No source API credentials or network access needed on destination.
use Illuminate\Support\Facades\DB;
use App\Support\Business\CatalogBundle as B;
$appRoot=is_file(__DIR__.'/../laravel/vendor/autoload.php')?realpath(__DIR__.'/../laravel'):'/var/www/html';
require $appRoot.'/vendor/autoload.php';
$app=require $appRoot.'/bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if(PHP_SAPI!=='cli'||count($argv)!==2||getenv('BUSINESS_CATALOG_IMPORT')!=='1'||!\App\Support\Business\RuntimeGuard::check('bp_import'))throw new RuntimeException('Isolated import identity required');
if((int)DB::selectOne("SELECT COUNT(*) AS n FROM information_schema.tables WHERE table_schema=DATABASE() AND LEFT(table_name,3)='v2_'")->n!==0)throw new RuntimeException('Existing V2 forbidden');
$root=B::privateRoot($argv[1]);$dest=B::privateRoot((string)getenv('BUSINESS_MEDIA_ROOT'));if($root===$dest||str_starts_with($dest,$root.'/')||str_starts_with($root,$dest.'/'))throw new RuntimeException('Separate bundle and media volume required');
foreach(['manifest.json','manifest.sha256','media'] as $f)if(is_link($root.'/'.$f))throw new RuntimeException('Symlink refused');
if(filesize($root.'/manifest.json')>50000000)throw new RuntimeException('Manifest too large');
$raw=file_get_contents($root.'/manifest.json');$sha=trim(file_get_contents($root.'/manifest.sha256'));
if(!B::sha($sha)||!hash_equals($sha,hash('sha256',$raw)))throw new RuntimeException('Manifest hash mismatch');
$rows=B::validate(json_decode($raw,true,32,JSON_THROW_ON_ERROR));
// Validate every image before modifying database or copying any media.
foreach($rows as $r)B::image($root.'/media/'.$r['media_sha256'],$r['media_sha256'],$r['media_bytes']);
foreach($rows as $r){
 $key=$r['media_sha256'];$to=$dest.'/'.$key;
 if(file_exists($to)||is_link($to)){B::image($to,$key,$r['media_bytes']);continue;}
 $tmp=tempnam($dest,'.bp-');if(!$tmp)throw new RuntimeException('Media staging failed');
 try{if(!copy($root.'/media/'.$key,$tmp))throw new RuntimeException('Copy failed');B::image($tmp,$key,$r['media_bytes']);chmod($tmp,0640);if(!rename($tmp,$to))throw new RuntimeException('Media install failed');}finally{if(is_file($tmp))unlink($tmp);}
}
$result=DB::transaction(function()use($rows,$sha){
 $c=DB::table('bp_catalog')->where('id',B::CATALOG)->lockForUpdate()->first();
 if(!$c||$c->status!=='DRAFT'||$c->source!=='ORIGINAL_V1'||(int)$c->expected_episodes!==365)throw new RuntimeException('Draft Original catalog required');
 $added=0;$same=0;
 foreach($rows as $r){
  $scope=['catalog_id'=>B::CATALOG,'episode'=>$r['episode']];
  $existing=DB::table('bp_episode')->where($scope)->where('source_revision_id',$r['fingerprint'])->first();
  if($existing){
   // Hash the canonical imported data, not the MySQL JSON whitespace representation.
   $oldParts=json_decode($existing->parts,true,16,JSON_THROW_ON_ERROR);
   $src=DB::table('bp_catalog_source')->where($scope+['revision'=>$existing->revision])->first();
   if(!$src||$src->source_workspace_id!==$r['source_workspace_id']||$src->source_post_id!==$r['source_post_id']||$src->source_revision_id!==$r['source_revision_id']||$src->image_path!==$r['image_path']||$oldParts!==json_decode($r['parts_json'],true,16,JSON_THROW_ON_ERROR)||$existing->text_sha256!==$r['text_sha256']||$existing->media_sha256!==$r['media_sha256']||$existing->media_object_key!==$r['media_sha256']||$existing->title!==$r['title']||$existing->pillar!==$r['pillar'])throw new RuntimeException('Existing revision conflicts');
   $same++;continue;
  }
  $rev=(int)DB::table('bp_episode')->where($scope)->max('revision')+1;
  DB::table('bp_episode')->insert($scope+['revision'=>$rev,'title'=>$r['title'],'pillar'=>$r['pillar'],'parts'=>$r['parts_json'],'source_revision_id'=>$r['fingerprint'],'text_sha256'=>$r['text_sha256'],'media_object_key'=>$r['media_sha256'],'media_sha256'=>$r['media_sha256']]);
  DB::table('bp_catalog_source')->insert($scope+['revision'=>$rev,'source_workspace_id'=>$r['source_workspace_id'],'source_post_id'=>$r['source_post_id'],'source_revision_id'=>$r['source_revision_id'],'image_path'=>$r['image_path'],'manifest_sha256'=>$sha,'media_bytes'=>$r['media_bytes']]);$added++;
 }
 return ['new_revisions'=>$added,'unchanged'=>$same,'episodes'=>count($rows),'published'=>0];
});
echo json_encode($result,JSON_THROW_ON_ERROR).PHP_EOL;
