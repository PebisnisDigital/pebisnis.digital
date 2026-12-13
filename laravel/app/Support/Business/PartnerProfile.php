<?php
declare(strict_types=1);
namespace App\Support\Business;
use Illuminate\Support\Facades\{DB,Crypt,Validator};
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Str;
final class PartnerProfile{
 public static function ready():bool{return DB::getSchemaBuilder()->hasTable('bp_partner_profile');}
 public static function rules(bool $edit):array{
  return [
   'name'=>'required|string|max:160','slug'=>$edit?'prohibited':'required|string|regex:/^[a-z0-9][a-z0-9-]{2,79}$/D',
   'kind'=>$edit?'prohibited':'required|in:FIRST_PARTY,PARTNER','contact_name'=>'required|string|max:160',
   'whatsapp'=>'nullable|string|regex:/^\+?[0-9]{8,18}$/D','telegram_phone'=>'nullable|string|regex:/^\+?[0-9]{8,18}$/D',
   'telegram_username'=>'nullable|string|regex:/^@?[A-Za-z0-9_]{5,32}$/D','owner_id'=>'nullable|string|regex:/^[1-9][0-9]{0,15}$/D',
   'bot_name'=>'nullable|string|max:128','bot_username'=>'nullable|string|regex:/^@?[A-Za-z0-9_]{5,32}$/D',
   'bot_token'=>'nullable|string|max:130','bank_name'=>'nullable|string|max:100','bank_holder'=>'nullable|string|max:160',
   'bank_account'=>'nullable|string|regex:/^[0-9]{5,34}$/D','qris_merchant'=>'nullable|string|max:160',
   'qris_api_key'=>'nullable|string|max:2048','qris_webhook_secret'=>'nullable|string|max:2048',
   'initial_price'=>'nullable|integer|min:1|max:999999999','days'=>'nullable|integer|min:1|max:3650',
   'catalog_id'=>'prohibited'
  ];
 }
 private static function fail(string $field,string $message):never{throw ValidationException::withMessages([$field=>$message]);}
 private static function sealed(string $id,string $field,string $value):string{return Crypt::encryptString(json_encode(['business'=>$id,'field'=>$field,'value'=>$value],JSON_THROW_ON_ERROR));}
 public static function secret(string $id,string $field,string $encrypted):string{
  $p=json_decode(Crypt::decryptString($encrypted),true,512,JSON_THROW_ON_ERROR);
  abort_unless(($p['business']??null)===$id&&($p['field']??null)===$field&&is_string($p['value']??null),409);
  return $p['value'];
 }
 public static function form(?string $id):array{
  abort_unless(self::ready(),503);
  $b=$id?DB::table('bp_business')->where('id',$id)->first():null;
  if($id)abort_unless($b&&$b->status==='DRAFT',404);
  $p=$id?DB::table('bp_partner_profile')->where('business_id',$id)->first():null;
  $owners=$id?DB::table('bp_owner')->where('business_id',$id)->where('role','OWNER')->whereNull('revoked_at')->get():collect();
  $license=$id?DB::table('bp_license')->where(['business_id'=>$id,'catalog_id'=>SingleProduct::ID])->first():null;
  $values=['name'=>$b->name??'','slug'=>$b->slug??'','kind'=>$b->kind??'PARTNER','contact_name'=>$p->contact_name??'','whatsapp'=>$p->whatsapp??'','telegram_phone'=>$p->telegram_phone??'','telegram_username'=>$p->telegram_username??'','owner_id'=>$owners->count()===1?(string)$owners->first()->telegram_user_id:'','bot_name'=>$p->bot_name??'','bot_username'=>$p->bot_username??'','bank_name'=>$p->bank_name??'','bank_holder'=>$p->bank_holder??'','qris_merchant'=>$p->qris_merchant??'','initial_price'=>$p->initial_price??'','days'=>$id?'':365];
  return ['partnerId'=>$id,'partnerValues'=>$values,'ownerLocked'=>$owners->isNotEmpty(),'licenseStatus'=>$license->status??null,'licenseExpires'=>$license->expires_at??null,'secretFlags'=>['bot_token'=>!empty($p->bot_token_encrypted),'bank_account'=>!empty($p->bank_account_encrypted),'qris_api_key'=>!empty($p->qris_key_encrypted),'qris_webhook_secret'=>!empty($p->qris_secret_encrypted)]];
 }
 public static function save(?string $id,array $raw):string{
  abort_unless(self::ready(),503);
  $d=Validator::make($raw,self::rules($id!==null))->validate();
  if(trim($d['name'])===''||trim($d['contact_name'])==='')self::fail('contact_name','Nama bisnis dan kontak wajib diisi.');
  if(!$id&&!isset($d['days']))self::fail('days','Durasi lisensi wajib diisi.');
  return DB::transaction(function()use($id,$d){
   if(!$id)$id=CentralProductDrafts::createBusiness(['name'=>$d['name'],'slug'=>$d['slug'],'kind'=>$d['kind'],'days'=>$d['days'],'owner_id'=>$d['owner_id']??null]);
   $b=DB::table('bp_business')->where('id',$id)->lockForUpdate()->first();abort_unless($b&&$b->status==='DRAFT',409);
   $p=DB::table('bp_partner_profile')->where('business_id',$id)->lockForUpdate()->first();
   $owners=DB::table('bp_owner')->where('business_id',$id)->whereNull('revoked_at')->lockForUpdate()->get();
   $uid=$d['owner_id']??null;
   if($uid!==null&&$owners->isNotEmpty()&&!$owners->contains(fn($o)=>$o->role==='OWNER'&&(string)$o->telegram_user_id===$uid))self::fail('owner_id','Pemilik sudah ditetapkan. Gunakan prosedur penggantian owner.');
   if($uid!==null&&$owners->isEmpty()){
    abort_if(DB::table('bp_owner')->where(['business_id'=>$id,'telegram_user_id'=>$uid])->exists(),409);
    DB::table('bp_owner')->insert(['business_id'=>$id,'telegram_user_id'=>$uid,'role'=>'OWNER']);
   }
   $data=[];
   foreach(['contact_name','whatsapp','telegram_phone','telegram_username','bot_name','bot_username','bank_name','bank_holder','qris_merchant','initial_price'] as $k){
    if(array_key_exists($k,$d))$data[$k]=$d[$k];
   }
   foreach(['telegram_username','bot_username'] as $k)if(isset($data[$k]))$data[$k]=strtolower(ltrim($data[$k],'@'));
   $botName=array_key_exists('bot_username',$data)?$data['bot_username']:($p->bot_username??null);
   if($botName!==null&&(!str_ends_with($botName,'bot')||$botName==='pebisnis_digital_bot'))self::fail('bot_username','Gunakan username bot baru khusus mitra.');
   $token=$d['bot_token']??null;$botId=$p->bot_telegram_id??null;
   if($p&&$botId!==null&&DB::table('bp_bot')->where(['business_id'=>$id,'telegram_bot_id'=>$botId])->exists()&&($token!==null||$botName!==$p->bot_username))self::fail('bot_token','Bot terdaftar. Perubahan identitas atau rotasi token memerlukan prosedur khusus.');
   if($token!==null){
    $botId=BotConnectionPolicy::tokenId($token);
    $protected=array_map('trim',explode(',',(string)config('business.protected_bot_ids')));
    if(!$botId||in_array($botId,array_merge(['9215947496'],$protected),true)||!$botName)self::fail('bot_token','Token atau identitas bot baru tidak valid.');
    if(DB::table('bp_bot')->where('telegram_bot_id',$botId)->exists())self::fail('bot_token','Bot sudah terdaftar. Rotasi token bot aktif memerlukan prosedur khusus.');
    $data['bot_telegram_id']=$botId;$data['bot_token_encrypted']=self::sealed($id,'bot_token',$token);
   }
   if($botId!==null&&!$botName)self::fail('bot_username','Username bot wajib untuk token tersimpan.');
   if($botName!==null){
    if(DB::table('bp_partner_profile')->where('business_id','<>',$id)->where('bot_username',$botName)->exists()||DB::table('bp_bot')->where('business_id','<>',$id)->where('username',$botName)->exists())self::fail('bot_username','Username bot sudah digunakan bisnis lain.');
   }
   if($botId!==null&&DB::table('bp_partner_profile')->where('business_id','<>',$id)->where('bot_telegram_id',$botId)->exists())self::fail('bot_token','Bot sudah disiapkan untuk bisnis lain.');
   foreach(['bank_account'=>'bank_account_encrypted','qris_api_key'=>'qris_key_encrypted','qris_webhook_secret'=>'qris_secret_encrypted'] as $field=>$column){
    if(isset($d[$field]))$data[$column]=self::sealed($id,$field,$d[$field]);
   }
   $bankName=array_key_exists('bank_name',$data)?$data['bank_name']:($p->bank_name??null);
   $holder=array_key_exists('bank_holder',$data)?$data['bank_holder']:($p->bank_holder??null);
   $account=$data['bank_account_encrypted']??$p->bank_account_encrypted??null;
   if(($bankName||$holder||$account)&&!($bankName&&$holder&&$account))self::fail('bank_account','Nama bank, pemilik dan nomor rekening harus lengkap.');
   if($p&&$token===null&&$botId!==null&&$botName!==$p->bot_username)self::fail('bot_username','Ganti token bersama username bot.');
   if(isset($d['days'])){
    $l=DB::table('bp_license')->where(['business_id'=>$id,'catalog_id'=>SingleProduct::ID])->lockForUpdate()->first();
    abort_unless($l&&$l->status==='DRAFT',409);
    $at=now('UTC');DB::table('bp_license')->where(['business_id'=>$id,'catalog_id'=>SingleProduct::ID])->update(['starts_at'=>$at,'expires_at'=>$at->copy()->addDays((int)$d['days'])]);
   }
   DB::table('bp_business')->where('id',$id)->update(['name'=>trim($d['name'])]);
   $data['updated_at']=now('UTC');
   DB::table('bp_partner_profile')->updateOrInsert(['business_id'=>$id],$data);
   DB::table('bp_audit')->insert(['business_id'=>$id,'action'=>'PARTNER_PROFILE_DRAFT_SAVED','details'=>'{"by":"PLATFORM_SUPERADMIN"}']);
   return $id;
  });
 }
}
