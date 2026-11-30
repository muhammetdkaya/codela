# Standalone Brain preview

Opt-in only; the original wp-admin Brain, settings and modules remain available. Enable in General Settings only after excluding /brain/ from all full-page caches (including reverse proxies and CDN). Route is reserved only when WordPress resolves it as a 404 and no matching page/post exists. Disable the switch to remove access. This preview uses manage_options; it does not grant a new employee role or change the WordPress account system. It does not implement a service worker, offline writes, or PWA installation.

Acceptance before broad rollout:
- Existing wp-admin links, AJAX and form submissions with the switch off and on.
- /brain/ logged out, customer, administrator, and expired session; no cache for every response.
- Existing /brain/ page, subdirectory WordPress, disabled feature, theme and WooCommerce off.
- Brain inbox, filters, record details, search, mobile sidebar, light/dark, forms and redirects, browser Back/Forward. Verify each active module. Links to technical settings deliberately open wp-admin.
- No private data cached by CDN or browser service worker. Confirm real cache exclusion at deployment.
- Run php tools/test-standalone-brain.php, PHP lint, JS syntax validation and existing CI. Complete live browser checks before enabling for production users.
