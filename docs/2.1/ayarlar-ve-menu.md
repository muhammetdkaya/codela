# Ayarlar ve sol menü

29 Aralık 2026. Muhammet'in taslak üzerinde tek tek verdiği kararlar. Görevler [P1-86 – P1-93](gorevler.md#p1-86-ayarlar-üç-parça). Panelin geri kalanı [magaza-uygulamasi.md](magaza-uygulamasi.md) dosyasındadır; bu not onun menü ve Ayarlar kararlarının yerini alır.

**Ölçü taslaktır.** Muhammet'in verdiği `Codela-ayarlar-taslak.html` tarayıcıda açılır ve tıklanır. Sayfa adları, sıra ve yazılar oradan alınır. Taslak panelin kendi dosyalarıyla (`store-app/assets/`) çalışır, kayıtları örnektir. Dosyanın sonunda taslağa eklenen sayfaların kaynağı da vardır (`kaynak-konular.js`, `kaynak-menu.js`, `kaynak-isler.js`, `kaynak-yonetici.js`, `kaynak-ek.css`): düzeni oradan oku, veriyi gerçek kapılara bağla. Dosyayı depoya koyma.

## Kararlar

1. **Yeni tasarım yok.** Panelin kendi satırı, kutusu, anahtarı ve başlığı kullanılır.
2. **Her şey tek panelde.** Teknik ayarlar da oradadır, yetkisi olan görür.
3. **"Modül" sözü ekranda geçmez, adı özelliktir.** Kodda, klasörde ve kayıt adlarında `module` kalır.
4. **Bir satır ya sayfa açar ya da açıp kapatır,** ikisi birden olmaz. Açılan sayfanın başlığı basılan satırın adıdır.
5. **Her ayarın tek yeri vardır.** Başka yerden gerekiyorsa oraya aynı sayfayı açan bir satır konur, ayarın kopyası konmaz.
6. **Turuncu yalnız uyarıdır** (eksik). Sayılar ve durumlar gridir.
7. **İşlem isteyen listeler sol menüdedir,** Ayarlar'da liste yoktur.

## Ayarlar

Tek sayfa, yukarıdan aşağıya:

### 1. Mağaza kutusu
Üstte mağazanın görüntüsü, adı, adresi ve "Mağazamı gör". Altında satırlar:

| Satır | Sayfa | Not |
| --- | --- | --- |
| Vitrin | `vitrin` | Bugünkü Vitrin. Sol menüden kalkar, geri düğmesi Ayarlar'a döner. "Hesabım sayfası sade olsun" anahtarı da buradadır |
| Şablon | `ayarlar/sablon` | Kullanılan şablonun adı yazar (P1-90) |
| Mağaza bilgileri | `ayarlar/magazam` | İki satır: Ad ve adres, İletişim bilgileri. Bugünkü `ayarlar/magaza` sayfasının başlığı "Ad ve adres" olur |
| Satıcı bilgileri | `ayarlar/satici` | Boşsa "Eksik". ETBİS bu sayfanın altındadır |
| Mağaza durumu | `ayarlar/durum` | Açık ya da Çok yakında |
| Profil ve görünüm | `ayarlar/profil` | |

### 2. Eksikler
Yalnız o olmadan satış yapılamıyorsa görünür: "2 eksiğin var" ve her eksiğin yanında nedeni. Doldurunca kendiliğinden gider. Eksik sayılanlar: hiç ödeme yöntemi yok · havale açık ama IBAN yok · kargo ücreti yok · satıcının adı ya da adresi yok. İsteğe bağlı ayar eksik sayılmaz. Aynı sayı sol menüde Ayarlar satırında da yazar ("2 eksik"). Kural sunucuda tek yerde hesaplanır.

### 3. Genel ayarlar
Her mağazada olan, kapatılmayan şeyler. Tek kutu, bu sırayla: Ödeme yöntemleri · Kargo ücreti ve firması · Yasal metinler · Bana gelen bildirimler · Ekip ve yetkiler · Brain · Teknik ayarlar.

