<?php
declare(strict_types=1);
namespace App\Support\Business;
final class InvitePolicy{
 public static function token():string{return 'own_'.rtrim(strtr(base64_encode(random_bytes(32)),'+/','-_'),'=');}
 public static function validToken(mixed $v):bool{return is_string($v)&&preg_match('/^own_[A-Za-z0-9_-]{43}$/D',$v)===1;}
 public static function digest(string $v):string{if(!self::validToken($v))throw new \InvalidArgumentException('Invalid invite');return hash('sha256',$v);}
 public static function actor(array $u):?array{
  $m=$u['message']??null;if(!is_array($m)||!is_int($u['update_id']??null)||$u['update_id']<0)return null;
  $from=$m['from']??null;$chat=$m['chat']??null;$text=$m['text']??null;
  if(!is_array($from)||!is_array($chat)||($chat['type']??null)!=='private'||($from['is_bot']??null)!==false||!is_int($from['id']??null)||$from['id']<=0||($chat['id']??null)!==$from['id']||!is_string($text)||!preg_match('/^\/start (own_[A-Za-z0-9_-]{43})$/D',$text,$match))return null;
  return ['user'=>$from['id'],'token'=>$match[1]];
 }
 public static function accepts(object $invite,object $bot,object $owner,int $actor,\DateTimeImmutable $now):bool{
  return $invite->business_id===$bot->business_id&&$invite->bot_id===$bot->id&&$bot->status==='VERIFIED'&&$owner->business_id===$bot->business_id&&(int)$invite->telegram_user_id===$actor&&(int)$owner->telegram_user_id===$actor&&$owner->role==='OWNER'&&$owner->revoked_at===null&&$owner->verified_at===null&&$invite->used_at===null&&$invite->revoked_at===null&&new \DateTimeImmutable($invite->expires_at,new \DateTimeZone('UTC'))>$now;
 }
}
