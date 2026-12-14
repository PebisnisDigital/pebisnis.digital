begin;
create table if not exists public.bp_fast_daily_config(id boolean primary key default true check(id), mode text not null default 'HOLD' check(mode in ('HOLD','ENROLL','LIVE')), updated_at timestamptz not null default now());
insert into public.bp_fast_daily_config(id,mode) values(true,'HOLD') on conflict(id) do nothing;
create table if not exists public.bp_fast_daily_subscriptions(
 user_id uuid primary key references public.users(id),workspace_id uuid not null references public.workspaces(id),chat_id bigint not null check(chat_id>0),
 state text not null check(state in ('ACTIVE','PAUSED','HOLD','COMPLETE')),next_episode integer not null default 1 check(next_episode between 1 and 366),next_at timestamptz not null default now(),consented_at timestamptz not null,updated_at timestamptz not null default now(),unique(workspace_id,chat_id));
create table if not exists public.bp_fast_daily_deliveries(
 id uuid primary key default gen_random_uuid(),user_id uuid not null references public.bp_fast_daily_subscriptions(user_id),workspace_id uuid not null references public.workspaces(id),chat_id bigint not null check(chat_id>0),episode integer not null check(episode between 1 and 365),
 state text not null default 'RESERVED' check(state in ('RESERVED','SENT','HOLD')),message_ids bigint[] not null default '{}',deleted_ids bigint[] not null default '{}',deletion_state text not null default 'NONE' check(deletion_state in ('NONE','DUE','COMPLETE','HOLD')),created_at timestamptz not null default now(),delete_at timestamptz,sent_at timestamptz,updated_at timestamptz not null default now(),unique(user_id,episode));
create index if not exists bp_fast_daily_due on public.bp_fast_daily_subscriptions(next_at) where state='ACTIVE';
create index if not exists bp_fast_daily_delete_due on public.bp_fast_daily_deliveries(delete_at) where deletion_state='DUE';
alter table public.bp_fast_daily_config enable row level security;
alter table public.bp_fast_daily_subscriptions enable row level security;
alter table public.bp_fast_daily_deliveries enable row level security;
revoke all on public.bp_fast_daily_config,public.bp_fast_daily_subscriptions,public.bp_fast_daily_deliveries from public,anon,authenticated;
grant select on public.bp_fast_daily_config to service_role;
grant select,insert,update on public.bp_fast_daily_subscriptions,public.bp_fast_daily_deliveries to service_role;
commit;