- **Ödeme yöntemleri:** Kartla ödeme (iyzico, PayTR), Havale / EFT (anahtar ve hesaplar), Kapıda ödeme (anahtar).
- **Kargo ücreti ve firması:** Kargo ücreti, Kargo firması (Geliver).
- İkisinin altında "İlgili özellikler" başlığıyla tek satır vardır: Sepet ve ödeme, Kargo takibi ve stok.
- **Ekip ve yetkiler:** Değişiklik geçmişi bu sayfanın altındadır.

### 4. Özellikler
Açılıp kapanan her şey, altı başlıkta. Başlığın yanında kaçının açık olduğu yazar.

| Başlık | İçindekiler |
| --- | --- |
| Ürün sayfası | Teslim günü yazısı `delivery-eta` · Son kalan ürün yazısı `urgency-badge` · Güven yazıları `trust-badges` · Kaç kişi bakıyor `live-visitor` · WhatsApp düğmesi `whatsapp-button` · Teklif isteme `quote-pdf` |
| Sepet ve ödeme | Taksit `taksit` · Ücretsiz kargo çubuğu `free-shipping-bar` · Sepet kuralları `basket-rules` · Hediye paketi `gift-wrap` · İstenen bilgiler `checkout-pro` · İl ve ilçe listeden seçilsin `address` · Sepeti hatırlat `cart-recovery` · Müşteri ödediğini bildirsin `eft-notify` · Ödemeyi hatırlat `payment-reminder` |
| Sipariş ve fatura | Fatura programı `e-invoice` · Fatura PDF'i `invoice-pdf` · Siparişleri Excel'e aktar `accounting-export` · Şüpheli siparişi beklet `fraud` · Kârlılık `profit` |
| Kargo takibi ve stok | Kargo takibi `cargo-tracking` · Gecikeni haber ver `delay-monitor` · Mağazadan teslim `store-pickup` · Stok azalınca haber ver `stock-alert` · Stok gelince müşteriye haber `back-in-stock` · Tedarikçi dosyası `marketplace-sync` |
| Mesaj ve otomasyon | Mesajlar `helpdesk` · Otomasyonlar `webhooks` · Yorum isteme `review-request` · E-posta gitsin `email` · SMS `sms` · WhatsApp `whatsapp` |
| Pazaryeri ve reklam | Trendyol, N11 `marketplaces` · Google, Meta, TikTok, Merchant `measurement` · Ziyaretçi sayacı `visitor-count` |

Yeni bir modül eklenince bu altı başlıktan birine girer, yedinci başlık açılmaz. Hiçbir yerde olmayan modülü yakalayan bir test yazılır. Başlık dışında duranlar: `card-payment` (Ödeme yöntemleri), `cargo-label` (Kargo ücreti ve firması), `kvkk` (Yasal metinler), `store-appearance` (Vitrin), `product-import` (Ürünler › Ürünlerini getir) ve ana modüller.

**Özelliğin sayfası** hep aynıdır: ad, tek cümle, Açık/Kapalı anahtarı, yalnız sık değişen ayarlar. Gerisi iki kapalı satırdadır: "Yazıyı değiştir" ve "Diğer ayarlar". Kapalı özellikte yalnız anahtar durur. Yalnız anahtarlardan oluşan sayfada Kaydet yoktur, dokununca kaydolur. Ürün sayfasında görünen dört özellikte (son kalan, kaç kişi bakıyor, güven yazıları, WhatsApp) üstte müşterinin göreceği küçük örnek vardır.

**Ana modül** (ör. `growth`, `finance`) ekranda görünmez. Bir özellik açılınca ana modülü de açılır; bugünkü "Önce üstteki modülü aç" uyarısı kalkar. Ana modülün kapanması yalnız WordPress'teki yedek ekrandadır.

