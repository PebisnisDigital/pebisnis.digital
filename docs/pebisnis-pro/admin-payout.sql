-- Stage after library-affiliate.sql. Manual payout only; no money transfer API.
begin;
alter table public.pd_pro_order add column refunded_at timestamptz;
alter table public.pd_pro_settings add column payout_hold_days integer not null default 14 check(payout_hold_days between 1 and 90);
create table public.pd_payout (
 order_id uuid primary key references public.pd_commission(order_id),
 workspace_id uuid not null references public.workspaces(id),
 affiliate_id uuid not null references public.users(id),
 amount_idr bigint not null check(amount_idr>0),
 status text not null default 'REQUESTED' check(status in ('REQUESTED','APPROVED','PAID','REJECTED','REVIEW')),
 requested_at timestamptz not null default now(),
 approved_at timestamptz,
 paid_at timestamptz,
 transfer_reference text unique,
 check(status<>'PAID' or (paid_at is not null and transfer_reference is not null))
);
create table public.pd_finance_audit (
 id uuid primary key default gen_random_uuid(),
 workspace_id uuid not null references public.workspaces(id),
 actor_id uuid not null,
 action text not null,
 order_id uuid,
 details jsonb not null default '{}'::jsonb,
 created_at timestamptz not null default now()
);
alter table public.pd_payout enable row level security;
alter table public.pd_finance_audit enable row level security;
revoke all on public.pd_payout,public.pd_finance_audit from public,anon,authenticated;
grant select,insert,update on public.pd_payout to service_role;
grant select,insert on public.pd_finance_audit to service_role;

-- Identity is resolved by verified Telegram handler; no bank details in bot.
create function public.pd_request_payout(p_user_id uuid,p_order_id uuid)
returns jsonb language plpgsql security invoker set search_path='' as $$
declare c public.pd_commission; p public.pd_payout;
begin
 select * into c from public.pd_commission where order_id=p_order_id and affiliate_id=p_user_id for update;
 if not found or c.status<>'AVAILABLE' or c.commission_idr<=0 then raise exception 'COMMISSION_NOT_AVAILABLE'; end if;
 insert into public.pd_payout(order_id,workspace_id,affiliate_id,amount_idr)
 values(c.order_id,c.workspace_id,c.affiliate_id,c.commission_idr)
 on conflict(order_id) do nothing;
 select * into p from public.pd_payout where order_id=c.order_id;
 return jsonb_build_object('status',p.status,'amount_idr',p.amount_idr);
end $$;
revoke all on function public.pd_request_payout(uuid,uuid) from public,anon,authenticated;
grant execute on function public.pd_request_payout(uuid,uuid) to service_role;

-- Owner authorization is repeated inside every money mutation.
create function public.pd_owner_action(p_actor uuid,p_workspace uuid,p_action text,p_order uuid,p_ref text default null)
returns jsonb language plpgsql security invoker set search_path='' as $$
declare c public.pd_commission; p public.pd_payout; s public.pd_pro_settings; o public.purchase_orders; m public.pd_pro_order;
begin
 if not exists(select 1 from public.workspace_members where workspace_id=p_workspace and auth_user_id=p_actor and role='OWNER' and status='ACTIVE')
 then raise exception 'OWNER_REQUIRED'; end if;
 select * into s from public.pd_pro_settings where workspace_id=p_workspace;
 if not found then raise exception 'WORKSPACE_NOT_CONFIGURED'; end if;
 -- Lock order mapping before commission; do not change legacy order records.
 select * into m from public.pd_pro_order where order_id=p_order and workspace_id=p_workspace for update;
 if not found then raise exception 'PRO_ORDER_NOT_FOUND'; end if;
 select * into o from public.purchase_orders where id=p_order and workspace_id=p_workspace for update;
 select * into c from public.pd_commission where order_id=p_order and workspace_id=p_workspace for update;
 select * into p from public.pd_payout where order_id=p_order and workspace_id=p_workspace for update;
 if p_action='RELEASE' then
  if m.refunded_at is not null or c.status is distinct from 'PENDING' or m.outcome is distinct from 'ACTIVATED' or o.status is distinct from 'PAID'
    or o.is_test is distinct from false or o.gateway_is_test is distinct from false
    or c.recorded_at+make_interval(days=>s.payout_hold_days)>now()
  then raise exception 'COMMISSION_NOT_RELEASABLE'; end if;
  update public.pd_commission set status='AVAILABLE' where order_id=p_order;
 elsif p_action='APPROVE' then
  if m.refunded_at is not null or p.status is distinct from 'REQUESTED' or c.status is distinct from 'AVAILABLE' or o.status is distinct from 'PAID' then raise exception 'PAYOUT_NOT_APPROVABLE'; end if;
  update public.pd_payout set status='APPROVED',approved_at=now() where order_id=p_order;
 elsif p_action='RECORD_PAID' then
  if m.refunded_at is not null or p.status is distinct from 'APPROVED' or c.status is distinct from 'AVAILABLE' or o.status is distinct from 'PAID' or nullif(btrim(p_ref),'') is null
  then raise exception 'PAYOUT_NOT_RECORDABLE'; end if;
  update public.pd_payout set status='PAID',paid_at=now(),transfer_reference=btrim(p_ref) where order_id=p_order;
  update public.pd_commission set status='PAID' where order_id=p_order;
 elsif p_action='REJECT' then
  if p.status is distinct from 'REQUESTED' then raise exception 'PAYOUT_NOT_REJECTABLE'; end if;
  update public.pd_payout set status='REJECTED' where order_id=p_order;
 elsif p_action='REFUND_REVIEW' then
  -- Owner attests that a refund/dispute was verified externally; freeze pending payouts.
  if nullif(btrim(p_ref),'') is null then raise exception 'REFUND_REFERENCE_REQUIRED'; end if;
  if m.outcome is null or m.refunded_at is not null or o.status is distinct from 'PAID' then raise exception 'REFUND_NOT_RECORDABLE'; end if;
  update public.pd_payout set status='REVIEW' where order_id=p_order and status in ('REQUESTED','APPROVED','REJECTED');
  update public.pd_commission set status='VOID' where order_id=p_order and status in ('PENDING','AVAILABLE');
  -- Paid commissions remain historical; any recovery is manual. No automatic money movement.
  -- Revoke only new PRO entitlement; legacy library entitlement is independently checked.
  if m.refunded_at is null then
   update public.pd_pro_order set refunded_at=now() where order_id=p_order;
   if m.outcome='ACTIVATED' and not exists(select 1 from public.pd_pro_order x where x.workspace_id=m.workspace_id and x.buyer_id=m.buyer_id and x.order_id<>m.order_id and x.outcome='ACTIVATED' and x.refunded_at is null) then
    update public.pd_membership set tier='FREE',upgraded_at=null,mentor_until=null where user_id=m.buyer_id and workspace_id=p_workspace;
   end if;
  end if;
 else raise exception 'INVALID_ACTION'; end if;
 insert into public.pd_finance_audit(workspace_id,actor_id,action,order_id,details)
 values(p_workspace,p_actor,p_action,p_order,jsonb_build_object('reference',p_ref,'previous_commission_status',c.status,'previous_payout_status',p.status));
 return jsonb_build_object('ok',true,'action',p_action);
