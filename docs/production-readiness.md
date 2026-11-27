# Production readiness — all Codela installations

Scope: plugin, all Storefront profiles and WooCommerce integrations. Theme rollback artifacts are not site backups.

## Operational acceptance (each hosting environment)
- Inventory WordPress, WooCommerce, PHP, payment gateway and third-party dependencies; maintain supported versions.
- Configure encrypted daily database and file/media backups in host-managed storage separate from the public web root; for active stores target database RPO at most one hour, adjusted to order volume. Retain daily backups for 30 days and weekly backups for 12 weeks subject to privacy obligations.
- Test restoration to an isolated instance with outgoing email, webhooks and real gateways disabled. Verify orders, accounts, media, settings and project ownership; record restore time and recovery point. Never upload production DB or secrets to GitHub Actions artifacts.
- Confirm gateway signature and amount/currency/order binding, replay/idempotency, refund and asynchronous callback behavior using the gateway sandbox. Core Woo cart test does not certify external gateways.
- Restrict API secrets to server configuration and least privilege. Rotate any confirmed exposed secret; removing it from HEAD is insufficient. History scanner findings identify object IDs, not secret values. High-confidence patterns are not exhaustive.
- Monitor cold mobile LCP, CLS, INP and transfer budgets; separate lab from field data. Use responsive derivatives, preserve originals, avoid indiscriminate eager loading.
- Confirm TLS, admin MFA, least privilege, logs, spam throttling, privacy and cache isolation for accounts/checkout.
- Production backup location, last success, retention and restore drill require hosting-side evidence. No live backup claim without it.

Automated CI: current-tree secret scan before deployment and package, scheduled history scan, isolated WooCommerce authoritative-total test, database export/import fixture. The fixture contains synthetic data only.
