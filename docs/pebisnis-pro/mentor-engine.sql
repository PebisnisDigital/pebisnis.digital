-- Phase 5: mentor data, quota and idempotent consultation reservations.
-- Requires admin-payout.sql. Disabled by default; no external calls from SQL.
begin;
alter table public.pd_pro_settings add column mentor_enabled boolean not null default false;
alter table public.pd_pro_settings add column mentor_daily_limit integer not null default 5 check(mentor_daily_limit between 1 and 30);
create table public.pd_mentor_profile (
 user_id uuid primary key references public.pd_membership(user_id),
 goal text not null default '' check(char_length(goal)<=500),
 progress text not null default '' check(char_length(progress)<=1000),
 updated_at timestamptz not null default now()
);
create table public.pd_mentor_request (
 id uuid primary key default gen_random_uuid(),
 user_id uuid not null references public.pd_membership(user_id),
 request_key text not null check(char_length(request_key) between 1 and 100),
 kind text not null check(kind in ('QUESTION','MISSION')),
 question text not null check(char_length(question) between 1 and 1000),
 status text not null default 'PROCESSING' check(status in ('PROCESSING','DONE','FAILED')),
 answer text check(char_length(answer)<=3000),
 created_at timestamptz not null default now(),
 completed_at timestamptz,
 unique(user_id,request_key)
);
create index pd_mentor_user_time_idx on public.pd_mentor_request(user_id,created_at desc);
alter table public.pd_mentor_profile enable row level security;
alter table public.pd_mentor_request enable row level security;
revoke all on public.pd_mentor_profile,public.pd_mentor_request from public,anon,authenticated;
grant select,insert,update,delete on public.pd_mentor_profile,public.pd_mentor_request to service_role;

create function public.pd_mentor_reserve(p_user uuid,p_key text,p_kind text,p_question text)
returns jsonb language plpgsql security invoker set search_path='' as $$
declare m public.pd_membership; s public.pd_pro_settings; r public.pd_mentor_request; used integer; day_start timestamptz;
begin
 select * into m from public.pd_membership where user_id=p_user for update;
 if not found or m.tier<>'PRO' or m.mentor_until is null or m.mentor_until<=now() then
  return jsonb_build_object('status','NO_ENTITLEMENT');
 end if;
 select * into s from public.pd_pro_settings where workspace_id=m.workspace_id;
 if not found or not s.mentor_enabled then return jsonb_build_object('status','DISABLED'); end if;
 select * into r from public.pd_mentor_request where user_id=p_user and request_key=p_key;
 if found then return jsonb_build_object('status',r.status,'id',r.id,'answer',r.answer); end if;
 day_start:=date_trunc('day',now() at time zone 'Asia/Jakarta') at time zone 'Asia/Jakarta';
 select count(*) into used from public.pd_mentor_request where user_id=p_user and created_at>=day_start;
 if used>=s.mentor_daily_limit then return jsonb_build_object('status','LIMIT_REACHED'); end if;
 insert into public.pd_mentor_request(user_id,request_key,kind,question) values(p_user,p_key,p_kind,btrim(p_question)) returning * into r;
 return jsonb_build_object('status','RESERVED','id',r.id,'remaining',s.mentor_daily_limit-used-1);
end $$;
revoke all on function public.pd_mentor_reserve(uuid,text,text,text) from public,anon,authenticated;
grant execute on function public.pd_mentor_reserve(uuid,text,text,text) to service_role;

-- Explicit opt-in notes, not inferred sensitive traits. Caller uses authenticated Telegram identity.
create function public.pd_mentor_note(p_user uuid,p_field text,p_value text)
returns boolean language plpgsql security invoker set search_path='' as $$
begin
 if not exists(select 1 from public.pd_membership where user_id=p_user) then return false; end if;
 if p_field='RESET' then
  delete from public.pd_mentor_profile where user_id=p_user;
  -- Keep today's quota reservation; remove question and answer content.
  update public.pd_mentor_request set question='[deleted]',answer=null,status=case when status='PROCESSING' then 'FAILED' else status end where user_id=p_user;
 elsif p_field='GOAL' then
  insert into public.pd_mentor_profile(user_id,goal) values(p_user,btrim(p_value))
  on conflict(user_id) do update set goal=excluded.goal,updated_at=now();
 elsif p_field='PROGRESS' then
  insert into public.pd_mentor_profile(user_id,progress) values(p_user,btrim(p_value))
  on conflict(user_id) do update set progress=excluded.progress,updated_at=now();
 else raise exception 'INVALID_NOTE_FIELD'; end if;
 return true;
end $$;
revoke all on function public.pd_mentor_note(uuid,text,text) from public,anon,authenticated;
grant execute on function public.pd_mentor_note(uuid,text,text) to service_role;

-- Pull only a bounded set of relevant lessons from the existing 365 curriculum.
-- No full library dump or member identity in model context.
create function public.pd_mentor_lessons(p_user uuid,p_query text)
returns table(day_number integer,title text,excerpt text)
language sql stable security invoker set search_path='' as $$
 select ci.day_number::integer,coalesce(nullif(p.title,''),'EPS '||ci.day_number),left(pv.parts::text,1800)
 from public.pd_membership m
 join public.pd_pro_settings s on s.workspace_id=m.workspace_id
 join public.content_365_items ci on ci.workspace_id=m.workspace_id and ci.status='ACTIVE'
 join public.channel_posts cp on cp.id=ci.source_post_id and cp.workspace_id=m.workspace_id
 join public.prompt_versions pv on pv.id=cp.prompt_version_id and pv.workspace_id=m.workspace_id
 left join public.prompts p on p.id=cp.prompt_id and p.workspace_id=m.workspace_id
 where m.user_id=p_user and m.tier='PRO' and m.mentor_until>now() and s.mentor_enabled
 and to_tsvector('simple',coalesce(p.title,'')||' '||coalesce(cp.caption,'')||' '||pv.parts::text)
 @@ plainto_tsquery('simple',left(p_query,200))
 order by ci.day_number limit 3;
$$;
revoke all on function public.pd_mentor_lessons(uuid,text) from public,anon,authenticated;
grant execute on function public.pd_mentor_lessons(uuid,text) to service_role;
commit;
