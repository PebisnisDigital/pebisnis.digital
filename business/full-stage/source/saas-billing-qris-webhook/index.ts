Deno.serve(() => new Response(
  JSON.stringify({ error: "SAAS_DISABLED", detail: "Fitur SaaS telah dinonaktifkan." }),
  { status: 410, headers: { "content-type": "application/json; charset=utf-8" } },
));