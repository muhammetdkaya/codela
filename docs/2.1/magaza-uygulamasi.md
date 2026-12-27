# Mağaza uygulaması (P1-9, P1-10)

Güncelleme: 27 Aralık 2026. Mağaza sahibinin siparişlerini ve ürünlerini WordPress yönetimine girmeden, sitenin kendi adresinde (`/panel/`) yönettiği ekranlar. Bu not [Mağazam paneli tasarım notunun](magazam-paneli.md) "ayrı bir ön yüz uygulaması kurulmaz" ve "listeler yeniden yazılmaz" kararlarının yerini alır (Muhammet, 18–20 ve 27 Aralık 2026). Rol, yetki ve wp-admin ekranlarıyla ilgili bölümleri geçerlidir.

## Kararlar

1. **Tasarımın ölçüsü 2.1 panel prototipidir (0.1.73).** Header ve alt menü Storefront temasınınkidir: aynı cam yüzey, ölçü, hareket ve sınıf adları. Temadaki bir görünüm değişikliği `store-app/assets/shell.css` ve `dock.js` dosyalarına da işlenir.
2. **Kapalı gelir.** Codela › Genel › "Mağaza uygulaması (Önizleme)" ile açılır. Kapalıyken adres, veri kapıları ve yönlendirme yoktur; wp-admin'deki Mağazam aynen çalışır. Müşteri mağazalarında kendiliğinden açılmaz.
3. **İkinci bir kayıt tutulmaz.** Ürün, sipariş, stok ve fiyat WooCommerce'indir. Her değişiklik WooCommerce nesneleriyle ya da işin sahibi modülle (kargo takibi) yapılır; e-posta, stok ve kancalar wp-admin'deki gibi çalışır. Fiyat okuma wp-admin formuyla aynıdır (`StorePanel::parse_price`).
4. **Temadan bağımsızdır.** Sayfa `wp_head()` çağırmaz; tema ve diğer eklentiler panele karışmaz.
5. **Sipariş yalnız sıradaki adıma geçer.** Adımı sunucu hesaplar (`next_step`). İstek, ekranda görülen durumu da gönderir; sipariş o sırada değiştiyse işlem yapılmaz, güncel hali açılır.
6. **Ödenmiş sipariş buradan iptal edilmez.** Para iadesi şimdilik WooCommerce'in sipariş sayfasındadır.
7. **Her bilginin tek yeri vardır.** Mağaza bilgileri WooCommerce ayarlarıdır; iletişim bilgisi Ayarlar'dan bir kez yazılır, iletişim sayfasındaki bölüm de aynı kayıttan güncellenir. wp-admin'deki Mağazam formları ve uygulama aynı kaydetme işlevlerini kullanır (`StorePanel::save_*`).
8. **Vitrin, sayfanın kendi bölümlerini düzenler.** Yeni bir düzen kaydı açılmaz; `_codela_page_layout` (veya sayfa yazısındaki düzen) aynı şema denetiminden geçer. Sayfanın geri kalanına dokunulmaz ve WordPress geçmişi tutulur.
9. **Yazılar Türkçedir.** Uygulamanın dili JavaScript dosyalarındadır; sunucu yalnız kısa hata kodu döner.

### Para ile ilgili kurallar (P1-11)

- Havale ve kapıda ödeme buradan açılır. Başka eklentilerin ödeme yöntemleri listelenir, değiştirilmez; kendi ayar sayfaları açılır.
- Hesabı olmayan mağazada havale açılmaz; havale açıkken son hesap silinmez. IBAN denetim rakamlarıyla kontrol edilir. Her hesap değişikliği site yöneticisinin e-postasına bildirilir, IBAN'ın yalnız son dört hanesi yazılır.
- Kargo üç seçenektir: belirli tutardan sonra ücretsiz, her siparişte aynı ücret, hep ücretsiz. Türkiye'ye hizmet eden WooCommerce bölgesinin iki yöntemi (sabit ücret, ücretsiz kargo) değişir. Bölgeye, ürüne, formüle veya firmaya bağlı bir kurulum "özel" sayılır ve değiştirilmez.
- Ücretsiz kargo sınırı kupondan önceki tutara göre hesaplanır (Muhammet, 18 Aralık 2026) ve sınır aşılınca ücretli seçenek gösterilmez.
- Mağaza sahibi yalnız açılınca çalışan modülleri görür. Anahtar, oran veya hukuki metin isteyenler (KVKK, taksit, bildirimler, otomasyon, CSV) site yöneticisindedir.

