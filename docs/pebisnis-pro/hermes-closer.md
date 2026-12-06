# Closing Engine — SOP
- /pro and /infopro record interest only; /upgrade explicitly requests checkout.
- /ingatkanpro opts in to at most two reminders, due after 24 and 72 hours. /stoppro cancels queued reminders. Do not infer consent from interest, registration, browsing, or purchase.
- No promotion for existing paid or pending orders. Claim only during 08:00–19:59 WIB, and within 24 hours of scheduled time. Before sending, a future worker must recheck current consent, membership, purchase status, contactability and broadcast opt-out. Never retry ambiguous sends automatically. A claim is not evidence of a send.
- Reminder queue and state transitions are implemented; sender/scheduler are deliberately not installed. Keep pd_closing_settings.enabled=false until consent-aware delivery and opt-out race tests pass.
- PD Closer prepares educational drafts only, no direct member or payment access. Use approved factual benefits and actual price. No guaranteed earnings, pressure, false scarcity or unauthorized DMs.
- Owner report /dashboard/pro/closing uses registration cohorts (today/7/30 days) and settled non-refunded PRO orders; independent milestones are not a strictly sequential funnel. Legacy migration registrations must be separately reconciled before interpreting launch-day conversion.
- Apply closing-engine.sql after growth-engine.sql on staging; enable PD_CLOSING_RUNTIME only after database and bot integration tests. Regression fixture is not an end-to-end Telegram/payment test.
