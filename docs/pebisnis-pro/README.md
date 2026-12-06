# PEBISNIS.DIGITAL PRO — Phase 1
Status: additive schema proposal; do not enable checkout or broadcast yet.

- FREE commission 20%, PRO 50%, single-level only. Initial proposed price Rp99,000 and mentor duration 30 days remain configurable. PRO access/mentoring is the product, not a fee to qualify for referral participation.
- Existing `/akses` library, 365-day scheduler, Telegram webhook, QRIS and legacy purchases must not be changed by this migration.
- Existing buyers retain original library entitlement. Reconcile legacy paid orders before assigning PRO; do not retroactively award commissions.
- Referral attribution is first successful registration; existing users must be backfilled without referral before exposing new deep links, preventing retroactive claims. Codes are opaque, unique, and scoped to the workspace.
- The server must authenticate Telegram user identity, validate workspace, respect enabled flag, and never accept user IDs or prices as authoritative from the client.
- Next milestone: server-controlled explicit PRO order creation, verified PAID transition (exclude test orders), atomic membership upgrade and idempotent commission calculation. Use actual discounted product price excluding fees/unique transfer code. Snapshot affiliate tier at verified payment; no commission on free signups, self-referrals, or duplicate upgrades. Refund reversal and payout review are required before payouts.
- Tests before rollout: concurrent referral lock, invalid/cross-workspace referral, existing paid library access, no duplicate commissions, FREE/PRO rate, direct purchase, test order, refunds, and existing scheduler regression.
- Only service-role backend can access these tables; no browser grants. Never expose privileged credentials.

## Phase 2–3 implementation candidate
Apply SQL in this order **only in disposable/staging environment**: foundation.sql, membership-engine.sql, library-affiliate.sql. Existing paid members retain original library entitlement; do not require another purchase. Their PRO tier and commission entitlement must be reconciled before rollout.
- The existing worker now supports /pro, /affiliate, /start ref_CODE and AKSES for explicitly settled PRO orders. Set PD_PRO_RUNTIME=true only after staged SQL exists and both worker and signed webhook have been tested. Leave pd_pro_settings.enabled=false until launch. Legacy daily messages are untouched.
- /pro uses BuatQRIS LIVE only. A durable invoice claim stops automatic retries when creation outcome is unknown; admin reconciliation is needed to release a stuck claim.
- Signed webhook must contain successful event, exact amount and explicit is_test=false; confirm provider contract in staging. Settlement is idempotent, but separate from legacy payment RPC, so retry/reconcile if the second call fails. PRO access worker also invokes settlement before delivery.
- Full library endpoint no longer allows preview:true. Frontend shows locked state without a valid token. Verify against deployed endpoint and check all storage/data access paths before launch.
- No automatic payouts, refund workflow or paid-member backfill yet. PENDING commission stays pending until those controls are implemented. Current branch has not been deployed.
- Verify legacy worker/webhook deployed source against repository before deployment. Run regression.sql on a fresh disposable PostgreSQL database, then end-to-end Telegram/QRIS signed mock tests; never send real payment or broadcasts as a test.

## Phase 4 admin and payouts
Apply admin-payout.sql after library-affiliate.sql on staging. The owner-only pd-admin endpoint verifies the Supabase access token and active OWNER membership in the Pebisnis workspace. Deploy with explicit allowed origins and test authorization; no service-role key reaches the browser. Dashboard route /dashboard/pro reads actual counts and the latest 100 records per list. No checkout activation switch yet.
- Default proposed hold: 14 days. OWNER releases reviewed commissions after the hold. Member requests an individual commission with /cairkan; duplicate requests do not create duplicate ledger rows. OWNER approves, transfers manually outside the system, and records the unique transfer reference. No automatic transfer.
- Refund recording requires externally verified refund reference, voids unpaid commission, freezes pending payout and revokes that order's PRO entitlement. Paid historical commissions remain PAID; recovery must be handled manually. Never initiate a real refund from this dashboard.
- CI runs disposable PostgreSQL fixtures and frontend typecheck, with no production credentials. Full production parity, concurrency, signed mock webhook and access regression remain separate gates. Do not enable PD_PRO_RUNTIME or checkout until these are complete.
