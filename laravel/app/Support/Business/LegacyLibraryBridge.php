<?php
declare(strict_types=1);
namespace App\Support\Business;
final class LegacyLibraryBridge{
 public static function preview(string $url,string $hash,array $order,int $expiry,int $now):array{
  LockedProviderAdapters::guard();$v=LockedProviderAdapters::legacyLink($url,$hash,$order,$expiry,$now);
  if($v['decision']!=='PRESERVE_ORIGINAL_LINK_HOLD')return $v+['catalog_count'=>0,'old_host_preserved'=>true];
  $catalog=PilotMemberJourney::catalog();$valid=0;
  foreach($catalog as $ep){$path=PilotApp::ROOT.'/media/'.$ep['media_sha256'];if(!is_file($path)||is_link($path)||!hash_equals($ep['media_sha256'],hash_file('sha256',$path)))return ['decision'=>'CATALOG_HOLD','catalog_count'=>0,'access_granted'=>false,'reissue'=>false,'old_host_preserved'=>true];$valid++;}
  return $v+['catalog_count'=>$valid,'old_host_preserved'=>true,'original_contract'=>'POST member-library; 365 day_number rows; image signing on Original'];
 }
}
