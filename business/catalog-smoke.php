<?php
declare(strict_types=1);
require __DIR__.'/../laravel/app/Support/Business/CatalogBundle.php';
use App\Support\Business\CatalogBundle as B;
$n=0;$c=function(bool $v)use(&$n){if(!$v)throw new RuntimeException('Check '.($n+1));$n++;};
$uuid='aaaaaaaa-aaaa-aaaa-aaaa-aaaaaaaaaaaa';$parts='["Bagian satu","Bagian dua"]';
$r=['episode'=>1,'source_workspace_id'=>$uuid,'source_post_id'=>$uuid,'source_revision_id'=>$uuid,'title'=>'Materi Uji','pillar'=>'PIKIR','parts_json'=>$parts,'text_sha256'=>hash('sha256',$parts),'media_sha256'=>str_repeat('a',64),'media_bytes'=>100,'image_path'=>'fixture/a.png'];
$m=['version'=>1,'source_project'=>B::SOURCE,'episodes'=>[$r]];
$c(count(B::validate($m,1))===1);$c(B::validate($m,1)[0]['fingerprint']===B::validate($m,1)[0]['fingerprint']);
foreach([['episode'=>0],['pillar'=>'LAIN'],['parts_json'=>'["changed"]'],['text_sha256'=>str_repeat('b',64)],['media_sha256'=>'bad'],['media_bytes'=>0],['source_post_id'=>'bad']] as $bad){$x=$m;$x['episodes']=[array_replace($r,$bad)];try{B::validate($x,1);$c(false);}catch(RuntimeException){$c(true);}}
try{B::validate($m,365);$c(false);}catch(RuntimeException){$c(true);}
$x=$m;$x['episodes']=[$r,$r];try{B::validate($x,2);$c(false);}catch(RuntimeException){$c(true);}
echo "CATALOG POLICY PASS: $n checks\n";
