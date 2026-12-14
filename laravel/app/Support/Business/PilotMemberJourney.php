<?php
declare(strict_types=1);
namespace App\Support\Business;
use Illuminate\Support\Facades\DB;
final class PilotMemberJourney{
 public static function catalog():array{
  PilotApp::guard();if(!CutoverRehearsal::liveLocked()||getenv('BP_PILOT_SEND_FREE')!=='0'||getenv('BUSINESS_PAYMENT_LIVE')!=='0'||getenv('BUSINESS_SEND_LIVE')!=='0'||PilotApp::control()->bot_id||PilotApp::control()->enabled)throw new \RuntimeException('DEMO_HOLD_REQUIRED');
  $rows=DB::table('bp_episode as e')->join('bp_episode_current as p',fn($j)=>$j->on('p.catalog_id','=','e.catalog_id')->on('p.episode','=','e.episode')->on('p.revision','=','e.revision'))->where('e.catalog_id',SingleProduct::ID)->orderBy('e.episode')->get(['e.episode','e.title','e.pillar','e.parts','e.media_sha256']);$out=[];
  foreach($rows as $r){$n=(int)$r->episode;$parts=json_decode($r->parts,true,16,JSON_THROW_ON_ERROR);if(!is_array($parts)||!$parts||!CatalogBundle::sha($r->media_sha256)||!in_array($r->pillar,['PIKIR','PEMBELI','PRODUK','SISTEM'],true))throw new \RuntimeException('CATALOG_INVALID');$out[$n]=['episode'=>$n,'title'=>$r->title,'pillar'=>$r->pillar,'parts'=>$parts,'media_sha256'=>$r->media_sha256];}
  if(array_keys($out)!==range(1,365))throw new \RuntimeException('CATALOG_INCOMPLETE');return $out;
 }
 public static function run(string $scenario):array{
  if(!in_array($scenario,['manual','qris','legacy','unpaid'],true))throw new \InvalidArgumentException('SCENARIO');
  $catalog=self::catalog();$dir=sys_get_temp_dir().'/bp-parity-'.bin2hex(random_bytes(12));if(!mkdir($dir,0700))throw new \RuntimeException('DEMO_DIR');$sign=bin2hex(random_bytes(32));$token=null;$chat=[];
  try{
   $e=new BotParityEngine($dir.'/fixture.sqlite',$catalog,$sign);$uid=BotParityEngine::FIXTURE_MIN;$e->fixture($uid,'ACTIVE',2,[1,2],$scenario==='legacy');
   $n=0;$send=function(string $text,array $extra=[])use($e,$uid,&$n,&$chat){$u=['update_id'=>++$n,'message'=>['from'=>['id'=>$uid,'is_bot'=>false],'chat'=>['id'=>$uid,'type'=>'private'],'text'=>$text]+$extra];$chat[]=['side'=>'member','text'=>$text?:'Unggah bukti transfer sintetis'];return $e->ingest($u);};
   $say=function(string $text)use(&$chat){$chat[]=['side'=>'bot','text'=>$text];};
   if($send('Halo')['result']!=='SUPPORT_REVIEW')throw new \RuntimeException('IDENTITY');$say('Halo! Member lama dikenali tanpa START ulang. Ini demo internal.');
   if($scenario==='legacy'){$r=$send('BELI');if($r['result']!=='ALREADY_PAID_NO_REBILL')throw new \RuntimeException('REBILL');$say('Kamu sudah lunas. Tidak perlu bayar lagi.');}
   elseif($scenario!=='unpaid'){
    $o=$send('BELI');if($o['result']!=='CHECKOUT_CREATED')throw new \RuntimeException('CHECKOUT');$id=$o['order'];$amount=$o['amount'];$say('Order demo dibuat: Rp'.number_format($amount,0,',','.').'. Tidak ada pembayaran sungguhan.');
    if($scenario==='manual'){
     $p=$send('',['photo'=>[['file_id'=>'synthetic-demo']]]);if($p['result']!=='PROOF_RECORDED')throw new \RuntimeException('PROOF');$say('Bukti simulasi diterima, menunggu persetujuan.');
     if($send('AKSES')['result']!=='ACCESS_DENIED')throw new \RuntimeException('PREMATURE_ACCESS');$say('Akses masih terkunci karena pembayaran belum disetujui.');
     $chat[]=['side'=>'operator','text'=>'Operator demo: setujui bukti sintetis'];$r=$e->reviewProof($id,$p['revision'],true);
    }else{$chat[]=['side'=>'operator','text'=>'Gateway mock: status PAID dengan signature sintetis'];$r=$e->mockQris($id,$amount,'PAID',hash_hmac('sha256',$id.'|'.$amount.'|PAID',$sign));}
    if($r['result']!=='ACCESS_LINK')throw new \RuntimeException('SETTLEMENT');$say('Pembayaran simulasi berhasil. Materi gratis dan follow-up pembayaran berhenti.');
   }
   $r=$send('AKSES');
   if($scenario==='unpaid'){if($r['result']!=='ACCESS_DENIED')throw new \RuntimeException('UNPAID_ACCESS');$say('Akses 365 materi hanya untuk pembeli lunas.');}
   else{if($r['result']!=='ACCESS_LINK'||!is_string($r['token']??null)||count($e->library($r['token']))!==365)throw new \RuntimeException('LIBRARY');$token=$r['token'];$say('365 materi siap dibuka. Link demo berlaku 30 menit di sesi admin ini.');}
   return ['scenario'=>$scenario,'chat'=>$chat,'token'=>$token,'actual_sent'=>0,'actual_payments'=>0];
  }finally{unset($e);foreach(glob($dir.'/*')?:[] as $p)@unlink($p);@rmdir($dir);}
 }
}