Mesajlar kapatılırken uyarılır: "Kapatırsan müşterin siteden yazamaz ve iade isteği gönderemez."

## Sol menü

Yukarıdan aşağıya:

1. **Mesajlar.** `helpdesk` açıksa hep görünür, yanında cevap bekleyen sayısı.
2. **Acil listeler.** Özelliği açıksa ve içinde iş varsa görünür, boşsa görünmez: Havale onayı `eft-notify` · İncelenecekler `fraud` · Geciken kargolar `delay-monitor` · Teklif isteyenler `quote-pdf`.
3. **Bekleyen işler.** Yanında toplam sayı olan tek satır, dokununca altında açılır: Ödeme bekleyen `payment-reminder` · Sepette kalanlar `cart-recovery` · Stoğu azalanlar `stock-alert` · Yeni yorumlar `review-request` · Gitmeyen mesajlar `notifications`. Aynı kural: özelliği açık ve içinde iş olan görünür. Hiçbiri yoksa satır da yoktur.
4. Çizgi. Kampanyalar, Raporlar, Müşteriler.
5. Çizgi. Ayarlar, yanında eksik sayısı.
6. En altta, ayrı: WordPress'e dön (yönetici görür).

- "Diğer sayfalar" bölümü kalkar. Kampanyalar, Raporlar ve Müşteriler sipariş sayısına bakmadan görünür (`StoreApp::JOINS` ve `rest` kalkar).
- Telefonda alt menüde olan sayfa sol menüde yinelenmez. Alt menü bugünkü gibi kalır: ilk siparişten önce ortada Vitrin, sonra Siparişler. Ortada Vitrin varken Siparişler sol menüdedir. Vitrin sol menüye hiç girmez.
- **Soldan açılan her sayfanın sol üstünde menü düğmesi vardır,** geri düğmesi yalnız onun içinden açılan sayfadadır (`root: true`). Sepette kalanlar, Yorumlar, Teklif isteyenler ve Gönderilenler de böyledir.
- Soldan açılan süzülmüş listenin başlığı satırın adıdır ("Geciken kargolar"), altında bölümü yazar ("Siparişler").
- Boş liste kaybolmuş sayılmaz: Siparişler, Ürünler ve Mesajlar sayfasının kendi menüsünden her zaman açılır.
- Ekip görevlerinin (kargo, ürün, destek) menüsü değişmez. Onlara yalnız açabildikleri liste gösterilir; sayı da yetkiye göre hesaplanır.
- Sayılar tek istekte gelir (`counts`). Havale onayı, havaleyi bildiren müşterilerdir ve Panel'deki "Karar senin" ile aynı kümedir. Sunucuya üç yeni sipariş süzgeci eklenir: `wire`, `review`, `late`.

## Otomasyonlar

Ayarlar › Mesaj ve otomasyon › Otomasyonlar. Flowboard kanvası menüden kalkar, kaydı kalır.

- **Tek kayıt.** Panel, kanvasın kaydını (`codela_canvas_state`) okur ve yazar. İkinci bir kayıt açılmaz; panelde değişen kanvasta, kanvasta değişen panelde görünür. Bir gönderimin açık olması modülün kendi ayarındaysa (`email_enabled`, `notify_admin_email` gibi) panel de o ayarı değiştirir.
- **Liste:** "Bir şey olunca ne yapılsın?" Olaylar grupludur; her satırda ne olduğu, kime gittiği, hangi yoldan gittiği görünür.
- **Bir otomasyon** yukarıdan aşağıya kutulardır: olunca, bekle, müşteriye yaz ya da bana haber ver, adım ekle. Dalı olan akış burada düzenlenmez, yalnız gösterilir ve kaydı olduğu gibi korunur. Tanınmayan bir düğüm silinmez.
- **Aynı mesaj iki kez gitmez.** Yeni adım eklemek var olan gönderimi çoğaltmaz; testte denenir.
- Sepeti hatırlat, Ödemeyi hatırlat, Yorum isteme ve Gecikeni haber ver yalnız otomasyonunda açılıp kapanır. Özellikler'deki satırları aynı sayfayı açar.
- **P1-82'deki Mesaj şablonları buraya girer.** Ayarlar'daki satırı ve `ayarlar/sablonlar` listesi kalkar. Yazı düzenleme sayfası (yol sekmeleri, etiketler, tasarlanmış e-postanın korunması) olduğu gibi kullanılır ve otomasyondaki "Yazısı" satırından açılır. "İki mesaj birden gidebilir" uyarısı kargo otomasyonunda durur. Eski adres yeni sayfaya yönlenir.
- Flowboard kapalıyken de sayfa açılır ve modüllerin kendi mesajları düzenlenir. "Yeni otomasyon" ya da "Adım ekle" denince Flowboard kendiliğinden açılır; önce açılmasının var olan gönderimi değiştirmediği denenir.

