import { createClient } from "npm:@supabase/supabase-js@2.112.2";
const origin=Deno.env.get("SUPABASE_URL")??"";
function serverKey(){try{const x=JSON.parse(Deno.env.get("SUPABASE_SECRET_KEYS")??"{}");if(typeof x.default==="string")return x.default;}catch{}return Deno.env.get("SUPABASE_SERVICE_ROLE_KEY")??"";}
const db=createClient(origin,serverKey(),{auth:{persistSession:false,autoRefreshToken:false}});
const ORIGINAL="6dd76a1e-40c2-4f77-918d-3ab30af1d201";
const PRICE=100000,API="https://api.buatqris.site",SLUG="bp-fast-web-checkout";
const uuid=/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i, hash=/^[a-f0-9]{64}$/;
const json=(status:number,data:unknown)=>new Response(JSON.stringify(data),{status,headers:{"content-type":"application/json","cache-control":"no-store"}});
const hex=(b:ArrayBuffer)=>Array.from(new Uint8Array(b)).map(x=>x.toString(16).padStart(2,"0")).join("");
const sha=async(s:string)=>hex(await crypto.subtle.digest("SHA-256",new TextEncoder().encode(s)));
function eq(a:string,b:string){if(a.length!==b.length)return false;let v=0;for(let i=0;i<a.length;i++)v|=a.charCodeAt(i)^b.charCodeAt(i);return v===0;}
function integer(v:unknown){if(typeof v!=="number"&&!(typeof v==="string"&&/^[0-9]+$/.test(v)))return null;const n=Number(v);return Number.isSafeInteger(n)&&n>=0?n:null;}
function safeUrl(v:unknown){if(typeof v!=="string"||v.length>1000)return false;try{const u=new URL(v);return u.protocol==="https:"&&u.hostname==="app.buatqris.site"&&!u.username&&!u.password&&!u.port&&!u.hash;}catch{return false;}}
async function config(){const {data,error}=await db.rpc("internal_get_buatqris_configuration");if(error||!data?.enabled||!data.account_id||!data.secret_token||!data.signing_secret||!/^qris_(one|two|three|four)$/.test(data.qris_method))throw Error("GATEWAY_CONFIG");return data;}
const providerCodes=new Set(["GATEWAY_NETWORK","GATEWAY_TIMEOUT","GATEWAY_REDIRECT","GATEWAY_HTTP_401","GATEWAY_HTTP_403","GATEWAY_HTTP_400","GATEWAY_HTTP_404","GATEWAY_HTTP_422","GATEWAY_HTTP_429","GATEWAY_HTTP_5XX","GATEWAY_HTTP_OTHER","GATEWAY_INVALID_JSON","GATEWAY_REJECTED","GATEWAY_RESPONSE_SHAPE"]);
function providerCode(e:unknown){return e instanceof Error&&providerCodes.has(e.message)?e.message:"PROVIDER_OUTCOME_HOLD";}
async function provider(c:any,params:Record<string,string>){
 const body=new URLSearchParams({...params,account_id:c.account_id,secret_token:c.secret_token});
 let r:Response;
 try{r=await fetch(API,{method:"POST",redirect:"manual",headers:{"content-type":"application/x-www-form-urlencoded","accept":"application/json"},body,signal:AbortSignal.timeout(15000)});}
 catch(e){throw Error(e instanceof Error&&["TimeoutError","AbortError"].includes(e.name)?"GATEWAY_TIMEOUT":"GATEWAY_NETWORK");}
 if(r.status>=300&&r.status<400)throw Error("GATEWAY_REDIRECT");
 if(!r.ok)throw Error([400,401,403,404,422,429].includes(r.status)?"GATEWAY_HTTP_"+r.status:r.status>=500?"GATEWAY_HTTP_5XX":"GATEWAY_HTTP_OTHER");
 let x:any;try{x=await r.json();}catch{throw Error("GATEWAY_INVALID_JSON");}
 if(x?.success!==true)throw Error("GATEWAY_REJECTED");
 if(!x.data||typeof x.data!=="object"||Array.isArray(x.data))throw Error("GATEWAY_RESPONSE_SHAPE");
 return x.data;
}
async function row(access:string){const {data,error}=await db.from("bp_fast_web_orders").select("id,access_hash,mode,amount,total,provider_id,qr_url,payment_url,state,created_at,expires_at,paid_at,payment_method,transfer_bank,transfer_account,transfer_holder,buyer_name,proof_received_at").eq("access_hash",access).maybeSingle();if(error)throw Error("ORDER_READ");return data;}
function publicRow(o:any){return {id:o.id,payment_method:o.payment_method,bank:o.transfer_bank,bank_account:o.transfer_account,bank_holder:o.transfer_holder,buyer_name:o.buyer_name,proof_received:!!o.proof_received_at,mode:o.mode,amount:o.amount,total:o.total,state:o.state,expires_at:o.expires_at,qr_url:o.state==="PENDING"?o.qr_url:null,payment_url:o.state==="PENDING"?o.payment_url:null,paid:o.state==="PAID"&&o.mode==="LIVE"};}
async function setHold(id:string){await db.from("bp_fast_web_orders").update({state:"HOLD",updated_at:new Date().toISOString()}).eq("id",id).eq("state","CREATING");}
function matches(o:any,p:any){return p&&p.transaction_id===o.provider_id&&p.status==="success"&&p.is_test===(o.mode==="SANDBOX")&&integer(p.amount)===o.amount&&integer(p.total_amount)===o.total&&typeof p.paid_at==="string"&&Number.isFinite(Date.parse(p.paid_at))&&Date.parse(p.paid_at)>=Date.parse(o.created_at)-60000&&Date.parse(p.paid_at)<=Date.parse(o.expires_at)&&Date.parse(p.paid_at)<=Date.now()+60000;}
async function settle(o:any,p:any){if(!matches(o,p))return false;if(o.state==="PAID")return true;if(o.state!=="PENDING")return false;const {data,error}=await db.from("bp_fast_web_orders").update({state:"PAID",paid_at:p.paid_at,updated_at:new Date().toISOString()}).eq("id",o.id).eq("state","PENDING").eq("provider_id",o.provider_id).select("id").maybeSingle();if(error)throw Error("SETTLEMENT_WRITE");return !!data;}
Deno.serve(async req=>{
 try{
  if(req.method!=="POST")return json(405,{error:"METHOD"});
  const raw=await req.text();if(!raw||raw.length>380000)return json(400,{error:"SIZE"});
  let input:any;try{input=JSON.parse(raw);}catch{return json(400,{error:"JSON"});}
  if(!input||typeof input!=="object"||Array.isArray(input))return json(400,{error:"BODY"});
  if(raw.length>24000&&input.action!=="business_brand_save")return json(400,{error:"SIZE"});
  if(new URL(req.url).pathname.endsWith("/callback")){
   const c=await config();const supplied=(req.headers.get("x-buatqris-signature")??"").toLowerCase();
   const k=await crypto.subtle.importKey("raw",new TextEncoder().encode(c.signing_secret),{name:"HMAC",hash:"SHA-256"},false,["sign"]);
   const signature="sha256="+hex(await crypto.subtle.sign("HMAC",k,new TextEncoder().encode(raw)));
   if(!eq(supplied,signature))return json(401,{error:"SIGNATURE"});
   if(input.event!=="payment.success"||input.status!=="success")return json(200,{ok:true,ignored:true});
   if(typeof input.transaction_id!=="string"||input.transaction_id.length>128)return json(422,{error:"TRANSACTION"});
   const {data:o,error}=await db.from("bp_fast_web_orders").select("*").eq("provider_id",input.transaction_id).maybeSingle();
   if(error)return json(503,{error:"ORDER_READ"});if(!o)return json(404,{error:"ORDER_NOT_FOUND"});
   if(!matches(o,input))return json(409,{error:"PAYMENT_REVIEW"});
   // Independent status confirmation; a callback alone never grants access.
   const actual=await provider(c,{action:"api_check_status",transaction_id:o.provider_id});
   if(!matches(o,actual)||!await settle(o,actual))return json(409,{error:"PAYMENT_REVIEW"});
   return json(200,{ok:true});
  }
  const key=req.headers.get("x-bp-fast-key")??"";
  if(!hash.test(key))return json(401,{error:"UNAUTHORIZED"});
  const {data:cfg,error:cfgErr}=await db.from("bp_fast_web_config").select("key_hash,mode").eq("id",true).maybeSingle();
  if(cfgErr)return json(503,{error:"CONFIG_READ"});if(!cfg||!eq(await sha(key),cfg.key_hash))return json(403,{error:"DENIED"});
  if(input.action==="health"){
   const {error}=await db.from("bp_fast_web_orders").select("id").limit(1);if(error)return json(503,{error:"ORDER_READ"});
   if(cfg.mode!=="MANUAL")await config();return json(200,{ok:true,mode:cfg.mode,amount:PRICE,provider_verified:false});
  }
  if(input.action==="provider_probe"){
   if(cfg.mode!=="SANDBOX")return json(409,{error:"MODE_HOLD"});
   const {data:old,error}=await db.from("purchase_orders").select("gateway_transaction_id").eq("payment_gateway","BUATQRIS").eq("gateway_is_test",true).eq("status","PAID").not("gateway_transaction_id","is",null).limit(1).maybeSingle();
   if(error||!old?.gateway_transaction_id)return json(503,{error:"HISTORICAL_TEST_UNAVAILABLE"});
   try{
    const c=await config();const d=await provider(c,{action:"api_check_status",transaction_id:old.gateway_transaction_id});
    return json(200,{ok:true,read_only:true,id_matches:d.transaction_id===old.gateway_transaction_id,test_confirmed:d.is_test===true,has_amount:integer(d.amount)!==null,has_total:integer(d.total_amount)!==null,status:["pending","success","expired","failed","cancelled"].includes(d.status)?d.status:null});
   }catch(e){return json(503,{error:providerCode(e),read_only:true});}
  }
  if(input.action==="public_brand"||input.action==="public_brand_logo"){
   const num=integer(input.number??1);
   if(num!==1)return json(404,{error:"BUSINESS_NOT_FOUND"});
   const fields=input.action==="public_brand"?"name,brand_name,brand_color,brand_logo_type,bot_username,member_number,price":"brand_logo,brand_logo_type";
   const {data:b,error}=await db.from("bp_business_registry_v3").select(fields).eq("member_number",num).eq("id",ORIGINAL).eq("state","LIVE_ORIGINAL").eq("admin_enabled",true).maybeSingle();
   if(error||!b)return json(404,{error:"BUSINESS_NOT_FOUND"});
   const v=b as any;
   if(input.action==="public_brand_logo")return v.brand_logo&&v.brand_logo_type?json(200,{ok:true,logo:v.brand_logo,type:v.brand_logo_type}):json(404,{error:"NO_LOGO"});
   return json(200,{ok:true,brand:{name:v.brand_name??v.name,color:v.brand_color,has_logo:!!v.brand_logo_type,bot_username:v.bot_username,number:v.member_number,price:v.price}});
  }
  if(input.action==="partner_pilot_token"){
   if(!uuid.test(input.id??"")||input.id===ORIGINAL)return json(403,{error:"PARTNER_ONLY"});
   const {data:b,error}=await db.from("bp_business_registry_v3").select("id,bot_id,bot_username,bot_token_enc,updated_at").eq("id",input.id).eq("kind","PARTNER").eq("state","DRAFT").eq("admin_enabled",true).maybeSingle();
   return error||!b?.bot_token_enc||!b.bot_id?json(404,{error:"BOT_NOT_CONNECTED"}):json(200,{ok:true,bot:b});
  }
  if(input.action==="partner_pilot"||input.action==="partner_pilot_reply"){
   if(!input.payload||typeof input.payload!=="object"||Array.isArray(input.payload)||!uuid.test(input.payload.id??"")||input.payload.id===ORIGINAL)return json(403,{error:"PARTNER_ONLY"});
   const allowed=input.action==="partner_pilot"?["status","prepare","pilot","hold","ingest"]:["list","reserve","finish"];
   if(!allowed.includes(input.change))return json(422,{error:"ACTION"});
   const {data,error}=await db.rpc(input.action==="partner_pilot"?"bp_partner_pilot_v3":"bp_partner_pilot_reply_v3",{p_action:input.change,p:input.payload});
   return error||!data?.ok?json(409,{error:data?.error??"PILOT_HOLD"}):json(200,data);
  }
  if(input.action==="partnership"){
   if(!["quote","admin_list","configure","create","lookup","approve","cancel","onboard"].includes(input.change)||!input.payload||typeof input.payload!=="object"||Array.isArray(input.payload))return json(422,{error:"INPUT"});
   const {data,error}=await db.rpc("bp_partnership_v3",{p_action:input.change,p:input.payload});
   return error||!data?.ok?json(409,{error:data?.error??"PARTNERSHIP_HOLD"}):json(200,data);
  }
  if(input.action==="public_quote"){
   const {data:b,error}=await db.from("bp_business_registry_v3").select("price,banks,updated_at").eq("id",ORIGINAL).eq("kind","ORIGINAL").single();
   if(error||!b||cfg.mode!=="MANUAL")return json(503,{error:"SALES_HOLD"});
   return json(200,{ok:true,...b});
  }
  // All registry operations use the existing private server bridge key.
  // Laravel authorizes the selected role and tenant before calling these actions.
  if(input.action==="partner_magic"){
   if(!["issue","redeem","validate","revoke"].includes(input.change))return json(422,{error:"ACTION"});
   if(input.change!=="redeem"&&!uuid.test(input.id??""))return json(422,{error:"ID"});
   if(["issue","redeem"].includes(input.change)&&!hash.test(input.token_hash??""))return json(422,{error:"TOKEN"});
   if(input.change==="validate"&&(integer(input.epoch)===null))return json(422,{error:"SESSION"});
   const {data,error}=await db.rpc("bp_partner_magic_v3_action",{p_action:input.change,p_id:input.id??null,p_hash:input.token_hash??null,p_epoch:input.epoch??null});
   return error||!data?.ok?json(403,{error:"MAGIC_UNAVAILABLE"}):json(200,data);
  }
  const publicFields="id,kind,name,owner_name,admin_email,admin_enabled,bot_username,bot_id,price,banks,state,updated_at,created_at,member_number";
  if(input.action==="business_list"){
   const {data,error}=await db.from("bp_business_registry_v3").select(publicFields).order("kind").order("created_at");
   return error?json(503,{error:"REGISTRY_READ"}):json(200,{ok:true,businesses:data??[]});
  }
  if(input.action==="business_get"||input.action==="business_auth"){
   if(input.action==="business_get"&&!uuid.test(input.id??""))return json(422,{error:"ID"});
   let query=db.from("bp_business_registry_v3").select(publicFields+",password_hash,qris_enc").limit(1);
   if(input.action==="business_auth"){
    query=query.eq("kind","PARTNER").eq("admin_enabled",true);
    if(uuid.test(input.id??""))query=query.eq("id",input.id);
    else if(typeof input.email==="string"&&input.email.length<=190)query=query.eq("admin_email",input.email.toLowerCase().trim());
    else return json(422,{error:"IDENTITY"});
   }else query=query.eq("id",input.id);
   const {data:b,error}=await query.maybeSingle();if(error||!b)return json(404,{error:"BUSINESS_NOT_FOUND"});
   const {password_hash,qris_enc,...safe}=b as any;
   return json(200,{ok:true,business:{...safe,qris_configured:!!qris_enc},...(input.action==="business_auth"?{password_hash}:{})});
  }
  if(input.action==="business_create"){
   if(!uuid.test(input.id??"")||input.id===ORIGINAL||typeof input.name!=="string"||input.name.trim().length<2||input.name.length>100||typeof input.owner_name!=="string"||input.owner_name.trim().length<2||input.owner_name.length>100||typeof input.admin_email!=="string"||input.admin_email.length>190||!input.admin_email.includes("@")||typeof input.password_hash!=="string"||!/^\$2[aby]\$[0-9]{2}\$[./A-Za-z0-9]{53}$/.test(input.password_hash)||typeof input.bot_username!=="string"||!/^[a-z][a-z0-9_]{1,28}bot$/i.test(input.bot_username)||input.bot_username.toLowerCase()==="pebisnis_digital_bot"||typeof input.bot_id!=="string"||!/^[1-9][0-9]{5,15}$/.test(input.bot_id)||["9215947496","8610341168"].includes(input.bot_id)||typeof input.bot_token_enc!=="string"||input.bot_token_enc.length<40||input.bot_token_enc.length>4000)return json(422,{error:"BUSINESS_INPUT"});
   const {error}=await db.from("bp_business_registry_v3").insert({id:input.id,kind:"PARTNER",name:input.name.trim(),owner_name:input.owner_name.trim(),admin_email:input.admin_email.toLowerCase().trim(),password_hash:input.password_hash,bot_username:input.bot_username.toLowerCase(),bot_id:input.bot_id,bot_token_enc:input.bot_token_enc,state:"DRAFT"});
   return error?json(409,{error:"BUSINESS_CONFLICT"}):json(200,{ok:true});
  }
  if(input.action==="business_owner"){
   if(!uuid.test(input.id??"")||input.id===ORIGINAL||typeof input.owner_name!=="string"||input.owner_name.trim().length<2||input.owner_name.length>100||typeof input.admin_email!=="string"||input.admin_email.length>190||!input.admin_email.includes("@")||typeof input.admin_enabled!=="boolean"||typeof input.expected_at!=="string")return json(422,{error:"OWNER_INPUT"});
   const change:any={owner_name:input.owner_name.trim(),admin_email:input.admin_email.toLowerCase().trim(),admin_enabled:input.admin_enabled,updated_at:new Date().toISOString()};
   if(input.password_hash){if(typeof input.password_hash!=="string"||!/^\$2[aby]\$[0-9]{2}\$[./A-Za-z0-9]{53}$/.test(input.password_hash))return json(422,{error:"PASSWORD_HASH"});change.password_hash=input.password_hash;}
   const {data,error}=await db.from("bp_business_registry_v3").update(change).eq("id",input.id).eq("kind","PARTNER").eq("state","DRAFT").eq("updated_at",input.expected_at).select("id").maybeSingle();
   return error||!data?json(409,{error:"OWNER_CONFLICT"}):json(200,{ok:true});
  }
  if(input.action==="business_bot"){
   if(!uuid.test(input.id??"")||input.id===ORIGINAL||typeof input.expected_at!=="string"||typeof input.bot_username!=="string"||!/^[a-z][a-z0-9_]{1,28}bot$/i.test(input.bot_username)||input.bot_username.toLowerCase()==="pebisnis_digital_bot"||typeof input.bot_id!=="string"||!/^[1-9][0-9]{5,15}$/.test(input.bot_id)||["9215947496","8610341168"].includes(input.bot_id)||typeof input.bot_token_enc!=="string"||input.bot_token_enc.length<40||input.bot_token_enc.length>4000)return json(422,{error:"BOT_INPUT"});
   const pilot=await db.from("bp_partner_runtime_v3").select("state").eq("business_id",input.id).maybeSingle();
   if(pilot.error||["PREPARED","PILOT"].includes(pilot.data?.state??""))return json(409,{error:"PILOT_ACTIVE"});
   const {data,error}=await db.from("bp_business_registry_v3").update({bot_username:input.bot_username.toLowerCase(),bot_id:input.bot_id,bot_token_enc:input.bot_token_enc,updated_at:new Date().toISOString()}).eq("id",input.id).eq("kind","PARTNER").eq("state","DRAFT").eq("updated_at",input.expected_at).select("id").maybeSingle();
   return error||!data?json(409,{error:"BOT_CONFLICT"}):json(200,{ok:true});
  }
  if(input.action==="original_sales"){
   const {data,error}=await db.rpc("bp_original_sales_v3");
   return error||!data?.ok?json(503,{error:"SALES_READ"}):json(200,data);
  }
  if(input.action==="business_brand_get"||input.action==="business_brand_logo"){
   if(!uuid.test(input.id??""))return json(422,{error:"ID"});
   const {data:b,error}=await db.from("bp_business_registry_v3").select("name,brand_name,brand_color,brand_sender,brand_welcome,brand_logo,brand_logo_type,updated_at").eq("id",input.id).eq("admin_enabled",true).maybeSingle();
   if(error||!b)return json(404,{error:"BUSINESS_NOT_FOUND"});
   const {brand_logo,brand_logo_type,...safe}=b;
   if(input.action==="business_brand_logo")return brand_logo&&brand_logo_type?json(200,{ok:true,logo:brand_logo,type:brand_logo_type}):json(404,{error:"NO_LOGO"});
   return json(200,{ok:true,brand:{...safe,has_logo:!!brand_logo}});
  }
  if(input.action==="business_brand_save"){
   if(!uuid.test(input.id??"")||typeof input.expected_at!=="string"||!Number.isFinite(Date.parse(input.expected_at))||typeof input.brand_name!=="string"||input.brand_name.trim().length<2||input.brand_name.length>100||typeof input.brand_sender!=="string"||input.brand_sender.trim().length<2||input.brand_sender.length>100||typeof input.brand_color!=="string"||!/^#[a-fA-F0-9]{6}$/.test(input.brand_color)||typeof input.brand_welcome!=="string"||input.brand_welcome.length>1200)return json(422,{error:"BRAND_INPUT"});
   const changes:any={brand_name:input.brand_name.trim(),brand_sender:input.brand_sender.trim(),brand_color:input.brand_color.toLowerCase(),brand_welcome:input.brand_welcome.trim()||null,updated_at:new Date().toISOString()};
   if(input.remove_logo===true){changes.brand_logo=null;changes.brand_logo_type=null;}
   else if(input.logo!==undefined){
    if(typeof input.logo!=="string"||input.logo.length>349528||!["image/png","image/jpeg","image/webp"].includes(input.logo_type)||!/^[A-Za-z0-9+/]+={0,2}$/.test(input.logo))return json(422,{error:"LOGO_INPUT"});
    let rawLogo:string;try{rawLogo=atob(input.logo);}catch{return json(422,{error:"LOGO_INPUT"});}
    if(rawLogo.length>262144||rawLogo.length<12)return json(422,{error:"LOGO_SIZE"});
    const match=input.logo_type==="image/png"?rawLogo.startsWith("\x89PNG\r\n\x1a\n"):input.logo_type==="image/jpeg"?rawLogo.startsWith("\xff\xd8\xff"):rawLogo.startsWith("RIFF")&&rawLogo.slice(8,12)==="WEBP";
    if(!match)return json(422,{error:"LOGO_FORMAT"});
    changes.brand_logo=input.logo;changes.brand_logo_type=input.logo_type;
   }
   const {data,error}=await db.from("bp_business_registry_v3").update(changes).eq("id",input.id).eq("admin_enabled",true).eq("updated_at",input.expected_at).select("id").maybeSingle();
   return error||!data?json(409,{error:"BRAND_CONFLICT"}):json(200,{ok:true});
  }
  if(input.action==="business_settings"){
   if(!uuid.test(input.id??"")||typeof input.expected_at!=="string"||!Number.isFinite(Date.parse(input.expected_at)))return json(422,{error:"SETTINGS_INPUT"});
   const changes:any={updated_at:new Date().toISOString()};
   if(input.section==="payment"){
    const p=integer(input.price);
    if(p===null||p<1000||p>100000000||!input.banks||typeof input.banks!=="object"||Array.isArray(input.banks))return json(422,{error:"PAYMENT_INPUT"});
    const banks:any={};for(const [key,raw] of Object.entries(input.banks)){const b=raw as any;if(!["BCA","MANDIRI"].includes(key)||!b||typeof b.account!=="string"||!/^[0-9]{5,30}$/.test(b.account)||typeof b.holder!=="string"||b.holder.trim().length<2||b.holder.length>100)return json(422,{error:"BANK_INPUT"});banks[key]={account:b.account,holder:b.holder.trim()};}
    if(!Object.keys(banks).length)return json(422,{error:"BANK_REQUIRED"});
    if(input.id===ORIGINAL&&cfg.mode!=="MANUAL")return json(409,{error:"SALES_HOLD"});
    changes.price=p;changes.banks=banks;
   }else if(input.section==="qris"){
    if(typeof input.qris_enc!=="string"||input.qris_enc.length<40||input.qris_enc.length>8000)return json(422,{error:"QRIS_INPUT"});
    changes.qris_enc=input.qris_enc;
   }else return json(422,{error:"SECTION"});
   const {data,error}=await db.from("bp_business_registry_v3").update(changes).eq("id",input.id).eq("updated_at",input.expected_at).select("id").maybeSingle();
   return error||!data?json(409,{error:"SETTINGS_CONFLICT"}):json(200,{ok:true});
  }
  if(input.action==="partner_broadcast"){
   if(input.id!==ORIGINAL||!["list","create","cancel"].includes(input.change))return json(403,{error:"BOT_DRAFT"});
   if(input.change!=="list"&&!uuid.test(input.campaign_id??""))return json(422,{error:"CAMPAIGN"});
   if(input.change==="create"){
    if(typeof input.body!=="string"||!input.body.trim()||input.body.length>4096||!["TEXT","PHOTO","VIDEO"].includes(input.media_type)||integer(input.expected)===null)return json(422,{error:"INPUT"});
    if(input.media_type!=="TEXT"){
     try{const u=new URL(input.media_url);if(u.protocol!=="https:"||u.username||u.password||u.port||u.hash||!u.hostname.includes(".")||/^\d|^\[|(?:^|\.)(?:localhost|local|internal|test|invalid)$/.test(u.hostname)||input.body.length>1024||input.media_url.length>1000)throw Error();}catch{return json(422,{error:"MEDIA_URL"});}
    }
   }
   const {data,error}=await db.rpc("bp_original_broadcast_v3",{p_action:input.change,p_business:ORIGINAL,p_id:input.campaign_id??null,p_body:input.body??null,p_type:input.media_type??null,p_url:input.media_url??null,p_expected:input.expected??null});
   return error||!data?.ok?json(409,{error:data?.error??"BROADCAST_HOLD"}):json(200,data);
  }
  if(input.action==="business_qris_config"){
   if(!uuid.test(input.id??""))return json(422,{error:"ID"});
   const {data,error}=await db.from("bp_business_registry_v3").select("qris_enc").eq("id",input.id).eq("admin_enabled",true).maybeSingle();
   return error||!data?.qris_enc?json(404,{error:"QRIS_NOT_CONFIGURED"}):json(200,{ok:true,encrypted:data.qris_enc});
  }
  if(input.action==="original_members"){
   const page=integer(input.page??1);
   if(page===null||page<1||page>1000||!["all","active","subscribed","paid"].includes(input.filter))return json(422,{error:"FILTER"});
   const {data,error}=await db.rpc("bp_original_admin_members_v3",{p_page:page,p_filter:input.filter});
   return error||!data?.ok?json(503,{error:"MEMBERS_READ"}):json(200,data);
  }
  if(input.action==="admin_snapshot"){
   const page=integer(input.page??0);
   if(page===null||page>1000)return json(422,{error:"PAGE"});
   const {data,error}=await db.rpc("bp_fast_admin_snapshot",{p_page:page});
   if(error||!data?.ok)return json(503,{error:"ADMIN_SNAPSHOT_UNAVAILABLE"});
   return json(200,data);
  }
  if(input.action==="manual_list"){
   const {data,error}=await db.from("bp_fast_web_orders").select("id,buyer_name,transfer_bank,transfer_account,transfer_holder,amount,state,mode,created_at,proof_received_at,reviewed_at,bank_verified_reference,reporting_class,updated_at,telegram_user_id").eq("payment_method","TRANSFER").order("created_at",{ascending:false}).limit(100);
   return error?json(503,{error:"ORDER_READ"}):json(200,{ok:true,orders:data??[]});
  }
  if(input.action==="admin_order_change"){
   if(!uuid.test(input.id??"")||!["EDIT","HOLD","DELETE_TEST"].includes(input.change)||input.confirm!==true||typeof input.expected_at!=="string"||!Number.isFinite(Date.parse(input.expected_at)))return json(422,{error:"ORDER_CHANGE_INPUT"});
   const {data:r,error}=await db.rpc("bp_fast_order_admin_change",{p_id:input.id,p_action:input.change,p_expected_at:input.expected_at,p_name:typeof input.name==="string"?input.name:null,p_bank:typeof input.bank==="string"?input.bank:null});
   if(error||!r?.ok)return json(409,{error:r?.error??"ORDER_CHANGE_FAILED"});
   if(input.change!=="DELETE_TEST")return json(200,{ok:true,access_hash:r.access_hash});
   // The row is now HOLD: access is revoked and no new proof can be bound.
   // Clean storage through the supported Storage API, never delete storage metadata via SQL.
   const prefix="fast-web/"+input.id;
   const {data:files,error:listError}=await db.storage.from("payment-proofs").list(prefix,{limit:100});
   if(listError||!files||files.length>=100||files.some(x=>!x.id||typeof x.name!=="string"||!/^[A-Za-z0-9_.-]+$/.test(x.name)))return json(503,{ok:false,error:"PROOF_CLEANUP_HOLD",access_hash:r.access_hash});
   const paths=files.map(x=>prefix+"/"+x.name);
   if(r.proof_path&&(!r.proof_path.startsWith(prefix+"/")||r.proof_path.slice(prefix.length+1).includes("/")))return json(409,{ok:false,error:"PROOF_SCOPE_HOLD",access_hash:r.access_hash});
   if(paths.length){const removed=await db.storage.from("payment-proofs").remove(paths);if(removed.error)return json(503,{ok:false,error:"PROOF_CLEANUP_HOLD",access_hash:r.access_hash});}
   const recheck=await db.storage.from("payment-proofs").list(prefix,{limit:1});
   if(recheck.error||recheck.data?.length!==0)return json(503,{ok:false,error:"PROOF_CLEANUP_HOLD",access_hash:r.access_hash});
   const {data:deleted,error:delErr}=await db.from("bp_fast_web_orders").delete().eq("id",input.id).eq("payment_method","TRANSFER").eq("reporting_class","TEST").eq("state","HOLD").select("id").maybeSingle();
   return delErr||!deleted?json(409,{ok:false,error:"DELETE_HOLD",access_hash:r.access_hash}):json(200,{ok:true,deleted:true,proofs_removed:paths.length,access_hash:r.access_hash});
  }
  if(input.action==="manual_proof"||input.action==="manual_approve"){
   if(!uuid.test(input.id??""))return json(422,{error:"ORDER"});
   const {data:o,error}=await db.from("bp_fast_web_orders").select("id,mode,state,payment_method,transfer_bank,amount,proof_path,proof_received_at,reporting_class").eq("id",input.id).eq("payment_method","TRANSFER").maybeSingle();
   if(error||!o)return json(404,{error:"ORDER_NOT_FOUND"});
   if(!o.proof_path||!o.proof_received_at||!o.proof_path.startsWith("fast-web/"+o.id+"/"))return json(409,{error:"PROOF_REQUIRED"});
   if(input.action==="manual_proof"){
    const signed=await db.storage.from("payment-proofs").createSignedUrl(o.proof_path,60);
    return signed.error||!signed.data?.signedUrl?json(503,{error:"PROOF_READ"}):json(200,{ok:true,url:signed.data.signedUrl});
   }
   if(cfg.mode!=="MANUAL"||o.reporting_class!=="SALE"||o.state!=="PENDING"||o.mode!=="LIVE"||input.confirm!==true||integer(input.amount)!==o.amount||input.bank!==o.transfer_bank)return json(409,{error:"VERIFY_REQUIRED"});
   const ref=typeof input.reference==="string"?input.reference.toUpperCase().replace(/[^A-Z0-9]/g,""):"";
   if(ref.length<6||ref.length>120)return json(422,{error:"BANK_REFERENCE"});
   const now=new Date().toISOString();
   const {data:approved,error:saveError}=await db.from("bp_fast_web_orders").update({state:"PAID",paid_at:now,reviewed_at:now,bank_verified_reference:ref,updated_at:now}).eq("id",o.id).eq("state","PENDING").eq("mode","LIVE").eq("payment_method","TRANSFER").eq("reporting_class","SALE").eq("proof_path",o.proof_path).select("id").maybeSingle();
   return saveError||!approved?json(409,{error:"REVIEW_CONFLICT"}):json(200,{ok:true});
  }
  if(input.action==="manual_create"){
   if(cfg.mode!=="MANUAL"||!uuid.test(input.id??"")||!hash.test(input.access_hash??"")||!hash.test(input.proof_hash??"")||!["BCA","MANDIRI"].includes(input.bank)||typeof input.name!=="string"||input.name.trim().length<2||input.name.trim().length>100)return json(422,{error:"MANUAL_INPUT"});
   const prior=await row(input.access_hash);
   if(prior)return prior.payment_method==="TRANSFER"?json(200,{ok:true,order:publicRow(prior)}):json(409,{error:"ORDER_CONFLICT"});
   const quote=integer(input.expected_price??PRICE),revision=input.expected_at??null;
   if(quote===null||quote<1000||quote>100000000||revision!==null&&(typeof revision!=="string"||!Number.isFinite(Date.parse(revision))))return json(422,{error:"QUOTE_INPUT"});
   const {data:made,error}=await db.rpc("bp_original_manual_create_v3",{p_id:input.id,p_access:input.access_hash,p_proof:input.proof_hash,p_name:input.name.trim(),p_bank:input.bank,p_price:quote,p_revision:revision});
   if(error||!made?.ok)return json(409,{error:made?.error??"ORDER_RESERVED_NO_RETRY"});
   const created=await row(input.access_hash);return created?json(200,{ok:true,order:publicRow(created)}):json(503,{error:"ORDER_READ"});
  }
  if(!hash.test(input.access_hash??""))return json(422,{error:"ACCESS"});
  let o=await row(input.access_hash);
  if(input.action==="lookup")return o?json(200,{ok:true,order:publicRow(o)}):json(404,{error:"NOT_FOUND"});
  if(input.action==="check"){
   if(!o)return json(404,{error:"NOT_FOUND"});
   if(o.payment_method==="QRIS"&&o.state==="PENDING"&&o.provider_id){
    const c=await config();const actual=await provider(c,{action:"api_check_status",transaction_id:o.provider_id});
    if(actual.status==="success"){if(!await settle(o,actual))return json(409,{error:"PAYMENT_REVIEW"});o=await row(input.access_hash);}
   }
   return json(200,{ok:true,order:publicRow(o)});
  }
  if(input.action!=="create"||!uuid.test(input.id??""))return json(422,{error:"ACTION"});
  if(cfg.mode!=="SANDBOX"&&cfg.mode!=="LIVE")return json(503,{error:"SALES_HOLD"});
  if(input.mode!==cfg.mode)return json(409,{error:"MODE_HOLD"});
  if(o)return json(200,{ok:true,order:publicRow(o)});
  const c=await config();
  if(cfg.mode==="LIVE"&&c.mode!=="LIVE")return json(409,{error:"GATEWAY_MODE"});
  const now=new Date(),expiry=new Date(now.getTime()+30*60000);
  const {error:reserve}=await db.from("bp_fast_web_orders").insert({id:input.id,access_hash:input.access_hash,mode:cfg.mode,amount:PRICE,state:"CREATING",created_at:now.toISOString(),expires_at:expiry.toISOString()});
  if(reserve)return json(409,{error:"ORDER_RESERVED_NO_RETRY"});
  try{
   const params:Record<string,string>={action:"api_create_qris",amount:String(PRICE),description:"PEBISNIS DIGITAL WEB "+input.id,qris_method:c.qris_method,callback_url:origin+"/functions/v1/"+SLUG+"/callback"};
   if(typeof c.umkm_name==="string"&&c.umkm_name.trim())params.umkm_name=c.umkm_name.trim().slice(0,15);
   if(cfg.mode==="SANDBOX")params.test="1";
   const d=await provider(c,params);
   const total=integer(d.total_amount);
   if(typeof d.transaction_id!=="string"||!/^[A-Za-z0-9_-]{1,128}$/.test(d.transaction_id)||integer(d.amount)!==PRICE||total===null||total<PRICE||d.status!=="pending"||d.is_test!==(cfg.mode==="SANDBOX")||!safeUrl(d.qr_url)||!safeUrl(d.payment_url)){await setHold(input.id);return json(409,{error:"PROVIDER_CONTRACT_HOLD"});}
   const {error}=await db.from("bp_fast_web_orders").update({provider_id:d.transaction_id,total,qr_url:d.qr_url,payment_url:d.payment_url,state:"PENDING",updated_at:new Date().toISOString()}).eq("id",input.id).eq("state","CREATING");
   if(error){await setHold(input.id);return json(503,{error:"PROVIDER_RESULT_HOLD"});}
   o=await row(input.access_hash);return o?json(200,{ok:true,order:publicRow(o)}):json(503,{error:"ORDER_READ"});
  }catch(e){await setHold(input.id);return json(503,{error:providerCode(e)});}
 }catch{return json(503,{error:"UPSTREAM_HOLD"});}
});