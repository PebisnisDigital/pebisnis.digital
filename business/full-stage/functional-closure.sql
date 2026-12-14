-- PREPARATION ONLY. No production migration or provider access authorized.
BEGIN;
CREATE TABLE private.bp_delivery_requests(
 id uuid PRIMARY KEY DEFAULT gen_random_uuid(),workspace_id uuid NOT NULL,order_id uuid NOT NULL REFERENCES public.purchase_orders(id),
 kind text NOT NULL CHECK(kind IN ('RENEWAL','PROOF_REJECT')),request_key text NOT NULL,
 state text NOT NULL CHECK(state IN ('RESERVED','DONE','HOLD')),created_at timestamptz NOT NULL DEFAULT clock_timestamp(),
 finished_at timestamptz,message_id bigint, UNIQUE(workspace_id,kind,request_key)
);
CREATE UNIQUE INDEX bp_one_unresolved_renewal ON private.bp_delivery_requests(order_id) WHERE kind='RENEWAL' AND state IN ('RESERVED','HOLD');
ALTER TABLE private.bp_delivery_requests ENABLE ROW LEVEL SECURITY;
REVOKE ALL ON private.bp_delivery_requests FROM PUBLIC,anon,authenticated,service_role;
CREATE FUNCTION private.bp_expiry_seconds(p_workspace uuid) RETURNS integer LANGUAGE plpgsql SECURITY DEFINER SET search_path TO '' AS $$
DECLARE v jsonb; n integer;
BEGIN
 SELECT value INTO v FROM public.system_settings WHERE workspace_id=p_workspace AND key='bot.order_expiry';
 IF NOT FOUND OR v->'enabled' IS DISTINCT FROM 'true'::jsonb OR coalesce(v->>'expire_after_seconds','') !~ '^[0-9]{1,7}$' THEN RETURN NULL; END IF;
 n:=(v->>'expire_after_seconds')::integer;
 IF n NOT BETWEEN 60 AND 2592000 THEN RETURN NULL; END IF; RETURN n;
END $$;
-- Scope the expiry trigger to the same workspace. Preserve Original defaults for noncandidate paths.
CREATE OR REPLACE FUNCTION private.prepare_order_expiry() RETURNS trigger LANGUAGE plpgsql SECURITY DEFINER SET search_path TO '' AS $$
DECLARE v_setting jsonb; v_enabled boolean:=true; v_seconds integer:=86400;
BEGIN
 IF new.status='PENDING_PAYMENT' AND (tg_op='INSERT' OR old.status IS DISTINCT FROM 'PENDING_PAYMENT') THEN
  SELECT value INTO v_setting FROM public.system_settings WHERE workspace_id=new.workspace_id AND key='bot.order_expiry';
  IF v_setting IS NOT NULL THEN v_enabled:=coalesce((v_setting->>'enabled')::boolean,true);v_seconds:=greatest(60,least(2592000,coalesce((v_setting->>'expire_after_seconds')::integer,86400)));END IF;
  new.expiry_revision:=coalesce(CASE WHEN tg_op='UPDATE' THEN old.expiry_revision ELSE 0 END,0)+1;
  new.expires_at:=CASE WHEN v_enabled THEN clock_timestamp()+make_interval(secs=>v_seconds) ELSE NULL END;
  new.expired_at:=NULL;new.expiry_notice_status:=CASE WHEN v_enabled THEN 'QUEUED' ELSE 'NOT_READY' END;new.expiry_notice_message_id:=NULL;new.expiry_failure_code:=NULL;
 END IF;RETURN new;
