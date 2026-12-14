// Preparation only. No actual HTTP transport, even if loaded accidentally.
export async function fencedFetch(url: string | URL, init?: RequestInit): Promise<Response> {
 const hook=(globalThis as unknown as {bpFixtureEgress?: (url:string,init?:RequestInit)=>Promise<Response>}).bpFixtureEgress;
 if(Deno.env.get("BP_NETWORK_FIXTURE_ONLY")!=="1" || Deno.env.get("SUPABASE_URL")!=="http://fixture.invalid" || Deno.env.get("SUPABASE_SERVICE_ROLE_KEY")!=="synthetic-role-key" || typeof hook!=="function")throw new Error("PROVIDER_EGRESS_LOCKED");
 return await hook(String(url),init);
}
