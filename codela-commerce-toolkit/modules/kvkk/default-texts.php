<?php
/**
 * Turkish default texts of the distance sales agreement and the pre-information
 * form, written to the Distance Contracts Regulation as amended for 1 January 2026
 * (withdrawal from delivery, return carrier and cost, mediation). Not reviewed by a
 * lawyer; the store owner is responsible for the texts shown at checkout.
 *
 * A store that never edited the earlier default keeps getting the current one:
 * codela_kvkk_migrate_legacy_default_text() swaps only an exact earlier default.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

if ( ! function_exists( 'codela_kvkk_tr_distance_sales_text' ) ) {
    function codela_kvkk_tr_distance_sales_text(): string {
        return <<<'CODELA_TEXT'
MESAFELİ SATIŞ SÖZLEŞMESİ

Madde 1 – Taraflar
Satıcı Bilgileri:
{{seller_information}}

Alıcı Bilgileri:
{{buyer_information}}

Madde 2 – Konu
Bu sözleşme, alıcının {{date}} tarihinde verdiği {{order_number}} numaralı siparişteki ürünlerin satışına ve teslimine ilişkin hak ve yükümlülükleri 6502 sayılı Tüketicinin Korunması Hakkında Kanun ve Mesafeli Sözleşmeler Yönetmeliği'ne göre düzenler. Ön bilgilendirme formu bu sözleşmenin ayrılmaz parçasıdır.

Madde 3 – Ürünler ve bedel
{{products_table}}
{{order_totals_table}}
Fiyatlara vergiler dahildir.

Madde 4 – Teslimat
Ürünler, ürün sayfasında belirtilen sürede ve her durumda sipariş tarihinden itibaren en geç 30 gün içinde alıcının bildirdiği adrese teslim edilir. Satıcı siparişi bu sürede yerine getiremeyeceğini anlarsa durumu alıcıya bildirir ve tahsil ettiği tutarı en geç 14 gün içinde iade eder. Ürün alıcıya teslim edilene kadar oluşan kayıp ve hasardan satıcı sorumludur.

Madde 5 – Cayma hakkı
Alıcı, ürünü teslim aldığı günden başlayarak 14 gün içinde gerekçe göstermeden ve cezai şart ödemeden sözleşmeden cayabilir. Cayma bildirimi bu süre içinde satıcının yukarıdaki adresine yazılı olarak veya e-posta adresine gönderilir. Alıcı, bildirimden sonra 14 gün içinde ürünü satıcıya geri gönderir. Satıcı iade için belirli bir kargo firması belirlememiştir; iade gönderiminin masrafı satıcıya aittir ve alıcıdan talep edilmez. Satıcı, iade edilen ürün kargoya verildikten sonra 14 gün içinde, teslimat bedeli dahil tüm ödemeyi alıcının ödeme yaptığı yöntemle ve masrafsız olarak iade eder. Mesafeli Sözleşmeler Yönetmeliği'nin 15. maddesinde sayılan hâllerde cayma hakkı kullanılamaz.

Madde 6 – Ayıplı ürün
Teslim edilen ürün ayıplıysa alıcının 6502 sayılı Kanun'un 11. maddesindeki hakları (sözleşmeden dönme, bedel indirimi, ücretsiz onarım, ayıpsız misliyle değiştirme) saklıdır. Ayıplı ürünün iade masrafı satıcıya aittir.

Madde 7 – Kişisel veriler
Alıcının kişisel verileri, satıcının {link:aydınlatma metnine} göre işlenir.

Madde 8 – Uyuşmazlıklar
Uyuşmazlıklarda, Ticaret Bakanlığının her yıl ilan ettiği parasal sınırlar içinde tüketici hakem heyetleri, bu sınırları aşan uyuşmazlıklarda arabulucuya başvurulduktan sonra tüketici mahkemeleri yetkilidir.

Madde 9 – Yürürlük
Alıcı, ön bilgilendirme formunu ve bu sözleşmeyi siparişi vermeden önce elektronik ortamda okuyup onaylamıştır. Sözleşme sipariş onayıyla kurulur.
CODELA_TEXT;
    }
}

if ( ! function_exists( 'codela_kvkk_tr_pre_information_text' ) ) {
    function codela_kvkk_tr_pre_information_text(): string {
        return <<<'CODELA_TEXT'
ÖN BİLGİLENDİRME FORMU

1. Satıcı
{{seller_information}}
Şikâyet ve talepler için yukarıdaki iletişim bilgileri kullanılabilir.

2. Alıcı
{{buyer_information}}

3. Sipariş ve fiyat
Sipariş no: {{order_number}} · Tarih: {{date}}
{{products_table}}
{{order_totals_table}}
Fiyatlara vergiler dahildir. Kargo ve diğer ek ücretler yukarıdaki tabloda gösterilmiştir; bunların dışında ödenecek başka bir ücret yoktur.

4. Teslimat
Ürünler, ürün sayfasında belirtilen sürede ve her durumda sipariş tarihinden itibaren en geç 30 gün içinde alıcının bildirdiği adrese teslim edilir.

5. Cayma hakkı
Alıcı, ürünü teslim aldığı günden başlayarak 14 gün içinde gerekçe göstermeden ve cezai şart ödemeden sözleşmeden cayabilir. Cayma bildirimi bu süre içinde satıcının yukarıdaki adresine yazılı olarak veya e-posta adresine gönderilir. Alıcı, bildirimden sonra 14 gün içinde ürünü satıcıya geri gönderir.

6. İade kargosu ve ücret iadesi
Satıcı iade için belirli bir kargo firması belirlememiştir; iade gönderiminin masrafı satıcıya aittir ve alıcıdan talep edilmez. Satıcı, iade edilen ürün kargoya verildikten sonra 14 gün içinde, teslimat bedeli dahil tüm ödemeyi alıcının ödeme yaptığı yöntemle ve masrafsız olarak iade eder.

7. Cayma hakkının kullanılamadığı hâller
Mesafeli Sözleşmeler Yönetmeliği'nin 15. maddesinde sayılan hâllerde cayma hakkı yoktur; örneğin alıcının istekleri veya kişisel ihtiyaçları doğrultusunda hazırlanan ürünler, çabuk bozulabilen veya son kullanma tarihi geçebilecek ürünler, tesliminden sonra ambalajı açılmış ve sağlık ile hijyen açısından iadesi uygun olmayan ürünler, ambalajı açılmış kitap, dijital içerik ve bilgisayar sarf malzemeleri.

8. Uyuşmazlıklar
Alıcı, şikâyet ve itirazlarını Ticaret Bakanlığının her yıl ilan ettiği parasal sınırlar içinde tüketici hakem heyetine, bu sınırları aşan uyuşmazlıklarda arabulucuya başvurduktan sonra tüketici mahkemesine iletebilir.

Bu form, mesafeli satış sözleşmesinin ayrılmaz parçasıdır ve sipariş verilmeden önce alıcı tarafından onaylanır.
CODELA_TEXT;
    }
}

if ( ! function_exists( 'codela_kvkk_legacy_default_texts' ) ) {
    /** Earlier shipped defaults: the module's own and the Türkiye preset's. */
    function codela_kvkk_legacy_default_texts( string $kind ): array {
        if ( 'mesafeli_satis' === $kind ) {
            return [
                "MESAFELİ SATIŞ SÖZLEŞMESİ\n\nMadde 1 - Taraflar\n\nSatıcı Bilgileri:\n{{seller_information}}\n\nAlıcı Bilgileri:\n{{buyer_information}}\n\nMadde 2 - Konu\nİşbu sözleşme, aşağıda belirtilen ürün/hizmetin satışına ilişkin olarak 6502 sayılı Tüketicinin Korunması Hakkında Kanun ve Mesafeli Sözleşmeler Yönetmeliği kapsamında tarafların hak ve yükümlülüklerini düzenler.\n\nMadde 3 - Ürünler\n{{products}}\n\nMadde 4 - Toplam Tutar\n{{order_total}}\n\nMadde 5 - Cayma Hakkı\nAlıcı, sözleşmenin kurulduğu tarihten itibaren 14 gün içinde herhangi bir gerekçe göstermeksizin cayma hakkını kullanabilir.\n\nTarih: {{date}}",
                json_decode( '"MESAFEL\u0130 SATI\u015e S\u00d6ZLE\u015eMES\u0130\n\nMadde 1 - Taraflar\nSat\u0131c\u0131: {{shop_name}}\nAl\u0131c\u0131: {{full_name}} ({{email}})\n\nMadde 2 - Konu\n\u0130\u015fbu s\u00f6zle\u015fme, a\u015fa\u011f\u0131da belirtilen \u00fcr\u00fcn\/hizmetin sat\u0131\u015f\u0131na ili\u015fkin olarak 6502 say\u0131l\u0131 T\u00fcketicinin Korunmas\u0131 Hakk\u0131nda Kanun ve Mesafeli S\u00f6zle\u015fmeler Y\u00f6netmeli\u011fi kapsam\u0131nda taraflar\u0131n hak ve y\u00fck\u00fcml\u00fcl\u00fcklerini d\u00fczenler.\n\nMadde 3 - \u00dcr\u00fcnler\n{{products}}\n\nMadde 4 - Toplam Tutar\n{{order_total}}\n\nMadde 5 - Cayma Hakk\u0131\nAl\u0131c\u0131, s\u00f6zle\u015fmenin kuruldu\u011fu tarihten itibaren 14 g\u00fcn i\u00e7inde herhangi bir gerek\u00e7e g\u00f6stermeksizin cayma hakk\u0131n\u0131 kullanabilir.\n\nTarih: {{date}}"' ),
            ];
        }
        if ( 'on_bilgilendirme' === $kind ) {
            return [
                "ÖN BİLGİLENDİRME FORMU\n\nSatıcı Bilgileri:\n{{seller_information}}\n\nAlıcı Bilgileri:\n{{buyer_information}}\n\nSipariş Özeti:\n{{products}}\n\nGenel Toplam: {{order_total}}\n\nTarih: {{date}}\n\nBu form, mesafeli satış sözleşmesinin ayrılmaz bir parçasıdır.",
                json_decode( '"\u00d6N B\u0130LG\u0130LEND\u0130RME FORMU\n\nSat\u0131c\u0131 Bilgileri: {{shop_name}}\nAl\u0131c\u0131: {{full_name}}\nAdres: {{billing_address}}\nTelefon: {{phone}}\nE-posta: {{email}}\n\nSipari\u015f \u00d6zeti:\n{{products}}\n\nGenel Toplam: {{order_total}}\n\nTarih: {{date}}\n\nBu form, mesafeli sat\u0131\u015f s\u00f6zle\u015fmesinin ayr\u0131lmaz bir par\u00e7as\u0131d\u0131r."' ),
            ];
        }
        return [];
    }
}

if ( ! function_exists( 'codela_kvkk_migrate_legacy_default_text' ) ) {
    /**
     * The current default when $text is, word for word, an earlier default; else $text.
     * $upgrade is the module's seller/buyer placeholder upgrade, applied to both sides
     * because a saved earlier default may already carry the upgraded placeholders.
     */
    function codela_kvkk_migrate_legacy_default_text( string $text, string $kind, callable $upgrade ): string {
        $norm = static function ( string $value ) use ( $upgrade ): string {
            $value = (string) $upgrade( str_replace( [ "\r\n", "\r" ], "\n", $value ) );
            return trim( (string) preg_replace( "/[ \t]+\n/", "\n", $value ) );
        };
        $current = $norm( $text );
        foreach ( codela_kvkk_legacy_default_texts( $kind ) as $legacy ) {
            if ( $current === $norm( (string) $legacy ) ) {
                return 'mesafeli_satis' === $kind ? codela_kvkk_tr_distance_sales_text() : codela_kvkk_tr_pre_information_text();
            }
        }
        return $text;
    }
}
