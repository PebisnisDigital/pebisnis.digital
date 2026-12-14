CREATE OR REPLACE FUNCTION public.ingest_telegram_update(p_update_id bigint, p_payload jsonb)
 RETURNS TABLE(accepted boolean, duplicate boolean, job_id uuid)
 LANGUAGE plpgsql
 SECURITY DEFINER
 SET search_path TO ''
AS $function$
declare
  v_workspace_id uuid;
  v_update_id uuid;
  v_job_id uuid;
begin
  select w.id
  into v_workspace_id
  from public.workspaces w
  where w.status = 'ACTIVE'
  order by w.created_at asc
  limit 1;

  if v_workspace_id is null then
    raise exception 'No active workspace is configured for Telegram ingest';
  end if;

  insert into public.telegram_updates(workspace_id, update_id, payload)
  values (v_workspace_id, p_update_id, p_payload)
  on conflict (update_id) do nothing
  returning id into v_update_id;

  if v_update_id is null then
    return query select true, true, null::uuid;
    return;
  end if;

  insert into public.scheduled_jobs(
    workspace_id, job_type, entity_type, entity_id, payload, idempotency_key
  ) values (
    v_workspace_id,
    'TELEGRAM_UPDATE_SPIKE',
    'telegram_update',
    v_update_id,
    jsonb_build_object(
      'workspace_id', v_workspace_id,
      'telegram_update_id', v_update_id,
      'update_id', p_update_id
    ),
    'TELEGRAM_UPDATE_SPIKE:' || p_update_id::text
  )
  returning id into v_job_id;

  insert into public.audit_logs(
    workspace_id,
    actor_type,
    action,
    entity_type,
    entity_id,
    summary,
    correlation_id
  )
  select
    v_workspace_id,
    'SYSTEM',
    'TELEGRAM_UPDATE_INGESTED',
    'telegram_update',
    v_update_id,
    jsonb_build_object('update_id', p_update_id, 'job_id', v_job_id),
    j.correlation_id
  from public.scheduled_jobs j
  where j.id = v_job_id;

  perform net.http_post(
    url := (
      select decrypted_secret
      from vault.decrypted_secrets
      where name = 'prompt_viral_staging_project_url'
      limit 1
    ) || '/functions/v1/job-worker',
    headers := jsonb_build_object(
      'Content-Type', 'application/json',
      'Authorization', 'Bearer ' || (
        select decrypted_secret
        from vault.decrypted_secrets
        where name = 'prompt_viral_staging_job_worker_secret'
        limit 1
      )
    ),
    body := jsonb_build_object(
      'source', 'telegram_webhook',
      'workspace_id', v_workspace_id,
      'telegram_update_id', v_update_id,
      'scheduled_at', clock_timestamp()
    ),
    timeout_milliseconds := 10000
  );

  return query select true, false, v_job_id;
end;
$function$
;
CREATE OR REPLACE FUNCTION public.internal_process_buatqris_webhook(p_event_key text, p_transaction_id text, p_event_type text, p_status text, p_amount bigint, p_total_amount bigint, p_credit_amount bigint, p_admin_fee bigint, p_is_test boolean, p_paid_at timestamp with time zone, p_payload jsonb)
 RETURNS jsonb
 LANGUAGE plpgsql
 SECURITY DEFINER
 SET search_path TO ''
AS $function$
declare v_order public.purchase_orders;
begin
  if trim(coalesce(p_event_key,''))='' or trim(coalesce(p_transaction_id,''))='' then raise exception 'INVALID_BUATQRIS_EVENT'; end if;
  select * into v_order from public.purchase_orders where gateway_transaction_id=trim(p_transaction_id) for update;
  if not found then raise exception 'BUATQRIS_ORDER_NOT_FOUND'; end if;
  insert into public.buatqris_webhook_events(workspace_id,event_key,transaction_id,event_type,status,payload)
  values(v_order.workspace_id,p_event_key,trim(p_transaction_id),coalesce(p_event_type,''),coalesce(p_status,''),coalesce(p_payload,'{}'::jsonb))
  on conflict(workspace_id,event_key) do nothing;
  update public.purchase_orders set gateway_status=lower(coalesce(p_status,gateway_status)),
    gateway_requested_amount_idr=coalesce(p_amount,gateway_requested_amount_idr),
    gateway_total_amount_idr=coalesce(p_total_amount,gateway_total_amount_idr),
    gateway_credit_amount_idr=coalesce(p_credit_amount,gateway_credit_amount_idr),
    gateway_admin_fee_idr=coalesce(p_admin_fee,gateway_admin_fee_idr),
    gateway_is_test=coalesce(p_is_test,gateway_is_test),gateway_paid_at=coalesce(p_paid_at,gateway_paid_at),
    gateway_failure_code=null where id=v_order.id and workspace_id=v_order.workspace_id;
  if lower(coalesce(p_status,''))='success' or coalesce(p_event_type,'')='payment.success' then
    if v_order.status<>'PAID' then
      update public.purchase_orders set status='PAID',paid_at=coalesce(p_paid_at,clock_timestamp()),
        payment_reference='BUATQRIS-'||trim(p_transaction_id),cancelled_at=null,expired_at=null,
        access_delivery_status=case when access_delivery_status='SENT' then access_delivery_status else 'NOT_READY' end,
        access_failure_code=null where id=v_order.id and workspace_id=v_order.workspace_id;
      insert into public.audit_logs(workspace_id,actor_type,actor_id,action,entity_type,entity_id,summary)
      values(v_order.workspace_id,'SYSTEM',null,'BUATQRIS_PAYMENT_CONFIRMED','PURCHASE_ORDER',v_order.id,
        jsonb_build_object('order_number',v_order.order_number,'transaction_id',p_transaction_id,'total_amount',p_total_amount,'is_test',p_is_test));
    end if;
  end if;
  update public.buatqris_webhook_events set processed_at=clock_timestamp()
  where workspace_id=v_order.workspace_id and event_key=p_event_key;
  return jsonb_build_object('ok',true,'workspace_id',v_order.workspace_id,'order_id',v_order.id,
    'status',case when lower(coalesce(p_status,''))='success' then 'PAID' else v_order.status end);
end;
$function$
;
CREATE OR REPLACE FUNCTION public.member_library_issue(p_order_id uuid)
 RETURNS text
 LANGUAGE plpgsql
 SET search_path TO ''
AS $function$
declare t text; 
begin
 if not exists(select 1 from public.purchase_orders o where o.id=p_order_id and o.status='PAID' and o.product_label='PEBISNIS DIGITAL TELEGRAM' and not o.is_test and not coalesce(o.gateway_is_test,false)) then return null; end if;
 t:=encode(extensions.gen_random_bytes(32),'hex');
 delete from public.member_library_links where order_id=p_order_id and expires_at<=now();
 insert into public.member_library_links(token_hash,order_id,expires_at) values(encode(extensions.digest(t,'sha256'),'hex'),p_order_id,now()+interval '30 days');
 return t;
end $function$
;
CREATE OR REPLACE FUNCTION public.member_library_read(p_token text)
 RETURNS TABLE(day_number integer, title text, pillar text, parts jsonb, image_path text)
 LANGUAGE sql
 STABLE
 SET search_path TO ''
AS $function$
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
 and l.expires_at>now() and o.status='PAID' and o.product_label='PEBISNIS DIGITAL TELEGRAM' and not o.is_test and not coalesce(o.gateway_is_test,false)
 order by ci.day_number;
$function$
;