# Storefront 0.1.99 — gerçek ürün paneli kabulü

## Son kabul — 16 Ekim 2026 / Storefront 0.1.99 ürün paneli canlı

Tema0.1.98→0.1.99 runtime kaynak **6e0f24bc142225b5520ebc65ab65343a648fe9df**, [CI+gerçek FTP38856773404](https://github.com/muhammetdkaya/codela-storefront/actions/runs/38856773404) başarılı. Gerçek CI ZIP/canlı manifest SHA256 **729406f2c749ccb0df0fc2c23527727f9a09cfe1b1a5930db8e384dd87ec322f**. Codela1.1.1 runtime, WordPress.org, dondurulmuş tema ve canlı mağaza ayarları değişmedi; bu depoda yalnız test/workflow/belge değişti.

Mobilde native dikey fotoğraf galerisi ve iki durumlu alt ürün paneli; özgün Woo form/quantity/variation_id/submit aynı DOM'da kalır. Etkin modüller ve native bilgi/yorumlar panelde, satın alma sabit. Eksik varyasyon/grouped seçim, invalid input, Escape/hash, native lightbox, bağımsız scroll ve masaüstüne tam DOM dönüşü test edildi.

[Gerçek kabul38857752496](https://github.com/muhammetdkaya/codela/actions/runs/38857752496) **başarılı**: WP6.5.5/Woo9.0.2 ve WP7.1.3/Woo11.2.1 × Chromium/WebKit; her ortam16 mevcut+5 growth+6 panel, **4/4 ortam ve108 kayıt**. Test kaynağı68870d15344e9b614e178f600d8611db10af0fe7. İlk fba194c testinde variation_id set edildikten sonra native disabled sınıfı kalkmadan tıklama yarışı görüldü; test Woo hazır durumunu bekler. Runtime/hash/source değişmedi ve assertion kaldırılmadı.

Final canlı WebKit38857865372, galeri38857865412, continuity38857663132 ve shell38857375207 başarılı. Eski demo ürünleri silindiğinden public read-only QA güncel Store API ürünü bulur. Gerçek mağazadaki10 üründe tek fotoğraf var; çoklu fotoğraf gezintisi izole3 görselli gerçek Woo ürünüyle4 ortamda geçti.

**Performans ayrı açık:** 38857662928 lab bütçesi BAŞARISIZ:1.6Mbps/150ms/4x CPU cold mobil median LCP home14708ms/ürün14772ms; PNG görseller ağır. Fonksiyonel kabul performans başarısı değildir. Medya/orijinaller değiştirilmedi; yedekli PNG türev optimizasyonu ayrı iş. Fiziksel Safari/görsel kabul, gerçek payment-provider ve eski JPEG backfill de ayrıca açık. Paneli yeniden kurma veya canlı modülleri kendiliğinden açma. [Ayrıntılı tema kabulü](https://github.com/muhammetdkaya/codela-storefront/blob/main/docs/acceptance/2026-10-16-product-sheet.md).

