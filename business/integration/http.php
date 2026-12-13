<?php
declare(strict_types=1);
use App\Support\Business\SandboxPayments;
use Illuminate\Support\Facades\DB;
// Executed from the disposable app container, actual HTTP over loopback. No external network.
function req(string $path,string $method='GET',array $form=[],array &$cookies=[],array $extra=[],?string $raw=null):array{
 $headers=['Host: localhost','X-Forwarded-Proto: https','Accept: text/html'];
 if($cookies)$headers[]='Cookie: '.implode('; ',array_map(fn($k,$v)=>$k.'='.$v,array_keys($cookies),$cookies));
 $headers=array_merge($headers,$extra);
 if($method==='POST'&&$raw===null){$headers[]='Content-Type: application/x-www-form-urlencoded';$raw=http_build_query($form);}
 $ctx=stream_context_create(['http'=>['method'=>$method,'header'=>implode("\r\n",$headers),'content'=>$raw??'','ignore_errors'=>true,'follow_location'=>0,'timeout'=>15]]);
 // Use stream metadata rather than relying on the implicit response-header variable.
 $fp=@fopen('http://127.0.0.1'.$path,'rb',false,$ctx);
 if(!$fp)return [0,'',[]];
 $meta=stream_get_meta_data($fp);$h=$meta['wrapper_data']??[];$body=stream_get_contents($fp);fclose($fp);
 foreach($h as $line)if(preg_match('/^Set-Cookie:\s*([^=;]+)=([^;]*)/i',$line,$m))$cookies[$m[1]]=$m[2];
 $status=0;foreach($h as $line)if(preg_match('/^HTTP\/\S+\s+(\d{3})/',$line,$m))$status=(int)$m[1];
 echo "HTTP $method ".explode('?',$path,2)[0]." => $status\n";
 return [$status,(string)$body,$h];
}
function csrf(string $html):string{if(!preg_match('/name="_token"\s+value="([^"]+)"/',$html,$m))throw new RuntimeException('CSRF missing');return html_entity_decode($m[1],ENT_QUOTES);}
$jar=[];
for($try=0;$try<6;$try++){[$status,$html]=req('/up','GET',[],$jar);if($status===200||!in_array($status,[0,503],true))break;sleep(1);}
if($status!==200){$j=json_decode($html,true);echo 'Readiness HTTP status: '.$status.'; JSON status: '.(is_array($j)&&($j['status']??null)==='unavailable'?'unavailable':'not available')."\n";}
ck($status===200,'HTTP readiness (status '.$status.')');
[$status,$home,$homeHeaders]=req('/','GET',[],$jar);ck($status===200&&str_contains($home,'COMING')&&str_contains($home,'SOON.'),'public coming-soon home');
ck(!str_contains($home,'SUPERADMIN')&&!str_contains($home,'name="_token"'),'public home exposes no admin UI');
[$status,$style]=req('/coming-soon.css','GET',[],$jar);ck($status===200&&str_contains($style,'.cs-landing'),'public home stylesheet');
[$status]=req('/admin','GET',[],$jar);ck($status===302,'anonymous admin redirect');
[$status]=req('/sandbox/library','GET',[],$jar);ck($status===403,'anonymous library denied');
[$status,$html]=req('/login','GET',[],$jar);ck($status===200,'login renders');
[$status]=req('/login','POST',['_token'=>csrf($html),'email'=>'ci@example.invalid','password'=>getenv('BP_CI_ADMIN_PASSWORD')],$jar);ck($status===302,'HTTP admin login');
foreach(['dashboard','saya','mitra','tambah','materi','lisensi','bot','statistik','pendapatan','pembayaran','cs','scheduler','monitor','pengaturan','member','transaksi','kalender','riwayat','broadcast','followup'] as $menu){[$status,$body]=req('/admin?menu='.$menu,'GET',[],$jar);ck($status===200,'HTTP admin menu '.$menu);}
[$status]=req('/admin?menu=cs&bisnis='.$a.'&bot='.$ta.'&thread='.$t->id,'GET',[],$jar);ck($status===200,'HTTP CS history');
[$status]=req('/admin/sandbox/checkout','POST',['business_id'=>$a,'offer_id'=>$o->id,'request_id'=>uid()],$jar);ck($status===419,'HTTP CSRF enforced');
ck(class_exists(SandboxPayments::class),'HTTP payment service class available');
$buyerJar=[];$newToken=SandboxPayments::reissue($a,$order);[$status,$html]=req('/sandbox/access','GET',[],$buyerJar);ck($status===200,'magic entry page');
[$status]=req('/sandbox/access','POST',['_token'=>csrf($html),'magic_token'=>$newToken],$buyerJar);ck($status===302,'magic redemption HTTP');
[$status,$html]=req('/sandbox/library','GET',[],$buyerJar);ck($status===200&&str_contains($html,'Hak akses uji berhasil'),'library HTTP');
[$status]=req('/sandbox/library/image/1','GET',[],$buyerJar);ck($status===403,'private media denied synthetic buyer');
[$status]=req('/business/telegram/'.$ta,'POST',[],$buyerJar,['Content-Type: application/json','X-Telegram-Bot-Api-Secret-Token: '.str_repeat('x',64)],'{}');ck($status===403,'webhook bad secret rejected');
[$status]=req('/business/telegram/'.$ta,'POST',[],$buyerJar,['Content-Type: application/json','X-Telegram-Bot-Api-Secret-Token: '.$secret],json_encode(update(6,10002,'Fixture HTTP support')));ck($status===200,'authenticated synthetic webhook');
ck(DB::table('bp_cs_message')->where(['business_id'=>$a,'bot_id'=>$ta,'update_id'=>6,'direction'=>'IN'])->count()===1,'authenticated webhook stored in originating tenant');
ck(DB::table('bp_cs_message')->where(['business_id'=>$b,'update_id'=>6])->count()===0,'HTTP webhook tenant isolation');

$accessJar=[];
[$status,$html]=req('/akses','GET',[],$accessJar);ck($status===200&&str_contains($html,'Khusus pembeli'),'Original access entry');
[$status]=req('/akses','POST',['magic_token'=>str_repeat('a',64)],$accessJar);ck($status===419,'Original access CSRF');
[$status]=req('/admin/marketing/preview','POST',['_token'=>csrf($html),'kind'=>'broadcast','business_id'=>$a,'name'=>'Fixture','parts'=>'abc','interval'=>10],$accessJar);ck($status===403,'anonymous marketing denied');
[$status,$html]=req('/admin?menu=broadcast&bisnis='.$a,'GET',[],$jar);ck($status===200,'marketing preview form');
[$status]=req('/admin/marketing/preview','POST',['_token'=>csrf($html),'kind'=>'broadcast','business_id'=>$a,'name'=>'Fixture preview','parts'=>'Synthetic only','interval'=>10,'media_type'=>'NONE'],$jar);ck($status===302,'marketing preview redirect');
[$status,$html]=req('/admin?menu=broadcast&bisnis='.$a,'GET',[],$jar);ck($status===200&&str_contains($html,'Synthetic only'),'marketing preview rendered');
ck(DB::table('bp_member')->count()===0,'merger preview no real members');
