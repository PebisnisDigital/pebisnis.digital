<?php
declare(strict_types=1);
require '/var/www/html/vendor/autoload.php';
use App\Support\Business\{CutoverRehearsal as C,PilotApp};
function ck(bool $ok,string $s):void{if(!$ok)throw new RuntimeException($s);echo "PASS 24B7 $s\n";}
function denied(callable $f,string $s):void{try{$f();}catch(InvalidArgumentException){ck(true,$s);return;}throw new RuntimeException($s);}
$b=['original'=>true,'pilot'=>false,'emergency'=>false,'pending_delete'=>0,'pending_other'=>0,'updates_pending'=>0,'running_or_leased'=>0,'dead_reviewed'=>true,'source_match'=>true,'backup_verified'=>true,'access_parity'=>true,'webhook_verified'=>true,'operator_approved'=>true];
denied(fn()=>C::transition($b,'request_pilot'),'single sender refuses Original overlap');
$paused=C::transition($b,'pause_original');
foreach(['pending_delete','pending_other','updates_pending','running_or_leased'] as $k){$v=$paused;$v[$k]=1;denied(fn()=>C::transition($v,'request_pilot'),$k.' blocks cutover');}
foreach(['source_match','backup_verified','access_parity','webhook_verified','operator_approved','dead_reviewed'] as $k){$v=$paused;$v[$k]=false;denied(fn()=>C::transition($v,'request_pilot'),$k.' blocks cutover');}
$hyp=C::transition($paused,'request_pilot');ck($hyp['pilot']&&!$hyp['original'],'hypothetical exclusive sender');
$stop=C::transition($hyp,'emergency_stop');ck(!$stop['pilot']&&$stop['emergency'],'emergency stop latches');
denied(fn()=>C::transition($stop,'request_pilot'),'emergency latch prevents restart');
$roll=C::transition($hyp,'rollback');ck($roll['original']&&!$roll['pilot']&&$roll['emergency'],'rollback restores Original in simulator only');
try{PilotApp::transport('8610341168:fake','sendMessage',[]);throw new LogicException('transport unlocked');}catch(RuntimeException $e){ck($e->getMessage()==='CUTOVER_TRANSPORT_LOCKED','real transport blocked before network');}
echo "BP_CUTOVER_SELFTEST_PASS\n";
