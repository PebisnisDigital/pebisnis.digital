create table if not exists public.bp_fast_order_admin_audit(id uuid primary key default gen_random_uuid(),order_id uuid not null,action text not null check(action in ('EDIT','HOLD','DELETE_TEST')),prior_state text not null,prior_class text not null,created_at timestamptz not null default now());
alter table public.bp_fast_order_admin_audit enable row level security;
revoke all on public.bp_fast_order_admin_audit from public,anon,authenticated;
grant select,insert on public.bp_fast_order_admin_audit to service_role;
CREATE OR REPLACE FUNCTION public.bp_fast_order_admin_change(p_id uuid, p_action text, p_expected_at timestamp with time zone, p_name text DEFAULT NULL::text, p_bank text DEFAULT NULL::text)
 RETURNS jsonb
 LANGUAGE plpgsql
 SET search_path TO 'pg_catalog', 'public'
AS $function$
declare o public.bp_fast_web_orders%rowtype;
begin
 select * into o from public.bp_fast_web_orders where id=p_id and payment_method='TRANSFER' for update;
 if not found then return jsonb_build_object('ok',false,'error','ORDER_NOT_FOUND'); end if;
 if o.updated_at is distinct from p_expected_at then return jsonb_build_object('ok',false,'error','ORDER_CHANGED'); end if;
 if p_action='EDIT' then
  if o.state<>'PENDING' or o.proof_received_at is not null or o.proof_path is not null or o.telegram_user_id is not null or p_name is null or length(trim(p_name)) not between 2 and 100 or p_bank is null or p_bank not in ('BCA','MANDIRI') then return jsonb_build_object('ok',false,'error','EDIT_LOCKED');end if;
  update public.bp_fast_web_orders set buyer_name=trim(p_name),transfer_bank=p_bank,updated_at=now() where id=p_id;
 elsif p_action='HOLD' then
  if o.state<>'PENDING' then return jsonb_build_object('ok',false,'error','HOLD_LOCKED');end if;
  update public.bp_fast_web_orders set state='HOLD',updated_at=now() where id=p_id;
 elsif p_action='DELETE_TEST' then
  if o.reporting_class<>'TEST' then return jsonb_build_object('ok',false,'error','REAL_ORDER_PROTECTED');end if;
  if o.state not in ('HOLD','PAID','PENDING','EXPIRED') then return jsonb_build_object('ok',false,'error','DELETE_LOCKED');end if;
  -- First revoke access and stop new proof binds. The edge removes proof files before final deletion.
  update public.bp_fast_web_orders set state='HOLD',updated_at=now() where id=p_id;
  insert into public.bp_fast_order_admin_audit(order_id,action,prior_state,prior_class) values(p_id,p_action,o.state,o.reporting_class);
  return jsonb_build_object('ok',true,'access_hash',o.access_hash,'proof_path',o.proof_path);
 else return jsonb_build_object('ok',false,'error','ACTION');end if;
 insert into public.bp_fast_order_admin_audit(order_id,action,prior_state,prior_class) values(p_id,p_action,o.state,o.reporting_class);
 return jsonb_build_object('ok',true,'access_hash',o.access_hash);
end $function$
;
revoke all on function public.bp_fast_order_admin_change(uuid,text,timestamptz,text,text) from public,anon,authenticated;
grant execute on function public.bp_fast_order_admin_change(uuid,text,timestamptz,text,text) to service_role;
