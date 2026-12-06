-- Growth foundation: no social publishing or unsolicited messaging.
-- Apply after mentor-engine.sql in staging.
begin;
create table public.pd_growth_settings(
 workspace_id uuid primary key references public.pd_pro_settings(workspace_id),
 enabled boolean not null default false,
 daily_join_target integer not null default 100 check(daily_join_target between 0 and 10000),
 daily_pro_target integer not null default 5 check(daily_pro_target between 0 and 10000),
 daily_task_limit integer not null default 30 check(daily_task_limit between 6 and 200)
);
insert into public.pd_growth_settings(workspace_id) select workspace_id from public.pd_pro_settings;
create table public.pd_growth_task(
 id uuid primary key default gen_random_uuid(),
 workspace_id uuid not null references public.pd_growth_settings(workspace_id),
 business_day date not null,
 agent text not null check(agent in ('MANAGER','HUNTER','MARKETER','EDUCATOR','CLOSER','AFFILIATE')),
 task_key text not null check(char_length(task_key) between 1 and 100),
 brief text not null check(char_length(brief) between 1 and 2000),
 status text not null default 'QUEUED' check(status in ('QUEUED','RUNNING','REVIEW','APPROVED','REJECTED','FAILED')),
 result jsonb check(octet_length(result::text)<=30000),
 lease_token uuid,
 leased_at timestamptz,
 created_at timestamptz not null default now(),
 reviewed_at timestamptz,
 reviewed_by uuid,
 unique(workspace_id,business_day,task_key)
);
create index pd_growth_task_queue_idx on public.pd_growth_task(workspace_id,agent,status,created_at);
create table public.pd_growth_campaign(
 id uuid primary key default gen_random_uuid(),
 workspace_id uuid not null references public.pd_growth_settings(workspace_id),
 code text unique not null default replace(gen_random_uuid()::text,'-',''),
 channel text not null check(channel in ('THREADS','INSTAGRAM','FACEBOOK','TIKTOK','WEB','TELEGRAM','OTHER')),
 title text not null check(char_length(title) between 1 and 200),
 active boolean not null default false,
 created_at timestamptz not null default now(),
 unique(workspace_id,id)
);
create table public.pd_growth_attribution(
 user_id uuid primary key,
 workspace_id uuid not null,
 campaign_id uuid not null,
 created_at timestamptz not null default now(),
 foreign key(workspace_id,user_id) references public.pd_membership(workspace_id,user_id),
 foreign key(workspace_id,campaign_id) references public.pd_growth_campaign(workspace_id,id)
);
alter table public.pd_growth_settings enable row level security;
alter table public.pd_growth_task enable row level security;
alter table public.pd_growth_campaign enable row level security;
alter table public.pd_growth_attribution enable row level security;
revoke all on public.pd_growth_settings,public.pd_growth_task,public.pd_growth_campaign,public.pd_growth_attribution from public,anon,authenticated;
grant select,insert,update on public.pd_growth_settings,public.pd_growth_task,public.pd_growth_campaign to service_role;
grant select,insert on public.pd_growth_attribution to service_role;

-- Owner creates a deterministic daily plan. No agent actions execute here.
create function public.pd_growth_plan(p_actor uuid,p_workspace uuid,p_day date)
returns integer language plpgsql security invoker set search_path='' as $$
declare s public.pd_growth_settings; n integer;
begin
 if not exists(select 1 from public.workspace_members where workspace_id=p_workspace and auth_user_id=p_actor and role='OWNER' and status='ACTIVE') then raise exception 'OWNER_REQUIRED';end if;
 select * into s from public.pd_growth_settings where workspace_id=p_workspace for update;
 if not found then raise exception 'GROWTH_NOT_CONFIGURED';end if;
 if p_day is distinct from (now() at time zone 'Asia/Jakarta')::date then raise exception 'INVALID_BUSINESS_DAY';end if;
 insert into public.pd_growth_task(workspace_id,business_day,agent,task_key,brief)
 select p_workspace,p_day,v.agent,lower(v.agent)||':daily',v.brief from (values
 ('MANAGER','Rancang prioritas berdasarkan data nyata. Target member baru: '||s.daily_join_target||'; target upgrade: '||s.daily_pro_target||'. Target bukan hasil.'),
 ('HUNTER','Susun keyword dan peluang publik yang relevan. Hanya riset atau draft respons, tanpa DM massal, scraping privat atau auto-add.'),
 ('MARKETER','Siapkan tiga konten edukasi TOFU dengan CTA bergabung gratis. Tidak mempublikasikan.'),
 ('EDUCATOR','Siapkan satu topik praktik dan pertanyaan diskusi sesuai kurikulum. Jangan mengubah kalender aktif.'),
 ('CLOSER','Buat skrip respons untuk orang yang secara sukarela bertanya tentang PRO. Tidak mengirim pesan.'),
 ('AFFILIATE','Buat amunisi ajakan komunitas gratis dan edukasi komisi. Tidak mengirim broadcast.')
 ) as v(agent,brief) on conflict(workspace_id,business_day,task_key) do nothing;
 get diagnostics n=row_count;
 return n;
