<?php
declare(strict_types=1);
require_once '/var/www/html/vendor/autoload.php';
$app=require '/var/www/html/bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\Support\Business\PilotS3Import as S;
$f=tempnam(sys_get_temp_dir(),'pilot-csv-test-');
function fixture(string $file,int $n,bool $reverse=false):void{
 $h=['episode','source_workspace_id','source_post_id','source_revision_id','title','pillar','parts_json','image_path','source_image_size','source_image_updated_at'];if($reverse)$h=array_reverse($h);
 $fp=fopen($file,'wb');fwrite($fp,"\xEF\xBB\xBF");fputcsv($fp,$h,',','"','');
 for($i=1;$i<=$n;$i++){$r=['episode'=>$i,'source_workspace_id'=>'00000000-0000-0000-0000-000000000001','source_post_id'=>'00000000-0000-0000-0000-000000000002','source_revision_id'=>'00000000-0000-0000-0000-000000000003','title'=>'Uji, judul '.$i,'pillar'=>'PIKIR','parts_json'=>json_encode(["Teks \"asli\"\nbaris kedua"],JSON_THROW_ON_ERROR),'image_path'=>'9337ae4d-15f0-4f34-80b0-bb9b7a29c87d/test-'.$i.'.jpg','source_image_size'=>12345,'source_image_updated_at'=>'2026-12-14 00:00:00+00'];fputcsv($fp,array_map(fn($k)=>$r[$k],$h),',','"','');}fwrite($fp,"\n");fclose($fp);
}
try{
 fixture($f,365);if(count(S::readCsv($f))!==365)throw new RuntimeException('standard failed');echo "PASS CSV 365 rows\n";
 fixture($f,365,true);$rows=S::readCsv($f);if(count($rows)!==365||$rows[0]['episode']!==1||$rows[0]['title']!=='Uji, judul 1')throw new RuntimeException('reordered failed');echo "PASS reordered columns, BOM, blank tail and quoted text\n";
 fixture($f,100);try{S::readCsv($f);throw new RuntimeException('truncated accepted');}catch(\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e){if($e->getStatusCode()!==422||!str_contains($e->getMessage(),'100/365'))throw $e;}echo "PASS truncated CSV rejected with exact count\n";
 echo "BP_PILOT_CSV_SELFTEST_PASS\n";
}finally{@unlink($f);}
