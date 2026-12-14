<?php
declare(strict_types=1);
namespace App\Http;
use App\Support\Business\{PilotApp,CutoverRehearsal};
final class ReleaseLanding{
 public static function commerceEnabled():bool{
  // Independent public CTA flag; never grants any V3 send/payment authority.
  return getenv('BP_RELEASE_ORIGINAL_CTA')==='1'&&getenv('BUSINESS_SEND_LIVE')==='0'&&getenv('BUSINESS_PAYMENT_LIVE')==='0'&&getenv('BP_PILOT_SEND_FREE')==='0'&&CutoverRehearsal::liveLocked()&&!PilotApp::control()->bot_id&&!PilotApp::control()->enabled&&PilotApp::inventory()===['episodes'=>365,'source'=>365];
 }
 private static function brand(int $number):array{
  $r=FastWeb::call(['action'=>'public_brand','number'=>$number]);return ($r['ok']??false)&&is_array($r['brand']??null)?$r['brand']:[];
 }
 public static function themeResponse(string $color){
  if(!preg_match('/^#[0-9a-fA-F]{6}$/D',$color))$color='#171717';
  return response('.nav{border-top:6px solid '.$color.'}.art{border:8px solid '.$color.'}.buyer{border-left:5px solid '.$color.'}',200,['Content-Type'=>'text/css; charset=UTF-8','Cache-Control'=>'private, no-store']);
 }
 public function partner(string $number){
  PilotApp::guard();$b=self::brand((int)$number);abort_unless($b,404);
  return view('business.release-landing',['commerce'=>self::commerceEnabled(),'quote'=>FastWeb::call(['action'=>'public_quote']),'brand'=>$b,'preview'=>false,'home'=>'/bisnis/'.$number,'theme'=>'/bisnis/'.$number.'/theme.css','logoUrl'=>'/bisnis/'.$number.'/logo']);
 }
 public function theme(string $number){PilotApp::guard();$b=self::brand((int)$number);abort_unless($b,404);return self::themeResponse($b['color']??'#171717');}
 public function logo(string $number){
  PilotApp::guard();$r=FastWeb::call(['action'=>'public_brand_logo','number'=>(int)$number]);$raw=is_string($r['logo']??null)?base64_decode($r['logo'],true):false;$mime=$r['type']??'';
  abort_unless(($r['ok']??false)===true&&is_string($raw)&&strlen($raw)<=262144&&in_array($mime,['image/png','image/jpeg','image/webp'],true),404);
  return response($raw,200,['Content-Type'=>$mime,'Cache-Control'=>'no-store','X-Content-Type-Options'=>'nosniff']);
 }
 public function page(){
  PilotApp::guard();
  $b=self::brand(1)?:['name'=>'PEBISNIS.DIGITAL','color'=>'#171717','has_logo'=>false,'bot_username'=>'pebisnis_digital_bot','number'=>1];
  return view('business.release-landing',['commerce'=>self::commerceEnabled(),'quote'=>FastWeb::call(['action'=>'public_quote']),'brand'=>$b,'preview'=>false,'home'=>'/','theme'=>'/bisnis/001/theme.css','logoUrl'=>'/bisnis/001/logo']);
 }
}
