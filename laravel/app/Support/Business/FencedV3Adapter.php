<?php
declare(strict_types=1);
namespace App\Support\Business;
final class FencedV3Adapter{
 // This adapter accepts only a test fence, not live credentials or a provider transport.
 public static function fixture(SharedSenderFence $f,string $master,int $epoch,string $job,string $operation,array $plan):array{
  LockedProviderAdapters::guard();if(($plan['locked']??false)!==true||!in_array($plan['provider']??null,['TELEGRAM','BUATQRIS'],true))throw new \RuntimeException('LOCKED_PLAN_REQUIRED');
  $call=function($action,$fields)use($f,$master){$body=json_encode($fields+['mode'=>'STAGING_ONLY','actor'=>'V3','action'=>$action,'ts'=>time(),'nonce'=>bin2hex(random_bytes(16))],JSON_THROW_ON_ERROR);return $f->rpc($body,hash_hmac('sha256',$body,SharedSenderFence::actorKey($master,'V3')),$master,time());};
  $p=$call('permit',compact('epoch','job','operation'));if($p['result']!=='PERMITTED_MOCK')return $p;
  // Simulated ACK. The production dispatch remains a hard-deny in LockedProviderAdapters.
  return $call('complete',compact('epoch','job','operation')+['outcome'=>'ACK']);
 }
}