end $$;
-- Single task lease; uncertain external results are reviewed, never automatically repeated.
create function public.pd_growth_claim(p_workspace uuid,p_agent text)
returns jsonb language plpgsql security invoker set search_path='' as $$
declare t public.pd_growth_task;
begin
 if not exists(select 1 from public.pd_growth_settings where workspace_id=p_workspace and enabled) then return null;end if;
 select * into t from public.pd_growth_task where workspace_id=p_workspace and agent=p_agent and status='QUEUED'
 and business_day=(now() at time zone 'Asia/Jakarta')::date order by created_at,id limit 1 for update skip locked;
 if not found then return null;end if;
 update public.pd_growth_task set status='RUNNING',lease_token=gen_random_uuid(),leased_at=now() where id=t.id returning * into t;
 return jsonb_build_object('id',t.id,'lease_token',t.lease_token,'agent',t.agent,'brief',t.brief,'business_day',t.business_day);
end $$;
create function public.pd_growth_complete(p_workspace uuid,p_agent text,p_task uuid,p_lease uuid,p_result jsonb,p_failed boolean default false)
returns boolean language plpgsql security invoker set search_path='' as $$
begin
 if p_result is null or jsonb_typeof(p_result)<>'object' or octet_length(p_result::text)>30000 then raise exception 'INVALID_RESULT';end if;
 update public.pd_growth_task set status=case when p_failed then 'FAILED' else 'REVIEW' end,result=p_result,lease_token=null
 where id=p_task and workspace_id=p_workspace and agent=p_agent and status='RUNNING' and lease_token=p_lease;
 return found;
end $$;
create function public.pd_growth_review(p_actor uuid,p_workspace uuid,p_task uuid,p_approve boolean)
returns boolean language plpgsql security invoker set search_path='' as $$
begin
 if not exists(select 1 from public.workspace_members where workspace_id=p_workspace and auth_user_id=p_actor and role='OWNER' and status='ACTIVE') then raise exception 'OWNER_REQUIRED';end if;
 update public.pd_growth_task set status=case when p_approve then 'APPROVED' else 'REJECTED' end,reviewed_at=now(),reviewed_by=p_actor
 where id=p_task and workspace_id=p_workspace and status='REVIEW';
 return found;
end $$;
-- Campaign signup only on first registration. Affiliate first-touch has precedence.
-- Same transaction as registration avoids claiming old members or double attribution.
create function public.pd_growth_register(p_user uuid,p_campaign_code text)
returns jsonb language plpgsql security invoker set search_path='' as $$
declare w uuid; c uuid; r jsonb;
begin
 select workspace_id into w from public.users where id=p_user;
 select id into c from public.pd_growth_campaign where workspace_id=w and code=lower(btrim(p_campaign_code)) and active;
 r:=public.pd_register_member(p_user,null);
 if c is not null and (r->>'created')::boolean and not exists(select 1 from public.pd_referral where referred_user_id=p_user) then
 insert into public.pd_growth_attribution(user_id,workspace_id,campaign_id) values(p_user,w,c) on conflict(user_id) do nothing;
 end if;
 return r;
end $$;
revoke all on function public.pd_growth_plan(uuid,uuid,date),public.pd_growth_claim(uuid,text),public.pd_growth_complete(uuid,text,uuid,uuid,jsonb,boolean),public.pd_growth_review(uuid,uuid,uuid,boolean),public.pd_growth_register(uuid,text) from public,anon,authenticated;
grant execute on function public.pd_growth_plan(uuid,uuid,date),public.pd_growth_claim(uuid,text),public.pd_growth_complete(uuid,text,uuid,uuid,jsonb,boolean),public.pd_growth_review(uuid,uuid,uuid,boolean),public.pd_growth_register(uuid,text) to service_role;
commit;
