# Mağaza kurulum tarifi v0

2.1 görevi P1-2. Kurulu ve boş bir WordPress'i tek komutla Codela mağazasına dönüştürür. Hosting firmasına bağlı değildir: SSH ve WP-CLI erişimi olan her sunucuda çalışır.

```bash
bash scripts/codela-kur.sh --path=/var/www/site
```

## Ne yapar

Sırasıyla:

1. WordPress'in kurulu ve tek site olduğunu denetler.
2. Türkçe dil paketini kurar; site dili seçilmemişse Türkçe yapar.
3. WooCommerce'i kurar ve Türkçe dil paketini etkinleştirmeden önce ekler; böylece WooCommerce'in ilk etkinleşmede açtığı sayfalar Türkçe adlarla oluşur.
4. Codela Toolkit'i kurar. Varsayılan kaynak GitHub'daki son sürümdür ve paket SHA-256 ile doğrulanır.
5. `wp codela kurulum` komutunu çalıştırır:
   - Türkiye varsayılanları: TL, `1.234,56 ₺` biçimi, İstanbul saat dilimi, mağaza ülkesi Türkiye, yalnız Türkiye'ye satış, kg/cm, `/%postname%/` kalıcı bağlantılar.
   - Storefront'u panel güncellemesinin kullandığı kararlı beslemeden kurar; paket aynı SHA-256 denetiminden geçer. Sonra etkinleştirir.
   - Başlangıç şablonunu (ev ve dekorasyon) mevcut demo kurucusuyla yükler: 10 görsel, kategoriler, 10 ürün, ana sayfa, hakkımızda, iletişim, WooCommerce sayfaları, menü, ana sayfa ve menü ataması.

## Güvenli yeniden çalıştırma

- Her adım önce mevcut durumu okur. Aynı komutu ikinci kez çalıştırmak hiçbir şeyi değiştirmez.
- Yarıda kalan kurulum (bağlantı kopması, süre sınırı, süreç sonlandırma) aynı komutla kaldığı yerden sürer. Şablon içeriği işaretli kaydedilir; kopya oluşmaz.
- Bir varsayılan, yalnız WordPress/WooCommerce'in ilk değerindeyse değişir. Mağaza sahibinin seçtiği değer korunur ve durum tablosunda `korundu` olarak görünür.
- Etkin tema WordPress'in varsayılan teması değilse kurulum durur; geçmek için `--tema-degistir` gerekir.
- Panelden başlatılmış bir kurulum sürüyorsa komut onun bitmesini bekler.
- Kurulum parola, ödeme bilgisi veya müşteri verisi istemez ve kaydetmez.

## Seçenekler

| Seçenek | Anlamı |
|---|---|
| `--path=<klasör>` | WordPress klasörü (varsayılan: bulunulan klasör) |
| `--toolkit-zip=<dosya>` | Toolkit'i bu ZIP'ten kurar |
| `--toolkit-surum=<x.y.z>` | Toolkit'i GitHub'daki bu sürümden kurar |
| `--woocommerce-surum=<x.y.z>` | Belirli WooCommerce sürümü |
| `--dil=<kod\|yok>` | Site dili (varsayılan `tr_TR`) |
| `--en-fazla-adim=<sayı>` | Bu çalıştırmada en fazla bu kadar şablon adımı; kısa süre sınırı olan sunucular için |
| `--tema-degistir` | Varsayılan olmayan etkin temanın yerine de Storefront'a geç |

Root olarak çalışan sunucularda: `CODELA_WP="wp --allow-root" bash scripts/codela-kur.sh ...`. Doğrusu komutu site dosyalarının sahibi olan kullanıcıyla çalıştırmaktır.

Durumu değiştirmeden görmek için: `wp codela kurulum --durum` veya `--durum --format=json`.

Çıkış kodları: `0` tamam, `1` hata, `2` yarım kaldı (aynı komutla devam).

## Gerekenler

- WordPress 6.5+, PHP 8.0+, WooCommerce 9.0+ (tarif kurar), WP-CLI 2.x, bash, curl, sha256sum.
- MySQL/MariaDB üzerinde şablonun yazdığı yazı, meta, terim, ilişki ve WooCommerce ürün arama tablolarında InnoDB gerekir. Motor doğrulanamazsa veya MyISAM bulunursa tarif durur. Tabloları kendiliğinden dönüştürmez. SQLite uyarlaması ayrı bir yoldur.
- Ürün, varyasyonları ve tamamlanma işareti birlikte kaydedilir. Önceki sürümden yarım kalmış ürün yayımlanmışsa, adı değişmişse veya yabancı alt kayıt içeriyorsa önce yedek alıp elle inceleyin. WooCommerce silme kancalarının dış etkileri, önbellek ve diskteki görseller SQL geri almasına dahil değildir.
- Sunucudan `wordpress.org`, `github.com` ve `raw.githubusercontent.com` adreslerine HTTPS erişimi.
- Apache sunucularda standart WordPress `.htaccess` kuralları (hosting kurulumları genelde ekler). Nginx için ek ayar gerekmez.

## Kapsam dışı (v0)

Hosting ve alan adı satın alma, SSL, ödeme yöntemi (P1-4), KDV/vergi ayarları, kargo ücretleri, e-posta gönderimi ve mağazanın "yakında" modundan çıkarılması bu tarifte yoktur. Şablon ürünleri örnek içeriktir; mağaza sahibi kendi içeriğiyle değiştirir.

