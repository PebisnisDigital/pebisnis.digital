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
  select jsonb_build_object('user_id',user_id,'chat_id',chat_id,'member_status',member_status,'contact_status',contact_status) into v_result from public.bp_v3_cs_incoming where connection_id=p_connection and user_id=p_thread order by created_at desc limit 1;
  return jsonb_build_object('ok',true,'recipient',v_result);
 elsif p_action='inbox' then
  select coalesce(jsonb_agg(x.obj order by x.at desc),'[]'::jsonb) into v_result from (
   select distinct on (user_id) jsonb_build_object('id',user_id,'name',display_name,'username',username,'body',body,'at',created_at,'can_reply',member_status='ACTIVE' and contact_status='CONTACTABLE') obj,created_at at
   from (select * from public.bp_v3_cs_incoming where connection_id=p_connection order by created_at desc limit 1000) m order by user_id,created_at desc
  ) x;
  if p_thread is not null then
   select jsonb_build_object('id',user_id,'name',display_name,'username',username,'can_reply',member_status='ACTIVE' and contact_status='CONTACTABLE') into v_thread from public.bp_v3_cs_incoming where connection_id=p_connection and user_id=p_thread order by created_at desc limit 1;
   if v_thread is null then return jsonb_build_object('ok',false,'error','THREAD_NOT_FOUND');end if;
   select coalesce(jsonb_agg(x.obj order by x.at),'[]'::jsonb) into v_messages from (
    select jsonb_build_object('direction','IN','body',body,'at',created_at,'state','RECEIVED') obj,created_at at from (select body,created_at from public.bp_v3_cs_incoming where connection_id=p_connection and user_id=p_thread order by created_at desc limit 200) a
    union all
    select jsonb_build_object('direction','OUT','body',body,'at',created_at,'state',state),created_at from (select body,created_at,state from public.bp_v3_cs_reply_log where connection_id=p_connection and user_id=p_thread order by created_at desc limit 200) b
   ) x;
  end if;
  return jsonb_build_object('ok',true,'threads',v_result,'thread',v_thread,'messages',coalesce(v_messages,'[]'::jsonb),'window',1000);
 end if;
 return jsonb_build_object('ok',false,'error','ACTION');
end $function$
;
revoke all on function public.bp_cs_read_v3(uuid,uuid,text) from public,anon,authenticated;
grant execute on function public.bp_cs_read_v3(uuid,uuid,text) to service_role;
