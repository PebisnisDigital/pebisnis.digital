-- READ ONLY: export separately, privately. No raw job payloads or tokens.
SELECT id,job_type,entity_type,entity_id,status::text,run_at,attempt_count,max_attempts,lease_expires_at,completed_at,updated_at
FROM public.scheduled_jobs
WHERE workspace_id='bfcf9177-45eb-4101-8050-ce9215173187' AND status::text IN ('QUEUED','RUNNING','LEASED','RETRY','DEAD')
ORDER BY run_at,id;
-- Actual global scheduler state; never convert current_day into per-user progress.
SELECT enabled,timezone,send_time,current_day,loop_enabled,next_run_at,last_sent_at,total_days
FROM public.content_365_settings WHERE workspace_id='bfcf9177-45eb-4101-8050-ce9215173187';
SELECT status,count(*) AS total,max(update_id) AS high_water,max(received_at) AS latest
FROM public.telegram_updates WHERE workspace_id='bfcf9177-45eb-4101-8050-ce9215173187' GROUP BY status;
