<?php
declare(strict_types=1);
namespace App\Support\Business;
final class LicenseSandboxPolicy{
 public static function state(?object $license,\DateTimeImmutable $at):string{
  if(!$license)return 'UNCONFIGURED';
  if((bool)$license->suspended)return 'SUSPENDED';
  $tz=new \DateTimeZone('UTC');
  if($at<new \DateTimeImmutable($license->starts_at,$tz))return 'NOT_STARTED';
  return $at>=new \DateTimeImmutable($license->expires_at,$tz)?'EXPIRED':'ACTIVE';
 }
 public static function extend(?\DateTimeImmutable $expiry,\DateTimeImmutable $at,int $days):\DateTimeImmutable{
  if($days<1||$days>3650)throw new \InvalidArgumentException('Invalid duration');
  $base=$expiry&&$expiry>$at?$expiry:$at;
  return $base->setTimezone(new \DateTimeZone('UTC'))->modify('+'.$days.' days');
 }
 public static function reminder(\DateTimeImmutable $expiry,\DateTimeImmutable $at):?string{
  $seconds=$expiry->getTimestamp()-$at->getTimestamp();
  return match(true){$seconds<=0=>'EXPIRED',$seconds<=86400=>'D1',$seconds<=259200=>'D3',$seconds<=604800=>'D7',default=>null};
 }
 public static function canOperate(?object $license,\DateTimeImmutable $at):bool{return self::state($license,$at)==='ACTIVE';}
}
