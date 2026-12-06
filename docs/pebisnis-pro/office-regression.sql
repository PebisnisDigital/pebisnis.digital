-- Run after closing-regression.sql on disposable database only.
\ir office-engine.sql
begin;
do $$
declare w uuid; own uuid:=gen_random_uuid(); bad uuid:=gen_random_uuid(); a uuid; b uuid; q uuid; t jsonb; n jsonb; d timestamptz:=now();
begin
 select workspace_id into w from public.pd_pro_settings;
 insert into public.workspace_members(workspace_id,auth_user_id,role,status) values(w,own,'OWNER','ACTIVE');
 begin
  perform public.pd_office_report(bad,w,d-interval '1 day',d+interval '1 day');raise exception 'expected owner denial';
 exception when raise_exception then if sqlerrm<>'OWNER_REQUIRED' then raise;end if;end;
 insert into public.users(workspace_id,private_chat_id) values(w,81) returning id into a;
 insert into public.users(workspace_id,private_chat_id) values(w,82) returning id into b;
 perform public.pd_register_member(a);
 perform public.pd_register_member(b,public.pd_register_member(a)->>'referral_code');
 update public.pd_pro_settings set enabled=true where workspace_id=w;
 q:=(public.pd_create_pro_order(b)->>'order_id')::uuid;
 update public.purchase_orders set status='PAID',paid_at=now(),gateway_is_test=false,payment_gateway='BUATQRIS',gateway_status='success',gateway_transaction_id='fixture-office',payment_reference='BUATQRIS-fixture-office',gateway_requested_amount_idr=99000 where id=q;
 perform public.pd_settle_pro_order(q);
 t:=public.pd_office_report(own,w,d-interval '1 day',d+interval '1 day');
 if (t->'sales'->>'sales_count')::integer<>1 or (t->'sales'->>'product_sales_idr')::bigint<>99000 or (t->'sales'->>'accrued_commission_idr')::bigint<>19800 then raise exception 'report totals mismatch';end if;
 if (t->'sources'->0->>'source') is distinct from 'AFFILIATE' then raise exception 'source mismatch';end if;
 n:=public.pd_office_claim_notice(own,w);
 if (n->>'order_id')::uuid is distinct from q then raise exception 'notice not claimed';end if;
 if public.pd_office_claim_notice(own,w) is not null then raise exception 'duplicate notice claim';end if;
 if public.pd_office_finish_notice(w,q,gen_random_uuid(),'SENT') then raise exception 'invalid lease accepted';end if;
 if not public.pd_office_finish_notice(w,q,(n->>'lease_token')::uuid,'SENT') then raise exception 'notice not completed';end if;
 if public.pd_office_finish_notice(w,q,(n->>'lease_token')::uuid,'SENT') then raise exception 'duplicate completion';end if;
 perform public.pd_owner_action(own,w,'REFUND_REVIEW',q,'office-fixture-refund');
 t:=public.pd_office_report(own,w,d-interval '1 day',d+interval '1 day');
 if (t->'sales'->>'sales_count')::integer<>0 or (t->>'refunds_recorded_idr')::bigint<>99000 then raise exception 'refund report mismatch';end if;
 if has_function_privilege('anon','public.pd_office_report(uuid,uuid,timestamptz,timestamptz)','execute') then raise exception 'public finance access';end if;
 raise notice 'Office regression assertions passed';
end $$;
rollback;