### Mesajlar ve Müşteriler (P1-13)

- Mesajlar, Destek kutusu modülünün talepleridir; modül kapalıyken menüde yoktur. Cevap ve karar modülün kendi yolundan geçer (`send_admin_reply`, `apply_ticket_status_change`): kayıt, otomasyon ve müşteriye haber wp-admin'deki gibidir.
- Karar (onay, ret, çözüldü) ekranda görülen konuşma için verilir. Müşteri o sırada yeni bir şey yazdıysa işlem yapılmaz, yeni mesaj gösterilir.
- Codela'nın bütün e-postaları "E-posta" modülünden geçer; o kapalıyken destek cevabı, sepet hatırlatma, yorum isteme ve benzerleri kimseye ulaşmaz. Panelden böyle bir modül açılınca e-posta da açılır; açık değilse Mesajlar'da ve modülün sayfasında tek dokunuşluk uyarı görünür.
- Müşteriler siparişlerden okunur: aynı e-postayla verilen siparişler tek kişidir, üyelik gerekmez. Yalnız ödenmemiş veya iptal siparişi olan kişi listelenmez. Müşteri sayfasının adresinde sipariş numarası vardır; e-posta adrese ve kayıtlara yazılmaz.

### Raporlar (P1-14)

- Satış, parası gelen siparişlerin tutarıdır; iade düşülür, iptal sayılmaz. Panel'deki bugün ile Raporlar'daki bugün aynı hesaptır.
- Rakamlar siparişlerin kendisinden okunur. WooCommerce Analytics tabloları arka planda sonradan dolduğu ve kapatılabildiği için kullanılmaz. Sonuç 5 dakika saklanır, sipariş değişince silinir.
- Karşılaştırma aynı uzunluktaki önceki dönemin aynı saatine kadardır.
- Satışın geldiği yer WooCommerce'in sipariş kaynağı kaydıdır. Kayıt yoksa "Bilinmeyen" yazılır ve sona konur.
- Ziyaret ve dönüşüm sayılmadığı için gösterilmez; kârlılık ürün maliyeti istendiğinde eklenir.

### Kampanyalar (P1-15)

