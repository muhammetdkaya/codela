# Mağaza uygulaması (P1-9, P1-10)

Güncelleme: 29 Aralık 2026. Mağaza sahibinin siparişlerini ve ürünlerini WordPress yönetimine girmeden, sitenin kendi adresinde (`/panel/`) yönettiği ekranlar. Bu not [Mağazam paneli tasarım notunun](magazam-paneli.md) "ayrı bir ön yüz uygulaması kurulmaz" ve "listeler yeniden yazılmaz" kararlarının yerini alır (Muhammet, 18–20 ve 27 Aralık 2026). Rol, yetki ve wp-admin ekranlarıyla ilgili bölümleri geçerlidir.

> Sol menünün ve Ayarlar'ın onaylı yeni düzeni [ayarlar-ve-menu.md](ayarlar-ve-menu.md) dosyasındadır (P1-86 – P1-93). O görevler bitene kadar aşağıdaki bölümler bugünkü ekranı anlatır.

## Kararlar

### Girişten sonra (P1-96)

Muhammet'in 30 Aralık 2026 kararı: girişten sonra kimse WordPress yönetimine gönderilmez.

| Kim | Panel açık | Panel kapalı |
|---|---|---|
| Yönetici | Panel; codela.dev'de Nokta | Hesabım; codela.dev'de Nokta |
| WooCommerce mağaza yöneticisi (`shop_manager`) | Panel, ekipteki "Mağaza yöneticisi" yetkisiyle | Hesabım |
| Mağaza sahibi | Panel | wp-admin'deki Mağazam |
| Ekip | Panelde görevinin sayfası | Hesabım |
| Müşteri, abone, editör, yazar | Hesabım | Hesabım |

- "Panele girebilsin" izni kapalı kişi Hesabım'da başlar. Ödeme sayfasından giren herkes ödemeye döner. Temanın parmak iziyle girişi de aynı kuralı kullanır.
- Cihaz doğrulamasıyla giriş yöneticide de 14 gün saklanır; şifreyle girişte "Beni hatırla" işaretli gelir (P1-98). İşareti kaldıran, tarayıcı kapanınca çıkar.
- `wp-login.php` üzerinden bilerek wp-admin'e giren yönetici yönlendirilmez.
- codela.dev, adresinden değil, Nokta eklentisinin açık olmasından tanınır. Kural `codela-merkez/class-plugin.php` içindedir; müşteri mağazalarında bu eklenti yoktur.
- Kod `includes/store-panel.php` ve `includes/store-app-team.php`, kabul `tools/test-store-panel-wordpress.php roles` ve `tools/test-store-app-team-wordpress.php`.

### Hizmet veren site (P1-99)

- Tür `codela_settings['store_app_kind']` içindedir: `service` ya da boş/`shop`. Ayarı olmayan site mağazadır. Yalnız yönetici değiştirir: Teknik ayarlar › "Site ne yapıyor" ile ya da site Codela hesabına eklenirken onay sayfasında (P1-100, [merkez.md](merkez.md)).
- Alt menü Panel, Talepler, Sayfalar; yan menüde Ayarlar vardır. Ayarlar'da Görünüm, Sitem ve telefona bildirim kalır. Brain, sipariş, ürün, müşteri, kampanya, rapor, ödeme ve kargo görünmez.
- Kapılar sunucuda da kapanır: `StoreApp::has()`. Yeni bir panel yolu hizmet sitesinde kendiliğinden kapalıdır; açılacaksa `StoreApp::SERVICE` listesine eklenir. Hiçbir kayıt silinmez.
- Talepler ikinci bir kayıt açmaz; site formunun yazdığı `cdl_client_request` kaydını okur, yalnız durumunu (Yeni, Görüşülüyor, Bitti) değiştirir. Kilit ekranındaki bildirimde isteyenin adı yazmaz.
- Panel WooCommerce ile açılır; hizmet sitesinde de kurulu kalır. Müşteri sitesinde kaydı yazan bir teklif formu henüz yalnız ajans şablonunda (codela.dev) vardır.

### Geçişler (P1-97)

- Panel ve Nokta aynı kodu kullanır (`machine.js`, `app.css`). Yalnız telefon genişliğinde kayma vardır; bilgisayarda sayfa hemen değişir.
- Hareket sürerken ekran yeniden çizilmez. Sunucudan gelen yeni cevap hareket bitince ekrana geçer. Yeni bir geçiş eklenirse `motion` sözüne bağlanır.
- Menüden seçilen sayfa menünün arkasında hazırlanır, sonra tek hareketle yerine gelir. Yalnız yer ve saydamlık hareket eder; köşe, gölge ve parlaklık canlandırılmaz.
- Menü parmağı izler: ana sayfalarda sağa kaydırmak açar, sola kaydırmak kapatır. Ekranın ilk 24 pikseli telefonun geri hareketine kalır. Grafik, alt menü, yazı alanı ve yana kayan listeler kendi hareketini korur.
- Telefonun kendi geri kaydırmasından sonra panel ikinci kez kaymaz.
- Kontrol: `python3 tools/yerel/test-gecis.py`.

### Ayarlar v7.1 (P1-95)

- P1-86'daki sıralamanın yerini iki grup aldı. Profil üstte. Mağazam içinde durum, mağaza ve iletişim, satıcı, ekip ve izin varsa teknik ayarlar var. Ödeme adımları Ödeme yöntemleri altında. Özellikler kendi sayfasında.
- Mağaza ve iletişim tek form. Özel ve yayımlanan e-posta ile adres ayrı tutulur. Yalnız değişen kayıtlar ilgili uçlara gider. İkinci işlem başarısız olursa ilk kaydın sonucu belirtilir.
- Otomasyonlar, gönderim yollarını ve olay gruplarını açılır gösterir. Akış içindeki zamanlama, şablon ve kanvas adımları mevcut kayıtları kullanır. Ayrı bir gönderici yok.
- Tarayıcı kontrolü için yerel mağazada `python tools/yerel/test-v71.py` çalıştırılır.

### WordPress’te tek kapı (P1-93)

- Yedek ekran yönetici için Eklentiler listesindeki Yedek ekran bağlantısında ve /wp-admin/admin.php?page=codela-yedek adresinde. Kayıtlı sayfalar, eski bağlantılar ve kapalı kurulum varsayılanı korunur. Nokta ayrı eklentidir.

### Panelde olmayan ayarlar (P1-92)

- Alanlar kendi WordPress doğrulamasını kullanır. Teknik alanlar normal özellik kaydından ayrı tutulur. Yeni ayarların panel karşılığı tools/test-store-app-inventory-wordpress.php ile denetlenir.
- İletiler mevcut göndericide kalır. Bankalar ve ürün yerleşimi eski kayıtları korur. İzin bağlantısı anahtarı geri okunmaz.

### Teknik ayarlar ve yetki (P1-91)

- Panele erişim her REST isteğinde denetlenir. Yönetici açmadıkça teknik sayfalar kapalıdır. Yetki verilenler okuyabilir. Yazma, yetki verme, kimlik kurulumu ve sıfırlama yöneticiye aittir. Kimlik kurulumu mevcut tek kullanımlık yedek doğrulamasını kullanır. Etkin anahtar dışarı çıkarılmaz.
- Hatalar görünümünü temizlemek günlükleri silmez. Siteyi başa döndürme yalnız atamaları geri alır ve mevcut imzalı plan ve SIFIRLA onayından geçer.

### Şablon seçimi (P1-90)

- Nokta ve mağaza `data/presets` dosyalarını paylaşır. Mevcut kurulum kimlikleri, geçiş kilidi ve geri alınabilir sayfa ataması kullanılır. Ürün getirme açıkça seçilir. Kayıtlı site deneyimi korunur. Ajans seçimi sadece codela.dev yöneticisine açıktır.
- Sitedeki başka bir eklenti de şablon getirebilir (`includes/site-templates.php`, `codela_site_templates` süzgeci, P1-103). Böyle bir şablon ana sayfayı kendisi çizer, sayfa ve menü değiştirmez, yalnız site yöneticisine görünür. Giriş yapanı başka sayfaya geçirebildiği için paneldeki “Sitemi gör” yöneticide şablonun önizlemesini açar (`codela_site_look()`). Bugün bunu yalnız Codela Nokta kullanır; o kurulu değilse listede bir fark yoktur.

### Teklif isteyenler ve Gönderilenler (P1-89)

- `StoreAppOutbox` iki listeyi mevcut teklif ve bildirim kayıtlarından getirir. Destek ve kargo görevlisine bu kayıtların tamamını açmaz. Teklif e-postası mevcut dosyaya bağlantı içerir. Fiyat ve ret kararı yeni durumuna bağlıdır.
- Önceki maskeli kayıtlar korunur. Taşıyıcıya ulaşıp başarısız olan yeni gönderimlerin alıcı bilgisi bir gün şifreli tutulur. Yalnız çözümlenmemiş son başarısızlık yeniden denenebilir. Sunucu asıl kanalı, siparişi ve izin denetimini kullanır. Sağlayıcı yanıtı panele aynen çıkmaz.

### Otomasyonlar (P1-88)

- `includes/store-app-automations.php` mevcut `codela_canvas_state` kaydını ve gönderim sahibinin kendi ayarlarını kullanır. İkinci bir gönderim mekanizması yok. Yeni mesaj yazılmadan ve kanal seçilmeden gitmez. Özel gönderimlerin yeniden başlaması ihtimali varsa kapalı kanvas kendiliğinden açılmaz.
- `store-app/assets/automations.js` olayları ve adımları gösterir. Dallı akışlarda değişiklik kabul edilmez. P1-82 düzenleyicisi korunur, eski liste adresi otomasyonlara gider. Hedef seçimi bulunmayan durum ve dış servis adımları kapalı kaydedilir.
- `tools/test-store-app-automation-wordpress.php` taslağı, kanal değişimini, tek gönderimi ve aynı kayıt üzerindeki iki yönlü değişikliği sınar.

### Sol menü (P1-87)

- `includes/store-app.php` ve `store-app/shell.php` ilk sipariş öncesinde Siparişler'i solda gösterir. Vitrin'e Ayarlar'dan ulaşılır. Kampanyalar, Raporlar ve Müşteriler baştan görünür.
- `includes/store-app-api.php` içindeki `counts` kayıtları göreve ve açık özelliklere göre sayar. Havale, inceleme ve gecikme listeleri aynı kimlikleri sayfalara böler. Gecikme taraması mesaj göndermez. Menüdeki sepet sayısı yalnız hâlâ açık olanları kapsar.
- `store-app/assets/app.js` boş işleri gizler. Teklif ve gönderim kayıtları P1-89'da bağlanır. Kabul senaryoları `tools/test-store-app-{asks,carts,team}-wordpress.php` ve `tools/test-store-app-wordpress.php` içindedir.

