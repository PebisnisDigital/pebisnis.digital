-- Disposable fixture after admin-regression.sql.
\ir mentor-engine.sql
begin;
do $$
declare w uuid; a uuid; b uuid; t jsonb; rid uuid;
begin
 select workspace_id into w from public.pd_pro_settings;
 insert into public.users(workspace_id,private_chat_id) values(w,31) returning id into a;
 insert into public.users(workspace_id,private_chat_id) values(w,32) returning id into b;
 perform public.pd_register_member(a);
 perform public.pd_register_member(b);
 if public.pd_mentor_reserve(a,'free','QUESTION','jualan')->>'status'<>'NO_ENTITLEMENT' then raise exception 'FREE unexpectedly entitled';end if;
 update public.pd_membership set tier='PRO',upgraded_at=now(),mentor_until=now()+interval '1 day' where user_id=b;
 if public.pd_mentor_reserve(b,'disabled','QUESTION','jualan')->>'status'<>'DISABLED' then raise exception 'disabled mentor accepted';end if;
 update public.pd_pro_settings set mentor_enabled=true,mentor_daily_limit=1 where workspace_id=w;
 perform public.pd_mentor_note(b,'GOAL','Belajar affiliate');
 perform public.pd_mentor_note(b,'PROGRESS','Sudah punya toko');
 t:=public.pd_mentor_reserve(b,'test-one','QUESTION','jualan');rid:=(t->>'id')::uuid;
 if t->>'status'<>'RESERVED' then raise exception 'not reserved';end if;
 if public.pd_mentor_reserve(b,'test-one','QUESTION','jualan')->>'status'<>'PROCESSING' then raise exception 'duplicate not blocked';end if;
 update public.pd_mentor_request set status='DONE',answer='Contoh',completed_at=now() where id=rid;
 if public.pd_mentor_reserve(b,'test-one','QUESTION','jualan')->>'answer'<>'Contoh' then raise exception 'replay failed';end if;
 if public.pd_mentor_reserve(b,'test-two','MISSION','jualan')->>'status'<>'LIMIT_REACHED' then raise exception 'quota failed';end if;
 perform public.pd_mentor_note(b,'RESET','');
 if exists(select 1 from public.pd_mentor_profile where user_id=b) or exists(select 1 from public.pd_mentor_request where user_id=b and answer is not null) then raise exception 'reset failed';end if;
 if public.pd_mentor_reserve(b,'test-three','QUESTION','jualan')->>'status'<>'LIMIT_REACHED' then raise exception 'reset bypassed quota';end if;
 update public.pd_membership set mentor_until=now()-interval '1 second' where user_id=b;
 if public.pd_mentor_reserve(b,'expired','QUESTION','jualan')->>'status'<>'NO_ENTITLEMENT' then raise exception 'expired accepted';end if;
 if has_function_privilege('anon','public.pd_mentor_reserve(uuid,text,text,text)','execute') then raise exception 'public mentor access';end if;
 raise notice 'Mentor regression assertions passed';
end $$;
rollback;
