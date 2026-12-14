// STAGING PREPARATION ONLY. No outbound provider call exists in this module.
// Deliberately no runtime switch that can enable real delivery.
export async function fencedFetch(_url, _init) {
  throw new Error("PROVIDER_EGRESS_LOCKED");
}
export function stagingClient(actor, sign, rpc, randomNonce, now = () => Math.floor(Date.now()/1000)) {
  if (!["ORIGINAL","V3","CONTROL"].includes(actor)) throw new Error("ACTOR_DENIED");
  return async (action, fields = {}) => {
    const body = JSON.stringify({...fields, mode:"STAGING_ONLY", actor, action, ts:now(), nonce:randomNonce()});
    const response = await rpc(body, await sign(body));
    if (!response || response.mode !== "STAGING_ONLY" || response.actual_sent !== 0 || response.actual_payments !== 0) throw new Error("FENCE_UNAVAILABLE");
    return response;
  };
}
export async function originalFixtureEgress(client, epoch, job, operation, outcome="ACK") {
  const permit=await client("permit",{epoch,job,operation});
  if(permit.result!=="PERMITTED_MOCK")return permit;
  // The only transport is a fixture outcome, never the supplied provider URL.
  return await client("complete",{epoch,job,operation,outcome});
}
