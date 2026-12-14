-- Derived subset of Original columns. No production records, roles, grants, triggers or cron.
CREATE SCHEMA extensions; CREATE EXTENSION pgcrypto WITH SCHEMA extensions;
CREATE SCHEMA storage; CREATE SCHEMA net; CREATE SCHEMA vault;
CREATE TABLE public.workspaces(id uuid PRIMARY KEY DEFAULT gen_random_uuid(),status text,created_at timestamptz DEFAULT now());
CREATE TABLE public.telegram_updates(id uuid PRIMARY KEY DEFAULT gen_random_uuid(),workspace_id uuid,update_id bigint UNIQUE,payload jsonb, status text DEFAULT 'PENDING', received_at timestamptz DEFAULT now());
CREATE TABLE public.scheduled_jobs(id uuid PRIMARY KEY DEFAULT gen_random_uuid(),workspace_id uuid,job_type text,entity_type text,entity_id uuid,payload jsonb,idempotency_key text UNIQUE,correlation_id uuid DEFAULT gen_random_uuid(),status text DEFAULT 'QUEUED',attempt_count int DEFAULT 0);
CREATE TABLE public.audit_logs(id uuid DEFAULT gen_random_uuid(),workspace_id uuid,actor_type text,actor_id uuid,action text,entity_type text,entity_id uuid,summary jsonb,correlation_id uuid);
CREATE TABLE public.purchase_orders(id uuid PRIMARY KEY DEFAULT gen_random_uuid(),workspace_id uuid,order_number text,product_label text,amount_idr bigint,status text,is_test boolean DEFAULT false,gateway_is_test boolean DEFAULT false,gateway_transaction_id text UNIQUE,gateway_status text,gateway_requested_amount_idr bigint,gateway_total_amount_idr bigint,gateway_credit_amount_idr bigint,gateway_admin_fee_idr bigint,gateway_paid_at timestamptz,gateway_failure_code text,paid_at timestamptz,payment_reference text,cancelled_at timestamptz,expired_at timestamptz,access_delivery_status text DEFAULT 'NOT_READY',access_failure_code text,expires_at timestamptz DEFAULT now()+interval '1 hour',created_at timestamptz DEFAULT now());
CREATE TABLE public.buatqris_webhook_events(workspace_id uuid,event_key text,transaction_id text,event_type text,status text,payload jsonb,processed_at timestamptz,UNIQUE(workspace_id,event_key));
CREATE TABLE public.member_library_links(token_hash text PRIMARY KEY,order_id uuid,expires_at timestamptz);
CREATE TABLE public.content_365_items(workspace_id uuid,day_number integer,source_post_id uuid,status text);
CREATE TABLE public.channel_posts(id uuid PRIMARY KEY,workspace_id uuid,prompt_version_id uuid,prompt_id uuid,caption text,image_path text);
CREATE TABLE public.prompt_versions(id uuid PRIMARY KEY,workspace_id uuid,parts jsonb);
CREATE TABLE public.prompts(id uuid PRIMARY KEY,workspace_id uuid,title text);
CREATE TABLE storage.objects(bucket_id text,name text,metadata jsonb);
CREATE TABLE vault.decrypted_secrets(name text,decrypted_secret text);
CREATE TABLE net.fixture_calls(id bigint GENERATED ALWAYS AS IDENTITY,url text);
CREATE FUNCTION net.http_post(url text,headers jsonb,body jsonb,timeout_milliseconds integer) RETURNS bigint LANGUAGE plpgsql AS $$ DECLARE n bigint; BEGIN IF url<>'http://fixture.invalid/functions/v1/job-worker' THEN RAISE EXCEPTION 'NETWORK_DENIED'; END IF; INSERT INTO net.fixture_calls(url) VALUES(url) RETURNING id INTO n; RETURN n; END $$;
INSERT INTO vault.decrypted_secrets VALUES ('prompt_viral_staging_project_url','http://fixture.invalid'),('prompt_viral_staging_job_worker_secret','fixture-not-a-real-key');
INSERT INTO workspaces(id,status) VALUES('00000000-0000-4000-8000-000000000001','ACTIVE');
INSERT INTO purchase_orders(id,workspace_id,order_number,product_label,amount_idr,status,gateway_transaction_id,gateway_requested_amount_idr,gateway_total_amount_idr) VALUES
('00000000-0000-4000-8000-000000000010','00000000-0000-4000-8000-000000000001','FIXTURE-10','PEBISNIS DIGITAL TELEGRAM',100000,'PENDING_PAYMENT','fixture-tx-10',100000,101000),
('00000000-0000-4000-8000-000000000011','00000000-0000-4000-8000-000000000001','FIXTURE-11','PEBISNIS DIGITAL TELEGRAM',100000,'PENDING_PAYMENT','fixture-tx-11',100000,101000);
DO $$ DECLARE n integer;p uuid;v uuid;c uuid;w uuid:='00000000-0000-4000-8000-000000000001'; BEGIN FOR n IN 1..365 LOOP p:=gen_random_uuid();v:=gen_random_uuid();c:=gen_random_uuid(); INSERT INTO prompts VALUES(p,w,'Fixture '||n); INSERT INTO prompt_versions VALUES(v,w,jsonb_build_array('EPS '||n||' - PIKIR'||chr(10)||'Fixture '||n)); INSERT INTO channel_posts VALUES(c,w,v,p,'PIKIR','fixture/'||n||'.png'); INSERT INTO content_365_items VALUES(w,n,c,'ACTIVE'); INSERT INTO storage.objects VALUES('channel-post-images','fixture/'||n||'.png','{"size":1}'); END LOOP; END $$;
