-- psql -v ON_ERROR_STOP=1 -f regression.sql
-- Run ONLY on disposable empty PostgreSQL test database, as its owner.
-- Stub schema models required columns; not a replacement for full Supabase staging tests.
create role anon;
create role authenticated;
create role service_role bypassrls;
create table public.workspaces(id uuid primary key default gen_random_uuid(),slug text,status text);
create table public.users(id uuid primary key default gen_random_uuid(),workspace_id uuid references public.workspaces(id),private_chat_id bigint);
create table public.purchase_orders(
 id uuid primary key default gen_random_uuid(),user_id uuid references public.users(id),workspace_id uuid references public.workspaces(id),
 product_label text,amount_idr bigint,base_amount_idr bigint,discount_amount_idr bigint,unique_code_amount_idr bigint,
 private_chat_id bigint,status text,source text,created_at timestamptz default now(),paid_at timestamptz,is_test boolean default false,
 gateway_is_test boolean,payment_gateway text,gateway_status text,gateway_transaction_id text,payment_reference text,gateway_requested_amount_idr bigint
);
insert into public.workspaces(slug,status) values('prompt-viral','ACTIVE');
\ir foundation.sql
\ir membership-engine.sql
begin;
do $$
declare w uuid; u uuid; b uuid; c uuid; d uuid; x uuid; other uuid; code text; q uuid; t jsonb;
begin
 select workspace_id into w from public.pd_pro_settings;
 insert into public.users(workspace_id,private_chat_id) values(w,1) returning id into u;
 t:=public.pd_register_member(u); code:=t->>'referral_code';
 insert into public.users(workspace_id,private_chat_id) values(w,2) returning id into b;
 perform public.pd_register_member(b,code);
 insert into public.users(workspace_id,private_chat_id) values(w,3) returning id into c;
 perform public.pd_register_member(c,code);
 insert into public.users(workspace_id,private_chat_id) values(w,4) returning id into d;
 perform public.pd_register_member(d);
 insert into public.users(workspace_id,private_chat_id) values(w,5) returning id into x;
 perform public.pd_register_member(x,code);
 begin
  perform public.pd_create_pro_order(b);
  raise exception 'expected disabled checkout';
 exception when raise_exception then if sqlerrm<>'PRO_CHECKOUT_DISABLED' then raise; end if; end;
 update public.pd_pro_settings set enabled=true where workspace_id=w;
 -- Referral lock: second valid code cannot overwrite original.
 perform public.pd_register_member(b,(select referral_code from public.pd_membership where user_id=d));
 if (select referrer_user_id from public.pd_referral where referred_user_id=b) is distinct from u then raise exception 'referral overwritten'; end if;
 -- FREE affiliate.
 t:=public.pd_create_pro_order(b); q:=(t->>'order_id')::uuid;
 if (public.pd_create_pro_order(b)->>'order_id')::uuid is distinct from q then raise exception 'duplicate reservation'; end if;
 begin
  perform public.pd_settle_pro_order(q); raise exception 'expected unpaid rejection';
 exception when raise_exception then if sqlerrm<>'PAYMENT_NOT_VERIFIED' then raise; end if; end;
 update public.purchase_orders set status='PAID',paid_at=now(),gateway_is_test=false,payment_gateway='BUATQRIS',gateway_status='success',gateway_transaction_id='test-b',payment_reference='BUATQRIS-test-b',gateway_requested_amount_idr=99000 where id=q;
 t:=public.pd_settle_pro_order(q);
 if (t->>'commission_idr')::bigint is distinct from 19800 then raise exception 'FREE commission mismatch'; end if;
 if (public.pd_settle_pro_order(q)->>'replay') is distinct from 'true' then raise exception 'replay not detected'; end if;
 if (select count(*) from public.pd_commission where order_id=q)<>1 then raise exception 'duplicate commission'; end if;
 -- Direct purchase upgrades referrer; previous commission unchanged.
 t:=public.pd_create_pro_order(u); q:=(t->>'order_id')::uuid;
 update public.purchase_orders set status='PAID',paid_at=now(),gateway_is_test=false,payment_gateway='BUATQRIS',gateway_status='success',gateway_transaction_id='test-u',payment_reference='BUATQRIS-test-u',gateway_requested_amount_idr=99000 where id=q;
 t:=public.pd_settle_pro_order(q);
 if (t->>'commission_idr')::bigint is distinct from 0 then raise exception 'direct commission mismatch'; end if;
 -- Existing referral, now PRO affiliate.
 t:=public.pd_create_pro_order(c); q:=(t->>'order_id')::uuid;
 update public.purchase_orders set status='PAID',paid_at=now(),gateway_is_test=false,payment_gateway='BUATQRIS',gateway_status='success',gateway_transaction_id='test-c',payment_reference='BUATQRIS-test-c',gateway_requested_amount_idr=99000 where id=q;
 t:=public.pd_settle_pro_order(q);
 if (t->>'commission_idr')::bigint is distinct from 49500 then raise exception 'PRO commission mismatch'; end if;
 if (select sum(commission_idr) from public.pd_commission where affiliate_id=u) is distinct from 69300::numeric then raise exception 'historical commission changed'; end if;
 -- Test payment never activates membership.
 t:=public.pd_create_pro_order(x); q:=(t->>'order_id')::uuid;
 update public.purchase_orders set status='PAID',paid_at=now(),gateway_is_test=true,payment_gateway='BUATQRIS',gateway_status='success',gateway_transaction_id='test-x',payment_reference='BUATQRIS-test-x',gateway_requested_amount_idr=99000 where id=q;
 begin
  perform public.pd_settle_pro_order(q); raise exception 'expected test rejection';
 exception when raise_exception then if sqlerrm<>'PAYMENT_NOT_VERIFIED' then raise; end if; end;
 update public.purchase_orders set gateway_is_test=false,gateway_requested_amount_idr=98000 where id=q;
 begin
  perform public.pd_settle_pro_order(q); raise exception 'expected amount rejection';
 exception when raise_exception then if sqlerrm<>'PAYMENT_NOT_VERIFIED' then raise; end if; end;
 if (select tier from public.pd_membership where user_id=x) is distinct from 'FREE' then raise exception 'invalid payment upgraded'; end if;
 if has_function_privilege('anon','public.pd_settle_pro_order(uuid)','execute') or has_function_privilege('authenticated','public.pd_create_pro_order(uuid)','execute') then raise exception 'public access to money RPC'; end if;
 raise notice 'PRO regression assertions passed';
end $$;
rollback;