## Şablon

- Şablon sayfasında site tipi seçimi yoktur. Hizmet veren siteyi yönetici Teknik ayarlar › "Site ne yapıyor" satırından seçer (Muhammet, 31 Aralık 2026; P1-99). Kayıtlı `site_experience` değeri değiştirilmez; ajans seçili sitede davranış aynı kalır.
- Dört şablon: Ev ve dekorasyon, Giyim ve aksesuar, Kozmetik ve bakım, Genel mağaza. Ajans yalnız codela.dev'de görünür. Son üçü bugün `codela-merkez/trial/` içindedir, eklentiye taşınır; Merkez de oradan okur, ikinci kopya kalmaz.
- Şablon değişince ana sayfa ve kategoriler değişir. Mağaza sahibinin ürünü, siparişi, yazdığı sayfa ve değiştirdiği yazı silinmez. Örnek ürünler yalnız istenirse gelir. Önceki şablona dönünce onun sayfaları geri gelir. Geçiş ikinci kez yazılmaz, var olan kullanılır (`includes/theme-preset-activation.php`).
- "Siteyi başa döndür" Şablon sayfasında değil, Teknik ayarlar'dadır. Bugünkü yazarak onaylama adımı kalır.

## Teknik ayarlar ve yetki

- İçindekiler: Bölge ve hazır metinler · Müşteri bilgilerini şifrele · Hatalar · Güncellemeler · Bütün bağlantılar · Siteyi başa döndür.
- Ekip ve yetkiler sayfasında iki anahtar: "Panele girebilsin" ve "Teknik ayarları görsün". Bu anahtarları ve şifrelemeyi yalnız yönetici (`manage_options`) değiştirir.
- Gizlemek yetmez: teknik kapıların her biri sunucuda aynı yetkiyi denetler, testte yetkisiz kişiyle çağrılır.

## Panelde olmayan ayarlar

28 Aralık'ta WordPress'teki bütün Codela ekranları gezildi. Paneldeki 19 özellik sayfasının WordPress'te 187 ayarı var, 96'sı panelde yok. P1-82 ve P1-7 bunların bir bölümünü çözdü; işe başlarken yeniden say.