END $$;
CREATE FUNCTION public.bp_reserve_renewal(p_order uuid,p_user uuid,p_chat bigint,p_key text) RETURNS jsonb LANGUAGE plpgsql SECURITY DEFINER SET search_path TO '' AS $$
DECLARE o public.purchase_orders; n uuid; t text;
BEGIN
 o:=private.bp_lock_payment_order(p_order);
 IF o.user_id IS DISTINCT FROM p_user OR o.private_chat_id IS DISTINCT FROM p_chat OR p_key IS NULL OR p_key !~ '^[A-Za-z0-9_-]{16,100}$' OR o.status<>'PAID' OR o.product_label<>'PEBISNIS DIGITAL TELEGRAM' OR o.is_test OR coalesce(o.gateway_is_test,false) OR NOT EXISTS(SELECT 1 FROM public.users u WHERE u.id=o.user_id AND u.workspace_id=o.workspace_id AND u.status::text='ACTIVE' AND u.contact_status='CONTACTABLE' AND u.private_chat_id=p_chat) THEN RETURN jsonb_build_object('decision','RENEWAL_HOLD'); END IF;
 IF EXISTS(SELECT 1 FROM private.bp_delivery_requests d WHERE d.workspace_id=o.workspace_id AND d.kind='RENEWAL' AND d.request_key=p_key) THEN RETURN jsonb_build_object('decision','DUPLICATE_HOLD'); END IF;
 IF EXISTS(SELECT 1 FROM private.bp_delivery_requests d WHERE d.order_id=o.id AND d.kind='RENEWAL' AND (d.state IN ('RESERVED','HOLD') OR d.created_at>clock_timestamp()-interval '60 seconds')) THEN RETURN jsonb_build_object('decision','RENEWAL_HOLD'); END IF;
 INSERT INTO private.bp_delivery_requests(workspace_id,order_id,kind,request_key,state) VALUES(o.workspace_id,o.id,'RENEWAL',p_key,'RESERVED') ON CONFLICT DO NOTHING RETURNING id INTO n;
 IF n IS NULL THEN RETURN jsonb_build_object('decision','RENEWAL_HOLD'); END IF;
 t:=public.member_library_issue(o.id); IF t IS NULL THEN RAISE EXCEPTION 'TOKEN_HOLD'; END IF;
 RETURN jsonb_build_object('decision','RESERVED','reservation',n,'token',t,'chat_id',o.private_chat_id);
END $$;
CREATE FUNCTION public.bp_finish_delivery_request(p_order uuid,p_reservation uuid,p_outcome text,p_message bigint) RETURNS jsonb LANGUAGE plpgsql SECURITY DEFINER SET search_path TO '' AS $$
DECLARE o public.purchase_orders; d private.bp_delivery_requests; next_state text;
BEGIN
 o:=private.bp_lock_payment_order(p_order);
 SELECT * INTO d FROM private.bp_delivery_requests WHERE id=p_reservation AND order_id=o.id FOR UPDATE;
 IF NOT FOUND THEN RETURN jsonb_build_object('decision','DENIED'); END IF;
 IF d.state<>'RESERVED' THEN RETURN jsonb_build_object('decision','ALREADY_'||d.state); END IF;
 next_state:=CASE WHEN p_outcome='ACK' AND p_message>0 THEN 'DONE' ELSE 'HOLD' END;
 UPDATE private.bp_delivery_requests SET state=next_state,finished_at=clock_timestamp(),message_id=CASE WHEN next_state='DONE' THEN p_message END WHERE id=d.id;
 IF d.kind='PROOF_REJECT' THEN UPDATE public.payment_proofs SET review_notice_status=CASE WHEN next_state='DONE' THEN 'SENT' ELSE 'OUTCOME_UNKNOWN' END,review_notice_message_id=CASE WHEN next_state='DONE' THEN p_message END WHERE id::text=d.request_key; END IF;
 RETURN jsonb_build_object('decision',next_state);
END $$;
CREATE FUNCTION public.bp_review_proof_candidate(p_order uuid,p_proof uuid,p_decision text,p_amount bigint,p_reference text,p_reason text) RETURNS jsonb LANGUAGE plpgsql SECURITY DEFINER SET search_path TO '' AS $$
DECLARE a uuid:=auth.uid(); o public.purchase_orders; p public.payment_proofs; sec integer; result jsonb;
BEGIN
 IF a IS NULL OR private.can_manage_payments() IS DISTINCT FROM true THEN RAISE EXCEPTION 'PAYMENT_ADMIN_ACCESS_REQUIRED'; END IF;
 o:=private.bp_lock_payment_order(p_order);
 IF private.actor_workspace_id_core(a) IS DISTINCT FROM o.workspace_id THEN RAISE EXCEPTION 'WORKSPACE_DENIED'; END IF;
 IF p_decision NOT IN ('APPROVE','REJECT') OR p_proof IS NULL THEN RETURN jsonb_build_object('decision','REVIEW_HOLD'); END IF;
 IF p_decision='APPROVE' THEN
  result:=public.bp_manual_settle_candidate(p_order,p_proof,p_amount,p_reference);
  RETURN result;
 END IF;
 IF o.status<>'PENDING_VERIFICATION' OR o.latest_payment_proof_id IS DISTINCT FROM p_proof OR o.is_test OR coalesce(o.gateway_is_test,false) OR o.gateway_transaction_id IS NOT NULL OR o.payment_gateway IS NOT NULL OR EXISTS(SELECT 1 FROM private.bp_checkout_access_operations WHERE order_id=o.id AND kind='QRIS') OR length(trim(coalesce(p_reason,''))) NOT BETWEEN 3 AND 500 THEN RETURN jsonb_build_object('decision','REVIEW_HOLD'); END IF;
 SELECT * INTO p FROM public.payment_proofs WHERE id=p_proof AND order_id=o.id AND workspace_id=o.workspace_id AND revision=o.proof_revision AND status='PENDING_REVIEW' FOR UPDATE;
 IF NOT FOUND THEN RETURN jsonb_build_object('decision','STALE_PROOF_HOLD'); END IF;
 sec:=private.bp_expiry_seconds(o.workspace_id);IF sec IS NULL THEN RETURN jsonb_build_object('decision','CONFIG_HOLD'); END IF;
 UPDATE public.payment_proofs SET status='REJECTED',reviewed_at=clock_timestamp(),reviewed_by=a,rejection_reason=trim(p_reason),review_notice_status='QUEUED' WHERE id=p.id;
 UPDATE public.purchase_orders SET status='PENDING_PAYMENT',expires_at=clock_timestamp()+make_interval(secs=>sec),expired_at=NULL,expiry_revision=coalesce(expiry_revision,0)+1,expiry_notice_status='QUEUED' WHERE id=o.id;
 INSERT INTO public.scheduled_jobs(workspace_id,job_type,entity_type,entity_id,payload,idempotency_key,status,priority,run_at,max_attempts,correlation_id)
 VALUES(o.workspace_id,'PAYMENT_PROOF_REJECT_NOTIFY','PAYMENT_PROOF',p.id,jsonb_build_object('proof_id',p.id),'payment-proof-reject:'||p.id::text,'QUEUED',100,clock_timestamp(),4,gen_random_uuid()) ON CONFLICT(idempotency_key) DO NOTHING;
 INSERT INTO public.audit_logs(workspace_id,actor_type,actor_id,action,entity_type,entity_id,summary) VALUES(o.workspace_id,'ADMIN',a,'BP_PROOF_REJECTED','PURCHASE_ORDER',o.id,jsonb_build_object('proof_id',p.id));
 RETURN jsonb_build_object('decision','REJECTED');
