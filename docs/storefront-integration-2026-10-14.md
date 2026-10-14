# Real Storefront acceptance —14 October2026

İki WP/Woo ailesinde Chromium ve WebKit'in 11'er gerçek akışı başarılı (4/4 ortam): [workflow38626619124](https://github.com/muhammetdkaya/codela/actions/runs/38626619124), test source `81761b4996c62e0a858c018b48edd53c16489b8f`.

Real Codela1.1.1 plugin + standalone0.1.84 theme ZIP, SHA256 `034e0533ded81d72be9bce31879f2168d0f63d222531f703e8619a1f6933687a`; theme source `ae1f412794cb9c24be3dbd944d603e149e2e2344`. Frozen bootstrap0.1.1 theme is not used. PHP8.3/MariaDB10.11, WP7.1.3/Woo11.2.1 + WP6.5.5/Woo9.0.2, Chromium and WebKit.

[Full acceptance/limits/raw results](https://github.com/muhammetdkaya/codela-storefront/blob/main/docs/acceptance/2026-10-14.md): native product types/category/filter/AJAX, import-map cache invalidation, delayed real GET/new POST, Cart/Checkout blocks and classic synchronization/field retention, real local COD, core router skeleton/history/fallback, native WebP new/backfill/original preservation/admin security, actual Codela signed-in account ownership.

Application exceptions remain a gate. Exact ResizeObserver delivery notification is retained separately as browserNotifications; Woo admin navigation-cancelled AJAX errors are adminPageErrors. They are not erased or advertised as “no browser diagnostics.”

Only test/workflow/docs changed here; no plugin runtime/version or WordPress.org publication. Disposable loopback sites block mail/external HTTP; no live test orders. Post-release acceptance, not standalone pre-deploy gate; update package/hash/source pin for each new theme release.

Live old-JPEG backfill remains undone: secure sign-in was cancelled, no admin session verified. Do not repeat the login request unless the user asks. Before live media operation: metadata/files backup, small sample, actual host encoder/batch validation. Physical iPhone Safari/GPU/toolbar/safe-area and real payment providers/third-party media/offload combinations remain outside this run.
