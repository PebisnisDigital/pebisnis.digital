# 24B.8A.20 — Production blocker resolution (NO-GO)
Audit snapshot: 2026-12-14 11:52 WIB; counts are historical evidence, not current at future execution.
No Original mutation, no webhook switch, no production credentials, no provider send or payment.

## Evidence
- Pilot f8e94c2 Railway SUCCESS, healthcheck 200, clearance and full fixture regression PASS.
- 580 members, 1524 linked claims, 2 unlinked USER_NOT_STARTED exceptions (no messages), 13 orders.
- 4 real/non-test paid orders / Rp400000; 3 admin-marked Rp100000 each on 11 Aug 2026 have no stored payment reference or approved proof; 1 on 13 Aug has approved proof and reference. All four access records and links valid at audit. Preserve existing entitlement; no rebilling. Operator must reconcile against independent bank evidence in a private environment. Do not fabricate proof, alter historical rows, or expose PII in logs. Any exception needs a separately approved policy and new gate review; not equivalent to bank confirmation.
- 11 queued deletions (none due), 0 other pending/leased, 31 unresolved updates (19 response evidence, 8 claim only, 4 no evidence), 785 DEAD. No replay. Scheduler remains Original owned.
- Base recovery independently attested earlier; final delta S3 restore + encrypted export roundtrip verified; new external copy and operator verification pending. Full environment/key recovery not proven.
- Original main and 12 Edge Function versions unchanged. No authenticated browser session available.
- SharedSenderFence canonical phase HOLD/owner NONE; rpc refuses nonfixture use. LockedProviderAdapters::dispatch always throws. Production fence is NOT verified. Original does not enforce this fence.

## Operator recovery workflow
Open /admin/migrasi-member#recovery on pilot. Authenticate as admin. Generate a fresh passphrase (minimum 20 characters) and save separately in password manager. Download Final Delta encrypted package with admin reauthentication. Store outside Railway. Upload the same encrypted package to Uji Pemulihan with the same passphrase and admin password; attest only if external copy exists. Confirm latest_independent_recovery PASS and scope FINAL_SHADOW_HOLD. Never post credentials, package, token or bank record in chat/repository. This is registry backup, not whole infrastructure. Refresh source at gate within 15 minutes.

## Provider UAT prerequisites (not executed)
Use a separate test service, separate synthetic database, distinct secrets, identity allowlists, deny-by-default outbound rules and no access to Original tokens, service-role key, storage or member IDs. Never attach the service to Original webhook. Both production flags remain zero.
Telegram: prefer dedicated Telegram test environment, create test user and bot there via BotFather, use /test/METHOD_NAME per https://core.telegram.org/bots/features#dedicated-test-environment. Record expected test bot identity privately. After operator provision, only getMe and getWebhookInfo can be separately authorized as read-only checks; reject any identity mismatch or nonempty unexpected webhook. Do not use getUpdates (consumption/offset), setWebhook, deleteWebhook, sendMessage, sendPhoto, deleteMessage, or live token in this phase. Exercise ingress, errors 400/403/429/5xx, duplicate update, timeout and ACK loss using synthetic local fixtures only.
BuatQRIS: provider public https://buatqris.site/ confirms API and HMAC webhooks, but exact sandbox auth/contract requires merchant documentation or support confirmation. Obtain distinct sandbox credentials and test account, confirm nonpayable QR, no settlement/balance mutation, callback signature canonicalization, amount/total/fee/expiry, transaction identity, retry and query-status behavior. No create invoice or simulated provider mutation without separate explicit authorization; test all local signed fixtures now. Never fall back to production keys.
No real provider or production gate PASS can be inferred from sandbox or mocked results alone.

## Browser acceptance checklist
Use pilot only, admin login in connected browser; no secrets in chat. Check login/logout, private pages denied while anonymous, migration registry read-only, recovery export/verify with real operator action, synthetic demo checkout + ACC/reject + renewal, old-link contract using synthetic token, expired/unpaid/blocked/test tokens denied, no existing buyer entitlement changes. Test desktop and mobile viewport. Record sanitized screenshots/results only, do not expose tokens, personal data or passwords. Browser acceptance remains HOLD until actual authenticated session verified.

## Fence acceptance
Require persistent shared production authority reachable by both runtimes, separate actor authentication, stable operation keys, durable permit before provider action, epoch fencing, no stale owner, no bypass (cron, job-worker, direct admin, webhook, alert, payment mutation), outcome-unknown hold, drain and rollback, fail closed on timeout and restart. Canonical fixture HOLD does not fence Original. Prepare production design/review without deploying to Original. Test two separate runtimes with synthetic jobs. Actual provider calls prohibited in this phase.
Never start both senders. Do not approve registry, stop Original, transfer ownership or move webhook in this phase. See production-clearance-runbook.md for separately authorized future procedure.
