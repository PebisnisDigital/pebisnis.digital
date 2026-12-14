<?php
declare(strict_types=1);
namespace App\Http;
use App\Support\Business\{PilotApp,CutoverRehearsal};
final class ReleaseLanding{
 public static function commerceEnabled():bool{
  // Independent public CTA flag; never grants any V3 send/payment authority.
  return getenv('BP_RELEASE_ORIGINAL_CTA')==='1'&&getenv('BUSINESS_SEND_LIVE')==='0'&&getenv('BUSINESS_PAYMENT_LIVE')==='0'&&getenv('BP_PILOT_SEND_FREE')==='0'&&CutoverRehearsal::liveLocked()&&!PilotApp::control()->bot_id&&!PilotApp::control()->enabled&&PilotApp::inventory()===['episodes'=>365,'source'=>365];
 }
 public function page(){
  PilotApp::guard();
  return view('business.release-landing',['commerce'=>self::commerceEnabled(),'quote'=>FastWeb::call(['action'=>'public_quote'])]);
 }
}
