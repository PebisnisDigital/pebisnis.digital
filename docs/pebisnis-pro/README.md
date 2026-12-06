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
