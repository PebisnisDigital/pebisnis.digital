CREATE TABLE public.users(id uuid PRIMARY KEY,workspace_id uuid NOT NULL,status text NOT NULL,contact_status text NOT NULL,private_chat_id bigint NOT NULL);
ALTER TABLE public.purchase_orders ADD COLUMN user_id uuid,ADD COLUMN private_chat_id bigint,ADD COLUMN gateway_payment_url text,ADD COLUMN gateway_qr_url text,ADD COLUMN access_message_id bigint,ADD COLUMN access_sent_at timestamptz,ADD COLUMN proof_revision integer DEFAULT 0,ADD COLUMN latest_payment_proof_id uuid;
CREATE TABLE public.payment_proofs(id uuid PRIMARY KEY DEFAULT gen_random_uuid(),workspace_id uuid,order_id uuid,revision integer,telegram_message_id bigint,telegram_file_id text,storage_path text,media_type text,mime_type text,file_size bigint,status text,reviewed_by uuid,reviewed_at timestamptz,UNIQUE(order_id,telegram_message_id));
CREATE SCHEMA auth;
CREATE FUNCTION auth.uid() RETURNS uuid LANGUAGE sql STABLE AS $$ SELECT nullif(current_setting('fixture.actor',true),'')::uuid $$;
CREATE FUNCTION private.can_manage_payments() RETURNS boolean LANGUAGE sql STABLE AS $$ SELECT auth.uid()='00000000-0000-4000-8000-000000000099'::uuid OR auth.uid()='00000000-0000-4000-8000-000000000098'::uuid $$;
CREATE FUNCTION private.actor_workspace_id_core(a uuid) RETURNS uuid LANGUAGE sql STABLE AS $$ SELECT CASE WHEN a='00000000-0000-4000-8000-000000000099'::uuid THEN '00000000-0000-4000-8000-000000000001'::uuid ELSE '00000000-0000-4000-8000-000000000002'::uuid END $$;
INSERT INTO public.users SELECT ('00000000-0000-4000-9000-'||lpad(i::text,12,'0'))::uuid,'00000000-0000-4000-8000-000000000001','ACTIVE','CONTACTABLE',990000000000000+i FROM generate_series(1,25)i;
INSERT INTO public.purchase_orders(id,workspace_id,user_id,private_chat_id,order_number,product_label,amount_idr,status,payment_gateway,created_at,expires_at)
SELECT ('00000000-0000-4000-9100-'||lpad(i::text,12,'0'))::uuid,workspace_id,id,private_chat_id,'CHECKOUT-'||i,'PEBISNIS DIGITAL TELEGRAM',100000,'PENDING_PAYMENT',NULL,now()-interval '1 minute',now()+interval '1 hour' FROM public.users CROSS JOIN LATERAL (SELECT split_part(id::text,'-',5)::integer i)s;
UPDATE purchase_orders SET status='PAID',paid_at=now(),payment_reference='FIXTURE-PAID' WHERE order_number IN ('CHECKOUT-5','CHECKOUT-6','CHECKOUT-7','CHECKOUT-8','CHECKOUT-9');
UPDATE purchase_orders SET access_delivery_status='SENT',access_message_id=111 WHERE order_number='CHECKOUT-7';
UPDATE purchase_orders SET access_delivery_status='SENDING' WHERE order_number='CHECKOUT-8';
UPDATE purchase_orders SET is_test=true WHERE order_number='CHECKOUT-9';
UPDATE purchase_orders SET user_id=(SELECT user_id FROM purchase_orders WHERE order_number='CHECKOUT-5'),private_chat_id=(SELECT private_chat_id FROM purchase_orders WHERE order_number='CHECKOUT-5') WHERE order_number='CHECKOUT-10';
UPDATE public.users SET contact_status='BLOCKED' WHERE id=(SELECT user_id FROM purchase_orders WHERE order_number='CHECKOUT-11');
UPDATE purchase_orders SET expires_at=now()-interval '1 minute' WHERE order_number='CHECKOUT-12';

ALTER TABLE purchase_orders ADD COLUMN base_amount_idr bigint,ADD COLUMN discount_amount_idr bigint DEFAULT 0,ADD COLUMN unique_code_amount_idr bigint DEFAULT 0,ADD COLUMN coupon_code text,ADD COLUMN source text DEFAULT 'BOT';
ALTER TABLE purchase_orders ALTER COLUMN order_number SET DEFAULT ('FIXTURE-'||gen_random_uuid()::text), ALTER COLUMN payment_gateway SET DEFAULT NULL;
DELETE FROM purchase_orders WHERE order_number='CHECKOUT-25';
