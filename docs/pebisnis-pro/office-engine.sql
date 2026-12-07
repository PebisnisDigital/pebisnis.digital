-- Internal CEO office. Apply after closing-engine.sql in staging.
begin;
create table public.pd_office_update(
 workspace_id uuid not null references public.pd_pro_settings(workspace_id),
 update_id bigint not null,
 received_at timestamptz not null default now(),
 primary key(workspace_id,update_id)
);
create table public.pd_office_notice(
 order_id uuid primary key references public.pd_pro_order(order_id),
 workspace_id uuid not null references public.pd_pro_settings(workspace_id),
 status text not null default 'CLAIMED' check(status in ('CLAIMED','SENT','REVIEW')),
 lease_token uuid not null default gen_random_uuid(),
 claimed_at timestamptz not null default now(),
 sent_at timestamptz
);
alter table public.pd_office_update enable row level security;
alter table public.pd_office_notice enable row level security;
revoke all on public.pd_office_update,public.pd_office_notice from public,anon,authenticated;
grant select,insert on public.pd_office_update to service_role;
grant select,insert,update on public.pd_office_notice to service_role;

-- A settlement-based product sales report, NOT a bank balance or profit report.
create function public.pd_office_report(p_actor uuid,p_workspace uuid,p_from timestamptz,p_to timestamptz)
returns jsonb language plpgsql stable security invoker set search_path='' as $$
declare result jsonb;
begin
 if not exists(select 1 from public.workspace_members where workspace_id=p_workspace and auth_user_id=p_actor and role='OWNER' and status='ACTIVE') then raise exception 'OWNER_REQUIRED';end if;
 if p_from is null or p_to is null or p_from>=p_to or p_to-p_from>interval '31 days' then raise exception 'INVALID_PERIOD';end if;
 with sales as (
 select p.order_id,p.expected_price_idr,
 case when r.referred_user_id is not null then 'AFFILIATE' when a.user_id is not null then 'CAMPAIGN' else 'DIRECT' end source,
 coalesce(c.commission_idr,0) commission_idr,
 coalesce(c.status,'NONE') commission_status
 from public.pd_pro_order p join public.purchase_orders o on o.id=p.order_id and o.workspace_id=p.workspace_id and o.user_id=p.buyer_id
 left join public.pd_referral r on r.referred_user_id=p.buyer_id and r.workspace_id=p.workspace_id
 left join public.pd_growth_attribution a on a.user_id=p.buyer_id and a.workspace_id=p.workspace_id
 left join public.pd_commission c on c.order_id=p.order_id and c.workspace_id=p.workspace_id
 where p.workspace_id=p_workspace and p.outcome='ACTIVATED' and p.refunded_at is null
 and o.status='PAID' and not o.is_test and not coalesce(o.gateway_is_test,false)
 and p.settled_at>=p_from and p.settled_at<p_to
 ), totals as (
 select count(*) as sales_count,coalesce(sum(expected_price_idr),0) as product_sales_idr,
 coalesce(sum(commission_idr) filter(where commission_status<>'VOID'),0) as accrued_commission_idr from sales
 ), sources as (
 select source,count(*) as sales_count,coalesce(sum(expected_price_idr),0) as product_sales_idr from sales group by source
 )
 select jsonb_build_object(
 'sales',to_jsonb(totals),'sources',coalesce((select jsonb_agg(to_jsonb(sources)) from sources),'[]'::jsonb),
 'registrations',(select count(*) from public.pd_membership where workspace_id=p_workspace and created_at>=p_from and created_at<p_to),
 'paid_out_idr',(select coalesce(sum(amount_idr),0) from public.pd_payout where workspace_id=p_workspace and status='PAID' and paid_at>=p_from and paid_at<p_to),
 'pending_commission_idr',(select coalesce(sum(commission_idr),0) from public.pd_commission where workspace_id=p_workspace and status='PENDING'),
 'available_commission_idr',(select coalesce(sum(commission_idr),0) from public.pd_commission where workspace_id=p_workspace and status='AVAILABLE'),
 'refunds_recorded_idr',(select coalesce(sum(expected_price_idr),0) from public.pd_pro_order where workspace_id=p_workspace and refunded_at>=p_from and refunded_at<p_to),
 'review_orders',(select count(*) from public.pd_pro_order where workspace_id=p_workspace and outcome='DUPLICATE_REVIEW' and refunded_at is null),
 'task_review_count',(select count(*) from public.pd_growth_task where workspace_id=p_workspace and status='REVIEW')
 ) into result from totals;
 return result;
end $$;

-- At most one notice claim per activated, non-refunded order; old orders outside
-- the 24h launch window are not replayed. No customer name or contact is returned.
create function public.pd_office_claim_notice(p_actor uuid,p_workspace uuid)
returns jsonb language plpgsql security invoker set search_path='' as $$
declare o public.pd_pro_order; n public.pd_office_notice; commission bigint;
begin
 if not exists(select 1 from public.workspace_members where workspace_id=p_workspace and auth_user_id=p_actor and role='OWNER' and status='ACTIVE') then raise exception 'OWNER_REQUIRED';end if;
 select p.* into o from public.pd_pro_order p join public.purchase_orders x on x.id=p.order_id and x.workspace_id=p.workspace_id
 where p.workspace_id=p_workspace and p.outcome='ACTIVATED' and p.refunded_at is null and p.settled_at>=now()-interval '24 hours'
 and x.status='PAID' and not x.is_test and not coalesce(x.gateway_is_test,false)
 and not exists(select 1 from public.pd_office_notice z where z.order_id=p.order_id)
 order by p.settled_at,p.order_id limit 1 for update of p skip locked;
 if not found then return null;end if;
 insert into public.pd_office_notice(order_id,workspace_id) values(o.order_id,p_workspace) on conflict(order_id) do nothing returning * into n;
 if not found then return null;end if;
 select coalesce(sum(commission_idr),0) into commission from public.pd_commission where order_id=o.order_id and workspace_id=p_workspace and status<>'VOID';
 return jsonb_build_object('order_id',o.order_id,'lease_token',n.lease_token,'amount_idr',o.expected_price_idr,'commission_idr',commission);
end $$;
create function public.pd_office_finish_notice(p_workspace uuid,p_order uuid,p_lease uuid,p_status text)
returns boolean language plpgsql security invoker set search_path='' as $$
begin
 if p_status not in ('SENT','REVIEW') then raise exception 'INVALID_STATUS';end if;
 update public.pd_office_notice set status=p_status,sent_at=case when p_status='SENT' then now() else null end
 where workspace_id=p_workspace and order_id=p_order and lease_token=p_lease and status='CLAIMED';
 return found;
end $$;
revoke all on function public.pd_office_report(uuid,uuid,timestamptz,timestamptz),public.pd_office_claim_notice(uuid,uuid),public.pd_office_finish_notice(uuid,uuid,uuid,text) from public,anon,authenticated;
grant execute on function public.pd_office_report(uuid,uuid,timestamptz,timestamptz),public.pd_office_claim_notice(uuid,uuid),public.pd_office_finish_notice(uuid,uuid,uuid,text) to service_role;
commit;
