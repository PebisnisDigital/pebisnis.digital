<?php
declare(strict_types=1);
require '/var/www/html/vendor/autoload.php';
$app=require '/var/www/html/bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\Support\Business\{LegacyMemberRegistry,PilotApp,PilotS3Import,CutoverRehearsal};
if(getenv('BP_PILOT_SEND_FREE')!=='0'||getenv('BUSINESS_PAYMENT_LIVE')!=='0'||getenv('BUSINESS_SEND_LIVE')!=='0'||!CutoverRehearsal::liveLocked()||PilotS3Import::status()['state']!=='COMPLETE'||PilotApp::control()->bot_id||PilotApp::control()->enabled){echo "BP_FINAL_READINESS_AUDIT_HOLD: runtime lock not verified\n";exit(0);}
try{$r=(new LegacyMemberRegistry('/pilot-private/legacy-members'))->finalReadiness(true);unset($r['remote_backup']['cipher_sha256']);echo 'BP_FINAL_READINESS_REAL '.json_encode($r,JSON_THROW_ON_ERROR)."\n";}catch(\Throwable){echo "BP_FINAL_READINESS_AUDIT_HOLD: registry unavailable\n";}
