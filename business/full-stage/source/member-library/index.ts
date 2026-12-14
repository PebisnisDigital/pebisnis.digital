import { createClient } from "npm:@supabase/supabase-js@2.112.2";
const url = Deno.env.get("SUPABASE_URL")!;
const key = (() => { try { return JSON.parse(Deno.env.get("SUPABASE_SECRET_KEYS") || "{}").default || Deno.env.get("SUPABASE_SERVICE_ROLE_KEY"); } catch { return Deno.env.get("SUPABASE_SERVICE_ROLE_KEY"); } })();
const db = createClient(url, key!, {auth:{persistSession:false}});
const origins = new Set(["https://pebisnisdigital-sepia.vercel.app","https://prompt-viral-admin-staging.pebisnisdigital.chatgpt.site"]);
Deno.serve(async req => {
 const origin=req.headers.get("origin")||"";
 const headers={"Content-Type":"application/json","Cache-Control":"private, no-store","Vary":"Origin","Access-Control-Allow-Origin":origins.has(origin)?origin:"https://pebisnisdigital-sepia.vercel.app","Access-Control-Allow-Headers":"content-type","Access-Control-Allow-Methods":"POST, OPTIONS"};
 const respond=(body:unknown,status=200)=>new Response(JSON.stringify(body),{status,headers});
 if(req.method==="OPTIONS")return new Response(null,{status:204,headers});
 if(req.method!=="POST")return respond({error:"METHOD_NOT_ALLOWED"},405);
 if(origin&&!origins.has(origin))return respond({error:"ORIGIN_NOT_ALLOWED"},403);
 try{
   const raw=await req.text(); if(raw.length>1024)return respond({error:"INVALID_LINK"},401);
   const {token}=JSON.parse(raw);
   if(typeof token!=="string"||!/^[0-9a-f]{64}$/.test(token))return respond({error:"INVALID_LINK"},401);
   const result=await db.rpc("member_library_read",{p_token:token});
   if(result.error)return respond({error:"LIBRARY_UNAVAILABLE"},503);
   if(!Array.isArray(result.data)||!result.data.length)return respond({error:"INVALID_LINK"},401);
   const data=result.data.map(r=>{
     const first=String(r.parts?.[0]||"").replace(/<[^>]*>/g,"");
     const marker=first.match(/^(?:EPS|DAY)\s+\d+\s*(?:[·–—-]\s*|\n+)(PIKIR|PEMBELI|PRODUK|SISTEM)\b/i);
     const title=first.split("\n").map(x=>x.trim()).find(x=>x&&!/^(?:EPS|DAY)\s+\d+\s*(?:[·–—-]\s*(?:PIKIR|PEMBELI|PRODUK|SISTEM))?$/i.test(x)&&!/^(PIKIR|PEMBELI|PRODUK|SISTEM)$/i.test(x)) || r.title;
     return {...r,title,pillar:marker?.[1]?.toUpperCase()||r.pillar};
   });
   if(data.length!==365 || new Set(data.map(r=>r.day_number)).size!==365) return respond({error:"INCOMPLETE_LIBRARY"},503);
   const paths=[...new Set(data.map(r=>r.image_path).filter((p):p is string=>typeof p==="string"&&p.length>0))];
   const urls=new Map<string,string>();
   for(let i=0;i<paths.length;i+=50) {
     const signed=await db.storage.from("channel-post-images").createSignedUrls(paths.slice(i,i+50),3600);
     if(signed.error) throw Error("Image signing failed");
     for(const row of signed.data||[]) if(row.path&&row.signedUrl) urls.set(row.path,row.signedUrl);
   }
   return respond({episodes:data.map(r=>({day_number:r.day_number,title:r.title,pillar:r.pillar,parts:r.parts,image_url:urls.get(r.image_path||"")||null}))});
 }catch{return respond({error:"LIBRARY_UNAVAILABLE"},503);}
});