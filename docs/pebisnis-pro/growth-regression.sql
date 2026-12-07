-- Run after mentor-regression.sql on disposable fixtures only.
\ir growth-engine.sql
begin;
do $$
declare w uuid; owner_id uuid:=gen_random_uuid(); stranger uuid:=gen_random_uuid(); d date:=(now() at time zone 'Asia/Jakarta')::date; t jsonb; task uuid; lease uuid; a uuid; b uuid; c uuid; campaign uuid; campaign_code text; refcode text;
begin
 select workspace_id into w from public.pd_pro_settings;
 insert into public.workspace_members(workspace_id,auth_user_id,role,status) values(w,owner_id,'OWNER','ACTIVE');
 begin
  perform public.pd_growth_plan(stranger,w,d);raise exception 'expected owner denial';
 exception when raise_exception then if sqlerrm<>'OWNER_REQUIRED' then raise;end if;end;
 if public.pd_growth_plan(owner_id,w,d)<>6 then raise exception 'expected six agent tasks';end if;
 if public.pd_growth_plan(owner_id,w,d)<>0 then raise exception 'duplicate daily plan';end if;
 if public.pd_growth_claim(w,'HUNTER') is not null then raise exception 'disabled queue accepted';end if;
 update public.pd_growth_settings set enabled=true where workspace_id=w;
 t:=public.pd_growth_claim(w,'HUNTER');task:=(t->>'id')::uuid;lease:=(t->>'lease_token')::uuid;
 if t->>'agent' is distinct from 'HUNTER' then raise exception 'wrong agent task';end if;
 if public.pd_growth_claim(w,'HUNTER') is not null then raise exception 'duplicate lease';end if;
 if public.pd_growth_complete(w,'MARKETER',task,lease,'{"draft":"example"}') then raise exception 'role mismatch';end if;
 if public.pd_growth_complete(w,'HUNTER',task,gen_random_uuid(),'{"draft":"example"}') then raise exception 'lease mismatch';end if;
 if not public.pd_growth_complete(w,'HUNTER',task,lease,'{"draft":"example"}') then raise exception 'completion failed';end if;
 if public.pd_growth_complete(w,'HUNTER',task,lease,'{"draft":"example"}') then raise exception 'replay accepted';end if;
 if not public.pd_growth_review(owner_id,w,task,true) then raise exception 'review failed';end if;
 if public.pd_growth_review(owner_id,w,task,false) then raise exception 'review replay accepted';end if;
 insert into public.pd_growth_campaign(workspace_id,channel,title,active) values(w,'THREADS','Fixture',true) returning id,code into campaign,campaign_code;
 insert into public.users(workspace_id,private_chat_id) values(w,41) returning id into a;
 refcode:=public.pd_register_member(a)->>'referral_code';
 insert into public.users(workspace_id,private_chat_id) values(w,42) returning id into b;
 perform public.pd_register_member(b,refcode);
 perform public.pd_growth_register(b,campaign_code);
 if exists(select 1 from public.pd_growth_attribution where user_id=b) then raise exception 'affiliate attribution overwritten';end if;
 insert into public.users(workspace_id,private_chat_id) values(w,43) returning id into c;
 perform public.pd_growth_register(c,campaign_code);
 perform public.pd_register_member(c,refcode);
 if (select campaign_id from public.pd_growth_attribution where user_id=c) is distinct from campaign then raise exception 'campaign attribution missing';end if;
 if exists(select 1 from public.pd_referral where referred_user_id=c) then raise exception 'campaign attribution overwritten';end if;
 if has_function_privilege('anon','public.pd_growth_claim(uuid,text)','execute') then raise exception 'public queue access';end if;
 raise notice 'Growth regression assertions passed';
end $$;
rollback;
