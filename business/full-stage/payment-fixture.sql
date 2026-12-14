-- Only executed inside disposable PostgreSQL fixture.
CREATE ROLE anon NOLOGIN; CREATE ROLE authenticated NOLOGIN; CREATE ROLE service_role NOLOGIN;
ALTER TABLE purchase_orders ADD COLUMN payment_gateway text DEFAULT 'BUATQRIS';
ALTER TABLE scheduled_jobs ADD COLUMN priority smallint, ADD COLUMN run_at timestamptz, ADD COLUMN max_attempts integer;
CREATE SCHEMA private;
CREATE OR REPLACE FUNCTION private.enqueue_paid_order_access()
 RETURNS trigger
 LANGUAGE plpgsql
 SECURITY DEFINER
 SET search_path TO ''
AS $function$
begin
  if new.status = 'PAID' and old.status is distinct from 'PAID' then
    update public.purchase_orders
    set access_delivery_status = 'QUEUED', access_failure_code = null
    where id = new.id and access_delivery_status = 'NOT_READY';

    insert into public.scheduled_jobs(
      job_type, entity_type, entity_id, payload, idempotency_key,
      status, priority, run_at, max_attempts, correlation_id
    ) values (
      'PURCHASE_ACCESS_SEND', 'PURCHASE_ORDER', new.id,
      jsonb_build_object('order_id', new.id),
      'purchase-access:' || new.id::text,
      'QUEUED', 100, clock_timestamp(), 4, gen_random_uuid()
    ) on conflict (idempotency_key) do nothing;
  end if;
  return new;
end;
$function$
;
CREATE TRIGGER purchase_orders_enqueue_paid_access AFTER UPDATE OF status ON public.purchase_orders FOR EACH ROW EXECUTE FUNCTION private.enqueue_paid_order_access();
-- Explicitly synthetic IDs and orders. Original source tests previously used FIXTURE-10/11; leave them untouched.
INSERT INTO purchase_orders(workspace_id,order_number,product_label,amount_idr,status,gateway_transaction_id,gateway_requested_amount_idr,gateway_total_amount_idr,created_at,expires_at)
SELECT '00000000-0000-4000-8000-000000000001','HARDEN-'||i,'PEBISNIS DIGITAL TELEGRAM',100000,'PENDING_PAYMENT','fixture-harden-'||i,100000,101000,now()-interval '10 minutes',now()+interval '1 hour' FROM generate_series(1,30) i;
UPDATE purchase_orders SET gateway_is_test=true WHERE order_number='HARDEN-5';
UPDATE purchase_orders SET is_test=true WHERE order_number='HARDEN-6';
UPDATE purchase_orders SET expires_at=now()-interval '1 minute',status='EXPIRED' WHERE order_number='HARDEN-7';
UPDATE purchase_orders SET status='CANCELLED',cancelled_at=now() WHERE order_number='HARDEN-8';
UPDATE purchase_orders SET status='PAID',payment_reference='MANUAL-ADMIN',paid_at=now() WHERE order_number='HARDEN-9';
UPDATE purchase_orders SET payment_gateway=NULL WHERE order_number='HARDEN-10';
UPDATE purchase_orders SET gateway_total_amount_idr=NULL WHERE order_number='HARDEN-11';
UPDATE purchase_orders SET status='PENDING_VERIFICATION' WHERE order_number='HARDEN-12';
UPDATE purchase_orders SET expires_at=now()-interval '1 minute' WHERE order_number='HARDEN-13';
UPDATE purchase_orders SET product_label='OTHER PRODUCT' WHERE order_number='HARDEN-14';
