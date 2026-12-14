-- CANDIDATE ONLY. Requires production approval, role/trigger and provider contract review.
BEGIN;
CREATE TABLE private.bp_checkout_access_operations(
 id uuid PRIMARY KEY DEFAULT gen_random_uuid(), workspace_id uuid NOT NULL, user_id uuid NOT NULL,
 order_id uuid NOT NULL REFERENCES public.purchase_orders(id), kind text NOT NULL CHECK(kind IN ('QRIS','ACCESS')),
 request_key text NOT NULL, state text NOT NULL CHECK(state IN ('RESERVED','DONE','HOLD')),
 expected_amount bigint NOT NULL, created_at timestamptz NOT NULL DEFAULT clock_timestamp(),
 finished_at timestamptz, reason text, UNIQUE(order_id,kind), UNIQUE(workspace_id,kind,request_key)
);
CREATE UNIQUE INDEX bp_one_unresolved_checkout ON private.bp_checkout_access_operations(workspace_id,user_id) WHERE kind='QRIS' AND state IN ('RESERVED','HOLD');
ALTER TABLE private.bp_checkout_access_operations ENABLE ROW LEVEL SECURITY;
REVOKE ALL ON private.bp_checkout_access_operations FROM PUBLIC,anon,authenticated,service_role;
CREATE FUNCTION private.bp_lock_payment_order(p_order uuid) RETURNS public.purchase_orders
LANGUAGE plpgsql SECURITY DEFINER SET search_path TO '' AS $$
DECLARE o public.purchase_orders;
BEGIN
 SELECT * INTO o FROM public.purchase_orders WHERE id=p_order;
 IF NOT FOUND OR o.user_id IS NULL OR o.workspace_id IS NULL THEN RAISE EXCEPTION 'ORDER_NOT_FOUND'; END IF;
 PERFORM 1 FROM public.users WHERE id=o.user_id AND workspace_id=o.workspace_id FOR UPDATE;
 IF NOT FOUND THEN RAISE EXCEPTION 'MEMBER_NOT_FOUND'; END IF;
 SELECT * INTO o FROM public.purchase_orders WHERE id=p_order FOR UPDATE;
 RETURN o;
