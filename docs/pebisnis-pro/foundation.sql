-- Additive foundation only. No existing webhook, orders, or library access changes.
-- All data is server-only; no client-facing grants or automatic payouts.
begin;
create table public.pd_pro_settings (
 workspace_id uuid primary key references public.workspaces(id),
 enabled boolean not null default false,
 price_idr bigint not null default 99000 check(price_idr > 0),
 free_rate integer not null default 20 check(free_rate between 0 and 100),
 pro_rate integer not null default 50 check(pro_rate between 0 and 100 and pro_rate >= free_rate),
 mentor_days integer not null default 30 check(mentor_days > 0),
 updated_at timestamptz not null default now()
);
create table public.pd_membership (
 user_id uuid primary key references public.users(id),
 workspace_id uuid not null references public.workspaces(id),
 tier text not null default 'FREE' check(tier in ('FREE','PRO')),
 referral_code text not null default replace(gen_random_uuid()::text,'-','') unique,
 created_at timestamptz not null default now(),
 upgraded_at timestamptz,
 unique(workspace_id,user_id),
 check((tier='FREE' and upgraded_at is null) or (tier='PRO' and upgraded_at is not null))
);
create table public.pd_referral (
 workspace_id uuid not null,
 referred_user_id uuid primary key,
 referrer_user_id uuid not null,
 created_at timestamptz not null default now(),
 foreign key(workspace_id,referred_user_id) references public.pd_membership(workspace_id,user_id),
 foreign key(workspace_id,referrer_user_id) references public.pd_membership(workspace_id,user_id),
 unique(workspace_id,referred_user_id,referrer_user_id),
 check(referred_user_id<>referrer_user_id)
);
create index pd_referral_referrer_idx on public.pd_referral(workspace_id,referrer_user_id);
-- A separate explicit mapping is required before a legacy purchase is treated as PRO.
create table public.pd_pro_order (
 order_id uuid primary key references public.purchase_orders(id),
 workspace_id uuid not null,
 buyer_id uuid not null,
 created_at timestamptz not null default now(),
 unique(order_id,workspace_id,buyer_id),
 foreign key(workspace_id,buyer_id) references public.pd_membership(workspace_id,user_id)
);
create table public.pd_commission (
 order_id uuid primary key,
 workspace_id uuid not null,
 buyer_id uuid not null,
 affiliate_id uuid not null,
 affiliate_tier text not null check(affiliate_tier in ('FREE','PRO')),
 rate integer not null check(rate between 0 and 100),
 eligible_amount_idr bigint not null check(eligible_amount_idr>0),
 commission_idr bigint generated always as (floor(eligible_amount_idr::numeric*rate/100)::bigint) stored,
 status text not null default 'PENDING' check(status in ('PENDING','AVAILABLE','PAID','VOID')),
 recorded_at timestamptz not null default now(),
 foreign key(order_id,workspace_id,buyer_id) references public.pd_pro_order(order_id,workspace_id,buyer_id),
 foreign key(workspace_id,buyer_id,affiliate_id) references public.pd_referral(workspace_id,referred_user_id,referrer_user_id),
 check(buyer_id<>affiliate_id)
);
create index pd_commission_affiliate_idx on public.pd_commission(workspace_id,affiliate_id,status);
alter table public.pd_pro_settings enable row level security;
alter table public.pd_membership enable row level security;
alter table public.pd_referral enable row level security;
alter table public.pd_pro_order enable row level security;
alter table public.pd_commission enable row level security;
revoke all on public.pd_pro_settings,public.pd_membership,public.pd_referral,public.pd_pro_order,public.pd_commission from public,anon,authenticated;
grant select,insert,update on public.pd_pro_settings,public.pd_membership,public.pd_pro_order,public.pd_commission to service_role;
grant select,insert on public.pd_referral to service_role;
-- Seed only the existing Pebisnis workspace (legacy slug, confirmed by read-only audit).
insert into public.pd_pro_settings(workspace_id)
 select id from public.workspaces where slug='prompt-viral' and status='ACTIVE'
 on conflict(workspace_id) do nothing;
-- Register a first-time account and optionally lock a valid referral in one transaction.
-- Invoker, server-only; Telegram identity must already have been authenticated by the caller.
create function public.pd_register_member(p_user_id uuid,p_referral_code text default null)
returns jsonb language plpgsql security invoker set search_path='' as $$
declare v_workspace uuid; v_referrer uuid; v_new uuid; v_code text;
begin
 select workspace_id into v_workspace from public.users where id=p_user_id;
 if v_workspace is null or not exists(select 1 from public.pd_pro_settings where workspace_id=v_workspace) then
  raise exception 'INVALID_MEMBER_OR_WORKSPACE';
 end if;
 if p_referral_code is not null and btrim(p_referral_code)<>'' then
  select user_id into v_referrer from public.pd_membership where workspace_id=v_workspace and referral_code=lower(btrim(p_referral_code)) and user_id<>p_user_id;
  if v_referrer is null then raise exception 'INVALID_REFERRAL'; end if;
 end if;
 insert into public.pd_membership(user_id,workspace_id) values(p_user_id,v_workspace)
 on conflict(user_id) do nothing returning user_id into v_new;
 if v_new is not null and v_referrer is not null then
  insert into public.pd_referral(workspace_id,referred_user_id,referrer_user_id) values(v_workspace,p_user_id,v_referrer);
 end if;
 select referral_code into v_code from public.pd_membership where user_id=p_user_id and workspace_id=v_workspace;
 if v_code is null then raise exception 'WORKSPACE_MISMATCH'; end if;
 return jsonb_build_object('referral_code',v_code,'created',v_new is not null);
end;
$$;
revoke all on function public.pd_register_member(uuid,text) from public,anon,authenticated;
grant execute on function public.pd_register_member(uuid,text) to service_role;
commit;
