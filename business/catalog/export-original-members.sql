-- READ ONLY. Export directly to a private CSV. Never commit the result.
-- One row per source user, with evidence arrays; no tokens, names, or payment secrets.
WITH post_map AS (
 SELECT source_post_id AS post_id,day_number AS episode FROM public.content_365_items WHERE workspace_id='bfcf9177-45eb-4101-8050-ce9215173187' AND status='ACTIVE'
 UNION
 SELECT channel_post_id,day_number FROM public.content_365_runs WHERE workspace_id='bfcf9177-45eb-4101-8050-ce9215173187' AND status='SENT' AND channel_post_id IS NOT NULL
), mapping AS (
 SELECT post_id,CASE WHEN count(DISTINCT episode)=1 THEN min(episode) ELSE NULL END AS episode FROM post_map GROUP BY post_id
)
SELECT statement_timestamp() AS snapshot_at,u.workspace_id,u.id AS source_member_id,
 u.telegram_user_id::text AS telegram_user_id,u.private_chat_id::text AS private_chat_id,
 u.status::text AS user_status,u.contact_status,u.onboarding_status,u.first_seen_at,u.last_seen_at,
 b.subscribed AS marketing_subscribed,b.opted_out_at AS marketing_opted_out_at,
 COALESCE((SELECT jsonb_agg(jsonb_build_object('id',o.id,'status',o.status,'amount_idr',o.amount_idr,'paid_at',o.paid_at,'is_test',o.is_test,'gateway_is_test',o.gateway_is_test,'product_label',o.product_label,'payment_gateway',o.payment_gateway,'created_at',o.created_at,'updated_at',o.updated_at,'chat_matches',o.private_chat_id=u.private_chat_id) ORDER BY o.id) FROM public.purchase_orders o WHERE o.workspace_id=u.workspace_id AND o.user_id=u.id),'[]'::jsonb) AS orders,
 COALESCE((SELECT jsonb_agg(jsonb_build_object('id',c.id,'episode',m.episode,'status',c.status,'delivered_at',c.delivered_at,'expiry_status',c.expiry_status,'expires_at',c.expires_at,'message_ids',to_jsonb(c.dm_message_ids),'deleted_message_ids',to_jsonb(c.deleted_message_ids)) ORDER BY c.id) FROM public.comment_claims c LEFT JOIN mapping m ON m.post_id=c.channel_post_id WHERE c.workspace_id=u.workspace_id AND c.user_id=u.id),'[]'::jsonb) AS claims
FROM public.users u LEFT JOIN public.broadcast_preferences b ON b.workspace_id=u.workspace_id AND b.user_id=u.id
WHERE u.workspace_id='bfcf9177-45eb-4101-8050-ce9215173187' ORDER BY u.id;
