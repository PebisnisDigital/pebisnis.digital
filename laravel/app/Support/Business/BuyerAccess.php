<?php
declare(strict_types=1);
namespace App\Support\Business;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
final class BuyerAccess{
 public static function ready():bool{return DB::getSchemaBuilder()->hasTable('bp_buyer_access')&&DB::getSchemaBuilder()->hasTable('bp_invoice_buyer');}
 private static function guard():void{abort_unless(self::ready()&&RuntimeGuard::check('bp_web'),503);}
 private static function business(string $biz):object{self::guard();$b=DB::table('bp_business')->where(['id'=>$biz,'status'=>'DRAFT'])->lockForUpdate()->first();abort_unless($b,409);return $b;}
 private static function table(string $kind):string{return match($kind){'MANUAL'=>'bp_manual_invoice','QRIS'=>'bp_qris_invoice',default=>abort(422)};}
 private static function invoice(string $biz,string $kind,string $id):object{$r=DB::table(self::table($kind))->where(['business_id'=>$biz,'id'=>$id,'catalog_id'=>SingleProduct::ID])->lockForUpdate()->first();abort_unless($r,404);return $r;}
 private static function paid(string $kind,object $r):bool{return $r->access_state==='AWAITING_STAGE15'&&($kind==='MANUAL'?$r->status==='APPROVED'&&$r->reviewed_at!==null&&$r->proof_encrypted!==null:$r->status==='PAID'&&$r->paid_at!==null&&str_starts_with($r->provider_id,'MOCK-')&&$r->credit_amount!==null&&$r->admin_fee!==null&&(int)$r->credit_amount>=0&&(int)$r->admin_fee>=0&&(int)$r->credit_amount+(int)$r->admin_fee===(int)$r->amount);}
 private static function customer(object $b,string $bot,int $uid):object{
  $t=DB::table('bp_bot')->where(['business_id'=>$b->id,'id'=>$bot])->lockForUpdate()->first();$o=DB::table('bp_owner')->where(['business_id'=>$b->id,'telegram_user_id'=>$uid])->lockForUpdate()->first();
  abort_unless($t&&BotConnection::approved((string)$t->telegram_bot_id)&&BotMenu::role($t,$b,$o,$uid)==='CUSTOMER',403);return $t;
 }
 private static function audit(string $biz,string $action,?int $uid,array $data):void{DB::table('bp_audit')->insert(['business_id'=>$biz,'actor_telegram_id'=>$uid,'action'=>$action,'details'=>json_encode($data+['mode'=>'SANDBOX'],JSON_THROW_ON_ERROR)]);}
 // Called only by the authenticated private Telegram update handler.
 public static function bind(string $biz,string $bot,int $uid,string $kind,string $invoice,string $token):void{
  DB::transaction(function()use($biz,$bot,$uid,$kind,$invoice,$token){
   $b=self::business($biz);self::customer($b,$bot,$uid);$r=self::invoice($biz,$kind,$invoice);
   abort_unless(preg_match('/^[a-f0-9]{64}$/D',$token)&&hash_equals($r->token_hash,hash('sha256',$token)),403);
   $key=['business_id'=>$biz,'source_kind'=>$kind,'invoice_id'=>$invoice];$old=DB::table('bp_invoice_buyer')->where($key)->lockForUpdate()->first();
   if($old){abort_unless($old->bot_id===$bot&&(int)$old->telegram_user_id===$uid,409,'Invoice sudah dikaitkan.');return;}
   abort_unless(in_array($r->status,$kind==='MANUAL'?['WAITING_PROOF','PENDING']:['PENDING'],true)&&\Carbon\CarbonImmutable::parse($r->expires_at,'UTC')->isFuture(),409,'Kaitkan identitas sebelum pembayaran disetujui.');
   DB::table('bp_invoice_buyer')->insert($key+['bot_id'=>$bot,'telegram_user_id'=>$uid,'claimed_at'=>now('UTC')]);
   self::audit($biz,'BUYER_INVOICE_BOUND',$uid,['kind'=>$kind,'invoice_id'=>$invoice,'bot_id'=>$bot]);Notifications::member($biz,$bot,$uid);Notifications::invoice($biz,$kind,$invoice,'checkout',false);if($kind==='MANUAL'&&$r->status==='PENDING')Notifications::invoice($biz,$kind,$invoice,'proof',false);
  });
 }
 // Called in the settlement transaction; unbound legacy invoices remain awaiting reconciliation.
 public static function settled(string $biz,string $kind,string $invoice):?string{
  if(!self::ready())return null;
  return DB::transaction(function()use($biz,$kind,$invoice){
   $b=self::business($biz);$r=self::invoice($biz,$kind,$invoice);abort_unless(self::paid($kind,$r),409);
   $key=['business_id'=>$biz,'source_kind'=>$kind,'invoice_id'=>$invoice];$bind=DB::table('bp_invoice_buyer')->where($key)->lockForUpdate()->first();if(!$bind)return null;
   if($bind->access_id)return $bind->access_id;
   $who=['business_id'=>$biz,'telegram_user_id'=>$bind->telegram_user_id,'catalog_id'=>SingleProduct::ID];$g=DB::table('bp_buyer_access')->where($who)->lockForUpdate()->first();
   if(!$g){
    $id=(string)Str::uuid();DB::table('bp_buyer_access')->insert($who+['id'=>$id,'bot_id'=>$bind->bot_id,'source_kind'=>$kind,'source_invoice'=>$invoice,'status'=>'GRANTED','granted_at'=>now('UTC')]);
    self::audit($biz,'BUYER_ACCESS_GRANTED',(int)$bind->telegram_user_id,['access_id'=>$id,'invoice_id'=>$invoice,'kind'=>$kind]);
   }else{$id=$g->id;self::audit($biz,'BUYER_DUPLICATE_ACCESS_BLOCKED',(int)$bind->telegram_user_id,['access_id'=>$id,'invoice_id'=>$invoice,'kind'=>$kind]);}
   DB::table('bp_invoice_buyer')->where($key)->update(['access_id'=>$id]);DB::table('bp_member')->where(['business_id'=>$biz,'telegram_user_id'=>$bind->telegram_user_id])->update(['paid_status'=>'PAID']);CentralContent::stopPaid($biz,(int)$bind->telegram_user_id);return $id;
  });
 }
 private static function valid(object $g):bool{
  if($g->catalog_id!==SingleProduct::ID||$g->status!=='GRANTED')return false;
  if(!DB::table('bp_business')->where(['id'=>$g->business_id,'status'=>'DRAFT'])->exists())return false;
  $r=DB::table(self::table($g->source_kind))->where(['business_id'=>$g->business_id,'id'=>$g->source_invoice,'catalog_id'=>SingleProduct::ID])->first();
  return $r&&self::paid($g->source_kind,$r)&&DB::table('bp_invoice_buyer')->where(['business_id'=>$g->business_id,'source_kind'=>$g->source_kind,'invoice_id'=>$g->source_invoice,'access_id'=>$g->id,'telegram_user_id'=>$g->telegram_user_id,'bot_id'=>$g->bot_id])->exists();
 }
 public static function issue(string $biz,string $id,?string $bot=null,?int $uid=null):string{
  return DB::transaction(function()use($biz,$id,$bot,$uid){
   $b=self::business($biz);$g=DB::table('bp_buyer_access')->where(['business_id'=>$biz,'id'=>$id])->lockForUpdate()->first();abort_unless($g&&self::valid($g),409);
   if($uid!==null){abort_unless($bot!==null&&(int)$g->telegram_user_id===$uid&&$g->bot_id===$bot,403);self::customer($b,$bot,$uid);}else abort_unless($bot===null,403);
   $token=bin2hex(random_bytes(32));DB::table('bp_buyer_access')->where(['business_id'=>$biz,'id'=>$id])->update(['token_hash'=>hash('sha256',$token),'token_expires'=>now('UTC')->addMinutes(30),'used_at'=>null,'session_expires'=>null]);
   self::audit($biz,'BUYER_MAGIC_ISSUED',$uid,['access_id'=>$id,'source'=>$uid===null?'SUPERADMIN':'BUYER']);Notifications::magic($biz,$id,hash('sha256',$token));return $token;
  });
 }
 public static function revoke(string $biz,string $id):void{
  DB::transaction(function()use($biz,$id){self::business($biz);$g=DB::table('bp_buyer_access')->where(['business_id'=>$biz,'id'=>$id,'status'=>'GRANTED'])->lockForUpdate()->first();abort_unless($g,409);
   DB::table('bp_buyer_access')->where(['business_id'=>$biz,'id'=>$id])->update(['status'=>'REVOKED','revoked_at'=>now('UTC'),'token_hash'=>null,'token_expires'=>null,'session_expires'=>null]);self::audit($biz,'BUYER_ACCESS_REVOKED',null,['access_id'=>$id]);
  });
 }
 public static function redeem(string $token):?array{
  self::guard();if(!preg_match('/^[a-f0-9]{64}$/D',$token))return null;
  $hash=hash('sha256',$token);$candidate=DB::table('bp_buyer_access')->where('token_hash',$hash)->first(['business_id']);if(!$candidate)return null;
  return DB::transaction(function()use($candidate,$hash){
   self::business($candidate->business_id);$g=DB::table('bp_buyer_access')->where(['business_id'=>$candidate->business_id,'token_hash'=>$hash])->lockForUpdate()->first();
   if(!$g||!self::valid($g)||$g->used_at!==null||!$g->token_expires||!\Carbon\CarbonImmutable::parse($g->token_expires,'UTC')->isFuture())return null;
   DB::table('bp_buyer_access')->where(['business_id'=>$g->business_id,'id'=>$g->id])->update(['used_at'=>now('UTC'),'session_expires'=>now('UTC')->addHours(24)]);
   self::audit($g->business_id,'BUYER_MAGIC_REDEEMED',(int)$g->telegram_user_id,['access_id'=>$g->id]);return ['business_id'=>$g->business_id,'id'=>$g->id,'grant_hash'=>$hash];
  });
 }
 public static function library(array $grant):?object{
  self::guard();foreach(['business_id','id','grant_hash'] as $k)if(!is_string($grant[$k]??null))return null;
  $g=DB::table('bp_buyer_access')->where(['business_id'=>$grant['business_id'],'id'=>$grant['id']])->first();
  if(!$g||!self::valid($g)||!$g->used_at||!$g->session_expires||!$g->token_hash||!hash_equals($g->token_hash,$grant['grant_hash'])||!\Carbon\CarbonImmutable::parse($g->session_expires,'UTC')->isFuture())return null;
  return DB::table('bp_catalog')->where('id',SingleProduct::ID)->first(['title','expected_episodes']);
 }
 public static function rows(string $biz):object{self::guard();return DB::table('bp_buyer_access')->where('business_id',$biz)->orderByDesc('granted_at')->limit(100)->get(['id','bot_id','telegram_user_id','status','source_kind','source_invoice','granted_at','revoked_at']);}
 public static function link(string $token):string{return 'https://pebisnis-v3-web-staging.up.railway.app/akses?redeem=1#token='.$token;}
 public static function previewLink(string $biz,string $bot,int $uid,array $payload):?string{
  if(!is_string($payload['magic_encrypted']??null))return null;
  try{
   $p=json_decode(\Illuminate\Support\Facades\Crypt::decryptString($payload['magic_encrypted']),true,16,JSON_THROW_ON_ERROR);
   if(($p['business']??null)!==$biz||($p['bot']??null)!==$bot||($p['uid']??null)!==$uid||!is_string($p['id']??null)||!is_string($p['token']??null))return null;
   $g=DB::table('bp_buyer_access')->where(['business_id'=>$biz,'bot_id'=>$bot,'telegram_user_id'=>$uid,'id'=>$p['id']])->first();
   if(!$g||!self::valid($g)||$g->used_at!==null||!$g->token_hash||!hash_equals($g->token_hash,hash('sha256',$p['token']))||!$g->token_expires||!\Carbon\CarbonImmutable::parse($g->token_expires,'UTC')->isFuture())return null;
   return self::link($p['token']);
  }catch(\Throwable){return null;}
 }
 public static function receive(string $bot,string $secret,array $u):bool{
  $m=$u['message']??null;$raw=$m['text']??null;$cb=$u['callback_query']??null;$isCb=($cb['data']??null)==='bp:c:access';
  if(!$isCb&&(!is_string($raw)||!preg_match('/^\/(?:klaim|akses)(?: |$)/D',$raw)))return false;
  if(!self::ready()||!MenuPreview::enabled())return true;
  $f=$isCb?($cb['from']??null):($m['from']??null);$msg=$isCb?($cb['message']??null):$m;$uid=$f['id']??null;$update=$u['update_id']??null;
  if(!is_int($uid)||$uid<=0||!is_int($update)||$update<0||($f['is_bot']??null)!==false||($msg['chat']['type']??null)!=='private'||($msg['chat']['id']??null)!==$uid)return true;
  try{DB::transaction(function()use($bot,$secret,$raw,$uid,$update,$isCb,$msg){
   $t=DB::table('bp_bot')->where('id',$bot)->first(['business_id']);if(!$t)return;
   $b=self::business($t->business_id);$t=self::customer($b,$bot,$uid);
   if(!BotConnectionPolicy::secretMatches($t->webhook_secret_hash,$secret))return;
   if($isCb&&(($msg['from']['id']??null)!==(int)$t->telegram_bot_id||($msg['from']['is_bot']??null)!==true))return;
   $key=['business_id'=>$b->id,'bot_id'=>$bot,'mode'=>'CUSTOMER'];$prev=DB::table('bp_menu_preview')->where($key)->lockForUpdate()->first();
   if($prev&&(int)$prev->update_id>=$update&&\Carbon\CarbonImmutable::parse($prev->updated_at,'UTC')->gt(now('UTC')->subDays(7)))return;
   $encrypted=null;$text='Kaitkan invoice pribadi sebelum lunas: /klaim MANUAL atau QRIS ID-INVOICE TOKEN. Jangan kirim ke grup.';
   if(!$isCb&&preg_match('/^\/klaim (MANUAL|QRIS) ([a-f0-9-]{36}) ([a-f0-9]{64})$/D',$raw,$p)&&Str::isUuid($p[2])){
    self::bind($b->id,$bot,$uid,$p[1],$p[2],$p[3]);$text='Invoice terhubung ke akun Telegram Anda. Setelah pembayaran uji disetujui, buka Akses Materi Saya.';
   }elseif($isCb||$raw==='/akses'){
    $g=DB::table('bp_buyer_access')->where(['business_id'=>$b->id,'bot_id'=>$bot,'telegram_user_id'=>$uid,'catalog_id'=>SingleProduct::ID,'status'=>'GRANTED'])->first();
    if($g){
     $token=self::issue($b->id,$g->id,$bot,$uid);
     $encrypted=\Illuminate\Support\Facades\Crypt::encryptString(json_encode(['business'=>$b->id,'bot'=>$bot,'uid'=>$uid,'id'=>$g->id,'token'=>$token],JSON_THROW_ON_ERROR));
     $text='Magic Link uji pribadi (30 menit, sekali pakai). Link tersedia pada preview Superadmin.';
    }else $text='Belum ada hak akses aktif pada bot ini. Hubungi admin jika pembayaran sudah disetujui.';
   }
   DB::table('bp_menu_preview')->updateOrInsert($key,['actor_telegram_id'=>$uid,'update_id'=>$update,'menu'=>'access','payload'=>json_encode(['text'=>"PREVIEW — PENGIRIMAN OFF\n".$text,'reply_markup'=>BotMenu::keyboard('CUSTOMER','access')]+($encrypted!==null?['magic_encrypted'=>$encrypted]:[]),JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),'updated_at'=>now('UTC')]);
  });}catch(\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e){}
  return true;
 }
}
