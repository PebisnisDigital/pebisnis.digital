<?php
declare(strict_types=1);
namespace App\Support\Business;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
final class PilotReadiness{
 // This control is preflight-only, never a substitute for a production transport.
 public static function scope(?string $business,?string $bot):?object{
  if(!RuntimeGuard::check('bp_web')||!is_string($business)||!Str::isUuid($business)||!is_string($bot)||!Str::isUuid($bot))return null;
  $b=DB::table('bp_business')->where(['id'=>$business,'kind'=>'FIRST_PARTY','status'=>'DRAFT'])->first();
  if(!$b||!DB::table('bp_license')->where(['business_id'=>$business,'catalog_id'=>SingleProduct::ID,'status'=>'DRAFT'])->where('starts_at','<=',now('UTC'))->where('expires_at','>',now('UTC'))->exists())return null;
  $t=DB::table('bp_bot')->where(['business_id'=>$business,'id'=>$bot,'status'=>'VERIFIED','connection_state'=>'CONNECTED'])->first();
  if(!$t||!BotConnection::approved((string)$t->telegram_bot_id)||!is_string($t->webhook_secret_hash)||!preg_match('/^[a-f0-9]{64}$/D',$t->webhook_secret_hash))return null;
  $owner=DB::table('bp_owner')->where(['business_id'=>$business,'role'=>'OWNER'])->whereNotNull('verified_at')->whereNull('revoked_at')->get()->contains(fn($o)=>BotMenu::role($t,$b,$o,(int)$o->telegram_user_id)==='OWNER');
  return $owner?$t:null;
 }
 public static function report(?string $business=null,?string $bot=null):array{
  abort_unless(RuntimeGuard::check('bp_web')&&CentralContent::ready(),503);
  $inv=CentralContent::inventory();$published=DB::table('bp_episode_current')->where('catalog_id',SingleProduct::ID)->count();
  $scope=self::scope($business,$bot);$counts=['notification_due'=>0,'campaign_due'=>0,'content_due'=>0,'deletion_due'=>0];
  if($scope){
   $now=now('UTC');
   $counts['notification_due']=DB::table('bp_notify_job')->where(['business_id'=>$business,'bot_id'=>$bot])->whereIn('state',['QUEUED','RETRY'])->where('due_at','<=',$now)->count();
   $counts['campaign_due']=DB::table('bp_campaign_job')->where(['business_id'=>$business,'bot_id'=>$bot])->whereIn('state',['QUEUED','RETRY'])->where('due_at','<=',$now)->count();
   $counts['content_due']=DB::table('bp_progress as p')->join('bp_member as m',fn($j)=>$j->on('m.business_id','=','p.business_id')->on('m.id','=','p.member_id'))->where(['p.business_id'=>$business,'p.catalog_id'=>SingleProduct::ID,'p.state'=>'READY','m.bot_id'=>$bot])->where('p.next_due_at','<=',$now)->count();
   $counts['deletion_due']=DB::table('bp_content_delivery')->where(['business_id'=>$business,'bot_id'=>$bot])->whereNull('deleted_at')->where('delete_due_at','<=',$now)->count();
  }
  return ['mode'=>'PRECHECK_ONLY','sandbox_isolated'=>true,'pilot_scope_verified'=>$scope!==null,'central_available'=>$inv['available'],'original_imported'=>$inv['original'],'published_episodes'=>$published,'queues'=>$counts,'production_database_ready'=>false,'production_transport_ready'=>false,'payment_live'=>false,'send_live'=>false,'checked_at'=>now('UTC')->toIso8601String()];
 }
 public static function configured():array{
  $enabled=getenv('BP_PILOT_PREFLIGHT')==='1';return self::report($enabled?(getenv('BP_PILOT_BUSINESS_ID')?:null):null,$enabled?(getenv('BP_PILOT_BOT_ID')?:null):null);
 }
}