### Ayarlar ve özellikler (P1-86)

- `store-app/assets/topics.js` mağaza kutusunu, eksikleri, genel ayarları ve altı başlığı çizer. Eski adresler aynı özelliğe yönlenir. Kayıtlar mevcut ödeme, kargo, bağlantı ve özellik sayfalarına aittir. `StoreAppSettings::missing()` yalnız eksik kodlarını verir.
- `StoreAppModules::feature()` kapalı özelliğin alanlarını döndürmez. Panel bir özelliği açarken grubunu da açar. Grup kapatma WordPress'te kalır. Etkinleştirme, grubun daha önce seçilmiş alt özelliklerini de tekrar etkinleştirebilir. Bağlı ödeme özelliklerini bu yolla yardımcı açamaz.
- `tools/test-store-app-topics-wordpress.php` başlıkları kurulu özelliklerle karşılaştırır. Şablon seçimi, otomasyon düzenleme, teknik sayfalar ve kalan alanlar için P1-88, 90, 91 ve 92 geçerlidir.

- **Klasik kasada fatura unvanı (P1-80).** Kimlik kaydı başarılı olursa boş WooCommerce fatura unvanı şirket adıyla tamamlanır. Kayıtlı unvan değiştirilmez. Kod `modules/checkout/checkout-pro/class-module.php`, kabul testi `tools/test-checkout-delivery-wordpress.php`.

- **Satıcı bilgilerine eski bağlantı (P1-79).** İlgili modül kapalıyken satıcı formu menüde görünmez. Eski bağlantıyla gelen kişi Ayarlar'a dönebilir. Kod `store-app/assets/settings.js`. Yerel kabul `python3 tools/yerel/test-satici.py kapali` ve modül açıldıktan sonra `python3 tools/yerel/test-satici.py acik`.

1. **Tasarımın ölçüsü 2.1 panel prototipidir (0.1.73).** Header ve alt menü Storefront temasınınkidir: aynı cam yüzey, ölçü, hareket ve sınıf adları. Temadaki bir görünüm değişikliği `store-app/assets/shell.css` ve `dock.js` dosyalarına da işlenir.
2. **Kapalı gelir.** Codela › Genel › "Mağaza uygulaması (Önizleme)" ile açılır. Kapalıyken adres, veri kapıları ve yönlendirme yoktur; wp-admin'deki Mağazam aynen çalışır. Müşteri mağazalarında kendiliğinden açılmaz.
3. **İkinci bir kayıt tutulmaz.** Ürün, sipariş, stok ve fiyat WooCommerce'indir. Her değişiklik WooCommerce nesneleriyle ya da işin sahibi modülle (kargo takibi) yapılır; e-posta, stok ve kancalar wp-admin'deki gibi çalışır. Fiyat okuma wp-admin formuyla aynıdır (`StorePanel::parse_price`).
4. **Temadan bağımsızdır.** Sayfa `wp_head()` çağırmaz; tema ve diğer eklentiler panele karışmaz.
5. **Sipariş yalnız sıradaki adıma geçer.** Adımı sunucu hesaplar (`next_step`). İstek, ekranda görülen durumu da gönderir; sipariş o sırada değiştiyse işlem yapılmaz, güncel hali açılır.
6. **Ödenmiş sipariş iptal edilmez, iade edilir.** Kapıda ödemeli sipariş teslim alınmadıysa kargodayken de iptal edilir; ürünler stoğa döner.
7. **Her bilginin tek yeri vardır.** Mağaza bilgileri WooCommerce ayarlarıdır; iletişim bilgisi Ayarlar'dan bir kez yazılır, iletişim sayfasındaki bölüm de aynı kayıttan güncellenir. wp-admin'deki Mağazam formları ve uygulama aynı kaydetme işlevlerini kullanır (`StorePanel::save_*`).
8. **Vitrin, sayfanın kendi bölümlerini düzenler.** P1-94 ile `store-app/assets/storefront.js` içindeki liste Logo ile başlar. Mağaza kapağı Ayarlar’da kalır. Ana görsel, Vitrin › Ana sayfa içinden düzenlenir. Yeni bir düzen kaydı açılmaz; `_codela_page_layout` (veya sayfa yazısındaki düzen) aynı şema denetiminden geçer. Sayfanın geri kalanına dokunulmaz ve WordPress geçmişi tutulur.
9. **Yazılar Türkçedir.** Uygulamanın dili JavaScript dosyalarındadır; sunucu yalnız kısa hata kodu döner.

### Ortak bilgiler (P1-7)

- Bildirim telefonu WhatsApp bildirim ayarlarında tutulur. SMS aynı değeri okur. Müşterinin gördüğü WhatsApp numarası mağazanın iletişim bilgilerindedir ve WhatsApp düğmesi bu alanı kullanır. Aralarında veri taşınmaz.
- Teklifin satıcı adı, adresi ve vergi numarası satıcı bilgilerinden gelir. Teklif ekranında bu alanları değiştiren yönetici de sözleşme modülünün kayıt yolunu kullanır. Geçmiş sözleşmeler korunur.
- İlk açılışta uyumlu eski alanlar bir kez taşınır. Farklı değerler yönetici seçim yapana kadar kendi yerlerinde çalışır. Yönetici WordPress başlangıç ekranında veya Codela içinde birini seçer. Serbest yazılmış vergi açıklamasından numara tahmin edilmez.
- Kod `includes/shared-fields.php`, kabul `tools/test-store-app-tune-wordpress.php`. Taşıma işareti yalnız çözülecek alanların adını tutar.

### Ürün türü ve Google görünümü (P1-64)

- **Türler WooCommerce'in kendi türleridir.** Hizmet `virtual`, dosya `virtual` + `downloadable` üründür. Ayrı bir kayıt tutulmaz; WordPress'te değişen panelde de değişir. Seçenekli üründe tür her seçeneğe yazılır, sonradan eklenen seçenek ürünün türünü alır.
- **Dosyasız dosya satılmaz.** Ürün, ilk dosya yüklenince dosya olur. Satıştaki ürünün son dosyası kaldırılamaz. Bedenli ürün dosya olamaz.
- **Dosyalar kapalı klasörde durur:** `woocommerce_uploads/codela/`. Adına tahmin edilemeyen bir ek konur, müşteri dosyayı eksiz adıyla indirir. Kabul edilen türler `StoreAppGoods::TYPES` listesidir; betik, HTML ve SVG yoktur. Kaldırılan dosya üründen çıkar, diskte kalır: önce alan yine indirebilir.
- **Ödeme sayfası kısalır.** Sepette kargoyla giden bir şey yoksa mahalle, daire ve posta kodu sorulmaz, sokak isteğe bağlı "Fatura adresi" olur, kapıda ödeme çıkmaz. Fatura ve kart firmaları için il ve ilçe kalır. Temanın ödeme adımları da buna göre azalır.
- **Kargo gösterilmez.** Böyle siparişte müşteri kargo adımlarını görmez, panelde sıradaki iş "Tamamla" olur. Yalnız dosya olan sipariş ödenince kendiliğinden tamamlanır.
- **Google görünümü** Codela SEO'nun alanlarına yazar (`_codela_seo_title`, `_codela_seo_description`). Boş bırakılan yerde ürünün kendi yazısı görünür. Sitede başka bir SEO eklentisi varsa satır panelde çıkmaz.

### Şüpheli sipariş ve cevap önerisi (P1-65)

- **İncelemedeki siparişin tek adımı karardır.** Sipariş koruması siparişi `review` ya da `blocked` diye işaretlediyse `next_step()` "review" döner; kargo, parça ve etiket kapıları kendiliğinden kapanır. "Sorun yok" denince sipariş kaldığı yerden sürer. Modül kapalıysa eski işaretler siparişi tutmaz.
- **Nedenler kod olarak gelir** (`Fraud\Module::reasons()`), cümlesi panelde kurulur. Yanına iki bilgi eklenir: bu e-postayla ilk siparişi mi, fatura ve teslimat ili farklı mı.
- **Açık adresi olmayan siparişte "aynı adres" kuralı çalışmaz.** Hizmet ve dosyada adres sorulmaz; aynı adlı iki müşteri aynı adres sayılmamalı.
- **Cevap önerisi siparişin durumundan yazılır** (`people.js`, `idea()`). Yalnız siparişte cevabı olan sorularda çıkar: kargo, zaman, hasarlı ürün, teşekkür. Genel bir kibarlık cümlesi önerilmez. Satıcı gönderir ya da düzeltir; kendiliğinden giden mesaj yoktur.
- **İade isteğinde kart kararı sorar:** Onayla, Reddet. Karttaki seçenekler "…" menüsünde yinelenmez.

### Dönüşüm hunisi, kârlılık ve Excel (P1-66)

- **Kapalı modülün sayfası kendini anlatır.** Raporlar'daki satır "Başlat" yazar; sayfası bir cümle ve bir düğmedir. Düğme modülü ve gerekirse grubunu açar. Grupta satıcının uyuttuğu başka modül varsa grup kendiliğinden açılmaz.
- **Sayaç kişiyi değil günü tutar.** Ziyaretçinin cihazına bir şey yazılmaz. Gün içinde kişi, o günün gizli anahtarıyla yapılmış bir özettir (`codela_visit_steps.who`). Gün bitince anahtar değişir, özetler sayılıp silinir; geriye günde beş sayı kalır. Botlar, mağaza ekibi ve "beni izleme" diyen tarayıcılar sayılmaz.
- **Kim nerede sayılır:** girme ve ürüne bakma tarayıcıdan bildirilir (`count.js`, önbellekli sayfada da çalışır), sepet, ödeme ve sipariş sunucuda sayılır.
- **Huni öğüdü** yüz ziyaretten önce çıkmaz; tek ve en zayıf adım için söylenir.
- **Kârlılık** satışın iadeler düşülmüş toplamından ürün maliyetini, kargoyu, kart ve pazaryeri kesintisini ve reklamı düşer. Maliyet WooCommerce'in kendi maliyet alanındadır (`_cogs_total_value`), bugünkü maliyetle hesaplanır. Vergi, kira ve maaş dahil değildir; sayfa bunu yazar.
- **Kargo (P1-81).** Yeni giden Geliver barkodunda aynı gönderi ve kabul edilen teklif eşleşirse tutar kuruşla siparişte saklanır. Sıfır da bir tutardır. Deneme, iptal, özel taşıyıcı anlaşması ve doğrulanamayan teklif bu alana yazılmaz. İade talebinin barkodu çıkış ücretini değiştirmez. Eldeki eski kayıtlar ve ücretin bilinmediği kargolu siparişlerde satıcı ortalaması kullanılır. Rapor kullanılan gönderi sayılarını gösterir. Ücret barkod anındaki bedeldir. Sonraki desi farkı ve iade kargosu ayrıca hesaplanmaz. Pazaryeri tutarı tahminidir.
- **Maliyeti yalnız satıcı görür.** Ürünler görevindeki yardımcıya gönderilmez.
- **Excel dosyası telefonda yazılır** (`xlsx.js`); sunucu yalnız satırları verir. Yazı hiçbir zaman formül olmaz. Telefonda paylaşım penceresi açılır, bilgisayarda iner.