end $$;
revoke all on function public.pd_owner_action(uuid,uuid,text,uuid,text) from public,anon,authenticated;
grant execute on function public.pd_owner_action(uuid,uuid,text,uuid,text) to service_role;
-- A refunded order can never regain library access when a member later repurchases.
create or replace function public.pd_library_order_allowed(p_order_id uuid)
returns boolean language sql stable security invoker set search_path='' as $$
 select exists(select 1 from public.purchase_orders o
 where o.id=p_order_id and o.status='PAID' and not o.is_test and not coalesce(o.gateway_is_test,false)
 and ((o.product_label='PEBISNIS DIGITAL TELEGRAM' and not exists(select 1 from public.pd_pro_order x where x.order_id=o.id))
 or exists(select 1 from public.pd_pro_order x join public.pd_membership m on m.user_id=x.buyer_id and m.workspace_id=x.workspace_id
 where x.order_id=o.id and x.buyer_id=o.user_id and x.workspace_id=o.workspace_id and x.outcome='ACTIVATED' and x.refunded_at is null and m.tier='PRO')));
$$;
-- Owner settings changes are audited; no automatic checkout enable.
create function public.pd_owner_settings(p_actor uuid,p_workspace uuid,p_price bigint,p_free integer,p_pro integer,p_mentor integer,p_hold integer)
returns void language plpgsql security invoker set search_path='' as $$
declare s public.pd_pro_settings;
begin
 if not exists(select 1 from public.workspace_members where workspace_id=p_workspace and auth_user_id=p_actor and role='OWNER' and status='ACTIVE') then raise exception 'OWNER_REQUIRED'; end if;
 if p_price is null or p_price not between 1000 and 100000000 or p_free is null or p_pro is null or p_free<0 or p_pro>100 or p_free>p_pro or p_mentor is null or p_mentor not between 1 and 365 or p_hold is null or p_hold not between 1 and 90 then raise exception 'INVALID_SETTINGS'; end if;
 select * into s from public.pd_pro_settings where workspace_id=p_workspace for update;
 if not found then raise exception 'WORKSPACE_NOT_CONFIGURED'; end if;
 update public.pd_pro_settings set price_idr=p_price,free_rate=p_free,pro_rate=p_pro,mentor_days=p_mentor,payout_hold_days=p_hold,updated_at=now() where workspace_id=p_workspace;
 insert into public.pd_finance_audit(workspace_id,actor_id,action,details) values(p_workspace,p_actor,'SETTINGS',jsonb_build_object('previous',to_jsonb(s),'price_idr',p_price,'free_rate',p_free,'pro_rate',p_pro,'mentor_days',p_mentor,'payout_hold_days',p_hold));
end $$;
revoke all on function public.pd_owner_settings(uuid,uuid,bigint,integer,integer,integer,integer) from public,anon,authenticated;
grant execute on function public.pd_owner_settings(uuid,uuid,bigint,integer,integer,integer,integer) to service_role;
commit;
