<?php
declare(strict_types=1);
namespace App\Support\Business;
use Illuminate\Support\Facades\DB;
use PDO;
final class MockTransportWorker{
 public static function name():string{return 'bp_mock_transport_'.substr(hash('sha256',(string)getenv('BP_PILOT_INSTANCE_ID')),0,32);}
 public static function acquire(PDO $p,string $name):bool{$q=$p->prepare('SELECT GET_LOCK(?,0)');$q->execute([$name]);return (int)$q->fetchColumn()===1;}
 public static function release(PDO $p,string $name):void{$q=$p->prepare('SELECT RELEASE_LOCK(?)');$q->execute([$name]);}
 public static function run():array{
  MockTransport::guard();$p=DB::connection()->getPdo();$name=self::name();if(!self::acquire($p,$name))return ['result'=>'LOCK_BUSY','actual_sent'=>0];
  try{$key=PilotAdminDemo::runtimeKey();return PilotAdminDemo::with($key,fn(BotParityEngine $e)=>$e->transportTick(time(),true));}finally{self::release($p,$name);}
 }
}