## Doğrulama

`.github/workflows/store-setup.yml` boş bir İngilizce WordPress'te (6.5.5 + WooCommerce 9.0.2 ve en güncel sürümler) şunları dener: adım sınırında duran kurulum, şablon ortasında zorla sonlandırılan süreç, kaldığı yerden devam, ikinci tam çalıştırmanın hiçbir şeyi değiştirmemesi, kopya içerik olmaması ve PHP hata kaydı. Sonunda ziyaretçi gözünden ana sayfa, mağaza ve ürün sayfasının ekran görüntülerini alır (Türkçe sayfa dili, TL fiyat, sepete ekleme formu). Görüntüler koşunun `kurulum-wp-*` dosyasındadır. İş akışı haftada bir de çalışır; kararlı tema beslemesi ve WordPress/WooCommerce sürümleri değiştikçe tarifin bozulmadığını gösterir.

## Desteklenen sürümler (P1-1)

Toolkit ve Storefront birlikte **WordPress 6.5+ ve WooCommerce 9.0+** ister; eklenti başlığı, readme ve CI matrisi aynı aralığı söyler. CI iki ucu sınar: en düşük çift WordPress 6.5.5 + WooCommerce 9.0.2, en güncel çift o günün son sürümleri. Her Toolkit değişikliğinde ve haftada bir çalışır.

Daha eski WordPress'te (CI'da 6.4.5): WordPress eklentiyi kurmaz ve etkinleştirmez. Sürüm şartı yükseltilmeden önce zaten etkin olan Toolkit çalışmaya devam eder, site açılır; `wp codela kurulum` hiçbir ayarı değiştirmeden "WordPress 6.5 or later is required." mesajıyla durur ve Storefront kurulmaz.

Eski `storefront-integration.yml` iş akışı Storefront 0.1.114'e sabitlenmiş bir codela.dev beslemesini sınıyor; güncel eşleşmeyi bu iş akışı (kararlı Storefront beslemesi + güncel Toolkit) sınar.

## Sepet doğruluğu testi (P1-3)

Kurulum tarifiyle açılan aynı mağazada G02'nin 77 sepeti gerçek WooCommerce kasasından üç durumda geçirilir; 231 sonuç. Kurallar: 1.500 TL ücretsiz kargo eşiği, 129 TL sabit kargo, 100 TL sepet kuponu, vergi kapalı.

| Durum | Ücretsiz kargo eşiği neye bakar |
|---|---|
| Kuponsuz | Ürün toplamı |
| Eşik kupondan önce | İndirimden önceki ürün toplamı (WooCommerce: "Apply minimum order rule before coupon discount" açık) |
| Eşik kupondan sonra | İndirimden sonraki tutar (aynı seçenek kapalı) |

Her sepet yeni bir misafir sepetidir: Store API ile ürünler, kupon, Türkiye adresi, kargo seçimi ve kapıda ödeme siparişi. Sepet ve sipariş tutarları (ürün, indirim, kargo, toplam) beklentiyle kuruşu kuruşuna aynı olmalı; ücretsiz kargo yalnız hak edildiğinde sunulmalı. Eşik kupondan sonra hesaplanınca kuponla toplamı artan sepetler (G02'nin işaretlediği Q03 ve Q59, +29 TL) raporda ayrıca gösterilir ve beklenenle aynı olmalı.

Test kendi eklediklerini (kargo bölgesi, kupon, kapıda ödeme ayarı, yükseltilen stok, sahte adresli siparişler) sonunda geri alır. Rapor koşu özetinde ve `kurulum-wp-*/sepet/` içinde (`sepet-dogrulugu.md`, `.csv`, `.json`). Yerel deneme:

```
CART_BASE_URL=http://127.0.0.1:8896 CART_WP_PATH=/yol/wordpress node tools/test-cart-accuracy.cjs
```

`CART_ONLY=Q03,Q59` bir alt küme çalıştırır; `CART_KEEP=1` test siparişlerini bırakır. Test verisi: [tests/fixtures/g02](../tests/fixtures/g02/README.md).

Bulgu: Eşik kupondan sonra hesaplanan mağazada ürün toplamı 1.500–1.599 TL arasındaki sepetlerde 100 TL kupon müşteriye 29 TL fazladan ödetir. Karar (Muhammet, 18 Aralık 2026): Codela mağazalarında ücretsiz kargo eşiği kupondan önce hesaplanır ("Apply minimum order rule before coupon discount" açık). Test iki kuralı da sınamaya devam eder.

## Bilinen durum

- Kurulum komutunu içeren ilk Toolkit sürümü henüz GitHub'da yayımlanmadı. O sürüm yayımlanana kadar tarif `--toolkit-zip` ile kullanılır. Sürüm yayını Muhammet'in açık talebiyle olur.
- Hazır komut WP-CLI içindir. Panelden "Mağaza aç" akışı (P1-5) aynı PHP işlevlerini (`codela-commerce-toolkit/includes/store-setup.php`) kullanacak.
- Eski C01–C03 prototipi sentetik bir ortamda çalışıyordu. Bu tarif onun yerini gerçek WordPress'te alır ve aynı ilkeleri korur: yönetici tarayıcısına bağlı değildir, WP-Cron'a güvenmez, zamanlayıcı yoksa açık devam (komutu yeniden çalıştırmak) yeterlidir.
