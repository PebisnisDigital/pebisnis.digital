'use strict';
function reconcile(rows) {
 const source = "bfcf9177-45eb-4101-8050-ce9215173187";
 const uidSet = new Set(), sourceSet = new Set(), ordersSet = new Set(), claimsSet = new Set();
 const count={members:0,blocked:0,paid_candidates:0,real_paid_orders:0,real_paid_amount:0,test_paid_orders:0,cancelled_orders:0,mapped_members:0,gap_members:0,unknown_members:0,marketing_explicit:0};
 const plan=[];
 const id = v => typeof v==="string" && /^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i.test(v);
 const require = (ok,msg)=>{if(!ok)throw new Error(msg)};
 require(Array.isArray(rows)&&rows.length>0,"snapshot empty");
 const snap=rows[0].snapshot_at;require(typeof snap==="string"&&Number.isFinite(Date.parse(snap)),"snapshot timestamp missing");
 for(const row of rows){
  require(row.workspace_id===source&&row.snapshot_at===snap,"foreign workspace or mixed snapshot");
  require(id(row.source_member_id)&&!sourceSet.has(row.source_member_id),"duplicate source member");sourceSet.add(row.source_member_id);
  require(typeof row.telegram_user_id==="string"&&/^[1-9][0-9]{0,15}$/.test(row.telegram_user_id)&&row.private_chat_id===row.telegram_user_id&&!uidSet.has(row.telegram_user_id),"invalid or duplicate Telegram identity");uidSet.add(row.telegram_user_id);
  require(Array.isArray(row.orders)&&Array.isArray(row.claims),"evidence missing");
  let paid=false;const episodes=new Set();let unmapped=0;
  for(const o of row.orders){
   require(id(o.id)&&!ordersSet.has(o.id)&&o.chat_matches===true&&Number.isSafeInteger(o.amount_idr)&&o.amount_idr>=0,"order conflict");ordersSet.add(o.id);
   if(o.status==="PAID"){
    if(o.is_test===true||o.gateway_is_test===true)count.test_paid_orders++;
    else {
     require(o.is_test===false&&o.gateway_is_test===false&&typeof o.paid_at==="string"&&Number.isFinite(Date.parse(o.paid_at))&&o.product_label==="PEBISNIS DIGITAL TELEGRAM"&&o.amount_idr>0,"paid record requires review");
     count.real_paid_orders++;count.real_paid_amount+=o.amount_idr;paid=true;
    }
   }else if(o.status==="CANCELLED")count.cancelled_orders++;
  }
  for(const c of row.claims){
   require(id(c.id)&&!claimsSet.has(c.id),"claim conflict");claimsSet.add(c.id);
   if(c.status==="DELIVERED"&&typeof c.delivered_at==="string"&&Number.isFinite(Date.parse(c.delivered_at))){
    if(Number.isInteger(c.episode)&&c.episode>=1&&c.episode<=365)episodes.add(c.episode);else unmapped++;
   }
  }
  const sorted=[...episodes].sort((a,b)=>a-b);let contiguous=0;while(episodes.has(contiguous+1))contiguous++;
  const blocked=row.user_status==="BLOCKED"||row.contact_status==="BLOCKED";
  const marketing=row.marketing_subscribed===true&&!row.marketing_opted_out_at&&!blocked;
  count.members++;if(blocked)count.blocked++;if(paid)count.paid_candidates++;if(marketing)count.marketing_explicit++;
  if(sorted.length)count.mapped_members++;else count.unknown_members++;if(sorted.length&&contiguous!==sorted[sorted.length-1])count.gap_members++;
  plan.push({source_member_id:row.source_member_id,telegram_user_id:row.telegram_user_id,status:blocked?"BLOCKED":"HOLD",payment:paid?"LEGACY_PAID_REVIEW":"UNVERIFIED",marketing_evidence:marketing?"EXPLICIT_RECORD":"NONE_OR_OPTOUT",daily_consent:false,progress_origin:sorted.length?"CLAIM_HISTORY_ONLY":"UNKNOWN",last_contiguous_claim:contiguous,claimed_episodes:sorted,unmapped_claims:unmapped,send_eligible:false});
 }
 return {snapshot_at:snap,counts:count,plan};
}
function simulateCutover(s) {
 if(s.originalSender && s.pilotSender)throw new Error("dual sender");
 if(s.pilotSender && (!s.snapshotReconciled || !s.oldJobsDrained || !s.webhookVerified || !s.backupVerified || !s.pilotParity || s.unresolvedOrders || s.unresolvedUpdates))throw new Error("cutover prerequisites missing");
 return {originalSender:!!s.originalSender,pilotSender:!!s.pilotSender,webhook:s.webhookVerified?"VERIFIED":"UNCHANGED_OR_UNKNOWN",paymentLive:false};
}
module.exports={reconcile,simulateCutover};
