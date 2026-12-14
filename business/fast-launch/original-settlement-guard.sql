-- Fast Launch candidate: retain original payment entitlements. Requires provider contract and regression verification before activation.
BEGIN;
CREATE OR REPLACE FUNCTION public.internal_process_buatqris_webhook(
 p_event_key text,p_transaction_id text,p_event_type text,p_status text,
 p_amount bigint,p_total_amount bigint,p_credit_amount bigint,p_admin_fee bigint,
 p_is_test boolean,p_paid_at timestamptz,p_payload jsonb)
RETURNS jsonb LANGUAGE plpgsql SECURITY DEFINER SET search_path TO '' AS $function$
DECLARE o public.purchase_orders; e public.buatqris_webhook_events;
 ref text; inserted integer; why text;
BEGIN
 -- HMAC verification remains at trusted Edge Function ingress; only service_role may execute.
 IF p_transaction_id IS NULL OR p_transaction_id !~ '^[A-Za-z0-9_-]{1,128}$'
 OR p_event_key IS NULL OR length(p_event_key) NOT BETWEEN 1 AND 400
 OR p_payload IS NULL OR jsonb_typeof(p_payload) IS DISTINCT FROM 'object'
 THEN RAISE EXCEPTION 'INVALID_BUATQRIS_EVENT'; END IF;
 SELECT * INTO o FROM public.purchase_orders
 WHERE gateway_transaction_id=p_transaction_id FOR UPDATE;
 IF NOT FOUND THEN RAISE EXCEPTION 'BUATQRIS_ORDER_NOT_FOUND'; END IF;
 ref := 'BUATQRIS-'||p_transaction_id;
 -- Never overwrite trusted expected amounts or previous payment metadata with webhook input.
 why := CASE
 WHEN o.payment_gateway IS DISTINCT FROM 'BUATQRIS' OR o.product_label IS DISTINCT FROM 'PEBISNIS DIGITAL TELEGRAM' THEN 'ORDER_SCOPE'
 WHEN p_event_type IS DISTINCT FROM 'payment.success' OR p_status IS DISTINCT FROM 'success' THEN 'STATUS_MISMATCH'
 WHEN p_is_test IS DISTINCT FROM false OR o.is_test IS DISTINCT FROM false OR o.gateway_is_test IS DISTINCT FROM false OR p_payload->'is_test' IS DISTINCT FROM 'false'::jsonb THEN 'TEST_MODE_HOLD'
 WHEN p_payload->>'transaction_id' IS DISTINCT FROM p_transaction_id OR p_payload->>'event' IS DISTINCT FROM p_event_type OR lower(p_payload->>'status') IS DISTINCT FROM p_status THEN 'PAYLOAD_MISMATCH'
 WHEN p_amount IS NULL OR p_total_amount IS NULL OR p_amount<=0 OR p_total_amount<p_amount
 OR p_amount IS DISTINCT FROM o.amount_idr OR p_amount IS DISTINCT FROM o.gateway_requested_amount_idr OR p_total_amount IS DISTINCT FROM o.gateway_total_amount_idr THEN 'AMOUNT_MISMATCH'
 WHEN p_payload->>'amount' IS DISTINCT FROM p_amount::text OR p_payload->>'total_amount' IS DISTINCT FROM p_total_amount::text THEN 'PAYLOAD_AMOUNT_MISMATCH'
 WHEN p_credit_amount IS NOT NULL AND (p_credit_amount<0 OR p_credit_amount>p_total_amount) THEN 'CREDIT_INVALID'
 WHEN p_admin_fee IS NOT NULL AND (p_admin_fee<0 OR p_admin_fee>p_total_amount) THEN 'FEE_INVALID'
 WHEN p_paid_at IS NULL OR o.created_at IS NULL OR o.expires_at IS NULL OR p_paid_at<o.created_at OR p_paid_at>o.expires_at OR p_paid_at>clock_timestamp()+interval '60 seconds' THEN 'PAYMENT_TIME_HOLD'
 ELSE NULL END;
 IF why IS NOT NULL THEN RETURN jsonb_build_object('ok',false,'decision','REVIEW_HOLD','reason',why,'status',o.status); END IF;
 -- A paid order must not be altered or converted from manual to gateway settlement.
 IF o.status='PAID' THEN
  IF o.payment_reference=ref AND o.gateway_paid_at=p_paid_at AND o.gateway_status='success' THEN
   RETURN jsonb_build_object('ok',true,'decision','ALREADY_SETTLED','status','PAID');
  END IF;
  RETURN jsonb_build_object('ok',false,'decision','REVIEW_HOLD','reason','ALREADY_PAID_OTHER_EVIDENCE','status',o.status);
 END IF;
 IF o.status IS DISTINCT FROM 'PENDING_PAYMENT' OR o.cancelled_at IS NOT NULL OR o.expired_at IS NOT NULL OR o.paid_at IS NOT NULL OR o.expires_at<clock_timestamp() THEN
  RETURN jsonb_build_object('ok',false,'decision','REVIEW_HOLD','reason','ORDER_NOT_OPEN','status',o.status);
 END IF;
 -- Caller may vary event_key; canonical transaction identity protects settlement.
 SELECT * INTO e FROM public.buatqris_webhook_events WHERE workspace_id=o.workspace_id AND event_key=p_event_key;
 IF FOUND THEN RETURN jsonb_build_object('ok',false,'decision','REVIEW_HOLD','reason','EVENT_ALREADY_RECORDED','status',o.status); END IF;
 INSERT INTO public.buatqris_webhook_events(workspace_id,event_key,transaction_id,event_type,status,payload)
 VALUES(o.workspace_id,p_event_key,p_transaction_id,p_event_type,p_status,p_payload)
 ON CONFLICT(workspace_id,event_key) DO NOTHING;
 GET DIAGNOSTICS inserted=ROW_COUNT;
 IF inserted<>1 THEN RETURN jsonb_build_object('ok',false,'decision','REVIEW_HOLD','reason','EVENT_CONFLICT','status',o.status); END IF;
 UPDATE public.purchase_orders SET status='PAID',paid_at=p_paid_at,payment_reference=ref,
 gateway_status='success',gateway_paid_at=p_paid_at,gateway_credit_amount_idr=p_credit_amount,
 gateway_admin_fee_idr=p_admin_fee,gateway_failure_code=NULL,
 access_delivery_status=CASE WHEN access_delivery_status='SENT' THEN access_delivery_status ELSE 'NOT_READY' END,access_failure_code=NULL
 WHERE id=o.id AND workspace_id=o.workspace_id AND status='PENDING_PAYMENT';
 IF NOT FOUND THEN RAISE EXCEPTION 'SETTLEMENT_CONFLICT'; END IF;
 INSERT INTO public.audit_logs(workspace_id,actor_type,actor_id,action,entity_type,entity_id,summary)
 VALUES(o.workspace_id,'SYSTEM',NULL,'BUATQRIS_PAYMENT_CONFIRMED','PURCHASE_ORDER',o.id,
 jsonb_build_object('order_number',o.order_number,'transaction_id',p_transaction_id,'total_amount',p_total_amount,'is_test',false));
 UPDATE public.buatqris_webhook_events SET processed_at=clock_timestamp()
 WHERE workspace_id=o.workspace_id AND event_key=p_event_key;
 RETURN jsonb_build_object('ok',true,'decision','SETTLED','workspace_id',o.workspace_id,'order_id',o.id,'status','PAID');
END $function$;
REVOKE ALL ON FUNCTION public.internal_process_buatqris_webhook(text,text,text,text,bigint,bigint,bigint,bigint,boolean,timestamptz,jsonb) FROM PUBLIC, anon, authenticated;
GRANT EXECUTE ON FUNCTION public.internal_process_buatqris_webhook(text,text,text,text,bigint,bigint,bigint,bigint,boolean,timestamptz,jsonb) TO service_role;
COMMIT;
