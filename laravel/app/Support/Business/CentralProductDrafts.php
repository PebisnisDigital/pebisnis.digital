<?php
declare(strict_types=1);
namespace App\Support\Business;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
final class CentralProductDrafts{
 public static function editBusiness(string $id,string $name,string $timezone):void{
  DB::transaction(function()use($id,$name,$timezone){
   $b=DB::table('bp_business')->where('id',$id)->lockForUpdate()->first();abort_unless($b,404);abort_unless($b->status==='DRAFT',409);
   $name=trim($name);abort_unless($name!==''&&in_array($timezone,\DateTimeZone::listIdentifiers(\DateTimeZone::ALL_WITH_BC),true),422);
   DB::table('bp_business')->where('id',$id)->update(['name'=>$name,'timezone'=>$timezone]);
   DB::table('bp_audit')->insert(['business_id'=>$id,'action'=>'BUSINESS_DRAFT_EDITED','details'=>json_encode(['by'=>'PLATFORM_SUPERADMIN'],JSON_THROW_ON_ERROR)]);
  });
 }
 public static function catalog(?string $id,string $slug,string $title,int $episodes):string{
  $title=trim($title);abort_unless($title!==''&&preg_match('/^[a-z0-9][a-z0-9-]{2,79}$/D',$slug)&&$episodes>=1&&$episodes<=365,422);
  return DB::transaction(function()use($id,$slug,$title,$episodes){
   if($id!==null){
    $c=DB::table('bp_catalog')->where('id',$id)->lockForUpdate()->first();abort_unless($c,404);
    abort_unless($c->status==='DRAFT'&&$c->source==='ADMIN_DRAFT',409);
    abort_unless($c->slug===$slug&&(int)$c->expected_episodes===$episodes,422);
    DB::table('bp_catalog')->where('id',$id)->update(['title'=>$title]);return $id;
   }
   abort_if(DB::table('bp_catalog')->where('slug',$slug)->exists(),409);
   $id=(string)Str::uuid();
   DB::table('bp_catalog')->insert(['id'=>$id,'slug'=>$slug,'title'=>$title,'expected_episodes'=>$episodes,'source'=>'ADMIN_DRAFT','status'=>'DRAFT']);
   return $id;
  });
 }
 public static function attach(string $id,string $catalog,int $days):void{
  abort_unless($days>=1&&$days<=3650,422);
  DB::transaction(function()use($id,$catalog,$days){
   $b=DB::table('bp_business')->where('id',$id)->lockForUpdate()->first();abort_unless($b,404);abort_unless($b->status==='DRAFT',409);
   abort_unless(DB::table('bp_catalog')->where('id',$catalog)->sharedLock()->first(),404);
   abort_if(DB::table('bp_license')->where(['business_id'=>$id,'catalog_id'=>$catalog])->exists(),409);
   $now=now('UTC');DB::table('bp_license')->insert(['business_id'=>$id,'catalog_id'=>$catalog,'starts_at'=>$now,'expires_at'=>$now->copy()->addDays($days),'status'=>'DRAFT']);
   DB::table('bp_audit')->insert(['business_id'=>$id,'action'=>'CATALOG_DRAFT_ATTACHED','details'=>json_encode(['catalog_id'=>$catalog,'days'=>$days],JSON_THROW_ON_ERROR)]);
  });
 }
}
