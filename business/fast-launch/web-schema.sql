-- Additive, applied to Original project exclusively for independent web purchases.
begin;
create table if not exists public.bp_fast_web_config(id boolean primary key default true check(id), key_hash text not null check(length(key_hash)=64), mode text not null default 'HOLD' check(mode in ('HOLD','SANDBOX','LIVE')), created_at timestamptz not null default now());
create table if not exists public.bp_fast_web_orders(id uuid primary key, access_hash text not null unique check(length(access_hash)=64), mode text not null check(mode in ('SANDBOX','LIVE')), amount bigint not null check(amount=100000), total bigint, provider_id text unique, qr_url text, payment_url text, state text not null check(state in ('CREATING','PENDING','PAID','HOLD','EXPIRED')), created_at timestamptz not null default now(), expires_at timestamptz not null, paid_at timestamptz, updated_at timestamptz not null default now());
alter table public.bp_fast_web_config enable row level security;
alter table public.bp_fast_web_orders enable row level security;
revoke all on public.bp_fast_web_config,public.bp_fast_web_orders from public,anon,authenticated;
grant select on public.bp_fast_web_config to service_role;
grant select,insert,update on public.bp_fast_web_orders to service_role;
commit;
-- Key provisioned separately; never commit secrets. Provider sandbox only until acceptance.