### Sepet kuralları (P1-67)

- **İndirimi WooCommerce hesaplar.** Kural hak edildiği sürece sepette yalnız bellekte duran bir kupon bulunur (`woocommerce_get_shop_coupon_data`). Vergi, sipariş satırı, fatura ve iade her kuponda nasılsa öyledir. Kuponlar WooCommerce'te kapalı olsa da kural çalışır.
- **Adet kampanyası yüzdeye çevrilir.** "3 al 2 öde"de bedava olan en ucuz ürünlerin tutarı, kuralın kapsadığı ürünlere oranla dağıtılır. Sipariş kuralı değil bu oranı saklar; kural silinince eski siparişin tutarı değişmez.
- **Kurallar üst üste binmez.** En çok kazandıran geçer. "Başka kuponla birleşmez" diyen kupon kullanılırsa kural uygulanmaz.
- **Kuralın adı yazılmaz, kurulur.** Ad siparişte kupon kodu olarak durduğundan iki kuralın adı aynı olamaz. Kullanım sayısı da bu addan sayılır.
- **İlk kural modülü açar.** Modül kapalıyken kurallar durur, sayfası "Kurallar şimdi kapalı" der.

### Sayfa, blog yazısı ve vitrin stili (P1-69, P1-70)

- **Düz metin, WordPress bloğu.** "# " başlık, "- " madde, boş satır yeni paragraftır. `StoreAppContents::blocks()` yazar, `text()` geri okur; ikisi birbirinin tersidir. Geri okunamayan bir şey varsa (kalın yazı, görsel, tablo, eski içerik) sayfa panelde düzenlenmeye açılmaz.
- **Mağazanın kendi sayfaları listede yoktur:** ana sayfa, mağaza, sepet, ödeme, hesabım, blog listesi ve bölümlü sayfalar. Onların yeri Vitrin'dir.
- **Menü** temanın ana menüsüdür (`primary`). Blog yazısında menüye konan, yazıların listelendiği sayfadır. Mağazanın ana menüsü yoksa anahtar çıkmaz.
- **Silinen** 30 gün WordPress çöp kutusunda durur.
- **Stil temanın, renk eklentinindir;** sayfa ikisini birlikte kaydeder (`storefront/look`). Stili bilmeyen eski temada yalnız renk görünür.

### Sepet kampanyası (P1-85)

- Mevcut kampanyanın ilk indirimi için bir uygun ürün eksikken sepetin kampanya satırında “1 ürün daha ekle” görünür. İki veya daha fazla eksikte, indirim kazanılmışsa, tek başına kullanılan kupon varsa ve yalnız tutara bağlı kurallarda gösterilmez. Tek seferde en fazla bir satır gösterilir. Ürün eklendiğinde satırın yerini kazanılan indirim alır.
- Sayı, indirim hesabındaki uygun ürünlerden gelir. Kategori, indirimli ürün ve süre koşulları ortaktır. Yeni bir ayar, istek veya tutar hesabı yok. Tema, WooCommerce sepet yanıtından gelen düz metni mevcut alanda gösterir.
- Eklenti: `modules/growth/basket-rules/class-rules.php:209`, blok sepet için aynı modülde `cart.js`. Tema: `assets/scripts/cart-controller.js:265`. Denemeler: `tools/test-store-app-rules-wordpress.php` ve temadaki `tests/cart-free-shipping.cjs`.

### Satış grafiğini okuma (P1-84)

- Küçük telefonlarda grafiğin taşma payı ekranın iç boşluğuyla eşleşir. 360 piksele kadar iki yanda 14 piksel kullanılır. Günlük sütunların yerleşimi korunur.
- Klavyeyle odaklanınca grafiğin içinde ince bir çerçeve görünür. Oklarla önceki değeri okuduktan sonra grafikten çıkıldığında ekrandaki toplam ve yardımcı teknolojilere sunulan değer birlikte geri gelir.
- Yerleri: `store-app/assets/app.css:364`, `store-app/assets/chart.js:72`. Yerel tarayıcı deneyi: `python3 tools/yerel/test-grafik.py`.

### Bağlı pazaryerinden ürünler (P1-83)

- Ürünler › Ürünlerini getir, TL kullanan mağazada bağlı Trendyol ve N11 hesaplarını gösterir. Bağlantıların kapalı olduğu deneme mağazası dışarıdan veri istemez. Hesap bilgileri tarayıcıya gelmez.
- Katalog en çok 20 sayfa ve 2.000 kayıt okunur. Önizleme ilk 20 ürünü gösterir. Hemen yayınla kapalı başlar. Onaydan sonra dosya aktarıcısının mevcut kopya kontrolü ve geri alma kuralları geçerlidir. Bu işlem stok eşitleme açmaz.
- Trendyol'da içerik altındaki beden ve renkler birlikte alınır. Ayrıştırılamayan seçenekler atlanır. N11'de her satıcı stok kodu ayrı işlenir. Kapalı ürün ve N11 deposundan çıkan ürün alınmaz. Yalnız tam HTTPS fotoğraf adresleri kullanılır. TL fiyatı olmayan ürün taslak kalır.
- Denemeler `tools/test-store-app-bring-wordpress.php` ve `tools/test-store-app-team-wordpress.php`. Gerçek hesap yanıtlarıyla henüz doğrulanmadı.

### Müşteri mesajları (P1-82)

- Ayarlar › Mesaj şablonları mağaza sahibinindir. Siparişin altı durumu, ödeme, sepet, yorum, kargo takibi ve gecikme bir aradadır. Yalnız açık modüller görünür. İlgili modül ayarı da aynı düzenleyiciyi açar.
- Gönderim yolu değişince yazı korunur. Kaydet yalnız değişen kanalları mevcut modüle yazar. Sipariş durumlarının SMS ve WhatsApp metinleri ortak bildirim ayarlarından okunur. Aynı yoldan iki kargo mesajı açıksa uyarı görünür. Sipariş durumunun açılması diğer kapalı durumları açmaz.
- Tasarlanmış e-postanın yalnız konusu ve gönderim seçimi değişir. Serbest metin geçmişe girmez. Bağlantı ve yönetici mesajları bu sayfaya gelmez. Gerçek bildirimler kendi modüllerinin mevcut izin, zaman ve gönderim kurallarına bağlıdır.
- Kod `includes/store-app-templates.php` ve `store-app/assets/tune.js`. Yetki ve kayıt testleri `tools/test-store-app-team-wordpress.php` ve `tools/test-store-app-tune-wordpress.php`.

### Değişiklik geçmişi ve Brain'in işleri (P1-71, P1-72)

- **Ayarlar (P1-8).** WP yönetiminde Araçlar › Codela ayar geçmişi için `manage_options` gerekir. Panelde Ayarlar › Değişiklik geçmişi aynı tablodan okur. Yönetici bir genel, tema veya modül ayarını kaydettiğinde saat, kişi ve değişen alanlar gösterilir. Paneldeki işlem kendi satırında kalır. Aynı değeri tekrar kaydetmek yeni fark oluşturmaz.
- `includes/store-app-changes.php` yalnız tanıdığı renk, durum, süre ve tasarım seçeneklerinin eski ve yeni değerini saklar. İletişim ve satıcı bilgileri maskelenir. Gizli bilgi, serbest metin, şablon ve tanınmayan değerlerde yalnız değiştiği belirtilir. Yeni ayar eklendiğinde güvenli görünen adı ve izin verilen değerleri ayrı tanımlayın. Kaydın yazılamaması ayarı engellemez.
- Kayıtlar son 90 gün için okunur. Mevcut tablo her 50 yazmada eski kayıtları temizler ve son 5.000 işlemi tutar. Az kullanılan mağazada fiziksel silme bu temizliğe kadar gecikebilir. Kişisel veri araçları aynı tabloyu kapsar. Kabul testi `tools/test-store-app-history-wordpress.php`.

- **Hesap bağlantısı (P1-77).** WordPress kişisel veri araçları panel kapalıyken de çalışır. Dışa aktarmada hesap sahibinin yaptığı ve ekibin o hesap hakkında yaptığı işlem ile zamanı çıkar. Sipariş, ürün ve başka hesap ayrıntıları çıkmaz. Silme isteği işleme alındığında yalnız ilgili kullanıcı numaraları ayrılır. İşlem adı ve zamanı kalır, Brain sayacına eklenmez. Kod `includes/store-app-history.php`, `includes/store-app-jobs.php`, `includes/store-app.php` ve kabul testi `tools/test-store-app-history-wordpress.php`.

- Panelin bir şey değiştiren bütün istekleri `StoreAppApi::route` içinden geçer; `StoreAppHistory::follow` işi yapar, iş olduysa tabloya kısa bir kod yazar. Kodun cümlesi `history.js` içindedir.
- Yeni bir POST yolu eklenince `StoreAppHistory::LINES` ya da `QUIET` listesine yazılır; kabul testi listede olmayan yolu bulur.
- Ürün önce ve sonra okunur, yalnız fark yazılır. Sayfa ve kupon imzayla karşılaştırılır. Ayarlar yalnız bir seçenek gerçekten yazıldıysa girer. Gönderilen veri hiç saklanmaz.
- Mağazanın kendi yaptığı iş `do_action( 'codela_shop_did', 'cart' )` ile sayılır. Panelde birinin bastığı düğme sayılmaz.
- Gece işi 04:00-05:00 arasında, en çok 20 saniyelik parçalarla yürür. Fotoğrafı temanın kendi işlevi hafifletir; özgün dosya ve eski boylar durur, geri alma onlara döner.

### Modül ayarları (P1-61)

