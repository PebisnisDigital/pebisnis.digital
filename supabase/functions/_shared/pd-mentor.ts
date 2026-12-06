// Transport adapter only. Requires an authenticated Hermes-compatible bridge configured by owner.
// The bridge must implement this JSON contract; never expose model credentials to Telegram.
export type MentorContext={goal:string;progress:string;history:{question:string;answer:string}[];lessons:{day_number:number;title:string;excerpt:string}[]};
export async function requestMentor(input:{id:string;kind:"QUESTION"|"MISSION";question:string;context:MentorContext}):Promise<string>{
 const url=Deno.env.get("PD_HERMES_BRIDGE_URL"),secret=Deno.env.get("PD_HERMES_BRIDGE_TOKEN");
 if(!url||!secret||new URL(url).protocol!=="https:")throw Error("MENTOR_BRIDGE_NOT_CONFIGURED");
 const r=await fetch(url,{method:"POST",redirect:"error",headers:{"Content-Type":"application/json",Authorization:"Bearer "+secret,"Idempotency-Key":input.id},body:JSON.stringify(input),signal:AbortSignal.timeout(20000)});
 if(!r.ok)throw Error("MENTOR_BRIDGE_FAILED");
 const raw=await r.text();
 if(raw.length>20000)throw Error("MENTOR_REPLY_TOO_LARGE");
 const output=JSON.parse(raw);
 if(typeof output.answer!=="string"||!output.answer.trim())throw Error("MENTOR_REPLY_INVALID");
 return output.answer.trim().slice(0,3000);
}
