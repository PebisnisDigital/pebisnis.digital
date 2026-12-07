-- Closing Engine: explicit consent, bounded reminders, and factual cohort analytics.
-- Apply after growth-engine.sql in staging. Sending remains disabled by default.
begin;
create table public.pd_closing_settings(
 workspace_id uuid primary key references public.pd_pro_settings(workspace_id),
 enabled boolean not null default false
);
insert into public.pd_closing_settings(workspace_id) select workspace_id from public.pd_pro_settings;
create table public.pd_closing_state(
 user_id uuid primary key,
 workspace_id uuid not null,
 interested_at timestamptz,
 opted_in_at timestamptz,
 opted_out_at timestamptz,
 updated_at timestamptz not null default now(),
 foreign key(workspace_id,user_id) references public.pd_membership(workspace_id,user_id)
);
create table public.pd_closing_reminder(
 user_id uuid not null references public.pd_closing_state(user_id),
 step integer not null check(step between 1 and 2),
 due_at timestamptz not null,
 status text not null default 'QUEUED' check(status in ('QUEUED','CLAIMED','SENT','CANCELLED','REVIEW')),
 lease_token uuid,
 claimed_at timestamptz,
 sent_at timestamptz,
 primary key(user_id,step)
);
create index pd_closing_due_idx on public.pd_closing_reminder(status,due_at);
alter table public.pd_closing_settings enable row level security;
alter table public.pd_closing_state enable row level security;
alter table public.pd_closing_reminder enable row level security;
revoke all on public.pd_closing_settings,public.pd_closing_state,public.pd_closing_reminder from public,anon,authenticated;
grant select,insert,update on public.pd_closing_settings,public.pd_closing_state,public.pd_closing_reminder to service_role;

-- User identity resolved in verified private Telegram update.
create function public.pd_closing_event(p_user uuid,p_event text)
returns jsonb language plpgsql security invoker set search_path='' as $$
declare m public.pd_membership; s public.pd_closing_state;
begin
 select * into m from public.pd_membership where user_id=p_user for update;
 if not found then raise exception 'MEMBER_NOT_FOUND';end if;
 if p_event not in ('INTEREST','OPT_IN','OPT_OUT') then raise exception 'INVALID_EVENT';end if;
 insert into public.pd_closing_state(user_id,workspace_id) values(p_user,m.workspace_id) on conflict(user_id) do nothing;
 select * into s from public.pd_closing_state where user_id=p_user for update;
 if p_event='OPT_OUT' then
  update public.pd_closing_state set opted_out_at=now(),updated_at=now() where user_id=p_user;
  update public.pd_closing_reminder set status='CANCELLED',lease_token=null where user_id=p_user and status='QUEUED';
  return jsonb_build_object('status','OPTED_OUT');
 end if;
 if p_event='INTEREST' then
  update public.pd_closing_state set interested_at=coalesce(interested_at,now()),updated_at=now() where user_id=p_user;
  return jsonb_build_object('status','INTEREST_RECORDED');
 end if;
 if m.tier<>'FREE' then return jsonb_build_object('status','ALREADY_PRO');end if;
 if not exists(select 1 from public.pd_closing_settings where workspace_id=m.workspace_id and enabled) then return jsonb_build_object('status','DISABLED');end if;
 if exists(select 1 from public.pd_closing_reminder where user_id=p_user) then
  return jsonb_build_object('status','ALREADY_SCHEDULED_OR_USED');
 end if;
 update public.pd_closing_state set opted_in_at=now(),opted_out_at=null,updated_at=now() where user_id=p_user;
 insert into public.pd_closing_reminder(user_id,step,due_at)
 values(p_user,1,now()+interval '24 hours'),(p_user,2,now()+interval '72 hours');
 return jsonb_build_object('status','OPTED_IN');
end $$;