| Özellik | Panelde olmayan | Yeri |
| --- | --- | --- |
| `cart-recovery` | Kupon (açık, en az ve en çok tutar, tür, değer, süre) | Diğer ayarlar |
| | `retention_days`, `unconsented_retention_minutes` | Teknik |
| `live-visitor`, `urgency-badge` | Telefonda gizle, stok yazısı ve geri sayım (`stock_enable`, `timer_*`) | Diğer ayarlar |
| `whatsapp-button` | Genel mesaj | Yazıyı değiştir |
| `quote-pdf` | Hangi ürünlerde (`catalog_type`, `catalog_ids`) | Diğer ayarlar |
| `fraud` | Adres ve IP tekrarı, alt tutar, engelli ülke ve IP, güvenilen üyeler, yeni üyelik günü | Diğer ayarlar |
| | Eşikler ve puanlar (`*_threshold`, `*_score`) | Teknik |
| `eft-notify` | Onaylanınca durum, siparişe not | Diğer ayarlar |
| | Dekont boyutu (`max_upload_mb`) | Teknik |
| `payment-reminder` | Kaç kez ve ne zaman (`reminder_hours`, `reminder_labels`) | Otomasyondaki "bekle" |
| `review-request` | Hangi ürünlerde (`all_products`, `target_categories`) | Diğer ayarlar |
| `cargo-tracking` | Numara yazılınca durum değişsin, hazırlık uyarısı saati | Diğer ayarlar |
| `delay-monitor` | Siparişe not | Diğer ayarlar |
| | `check_interval` | Teknik |
| `stock-alert` | Aynı ürün için bekleme (`cooldown_hours`) | Diğer ayarlar |
| `gift-wrap` | Not ve ücretin adı | Yazıyı değiştir |
| `invoice-pdf` | `allowed_pdf_hosts` | Teknik |
| `checkout-pro` | `personal_id_capture_purpose` | Teknik |
| `eft-notify`, `stock-alert`, `delay-monitor`, `helpdesk`, `fraud`, `cargo-tracking` | E-posta, SMS ve WhatsApp ile haber verme ve yazıları | Otomasyonlar |

Panelde sayfası hiç olmayanlar:

- **Taksit:** nerede görünsün, bankalar ve oranlar.
- **Yasal metinler:** sorulan onaylar ve yazıları, sözleşmenin e-postaya eklenmesi, izin kaydı bağlantısı (Teknik), eski sözleşmeleri içe alma (Teknik).
- **Tedarikçi dosyası:** dosya, link, sütunlar, ayırıcı, stok ve fiyat seçimi, saatlik yenileme.
- **WhatsApp bağlantısı** (Twilio), SMS için Twilio, sessiz saatler, deneme mesajı.
- **Gönderilenler:** giden ve gitmeyen mesajlar, yeniden gönder.
- **Ürün sayfasında yeri:** altı özelliğin sayfadaki yeri (`placement`).
- **Vitrin › Stil ve renk:** yazı tipi, menü tasarımı, Hesabım tasarımı, cam görünüm, alt menü, footer notu, footer'ı telefonda gizle, galeri küçük görselleri, indirmeler.
- **Teknik:** WooCommerce hafifletme, ilk açılış göstergesi, erken HTML, görsel iyileştirme, Google ve IndexNow, hata kaydı, bölge, şifreleme.

Panele alınmayanlar: ajansın fiyat, kapasite ve proje ayarları (yalnız codela.dev), WordPress yönetiminin açık/koyu görünümü, "Brain kendi adresinde" önizlemesi, özelliğin kendi anahtarıyla aynı işi yapan `enabled` alanları, P1-7 ile tek kaynağa bağlanan telefon ve satıcı alanları.

## WordPress'te Codela

En son yapılır (P1-93), panel eksiksiz olmadan başlanmaz.

- WordPress menüsünde yalnız "Codela" kalır ve paneli açar. Mağazam, Brain, Modüller ve Ayarlar menüleri kalkar.
- Eski ekranlar silinmez, menüden gizlenir. Panel açılmazsa diye küçük bir yedek sayfa kalır: Paneli aç, Hata kayıtları, Özellikleri kapat, Eski ekranlar.
- Panel yalnız Türkçedir. Site dili Türkçe değilse ya da panel kapalıysa WordPress ekranları bugünkü gibi çalışır.
- Panelin kapalı gelmesi değişmez. Müşteri mağazasında açılması Muhammet'in kararıdır.

## Bilinen iki hata

- Brain'in SMS uyarısındaki bağlantı `tab=notifications` adresine gider, "Ayar Sayfası Bulunamadı" çıkar. Yazılar `tab=order-notifications` adresindedir (`modules/system/codela-brain/class-brain.php:646`).
- 320 pikselde ürün sayfası 6 piksel taşar (fotoğraf şeridi).
