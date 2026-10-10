# Codela — çalışma ve devamlılık kuralları

Bu dosya depo genelinde çalışan asistanlar içindir. Kullanıcının güncel talimatları önceliklidir.

## Her yeni tema çalışmasına başlarken

1. Bu dosyayı ve `docs/storefront-theme.md` dosyasını oku.
2. Güncel dalı, son commitleri ve ilgili kodu incele. Belgelerdeki tarihli durumun hâlâ geçerli olduğunu doğrula; tamamlanmış işleri yeniden yapma.
3. Kullanıcıdan burada kayıtlı tercihleri tekrar anlatmasını isteme. “Codela temasına devam” talebinde aşağıdaki sıradaki işlerden ve güncel durumdan devam et.
4. Her anlamlı çalışma sonunda `docs/storefront-theme.md` içindeki durum, testler, eksikler ve sonraki adımı güncelle. Kalıcı ürün kararları değişirse bu dosyayı da güncelle. Yapıldı, test edildi ve canlıya dağıtıldı durumlarını birbirine karıştırma.

## Tema için kalıcı ürün kararları

- Öncelik sırası: **hız → sağlam altyapı → kullanım kolaylığı → görsel tasarım**. Renkler ve görünüm değişebilir; altyapı bu önceliklere göre kurulmalı.
- Mobil uygulama hissi; hızlı tepki, tutarlı gezinme ve düzgün geçişler demektir. Bu his için gereksiz kod, ağır bağımlılık veya SPA/headless mimarisi ekleme.
- Modern WordPress blok tema, theme.json ve Interactivity API kullanılır. Sepet işlemlerinde WooCommerce Store API esas alınır; para, stok ve miktar hesabının kaynağı sunucudur.
- **Tema Codela eklentisine bağımlıdır; eklenti temadan bağımsız çalışır.**
- Tema ayarları mevcut Codela ayar sayfasında yönetilir. Ortak görünüm ayarları yeniden oluşturulmaz.
- Tasarım sade ve ürün odaklıdır. Kullanıcının aradığı özgünlük, karmaşık veya bilim kurgu dekorları eklemek anlamına gelmez. Sayfaları kullanım amacı ve örneklerle değerlendirerek tek tek geliştir.
- Header: logo solda; arama, sepet ve menü sağda.
- Menü, arama ve sepet aynı görsel/etkileşim dilinde **tam ekran** açılır. Onaylanan yön Apple örneğindeki tam ekran menüdür; sayfayı yana iten menü önceki alternatifti.
- Açılışta panel aşağı iner, kapanışta yukarı çıkar; ikon hareketi panelle eşzamanlıdır. Hareket azaltma tercihi, klavye, odak ve kaydırma konumu korunur.
- Arama hızlı ve doğru olmalı; gecikmiş eski sonuç yeni sorguyu ezmemeli. Mevcut sürümün yazım hatası toleransı olmayan aramasını gelişmiş arama gibi tanıtma.
- Tutarlı ikon paketi kullanılır: mevcut uygulama yerel Lucide SVG ikonlarıdır; tüm paketi veya ikon fontunu yükleme.
- Ana sayfa, hakkımızda ve iletişim içerikleri kullanıcı tarafından rahatça düzenlenebilmelidir. İçerik düzenleme deneyimi henüz kesinleşmedi; mevcut WordPress metin/blok alanının tek başına kullanıcı ihtiyacını çözdüğünü varsayma. Elementor veya başka ağır bir sayfa oluşturucuyu kendiliğinden ekleme.
- Ürün, mağaza, sepet ve ödeme sayfalarının standart tasarımını tema yönetir; bunlar için kullanıcıya sayfa oluşturucu düzenleme zorunluluğu getirme.

## Depo ve yayın sınırları

- Mağaza teması bu depoda: `codela-commerce-toolkit/theme-package/codela-storefront/`.
- Tema köprüsü: `codela-commerce-toolkit/includes/theme-support.php`.
- Ayrı `muhammetdkaya/codela-site` deposu tanıtım sitesidir; mağaza temasıyla karıştırma.
- Tema yükleme, güncelleme, indirme ve etkinleştirme Codela panelindedir. Yükleme otomatik etkinleştirme değildir.
- WordPress.org yayını ayrı bir işlemdir; tema geliştirme veya codela.dev dağıtımı için verilmiş yetki .org yayını anlamına gelmez.
- Yeni kullanıcı talimatı ve mevcut yetki kapsamına göre ilerle; burada kayıtlı tercihleri tekrar onaylatma.

## Son doğrulanmış devam noktası — 10 Ekim 2026

- Codela Storefront 0.1.0, ortak ayarlar, tema kurucusu, tam ekran paneller, ürün araması ve Store API sepeti uygulandı.
- Uygulama commit'i: `fade057e5b9f8bf2ebf1be0669cf2378df6e0544`.
- codela.dev dağıtımı: GitHub Actions `38007128401`; validate ve deploy başarılı.
- Tema bu çalışma sırasında canlıda otomatik etkinleştirilmedi. Sonraki çalışmada mevcut etkinlik durumunu doğrula; kullanıcının daha sonra etkinleştirmiş olabileceğini hesaba kat.
- İzole WordPress/WooCommerce kurulum, güncelleme, yetki, arama görünürlüğü ve sepet testleri yapıldı. Tüm Codela modüllerinin regresyonu, gerçek cihaz animasyonları veya canlı ödeme sağlayıcısı testi tamamlandı deneme.
- **Sıradaki iş:** canlı kurulum/etkinlik durumunu doğrula; mobil görünüm, açılış-kapanış animasyonları, arama ve sepet akışını kontrol edip eksikleri düzelt. Ardından sayfa tasarımlarına tek tek geç.
- Gerçek cihaz hız ölçümleri ve içerik sayfalarının kolay düzenlenmesi hâlâ değerlendirilmesi gereken işlerdir.
