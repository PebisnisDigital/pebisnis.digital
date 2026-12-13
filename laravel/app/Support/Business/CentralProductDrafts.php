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
 public static function createBusiness(array $d):string{
  if(isset($d['catalog_id']))SingleProduct::require($d['catalog_id']);
  abort_unless(trim($d['name'])!==''&&in_array($d['kind'],['FIRST_PARTY','PARTNER'],true)&&(int)$d['days']>=1&&(int)$d['days']<=3650,422);
  return DB::transaction(function()use($d){
   abort_unless(SingleProduct::exists(),503);
   abort_if(DB::table('bp_business')->where('slug',$d['slug'])->exists(),409,'Slug sudah dipakai.');
   $id=(string)Str::uuid();$at=now('UTC');
   DB::table('bp_business')->insert(['id'=>$id,'slug'=>$d['slug'],'name'=>trim($d['name']),'kind'=>$d['kind'],'status'=>'DRAFT']);
   if(!empty($d['owner_id']))DB::table('bp_owner')->insert(['business_id'=>$id,'telegram_user_id'=>$d['owner_id'],'role'=>'OWNER']);
   DB::table('bp_license')->insert(['business_id'=>$id,'catalog_id'=>SingleProduct::ID,'starts_at'=>$at,'expires_at'=>$at->copy()->addDays((int)$d['days']),'status'=>'DRAFT']);
   DB::table('bp_audit')->insert(['business_id'=>$id,'action'=>'BUSINESS_DRAFT_CREATED','details'=>json_encode(['by'=>'PLATFORM_SUPERADMIN'],JSON_THROW_ON_ERROR)]);
   return $id;
  });
 }
}
