-- Authorized Original admin export only. Read-only. Never commit results (paid materials).
-- Run against hufndpzanstcsvqdixgp only after confirming source workspace.
BEGIN TRANSACTION READ ONLY;
SELECT ci.day_number AS episode,
       ci.workspace_id AS source_workspace_id,
       ci.source_post_id,
       cp.prompt_version_id AS source_revision_id,
       coalesce(nullif(p.title,''),'EPS '||ci.day_number::text) AS title,
       CASE WHEN upper(cp.caption) LIKE '%PEMBELI%' THEN 'PEMBELI'
            WHEN upper(cp.caption) LIKE '%PRODUK%' THEN 'PRODUK'
            WHEN upper(cp.caption) LIKE '%SISTEM%' THEN 'SISTEM'
            ELSE 'PIKIR' END AS pillar,
       pv.parts,
       'channel-post-images' AS image_bucket,
       cp.image_path
FROM public.content_365_items ci
JOIN public.channel_posts cp ON cp.id=ci.source_post_id AND cp.workspace_id=ci.workspace_id
JOIN public.prompt_versions pv ON pv.id=cp.prompt_version_id
LEFT JOIN public.prompts p ON p.id=cp.prompt_id
WHERE ci.status='ACTIVE'
ORDER BY ci.workspace_id,ci.day_number;
ROLLBACK;
