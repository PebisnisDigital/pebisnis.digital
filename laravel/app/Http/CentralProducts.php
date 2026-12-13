<?php
declare(strict_types=1);
namespace App\Http;
use App\Support\Business\CentralProductDrafts;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
final class CentralProducts{
 private static function guard(Request $r):void{abort_unless(BusinessAdmin::canPreview($r),403);}
 public function editBusiness(Request $r){
  self::guard($r);$d=$r->validate(['business_id'=>'required|uuid','name'=>'required|string|max:160','timezone'=>'required|string|max:64']);
  CentralProductDrafts::editBusiness($d['business_id'],$d['name'],$d['timezone']);
  return redirect('/admin?menu=dashboard&bisnis='.$d['business_id'])->with('notice','Identitas draft diperbarui.');
 }
}