- Modülün sayfasında adına ya da "Ayarları" satırına dokununca `ayarlar/moduller/<modül>/ayar` açılır: birkaç alan, tek "Kaydet". Prototipteki yerinde açılan satır yerine sayfa: her ayar için ayrı sayfaya gidip gelmek gerekmez.
- **Tek kayıt, tek okuma.** Modül sınıfı yazılanı `clean()` ile okur, `keep()` ile saklar; WordPress formu da panel de bunlardan geçer. Panelden değişebilecekler `panel_keys()` listesidir, başka alan yok sayılır. Yeni modülde üçü yazılır, yazıları ve düzeni `store-app/assets/tune.js` içindeki `pages` tutar.
- **Açık demek çalışıyor demektir.** Bazı modüllerin kendi içinde ikinci bir anahtarı vardır (`enabled`). Kapalıysa panel modülü "Kapalı" gösterir, açınca o anahtar da açılır. Ödeme hatırlatma ilk hâlinde böyle kapalı geliyordu.
- Mesajlardaki `{recovery_link}` gibi kodlar "[sepet linki]" diye görünür, düğmeyle eklenir. Linki silinen hatırlatma kaydedilmez. WordPress'te HTML ile tasarlanmış e-posta metni orada değişir.
- SMS ve WhatsApp seçenekleri yalnız o modül açıksa görünür.
- Sipariş korumasında listeye ad yazmak listeyi açar; "Yüksek tutarı incele" tek başına incelemeye yeter.
- WhatsApp düğmesi, kendi numarası yazılmadıysa mağazanın iletişim bilgisindeki numarayı kullanır.
- TC kimlik no (hukuki amaç ister), kargo takip adresleri, teklif kategorileri, farklı tutarlara ayrı kupon, saklama süreleri WordPress'tedir. Oradaki modül sayfasında önce "Panelde aç", altında kapalı duran "Bütün ayarlar" vardır; panel kapalı mağazada liste hep açıktır.

### ETBİS kaydı (P1-60)

- Satıcı bilgileri'nin altında. Kayıt ETBİS'in kendi sitesinde yapılır; mağaza sahibi verdiği linki ya da HTML parçasını buraya yapıştırır, link mağazanın en altında "ETBİS" diye çıkar (Codela Storefront teması).
- Yalnız `eticaret.gov.tr` adresi kabul edilir (`modules/kvkk/class-etbis.php`). Oraya hiçbir şey gönderilmez.
- Satışa açık ve satıcı adı yazılı mağazada Panel'de bir kez hatırlatılır; "Bana gerekmiyor" denince kaybolur. Kime zorunlu olduğunu panel söylemez, muhasebeciye sormasını yazar.
- ETBİS'in sitesi geliştirme ortamından açılamadı; verdiği linkin biçimi denenmedi, bu yüzden link değiştirilmeden saklanır.

### Parçalı kargo (P1-59)

- Siparişin "…" menüsünde "Bir kısmını gönder". Bu paketteki adetler seçilir, kalanlar "Hazırlanacak"ta bekler; durum "Bir kısmı yolda" yazar. Hepsi seçilirse olağan kargo adımıdır.
- Kargo takibi modülünün parçasıdır (`class-parcels.php`). Paketler siparişin `_codela_parcels` kaydında durur; son paketin numarası siparişin her zamanki takip numarasıdır, bu yüzden öteki modüller değişmeden çalışır.
- Kalanlar için Geliver'den barkod çıkarsa içinde yalnız kalan ürünler ve onların ağırlığı yazar.
- Kapıda ödemeli sipariş bölünmez: para tek pakette alınır. Barkodu çıkmış sipariş de bölünmez, önce barkod iptal edilir.
- Bir kısmı yola çıkan siparişin ürünleri ve adetleri düzenlenmez. Kalan ürün iade edilirse sipariş kendiliğinden "Kargoda" olur.
- Müşteri her pakette e-posta alır; sipariş sayfasında paketler tek tek yazar.

### Stok gelince haber (P1-58)

- Satış araçları'nda ayrı bir modül (`modules/growth/back-in-stock/`), kapalı gelir. Ürün sayfasında satın alma düğmesinin yerinde bir e-posta kutusu; seçenekli üründe tükenen beden seçilince çıkar.
- Adres yalnız bu haber için, kendi tablosunda (`codela_waiting`) durur: haber gidince, altı ay geçince, ürün silinince ya da kişi isteyince silinir. Müşteri kaydı olmaz, reklam listesi değildir.
- Stok girildikten iki dakika sonra, dakikada en çok 25 kişiye gider. Posta çalışmıyorsa liste harcanmaz, bir saat sonra yeniden denenir (en çok 3).
- Aynı kişi ikinci kez isterse aynı cevabı alır: form kimin beklediğini ele vermez. Bir ziyaretçi saatte en çok 20 istek bırakır.
- Panelde ürünün altında "Stok bekleyen" satırı yalnız sayıyı yazar.

### Mağazadan teslim (P1-56)

- Ayarlar › Kargo ücreti › Mağazadan teslim. Adres ve saat yazılır; ilk adres mağazanın kendi adresidir. Ayrı bir modüldür (`modules/shipping/store-pickup/`), Kargo takibi'nin altında durur.
- Ödeme sayfasına kargo bölgesine dokunmadan eklenir (`woocommerce_package_rates`). Mağaza WooCommerce'in kendi elden teslimini kullanıyorsa ikinci bir seçenek çıkmaz, siparişi aynı adımlardan geçer.
- Kapıda ödeme bu seçenekte "Mağazada öde" olur.
- Adımlar: Hazırlanacak → "Hazır, müşteriye haber ver" → Müşteri alacak → Teslim edildi. Ortadaki durum `wc-pickup`tır ve ilk kullanıldığı günden sonra modül kapansa da tanınır.
- Müşteriye e-posta gider; Netgsm bağlı mağazada SMS de gider ("Mağazada hazır").

### Ürünlerini getir (P1-54)

- Ürünler › ⋯ ve boş mağazada "Ürün ekle"nin altında. İki kaynak: Shopier (kişisel erişim anahtarı) ve Excel/CSV dosyası.
- **Dosya sunucuya gitmez.** Mağaza sahibinin tarayıcısında okunur (`sheet.js`): .xlsx, .csv, tablo olarak kaydedilmiş .xls; Windows-1254 harfler, `;` `,` sekme. Başlıklar adından tanınır: Trendyol, Hepsiburada, N11, Shopify, WooCommerce ve elle yazılmış listeler. Tanınmazsa sütunlar sorulur. Aynı model kodlu satırlar tek ürünün beden ve renkleri olur.
- Önce ne geleceği görünür, sonra azar azar gelir: sayfa açıkken sayfa, kapalıyken dakikada bir mağaza kendisi sürdürür. İşi iki kez yarıda bırakan ürün atlanır ve adıyla yazılır.
- **İkinci kez gelmez:** ürün geldiği yerdeki numarasından, stok kodundan ya da barkodundan tanınır; kodu yoksa adından. Mağazada olan ürüne dokunulmaz.
- Fiyatı olmayan ürün taslakta bekler. "Gelenleri geri al" son turu çöpe taşır, satılmış ürün kalır.
- Fotoğraflar yalnız herkese açık adreslerden alınır (`wp_safe_remote_get`), türüne ve boyuna bakılır; ürün başına en çok 8.
- Shopier anahtarı şifreli durur ve iş bitince silinir. Shopier'in kendi belgesine ulaşılamadı; çağrılar yayımlanmış bir istemciden alındı (npm `@bbangg/shopier` 1.0.7). Gerçek hesapla denenmedi.
- Deneme mağazasında da çalışır: `trial/rules.php` yalnız bu isteklerin çıkmasına izin verir.
- Modül iş başlayınca açılır, bitince kapanır.

### Kartla ödeme (P1-53)

- **Tutar ve para birimi (P1-74).** Tek çekimde fazlalık da eksiklik de incelemeye gider. Ödeme sırasında siparişin para birimi değiştiyse tutar aynı kalsa bile sipariş bekletilir. PayTR bildiriminde fazla tutar varsa mağaza taksit sayısını firmadan sorar. Yanıt gecikirse aynı sipariş için arka planda yeniden sorar. Yalnız doğrulanan taksit farkı toplamı artırır. Kod `modules/checkout/card-payment/class-cards.php`, kabul testi `tools/test-store-app-card-wordpress.php`.

- Mağaza kendi iyzico ya da PayTR hesabını Bağlantılar'dan bağlar. Para doğrudan o hesaba geçer, Codela arada değildir. Kart numarası mağazaya hiç gelmez: müşteri iyzico'nun kendi sayfasına gider, PayTR'nin formu mağaza sayfasındaki çerçevede açılır.
- **Firmanın kendi WooCommerce eklentisi neden kullanılmadı:** iyzico'nunki (GitHub'daki 3.5.7, kaynağı okundu) ödenen tutarı siparişle karşılaştırmıyor ve sayfayı kapatan müşterinin kart ödemesini siparişe yazmıyor. İki eklenti de ayarını WordPress'te ister. P1-4'teki "resmî modül" kararının yerine geçer.
- **Siparişi ödenmiş yapan tek şey firmanın cevabıdır.** Tarayıcının söylediğine bakılmaz: firma sorulur ya da imzalı bildirimi okunur. Ödenen tutar ve para birimi istenenle aynı olmalıdır; değilse sipariş beklemeye alınır, mağaza sahibine e-posta gider.
- **Ödeyip sayfayı kapatan ödemiştir.** Mağaza 4, 10, 25, 60, 240 dakika ve bir gün sonra kendisi sorar. WooCommerce ödenmeyen siparişi iptal etmeden ve müşteri ikinci kez ödemeye gitmeden önce de sorulur.
- Aynı ödeme bir kez işlenir (sipariş kilidi). İkinci bir ödeme gelirse siparişe yazılır ve sahibine haber verilir.
- **Taksit:** sayıyı ve oranı firmanın paneli belirler, mağaza yalnız açar ya da kapatır. Müşterinin fazladan ödediği vade farkı siparişe ayrı satır olarak, malın KDV oranıyla girer.
- **İade:** panelin İade sayfasındaki "Parayı karta geri gönder" çalışır. PayTR vade farkını kendisi geri verdiği için ona yalnız sipariş tutarı gönderilir. Ödemeyi alan hesap artık bağlı değilse para elle gönderilir.
- **Deneme:** iyzico'da `sandbox-` ile başlayan anahtarlar, PayTR'de "Deneme ödemesi" anahtarı. Denemedeyken kartla ödemeyi yalnız mağazayı yöneten görür; PayTR hesabı hâlâ deneme modundaysa gerçek müşterinin siparişi hazırlanmaz.
- PayTR'nin bildirim adresi PayTR paneline elle yazılır; panel bunu "Bir adım kaldı" diye gösterir, ilk bildirim gelince kalkar.
- Testlerde `tools/fake-iyzico.php` ve `tools/fake-paytr.php`; iyzico imzası firmanın PHP kütüphanesiyle (2.0.64) karşılaştırıldı. Gerçek hesapla denenmedi.

