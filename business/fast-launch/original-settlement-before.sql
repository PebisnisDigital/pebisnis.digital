-- Captured read-only from Original for rollback review; not an automatic rollback.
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
