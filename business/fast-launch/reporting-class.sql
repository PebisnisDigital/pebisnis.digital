-- Add explicit reporting classification. Specific launch test records classified separately in production; do not infer test from buyer name.
alter table public.bp_fast_web_orders add column if not exists reporting_class text not null default 'SALE' check(reporting_class in ('SALE','TEST'));