### Eklenti düzeni (P1-52)

Karar (Muhammet, 28 Aralık 2026): eklenti modül bazlı kalır, panel ayrı bir eklenti gibi büyümez. Üç kat vardır.

1. **Çekirdek** kapanmaz: sipariş, ürün, müşteri, iade, ödeme, rapor, ekip, Brain (`includes/store-app*.php`, `store-app/`).
2. **Modüller** açılır, kapanır: kargo barkodu, e-Fatura, pazaryerleri, reklam ve ölçüm, SMS, mesajlar, sepet… Her modül kendi klasöründedir.
3. **Firmalar** modülün parçasıdır: Geliver, Paraşüt, Trendyol, Netgsm… Firma eklemek modülün `firms/` klasörüne bir dosya eklemektir.

- **Firma bağlayan modülün klasörü:** `connection.php` (ne olduğu: sınıfı, açtığı modüller, panel parçaları, görevlerin kapıları, WordPress ekranındaki alanlar, Modüller önizlemesindeki resim), kendi sınıfı, `firms/`, `panel/`, `views/settings.php`. Yeni modülün klasörü `StoreAppConnections::HOMES` listesine yazılır; çekirdekte başka yere dokunulmaz.
- **Anahtar aranmaz.** Firma bağlanınca modül, gerekiyorsa üst modülüyle birlikte açılır; son firma ayrılınca kapanır. Modüller sayfasından elle kapatılırsa bağlantı silinmez, Bağlantılar'ın en üstünde "Kapalı" başlığıyla durur, "Aç" geri getirir.
- **Kapalı modül çalışmaz ve mağaza sayfalarında yüklenmez.** Panelin kapıları da yalnız panele gelen soruda kurulur.
- **Siparişe yazılan doğru kalır.** Çekirdek modülün sınıfına modül kapalıyken de sorabilir (`Markets::is`, `Geliver::of`, `Invoices::holds`): pazaryeri siparişi kapalı modülde de iade edilemez, müşterisine yazılmaz. N11'e verilmiş fatura linki de açık kalır.
- **Tek kayıt, iki ekran.** Bağlama, ayrılma ve ayarlar panelde ve Codela › Ayarlar'da aynı metotlardan geçer. Panel kapalıyken de bağlantılar çalışır. Yalnız Paraşüt panelden bağlanır, çünkü onaydan sonra panele döner. Barkod almak ve fatura kesmek panelin işidir.
- **Panelin JavaScript'i:** modülün parçası `routes`, `joins`, `tools`, `adds` ve `duty` verir (`parts.js`). Yalnız gerektiğinde açılan dosya `connection.php` içinde `later` altına yazılır. Sipariş, fatura ve mesaj sayfalarındaki satırlar modülün parçasını adıyla çağırır.

### Para ile ilgili kurallar (P1-11)

- Havale ve kapıda ödeme buradan açılır. Başka eklentilerin ödeme yöntemleri listelenir, değiştirilmez; kendi ayar sayfaları açılır.
- Hesabı olmayan mağazada havale açılmaz; havale açıkken son hesap silinmez. IBAN denetim rakamlarıyla kontrol edilir. Her hesap değişikliği site yöneticisinin e-postasına bildirilir, IBAN'ın yalnız son dört hanesi yazılır.
- Kargo üç seçenektir: belirli tutardan sonra ücretsiz, her siparişte aynı ücret, hep ücretsiz. Türkiye'ye hizmet eden WooCommerce bölgesinin iki yöntemi (sabit ücret, ücretsiz kargo) değişir. Bölgeye, ürüne, formüle veya firmaya bağlı bir kurulum "özel" sayılır ve değiştirilmez.
- Ücretsiz kargo sınırı kupondan önceki tutara göre hesaplanır (Muhammet, 18 Aralık 2026) ve sınır aşılınca ücretli seçenek gösterilmez.
- Mağaza sahibi yalnız açılınca çalışan modülleri görür. Anahtar, oran veya hukuki metin isteyenler (KVKK, taksit, bildirimler, otomasyon, CSV) site yöneticisindedir.

### İade (P1-24)

- İade WooCommerce'in kendi kaydıdır (`wc_create_refund`): stok, e-posta, raporlar ve "İade edildi" durumu ondan gelir.
- Ürün ve adet seçilir ya da tutar yazılır. Her adedin tutarını sunucu hesaplar ve ekrana gönderir; düğmede yazan tutarla iade edilen tutar aynı değilse iade yapılmaz. Eksi ücret olarak tutulan indirimler (havale indirimi gibi) ürünlere paylaştırılır.
- Ödeme yöntemi iadeyi destekliyorsa para karta kendiliğinden döner ve bu kapatılabilir. Desteklemiyorsa parayı mağaza gönderir, panel kaydını tutar. Ödeme firması reddederse iade kaydı açılmaz, sebep siparişin geçmişine yazılır.
- Aynı sipariş için iki iade aynı anda başlamaz (veritabanı kilidi); eski ekrandan gelen istek reddedilir.
- Onaylanan iade isteğinin konuşmasında "Parayı iade et" görünür. **İade kargo kodu (P1-35):** onaylanan istekte mağaza sahibi kargo firmasının verdiği kodu yazar, kod müşteriye konuşmada mesaj olarak gider. Son yazılan kod bir sonraki istekte hazır gelir. Kod üretmek kargo firmasına bağlantı ister (P3-4). Onaylı istekte yazışmak onayı geri almaz.

### Ekip ve yetkiler (P1-41)

- Dört görev: kargo, ürün, müşteri sorumlusu ve mağaza yöneticisi. Herkes kendi hesabıyla girer, menüsünde yalnız görevinin sayfaları olur.
- **Hesabın kendisinde yetki yoktur.** Rol (`codela_store_helper`) yalnız `read` taşır. wp-admin, WooCommerce'in veri kapıları ve diğer eklentiler bu hesaba kapalıdır.
- **Kapılar tek tek açılır.** `StoreAppTeam::DOORS` görevin girebildiği panel kapılarını sayar, listede olmayan kapalıdır; sonradan eklenen kapı da kapalı doğar. Gereken WooCommerce yetkisi yalnız o kapı cevap verirken ödünç verilir. Yeni kapı ekleyen, hem bu listeye hem testteki tabloya yazar.
- Kargo sorumlusu ödeme onaylamaz, iptal ve iade etmez, ciroyu görmez. Müşteri sorumlusu iade isteğini onaylamaz. Yönetici; ekip, ödeme yöntemleri, satıcı bilgileri ve sahibin kendi bildirimleri dışında her şeyi yapar.
- **Davet:** e-postaya bir gün geçerli şifre koyma adresi gider. Görev, kişi o adresten şifresini koyunca başlar. Daha önce aynı e-postayla hesabı olan da şifresini yeniden koyar: o adresle önceden hesap açmış yabancı panele giremesin diye. Adres bu arada değişirse davet geçmez.
- Çıkarılan kişinin oturumu hemen kapanır, hesabı müşteri hesabı olarak kalır. Sahip ve yöneticiler bu sayfadan değişmez. En çok 20 kişi.
- Siparişin geçmişinde ve notlarda işi başkası yaptıysa adı yazar.
- Deneme mağazasında sayfa görünür, davet satışa açılınca (`codela_store_app_team`).

### Geliver ile kargo barkodu (P1-42)

- İlk çalışan bağlantı. Geliver'i seçme sebebi: tek anahtarla yedi kargo firması, açık belge ve ücretsiz deneme gönderisi. Ücret mağazanın kendi Geliver bakiyesinden düşer, para Codela'dan geçmez.
- Bağlanınca siparişteki "Kargoya ver" fiyatları yan yana getirir. Bağlı değilken eski sayfa (firma ve takip no) durur; bağlıyken de "Takip numarasını kendim yazacağım" ile açılır.
- Tek ölçü sorulur: **desi**. Paketin kilosu daha büyükse kilosu yazılır. Ürünlerin ağırlığı ya da ölçüsü yazılıysa hazır gelir, yoksa son yazılan gelir. Geliver'e o hacimde bir küp ve o kilo gider.
- **Para bir kez gider.** Gönderi numarası, satın almadan önce siparişe yazılır; Geliver bir gönderide tek teklif kabul eder. Cevap kaybolursa aynı gönderiye yeniden bakılır, alınmışsa barkod bulunur. Ekranda görülen fiyat değiştiyse alınmaz.
- Kapıda ödemeli siparişte yalnız parayı alan hizmetler gösterilir, alınacak tutar siparişten gider.
- Barkod çıkınca sipariş "Hazırlanacak" kalır, ana düğme "Barkodu yazdır" olur. Kargo firması paketi alınca sipariş kendiliğinden "Kargoda" olur, takip numarası müşteriye gider; teslim edilince tamamlanır. Geri dönen ve kaybolan kargo siparişin geçmişine yazılır.
- Geliver'in imzalı haberi (`codela/v1/geliver`) yalnız "yeniden sor" demektir; içindeki duruma inanılmaz. Haber gelmezse saatlik kontrol sorar (`codela_geliver_sweep`).
- Barkodlu siparişin adresi ve adedi değişmez, önce barkod iptal edilir. Yola çıkan barkod iptal edilmez.
- Anahtar şifreli saklanır, panele geri dönmez. Kargo sorumlusu barkod çıkarır, bağlantıyı görmez. Deneme mağazasında sayfa görünür, bağlantı kapalıdır (`codela_store_app_links`). Yönetici "Ücretsiz deneme barkodu"nu açabilir.
- **Toplu barkod** (Siparişler menüsü, P1-50): son bir ayın barkod bekleyen siparişleri, en eskiden başlayarak en çok 30 tane. Fiyatlar siparişlerin kendi kapısından üçer üçer sorulur; daha önce sorulmuş ve değişmemiş fiyat yeniden sorulmaz. Desi satırda değişir. "En ucuzu" ya da tek bir firma seçilir; paketleri tek kuryeye vermek isteyen firmayı seçer.
- Barkodlar sırayla alınır. Fiyatı değişen atlanır; bakiye ya da bağlantı biterse durur. Çıkanlar "Barkodları yazdır" sayfasına düşer: orada kuryeyi bekleyen bütün barkodlar durur, bugünküler seçili gelir.
- Geliver toplu etiket vermez. Etiketleri site alır (`orders/ID/label/file`, yalnız geliver.io adresinden, yalnız PDF) ve panel tek dosyada birleştirir. Birleştiren `pdf-lib` 206 KB'dir, yalnız bu sayfada iner. Firmanın etiketi yeniden çizilmez ve küçültülmez.
- Bir siparişin ürünlerinden gelen desi "son yazılan desi" sayılmaz; yoksa ağır bir sipariş ağırlığı yazılmamış bütün siparişlere geçiyordu.
- **İade kargosu** (Mesajlar, P1-51): onaylanan iade ya da değişimde "Kod ver" fiyatları getirir; seçilen firmanın kodu alınır ve müşteriye mesajla, etiketin adresiyle birlikte gider. Kendi anlaşmalı kodu olan mağaza "Kodu kendim yazacağım" ile devam eder.
- Geliver'e yeni gönderi `isReturn` ile açılır, adresler çevrilmez; yönü Geliver çevirir. Eski gönderiye bağlı iade kapısı kullanılmaz: o yalnız Geliver'den çıkmış ve belli bir aşamaya gelmiş gönderide çalışıyor.
- İadenin kargo bilgisi siparişte değil iade isteğinde durur (`_codela_geliver`, `codela_ticket`). Kapıları `messages/ID/cargo/label…`; istek numarası yalnız adresten okunur.
- Dönen paket siparişin durumunu değiştirmez ve para iadesini başlatmaz; "İade paketi mağazaya ulaştı" siparişin geçmişine yazılır. Mağaza önce ürüne bakar, parayı sonra kendisi iade eder.
- Bilinmeyen: müşterinin etiket yazdırmadan yalnız kodla paketi verip veremeyeceği Geliver belgesinde yazmıyor. Bu yüzden mesajda etiketin adresi de var. İlk gerçek iadede bakılacak.
- Sonra: birden çok paket.

