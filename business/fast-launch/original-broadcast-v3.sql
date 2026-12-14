CREATE OR REPLACE FUNCTION public.bp_original_broadcast_v3(p_action text, p_business uuid, p_id uuid DEFAULT NULL::uuid, p_body text DEFAULT NULL::text, p_type text DEFAULT NULL::text, p_url text DEFAULT NULL::text, p_expected integer DEFAULT NULL::integer)
 RETURNS jsonb
 LANGUAGE plpgsql
 SET search_path TO 'pg_catalog', 'public'
AS $function$
declare wid uuid; n integer; result jsonb;
begin
 if p_business is distinct from '6dd76a1e-40c2-4f77-918d-3ab30af1d201'::uuid then return jsonb_build_object('ok',false,'error','BOT_DRAFT');end if;
 select id into wid from public.workspaces where slug='prompt-viral' and status='ACTIVE';
 if wid is null then return jsonb_build_object('ok',false,'error','WORKSPACE');end if;
 select count(*) into n from public.broadcast_preferences p join public.users u on u.id=p.user_id and u.workspace_id=p.workspace_id where p.workspace_id=wid and p.subscribed and p.opted_out_at is null and p.source='TELEGRAM_COMMAND' and u.status='ACTIVE' and u.contact_status='CONTACTABLE' and u.private_chat_id=u.telegram_user_id and u.private_chat_id>0;
 if p_action='list' then
  select coalesce(jsonb_agg(x.obj),'[]') into result from (select jsonb_build_object('id',c.id,'body',left(c.body,120),'type',c.media_type,'state',c.state,'created_at',c.created_at,'total',count(r.user_id),'queued',count(*) filter(where r.state='QUEUED'),'sending',count(*) filter(where r.state='SENDING'),'sent',count(*) filter(where r.state='SENT'),'skipped',count(*) filter(where r.state='SKIPPED'),'failed',count(*) filter(where r.state='FAILED'),'unknown',count(*) filter(where r.state='UNKNOWN')) obj from public.bp_partner_broadcast_v3 c left join public.bp_partner_broadcast_recipient_v3 r on r.campaign_id=c.id where c.business_id=p_business group by c.id order by c.created_at desc limit 30) x;
  return jsonb_build_object('ok',true,'eligible',n,'campaigns',result);
 elsif p_action='cancel' then
  update public.bp_partner_broadcast_v3 set state='CANCELLED' where id=p_id and business_id=p_business and state='QUEUED';
  if not found then return jsonb_build_object('ok',false,'error','NOT_FOUND');end if;
  update public.bp_partner_broadcast_recipient_v3 set state='SKIPPED',updated_at=now() where campaign_id=p_id and state='QUEUED';
  return jsonb_build_object('ok',true);
 elsif p_action='create' then
  if p_id is null or n=0 or p_expected is distinct from n or n>1000 or p_body is null or length(trim(p_body)) not between 1 and 4096 or p_type not in ('TEXT','PHOTO','VIDEO') or (p_type<>'TEXT' and (length(p_body)>1024 or p_url is null or length(p_url)>1000 or p_url not like 'https://%')) then return jsonb_build_object('ok',false,'error','AUDIENCE_OR_INPUT_CHANGED');end if;
  insert into public.bp_partner_broadcast_v3(id,business_id,body,media_type,media_url) values(p_id,p_business,trim(p_body),p_type,case when p_type='TEXT' then null else p_url end);
  insert into public.bp_partner_broadcast_recipient_v3(campaign_id,user_id,workspace_id,chat_id)
  select p_id,u.id,wid,u.private_chat_id from public.broadcast_preferences p join public.users u on u.id=p.user_id and u.workspace_id=p.workspace_id where p.workspace_id=wid and p.subscribed and p.opted_out_at is null and p.source='TELEGRAM_COMMAND' and u.status='ACTIVE' and u.contact_status='CONTACTABLE' and u.private_chat_id=u.telegram_user_id and u.private_chat_id>0;
  get diagnostics n=row_count;
  if n<>p_expected then raise exception 'AUDIENCE_CHANGED';end if;
  return jsonb_build_object('ok',true,'queued',n);
 end if;
 return jsonb_build_object('ok',false,'error','ACTION');
end $function$
;
revoke all on function public.bp_original_broadcast_v3(text,uuid,uuid,text,text,text,integer) from public,anon,authenticated;
grant execute on function public.bp_original_broadcast_v3(text,uuid,uuid,text,text,text,integer) to service_role;
