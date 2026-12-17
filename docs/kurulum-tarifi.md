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
- Sunucudan `wordpress.org`, `github.com` ve `raw.githubusercontent.com` adreslerine HTTPS erişimi.
- Apache sunucularda standart WordPress `.htaccess` kuralları (hosting kurulumları genelde ekler). Nginx için ek ayar gerekmez.

## Kapsam dışı (v0)

Hosting ve alan adı satın alma, SSL, ödeme yöntemi (P1-4), KDV/vergi ayarları, kargo ücretleri, e-posta gönderimi ve mağazanın "yakında" modundan çıkarılması bu tarifte yoktur. Şablon ürünleri örnek içeriktir; mağaza sahibi kendi içeriğiyle değiştirir.

## Doğrulama

`.github/workflows/store-setup.yml` boş bir İngilizce WordPress'te (6.5.5 + WooCommerce 9.0.2 ve en güncel sürümler) şunları dener: adım sınırında duran kurulum, şablon ortasında zorla sonlandırılan süreç, kaldığı yerden devam, ikinci tam çalıştırmanın hiçbir şeyi değiştirmemesi, kopya içerik olmaması ve PHP hata kaydı. Sonunda ziyaretçi gözünden ana sayfa, mağaza ve ürün sayfasının ekran görüntülerini alır (Türkçe sayfa dili, TL fiyat, sepete ekleme formu). Görüntüler koşunun `kurulum-wp-*` dosyasındadır. İş akışı haftada bir de çalışır; kararlı tema beslemesi ve WordPress/WooCommerce sürümleri değiştikçe tarifin bozulmadığını gösterir.

## Bilinen durum

- Kurulum komutunu içeren ilk Toolkit sürümü henüz GitHub'da yayımlanmadı. O sürüm yayımlanana kadar tarif `--toolkit-zip` ile kullanılır. Sürüm yayını Muhammet'in açık talebiyle olur.
- Hazır komut WP-CLI içindir. Panelden "Mağaza aç" akışı (P1-5) aynı PHP işlevlerini (`codela-commerce-toolkit/includes/store-setup.php`) kullanacak.
- Eski C01–C03 prototipi sentetik bir ortamda çalışıyordu. Bu tarif onun yerini gerçek WordPress'te alır ve aynı ilkeleri korur: yönetici tarayıcısına bağlı değildir, WP-Cron'a güvenmez, zamanlayıcı yoksa açık devam (komutu yeniden çalıştırmak) yeterlidir.
