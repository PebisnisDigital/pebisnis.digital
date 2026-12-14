create table if not exists public.bp_cs_read_state(connection_id uuid not null references public.bot_connections(id),user_id uuid not null references public.users(id),read_at timestamptz not null,read_source uuid not null,updated_at timestamptz not null default now(),primary key(connection_id,user_id));
alter table public.bp_cs_read_state enable row level security;
revoke all on public.bp_cs_read_state from public,anon,authenticated;
grant select,insert,update on public.bp_cs_read_state to service_role;
CREATE OR REPLACE FUNCTION public.bp_cs_mark_read(p_connection uuid, p_thread uuid, p_source uuid)
 RETURNS jsonb
 LANGUAGE plpgsql
 SET search_path TO 'pg_catalog', 'public'
AS $function$
declare v_at timestamptz; remaining integer;
begin
 if not exists(select 1 from public.bp_v3_cs_bridge_config c join public.bot_connections b on b.id=c.connection_id join public.workspaces w on w.id=b.workspace_id where c.id=true and c.enabled and c.connection_id=p_connection and b.status='ACTIVE' and b.bot_username='pebisnis_digital_bot' and w.slug='prompt-viral' and w.status='ACTIVE') then return jsonb_build_object('ok',false,'error','SCOPE');end if;
 select created_at into v_at from public.bp_v3_cs_incoming where connection_id=p_connection and user_id=p_thread and source_id=p_source;
 if v_at is null then return jsonb_build_object('ok',false,'error','SOURCE_NOT_FOUND');end if;
 insert into public.bp_cs_read_state(connection_id,user_id,read_at,read_source) values(p_connection,p_thread,v_at,p_source)
 on conflict(connection_id,user_id) do update set read_at=excluded.read_at,read_source=excluded.read_source,updated_at=now()
 where (bp_cs_read_state.read_at,bp_cs_read_state.read_source)<(excluded.read_at,excluded.read_source);
 select count(*) into remaining from public.bp_v3_cs_incoming i join public.bp_cs_read_state r on r.connection_id=i.connection_id and r.user_id=i.user_id where i.connection_id=p_connection and i.user_id=p_thread and (i.created_at,i.source_id)>(r.read_at,r.read_source);
 return jsonb_build_object('ok',true,'unread',remaining);
end $function$
;
CREATE OR REPLACE FUNCTION public.bp_cs_read_v3(p_connection uuid, p_thread uuid DEFAULT NULL::uuid, p_action text DEFAULT 'inbox'::text)
 RETURNS jsonb
 LANGUAGE plpgsql
 STABLE
 SET search_path TO 'pg_catalog', 'public'
AS $function$
declare v_result jsonb; v_thread jsonb; v_messages jsonb;
begin
 if not exists(select 1 from public.bp_v3_cs_bridge_config c join public.bot_connections b on b.id=c.connection_id join public.workspaces w on w.id=b.workspace_id where c.id=true and c.enabled and c.connection_id=p_connection and b.status='ACTIVE' and b.bot_username='pebisnis_digital_bot' and w.slug='prompt-viral' and w.status='ACTIVE') then return jsonb_build_object('ok',false,'error','SCOPE'); end if;
 if p_action='health' then
  return jsonb_build_object('ok',true,'messages',(select count(*) from public.bp_v3_cs_incoming where connection_id=p_connection));
 elsif p_action='recipient' then
  select jsonb_build_object('user_id',user_id,'chat_id',chat_id,'member_status',member_status,'contact_status',contact_status) into v_result from public.bp_v3_cs_incoming where connection_id=p_connection and user_id=p_thread order by created_at desc,source_id desc limit 1;
  return jsonb_build_object('ok',true,'recipient',v_result);
 elsif p_action='inbox' then
  with incoming as materialized (select * from public.bp_v3_cs_incoming where connection_id=p_connection),
  latest as (select distinct on(user_id) * from incoming order by user_id,created_at desc,source_id desc),
  unread as (select i.user_id,count(*) n from incoming i left join public.bp_cs_read_state r on r.connection_id=i.connection_id and r.user_id=i.user_id where r.user_id is null or (i.created_at,i.source_id)>(r.read_at,r.read_source) group by i.user_id),
  replies as (select user_id,max(created_at) as last_reply from public.bp_v3_cs_reply_log where connection_id=p_connection and state='SENT' group by user_id)
  select coalesce(jsonb_agg(x.obj order by x.at desc),'[]'::jsonb) into v_result from (
   select jsonb_build_object('id',l.user_id,'name',l.display_name,'username',l.username,'body',l.body,'at',l.created_at,'can_reply',l.member_status='ACTIVE' and l.contact_status='CONTACTABLE','unread',coalesce(u.n,0),'needs_reply',r.last_reply is null or r.last_reply<=l.created_at) obj,l.created_at at
   from latest l left join unread u on u.user_id=l.user_id left join replies r on r.user_id=l.user_id order by l.created_at desc limit 1000
  ) x;
  if p_thread is not null then
   select jsonb_build_object('id',user_id,'name',display_name,'username',username,'can_reply',member_status='ACTIVE' and contact_status='CONTACTABLE','read_source',source_id) into v_thread from public.bp_v3_cs_incoming where connection_id=p_connection and user_id=p_thread order by created_at desc,source_id desc limit 1;
   if v_thread is null then return jsonb_build_object('ok',false,'error','THREAD_NOT_FOUND');end if;
   select coalesce(jsonb_agg(x.obj order by x.at),'[]'::jsonb) into v_messages from (
    select jsonb_build_object('direction','IN','body',body,'at',created_at,'state','RECEIVED') obj,created_at at from (select body,created_at from public.bp_v3_cs_incoming where connection_id=p_connection and user_id=p_thread order by created_at desc,source_id desc limit 200) a
    union all
    select jsonb_build_object('direction','OUT','body',body,'at',created_at,'state',state),created_at from (select body,created_at,state from public.bp_v3_cs_reply_log where connection_id=p_connection and user_id=p_thread order by created_at desc limit 200) b
   ) x;
  end if;
  return jsonb_build_object('ok',true,'threads',v_result,'thread',v_thread,'messages',coalesce(v_messages,'[]'::jsonb),'window',1000);
 end if;
 return jsonb_build_object('ok',false,'error','ACTION');
end $function$
;
revoke all on function public.bp_cs_mark_read(uuid,uuid,uuid) from public,anon,authenticated;
grant execute on function public.bp_cs_mark_read(uuid,uuid,uuid) to service_role;
revoke all on function public.bp_cs_read_v3(uuid,uuid,text) from public,anon,authenticated;
grant execute on function public.bp_cs_read_v3(uuid,uuid,text) to service_role;
