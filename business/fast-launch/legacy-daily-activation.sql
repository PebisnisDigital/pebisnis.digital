begin;
create table if not exists public.bp_fast_daily_legacy(
 user_id uuid primary key references public.users(id),workspace_id uuid not null references public.workspaces(id),chat_id bigint not null check(chat_id>0),
 next_episode integer not null check(next_episode between 1 and 366),mapped_progress boolean not null,prior_material boolean not null,
 invite_state text not null default 'NONE' check(invite_state in ('NONE','READY','SENDING','SENT','HOLD','SKIP')),
 invite_message_id bigint,created_at timestamptz not null default now(),updated_at timestamptz not null default now());
alter table public.bp_fast_daily_legacy enable row level security;
revoke all on public.bp_fast_daily_legacy from public,anon,authenticated;
grant select,update on public.bp_fast_daily_legacy to service_role;
create index if not exists bp_fast_daily_legacy_ready on public.bp_fast_daily_legacy(created_at) where invite_state='READY';
commit;