END $$;
CREATE FUNCTION public.bp_reserve_checkout_access(p_order uuid,p_kind text,p_key text) RETURNS jsonb
LANGUAGE plpgsql SECURITY DEFINER SET search_path TO '' AS $$
DECLARE o public.purchase_orders; op private.bp_checkout_access_operations; t text; n uuid;
BEGIN
 IF p_kind NOT IN ('QRIS','ACCESS') OR p_key IS NULL OR p_key !~ '^[A-Za-z0-9_-]{16,100}$' THEN RAISE EXCEPTION 'INVALID_RESERVATION'; END IF;
 o:=private.bp_lock_payment_order(p_order);
 IF o.product_label IS DISTINCT FROM 'PEBISNIS DIGITAL TELEGRAM' OR o.is_test IS DISTINCT FROM false OR coalesce(o.gateway_is_test,false) OR o.amount_idr<=0 THEN RETURN jsonb_build_object('decision','SCOPE_HOLD'); END IF;
 IF NOT EXISTS(SELECT 1 FROM public.users u WHERE u.id=o.user_id AND u.workspace_id=o.workspace_id AND u.status::text='ACTIVE' AND u.contact_status='CONTACTABLE' AND u.private_chat_id=o.private_chat_id) THEN RETURN jsonb_build_object('decision','CONTACT_HOLD'); END IF;
 IF p_kind='QRIS' AND EXISTS(SELECT 1 FROM public.purchase_orders x WHERE x.workspace_id=o.workspace_id AND x.user_id=o.user_id AND x.product_label=o.product_label AND x.status='PAID' AND NOT x.is_test AND NOT coalesce(x.gateway_is_test,false)) THEN RETURN jsonb_build_object('decision','PAID_NO_REBILL'); END IF;
 SELECT * INTO op FROM private.bp_checkout_access_operations WHERE order_id=o.id AND kind=p_kind;
 IF FOUND THEN RETURN jsonb_build_object('decision',CASE op.state WHEN 'DONE' THEN 'ALREADY_DONE' ELSE 'REVIEW_HOLD' END,'state',op.state); END IF;
 IF p_kind='QRIS' THEN
  IF o.status IS DISTINCT FROM 'PENDING_PAYMENT' OR o.expires_at IS NULL OR o.expires_at<=clock_timestamp() OR o.paid_at IS NOT NULL OR o.cancelled_at IS NOT NULL OR o.expired_at IS NOT NULL OR o.gateway_transaction_id IS NOT NULL OR o.payment_gateway IS NOT NULL THEN RETURN jsonb_build_object('decision','ORDER_HOLD'); END IF;
  IF EXISTS(SELECT 1 FROM public.purchase_orders x WHERE x.workspace_id=o.workspace_id AND x.user_id=o.user_id AND x.id<>o.id AND x.product_label=o.product_label AND x.status IN ('PENDING_PAYMENT','PENDING_VERIFICATION') AND NOT x.is_test) THEN RETURN jsonb_build_object('decision','OTHER_ORDER_HOLD'); END IF;
 ELSE
  IF o.status IS DISTINCT FROM 'PAID' OR o.paid_at IS NULL OR o.access_delivery_status NOT IN ('NOT_READY','QUEUED') OR o.access_message_id IS NOT NULL THEN RETURN jsonb_build_object('decision','ACCESS_HOLD'); END IF;
 END IF;
 INSERT INTO private.bp_checkout_access_operations(workspace_id,user_id,order_id,kind,request_key,state,expected_amount)
 VALUES(o.workspace_id,o.user_id,o.id,p_kind,p_key,'RESERVED',o.amount_idr) ON CONFLICT DO NOTHING RETURNING id INTO n;
 IF n IS NULL THEN RETURN jsonb_build_object('decision','CONFLICT_HOLD'); END IF;
 IF p_kind='ACCESS' THEN
  t:=public.member_library_issue(o.id);
  IF t IS NULL THEN RAISE EXCEPTION 'LIBRARY_ISSUE_FAILED'; END IF;
  UPDATE public.purchase_orders SET access_delivery_status='SENDING',access_failure_code=NULL WHERE id=o.id;
 END IF;
 RETURN jsonb_build_object('decision','RESERVED','reservation',n,'amount',o.amount_idr,'chat_id',o.private_chat_id)||CASE WHEN p_kind='ACCESS' THEN jsonb_build_object('token',t) ELSE '{}'::jsonb END;
