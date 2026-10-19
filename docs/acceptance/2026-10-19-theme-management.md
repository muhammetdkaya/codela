# Native theme management — 19 October 2026

Codela 1.2.0 / Storefront 0.1.142. The user's current decision replaces the old separate Header/Footer/Page submenu plan: one Appearance form, Demo setup and Updates. The theme is not in customer use; retired settings and migration routes are removed rather than maintained through compatibility aliases. Template-editor customization is outside this change.

## Ownership

| Data | Authoritative source |
| --- | --- |
| Site name, logo, icon | WordPress site identity and native theme mods |
| Main menu | WordPress `primary` menu location |
| Homepage | WordPress `show_on_front` / `page_on_front` |
| Page layouts | Native page editor, one revisioned `_codela_page_layout` |
| Store pages | WooCommerce page options |
| Accent, corners, dock, previews, footer note | Installed theme schema, one `codela_theme_settings` write |

The common font inherits the theme's system font. No ineffective font selector is offered. The plugin keeps independent presentation behavior for other themes; Storefront exposes one owner for its shared appearance. The existing `.cdl-layout` composition owns the hub stack. Placing cards beside a direct full-height settings form caused clipped pointer targets in the first acceptance run; nesting the form in the shared layout corrected it without forcing clicks or changing global panel behavior.

## Updates

`includes/theme-updates.php` supplies `update_themes_codela.dev`, verifies minimum WP/PHP/Woo/Codela versions and feeds the native Theme_Upgrader. `upgrader_pre_download` verifies the exact release URL, ZIP SHA-256 and bounded theme archive for native, custom and automatic update paths. WordPress's user opt-in for automatic updates remains effective.

The public stable feed is `https://raw.githubusercontent.com/muhammetdkaya/codela-storefront/stable/manifest.json`. Release ZIPs are immutable GitHub release assets. Success checks cache for 12 hours, failure for 15 minutes; manual checks clear the metadata cache. There is no shopper-side polling. A missing feed is displayed as a failed check, not “up to date”. The frozen 0.1.1 snapshot is no longer an installation fallback.

FTPS deployment updates the development/test store only. A separate `.releases/storefront.json` request with `confirm=PUBLISH_STABLE`, exact tested source SHA and version publishes the customer package. The workflow requires successful main deployment, publishes the ZIP before the stable feed and rejects replacement of an existing release with a different source or ZIP.

## Demo

`includes/theme-demo.php` and `data/storefront-demo.json` create 10 images, eight product categories, 10 products (one variable with two variants), homepage, About, Contact, missing native Woo pages and one native menu. Missing cart/checkout pages delegate to `WC_Install::create_pages()` scoped to one requested role, so WooCommerce supplies the complete inner-block tree and store locale; no sample policy is created. Thirty-eight bounded jobs use a non-autoloaded journal, versioned object markers and a database lease. A failed job retains its cursor; complete objects retain merchant edits. Existing merchant pages/products, orders, customers, gateways, currency and taxes are not replaced. Homepage and primary-menu assignment are an explicit checkbox with concurrent-edit detection.

The 10 original ImageGen PNGs from the existing home/decor pack are preserved in the source content pack. Optimized WebP assets total 889,682 bytes under the public theme repository's `demos/ev-dekorasyon/1.0.0/`, outside the theme ZIP. Each download checks its committed checksum and MIME type, then uses native media sideloading and responsive metadata generation. Frontend requests use the site's own media library. Prices, stock and contact text are examples. No form delivery engine, fake orders/customers, legal-policy content or demo removal feature is added.

## Validation evidence

- Theme PR #60: https://github.com/muhammetdkaya/codela-storefront/pull/60
- Native Woo page completion PR #13: https://github.com/muhammetdkaya/codela/pull/13
- Plugin PR #12: https://github.com/muhammetdkaya/codela/pull/12
- Theme source `e08e217e9eb6de2b2e38eee567733de62e7f05db`: package/PHP/JS and full existing browser gate https://github.com/muhammetdkaya/codela-storefront/actions/runs/39198169468
- Native setup acceptance on exact plugin source `fbc5775dc6b09cab98b4ab58c3afdc6eacec6dc4`: https://github.com/muhammetdkaya/codela/actions/runs/39198518502 — WP6.5.5/Woo9.0.2 and WP7.1.3/Woo11.2.1, MariaDB, full Codela plugin, Chromium passed.
- Native Woo page completion acceptance: https://github.com/muhammetdkaya/codela/actions/runs/39199442119 — both WP/Woo families passed, including explicitly missing cart/checkout pages and actual browser cart rows / checkout form.
- Actual cases include failed media download → resume, concurrency rejection, complete import, native responsive sizes, purchasable variations, idempotency, preserved edits/assignments/settings, valid subscriber nonce denial, GET denial, corrupt ZIP rejection and real native update 0.1.141 → 0.1.142.
- Admin pointer navigation, save/reload, three entries, native menu manager, mobile hub and frontend asset isolation passed. Native view transitions are allowed to finish before capturing the full document. Measured demo hero 641.4375px, document 4180px, footer end 4179.59375px: no empty document tail.
- Unit form/cache/auth/schema checks and 24 theme package checks passed locally; local bridge-only WP/SQLite acceptance is supplemental, not a replacement for the full-plugin MariaDB matrix.

Final page-editor regression matrix (Chromium/WebKit on both WP/Woo families) passed: https://github.com/muhammetdkaya/codela/actions/runs/39198518603. Deployment and stable-release links are recorded in the subsequent closure entry in AGENTS.md and docs/storefront-theme.md. No production demo is automatically installed. WordPress.org publication is outside this release. Physical-device Safari, real gateways and existing storefront performance-budget work remain separate.
