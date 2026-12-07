-- Phase 2 candidate; apply only after foundation.sql in staging.
-- All RPCs are backend-only. No changes to legacy triggers or Telegram webhook.
begin;
alter table public.pd_pro_order add column expected_price_idr bigint not null check(expected_price_idr > 0);
alter table public.pd_pro_order add column settled_at timestamptz;
alter table public.pd_pro_order add column outcome text check(outcome in ('ACTIVATED','DUPLICATE_REVIEW'));
alter table public.pd_pro_order add constraint pd_settlement_pair check((settled_at is null) = (outcome is null));
alter table public.pd_membership add column mentor_until timestamptz;
-- No retroactive referral assignments: execute before exposing new referral links.
insert into public.pd_membership(user_id,workspace_id)
select u.id,u.workspace_id from public.users u join public.pd_pro_settings s on s.workspace_id=u.workspace_id
on conflict(user_id) do nothing;

-- Reserve an order atomically. Existing legacy pending orders must not be reused.
-- Bot backend must resolve the authenticated Telegram identity before calling.
create function public.pd_create_pro_order(p_user_id uuid)
returns jsonb language plpgsql security invoker set search_path='' as $$
declare m public.pd_membership; s public.pd_pro_settings; o public.purchase_orders; v_chat bigint;
begin
 select * into m from public.pd_membership where user_id=p_user_id for update;
 if not found then raise exception 'MEMBER_NOT_REGISTERED'; end if;
 if m.tier='PRO' then return jsonb_build_object('status','ALREADY_PRO'); end if;
 if exists(select 1 from public.purchase_orders po where po.workspace_id=m.workspace_id and po.user_id=m.user_id
 and po.product_label='PEBISNIS DIGITAL TELEGRAM' and po.status='PAID' and not po.is_test and not coalesce(po.gateway_is_test,false))
 then return jsonb_build_object('status','LEGACY_ENTITLEMENT_REVIEW'); end if;
 select * into s from public.pd_pro_settings where workspace_id=m.workspace_id;
 if not found or not s.enabled then raise exception 'PRO_CHECKOUT_DISABLED'; end if;
 select private_chat_id into v_chat from public.users where id=p_user_id and workspace_id=m.workspace_id;
 if v_chat is null then raise exception 'TELEGRAM_START_REQUIRED'; end if;
 if exists(select 1 from public.pd_pro_order p join public.purchase_orders po on po.id=p.order_id
  where p.buyer_id=p_user_id and p.workspace_id=m.workspace_id and p.settled_at is null and po.status='PAID')
 then return jsonb_build_object('status','PAYMENT_RECONCILIATION_REQUIRED'); end if;
 select po.* into o from public.purchase_orders po
 where po.user_id=p_user_id and po.workspace_id=m.workspace_id and po.status in ('PENDING_PAYMENT','PENDING_VERIFICATION')
 order by po.created_at desc limit 1 for update;
 if found then
  if not exists(select 1 from public.pd_pro_order p where p.order_id=o.id and p.buyer_id=p_user_id)
   then return jsonb_build_object('status','LEGACY_PENDING_REVIEW'); end if;
  return jsonb_build_object('status',o.status,'order_id',o.id,'amount_idr',o.amount_idr);
 end if;
 insert into public.purchase_orders(user_id,workspace_id,product_label,amount_idr,base_amount_idr,discount_amount_idr,unique_code_amount_idr,private_chat_id,status,source)
 values(p_user_id,m.workspace_id,'PEBISNIS.DIGITAL PRO',s.price_idr,s.price_idr,0,0,v_chat,'PENDING_PAYMENT','BOT')
 returning * into o;
 insert into public.pd_pro_order(order_id,workspace_id,buyer_id,expected_price_idr)
 values(o.id,m.workspace_id,p_user_id,s.price_idr);
 return jsonb_build_object('status','PENDING_PAYMENT','order_id',o.id,'amount_idr',s.price_idr);
