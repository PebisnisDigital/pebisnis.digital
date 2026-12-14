-- Observed count scan 11201ms -> 34ms after index. Additive, no user data changes.
begin;
set local lock_timeout='2s';
set local statement_timeout='20s';
create index if not exists bp_cs_updates_sender_idx on public.telegram_updates(workspace_id, ((payload->'message'->'from'->>'id')));
commit;
