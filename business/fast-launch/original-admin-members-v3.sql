CREATE OR REPLACE FUNCTION public.bp_original_admin_members_v3(p_page integer, p_filter text)
 RETURNS jsonb
 LANGUAGE plpgsql
 STABLE
 SET search_path TO 'pg_catalog', 'public'
AS $function$
declare wid uuid; result jsonb; total integer; rows jsonb;
begin
 select id into wid from public.workspaces where slug='prompt-viral' and status='ACTIVE';
 if p_filter not in ('all','active','subscribed','paid') or p_filter is null or p_page not between 1 and 1000 then return jsonb_build_object('ok',false); end if;
 if wid is null then return jsonb_build_object('ok',false); end if;
 select count(*) into total from public.users where workspace_id=wid;
 select jsonb_build_object('ok',true,'members',total,'subscribers',(select count(*) from public.bp_fast_daily_subscriptions where workspace_id=wid and state='ACTIVE'),'daily_mode',(select mode from public.bp_fast_daily_config where id=true),'sent',(select count(*) from public.bp_fast_daily_deliveries where workspace_id=wid and state='SENT'),'deletion_due',(select count(*) from public.bp_fast_daily_deliveries where workspace_id=wid and deletion_state='DUE'),'invites_sent',(select count(*) from public.bp_fast_daily_legacy where workspace_id=wid and invite_state='SENT'),'invites_ready',(select count(*) from public.bp_fast_daily_legacy where workspace_id=wid and invite_state='READY'),'pending_review',(select count(*) from public.bp_fast_web_orders where payment_method='TRANSFER' and reporting_class='SALE' and state='PENDING' and proof_received_at is not null),'new_sales',(select count(*) from public.bp_fast_web_orders where payment_method='TRANSFER' and mode='LIVE' and reporting_class='SALE' and state='PAID'),'revenue',(select coalesce(sum(amount),0) from public.bp_fast_web_orders where payment_method='TRANSFER' and mode='LIVE' and reporting_class='SALE' and state='PAID'),'payment_mode',(select mode from public.bp_fast_web_config where id=true),'worker_last_run',(select value->>'last_run_at' from public.system_settings where key='worker.runtime')) into result;
 if p_page between 1 and 1000 then
 select count(*) into total from public.users u left join public.bp_fast_daily_subscriptions s on s.user_id=u.id and s.workspace_id=wid where u.workspace_id=wid and (p_filter='all' or (p_filter='active' and s.state='ACTIVE') or (p_filter='subscribed' and s.user_id is not null) or (p_filter='paid' and (exists(select 1 from public.purchase_orders o where o.workspace_id=wid and o.user_id=u.id and o.status='PAID' and not o.is_test and not coalesce(o.gateway_is_test,false)) or exists(select 1 from public.bp_fast_web_orders o where o.telegram_user_id=u.id and o.mode='LIVE' and o.state='PAID' and o.reporting_class='SALE'))));
 select coalesce(jsonb_agg(x.obj),'[]'::jsonb) into rows from (
 select jsonb_build_object('name',coalesce(nullif(concat_ws(' ',u.first_name,u.last_name),''),u.username,'Pelanggan'),'username',u.username,'telegram_user_id',u.telegram_user_id,'status',u.contact_status,'paid',exists(select 1 from public.purchase_orders o where o.workspace_id=wid and o.user_id=u.id and o.status='PAID' and not o.is_test and not coalesce(o.gateway_is_test,false)) or exists(select 1 from public.bp_fast_web_orders o where o.telegram_user_id=u.id and o.mode='LIVE' and o.state='PAID' and o.reporting_class='SALE'),'subscription',coalesce(s.state,'BELUM AKTIF'),'episode',coalesce(s.next_episode,l.next_episode),'next_at',s.next_at) obj
 from public.users u left join public.bp_fast_daily_subscriptions s on s.user_id=u.id and s.workspace_id=wid left join public.bp_fast_daily_legacy l on l.user_id=u.id and l.workspace_id=wid
 where u.workspace_id=wid and (p_filter='all' or (p_filter='active' and s.state='ACTIVE') or (p_filter='subscribed' and s.user_id is not null) or (p_filter='paid' and (exists(select 1 from public.purchase_orders o where o.workspace_id=wid and o.user_id=u.id and o.status='PAID' and not o.is_test and not coalesce(o.gateway_is_test,false)) or exists(select 1 from public.bp_fast_web_orders o where o.telegram_user_id=u.id and o.mode='LIVE' and o.state='PAID' and o.reporting_class='SALE')))) order by u.created_at desc,u.id limit 30 offset (p_page-1)*30
 ) x;
 result:=result||jsonb_build_object('rows',rows,'filtered_total',total,'filter',p_filter,'page',p_page,'pages',greatest(1,ceil(total/30.0)::int));
 end if;
 return result;
end $function$
;
revoke all on function public.bp_original_admin_members_v3(integer,text) from public,anon,authenticated;
grant execute on function public.bp_original_admin_members_v3(integer,text) to service_role;