end;
$$;
revoke all on function public.pd_create_pro_order(uuid) from public,anon,authenticated;
grant execute on function public.pd_create_pro_order(uuid) to service_role;

-- Only call following an authenticated gateway success; database is authoritative.
-- Explicit PRO mapping, non-test payment, exact frozen amount, verified gateway reference.
-- Lock member rows in consistent UUID order to avoid races when affiliates upgrade too.
create function public.pd_settle_pro_order(p_order_id uuid)
returns jsonb language plpgsql security invoker set search_path='' as $$
declare p public.pd_pro_order; o public.purchase_orders; s public.pd_pro_settings;
 m public.pd_membership; a public.pd_membership; v_ref uuid; v_now timestamptz; v_rate integer; v_amount bigint;
begin
 select * into p from public.pd_pro_order where order_id=p_order_id for update;
 if not found then return jsonb_build_object('status','NOT_PRO_ORDER'); end if;
 if p.settled_at is not null then return jsonb_build_object('status',p.outcome,'replay',true); end if;
 select * into o from public.purchase_orders where id=p_order_id;
 if not found or o.user_id is distinct from p.buyer_id or o.workspace_id is distinct from p.workspace_id
 then raise exception 'ORDER_MISMATCH'; end if;
 if o.status is distinct from 'PAID' or o.paid_at is null or o.is_test is distinct from false
 or o.gateway_is_test is distinct from false or lower(coalesce(o.payment_gateway,'')) <> 'buatqris'
 or lower(coalesce(o.gateway_status,'')) <> 'success'
 or coalesce(o.gateway_transaction_id,'')='' or o.payment_reference is distinct from ('BUATQRIS-'||o.gateway_transaction_id)
 or o.gateway_requested_amount_idr is distinct from p.expected_price_idr
 or o.amount_idr is distinct from p.expected_price_idr
 then raise exception 'PAYMENT_NOT_VERIFIED'; end if;
 select * into s from public.pd_pro_settings where workspace_id=p.workspace_id;
 if not found then raise exception 'PRO_SETTINGS_MISSING'; end if;
 select referrer_user_id into v_ref from public.pd_referral where workspace_id=p.workspace_id and referred_user_id=p.buyer_id;
 perform user_id from public.pd_membership where workspace_id=p.workspace_id and user_id in (p.buyer_id,v_ref) order by user_id for update;
 select * into m from public.pd_membership where user_id=p.buyer_id and workspace_id=p.workspace_id;
 v_now:=clock_timestamp();
 if m.tier='PRO' then
  update public.pd_pro_order set settled_at=v_now,outcome='DUPLICATE_REVIEW' where order_id=p_order_id;
  return jsonb_build_object('status','DUPLICATE_REVIEW');
 end if;
 update public.pd_membership set tier='PRO',upgraded_at=v_now,mentor_until=v_now+make_interval(days=>s.mentor_days) where user_id=p.buyer_id;
 if v_ref is not null then
  select * into a from public.pd_membership where user_id=v_ref and workspace_id=p.workspace_id;
  if not found then raise exception 'AFFILIATE_NOT_FOUND'; end if;
  v_rate:=case when a.tier='PRO' then s.pro_rate else s.free_rate end;
  insert into public.pd_commission(order_id,workspace_id,buyer_id,affiliate_id,affiliate_tier,rate,eligible_amount_idr)
  values(p_order_id,p.workspace_id,p.buyer_id,v_ref,a.tier,v_rate,p.expected_price_idr)
  returning commission_idr into v_amount;
 end if;
 update public.pd_pro_order set settled_at=v_now,outcome='ACTIVATED' where order_id=p_order_id;
 return jsonb_build_object('status','ACTIVATED','commission_idr',coalesce(v_amount,0));
end;
$$;
revoke all on function public.pd_settle_pro_order(uuid) from public,anon,authenticated;
grant execute on function public.pd_settle_pro_order(uuid) to service_role;
commit;
