-- Applied additive migration on Original project; no webhook/worker changes.
begin;
create table if not exists public.bp_v3_cs_bridge_config(id boolean primary key default true check(id), key_hash text not null check(length(key_hash)=64), connection_id uuid not null, enabled boolean not null default false, created_at timestamptz not null default now());
create table if not exists public.bp_v3_cs_reply_log(request_id uuid primary key, connection_id uuid not null, user_id uuid not null, chat_id bigint not null, body text not null check(length(body) between 1 and 4096), state text not null check(state in ('PENDING','SENT','FAILED','UNKNOWN')), telegram_message_id bigint, created_at timestamptz not null default now(), completed_at timestamptz);
alter table public.bp_v3_cs_bridge_config enable row level security;
alter table public.bp_v3_cs_reply_log enable row level security;
revoke all on public.bp_v3_cs_bridge_config,public.bp_v3_cs_reply_log from public,anon,authenticated;
grant select on public.bp_v3_cs_bridge_config to service_role;
grant select,insert,update on public.bp_v3_cs_reply_log to service_role;
create or replace view public.bp_v3_cs_incoming with(security_invoker=true) as
select distinct on (b.id,u.telegram_user_id,t.payload->'message'->>'message_id')
 b.id as connection_id,u.id as user_id,u.telegram_user_id as chat_id,
 coalesce(nullif(concat_ws(' ',u.first_name,u.last_name),''),nullif(u.username,''),'Pelanggan') as display_name,
 u.username, u.status::text as member_status,u.contact_status::text as contact_status,
 t.id as source_id,t.received_at as created_at,left(t.payload->'message'->>'text',4096) as body
from public.telegram_updates t
join public.workspaces w on w.id=t.workspace_id and w.slug='prompt-viral' and w.status='ACTIVE'
join public.bot_connections b on b.workspace_id=w.id and b.status='ACTIVE' and b.bot_username='pebisnis_digital_bot'
join public.users u on u.workspace_id=w.id and u.telegram_user_id::text=t.payload->'message'->'from'->>'id' and u.private_chat_id=u.telegram_user_id
where t.received_at>=b.last_verified_at and t.payload->'message'->'chat'->>'type'='private'
 and t.payload->'message'->'chat'->>'id'=t.payload->'message'->'from'->>'id'
 and coalesce(t.payload->'message'->'from'->>'is_bot','false')='false'
 and coalesce(t.payload->'message'->>'message_id','')~'^[1-9][0-9]*$'
 and length(trim(coalesce(t.payload->'message'->>'text','')))>0 and left(ltrim(t.payload->'message'->>'text'),1)<>'/'
order by b.id,u.telegram_user_id,t.payload->'message'->>'message_id',t.received_at desc;
revoke all on public.bp_v3_cs_incoming from public,anon,authenticated;
grant select on public.bp_v3_cs_incoming to service_role;
commit;
-- Provision a dedicated key out-of-band. Never commit key material.
-- Emergency stop: update public.bp_v3_cs_bridge_config set enabled=false where id=true;
