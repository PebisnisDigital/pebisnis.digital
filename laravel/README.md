# PEBISNIS.DIGITAL — Business Platform (V2)

The multi-tenant Business Platform (formerly called V3) replaces the retired three-product application as the canonical source. Laravel, MySQL, private shared catalog, tenant bot preview, central CS, sandbox payments, scheduling, reports and licensing.

Development only. LIVE sending and payment remain explicitly OFF. Do not deploy against Original or retired V2 databases. Follow docs/business-platform/stage-14.md and stage-15.md for setup and verification. The latest integration run #8 is not green: restore verification remains unresolved. Do not treat source consolidation as production readiness.

Legacy source remains recoverable through Git history and the retired laravel-mysql branch; no live database backup is implied. No application deployment or resource deletion is performed by this source-only change. Vercel automatic Git deployments are disabled for this source because the intended runtime is Laravel/MySQL.
