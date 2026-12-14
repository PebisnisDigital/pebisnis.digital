# Bot onboarding V56 — acceptance checks
- New /start shows NEW menu, no implicit subscription.
- daily:subscribe inserts only with explicit action; existing ACTIVE stays at prior episode.
- daily:status is read-only; PAUSED can resume, HOLD and COMPLETE cannot start new deliveries.
- PAID branch offers daily:access, no purchase prompt.
- daily:help asks user to type a normal message; never requests secrets.
- daily:info shows general official website information; no in-bot payment.
- Closing is a replacement for the existing deletion reminder, not an extra bubble; canary reminder unchanged.
- Worker delivery reservation, eligibility, consent checks, deletion schedule, and Original webhook unchanged.
- Test only with a voluntary new Telegram account; don't reset or inject updates for real members.
