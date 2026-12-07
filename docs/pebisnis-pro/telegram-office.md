# CEO Telegram Office — deployment and SOP
## Scope
Separate bot and webhook, never replace the existing member bot webhook or use its token. The first release uses private CEO chat only. Telegram Topics, Master Hermes across brands, proactive notices and scheduled reports are future integrations.
## Staging activation
1. Apply office-engine.sql after closing-engine.sql on disposable/staging DB; run office-regression.sql only after earlier disposable fixtures. Deploy pd-office-webhook with gateway JWT verification disabled for Telegram only; its application validates the Telegram secret header. Do not enable other public RPC access.
2. Create a separate bot using BotFather. Store PD_OFFICE_BOT_TOKEN, a random 32+ character PD_OFFICE_WEBHOOK_SECRET compatible with Telegram, PD_OFFICE_OWNER_AUTH_ID (verified active OWNER workspace auth UUID), and PD_OFFICE_OWNER_TELEGRAM_ID (verified private chat sender ID) as server secrets. Never commit tokens or ask for them in public chat.
3. Test bot identity, owner binding and webhook secret. Register only the new bot webhook with Telegram secret_token and allowed_updates ["message"]. Set PD_OFFICE_RUNTIME=true after validation. PD_PRO_RUNTIME remains required for the web owner admin API. No production changes are included.
4. Test valid owner, wrong sender, group chat, bad secret, duplicate update, unknown command, partial delivery, duplicate notification, refund and no order. Do not test with real payment. Review full drafts in web admin before approving.
## Commands
/laporan [1|7|30]: verified non-refunded PRO sales and commission totals, payouts/refunds recorded, sources. /tim: current daily tasks. /tugas: idempotent six-role daily plan. /review: short draft excerpts and IDs. /setuju ID, /tolak ID: owner approval of draft only. /notifikasi: manual check of one new verified sale in 24h, claim deduplicated, ambiguous deliveries held for review. No automatic posting, money movement or bot-to-bot messaging.
## Web
/dashboard/pro/office uses the authenticated pd-admin endpoint and the same owner-guarded report. Product sales exclude refunded orders; refund recording shown separately, not subtracted again. Payouts and refund recording are not bank-reconciled. Fees, tax and AI costs not included. Registration figures include migration/backfill unless reconciled.
## Remaining integration gates
Real separate Telegram bot and credentials, Hermes role runtimes, Repliz publishing, consent-aware closing reminder sender, scheduling, production parity checks, paid legacy migration, full signed webhook tests, and release review. Do not merge or deploy the branch as a completed production product.