END $$;
CREATE FUNCTION public.bp_finish_checkout_access(p_order uuid,p_reservation uuid,p_outcome text,p_result jsonb) RETURNS jsonb
LANGUAGE plpgsql SECURITY DEFINER SET search_path TO '' AS $$
DECLARE o public.purchase_orders; op private.bp_checkout_access_operations; why text; tx text; msg bigint;
BEGIN
 o:=private.bp_lock_payment_order(p_order);
 SELECT * INTO op FROM private.bp_checkout_access_operations WHERE id=p_reservation AND order_id=o.id FOR UPDATE;
 IF NOT FOUND THEN RETURN jsonb_build_object('decision','RESERVATION_DENIED'); END IF;
 IF op.state<>'RESERVED' THEN RETURN jsonb_build_object('decision','ALREADY_'||op.state); END IF;
 IF p_outcome IS DISTINCT FROM 'ACK' OR p_result IS NULL OR jsonb_typeof(p_result)<>'object' THEN why:='PROVIDER_OUTCOME_HOLD';
 ELSIF op.kind='QRIS' THEN
  tx:=p_result->>'transaction_id';
  IF o.status IS DISTINCT FROM 'PENDING_PAYMENT' OR o.expires_at<=clock_timestamp() OR o.gateway_transaction_id IS NOT NULL OR o.payment_gateway IS NOT NULL OR o.paid_at IS NOT NULL OR o.cancelled_at IS NOT NULL OR o.expired_at IS NOT NULL OR o.amount_idr<>op.expected_amount OR o.is_test OR coalesce(o.gateway_is_test,false) OR EXISTS(SELECT 1 FROM public.purchase_orders x WHERE x.workspace_id=o.workspace_id AND x.user_id=o.user_id AND x.product_label=o.product_label AND x.status='PAID' AND NOT x.is_test AND NOT coalesce(x.gateway_is_test,false)) THEN why:='ORDER_CHANGED';
  ELSIF tx IS NULL OR tx !~ '^[A-Za-z0-9_-]{1,128}$' OR p_result->'is_test' IS DISTINCT FROM 'false'::jsonb OR p_result->>'status' IS DISTINCT FROM 'pending' OR p_result->>'amount' IS DISTINCT FROM op.expected_amount::text OR coalesce(p_result->>'total_amount','') !~ '^[1-9][0-9]{0,8}$' OR (p_result->>'total_amount')::bigint<op.expected_amount OR coalesce(p_result->>'payment_url','') !~ '^https://app[.]buatqris[.]site/[A-Za-z0-9_/?&=.%+-]{1,255}$' OR coalesce(p_result->>'qr_url','') !~ '^https://app[.]buatqris[.]site/[A-Za-z0-9_/?&=.%+-]{1,255}$' THEN why:='RESPONSE_MISMATCH';
  ELSE
   BEGIN
    UPDATE public.purchase_orders SET payment_gateway='BUATQRIS',gateway_transaction_id=tx,gateway_status='pending',gateway_requested_amount_idr=op.expected_amount,gateway_total_amount_idr=(p_result->>'total_amount')::bigint,gateway_payment_url=p_result->>'payment_url',gateway_qr_url=p_result->>'qr_url',gateway_is_test=false WHERE id=o.id;
   EXCEPTION WHEN unique_violation THEN why:='TRANSACTION_CONFLICT'; END;
  END IF;
 ELSE
  IF o.status IS DISTINCT FROM 'PAID' OR o.is_test OR coalesce(o.gateway_is_test,false) OR o.access_delivery_status IS DISTINCT FROM 'SENDING' OR coalesce(p_result->>'message_id','') !~ '^[1-9][0-9]{0,15}$' THEN why:='ACCESS_ACK_HOLD';
  ELSE msg:=(p_result->>'message_id')::bigint;UPDATE public.purchase_orders SET access_delivery_status='SENT',access_message_id=msg,access_sent_at=clock_timestamp(),access_failure_code=NULL WHERE id=o.id; END IF;
 END IF;
 IF why IS NOT NULL THEN
  UPDATE private.bp_checkout_access_operations SET state='HOLD',reason=why,finished_at=clock_timestamp() WHERE id=op.id;
  IF op.kind='ACCESS' AND o.access_delivery_status='SENDING' THEN UPDATE public.purchase_orders SET access_delivery_status='OUTCOME_UNKNOWN',access_failure_code=why WHERE id=o.id; END IF;
  RETURN jsonb_build_object('decision','REVIEW_HOLD','reason',why);
 END IF;
 UPDATE private.bp_checkout_access_operations SET state='DONE',finished_at=clock_timestamp() WHERE id=op.id;
 RETURN jsonb_build_object('decision','DONE');
END $$;
-- Restart policy: reserved operations cannot be claimed again. Operator can quarantine but cannot auto-retry.
CREATE FUNCTION public.bp_quarantine_checkout_access(p_order uuid,p_reservation uuid) RETURNS jsonb
LANGUAGE sql SECURITY DEFINER SET search_path TO '' AS $$
 SELECT public.bp_finish_checkout_access(p_order,p_reservation,'AMBIGUOUS','{}'::jsonb);