### Fatura firmaları (P1-43)

- Karar (Muhammet, 28 Aralık 2026): en bilinen firmalar eklenir. **KolayBi** ve **Paraşüt** resmi e-Fatura ya da e-Arşiv'i keser. **Bizim Hesap** yalnız faturayı içeri alır, mağaza sahibi orada resmileştirir. **Logo İşbaşı** belgesini açık yayınlamadığı için "Yakında" durur.
- Bir mağazada tek fatura firması bağlıdır; yenisi eskisinin yerine geçer. Kesilen faturalar siparişte kalır.
- Fatura siparişin Fatura sayfasından kesilir. Dokunmadan önce alıcı, KDV ve toplam görünür; sunucu yalnız ekranda görülenle keser (`mark`). Sipariş arada değiştiyse kesilmez.
- **İkinci fatura olmaz.** Her adım bir sonrakinden önce siparişe yazılır. Cevap kaybolursa firmada aranır; Bizim Hesap'ta arama kapısı olmadığı için mağaza sahibine sorulur, kendiliğinden yeniden gönderilmez.
- Firmanın hesapladığı toplam, ödenen tutarla satır başına bir kuruştan fazla farklıysa fatura resmileşmez.
- KDV: WooCommerce biliyorsa oradan gelir. Bilmiyorsa ürün başına sorulur (%1, %10, %20), cevap üründe hatırlanır. Kargo ve ek ücret ürünlerin oranını, karışık sepette en yükseğini alır. Oranı bunlardan biri olmayan, iadesi olan, yurt dışına ya da TL dışında satılan sipariş buradan kesilmez.
- Kimlik numarası olmayan kişiye 11111111111 ile kesilir. Numara firmaya yalnız erişim kaydı tutulabiliyorsa gider; tutulamıyorsa fatura durur, numarasız kesilmez. Panele hiç gelmez.
- İnternet satışında kargo firmasının unvanı ve vergi numarası faturaya yazılır; siparişte belli değilse sorulur.
- Sayfa kapanınca fatura arka planda biter (`codela_biller_go`). PDF gelince siparişe eklenir, müşteri siparişinde görür. Müşteriye e-posta ayrı dokunuştur.
- Paraşüt: mağaza sahibi DevHub'da kendi uygulamasını açar, onayı Paraşüt'ün sayfasında verir; şifre buraya gelmez. Geçiş beş dakikalıktır, yenisi eskisini bitirir; tek sırayla yenilenir, hiç kullanılmazsa haftada bir yenilenir (`codela_biller_day`).
- KolayBi'nin deneme hesabını yalnız yönetici açar; deneme faturası silinip gerçeği kesilebilir.
- İptal ve iade faturası firmanın kendi programındadır; iade edilen siparişin Fatura sayfası bunu söyler. Firmada fatura ödenmemiş görünür, tahsilat orada işlenir.
- Kod: `Invoices` ortak yürüyüş, `firms/` firmaların kendi dili. Yeni firma bir sınıf (`step`, `pdf`) ve bir bağlantı sayfasıdır. Testlerde firmalar `tools/fake-invoice-firms.php` ile taklit edilir.
- **Toplu fatura** (Siparişler menüsü, P1-49): firma bağlandığından beri faturası kesilmemiş siparişler, en eskiden başlayarak en çok 30 tane. Bağlanmadan öncekiler gelmez, çünkü faturası başka yerde kesilmiş olabilir. KDV ya da kargo firması bilinmiyorsa bir kez sorulur. Faturalar siparişin kendi kapısından (`orders/ID/bill/make`) sırayla kesilir; bilgisi eksik olanlar "Tek tek bak" altında durur.
- Sonra: kendiliğinden kesme, iptal, tahsilat.

### Trendyol (P1-44)

- Trendyol'daki her paket burada bir sipariştir ve paket numarasıyla bulunur; iki kez yazılmaz. Paket orada bölünürse eski sipariş iptal olur, yeni paketler ayrı sipariş olarak gelir.
- Sipariş yalnız Trendyol'un dediği yönde ve hep ileri gider. Buradan kargoya verilmez, iptal ya da iade edilmez, düzenlenmez. Tek adım "Hazırlamaya başla"dır: Trendyol'a bildirilir, sonra kargo etiketi basılır.
- Siparişler beş dakikada bir sorulur (`codela_market_sync`), son on dakika yeniden bakılır. Trendyol'un haberi (`codela/v1/market/ty`) yalnız "şimdi sor" demektir; içindeki söze inanılmaz. Trendyol kendi adı geçen adresi kabul etmediği için yol kısadır.
- Bağlanınca yalnız orada bekleyen siparişler gelir, stoğa dokunulmaz. **Stok için mağaza sahibi bir kez karar verir:** kendi adetleri mi doğru, Trendyol'dakiler mi. Ondan sonraki satış iki yerde de düşer. Önce siparişler okunur, sonra stok gönderilir.
- Ürün, Trendyol'daki barkod ya da stok koduyla mağazadaki stok koduna veya barkoda (GTIN) bakılarak eşleşir. Adedi yazılı olmayan ürüne dokunulmaz, "tükendi" denirse sıfır gider. Fiyat hiçbir yönde gitmez.
- Değişen stok işaretlenir ve yirmi saniye sonra toplu gider; günde bir kez hepsi karşılaştırılır. Trendyol aynı isteği on beş dakika içinde ikinci kez almaz: işaret silinmez, üç dakikada bir yeniden denenir, yirmi dakikayı geçerse sayfada yazar.
- Alıcının e-postası saklanmaz: mağazadan ona mesaj gitmez, Müşteriler'de görünmez. Kimlik ya da vergi numarası da saklanmaz; fatura kesilirken Trendyol'dan sorulur, alınamazsa fatura kesilmez.
- Fatura Trendyol satışı olarak kesilir (site, ödeme ve kargo firması oradan). PDF gelince ya da elle eklenince Trendyol'a yüklenir (`codela_market_bill`); deneme faturası gitmez.
- Kargo sorumlusu "Hazırlamaya başla" der ve etiketi basar; bağlantıyı yalnız mağaza sahibi görür. Deneme mağazasında bağlantı kapalıdır (`codela_store_app_links`).
- Kod: `Markets` ortak yürüyüş, `firms/` pazaryerinin kendi dili. Yeni pazaryeri bir sınıf ve `market.js` içinde bir satırdır. Testlerde Trendyol `tools/fake-trendyol.php` ile taklit edilir.
- Sonra: ürünü buradan Trendyol'a açmak, sorular, iade talepleri, fiyat.

### N11 (P1-45)

- Trendyol ile aynı yürüyüş (`Markets`); farkları `modules/marketplaces/firms/n11.php` içindedir.
- N11 haber vermez, siparişler yalnız sorulur. Art arda gelen soruda adresi kapattığı için iki soru arasında bir saniye beklenir.
- Ürünü N11'e satıcının kendi stok kodu tanıtır; eşleşmede önce o, sonra barkod bakılır. N11 deposundan giden ürün ve sipariş buraya gelmez.
- Fatura tutarı N11'in "satıcının keseceği" tutarıdır: N11'in kendi indirimi satıcıdan düşmez.
- N11 dosya değil link ister. Link (`codela/v1/market/bill/…/fatura.pdf`) siparişe özel uzun bir anahtar taşır, yalnız o faturayı açar, arama motoruna kapalıdır; fatura silinince bir şey açmaz.
- N11 saatleri "GMT+3" diye anlatır. İleride görünen saat, İstanbul saatinin UTC gibi yazılmış halidir; geri alınır.
- Birden çok pazaryeri birlikte bağlanır; bir yerdeki satış mağazadan geçip öbürlerine gider.

### SMS (P1-48)

- Mağaza sahibi abone numarasını ve **API alt kullanıcısının** şifresini yazar. Gönderici adları Netgsm'den gelir; tekse sorulmaz, birden çoksa seçilir. Kalan SMS sayfada görünür.
- **Altı haber:** ödeme bekleniyor, sipariş alındı, kargoya verildi, teslim edildi, iptal edildi, iade edildi. İlk bağlanan mağazada yalnız "alındı" ve "kargoya verildi" açıktır, çünkü her SMS para tutar. Açık olanlar ve yazıları Bildirim Merkezi'nin SMS ayarlarıyla aynı yerde durur; Netgsm'den önce yapılmış seçimler korunur.
- **Yazı:** kodlar `[Sipariş no]`, `[Takip linki]` gibi görünür, düğmeyle eklenir. Sayfa yazının yaklaşık kaç SMS tuttuğunu söyler. Takip linki yoksa o cümle hiç gitmez.
- **Gönderim:** `woocommerce_order_status_changed` yalnız sıraya koyar (`codela_sms_later`), mesaj cron ile gider. O anda sipariş hâlâ aynı durumdaysa ve bu haber daha önce gitmediyse (`_codela_sms_<olay>`) gönderilir. Netgsm cevap vermezse iki kez daha denenir; Netgsm aynı yazıyı bir saat içinde ikinci kez iletmediği için bu güvenlidir.
- **Gece:** 22.00–09.00 arası gelen haber sabah 09.00–09.10 arasında gider. "Gece gitmesin" kapatılabilir.
- Eklentinin öteki SMS'leri de (sepet hatırlatma, destek) Netgsm bağlıyken buradan gider. Satış amaçlı olanlar İYS kontrolüyle (`iysfilter` 11) gider.
- `â`, `₺`, `’` gibi işaretler sadeleşir; yoksa bütün mesaj iki kattan pahalıya gelir.
- Kod: `Netgsm` (`modules/notifications/sms/`); çıkış noktası `Sms\Module::send_api_message`. Netgsm bağlı değilse Twilio eskisi gibi çalışır. Testlerde `tools/fake-netgsm.php`.

