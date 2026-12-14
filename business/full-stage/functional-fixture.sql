-- Disposable PostgreSQL fixture only. Current observed nonsecret settings.
CREATE TABLE public.system_settings(workspace_id uuid,key text,value jsonb,PRIMARY KEY(workspace_id,key));
INSERT INTO system_settings VALUES
('00000000-0000-4000-8000-000000000001','bot.checkout','{"enabled":true,"product_label":"PEBISNIS DIGITAL TELEGRAM","amount_idr":100000,"coupon_enabled":false,"unique_code_enabled":false,"manual_enabled":false,"buatqris_enabled":true}'),
('00000000-0000-4000-8000-000000000001','bot.order_expiry','{"enabled":true,"expire_after_seconds":840}');
ALTER TABLE purchase_orders ADD COLUMN expiry_revision integer DEFAULT 0,ADD COLUMN expiry_notice_status text DEFAULT 'NOT_READY',ADD COLUMN expiry_notice_message_id bigint,ADD COLUMN expiry_failure_code text;
ALTER TABLE payment_proofs ADD COLUMN rejection_reason text,ADD COLUMN review_notice_status text DEFAULT 'NOT_READY',ADD COLUMN review_notice_message_id bigint,ADD COLUMN review_notice_failure_code text;
ALTER TABLE scheduled_jobs ADD COLUMN completed_at timestamptz,ADD COLUMN last_error_code text,ADD COLUMN last_error_message text;
CREATE OR REPLACE FUNCTION private.prepare_order_expiry()
 RETURNS trigger
 LANGUAGE plpgsql
 SECURITY DEFINER
 SET search_path TO ''
AS $function$
declare
  v_setting jsonb;
  v_enabled boolean := true;
  v_seconds integer := 86400;
begin
  if new.status = 'PENDING_PAYMENT'
    and (tg_op = 'INSERT' or old.status is distinct from 'PENDING_PAYMENT') then
    select value into v_setting from public.system_settings where key = 'bot.order_expiry';
    if v_setting is not null then
      v_enabled := coalesce((v_setting ->> 'enabled')::boolean, true);
      v_seconds := greatest(60, least(2592000, coalesce((v_setting ->> 'expire_after_seconds')::integer, 86400)));
    end if;

    new.expiry_revision := coalesce(case when tg_op = 'UPDATE' then old.expiry_revision else 0 end, 0) + 1;
    new.expires_at := case when v_enabled then clock_timestamp() + make_interval(secs => v_seconds) else null end;
    new.expired_at := null;
    new.expiry_notice_status := case when v_enabled then 'QUEUED' else 'NOT_READY' end;
    new.expiry_notice_message_id := null;
    new.expiry_failure_code := null;
  end if;
  return new;
end;
$function$
;
CREATE OR REPLACE FUNCTION private.sync_order_expiry_job()
 RETURNS trigger
 LANGUAGE plpgsql
 SECURITY DEFINER
 SET search_path TO ''
AS $function$
begin
  if new.status = 'PENDING_PAYMENT'
    and (tg_op = 'INSERT' or old.status is distinct from 'PENDING_PAYMENT')
    and new.expires_at is not null then
    insert into public.scheduled_jobs(
      job_type, entity_type, entity_id, payload, idempotency_key,
      status, priority, run_at, max_attempts, correlation_id
    ) values (
      'PURCHASE_ORDER_EXPIRE', 'PURCHASE_ORDER', new.id,
      jsonb_build_object('order_id', new.id, 'expiry_revision', new.expiry_revision),
      'purchase-order-expire:' || new.id::text || ':cycle:' || new.expiry_revision::text,
      'QUEUED', 90, new.expires_at, 4, gen_random_uuid()
    ) on conflict (idempotency_key) do nothing;
  elsif tg_op = 'UPDATE' and old.status = 'PENDING_PAYMENT' and new.status <> 'PENDING_PAYMENT' then
    update public.scheduled_jobs
    set status = 'CANCELLED', completed_at = clock_timestamp(),
      last_error_code = 'ORDER_' || new.status,
      last_error_message = 'Order expiry stopped because order left pending payment.'
    where job_type = 'PURCHASE_ORDER_EXPIRE'
      and entity_id = new.id
      and status in ('QUEUED','RETRY');
  end if;
  return new;
end;
$function$
;
CREATE TRIGGER fixture_prepare_order_expiry BEFORE INSERT OR UPDATE OF status ON public.purchase_orders FOR EACH ROW EXECUTE FUNCTION private.prepare_order_expiry();
CREATE TRIGGER fixture_sync_order_expiry AFTER INSERT OR UPDATE OF status ON public.purchase_orders FOR EACH ROW EXECUTE FUNCTION private.sync_order_expiry_job();