- Kupon WooCommerce'in kendi kaydıdır, indirimi WooCommerce hesaplar. Uygulama yalnız gösterdiği alanları yazar; wp-admin'de konmuş ürün ve e-posta sınırları kalır.
- Kod İngilizce harf ve rakamdan oluşur. Müşteri Türkçe klavyeyle ı, İ veya ş yazsa da kupon bulunur.
- Son gün dahildir: kupon o günün gece yarısında biter. (wp-admin'deki tarih o günün başında biter.)
- Ücretsiz kargo kuponu, belirli tutardan sonra açılan ücretsiz kargoyu tutar dolmadan açar. Mağazada ücretsiz kargo yoksa bu seçenek görünmez; sonradan kapanırsa kupon "Çalışmıyor" diye gösterilir.
- WooCommerce 9.0 kuponun kapalı durumunu kaydetmez; uygulama durumu ayrıca yazar ve kod önbelleğini temizler.
- Kullanılmış kupon silinmez, kapatılır. Sepet hatırlatmanın kişiye özel açtığı kuponlar (CR-…) listelenmez.
- Sepet kuralı, hediye çeki ve toplu duyuru henüz yok: arkalarında çalışan bir modül yok.

## Dosyalar

| Dosya | İş |
|---|---|
| `includes/store-app.php` | Adres, giriş ve yetki, sayfanın ilk verisi |
| `includes/store-app-api.php` | `codela/v1/panel/*` veri kapıları: siparişler, ürünler, gün özeti |
| `includes/store-app-settings.php` | Ayarlar ve Vitrin'in veri kapıları |
| `includes/store-app-modules.php` | Modüllerin listesi ve anahtarı |
| `includes/store-app-people.php` | Mesajlar (destek modülünün talepleri) ve Müşteriler |
| `includes/store-app-money.php` | Ödeme yöntemleri, havale hesapları, kargo ücreti, satıcı bilgileri |
| `store-app/shell.php` | Sayfanın kendisi: header, menüler, zemin. Codela Merkez ile ortak |
| `store-app/assets/machine.js` | Adresler, geçişler, dokunuşlar, görünüm. Codela Merkez ile ortak |
| `store-app/assets/app.js` | Mağaza panelinin sayfaları ve menüdeki sayılar |
| `store-app/assets/{home,orders,products,settings,storefront,modules,money,people,reports,campaigns}.js` | Ekranlar |
| `includes/store-app-reports.php` | Raporlar: satış, en çok satanlar, satışın geldiği yer |
| `includes/store-app-coupons.php` | Kampanyalar: kupon kodları |
| `store-app/assets/chart.js` | Günün ve günlerin satış grafiği (Panel ve Raporlar) |
| `store-app/assets/{ui,api,icons,dock,photo}.js` | Ortak bileşenler, istekler, simgeler, alt menü, fotoğraf gönderme |
| `store-app/assets/{shell,app}.css` | Temadan gelen çubuklar; uygulamanın kendi görünümü |

Derleme adımı ve dış kütüphane yoktur. Inter yazı tipi pakettedir (`store-app/NOTICE.txt`).

## Yetki

Her veri kapısı önce `codela_manage_store`, sonra kaydın kendi WooCommerce yetkisini ister (`edit_shop_orders`, `edit_products`, `publish_products`, `upload_files`); tek kayıtta ayrıca o kaydı düzenleme yetkisine bakılır. Ayarlar ve Vitrin, wp-admin'deki Mağazam formlarıyla aynı yetkiyi (`codela_manage_store`) ister; sayfa bölümlerinde sayfayı düzenleme yetkisi de aranır. İstekler oturum çerezi ve WordPress REST jetonu ister. Sayfa önbelleğe alınmaz ve aranmaz. Tam sayfa önbelleği kullanan sunucularda `/panel/` hariç tutulmalıdır.

## İlk parça ve sonrası

| Parça | Kapsam | Durum |
|---|---|---|
| 1 | Panel, Siparişler, Ürünler (P1-9) | codela.dev'de, kapalı gelir |
| 2a | Ayarlar ve Vitrin (P1-10) | codela.dev'de |
| 2b | Ödeme yöntemleri, kargo ücreti, satıcı bilgileri; Modüller'in mağaza sahibine açılması (P1-11) | codela.dev'de |
| 2c | Modüller (P1-12) | codela.dev'de |
| 2d | Mesajlar, Müşteriler (P1-13) | codela.dev'de |
| 2e | Raporlar (P1-14) | codela.dev'de |
| 2f | Kampanyalar: kuponlar (P1-15) | codela.dev'de |
| 3 | Codela Merkez paneli (P1-16) | codela.dev'de, kapalı gelir; ayrı belge: [merkez.md](merkez.md) |
| 4 | Üyelik ve deneme mağazası, hosting ve alan adı bağlantısı | Sırada, tek tek |

İlk parçada bilerek olmayanlar: Brain'le konuşma, bildirimler, iade, fatura, sipariş düzenleme, seçenek ekleme, mağazayla büyüyen menü. "Brain önerileri" şimdilik kurallıdır: hazırlanacak ve ödeme bekleyen siparişler, azalan ve tükenen stok.