END $$;
CREATE FUNCTION public.bp_reserve_rejection_notice(p_proof uuid) RETURNS jsonb LANGUAGE plpgsql SECURITY DEFINER SET search_path TO '' AS $$
DECLARE p public.payment_proofs; o public.purchase_orders; n uuid;
BEGIN
 SELECT * INTO p FROM public.payment_proofs WHERE id=p_proof;IF NOT FOUND THEN RETURN jsonb_build_object('decision','NOTICE_HOLD');END IF;
 o:=private.bp_lock_payment_order(p.order_id);
 SELECT * INTO p FROM public.payment_proofs WHERE id=p_proof FOR UPDATE;
 IF p.status<>'REJECTED' OR p.review_notice_status<>'QUEUED' OR p.review_notice_message_id IS NOT NULL OR o.status<>'PENDING_PAYMENT' OR o.latest_payment_proof_id IS DISTINCT FROM p.id OR NOT EXISTS(SELECT 1 FROM public.users u WHERE u.id=o.user_id AND u.workspace_id=o.workspace_id AND u.status::text='ACTIVE' AND u.contact_status='CONTACTABLE' AND u.private_chat_id=o.private_chat_id) THEN RETURN jsonb_build_object('decision','NOTICE_HOLD'); END IF;
 INSERT INTO private.bp_delivery_requests(workspace_id,order_id,kind,request_key,state) VALUES(o.workspace_id,o.id,'PROOF_REJECT',p.id::text,'RESERVED') ON CONFLICT DO NOTHING RETURNING id INTO n;
 IF n IS NULL THEN RETURN jsonb_build_object('decision','NOTICE_HOLD'); END IF;
 UPDATE public.payment_proofs SET review_notice_status='SENDING' WHERE id=p.id;
 RETURN jsonb_build_object('decision','RESERVED','reservation',n,'order_id',o.id,'chat_id',o.private_chat_id,'reason',p.rejection_reason);
END $$;
REVOKE ALL ON FUNCTION private.bp_expiry_seconds(uuid) FROM PUBLIC,anon,authenticated,service_role;
REVOKE ALL ON FUNCTION public.bp_reserve_renewal(uuid,uuid,bigint,text),public.bp_finish_delivery_request(uuid,uuid,text,bigint),public.bp_review_proof_candidate(uuid,uuid,text,bigint,text,text),public.bp_reserve_rejection_notice(uuid) FROM PUBLIC,anon,authenticated,service_role;
GRANT EXECUTE ON FUNCTION public.bp_reserve_renewal(uuid,uuid,bigint,text),public.bp_finish_delivery_request(uuid,uuid,text,bigint),public.bp_reserve_rejection_notice(uuid) TO service_role;
GRANT EXECUTE ON FUNCTION public.bp_review_proof_candidate(uuid,uuid,text,bigint,text,text) TO authenticated;
COMMIT;
