-- Stage after foundation.sql and membership-engine.sql. Never run on production before integration tests.
begin;
-- Claim before calling the remote payment provider; unknown outcomes require reconciliation.
alter table public.pd_pro_order add column gateway_claimed_at timestamptz;
-- Existing buyers keep their previous entitlement. New PRO orders need successful settlement.
create function public.pd_library_order_allowed(p_order_id uuid)
returns boolean language sql stable security invoker set search_path='' as $$
 select exists(
 select 1 from public.purchase_orders o
 where o.id=p_order_id and o.status='PAID' and not o.is_test and not coalesce(o.gateway_is_test,false)
 and (
 (o.product_label='PEBISNIS DIGITAL TELEGRAM' and not exists(select 1 from public.pd_pro_order x where x.order_id=o.id))
 or exists(select 1 from public.pd_pro_order x join public.pd_membership m
 on m.user_id=x.buyer_id and m.workspace_id=x.workspace_id
 where x.order_id=o.id and x.buyer_id=o.user_id and x.workspace_id=o.workspace_id
 and x.outcome='ACTIVATED' and m.tier='PRO')
 ));
$$;
revoke all on function public.pd_library_order_allowed(uuid) from public,anon,authenticated;
grant execute on function public.pd_library_order_allowed(uuid) to service_role;

create or replace function public.member_library_issue(p_order_id uuid)
returns text language plpgsql security invoker set search_path='' as $$
declare t text;
begin
 if not public.pd_library_order_allowed(p_order_id) then return null; end if;
 t:=encode(extensions.gen_random_bytes(32),'hex');
 delete from public.member_library_links where order_id=p_order_id and expires_at<=now();
 insert into public.member_library_links(token_hash,order_id,expires_at)
 values(encode(extensions.digest(t,'sha256'),'hex'),p_order_id,now()+interval '30 days');
 return t;
end $$;
revoke all on function public.member_library_issue(uuid) from public,anon,authenticated;
grant execute on function public.member_library_issue(uuid) to service_role;

create or replace function public.member_library_read(p_token text)
returns table(day_number integer,title text,pillar text,parts jsonb,image_path text)
language sql stable security invoker set search_path='' as $$
 select ci.day_number::integer,coalesce(nullif(p.title,''),'EPS '||ci.day_number),
 case when upper(cp.caption) like '%PEMBELI%' then 'PEMBELI' when upper(cp.caption) like '%PRODUK%' then 'PRODUK' when upper(cp.caption) like '%SISTEM%' then 'SISTEM' else 'PIKIR' end,
 pv.parts,case when coalesce((so.metadata->>'size')::bigint,0)>0 then cp.image_path else null end
 from public.member_library_links l
 join public.purchase_orders o on o.id=l.order_id
 join public.content_365_items ci on ci.workspace_id=o.workspace_id and ci.status='ACTIVE'
 join public.channel_posts cp on cp.id=ci.source_post_id and cp.workspace_id=o.workspace_id
 join public.prompt_versions pv on pv.id=cp.prompt_version_id and pv.workspace_id=o.workspace_id
 left join public.prompts p on p.id=cp.prompt_id and p.workspace_id=o.workspace_id
 left join storage.objects so on so.bucket_id='channel-post-images' and so.name=cp.image_path
 where p_token ~ '^[0-9a-f]{64}$' and l.token_hash=encode(extensions.digest(p_token,'sha256'),'hex')
 and l.expires_at>now() and public.pd_library_order_allowed(o.id)
 order by ci.day_number;
$$;
revoke all on function public.member_library_read(text) from public,anon,authenticated;
grant execute on function public.member_library_read(text) to service_role;

-- Server-only summary. Caller must derive user ID from verified private Telegram update.
create function public.pd_affiliate_summary(p_user_id uuid)
returns jsonb language sql stable security invoker set search_path='' as $$
 select jsonb_build_object('tier',m.tier,'referral_code',m.referral_code,
 'rate',case when m.tier='PRO' then s.pro_rate else s.free_rate end,
 'price_idr',s.price_idr,'checkout_enabled',s.enabled,
 'referrals',(select count(*) from public.pd_referral r where r.workspace_id=m.workspace_id and r.referrer_user_id=m.user_id),
 'pro_referrals',(select count(*) from public.pd_referral r join public.pd_membership b on b.user_id=r.referred_user_id and b.workspace_id=r.workspace_id where r.workspace_id=m.workspace_id and r.referrer_user_id=m.user_id and b.tier='PRO'),
 'pending_idr',coalesce((select sum(c.commission_idr) from public.pd_commission c where c.workspace_id=m.workspace_id and c.affiliate_id=m.user_id and c.status='PENDING'),0),
 'available_idr',coalesce((select sum(c.commission_idr) from public.pd_commission c where c.workspace_id=m.workspace_id and c.affiliate_id=m.user_id and c.status='AVAILABLE'),0),
 'paid_idr',coalesce((select sum(c.commission_idr) from public.pd_commission c where c.workspace_id=m.workspace_id and c.affiliate_id=m.user_id and c.status='PAID'),0))
 from public.pd_membership m join public.pd_pro_settings s on s.workspace_id=m.workspace_id where m.user_id=p_user_id;
$$;
revoke all on function public.pd_affiliate_summary(uuid) from public,anon,authenticated;
grant execute on function public.pd_affiliate_summary(uuid) to service_role;
commit;
