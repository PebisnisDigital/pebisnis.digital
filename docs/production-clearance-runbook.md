# Production clearance — NO-GO by default
Scope: pilot only; do not stop Original or change its webhook without separate approval. Preparation branches are deliberately fail-closed and must not be deployed to Original as-is.

## Pre-cutover gate
- Confirm provider contracts and credential provisioning with test accounts, no customer sends/payments. Resolve payment security patch and legacy direct writer paths, full worker coverage and browser admin/old-buyer access parity.
- Implement an authoritative shared production fence enforced by every Original and V3 provider egress and mutation path. Rehearsal alone is not proof. Independent actor credentials, persistent ledger, epoch, drain, fail closed, outcome-unknown quarantine; no blind replay.
- Reconcile update evidence, preserve dead job quarantine, wait for Original deletion jobs to finish or separately approve a safe ownership plan. Preserve old magic-link host and tokens. Do not grant or bill based on uncertain evidence. Daily sends require explicit consent.
- Confirm latest encrypted independent recovery package with operator, verify restore and escrow/full deployment recovery separately. Validate exact source fingerprint and latest delta with a fresh read-only snapshot (15-minute maximum at gate). Unmatched claims are audit-only; never manufacture member identities.
- Require explicit operator GO, signed runbook and maintenance window. Record prior deployment IDs and webhook configuration securely (never in source). Any failed gate = NO-GO.

## Proposed cutover (not authorized here)
1. Keep V3 OFF. Stop admission of new Original jobs only after approved freeze plan; buffer incoming events durably. Drain in-flight sends and deletions; reconcile ambiguous outcomes, do not replay.
2. Prove Original cannot send (worker, cron, direct egress, credentials/fence). Both senders OFF. Final data snapshot, independent recovery, entitlement/consent reconciliation, durable ingestion idempotency.
3. Transfer fence ownership using new epoch under explicit approval. Change webhook only after both senders are OFF and recovery/rollback ready; do not discard pending updates. Verify webhook ownership and ingress/queue deduplication.
4. With separate authorization, limited canary to agreed test identities; verify no duplicates, payment evidence, access and delivery metrics. Ramp only after GO. No automatic billing or bulk catch-up.
5. Monitor queue, errors, fence state, webhook and entitlement reconciliation; any ambiguity or divergence stops V3.

## Rollback (not authorized here)
1. Emergency HOLD V3; stop scheduling and outbound admission; do not auto-retry unknown outcomes.
2. Preserve all V3 events, orders and permits; reconcile differences and fence in-flight/ambiguous operations. Verify V3 cannot send before any Original reactivation.
3. Under separate approval, restore Original webhook/configuration and fence ownership with a new epoch; preserve pending updates and reconcile deduplication. Do not drop ledger or overwrite Original database from stale backup.
4. Verify Original health and exclusive sender ownership before restoring service. Preserve V3 HOLD, record incident, conduct read-only audit.
