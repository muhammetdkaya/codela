# Mağazam paneli tasarım notu (P1-5a)

Güncelleme: 17 Aralık 2026. Uygulaması P1-5b'dir (Codex). Bu not ekranları, rol ve yetki modelini ve kapsam dışı bırakılanları tanımlar. Kod ayrıntısı uygulayanın kararıdır; burada yazılan davranış ve sınırlar bağlayıcıdır.

> **27 Aralık 2026:** Mağaza sahibinin günlük işleri [mağaza uygulamasına](magaza-uygulamasi.md) (`/panel/`) taşınıyor. Bu nottaki rol ve yetki tablosu ile wp-admin ekranları geçerlidir; "ayrı bir ön yüz uygulaması kurulmaz" kararı geçerli değildir.

## Amaç

Mağaza sahibi WordPress'e girdiğinde yalnız beş başlık görür: **Mağazam, Siparişler, Ürünler, Vitrin, Ayarlar**. Eklenti, tema, kod ve Codela'nın teknik ayarları yöneticide (Codela) kalır. Ürün ve sipariş her zaman aynı WooCommerce kaydıdır; ikinci bir ürün veya sipariş motoru kurulmaz.

## Temel kararlar

1. **Panel WordPress yönetiminin içindedir.** Mağazam bir Codela yönetim sayfasıdır (`wp-admin/admin.php?page=codela-magazam`). Sol menü mağaza sahibi için yukarıdaki beş başlığa indirilir ve sabit kalır. Ayrı bir ön yüz uygulaması, SPA veya React panel kurulmaz. Böylece WordPress oturumu, nonce ve yetki denetimi, HPOS sipariş ekranı ve Codela'nın mevcut sipariş paneli olduğu gibi kullanılır.
2. **Ağır işi WooCommerce'in kendi ekranları yapar.** Sipariş listesi ve sipariş ayrıntısı, ürün listesi ve gelişmiş ürün düzenleme, kategori ve kupon ekranları WooCommerce'in ekranlarıdır. Codela'nın sipariş paneli (kargo, fatura, havale bildirimi, dolandırıcılık kontrolü) sipariş ekranında zaten görünür.
3. **Codela yalnız sadeleştirme gereken yerde ekran yazar.** Ana ekran, hızlı ürün ekleme, Vitrin ve Ayarlar. Bu ekranlar sunucuda çizilir, mevcut `cdl-*` yönetim bileşenlerini ve Codela yönetim stillerini kullanır.
4. **Güvenlik yetkiyle sağlanır, menüyü gizlemek yalnız sadeliktir.** Mağaza sahibinin yapamaması gereken işlerin yetkisi rolde yoktur. Menüden gizlenen ama yetkisi olan bir ekrana adresle gitmek güvenlik açığı sayılmaz.
5. **Mağazalar ayrı WordPress kurulumlarıdır.** Bir satıcının başka mağazayı görmemesi kurulumların ayrı olmasıyla sağlanır; çoklu site desteklenmez.

## Rol: Mağaza sahibi

Toolkit, `codela_store_owner` adlı **Mağaza sahibi** rolünü tanımlar. Yetkiler WooCommerce'in `shop_manager` rolünden alınır ve aşağıdakiler **çıkarılır**:

| Çıkarılan yetki | Neden |
|---|---|
| `unfiltered_html` | Sayfaya yazılan betik, sayfayı açan yöneticinin oturumunda çalışıp yönetici hesabı açabilir. Mağaza sahibinin içeriği WordPress'in HTML süzgecinden geçer. |
| `edit_users` | WooCommerce'in "yalnız müşteriyi düzenleyebilir" koruması yalnız `shop_manager` rol adına bağlıdır; özel rolde başka personelin e-postasını değiştirip hesabını ele geçirme yolu açılır. `list_users` kalır. |
| `edit_theme_options` | Site düzenleyici ve şablonlar temanın standart tasarımını bozabilir. Logo ve vurgu rengi Vitrin'den dar bir yolla değişir. |
| `import`, `export` | WordPress araçlarıyla toplu içe ve dışa aktarma v0 kapsamında değil. |