### Reklam ve ölçüm (P1-47)

- Mağaza sahibinden **tek numara** istenir (Ölçüm kimliği ya da Pixel numarası). Firmanın gösterdiği kodun tamamı da yapıştırılabilir, numara içinden alınır. Erişim anahtarı istenmez: sunucudan gönderim alıcının e-posta ve telefonunu gerektirir, bu yüzden bilerek yok.
- **Çerez izni:** ziyaretçiye bir kez, alttaki küçük kartta sorulur. "Reddet" ile "Kabul et" aynı büyüklükte ve renktedir. "Ayrıntılar"da ziyaret sayımı ile reklam ayrı seçilir, kutular boş gelir. Cevap firma firma `codela_cerez` çerezinde 180 gün durur; yeni bir firma bağlanınca yeniden sorulur. İzin gelmeden firmaların dosyası bile yüklenmez.
- **Vazgeçmek:** alt bölümde ve gizlilik sayfasında "Çerez tercihleri". Alt bölüm telefonda gizliyse ana sayfanın sonunda çıkar. Vazgeçince firmaların çerezleri silinir. Gizlilik sayfası hangi firmaya ne gittiğini kendiliğinden yazar.
- **Sayılanlar:** ürün sayfası, sepete ekleme, ödemeye geçme, satış. Sepete eklenen sunucuda `woocommerce_add_to_cart` ile yakalanır, izin verenin 10 dakikalık `codela_eklenen` çereziyle sayfaya döner; böylece ekleme hangi yoldan olursa olsun sayılır.
- **Satış** yalnız geçerli siparişte ve iki gün içinde, tarayıcı başına bir kez söylenir. Siparişin anahtarı sayfanın adresinden çıkarılır, firmalara gitmez; sayfa yenilenirse aynı sekmeden geri konur.
- **Sayılmayanlar:** mağaza sahibi ve ekip, hesap sayfaları, deneme mağazaları. Sahip soruyu "Çerez sorusunu gör" ile (`?cerez=goster`) görür, cevabı saklanmaz.
- **Google reklamım var:** açılırsa Google Ads için ayrı izin sorulur; izin gelmeden Google'a reklam izni "yok" olarak bildirilir.
- **Google Merchant:** `codela/v1/urunler/<24 harf>.xml`. Ürünün numarası reklam ölçümünde söylenen numarayla aynıdır; beden ve renk ayrı satır, ana ürün grup numarası olur. Liste kapanınca adres bir daha açılmaz.
- Kart: `modules/measurement/assets/codela-visit.js`. Alt menünün, ürün panelinin ve ödeme çubuğunun üstünde durur, koyu mağazada koyudur.

### Bağlantılar: önce görsel (P1-40)

- Karar (Muhammet, 28 Aralık 2026): önce ekranlar panelde görünür, arkası sonra bağlanır.
- Çalışan bağlantıları (Geliver ve fatura firmaları) her mağaza sahibi görür. Çalışmayanlar `boot.preview` ile açılır: yalnız deneme mağazası ve yönetici görür. Hiçbir alan bilgi almaz, her sayfa "yakında" der.
- Kargo, pazaryeri, fatura, reklam ve SMS firmaları; her birinde bağlanınca ne olacağı ve hangi bilginin isteneceği. İstenen bilgiler firma bağlanırken firmanın kendi belgesinden yeniden doğrulanacak.

### Sepette kalanlar (P1-39)

- Sepet hatırlatma modülünün sepetleridir; modül kapalıyken satırı yoktur. Modül sepeti yalnız sahibi hatırlatılmaya izin verdiyse saklar, sayfada bu yazar.
- Son yarım saatte hareket gören sepet listelenmez (müşteri hâlâ alışverişte olabilir). Siparişe dönenler bir ay görünür.
- "Hatırlat" modülün kendi yolundan gider: izin, abonelikten çıkma ve kupon kuralları orada. İzin yoksa düğme yoktur.

### Yeni sipariş (P1-38)

- **Toplam (P1-75).** Satıcının gördüğü tutar ve güncel sepet, mağazanın ondalık basamağına ayrı ayrı yuvarlanır. Bir kuruş farkta sipariş açılmadan yeniden onay istenir. Kod `includes/store-app-new.php`, kabul testi `tools/test-store-app-new-wordpress.php`.

- Telefonla, Instagram'dan ya da mağazada yapılan satışı mağaza sahibi kendisi yazar: önce ürünler, sonra "Kargoyla" ya da "Elden". Müşterinin kendisi ödeyecekse yol Ödeme linkidir; sayfa bunu söyler.
- Sıradan bir WooCommerce siparişidir: stok düşer, rapora "Elle eklenen" olarak girer, düzenleme, fatura ve iade aynı çalışır. Mağazaya kendi siparişinin e-postası ve bildirimi gitmez.
- Düğmedeki tutar siparişin tutarıdır. Fiyat arada değiştiyse sipariş oluşmaz. İndirim ürünlere pay edilir, kargo ücretinin vergisi içindedir. Aynı form iki kez gelirse tek sipariş olur.
- Deneme mağazasında yoktur (satışa açılınca gelir).

### Yorumlar (P1-37)

- Ana menüde yeni satır yoktur: Ürünler'in araçlarından, ürünün kendi sayfasından, bildirimden ve Brain önerisinden açılır. Yorum bir konuşma gibi görünür; cevap yazınca yorum da yayınlanır.
- Yorumlar WooCommerce'in kendi yorumlarıdır; yıldız ortalaması yalnız yayındakilerden çıkar.
- Yönetmelik (Ticari Reklam ve Haksız Ticari Uygulamalar, 28/B): yalnız satın alan yorum yazar, olumlu ve olumsuz ayrımı yapılmadan yayınlanır. Bu yüzden sayfada "satın aldı" bilgisi görünür, silme düğmesi yoktur, bekleyen yorumda kural yazar.

### Karar senin (P1-36)

- Panel'in ilk sayfasında yalnız sahibinin cevaplayacağı işler kendi kartında durur, cevabı kartın üstündedir: iade ve değişim isteği (Onayla), "parayı gönderdim" diyen havale müşterisi (Evet, geçti). En çok iki kart, en eskisi önde. Karttaki iş aşağıdaki listede bir daha sayılmaz.
- Kart, ekranda görülen hale cevap verir: müşteri o arada yazdıysa ya da sipariş değiştiyse işlem yapılmaz. Onaylanan iade konuşmasında sürer (kargo kodu, para).
- Havale müşterisinin yazdığı banka, tutar ve dekont siparişin Ödeme sayfasındadır.
- Brain'in kendiliğinden indirim önermesi (taslakta vardı) yapılmadı: hangi ürüne ne kadar, satış verisi birikmeden doğru söylenemez.

### Fatura (P1-34)

- Mağaza sahibi faturayı kendi programında keser. Panel iki işi yapar: fatura bilgilerini kopyalatır, kesilen PDF'i siparişe ekletir. Dosya Fatura PDF modülünde mühürlü durur, müşteri siparişinden indirir; istenirse e-postayla gider.
- Vergi ve kimlik numarası sayfaya kapalı gelir (`******7890`). Dokununca tek izinli yoldan açılır (`ajax_reveal_identity`): yetki, sayı sınırı ve kayıt orada. Telefon kapatılınca yeniden örtülür.
- Modül kapalıyken bilgiler yine görünür, PDF satırı modülün sayfasına götürür. Otomatik e-Fatura henüz yoktur (P3-4).

### Siparişi düzenle (P1-33)

- Siparişin "…" menüsündedir. Kargoya verilene kadar adres, para gelene kadar adet değişir. Kapıda ödemede adet kargoya kadar açıktır.
- **Ödenmiş siparişte adet değişmez;** eksilen ürünün parası İade'den döner. Aynı fiyatlı başka beden ya da renge çevirmek paradan bağımsızdır, ödenmiş siparişte de olur.
- **Parça satıldığı fiyattan sayılır,** ürünün bugünkü fiyatından değil. İndirim adetle birlikte azalır; indirimli siparişte adet artmaz. Kargo ücreti değişmez.
- Düğmedeki tutarla siparişin yeni tutarı kuruşu kuruşuna aynıdır: satırlar sunucuda WooCommerce'in yuvarlamasıyla hesaplanıp ekrana gider.
- Stok yalnız bu satır stoktan düşmüşse oynar. Müşteri iki adres vermediyse teslimatla fatura adresi birlikte değişir.
- İade ve düzenleme aynı kilidi kullanır; eski ekrandan gelen değişiklik kabul edilmez. Ne değiştiği siparişin geçmişine yazılır, adresin kendisi yazılmaz.

### Telefona bildirim (P1-31)

- Yeni sipariş, havale bildirimi ve destek mesajı panel kapalıyken de telefona düşer. Kart ödemesi beklenen sipariş haber verilmez; her sipariş bir kez haber olur. Mağaza sahibinin kendi girdiği sipariş haber olmaz.
- Bildirimler ve Ayarlar › Bana gelen bildirimler'den açılır. Android ve bilgisayarda bir dokunuş yeter. iPhone yalnız ana ekrana eklenen uygulamaya izin verdiği için önce ana ekrana ekleme adımları gösterilir.
- Kilit ekranında tutar, ilk ürünün adı ve sipariş numarası yazar; müşterinin adı yazmaz.
- Standart Web Push'tur (RFC 8291, 8292), aracı firma ya da ücret yoktur. İçerik o telefon için şifrelenir, Apple ve Google göremez. Sunucu yalnız Apple, Google, Mozilla ve Microsoft'un bildirim adreslerine gider.
- Gönderme müşterinin sayfasını bekletmez: önce sayfa biter, sonra bildirim gider; bunu yapamayan sunucuda WooCommerce'in iş kuyruğu gönderir. Servis meşgulse iki dakika sonra bir kez daha denenir.
- Çıkış yapınca, şifre değişince ya da yetki kalkınca telefon susar. Kişi başına en çok altı cihaz.
- `/panel/sw/` ve `/panel/manifest/` oturumsuz açılır, gizli bilgi taşımaz. Arka plandaki parça sayfa saklamaz; güncelleme eski kalmaz.
- Deneme mağazasında kapalıdır (sipariş gelmez).

