<?php
declare(strict_types=1);
namespace App\Support\Business;
final class ReportPolicy{
 public static function window(string $period,\DateTimeImmutable $reference,bool $closed=false):array{
  $tz=new \DateTimeZone('Asia/Jakarta');$utc=new \DateTimeZone('UTC');$day=$reference->setTimezone($tz)->setTime(0,0);
  $start=match($period){'daily'=>$day,'weekly'=>$day->modify('monday this week'),'monthly'=>$day->modify('first day of this month'),default=>throw new \InvalidArgumentException('Invalid period')};
  $step=match($period){'daily'=>'1 day','weekly'=>'1 week','monthly'=>'1 month'};
  if($closed){$end=$start;$start=$start->modify('-'.$step);}else{$end=$start->modify('+'.$step);}
  return ['start'=>$start->setTimezone($utc)->format('Y-m-d H:i:s'),'end'=>$end->setTimezone($utc)->format('Y-m-d H:i:s'),'label'=>$start->format('d/m/Y').' – '.$end->modify('-1 day')->format('d/m/Y')];
 }
 public static function rate(int $num,int $den):?float{
  if($num<0||$den<0||$num>$den)throw new \InvalidArgumentException('Invalid cohort');
  return $den===0?null:round(100*$num/$den,2);
 }
 public static function pct(?float $n):string{return $n===null?'—':number_format($n,2,',','.').'%';}
}
