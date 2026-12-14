
BEGIN;
CREATE FUNCTION public.bp_create_checkout_candidate(p_user uuid,p_chat bigint,p_product text,p_base bigint,p_discount bigint,p_unique bigint,p_coupon text,p_amount bigint) RETURNS jsonb
LANGUAGE plpgsql SECURITY DEFINER SET search_path TO '' AS $$
DECLARE u public.users; o public.purchase_orders; n integer; sec integer; cfg jsonb;
BEGIN
 SELECT * INTO u FROM public.users WHERE id=p_user FOR UPDATE;
 IF NOT FOUND OR u.status::text IS DISTINCT FROM 'ACTIVE' OR u.contact_status IS DISTINCT FROM 'CONTACTABLE' OR u.private_chat_id IS DISTINCT FROM p_chat THEN RETURN jsonb_build_object('decision','CONTACT_HOLD'); END IF;
 SELECT value INTO cfg FROM public.system_settings WHERE workspace_id=u.workspace_id AND key='bot.checkout';
 sec:=private.bp_expiry_seconds(u.workspace_id);
 IF sec IS NULL OR cfg->'enabled' IS DISTINCT FROM 'true'::jsonb OR cfg->>'product_label' IS DISTINCT FROM p_product OR cfg->>'amount_idr' IS DISTINCT FROM p_base::text OR (cfg->'coupon_enabled' IS DISTINCT FROM 'true'::jsonb AND (p_discount<>0 OR p_coupon IS NOT NULL)) OR (cfg->'unique_code_enabled' IS DISTINCT FROM 'true'::jsonb AND p_unique<>0) THEN RETURN jsonb_build_object('decision','CONFIG_HOLD'); END IF;
 IF p_product IS DISTINCT FROM 'PEBISNIS DIGITAL TELEGRAM' OR p_base IS NULL OR p_base NOT BETWEEN 1 AND 100000000 OR p_discount IS NULL OR p_discount NOT BETWEEN 0 AND p_base OR p_unique IS NULL OR p_unique NOT BETWEEN -9999 AND 9999 OR p_amount IS DISTINCT FROM greatest(1,p_base-p_discount+p_unique) OR p_amount NOT BETWEEN 1 AND 100000000 OR length(coalesce(p_coupon,''))>100 THEN RETURN jsonb_build_object('decision','PRICE_HOLD'); END IF;
 IF EXISTS(SELECT 1 FROM public.purchase_orders x WHERE x.user_id=u.id AND x.workspace_id=u.workspace_id AND x.product_label=p_product AND x.status='PAID' AND NOT x.is_test AND NOT coalesce(x.gateway_is_test,false)) THEN RETURN jsonb_build_object('decision','PAID_NO_REBILL'); END IF;
 IF EXISTS(SELECT 1 FROM private.bp_checkout_access_operations x WHERE x.workspace_id=u.workspace_id AND x.user_id=u.id AND x.kind='QRIS' AND x.state IN ('RESERVED','HOLD')) THEN RETURN jsonb_build_object('decision','REVIEW_HOLD'); END IF;
 SELECT count(*) INTO n FROM public.purchase_orders x WHERE x.user_id=u.id AND x.workspace_id=u.workspace_id AND x.product_label=p_product AND x.status IN ('PENDING_PAYMENT','PENDING_VERIFICATION') AND NOT x.is_test;
 IF n>1 THEN RETURN jsonb_build_object('decision','OTHER_ORDER_HOLD'); END IF;
 IF n=1 THEN
  SELECT * INTO o FROM public.purchase_orders x WHERE x.user_id=u.id AND x.workspace_id=u.workspace_id AND x.product_label=p_product AND x.status IN ('PENDING_PAYMENT','PENDING_VERIFICATION') AND NOT x.is_test FOR UPDATE;
  IF o.status<>'PENDING_PAYMENT' OR o.expires_at IS NULL OR o.expires_at<=clock_timestamp() THEN RETURN jsonb_build_object('decision','ORDER_HOLD'); END IF;
  RETURN jsonb_build_object('decision','EXISTING','order',to_jsonb(o));
 END IF;
 INSERT INTO public.purchase_orders(workspace_id,user_id,private_chat_id,product_label,base_amount_idr,discount_amount_idr,unique_code_amount_idr,coupon_code,amount_idr,status,source,is_test,expires_at)
 VALUES(u.workspace_id,u.id,p_chat,p_product,p_base,p_discount,p_unique,p_coupon,p_amount,'PENDING_PAYMENT','BOT',false,clock_timestamp()+make_interval(secs=>sec)) RETURNING * INTO o;
 RETURN jsonb_build_object('decision','CREATED','order',to_jsonb(o));
END $$;
REVOKE ALL ON FUNCTION public.bp_create_checkout_candidate(uuid,bigint,text,bigint,bigint,bigint,text,bigint) FROM PUBLIC,anon,authenticated;
GRANT EXECUTE ON FUNCTION public.bp_create_checkout_candidate(uuid,bigint,text,bigint,bigint,bigint,text,bigint) TO service_role;
COMMIT;
