<?php
declare(strict_types=1);
namespace App\Support\Business;
final class ContentXlsx{
 public const HEAD=['EPS','Judul','Pilar','Isi materi','URL gambar'];
 private static function xml(string $s):\DOMDocument{
  abort_if(strlen($s)>8000000||preg_match('/<!DOCTYPE|<!ENTITY/i',$s),422,'XML tidak aman.');
  $d=new \DOMDocument();abort_unless(@$d->loadXML($s,LIBXML_NONET|LIBXML_NOERROR|LIBXML_NOWARNING),422,'XLSX rusak.');return $d;
 }
 public static function read(string $path):array{
  abort_unless(is_file($path)&&filesize($path)<=5000000,422,'XLSX maksimal 5 MB.');
  $z=new \ZipArchive();abort_unless($z->open($path,\ZipArchive::RDONLY)===true,422,'Bukan XLSX.');
  try{
   $total=0;abort_if($z->numFiles>200,422);
   for($i=0;$i<$z->numFiles;$i++){$s=$z->statIndex($i);$total+=$s['size'];abort_if($total>16000000||preg_match('~(?:vbaProject|externalLinks|embeddings|(^|/)\.\.(/|$))~i',$s['name']),422,'Paket XLSX tidak diizinkan.');}
   $book=$z->getFromName('xl/workbook.xml');$sheet=$z->getFromName('xl/worksheets/sheet1.xml');abort_unless(is_string($book)&&is_string($sheet),422,'Gunakan lembar pertama template.');
   $b=self::xml($book);$sheets=$b->getElementsByTagNameNS('*','sheet');abort_unless($sheets->length===1&&$sheets->item(0)->getAttribute('name')==='Materi',422,'Gunakan satu sheet bernama Materi.');
   $shared=[];$raw=$z->getFromName('xl/sharedStrings.xml');if(is_string($raw)){foreach(self::xml($raw)->getElementsByTagNameNS('*','si') as $si){$v='';foreach($si->getElementsByTagNameNS('*','t') as $t)$v.=$t->textContent;$shared[]=$v;abort_if(count($shared)>5000,422);}}
   $d=self::xml($sheet);abort_if($d->getElementsByTagNameNS('*','f')->length>0,422,'Formula tidak diizinkan.');
   $rows=[];foreach($d->getElementsByTagNameNS('*','row') as $row){
    $n=(int)$row->getAttribute('r');abort_unless($n>=1&&$n<=366&&!isset($rows[$n]),422,'Maksimal 365 baris episode.');
    $cells=array_fill(0,5,'');$seen=[];
    foreach($row->getElementsByTagNameNS('*','c') as $cell){
     abort_unless(preg_match('/^([A-E])([0-9]+)$/D',$cell->getAttribute('r'),$m)&&(int)$m[2]===$n,422,'Kolom harus A–E.');$idx=ord($m[1])-65;abort_if(isset($seen[$idx]),422);$seen[$idx]=true;
     $type=$cell->getAttribute('t');$v=$cell->getElementsByTagNameNS('*','v')->item(0)?->textContent??'';
     if($type==='s'){abort_unless(ctype_digit($v)&&isset($shared[(int)$v]),422);$v=$shared[(int)$v];}
     elseif($type==='inlineStr'){$v='';foreach($cell->getElementsByTagNameNS('*','t') as $t)$v.=$t->textContent;}
     else abort_unless(in_array($type,['','n','str'],true),422,'Tipe sel tidak didukung.');
     $cells[$idx]=trim($v);
    }$rows[$n]=$cells;
   }
   abort_unless(($rows[1]??null)===self::HEAD,422,'Header harus sesuai template.');unset($rows[1]);
   $out=[];foreach($rows as $n=>$r){if(count(array_filter($r,fn($x)=>$x!==''))===0)continue;if($r[0]!==''&&$r[1]===''&&$r[2]===''&&$r[3]===''&&$r[4]==='')continue;
    abort_unless(ctype_digit($r[0])&&(int)$r[0]>=1&&(int)$r[0]<=365,422,'EPS tidak valid pada baris '.$n);$ep=(int)$r[0];abort_if(isset($out[$ep]),422,'EPS duplikat: '.$ep);
    abort_unless($r[1]!==''&&mb_strlen($r[1])<=250&&in_array($r[2],['PIKIR','PRODUK','SISTEM','PEMBELI'],true)&&$r[3]!==''&&mb_strlen($r[3])<=12000,422,'Judul, pilar atau teks tidak valid: EPS '.$ep);
    $url=$r[4];$u=parse_url($url);abort_unless(strlen($url)<=2048&&is_array($u)&&($u['scheme']??null)==='https'&&!empty($u['host'])&&!isset($u['user'])&&!isset($u['pass'])&&!preg_match('/[\s\x00-\x1f]/',$url)&&filter_var($url,FILTER_VALIDATE_URL),422,'URL gambar HTTPS wajib: EPS '.$ep);
    $parts=array_values(array_filter(array_map('trim',preg_split('/\R{2,}/u',$r[3])),fn($x)=>$x!==''));abort_unless($parts,422);
    $out[$ep]=['episode'=>$ep,'title'=>$r[1],'pillar'=>$r[2],'parts'=>$parts,'url'=>$url];
   }abort_unless(count($out)>0,422,'Tidak ada materi lengkap.');ksort($out);return array_values($out);
  }finally{$z->close();}
 }
 // Minimal standard XLSX. One sheet, no executable cells or links.
 public static function write(string $path,array $rows=[]):void{
  $z=new \ZipArchive();if($z->open($path,\ZipArchive::CREATE|\ZipArchive::OVERWRITE)!==true)throw new \RuntimeException('ZIP unavailable');
  $z->addFromString('[Content_Types].xml','<?xml version="1.0"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/></Types>');
  $z->addFromString('_rels/.rels','<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');
  $z->addFromString('xl/workbook.xml','<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="Materi" sheetId="1" r:id="rId1"/></sheets></workbook>');
  $z->addFromString('xl/_rels/workbook.xml.rels','<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/></Relationships>');
  if(!$rows)for($i=1;$i<=365;$i++)$rows[]=[$i,'','','',''];
  $xml='<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews><cols><col min="1" max="1" width="10" customWidth="1"/><col min="2" max="2" width="35" customWidth="1"/><col min="3" max="3" width="16" customWidth="1"/><col min="4" max="5" width="55" customWidth="1"/></cols><sheetData>';
  foreach(array_merge([self::HEAD],$rows) as $i=>$r){$n=$i+1;$xml.='<row r="'.$n.'">';foreach($r as $j=>$v){$xml.='<c r="'.chr(65+$j).$n.'" t="inlineStr"><is><t xml:space="preserve">'.htmlspecialchars((string)$v,ENT_XML1|ENT_QUOTES,'UTF-8').'</t></is></c>';}$xml.='</row>';}
  $xml.='</sheetData></worksheet>';$z->addFromString('xl/worksheets/sheet1.xml',$xml);$z->close();
 }
}
