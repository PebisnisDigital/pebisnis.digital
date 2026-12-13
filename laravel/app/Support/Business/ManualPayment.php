<?php
declare(strict_types=1);
namespace App\Support\Business;
use Illuminate\Support\Facades\{DB,Crypt,Validator};
use Illuminate\Support\Str;
final class ManualPayment{
 public static function ready():bool{return DB::getSchemaBuilder()->hasTable('bp_manual_invoice')&&DB::getSchemaBuilder()->hasTable('bp_bank_change_draft');}
 public static function guard():void{abort_unless(self::ready()&&RuntimeGuard::check('bp_web'),503);}
 public static function scope(string $biz,?string $bot=null,?int $uid=null):object{
  self::guard();$b=DB::table('bp_business')->where(['id'=>$biz,'status'=>'DRAFT'])->lockForUpdate()->first();abort_unless($b,404);
  if($uid!==null){$t=DB::table('bp_bot')->where(['business_id'=>$biz,'id'=>$bot])->lockForUpdate()->first();$o=DB::table('bp_owner')->where(['business_id'=>$biz,'telegram_user_id'=>$uid])->lockForUpdate()->first();abort_unless(MenuPreview::enabled()&&$t&&BotConnection::approved((string)$t->telegram_bot_id)&&BotMenu::role($t,$b,$o,$uid)==='OWNER',403);}
  else abort_unless($bot===null,403);
  return $b;
 }
 private static function actor(?int $uid):string{return $uid===null?'SUPERADMIN':'OWNER:'.$uid;}
 private static function audit(string $biz,?int $uid,string $action,array $data=[]):void{DB::table('bp_audit')->insert(['business_id'=>$biz,'actor_telegram_id'=>$uid,'action'=>$action,'details'=>json_encode($data+['source'=>self::actor($uid),'mode'=>'SANDBOX'],JSON_THROW_ON_ERROR)]);}
 private static function bankHash(?object $p):string{return hash('sha256',json_encode([$p->bank_name??null,$p->bank_holder??null,$p->bank_account_encrypted??null],JSON_THROW_ON_ERROR));}
 public static function bankDraft(string $biz,?string $bot,?int $uid,array $raw):array{
  $d=Validator::make($raw,['bank_name'=>'required|string|max:100','bank_holder'=>'required|string|max:160','bank_account'=>'required|string|regex:/^[0-9]{5,34}$/D'])->validate();
  return DB::transaction(function()use($biz,$bot,$uid,$d){
   self::scope($biz,$bot,$uid);$p=DB::table('bp_partner_profile')->where('business_id',$biz)->lockForUpdate()->first();abort_unless($p,409,'Lengkapi profil mitra.');
   $nonce=bin2hex(random_bytes(16));$enc=Crypt::encryptString(json_encode(['business'=>$biz,'field'=>'bank_account','value'=>$d['bank_account']],JSON_THROW_ON_ERROR));
   DB::table('bp_bank_change_draft')->updateOrInsert(['business_id'=>$biz],['bot_id'=>$bot,'actor'=>self::actor($uid),'bank_name'=>trim($d['bank_name']),'bank_holder'=>trim($d['bank_holder']),'account_encrypted'=>$enc,'base_hash'=>self::bankHash($p),'nonce_hash'=>hash('sha256',$nonce),'expires_at'=>now('UTC')->addMinutes(10)]);
   self::audit($biz,$uid,'BANK_DRAFTED');return ['nonce'=>$nonce,'bank_name'=>trim($d['bank_name']),'bank_holder'=>trim($d['bank_holder']),'masked'=>'••••'.substr($d['bank_account'],-4)];
  });
 }
 public static function bankConfirm(string $biz,?string $bot,?int $uid,string $nonce):void{
  DB::transaction(function()use($biz,$bot,$uid,$nonce){
   self::scope($biz,$bot,$uid);$p=DB::table('bp_partner_profile')->where('business_id',$biz)->lockForUpdate()->first();$d=DB::table('bp_bank_change_draft')->where('business_id',$biz)->lockForUpdate()->first();
   abort_unless($p&&$d&&$d->actor===self::actor($uid)&&$d->bot_id===$bot&&preg_match('/^[a-f0-9]{32}$/D',$nonce)&&hash_equals($d->nonce_hash,hash('sha256',$nonce))&&hash_equals($d->base_hash,self::bankHash($p))&&\Carbon\CarbonImmutable::parse($d->expires_at,'UTC')->isFuture(),409,'Draft rekening tidak berlaku.');
   DB::table('bp_partner_profile')->where('business_id',$biz)->update(['bank_name'=>$d->bank_name,'bank_holder'=>$d->bank_holder,'bank_account_encrypted'=>$d->account_encrypted,'updated_at'=>now('UTC')]);
   DB::table('bp_bank_change_draft')->where('business_id',$biz)->update(['expires_at'=>now('UTC'),'nonce_hash'=>hash('sha256',random_bytes(32))]);self::audit($biz,$uid,'BANK_CONFIRMED');
  });
 }
 public static function bank(string $biz):array{
  $p=DB::table('bp_partner_profile')->where('business_id',$biz)->first(['bank_name','bank_holder','bank_account_encrypted']);$mask=null;
  if(!empty($p->bank_account_encrypted))$mask='••••'.substr(PartnerProfile::secret($biz,'bank_account',$p->bank_account_encrypted),-4);
  return ['name'=>$p->bank_name??null,'holder'=>$p->bank_holder??null,'masked'=>$mask];
 }
 public static function issue(string $biz,?string $bot,?int $uid,string $request):array{
  return DB::transaction(function()use($biz,$bot,$uid,$request){
   self::scope($biz,$bot,$uid);abort_unless(preg_match('/^[a-zA-Z0-9:_-]{1,100}$/D',$request),422);
   $old=DB::table('bp_manual_invoice')->where(['business_id'=>$biz,'request_key'=>$request])->first(['id']);if($old)return ['id'=>$old->id,'token'=>null];
   abort_unless(DB::table('bp_license')->where(['business_id'=>$biz,'catalog_id'=>SingleProduct::ID,'status'=>'DRAFT'])->exists(),409);
   $bank=self::bank($biz);abort_unless($bank['name']&&$bank['holder']&&$bank['masked'],409,'Lengkapi rekening draft.');
   $offers=DB::table('bp_offer')->where(['business_id'=>$biz,'catalog_id'=>SingleProduct::ID,'currency'=>'IDR','status'=>'DRAFT'])->get();abort_unless($offers->count()===1,409,'Konfirmasi satu harga IDR terlebih dahulu.');
   $o=$offers->first();$k=['business_id'=>$biz,'offer_id'=>$o->id];$rev=DB::table('bp_price_current')->where($k)->value('revision');$p=DB::table('bp_price')->where($k+['revision'=>$rev])->first();abort_unless($p,409);
   $quote=PricePolicy::snapshot($biz,$o,$p,new \DateTimeImmutable('now',new \DateTimeZone('UTC')));$id=(string)Str::uuid();$token=bin2hex(random_bytes(32));$at=now('UTC');
   DB::table('bp_manual_invoice')->insert(['business_id'=>$biz,'id'=>$id,'request_key'=>$request,'catalog_id'=>SingleProduct::ID,'offer_id'=>$o->id,'price_revision'=>$quote['price_revision'],'amount'=>$quote['amount'],'bank_snapshot'=>json_encode(['name'=>$bank['name'],'masked'=>$bank['masked']],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),'token_hash'=>hash('sha256',$token),'status'=>'WAITING_PROOF','created_at'=>$at,'expires_at'=>$at->copy()->addHours(24)]);
   self::audit($biz,$uid,'MANUAL_INVOICE_ISSUED',['invoice_id'=>$id]);Notifications::invoice($biz,'MANUAL',$id,'checkout');return compact('id','token');
  });
 }
 public static function invoice(string $id):object{
  self::guard();$r=DB::table('bp_manual_invoice')->where(['id'=>$id,'catalog_id'=>SingleProduct::ID])->first();abort_unless($r,404);return $r;
 }
 public static function buyer(string $id,string $token):object{
  $r=self::invoice($id);abort_unless(preg_match('/^[a-f0-9]{64}$/D',$token)&&hash_equals($r->token_hash,hash('sha256',$token)),404);
  abort_unless(\Carbon\CarbonImmutable::parse($r->expires_at,'UTC')->isFuture(),410,'Link invoice uji kedaluwarsa.');return $r;
 }
 public static function proof(string $raw):string{
  abort_unless(strlen($raw)>0&&strlen($raw)<=2097152,422,'Bukti maksimal 2 MB.');$i=@getimagesizefromstring($raw);
  abort_unless(is_array($i)&&in_array($i[2],[IMAGETYPE_JPEG,IMAGETYPE_PNG],true)&&$i[0]>=64&&$i[1]>=64&&$i[0]<=2048&&$i[1]<=2048,422,'Gunakan JPG/PNG 64–2048 piksel.');
  $src=@imagecreatefromstring($raw);abort_unless($src!==false,422);$dst=imagecreatetruecolor($i[0],$i[1]);imagefill($dst,0,0,imagecolorallocate($dst,255,255,255));imagecopy($dst,$src,0,0,0,0,$i[0],$i[1]);ob_start();imagejpeg($dst,null,85);$out=ob_get_clean();imagedestroy($src);imagedestroy($dst);abort_unless(is_string($out)&&strlen($out)<=2097152,422);return $out;
 }
 public static function submit(string $id,string $token,string $reference,string $raw):void{
  $r=self::buyer($id,$token);$jpg=self::proof($raw);$reference=strtoupper(trim($reference));abort_unless(preg_match('/^[A-Z0-9-]{4,80}$/D',$reference),422,'Gunakan referensi simulasi, bukan data rekening asli.');
  DB::transaction(function()use($r,$id,$token,$reference,$jpg){
   self::scope($r->business_id);$cur=DB::table('bp_manual_invoice')->where(['business_id'=>$r->business_id,'id'=>$id])->lockForUpdate()->first();abort_unless($cur&&$cur->status==='WAITING_PROOF'&&hash_equals($cur->token_hash,hash('sha256',$token))&&\Carbon\CarbonImmutable::parse($cur->expires_at,'UTC')->isFuture(),409,'Invoice sudah diproses atau kedaluwarsa.');
   $hash=hash('sha256',$jpg);$ref=hash_hmac('sha256',$reference,(string)config('app.key'));
   abort_if(DB::table('bp_manual_invoice')->where('business_id',$r->business_id)->where(fn($q)=>$q->where('proof_hash',$hash)->orWhere('reference_hash',$ref))->exists(),409,'Bukti atau referensi sudah digunakan untuk invoice lain.');
   $enc=Crypt::encryptString(json_encode(['business'=>$r->business_id,'invoice'=>$id,'image'=>base64_encode($jpg)],JSON_THROW_ON_ERROR));
   DB::table('bp_manual_invoice')->where(['business_id'=>$r->business_id,'id'=>$id])->update(['status'=>'PENDING','proof_hash'=>$hash,'reference_hash'=>$ref,'proof_encrypted'=>$enc,'submitted_at'=>now('UTC')]);self::audit($r->business_id,null,'MANUAL_PROOF_SUBMITTED',['invoice_id'=>$id,'source'=>'BUYER_LINK']);Notifications::invoice($r->business_id,'MANUAL',$id,'proof');
  });
 }
 public static function reviewLink(string $biz,string $bot,int $uid,string $id):string{
  return DB::transaction(function()use($biz,$bot,$uid,$id){
   self::scope($biz,$bot,$uid);$r=DB::table('bp_manual_invoice')->where(['business_id'=>$biz,'id'=>$id,'status'=>'PENDING'])->lockForUpdate()->first();abort_unless($r,404);
   $t=bin2hex(random_bytes(32));DB::table('bp_manual_invoice')->where(['business_id'=>$biz,'id'=>$id])->update(['review_token_hash'=>hash('sha256',$t),'review_bot'=>$bot,'review_uid'=>$uid,'review_expires'=>now('UTC')->addMinutes(15),'review_used_at'=>null]);self::audit($biz,$uid,'MANUAL_REVIEW_LINK_ISSUED',['invoice_id'=>$id]);return $t;
  });
 }
 public static function reviewRedeem(string $id,string $token):array{
  $r=self::invoice($id);
  return DB::transaction(function()use($r,$id,$token){
   $cur=DB::table('bp_manual_invoice')->where(['business_id'=>$r->business_id,'id'=>$id])->first();abort_unless($cur&&$cur->review_bot&&$cur->review_uid,404);
   self::scope($cur->business_id,$cur->review_bot,(int)$cur->review_uid);$cur=DB::table('bp_manual_invoice')->where(['business_id'=>$r->business_id,'id'=>$id])->lockForUpdate()->first();
   abort_unless($cur->status==='PENDING'&&$cur->review_used_at===null&&$cur->review_token_hash&&preg_match('/^[a-f0-9]{64}$/D',$token)&&hash_equals($cur->review_token_hash,hash('sha256',$token))&&\Carbon\CarbonImmutable::parse($cur->review_expires,'UTC')->isFuture(),404);
   DB::table('bp_manual_invoice')->where(['business_id'=>$cur->business_id,'id'=>$id])->update(['review_used_at'=>now('UTC')]);return ['business'=>$cur->business_id,'bot'=>$cur->review_bot,'uid'=>(int)$cur->review_uid,'id'=>$id,'hash'=>$cur->review_token_hash];
  });
 }
 public static function reviewGrant(array $g,string $id):object{
  abort_unless(($g['id']??null)===$id&&is_string($g['business']??null)&&is_string($g['bot']??null)&&is_int($g['uid']??null)&&is_string($g['hash']??null),403);
  return DB::transaction(function()use($g,$id){
   self::scope($g['business'],$g['bot'],$g['uid']);$r=DB::table('bp_manual_invoice')->where(['business_id'=>$g['business'],'id'=>$id])->lockForUpdate()->first();
   abort_unless($r&&$r->review_used_at!==null&&$r->review_bot===$g['bot']&&(int)$r->review_uid===$g['uid']&&hash_equals((string)$r->review_token_hash,$g['hash'])&&\Carbon\CarbonImmutable::parse($r->review_expires,'UTC')->isFuture(),403);return $r;
  });
 }
 public static function decide(string $biz,?string $bot,?int $uid,string $id,string $decision,?array $grant=null):void{
  abort_unless(in_array($decision,['APPROVED','REJECTED'],true),422);
  DB::transaction(function()use($biz,$bot,$uid,$id,$decision,$grant){
   self::scope($biz,$bot,$uid);if($uid!==null){abort_unless(($grant['business']??null)===$biz&&($grant['bot']??null)===$bot&&($grant['uid']??null)===$uid,403);self::reviewGrant($grant,$id);}
   $r=DB::table('bp_manual_invoice')->where(['business_id'=>$biz,'id'=>$id])->lockForUpdate()->first();abort_unless($r&&$r->status==='PENDING'&&$r->proof_encrypted,409,'Invoice bukan pending review.');
   DB::table('bp_manual_invoice')->where(['business_id'=>$biz,'id'=>$id])->update(['status'=>$decision,'review_actor'=>self::actor($uid),'reviewed_at'=>now('UTC'),'access_state'=>$decision==='APPROVED'?'AWAITING_STAGE15':'LOCKED']);self::audit($biz,$uid,'MANUAL_'.$decision,['invoice_id'=>$id]);if($decision==='APPROVED')BuyerAccess::settled($biz,'MANUAL',$id);Notifications::invoice($biz,'MANUAL',$id,$decision==='APPROVED'?'paid':'rejected');
  });
 }
 public static function image(object $r):string{
  abort_unless(!empty($r->proof_encrypted),404);$p=json_decode(Crypt::decryptString($r->proof_encrypted),true,512,JSON_THROW_ON_ERROR);abort_unless(($p['business']??null)===$r->business_id&&($p['invoice']??null)===$r->id,409);$jpg=base64_decode($p['image'],true);abort_unless(is_string($jpg),409);return $jpg;
 }
 public static function rows(string $biz):object{
  self::guard();return DB::table('bp_manual_invoice')->where('business_id',$biz)->orderByDesc('created_at')->limit(50)->get(['id','amount','status','expires_at','created_at','submitted_at','reviewed_at','review_actor','access_state']);
 }
 public static function status(object $r):string{return $r->status==='WAITING_PROOF'&&\Carbon\CarbonImmutable::parse($r->expires_at,'UTC')->isPast()?'EXPIRED':$r->status;}
 public static function link(string $id,string $token,bool $review=false):string{return 'https://pebisnis-v3-web-staging.up.railway.app/uji/'.($review?'review':'invoice').'/'.$id.'#token='.$token;}
}
