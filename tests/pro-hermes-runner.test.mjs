import test from "node:test";
import assert from "node:assert/strict";
import {runOne,roles} from "../scripts/pebisnis-pro/hermes-runner.mjs";
const id="11111111-1111-4111-8111-111111111111",lease="22222222-2222-4222-8222-222222222222";
const options={queueUrl:"https://queue.invalid",queueToken:"q".repeat(32),bridgeUrl:"https://bridge.invalid",bridgeToken:"b".repeat(32)};
const response=(value,status=200)=>new Response(JSON.stringify(value),{status});
test("six role runners route one isolated draft into review",async()=>{
 for(const role of roles){
  let calls=[];
  const result=await runOne({...options,role,fetcher:async(url,init)=>{
   const b=JSON.parse(init.body);calls.push({url,b,headers:init.headers});
   if(b.action==="claim")return response({task:{id,lease_token:lease,agent:role,brief:"Buat draft edukasi"}});
   if(url.startsWith(options.bridgeUrl)){assert.equal(b.mode,"DRAFT_ONLY");assert.equal(b.role,role);assert.ok(!JSON.stringify(b).includes(lease));assert.equal(init.headers.Authorization,"Bearer "+options.bridgeToken);return response({draft:"Contoh draft simulasi"});}
   assert.equal(b.action,"complete");assert.equal(b.lease_token,lease);assert.equal(b.failed,false);assert.equal(b.result.draft,"Contoh draft simulasi");return response({ok:true});
  }});
  assert.equal(result.status,"REVIEW");assert.equal(calls.length,3);assert.equal(calls[0].headers["x-pd-agent"],role);assert.equal(calls[2].headers.Authorization,"Bearer "+options.queueToken);
 }
});
test("empty queue never calls AI",async()=>{
 let n=0;const r=await runOne({...options,role:"HUNTER",fetcher:async()=>{n++;return response({task:null});}});assert.equal(n,1);assert.equal(r.status,"IDLE");
});
test("cross-role task rejected before bridge",async()=>{
 let n=0;await assert.rejects(runOne({...options,role:"HUNTER",fetcher:async()=>{n++;return response({task:{id,lease_token:lease,agent:"MANAGER",brief:"x"}});}}),/INVALID_TASK/);assert.equal(n,1);
});
test("bridge failure is recorded once, no automatic retry",async()=>{
 let n=0;const r=await runOne({...options,role:"CLOSER",fetcher:async(url,init)=>{n++;const b=JSON.parse(init.body);if(b.action==="claim")return response({task:{id,lease_token:lease,agent:"CLOSER",brief:"x"}});if(url.startsWith(options.bridgeUrl))return response({},503);assert.equal(b.failed,true);assert.equal(b.result.error,"BRIDGE_REVIEW_REQUIRED");return response({ok:true});}});assert.equal(r.status,"FAILED");assert.equal(n,3);
});
test("invalid configuration fails before network",async()=>{
 await assert.rejects(runOne({...options,role:"UNKNOWN",fetcher:async()=>{throw Error("unexpected network");}}),/INVALID_ROLE/);
 await assert.rejects(runOne({...options,role:"HUNTER",bridgeUrl:"http://bridge.invalid"}),/HTTPS_REQUIRED/);
 await assert.rejects(runOne({...options,role:"HUNTER",bridgeToken:options.queueToken}),/SEPARATE_TOKENS_REQUIRED/);
});
