# Codela web-platform coding instructions

Use the project-local Modern Web Guidance skill at `.agents/skills/modern-web-guidance/SKILL.md` when editing HTML, CSS, accessibility, animations, responsive layouts, forms or browser-side JavaScript. If shell access exists, search/retrieve the relevant official guides before changing code; don't invent guide IDs or claim CLI execution when unavailable.

Prefer native supported platform features with measured performance and feature detection; preserve iPhone Safari / WebKit compatibility and accessibility. Keep regressions out of login, cart, checkout, product UI and theme/plugin interoperability. Do not replace working WooCommerce semantics with purely visual or experimental browser patterns.

This repository's production source is `codela-commerce-toolkit/`. Read `docs/modern-web-guidance.md` for the audit workflow, scope, safe fallbacks and manual review instructions. Scanner results are advisory, never a reason for automatic rewrites, version changes, releases or deployment.

The canonical plugin source is `codela-commerce-toolkit/`; retain WooCommerce hooks, nonces, checkout/payment behavior and the existing explicit approval gate for WordPress.org publication.
