-- Run in same disposable DB AFTER regression.sql, never production.
create table public.workspace_members(workspace_id uuid,auth_user_id uuid,role text,status text);
-- Minimal library schema for SQL compile/entitlement checks.
create schema extensions;
create extension pgcrypto with schema extensions;
create schema storage;
create table storage.objects(bucket_id text,name text,metadata jsonb);
create table public.member_library_links(token_hash text primary key,order_id uuid,expires_at timestamptz);
create table public.content_365_items(day_number integer,workspace_id uuid,status text,source_post_id uuid);
create table public.channel_posts(id uuid,workspace_id uuid,caption text,prompt_version_id uuid,prompt_id uuid,image_path text);
create table public.prompt_versions(id uuid,workspace_id uuid,parts jsonb);
create table public.prompts(id uuid,workspace_id uuid,title text);
\ir library-affiliate.sql
\ir admin-payout.sql
begin;
do $$
declare w uuid; owner uuid:=gen_random_uuid(); intruder uuid:=gen_random_uuid(); a uuid;b uuid;q uuid;t jsonb;code text;
begin
 select workspace_id into w from public.pd_pro_settings;
 insert into public.workspace_members values(w,owner,'OWNER','ACTIVE');
 begin
  perform public.pd_owner_settings(intruder,w,99000,20,50,30,14);raise exception 'expected owner denial';
 exception when raise_exception then if sqlerrm<>'OWNER_REQUIRED' then raise;end if;end;
 perform public.pd_owner_settings(owner,w,99000,20,50,30,14);
 update public.pd_pro_settings set enabled=true where workspace_id=w;
 insert into public.users(workspace_id,private_chat_id) values(w,11) returning id into a;
 code:=public.pd_register_member(a)->>'referral_code';
 insert into public.users(workspace_id,private_chat_id) values(w,12) returning id into b;
 perform public.pd_register_member(b,code);
 q:=(public.pd_create_pro_order(b)->>'order_id')::uuid;
 update public.purchase_orders set status='PAID',paid_at=now(),gateway_is_test=false,payment_gateway='BUATQRIS',gateway_status='success',gateway_transaction_id='fixture-admin',payment_reference='BUATQRIS-fixture-admin',gateway_requested_amount_idr=99000 where id=q;
 perform public.pd_settle_pro_order(q);
 if not public.pd_library_order_allowed(q) then raise exception 'library missing';end if;
 begin
  perform public.pd_owner_action(owner,w,'RELEASE',q);raise exception 'expected hold';
 exception when raise_exception then if sqlerrm<>'COMMISSION_NOT_RELEASABLE' then raise;end if;end;
 update public.pd_commission set recorded_at=now()-interval '15 days' where order_id=q;
 perform public.pd_owner_action(owner,w,'RELEASE',q);
 t:=public.pd_request_payout(a,q);
 if t->>'status'<>'REQUESTED' then raise exception 'request missing';end if;
 perform public.pd_request_payout(a,q);
 if (select count(*) from public.pd_payout where order_id=q)<>1 then raise exception 'duplicate payout';end if;
 perform public.pd_owner_action(owner,w,'APPROVE',q);
 perform public.pd_owner_action(owner,w,'RECORD_PAID',q,'fixture-transfer-1');
 begin
  perform public.pd_owner_action(owner,w,'RECORD_PAID',q,'fixture-transfer-2');raise exception 'expected duplicate denial';
 exception when raise_exception then if sqlerrm<>'PAYOUT_NOT_RECORDABLE' then raise;end if;end;
 perform public.pd_owner_action(owner,w,'REFUND_REVIEW',q,'fixture-refund');
 if public.pd_library_order_allowed(q) then raise exception 'refund access not revoked';end if;
 if (select status from public.pd_commission where order_id=q)<>'PAID' then raise exception 'historical paid status corrupted';end if;
 if has_function_privilege('anon','public.pd_owner_action(uuid,uuid,text,uuid,text)','execute') then raise exception 'public money RPC';end if;
 raise notice 'Admin/payout regression assertions passed';
end $$;
rollback;