### Beden ve renk (P1-30)

- Ürün sayfasındaki "Beden ve renk"te bedenler ve renkler virgülle yazılır; ikisinin her eşi WooCommerce'in kendi seçeneği olur. En fazla 8 beden ve 8 renk.
- Kalan seçeneğin fiyatı ve stoğu durur. Bedenlere ilk renk eklenince eski S, "S, Ekru" olur. Hepsi silinince ürün yeniden tek parça olur; stoklar toplanır, fiyat ilk seçeneğinkidir.
- Stoğu sayılan üründe yeni seçenek 0 adetle başlar, yanlışlıkla sınırsız satılmaz.
- Fiyat sayfasında "Her seçeneğe ayrı fiyat" vardır.
- WordPress'te ortak nitelikle ya da "herhangi bir beden" ile kurulmuş seçeneklere dokunulmaz; sayfa WordPress'e yönlendirir.

### Menü mağazayla büyür (P1-29)

- Hazırlanan mağazada alt menü Panel, Vitrin, Ürünler'dir (Muhammet, 27 Aralık 2026). Mağaza açılınca ya da ilk sipariş gelince ortaya Siparişler geçer, Vitrin sol menüye iner, Mesajlar eklenir. Onuncu siparişte Müşteriler, Raporlar ve Kampanyalar gelir.
- Zamanı gelmeyenler sol menüde "Diğer sayfalar" altındadır; hiçbiri kilitli değildir. Yeni gelen satırda üç gün ya da açılana kadar "Yeni" yazar.
- Aşama `codela_panel_stage` kaydındadır ve geri dönmez: iptal edilen sipariş ya da kapanan mağaza menüyü küçültmez. Siparişleriyle gelen mağaza tam menüyle başlar.

### Brain'le konuşma (P1-27)

- **Ürün adıyla arama (P1-78).** Tam başlıkta ürün adının sayıları da aranır. Ürün düzenleme yetkisi varsa bütün katalogda eşleşen adlar bulunur. Eşleşmeyen sözcükler için yakın aramanın mevcut son 3.000 ürün sınırı korunur. Kod `includes/store-app-brain.php`, kabul testi `tools/test-store-app-brain-wordpress.php`.

- Panelde arama kutusu yoktur (Muhammet, 22 Aralık 2026). Her ana sayfanın sağ üstünde iki simge durur: mikrofon ve sayfanın kendi işi (filtre ya da bildirimler). Mikrofon Brain'i açar ve dinlemeye başlar; klavye simgesiyle yazılır.
- Brain sorulanı bulur: satış, sipariş, müşteri, ürün, stok, bekleyen işler, ayar sayfası. Ad, telefon, e-posta, sipariş numarası ve stok koduyla da bulur.
- Fiyat, stok, indirim, görünürlük, kupon ve mağazayı açıp kapatmayı yapar. Önce eskisini ve yenisini gösterir, ancak "Onayla"dan sonra yazar, sonra "Geri al" durur. Onaya kadar kayıt değiştiyse yazmaz.
- İade, iptal, silme ve havale onayı Brain'den yapılmaz; ilgili sayfayı gösterir. Bütün ürünleri birden değiştirmez.
- Cümleyi sunucudaki kurallar anlar, dışarıdaki bir yapay zekâya hiçbir şey gitmez. Sesi telefonun tarayıcısı yazıya çevirir (Safari'de Apple, Chrome'da Google); Codela ses almaz ve sorulanı kaydetmez. Tarayıcı ses tanımıyorsa ya da izin verilmediyse yazılır.
- Sorular adres kayıtlarına düşmesin diye POST ile gider. Deneme süresi biten mağazada soru sorulur, değişiklik yapılmaz.

### Ödeme linki (P1-25)

- Instagram'dan, WhatsApp'tan gelen satış içindir. Mağaza sahibi ürünleri seçer, linki telefonunun paylaş penceresinden gönderir. Müşteri açınca ürünler sepetindedir; adresini yazar, kargosunu seçer, öder.
- Linkte yalnız ürün numarası ve adet vardır (`/?al=24x2-26`). Fiyat, stok ve satışta olup olmadığı açıldığı andaki mağazanınkidir; ayrı bir kayıt tutulmaz. Linki iki kez açmak sepeti ikiye katlamaz.
- Eksik ya da tükenen ürün varsa müşteri ödemeye değil sepete gider ve sebebini görür. Sohbet uygulamalarının önizlemesi ilk ürünün sayfasını alır.
- Mağaza kapalıyken ve deneme mağazasında link çalışmaz. Gelen sipariş Raporlar'da "Ödeme linki" olarak görünür.
- Ödemesi yarım kalan siparişin kendi ödeme sayfası, siparişin Ödeme sayfasından gönderilir.

### Bildirimler (P1-24)

- Son 14 günün siparişleri, havale bildirimleri, cevap bekleyen mesajları ve ürün yorumları tek listededir. Ayrı kayıt tutulmaz; yalnız kişinin nereye kadar baktığı saklanır.
- Kart ödemesi tamamlanmamış sipariş bildirim olmaz. Liste ne olduğunu, "Brain önerileri" ne yapılacağını söyler.
- Telefona düşen bildirim henüz yoktur.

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
| `includes/store-app-refund.php` | İade: ne kadar, hangi ürün, para nasıl döner |
| `includes/store-app-notices.php` | Bildirimler |
| `includes/store-app-phone.php` | Telefona bildirim: cihazlar, şifreleme, gönderme, ana ekran simgesi |
| `includes/store-app-options.php` | Beden ve renk: seçenekleri kurma, değiştirme, kaldırma |
| `includes/store-app-brain.php` | Brain: cümleyi anlama, cevap, onaylanan değişiklik |
| `includes/store-app-account.php`, `store-app/account.php` | Mağazayı Codela hesabına ekleme onayı ve codela.dev'in sorusuna cevap ([merkez.md](merkez.md)) |
| `includes/store-app-goods.php`, `store-app/assets/goods.js` | Ürün türü, indirilecek dosyalar, Google görünümü, kargosuz sepetin ödeme sayfası |
| `modules/growth/basket-rules/`, `includes/store-app-rules.php`, `store-app/assets/rules.js` | Sepet kuralları: hesabı, kapıları, sayfaları |
| `store-app/assets/ideas.js` | Ne satacağımı bulalım: sorular ve fikirler |
| `includes/store-app-history.php`, `includes/store-app-jobs.php`, `store-app/assets/history.js` | Değişiklik geçmişi ve Brain'in bitirdiği işler |
| `includes/store-app-contents.php`, `store-app/assets/contents.js` | Sayfa ve blog yazıları |
| `includes/store-app-figures.php`, `store-app/assets/figures.js` | Dönüşüm hunisi, kârlılık, Excel |
| `modules/growth/visitor-count/`, `modules/finance/profit/` | Ziyaretçi sayacı; satıştan kalanın hesabı |
| `store-app/assets/xlsx.js` | Excel dosyası yazma |
| `includes/store-app-tune.php`, `store-app/assets/tune.js` | Modül ayarları: kapısı, sayfaları |
| `modules/kvkk/class-etbis.php` | ETBİS linki: okuma, hatırlatma, mağazanın altındaki bağlantı |
| `modules/shipping/cargo-tracking/class-parcels.php` | Parçalı kargo: paketler, kalan ürünler, müşteriye e-posta |
| `modules/growth/back-in-stock/` | Stok gelince haber: ürün sayfasındaki kutu, bekleyenler, tek seferlik e-posta |
| `modules/shipping/store-pickup/` | Mağazadan teslim: ödeme sayfasındaki seçenek, sipariş durumu, müşteriye e-posta |
| `includes/store-app-link.php` | Ödeme linki: ürün listesi ve linkin mağazada açılması |
| `includes/store-app-people.php` | Mesajlar (destek modülünün talepleri) ve Müşteriler |
| `includes/store-app-money.php` | Ödeme yöntemleri, havale hesapları, kargo ücreti, satıcı bilgileri |
| `store-app/shell.php` | Sayfanın kendisi: header, menüler, zemin. Codela Nokta ile ortak |
| `includes/store-app-reviews.php`, `store-app/assets/reviews.js` | Yorumlar |
| `includes/store-app-new.php`, `store-app/assets/new.js` | Yeni sipariş |
| `includes/store-app-carts.php`, `store-app/assets/carts.js` | Sepette kalanlar |
| `includes/store-app-team.php`, `store-app/assets/team.js` | Ekip ve yetkiler: görevler, kapılar, davet |
| `includes/store-app-connections.php`, `includes/views/connection.php`, `store-app/assets/parts.js` | Firma bağlayan modüllerin çekirdekle buluştuğu yer: açma, kapama, yükleme, WordPress ekranı, panele gelen sayfalar |
| `modules/checkout/card-payment/` | Kartla ödeme (iyzico, PayTR): bağlantı, ödeme sayfası, ödemenin siparişe yazılması, karta iade |
| `modules/product-import/` | Ürünlerini getir: Shopier, Excel ve CSV; dosyayı okuyan `panel/sheet.js` |
| `modules/shipping/cargo-label/` | Kargo barkodu (Geliver), toplu barkod, iade kargosu |
| `modules/finance/e-invoice/` | Fatura firmaları, "Faturayı kes", toplu fatura |
| `modules/marketplaces/` | Pazaryeri siparişleri, stok eşitleme, kargo etiketi |
| `modules/measurement/` | Reklam ve ölçüm, çerez izni, Google Merchant ürün listesi |
| `modules/notifications/sms/` | SMS modülü; `class-netgsm.php` ve `panel/sms.js` Netgsm bağlantısı ve müşteriye giden haberler |
| `store-app/assets/soon.js` | Bağlantılar listesi ve henüz çalışmayanların sayfaları |
| `includes/store-app-bill.php`, `store-app/assets/bill.js` | Fatura bilgileri ve PDF |
| `includes/store-app-edit.php`, `store-app/assets/edit.js` | Siparişi düzenle |
| `store-app/assets/machine.js` | Adresler, geçişler, dokunuşlar, görünüm. Codela Nokta ile ortak |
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
| 3 | Codela Nokta paneli (P1-16) | codela.dev'de, kapalı gelir; ayrı belge: [merkez.md](merkez.md) |
| 4 | Üyelik ve deneme mağazası, hosting ve alan adı bağlantısı | Sırada, tek tek |

Henüz olmayanlar: otomatik e-Fatura, kargo barkodu. "Brain önerileri" şimdilik kurallıdır: hazırlanacak ve ödeme bekleyen siparişler, azalan ve tükenen stok.