$$;
CREATE FUNCTION public.bp_submit_proof_candidate(p_user uuid,p_order uuid,p_message bigint,p_file text,p_path text,p_mime text,p_size bigint) RETURNS jsonb
LANGUAGE plpgsql SECURITY DEFINER SET search_path TO '' AS $$
DECLARE o public.purchase_orders; p public.payment_proofs; n uuid; rev integer; ext text;
BEGIN
 o:=private.bp_lock_payment_order(p_order);
 IF p_user IS NULL OR o.user_id<>p_user OR o.product_label IS DISTINCT FROM 'PEBISNIS DIGITAL TELEGRAM' OR o.is_test OR coalesce(o.gateway_is_test,false) OR o.status NOT IN ('PENDING_PAYMENT','PENDING_VERIFICATION') OR o.expires_at IS NULL OR o.expires_at<=clock_timestamp() OR o.gateway_transaction_id IS NOT NULL OR o.payment_gateway IS NOT NULL OR EXISTS(SELECT 1 FROM private.bp_checkout_access_operations WHERE order_id=o.id AND kind='QRIS') THEN RETURN jsonb_build_object('decision','PROOF_HOLD'); END IF;
 ext:=CASE p_mime WHEN 'image/jpeg' THEN '(jpg|jpeg)' WHEN 'image/png' THEN 'png' WHEN 'image/webp' THEN 'webp' WHEN 'application/pdf' THEN 'pdf' ELSE NULL END;
 IF ext IS NULL OR p_size IS NULL OR p_size NOT BETWEEN 1 AND 10485760 OR p_message IS NULL OR p_message<=0 OR p_file IS NULL OR length(p_file) NOT BETWEEN 1 AND 512 OR p_path IS NULL OR p_path !~ ('^'||p_order::text||'/[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}[.]'||ext||'$') THEN RETURN jsonb_build_object('decision','PROOF_INVALID'); END IF;
 SELECT * INTO p FROM public.payment_proofs WHERE order_id=o.id AND telegram_message_id=p_message;
 IF FOUND THEN RETURN jsonb_build_object('decision',CASE WHEN p.storage_path=p_path AND p.telegram_file_id=p_file AND p.file_size=p_size AND p.mime_type=p_mime THEN 'DUPLICATE_PROOF' ELSE 'PROOF_CONFLICT' END); END IF;
 UPDATE public.payment_proofs SET status='SUPERSEDED' WHERE order_id=o.id AND status='PENDING_REVIEW';
 rev:=coalesce(o.proof_revision,0)+1;
 INSERT INTO public.payment_proofs(workspace_id,order_id,revision,telegram_message_id,telegram_file_id,storage_path,media_type,mime_type,file_size,status)
 VALUES(o.workspace_id,o.id,rev,p_message,p_file,p_path,CASE WHEN p_mime='application/pdf' THEN 'DOCUMENT' ELSE 'PHOTO' END,p_mime,p_size,'PENDING_REVIEW') RETURNING id INTO n;
 UPDATE public.purchase_orders SET status='PENDING_VERIFICATION',proof_revision=rev,latest_payment_proof_id=n WHERE id=o.id;
 RETURN jsonb_build_object('decision','PROOF_PENDING','proof_id',n,'revision',rev);
