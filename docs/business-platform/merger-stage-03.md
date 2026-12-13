# Merger Stage 03A — Original feature adaptation (V3)
Source baseline Original main 98bb61bf5d72249132d547e57eee14218facf5d5 and V3 snapshot 03ca7c88166a54d59e0977cfb94fea986e7d60b2.
User direction: no landing page for now; retain root redirect to admin. No changes to Original main, production services, Supabase or Telegram.
- /akses: Blade adaptation of Original Instagram CSS, grid, pillar filters, search, episode detail and sandbox magic entry. Existing sandbox access retained; admin AND synthetic paid grant AND catalog preview flag required for original materials. No legacy token compatibility yet. Bookmarks, feed/list toggle, modal and share not yet ported. No public material route.
- Member: read-only business-scoped admin list from bp_member, ID/bot search, paid/contact consent status. Actual members not imported. Names, original statuses, opt-out and legacy progress reconstruction require mapping.
- Transactions: separate sandbox list with existing checkout/settlement. Original manual checkout for existing member, proof handling, refunds/cancelled and provider settlement still pending.
- QRIS: Original signed raw body x-buatqris-signature HMAC-SHA256 plus internal RPC, merchant transaction binding, test flag, amount and event dedup must be ported; no new real provider calls or endpoint.
- Broadcast: Original 1–10 bubbles, 4096 per bubble, 10–60 seconds, HTTPS photo/video URL. Session-only validation and preview, no fetching media, persistence, scheduling, targeting or sending. Never reuse Original opt-out-disabled configuration for LIVE.
- Follow-up: 1–5 bubbles, 1–10080 minute delay. Shared preview interval only. Original per-step interval, purchase trigger, consent, persistent draft and worker pending.
- Calendar: read-only 365-slot inventory by catalog, latest revision, explicit missing slots. No editing/publishing/schedule migration yet.
- Delivery: tenant-filtered sandbox log; Original claim/run histories not imported.
- New HTTP checks prepared; CI moved to manual dispatch, still requires explicit BP_CI_FREE_CONFIRMED=1. No paid runner launched. Existing restore verification failure unresolved. No production readiness claim.