-- Eligible only with explicit current opt-in, FREE tier, no unsettled purchase,
-- no legacy paid entitlement, and active workspace. Worker also verifies contactability.
create function public.pd_closing_claim(p_workspace uuid)
returns jsonb language plpgsql security invoker set search_path='' as $$
declare r public.pd_closing_reminder;
begin
 if not exists(select 1 from public.pd_closing_settings where workspace_id=p_workspace and enabled) then return null;end if;
 if extract(hour from now() at time zone 'Asia/Jakarta') not between 8 and 19 then return null;end if;
 select q.* into r from public.pd_closing_reminder q
 join public.pd_closing_state s on s.user_id=q.user_id
 join public.pd_membership m on m.user_id=s.user_id
 where s.workspace_id=p_workspace and m.tier='FREE' and s.opted_in_at is not null and s.opted_out_at is null
 and q.status='QUEUED' and q.due_at<=now() and q.due_at>now()-interval '24 hours'
 and not exists(select 1 from public.purchase_orders o where o.user_id=m.user_id and o.workspace_id=m.workspace_id and o.status in ('PAID','PENDING_PAYMENT','PENDING_VERIFICATION') and not o.is_test)
 order by q.due_at,q.step limit 1 for update of q skip locked;
 if not found then return null;end if;
 update public.pd_closing_reminder set status='CLAIMED',lease_token=gen_random_uuid(),claimed_at=now()
 where user_id=r.user_id and step=r.step returning * into r;
 return jsonb_build_object('user_id',r.user_id,'step',r.step,'lease_token',r.lease_token);
end $$;

create function public.pd_closing_finish(p_user uuid,p_step integer,p_lease uuid,p_status text)
returns boolean language plpgsql security invoker set search_path='' as $$
begin
 if p_status not in ('SENT','CANCELLED','REVIEW') then raise exception 'INVALID_STATUS';end if;
 update public.pd_closing_reminder set status=p_status,lease_token=null,sent_at=case when p_status='SENT' then now() else null end
 where user_id=p_user and step=p_step and status='CLAIMED' and lease_token=p_lease;
 return found;
end $$;

-- Cohort conversion: denominator is registrations in selected window, not all upgrades that day.
create function public.pd_closing_overview(p_workspace uuid,p_from timestamptz,p_to timestamptz)
returns jsonb language sql stable security invoker set search_path='' as $$
 with cohort as (
 select m.user_id,
 case when r.referred_user_id is not null then 'AFFILIATE' when a.user_id is not null then 'CAMPAIGN' else 'DIRECT' end as source,
 s.interested_at,s.opted_in_at,s.opted_out_at,
 exists(select 1 from public.pd_pro_order x where x.workspace_id=m.workspace_id and x.buyer_id=m.user_id) as checkout,
 exists(select 1 from public.pd_pro_order x where x.workspace_id=m.workspace_id and x.buyer_id=m.user_id and x.outcome='ACTIVATED' and x.refunded_at is null) as converted
 from public.pd_membership m left join public.pd_referral r on r.referred_user_id=m.user_id and r.workspace_id=m.workspace_id
 left join public.pd_growth_attribution a on a.user_id=m.user_id and a.workspace_id=m.workspace_id
 left join public.pd_closing_state s on s.user_id=m.user_id
 where m.workspace_id=p_workspace and m.created_at>=p_from and m.created_at<p_to
 ), totals as (
 select count(*) registered,count(*) filter(where interested_at is not null) interested,
 count(*) filter(where opted_in_at is not null and opted_out_at is null) opted_in,
 count(*) filter(where checkout) checkout,count(*) filter(where converted) converted from cohort
 ), sources as (
 select source,count(*) registered,count(*) filter(where converted) converted from cohort group by source
 )
 select jsonb_build_object('cohort',to_jsonb(totals),'sources',coalesce((select jsonb_agg(to_jsonb(sources)) from sources),'[]'::jsonb)) from totals;
$$;
revoke all on function public.pd_closing_event(uuid,text),public.pd_closing_claim(uuid),public.pd_closing_finish(uuid,integer,uuid,text),public.pd_closing_overview(uuid,timestamptz,timestamptz) from public,anon,authenticated;
grant execute on function public.pd_closing_event(uuid,text),public.pd_closing_claim(uuid),public.pd_closing_finish(uuid,integer,uuid,text),public.pd_closing_overview(uuid,timestamptz,timestamptz) to service_role;
commit;
