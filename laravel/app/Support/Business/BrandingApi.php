<?php
declare(strict_types=1);
namespace App\Support\Business;
use Illuminate\Support\Facades\{Crypt,Http};
final class BrandingApi{
 private static function token(object $bot):string{
  abort_unless(BotConnection::enabled()&&BotConnection::approved((string)$bot->telegram_bot_id)&&$bot->status==='VERIFIED'&&$bot->connection_state==='CONNECTED',409);
  try{$token=Crypt::decryptString($bot->token_encrypted);}catch(\Throwable){abort(409,'Token tidak tersedia.');}
  abort_unless(BotConnectionPolicy::tokenId($token)===(string)$bot->telegram_bot_id,409);return $token;
 }
 public static function photo(object $bot,string $file):string{
  $token=self::token($bot);abort_unless(preg_match('/^[A-Za-z0-9_-]{1,512}$/D',$file),422);
  try{
   $r=Http::asJson()->withoutRedirecting()->connectTimeout(4)->timeout(8)->post('https://api.telegram.org/bot'.$token.'/getFile',['file_id'=>$file]);$j=$r->json();
   $v=$j['result']??null;$path=$v['file_path']??null;$size=$v['file_size']??null;
   if(!$r->successful()||($j['ok']??null)!==true||!is_string($path)||!preg_match('~^photos/[A-Za-z0-9_-]+\.(?:jpg|jpeg|png)$~D',$path)||!is_int($size)||$size<1||$size>2097152)throw new \RuntimeException();
   $r=Http::withoutRedirecting()->connectTimeout(4)->timeout(10)->withOptions(['stream'=>true])->get('https://api.telegram.org/file/bot'.$token.'/'.$path);
   if(!$r->successful())throw new \RuntimeException();
   $stream=$r->toPsrResponse()->getBody();$raw='';
   try{while(!$stream->eof()&&strlen($raw)<=2097152){$chunk=$stream->read(65536);if($chunk===''&&!$stream->eof())throw new \RuntimeException();$raw.=$chunk;}}finally{$stream->close();}
   if(strlen($raw)>2097152)throw new \RuntimeException();return Branding::image($raw);
  }catch(\Throwable){abort(422,'Foto Telegram tidak dapat divalidasi. Gunakan JPG atau PNG maksimal 2 MB.');}
 }
 // Explicit test-only adapter. Never reachable from web confirmation. No real remote mutation in V3.
 public static function simulate(object $bot,array $profile):array{
  abort_unless(PHP_SAPI==='cli'&&getenv('BP_BRANDING_TEST')==='1',403);
  $token=self::token($bot);
  try{
   $me=BotConnectionApi::call($token,'getMe');$info=BotConnectionApi::call($token,'getWebhookInfo');
   if(!is_array($me)||!BotConnectionPolicy::identity($me,(string)$bot->telegram_bot_id)||strcasecmp($me['username'],$bot->username)!==0||!is_array($info)||BotConnectionPolicy::health($info,(string)BotConnectionPolicy::callback((string)config('business.origin'),$bot->id))!=='CONNECTED')throw new \RuntimeException();
   $methods=['setMyName'=>['name'=>$profile['bot_name']],'setMyDescription'=>['description'=>$profile['description']],'setMyShortDescription'=>['short_description'=>$profile['short_description']]];
   if(!empty($profile['photo']))$methods['setMyProfilePhoto']=['photo'=>json_encode(['type'=>'static','photo'=>'attach://image'],JSON_THROW_ON_ERROR)];
   $done=[];
   foreach($methods as $method=>$data){
    $client=Http::withoutRedirecting()->connectTimeout(4)->timeout(8);
    if($method==='setMyProfilePhoto')$client=$client->attach('image',base64_decode($profile['photo'],true),'profile.jpg',['Content-Type'=>'image/jpeg']);else $client=$client->asJson();
    $r=$client->post('https://api.telegram.org/bot'.$token.'/'.$method,$data);
    if(!$r->successful()||$r->json('ok')!==true||$r->json('result')!==true)throw new \RuntimeException();$done[]=$method;
   }
   return $done;
  }catch(\Throwable){throw new \RuntimeException('Branding simulation not confirmed; no retry.');}
 }
}