END $$;
CREATE FUNCTION public.bp_manual_settle_candidate(p_order uuid,p_proof uuid,p_amount bigint,p_reference text) RETURNS jsonb
LANGUAGE plpgsql SECURITY DEFINER SET search_path TO '' AS $$
DECLARE o public.purchase_orders; a uuid:=auth.uid(); p public.payment_proofs;
BEGIN
 IF a IS NULL OR private.can_manage_payments() IS DISTINCT FROM true THEN RAISE EXCEPTION 'PAYMENT_ADMIN_ACCESS_REQUIRED'; END IF;
 o:=private.bp_lock_payment_order(p_order);
 IF private.actor_workspace_id_core(a) IS DISTINCT FROM o.workspace_id THEN RAISE EXCEPTION 'WORKSPACE_DENIED'; END IF;
 IF o.status='PAID' THEN RETURN jsonb_build_object('decision','ALREADY_PAID'); END IF;
 IF o.product_label IS DISTINCT FROM 'PEBISNIS DIGITAL TELEGRAM' OR o.is_test OR coalesce(o.gateway_is_test,false) OR o.status NOT IN ('PENDING_PAYMENT','PENDING_VERIFICATION') OR o.paid_at IS NOT NULL OR o.expires_at IS NULL OR o.expires_at<=clock_timestamp() OR p_amount IS DISTINCT FROM o.amount_idr OR p_amount<=0 OR p_reference IS NULL OR length(trim(p_reference)) NOT BETWEEN 8 AND 120 OR o.gateway_transaction_id IS NOT NULL OR o.payment_gateway IS NOT NULL OR EXISTS(SELECT 1 FROM private.bp_checkout_access_operations WHERE order_id=o.id AND kind='QRIS') OR EXISTS(SELECT 1 FROM public.purchase_orders x WHERE x.workspace_id=o.workspace_id AND x.user_id=o.user_id AND x.product_label=o.product_label AND x.id<>o.id AND x.status='PAID' AND NOT x.is_test AND NOT coalesce(x.gateway_is_test,false)) THEN RETURN jsonb_build_object('decision','MANUAL_REVIEW_HOLD'); END IF;
 IF o.status='PENDING_VERIFICATION' THEN
  IF p_proof IS NULL OR p_proof IS DISTINCT FROM o.latest_payment_proof_id THEN RETURN jsonb_build_object('decision','STALE_PROOF_HOLD'); END IF;
  SELECT * INTO p FROM public.payment_proofs WHERE id=p_proof AND order_id=o.id AND workspace_id=o.workspace_id AND revision=o.proof_revision AND status='PENDING_REVIEW' FOR UPDATE;
  IF NOT FOUND THEN RETURN jsonb_build_object('decision','STALE_PROOF_HOLD'); END IF;
  UPDATE public.payment_proofs SET status='APPROVED',reviewed_by=a,reviewed_at=clock_timestamp() WHERE id=p.id;
 ELSIF p_proof IS NOT NULL THEN RETURN jsonb_build_object('decision','STALE_PROOF_HOLD'); END IF;
 UPDATE public.purchase_orders SET status='PAID',paid_at=clock_timestamp(),payment_reference=trim(p_reference) WHERE id=o.id;
 INSERT INTO public.audit_logs(workspace_id,actor_type,actor_id,action,entity_type,entity_id,summary) VALUES(o.workspace_id,'ADMIN',a,'BP_MANUAL_SETTLED','PURCHASE_ORDER',o.id,jsonb_build_object('amount',p_amount,'proof_id',p_proof));
 RETURN jsonb_build_object('decision','SETTLED');
END $$;
REVOKE ALL ON FUNCTION private.bp_lock_payment_order(uuid) FROM PUBLIC,anon,authenticated,service_role;
REVOKE ALL ON FUNCTION public.bp_reserve_checkout_access(uuid,text,text),public.bp_finish_checkout_access(uuid,uuid,text,jsonb),public.bp_quarantine_checkout_access(uuid,uuid),public.bp_submit_proof_candidate(uuid,uuid,bigint,text,text,text,bigint),public.bp_manual_settle_candidate(uuid,uuid,bigint,text) FROM PUBLIC,anon,authenticated,service_role;
GRANT EXECUTE ON FUNCTION public.bp_reserve_checkout_access(uuid,text,text),public.bp_finish_checkout_access(uuid,uuid,text,jsonb),public.bp_quarantine_checkout_access(uuid,uuid),public.bp_submit_proof_candidate(uuid,uuid,bigint,text,text,text,bigint) TO service_role;
GRANT EXECUTE ON FUNCTION public.bp_manual_settle_candidate(uuid,uuid,bigint,text) TO authenticated;
COMMIT;
