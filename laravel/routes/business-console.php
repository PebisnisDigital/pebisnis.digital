<?php
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Str;
Artisan::command('business:scheduler-tick {business} {--minutes=0} {--fail}',function(){
 $id=$this->argument('business');$m=$this->option('minutes');
 if(!is_string($id)||!Str::isUuid($id)||!is_string($m)||!ctype_digit($m)||(int)$m>1440){$this->error('Invalid sandbox input');return 1;}
 $this->line(json_encode(\App\Support\Business\SandboxScheduler::tick($id,(int)$m,(bool)$this->option('fail')),JSON_THROW_ON_ERROR));return 0;
})->purpose('Run one explicit synthetic scheduler tick; no Telegram transport');
// No automatically scheduled tasks, real bot worker or payment commands.

Artisan::command('business:install-schema',function(){
 \App\Support\Business\RuntimeGuard::install();
 $path=is_dir('/opt/pebisnis-business/migrations')?'/opt/pebisnis-business/migrations':dirname(base_path()).'/business/migrations';
 if(!is_dir($path))throw new \RuntimeException('Business migrations unavailable');
 return $this->call('migrate',['--path'=>[$path],'--realpath'=>true,'--force'=>true]);
})->purpose('Explicit isolated Business schema installer');

Artisan::command('business:notify-tick {business} {--fail}',function(){
 $id=$this->argument('business');if(!is_string($id)||!Str::isUuid($id))return 1;
 $this->line(json_encode(\App\Support\Business\Notifications::tick($id,null,(bool)$this->option('fail')),JSON_THROW_ON_ERROR));return 0;
})->purpose('Explicit notification sandbox tick; no outbound transport');

Artisan::command('business:campaign-tick {business} {--fail}',function(){
 $id=$this->argument('business');if(!is_string($id)||!Str::isUuid($id))return 1;
 $this->line(json_encode(\App\Support\Business\Campaigns::tick($id,null,(bool)$this->option('fail')),JSON_THROW_ON_ERROR));return 0;
})->purpose('Explicit campaign sandbox tick; no outbound transport');

Artisan::command('business:content-tick {business}',function(){
 $id=$this->argument('business');if(!is_string($id)||!Str::isUuid($id))return 1;
 $this->line(json_encode(\App\Support\Business\CentralContent::tick($id),JSON_THROW_ON_ERROR));return 0;
})->purpose('Explicit content sandbox tick; no Telegram transport');

Artisan::command('business:pilot-preflight',function(){
 if(getenv('BP_PILOT_MONITOR')!=='1')return 1;
 $this->line('BP_PILOT_PREFLIGHT '.json_encode(\App\Support\Business\PilotReadiness::configured(),JSON_THROW_ON_ERROR));return 0;
})->purpose('Read-only pilot scope and queue monitor; no transport');

Artisan::command('business:pilot-check',function(){if(!\App\Support\Business\PilotApp::ready())return 1;$this->line('BP_PILOT_APP_READY: independent identity; payment routes absent');return 0;});
Artisan::command('business:pilot-worker',function(){
 if(getenv('BP_PILOT_WORKER')!=='1'||!\App\Support\Business\PilotApp::ready())return 1;
 $fp=fopen('/pilot-private/cache/worker.lock','c');if(!$fp)return 1;
 if(!flock($fp,LOCK_EX|LOCK_NB)){fclose($fp);return 0;}
 try{$import=\App\Support\Business\PilotS3Import::tick();$this->line('BP_SOURCE_IMPORT '.json_encode($import,JSON_THROW_ON_ERROR));$legacy=(new \App\Support\Business\LegacyMemberRegistry('/pilot-private/legacy-members'))->status();$this->line('BP_LEGACY_REGISTRY '.json_encode(['state'=>$legacy['state'],'counts'=>$legacy['counts']],JSON_THROW_ON_ERROR));$this->line('BP_PILOT_WORKER '.json_encode(\App\Support\Business\PilotApp::tick(),JSON_THROW_ON_ERROR));return 0;}catch(\Throwable){$this->error('BP_PILOT_WORKER_FAIL');return 1;}finally{flock($fp,LOCK_UN);fclose($fp);}
});

Artisan::command('business:mock-transport-worker',function(){
 if(getenv('BP_PILOT_WORKER')!=='1')return 1;
 try{$this->line('BP_MOCK_TRANSPORT_TICK '.json_encode(\App\Support\Business\MockTransportWorker::run(),JSON_THROW_ON_ERROR));return 0;}catch(\Throwable){$this->error('BP_MOCK_TRANSPORT_HOLD');return 1;}
})->purpose('Automatic isolated synthetic scheduler and outbox; no external transport');
