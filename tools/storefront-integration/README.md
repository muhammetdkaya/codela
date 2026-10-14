# Real Storefront acceptance

This workflow lives in the Codela repository so GitHub can check out the actual private plugin without a cross-repository token. It downloads the standalone Storefront release from its existing public package URL, verifies its pinned SHA-256, and records the source commit. The frozen plugin-bundled 0.1.1 theme is never used.

The test creates a disposable MariaDB/WordPress site at http://127.0.0.1:8888 only. Seed and order-verification scripts refuse any other origin. Its test-only MU plugin suppresses mail and external HTTP effects; the tests never place orders or change media on codela.dev.

The matrix covers WordPress 7.1.3 / WooCommerce 11.2.1 and WordPress 6.5.5 / WooCommerce 9.0.2 with the actual Codela plugin. Chromium and WebKit use real PHP, native Woo forms, Store API, wp.data registry, script modules and the core router. Results include:
- actual JPEG/WebP encoding, intermediate metadata and retained originals;
- category sorting/price filtering/native AJAX add;
- simple, variable, out-of-stock, grouped and external product forms;
- a changed child module executing in a warm browser session;
- both directions of Cart block and classic cart updates, coupon/remove and one theme POST;
- a delayed real GET across a newer successful write;
- classic checkout field retention and a persisted local COD order;
- Checkout block cart updates;
- slow native core navigation, same shell, history/refresh (or native fallback on unsupported core);
- actual admin AJAX authorization/nonce checks and media backfill;
- Codela's signed-in Account/Orders ownership.

Run via Actions → Real Storefront WordPress Woo acceptance. When a new standalone theme is published, update SF_THEME_VERSION, SF_THEME_SHA256 and SF_THEME_SOURCE from its verified package manifest before running. Artifacts record the exact plugin commit, theme package/source, core/Woo versions, checks and failure screenshots.

These checks do not claim physical-device GPU/toolbar acceptance, offload/media-plugin coverage, every Codela module, a real payment-provider transaction or field Core Web Vitals.