Rol şunları asla içermez: `manage_options`, eklenti ve tema kurma, etkinleştirme, güncelleme, silme, düzenleme yetkileri, `edit_files`, `update_core`, `create_users`, `promote_users`, `delete_users`.

Ek olarak rol `codela_manage_store` yetkisini taşır. Mağazam'ın Codela ekranları bu yetkiyi ister; `manage_options` sahibi yöneticiler de bu yetkiye sahip sayılır, yönetici rolüne kalıcı değişiklik yazılmaz. Rol Toolkit etkinleşirken ve sürüm değiştiğinde güncellenir, Toolkit kaldırılırken silinir. Yönetici rolüne hiçbir kısıt uygulanmaz: yönetici tüm menüleri ve Codela'yı görmeye devam eder, Mağazam'ı da açabilir.

## Menü ve ekranlar

Mağaza sahibinin sol menüsü yalnız şunlardan oluşur. Profil ve çıkış üst çubuktaki hesap menüsündedir.

| Menü | Ekran | Kaynak | P1-5b |
|---|---|---|---|
| Mağazam | Ana ekran: kurulum adımları, bugünün öncelikleri, kısa özet | Codela | Evet |
| Siparişler | Sipariş listesi ve ayrıntısı, Codela sipariş paneliyle | WooCommerce (HPOS açıksa `wc-orders`, değilse `shop_order` listesi) | Evet |
| Ürünler › Tüm ürünler | Ürün listesi, gelişmiş düzenleme | WooCommerce | Evet |
| Ürünler › Hızlı ürün ekle | Basit ürün formu | Codela | Evet |
| Ürünler › Kategoriler | Ürün kategorileri | WooCommerce | Evet |
| Ürünler › Kuponlar | Kuponlar | WooCommerce | Evet |
| Vitrin | Logo, vurgu rengi, sayfa içerikleri, mağazayı görüntüle | Codela | Evet |
| Ayarlar | İşletme bilgileri, ödeme, kargo, mağaza görünürlüğü | Codela, ödeme ve kargo için WooCommerce ayarlarına bağlantı | Evet |

Mağaza sahibi için ayrıca:

- Girişten sonra (Storefront'un Hesabım giriş formu dahil) ve WordPress Başlangıç ekranına gidildiğinde Mağazam açılır. WooCommerce'in Ana sayfa ve Analiz ekranları (React tabanlı, ağır) Mağazam'a yönlendirilir.
- WooCommerce ayarlarında yalnız Genel, Ürünler, Kargo, Ödemeler, Hesaplar ve gizlilik, E-postalar sekmeleri görünür. Gelişmiş (REST API anahtarları, webhook'lar, HPOS gibi özellik anahtarları) ve Entegrasyon sekmeleri gizlenir ve adresle açılmaz.
- Mağazam'ın kendi ekranlarında başka eklentilerin yönetim bildirimleri gösterilmez; Codela'nın kendi işlem sonuçları gösterilir.
- Üst çubukta mağaza adı (mağazayı görüntüle), Mağazam ve hesap menüsü kalır; WordPress logosu, güncellemeler, yorumlar, "yeni" menüsü ve özelleştirici kaldırılır.
- `/magazam/` adresi, aynı adda bir sayfa yoksa Mağazam'a yönlendirir (giriş yoksa önce giriş ekranı).

### Mağazam (ana ekran)

Üç bölüm, bu sırayla:

**1. Kurulum adımları.** Mağaza yayına alınana kadar görünür. Her adımın durumu gerçek veriden hesaplanır; ayrı bir ilerleme kaydı tutulmaz. Tamamlanan adım tekrar sorulmaz.

| Adım | Tamam sayılır | Eylem |
|---|---|---|
| İşletme bilgileri | Mağaza adresi, il ve e-posta dolu | Ayarlar › İşletme bilgileri |
| İlk ürün | Şablon işareti (`_codela_demo_key`) taşımayan en az bir yayımlanmış ürün var | Hızlı ürün ekle |
| Örnek ürünler | Şablon ürünü kalmadı | "Örnek ürünleri kaldır" |
| Ödeme | En az bir ödeme yöntemi etkin | WooCommerce › Ödemeler |
| Kargo | Türkiye'yi kapsayan bir kargo bölgesinde en az bir yöntem var | WooCommerce › Kargo |
| Yayına al | Mağaza "yakında" modunda değil | "Mağazayı yayına al" |

"Örnek ürünleri kaldır" yalnız şablonun oluşturduğu ve sonradan değiştirilmemiş ürünleri çöpe taşır (C06 ilkesi). Değişmemiş sayılması için adı, kısa açıklaması ve (basit üründe) fiyatı şablonun yazdığıyla aynı olmalıdır; satış ve stok hareketi değişiklik sayılmaz. Mağaza sahibinin düzenlediği şablon ürünleri korunur ve listede ayrıca gösterilir. Kalıcı silme yapılmaz.

"Mağazayı yayına al" ödeme veya ilk ürün adımı eksikse uyarı gösterir ama engellemez. Geri almak için aynı yerde "Yakında moduna al" bulunur.

**2. Bugün.** En fazla üç öncelik (R01). Aynı kural ikinci kez gösterilmez; durum çözülünce kart kendiliğinden kalkar. Sıra sabittir:

1. Hazırlanmayı bekleyen siparişler (WooCommerce "işleniyor") → filtreli sipariş listesi
2. Ödemesi beklenen siparişler ("beklemede", ör. havale) → filtreli sipariş listesi
3. Stoğu tükenen, sonra stoğu azalan ürünler → filtreli ürün listesi

Eksik kurulum adımları aynı ekrandaki kendi kartında durduğu için burada tekrar edilmez.

Codela Brain'in görevleri v0'da buraya bağlanmaz; ajanlarla öncelik üretimi P3-6'dadır.

**3. Özet.** Son 7 günün sipariş sayısı ve toplam tutarı, son 5 sipariş (her biri WooCommerce sipariş ekranına gider). Sayılar beş dakika önbelleklenir ve sipariş durumu değişince yenilenir. Tutar hesabı WooCommerce kaydından yapılır, panel kendi tutarını saklamaz.

### Hızlı ürün ekle

Basit ürün için tek form: ad, fiyat, indirimli fiyat, stok adedi (boşsa stok takibi yok), kategori, görseller (WordPress ortam penceresi) ve kısa açıklama. Kaydetme WooCommerce'in ürün nesneleriyle standart bir basit ürün oluşturur; fiyat TL olarak WooCommerce'te saklanır. Kaydettikten sonra "Ürünü görüntüle" ve "Gelişmiş düzenle" bağlantıları çıkar. Varyasyonlu ürün, dijital ürün ve diğer türler WooCommerce'in ürün ekranında yapılır.

### Vitrin

- **Logo:** WordPress'in `custom_logo` tema ayarı. Yalnız resim türündeki ortam dosyası kabul edilir.
- **Vurgu rengi:** mevcut Mağaza görünümü ayarı (`StoreAppearance`, `accent_color`). Yalnız bu alan değişir; diğer görünüm ayarlarına dokunulmaz.
- **Sayfalar:** Ana sayfa, Hakkımızda, İletişim. Şablonun kayıtlı sayfa kimliklerinden bulunur ve WordPress sayfa ekranında Codela sayfa bölümleri paneliyle açılır. İçerik düzenleme deneyiminin son hali henüz kararlaştırılmadı (Storefront kalıcı kararı); bu ekran yalnız mevcut yolu kolay bulunur yapar.
- **Mağazayı görüntüle** bağlantısı.

Yeni bir görünüm ayarı oluşturulmaz; Vitrin mevcut iki değeri yazar. Kayıt ayrı bir yönetim işlemidir: `codela_manage_store` yetkisi ve nonce ister, yalnız bu iki değeri değiştirir. Temanın tek sayfalık Codela ayar paneli yöneticide kalır.

### Ayarlar

- **İşletme bilgileri:** mağaza adı (site başlığı), adres, ilçe veya semt, posta kodu, il (Türkiye illeri), mağaza e-postası (WooCommerce gönderen adresi). Değerler WordPress ve WooCommerce'in kendi seçeneklerine yazılır.
- **Ödeme yöntemleri:** etkin yöntemlerin listesi ve WooCommerce Ödemeler sekmesine bağlantı. Resmî POS modülü P1-4 ile gelir.
- **Kargo:** Türkiye bölgesindeki yöntemlerin özeti ve WooCommerce Kargo sekmesine bağlantı.
- **Mağaza görünürlüğü:** Yayında veya Yakında (WooCommerce'in kendi seçeneği). Kurulu WooCommerce sürümünde bu özellik yoksa ayar ve ilgili kurulum adımı gösterilmez.

## Rol ve yetki tablosu

| İş | Yönetici (Codela) | Mağaza sahibi |
|---|---|---|
| Mağazam ekranlarını görmek | Evet | Evet |
| Siparişleri görmek, durumunu değiştirmek, not eklemek | Evet | Evet |
| İade ve iptal (WooCommerce sipariş ekranı) | Evet | Evet |
| Ürün, kategori ve kupon eklemek, düzenlemek, silmek | Evet | Evet |
| Ana sayfa, Hakkımızda, İletişim içeriğini düzenlemek | Evet | Evet (HTML süzgeçli) |
| Logo ve vurgu rengi | Evet | Evet (yalnız Vitrin'den) |
| İşletme bilgileri, ödeme ve kargo ayarları | Evet | Evet |
| Mağazayı yayına almak veya yakında moduna geçirmek | Evet | Evet |
| Müşteri hesaplarını listelemek | Evet | Evet |
| Kullanıcı eklemek, düzenlemek, rol vermek | Evet | Hayır |
| WooCommerce Gelişmiş ve Entegrasyon ayarları (API anahtarı, webhook, HPOS) | Evet | Hayır |
| Eklenti ve tema kurmak, güncellemek, etkinleştirmek | Evet | Hayır |
| Site düzenleyici, şablonlar, menüler, özelleştirici | Evet | Hayır |
| WordPress genel ayarları, kalıcı bağlantılar, araçlar | Evet | Hayır |
| Codela Brain, modüller ve teknik ayarlar, Storefront ayar paneli | Evet | Hayır |
| Filtresiz HTML ve betik | Evet | Hayır |
| İçe ve dışa aktarma araçları | Evet | Hayır |

Çalışan, depo ve destek rolleri ile süreli destek erişimi (eski F05) v0'da yoktur; ilk müşteriyle ihtiyaç doğarsa P2'de ayrı görev olur.

## P1-5b kabul ayrıntısı

Görev listesindeki kabul ölçütleri şu denetimlerle gösterilir:

- **PHP testi:** rolün yetkileri beklenen listeyle birebir aynı; çıkarılan yetkiler yok; yönetici rolü değişmedi; Toolkit kaldırılınca rol siliniyor.
- **Gerçek WordPress testi** (kurulum tarifinin CI'ı üzerine): tarifle kurulan mağazada WP-CLI ile Mağaza sahibi hesabı açılır (örnek alan adıyla, gerçek kişi verisi olmadan). Tarayıcıyla:
  - Giriş Mağazam'ı açar; sol menüde yalnız beş başlık var.
  - Eklentiler, temalar, site düzenleyici, WordPress ayarları, Codela ve WooCommerce Gelişmiş sekmesi reddedilir.
  - Hızlı ürün ekle ile oluşturulan ürün WooCommerce ürün listesinde ve mağazada TL fiyatla görünür.
  - WP-CLI ile oluşturulan deneme siparişi Siparişler'de görünür, ayrıntısı Codela sipariş paneliyle açılır.
  - Sayfaya yazılan `<script>` kaydedilen içerikte bulunmaz.
  - "Örnek ürünleri kaldır" yalnız değiştirilmemiş şablon ürünlerini çöpe taşır.
  - Yönetici girişi tüm menüleri ve Codela'yı görmeye devam eder.
  - 390 ve 1280 piksel ekran görüntüleri: Mağazam, Hızlı ürün ekle, Vitrin.
- **codela.dev:** Muhammet veya yönetici WordPress Kullanıcılar ekranından "Mağaza sahibi" rolüyle bir deneme hesabı açarak paneli görebilir. Hesap bilgileri depoya yazılmaz.

## Kapsam dışı (v0)

- Çalışan, depo ve destek rolleri; süreli destek erişimi; mağaza sahibinin ekip eklemesi.
- Sipariş ve ürün listelerinin Codela'ya özel yeniden yazımı (WooCommerce ekranları kullanılır).
- Raporlar ve analiz ekranı; WooCommerce Analiz gizlidir.
- Toplu ürün içe ve dışa aktarma.
- Menü düzenleme, site düzenleyici ve şablon değişikliği (standart tasarımı tema yönetir).
- Ayarlarda "önce etkisini gör, sonra uygula ve geri al" deneyimi (eski F04).
- Kargo firması, KDV ve fatura sihirbazları; e-fatura (P3).
- Alan adı ve yayın ayarları (P3).
- Panelden yeni mağaza açma (P3, API ile site açma).
- Codela Brain'in mağaza sahibine açılması; öncelik üretiminde ajanlar (P3-6).
- Çoklu site, mobil uygulama, panelde Türkçe dışında dil (kaynak metinler İngilizce, Türkçe çevirisiyle).

## Sonraya bırakılanlar

- **Mağaza sahibi hesabının açılması:** v0'da yönetici WordPress Kullanıcılar ekranından açar. P1-6 iç provasından önce kurulum tarifine e-posta adresiyle hesap açan ve WordPress'in parola belirleme e-postasını gönderen bir seçenek eklenmesi önerilir; adres yalnız çalıştırma sırasında verilir, depoya veya günlüğe yazılmaz.
- **Menü düzenleme:** v0'da şablonun menüsü kullanılır. İlk müşteriler isterse Vitrin'e yalnız menü öğelerini düzenleyen dar bir ekran eklenir.

## Eski 2.1 kartlarıyla ilişki

| Eski kart | Bu nottaki karşılığı |
|---|---|
| F01 (ilk ekran, önce ürün mü önce şablon mu) | Kurulum tarifi şablonu kurar; Mağazam "ilk ürün" adımıyla başlar. Beş kişilik gözlem P2'de gerçek satıcıyla yapılır. |
| F02 (tek sihirbazın durumları) | Kurulum adımları gerçek veriden hesaplanır; yarım kalan mağaza aynı listeye döner. |
| F03 (sabit menü, değişen öncelik) | Beş başlıklı sabit menü ve en fazla üç öncelik. |
| F04 (sekiz ayar, önce etki) | Kapsam dışı; Ayarlar v0'da dört grup. |
| F05 (yetkileri ayır) | Mağaza sahibi rolü; diğer roller P2. |
| F06 (erişilebilirlik) | Codela yönetim bileşenleri; 390 ve 1280 piksel denetimi P1-5b'de. |
| R01 (öncelik örneği) | "Bugün" bölümünün üç kart ve tekrar etmeme kuralı. |
| B06, C05, C06 (kurulum onayı, devam, geri alma) | Kurulum tarifinde (P1-2) karşılanan ilkeler; C06 "yalnız Codela'nın değiştirilmemiş kaydı" ilkesi örnek ürün kaldırmada kullanılır. |
