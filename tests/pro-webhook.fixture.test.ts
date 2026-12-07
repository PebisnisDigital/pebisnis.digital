/// <reference lib="deno.ns" />
// Entire test stays on loopback. No production credentials or payment network.
import {createHmac} from "node:crypto";
import assert from "node:assert/strict";
Deno.test("signed QRIS PRO webhook rejects invalid events and routes verified events", async()=>{
 const secret="fixture-signature-secret";
 const order="11111111-1111-4111-8111-111111111111";
 let processed=0,settled=0;
 const server=Deno.serve({hostname:"127.0.0.1",port:0,onListen(){}},async req=>{
  const path=new URL(req.url).pathname;
  const json=(v:unknown,status=200)=>new Response(JSON.stringify(v),{status,headers:{"Content-Type":"application/json"}});
  if(path.endsWith("/rpc/internal_get_buatqris_configuration"))return json({enabled:true,signing_secret:secret});
  if(path.endsWith("/purchase_orders"))return json({id:order});
  if(path.endsWith("/pd_pro_order"))return json({order_id:order,expected_price_idr:99000});
  if(path.endsWith("/rpc/internal_process_buatqris_webhook")){
   const p=await req.json();assert.equal(p.p_amount,99000);assert.equal(p.p_is_test,false);processed++;return json({status:"PAID"});
  }
  if(path.endsWith("/rpc/pd_settle_pro_order")){
   const p=await req.json();assert.equal(p.p_order_id,order);settled++;return json({status:"ACTIVATED",replay:settled>1});
  }
  return json({message:"unexpected fixture route"},404);
 });
 try{
  Deno.env.set("SUPABASE_URL","http://127.0.0.1:"+server.addr.port);
  Deno.env.set("SUPABASE_SERVICE_ROLE_KEY","fixture-key-not-a-real-secret");
  Deno.env.delete("SUPABASE_SECRET_KEYS");
  Deno.env.set("PD_PRO_RUNTIME","true");
  const {handleBuatQrisWebhook}=await import("../supabase/functions/buatqris-webhook/handler.ts");
  const event={event:"payment.success",transaction_id:"fixture-transaction",status:"success",amount:99000,is_test:false,paid_at:"2026-12-06T12:00:00Z"};
  async function call(body:unknown,valid=true){
   const raw=JSON.stringify(body),sig="sha256="+createHmac("sha256",secret).update(raw).digest("hex");
   const r=await handleBuatQrisWebhook(new Request("http://localhost/webhook",{method:"POST",headers:{"x-buatqris-signature":valid?sig:"bad"},body:raw}));
   const data=await r.json();return {status:r.status,data};
  }
  assert.equal((await call(event,false)).status,401);
  assert.equal((await call({...event,amount:98000})).status,422);
  assert.equal((await call({...event,is_test:true})).status,422);
  assert.equal((await call({...event,is_test:undefined})).status,422);
  assert.equal((await call({...event,event:"payment.failed"})).status,422);
  assert.equal(processed,0);assert.equal(settled,0);
  assert.equal((await call(event)).status,200);
  assert.equal((await call(event)).status,200);
  assert.equal(processed,2);assert.equal(settled,2);
  // Real ledger idempotency is separately asserted in disposable SQL regression.
 }finally{
  await server.shutdown();
 }
});
