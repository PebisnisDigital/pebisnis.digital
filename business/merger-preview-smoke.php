<?php
declare(strict_types=1);
require __DIR__.'/../laravel/app/Support/Business/MergerPreviewPolicy.php';
use App\Support\Business\MergerPreviewPolicy as P;
$d=['kind'=>'broadcast','name'=>'Fixture','business_id'=>'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa','parts'=>"Hello\n---\nWorld",'interval'=>10,'media_type'=>'PHOTO','media_url'=>'https://example.invalid/image.png'];
$checks=[P::normalize($d)['parts']===['Hello','World'],P::normalize(array_replace($d,['interval'=>9]))===null,P::normalize(array_replace($d,['media_url'=>'http://example.invalid/img']))===null,P::normalize(array_replace($d,['media_url'=>'https://user@example.invalid/img']))===null,P::normalize(array_replace($d,['media_type'=>'NONE']))===null,P::normalize(array_replace($d,['parts'=>str_repeat('x',4097)]))===null,P::normalize(array_replace($d,['parts'=>implode("\n---\n",array_fill(0,11,'abc'))]))===null,P::normalize(array_replace($d,['kind'=>'followup','media_type'=>'NONE','media_url'=>'','interval'=>10080]))!==null,P::normalize(array_replace($d,['kind'=>'followup']))===null];
foreach($checks as $i=>$ok)if(!$ok)throw new RuntimeException('Merger preview check '.($i+1));
echo 'PASS merger preview '.count($checks)." checks\n";
