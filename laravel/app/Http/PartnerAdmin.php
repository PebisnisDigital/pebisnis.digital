<?php
declare(strict_types=1);
namespace App\Http;
use App\Support\Business\PartnerProfile;
use Illuminate\Http\Request;
use Illuminate\Database\QueryException;
use Illuminate\Validation\ValidationException;
final class PartnerAdmin{
 public function save(Request $r,?string $id=null){
  abort_unless(BusinessAdmin::canPreview($r),403);
  try{$id=PartnerProfile::save($id,$r->all());}
  catch(QueryException $e){if(($e->errorInfo[1]??null)==1062)throw ValidationException::withMessages(['bot_username'=>'Data unik sudah digunakan. Periksa slug atau identitas bot.']);abort(503,'Penyimpanan profil belum berhasil.');}
  return redirect('/admin?menu=mitra&bisnis='.$id)->with('notice','Profil bisnis disimpan sebagai draft. Bot dan pembayaran belum aktif.');
 }
 public function edit(Request $r,string $id){
  abort_unless(BusinessAdmin::canPreview($r),403);
  return view('business.partner-edit',PartnerProfile::form($id));
 }
}
