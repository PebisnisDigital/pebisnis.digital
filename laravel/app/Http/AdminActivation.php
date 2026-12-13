<?php
declare(strict_types=1);
namespace App\Http;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
final class AdminActivation{
 private static function open():bool{
  return BusinessAdmin::ready()&&config('business.admin_setup_mode')===true
   &&preg_match('/^[a-f0-9]{64}$/D',(string)config('business.admin_setup_hash'))===1
   &&ctype_digit((string)config('business.admin_setup_expiry'))&&time()<(int)config('business.admin_setup_expiry')
   &&DB::table('bp_admin_account')->where('id',1)->whereNull('activated_at')->exists();
 }
 public function form(){abort_unless(self::open(),404);return view('business.admin-activation');}
 public function activate(Request $r){
  abort_unless(self::open(),404);
  $key='bp-admin-activation';abort_if(RateLimiter::tooManyAttempts($key,8),429);RateLimiter::hit($key,300);
  $token=$r->input('setup_token');$password=$r->input('password');$confirm=$r->input('password_confirmation');
  abort_unless(is_string($token)&&preg_match('/^[a-f0-9]{64}$/D',$token)&&hash_equals((string)config('business.admin_setup_hash'),hash('sha256',$token)),403);
  if(!is_string($password)||strlen($password)<14||strlen($password)>72||str_contains($password,"\0")||!is_string($confirm)||!hash_equals($password,$confirm))return response()->view('business.admin-activation',['error'=>'Password harus 14–72 byte dan kedua isian sama.'],422);
  $email=strtolower((string)config('business.admin_email'));abort_unless(filter_var($email,FILTER_VALIDATE_EMAIL),503);
  $hash=password_hash($password,PASSWORD_BCRYPT);
  DB::transaction(function()use($email,$hash){
   $row=DB::table('bp_admin_account')->where('id',1)->lockForUpdate()->first();
   abort_unless($row&&$row->activated_at===null&&time()<(int)config('business.admin_setup_expiry'),409);
   DB::table('bp_admin_account')->where('id',1)->update(['email'=>$email,'password_hash'=>$hash,'activated_at'=>now('UTC')]);
  });
  RateLimiter::clear($key);$r->session()->invalidate();$r->session()->regenerateToken();return redirect('/login');
 }
}
