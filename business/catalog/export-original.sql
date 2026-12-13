-- Run using an existing authorized READ-ONLY database connection to Original.
-- psql -X -qAt -v ON_ERROR_STOP=1 -f this-file > rows.json (private directory)
BEGIN TRANSACTION ISOLATION LEVEL REPEATABLE READ READ ONLY;
SELECT coalesce(jsonb_agg(to_jsonb(s) ORDER BY s.episode),'[]'::jsonb) FROM (
 SELECT ci.day_number::integer AS episode,ci.workspace_id::text AS source_workspace_id,
 ci.source_post_id::text,cp.prompt_version_id::text AS source_revision_id,
 coalesce(nullif(p.title,''),'EPS '||ci.day_number::text) AS title,
 CASE WHEN upper(cp.caption) LIKE '%PEMBELI%' THEN 'PEMBELI'
      WHEN upper(cp.caption) LIKE '%PRODUK%' THEN 'PRODUK'
      WHEN upper(cp.caption) LIKE '%SISTEM%' THEN 'SISTEM' ELSE 'PIKIR' END AS pillar,
 pv.parts,cp.image_path,so.updated_at::text AS source_image_updated_at,
 so.metadata->>'size' AS source_image_size
 FROM public.content_365_items ci
 JOIN public.channel_posts cp ON cp.id=ci.source_post_id AND cp.workspace_id=ci.workspace_id
 JOIN public.prompt_versions pv ON pv.id=cp.prompt_version_id
 LEFT JOIN public.prompts p ON p.id=cp.prompt_id
 JOIN storage.objects so ON so.bucket_id='channel-post-images' AND so.name=cp.image_path
 WHERE ci.status='ACTIVE'
) s;
ROLLBACK;
