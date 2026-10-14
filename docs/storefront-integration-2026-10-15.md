# Real Storefront0.1.86 acceptance —15 October2026

İki WP/Woo ailesinde Chromium ve WebKit'in13'er gerçek akışı başarılı (4/4 ortam,52 kontrol): [workflow38655003825](https://github.com/muhammetdkaya/codela/actions/runs/38655003825), test source `0a0fd7c642303334b3cf4a3fe22770671b80128e`.
Actual Codela1.1.1 + standalone0.1.86 ZIP, SHA256 `796d64f3e086e6c62b91100afe0178eac31680a3aa6435a61794d3a9d38e6837`, theme source `86681e46cb43e072ce556b7e1a0575557a11eb3a`.

WP7.1.3/Woo11.2.1 and WP6.5.5/Woo9.0.2, PHP8.3/MariaDB10.11, Chromium/WebKit.13 checks per engine: new shared native cards/Header across five actual contexts, deferred home thumbnails, native home AJAX/Menu to Search/checkout-stockout continuity, plus prior native commerce/router/media/account acceptance.
[Full evidence/limits/raw results](https://github.com/muhammetdkaya/codela-storefront/blob/main/docs/acceptance/2026-10-15.md).

0.1.85 revealed Woo11's separate Product Search Results template. The86 explicit template uses the same native renderer. The failed85 run is retained as failed; final acceptance is86.

Only test/workflow/docs changed here. Plugin runtime1.1.1 and WordPress.org publication unchanged. Loopback test sites block mail/external HTTP; no live test orders. Exact ResizeObserver and admin AJAX cancellation diagnostics remain recorded separately, all other frontend exceptions fail. Post-release acceptance, not a standalone pre-deploy gate; package/hash/source pin must change for each release.

Open: live old-JPEG backfill (admin sign-in not completed; do not ask again unless user requests), physical iPhone Safari/GPU/toolbar/safe-area, real payment gateways and third-party media/offload. Before live media work, backup and validate a small sample on the actual host. Frozen0.1.1 bootstrap is not the tested theme.
