## Brain 1.2.59 — header etkileşim düzeltmesi

1.2.58 kararlı yayın manifesti doğrulandı. #132 ilk CI koşusunda masaüstü hamburgerinin mobil-only overlay açmaya çalışması başarısız oldu; masaüstü sidebar korunup düğme yalnız mobilde gösterilir. Brain araması aktif yönetim bölümlerini kullanır ve mevcut AJAX yönlendirmesiyle çalışır. Mobil gerçek tıklamalar, görünüm değişimi, 320/390/1280 genişliği, hesap ikonu ve arama dönüşü kabulü genişletildi. Bu yeni revizyonun CI ve yayın sonucu henüz bekleniyor. Canlı oturum/fiziksel cihaz kabulü iddia edilmez.

## 1 Aralık 2026 — Brain kabul ve ikon tamamlama, 1.2.59 adayı

1.2.58 PR #131 tüm beş PR workflow'unda geçti ve 54b8bb910cd8200b3e7731ed6a27d5b2ff336a0b olarak birleştirildi. FTP/Release zinciri ayrıca kontrol edilecek. Gerçek WordPress 6.5.5 ve latest tarayıcı testlerinde iki kalıcı talep ilk HTML'de, AJAX dönüşünde ve admin panelinde aynı sayaçla doğrulandı. Yerel PHP 8.3 Playground WordPress'te WooCommerce ve Storefront etkin değilken ilk HTML/admin aynı iki kaydı ve 2 sayacını gösterdi; anon 302/no-store, abone 403 ve özel veri yok; shell noindex/no-store doğrulandı. Tarayıcı indirmesi 403 nedeniyle yerel görsel kabul yok.

1.2.59: hesap menüsü mevcut users ikon maskesini kullanır; ilk adayın user-round anahtarının ortak maskede karşılığı yoktu. Gerçek tarayıcı testine menü, arama, ekran görüntüleri ve abone erişim reddi eklendi. Tema kaynak/sürümü 0.1.463 korunur. Yeni CI/görsel inceleme ve yayın bekleniyor; tamamlandı denmez.

## 1 Aralık 2026 — Brain ortak yönetim arayüzü, 1.2.58 adayı

Eklenti 1.2.57 → 1.2.58; tema 0.1.463 değişmedi. İlk frontend isteğinde is_admin() kapısı yüzünden dışlanan portal ve manuel görevler, yetkili yönetim bağlamında aynı veri yolunu kullanır. Özel görevler ortak transient içine yazılmaz; sayaç/özet aynı bağlamı kullanır. Brain/Modüller/Ayarlar tek header yardımcısına taşındı; bağımsız shell sekmesiz hesap menüsü ve mevcut görünüm kayıt endpoint'ini kullanır. Ortak StoreAppearance paleti yönetim CSS tokenlarına bağlandı; kayıtlı vurgu korunur, yeni kurulum varsayılanı kehribar. Bilinmeyen runtime kanıtı günlük bulgulardan çıkarıldı; sağlık özeti verisi korunur.

Doğrulama: JS syntax ve diff kontrolü yerelde geçti. Gerçek WordPress kabulüne iki kalıcı proje talebi, ilk HTTP HTML kontrolü, AJAX dönüşü/sayaç eşitliği ve iki ekran genişliğinde görünüm değişimi eklendi. Bu testlerin CI sonucu henüz bekleniyor. Yerel PHP/tarayıcı ortamı hazırlanıyor. Kod hazırlığı yayın değildir; PR/CI/FTP/Release doğrulaması tamamlanmadı. Kalan: gerçek kabul sonucu, görsel inceleme ve yetkili yayın zinciri. Yeni sürümün yayımlandığını iddia etmeyin.

# Standalone Brain preview

Opt-in only; the original wp-admin Brain, settings and modules remain available. Enable in General Settings only after excluding /brain/ from all full-page caches (including reverse proxies and CDN). Route is reserved only when WordPress resolves it as a 404 and no matching page/post exists. Disable the switch to remove access. This preview uses manage_options; it does not grant a new employee role or change the WordPress account system. It does not implement a service worker, offline writes, or PWA installation.

Acceptance before broad rollout:
- Existing wp-admin links, AJAX and form submissions with the switch off and on.
- /brain/ logged out, customer, administrator, and expired session; no cache for every response.
- Existing /brain/ page, subdirectory WordPress, disabled feature, theme and WooCommerce off.
- Brain inbox, filters, record details, search, mobile sidebar, light/dark, forms and redirects, browser Back/Forward. Verify each active module. Links to technical settings deliberately open wp-admin.
- No private data cached by CDN or browser service worker. Confirm real cache exclusion at deployment.
- Run php tools/test-standalone-brain.php, PHP lint, JS syntax validation and existing CI. Complete live browser checks before enabling for production users.
