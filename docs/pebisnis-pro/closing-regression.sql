-- Disposable fixture after growth-regression.sql.
\ir closing-engine.sql
begin;
do $$
declare w uuid; a uuid;b uuid;c uuid; t jsonb;
begin
 select workspace_id into w from public.pd_pro_settings;
 insert into public.users(workspace_id,private_chat_id) values(w,51) returning id into a;
 insert into public.users(workspace_id,private_chat_id) values(w,52) returning id into b;
 insert into public.users(workspace_id,private_chat_id) values(w,53) returning id into c;
 perform public.pd_register_member(a);
 perform public.pd_register_member(b);
 perform public.pd_register_member(c);
 if public.pd_closing_event(a,'OPT_IN')->>'status'<>'DISABLED' then raise exception 'disabled reminder accepted';end if;
 update public.pd_closing_settings set enabled=true where workspace_id=w;
 perform public.pd_closing_event(a,'INTEREST');
 if exists(select 1 from public.pd_closing_reminder where user_id=a) then raise exception 'interest implies consent';end if;
 if public.pd_closing_event(a,'OPT_IN')->>'status'<>'OPTED_IN' then raise exception 'consent failed';end if;
 if public.pd_closing_event(a,'OPT_IN')->>'status'<>'ALREADY_SCHEDULED_OR_USED' then raise exception 'duplicate consent';end if;
 if (select count(*) from public.pd_closing_reminder where user_id=a)<>2 then raise exception 'reminder limit failed';end if;
 perform public.pd_closing_event(a,'OPT_OUT');
 if exists(select 1 from public.pd_closing_reminder where user_id=a and status='QUEUED') then raise exception 'opt-out failed';end if;
 update public.pd_membership set tier='PRO',upgraded_at=now() where user_id=b;
 if public.pd_closing_event(b,'OPT_IN')->>'status'<>'ALREADY_PRO' then raise exception 'paid member scheduled';end if;
 perform public.pd_closing_event(c,'OPT_IN');
 -- Test claim safety for an existing pending order. Due time is moved into the past;
 -- outside working hours the function must return null anyway.
 update public.pd_closing_reminder set due_at=now()-interval '1 hour' where user_id=c;
 update public.pd_pro_settings set enabled=true where workspace_id=w;
 perform public.pd_create_pro_order(c);
 if public.pd_closing_claim(w) is not null then raise exception 'pending payment reminder claimed';end if;
 t:=public.pd_closing_overview(w,now()-interval '1 hour',now()+interval '1 hour');
 if (t->'cohort'->>'registered')::integer<>3 or (t->'cohort'->>'interested')::integer<>1 or (t->'cohort'->>'checkout')::integer<>1 or (t->'cohort'->>'converted')::integer<>0 then raise exception 'cohort counts incorrect';end if;
 if has_function_privilege('anon','public.pd_closing_claim(uuid)','execute') then raise exception 'public closing queue';end if;
 raise notice 'Closing regression assertions passed';
end $$;
rollback;
