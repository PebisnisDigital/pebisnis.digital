-- Allow one short-lived, explicitly invited test recipient. No general sending in ENROLL.
begin;
alter table public.bp_fast_daily_config add column if not exists canary_hash text check(canary_hash is null or length(canary_hash)=64);
alter table public.bp_fast_daily_config add column if not exists canary_expires_at timestamptz;
alter table public.bp_fast_daily_config add column if not exists canary_user_id uuid references public.users(id);
grant update(canary_user_id,canary_hash) on public.bp_fast_daily_config to service_role;
commit;
