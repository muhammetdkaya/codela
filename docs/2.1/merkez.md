# Codela Merkez paneli (P1-16)

Güncelleme: 28 Aralık 2026. Müşterinin Codela hesabı: `codela.dev/merkez/`. Kendi eklentisidir (`codela-merkez/`, P1-62), yalnız codela.dev'de kuruludur; müşteri mağazalarında, Codela'nın modül listesinde ve paketlerde yoktur. WordPress › Eklentiler'den açılır kapanır.

## Kararlar

1. **Önce panel, sonra bağlantılar** (Muhammet, 27 Aralık 2026). Mağaza, hosting ve alan adı bilgilerini Codela ekibi elle yazar. Bir firma bağlanınca aynı alanları o doldurur.
2. **Codela para almaz.** Hosting ve alan adı hesabı müşterinin adınadır; ödeme firmanın kendi sayfasında yapılır. Panelde yalnız yenileme tarihi, yaklaşık ücret ve firma hesabına giden link durur.
3. **Bilinmeyen gösterilmez.** Yazılmamış satır görünmez. Puan veya tahmini ölçüm yoktur; mağazanın durumu gerçekten açılarak bakılır.
4. **Tek uygulama, iki görünüm.** Müşteri kendi mağazasını, site yöneticisi hepsini görür. Bilgileri yalnız ekip değiştirir.
5. **Mağaza paneliyle aynı görünüm ve işleyiş.** Sayfa kabuğu, bileşenler ve `machine.js` ortaktır; Merkez yalnız kendi sayfalarını getirir.

## Ayrı eklenti (P1-62)

- **Codela Commerce Toolkit ister** (`Requires Plugins`). Sayfa kabuğunu, düğmeleri, fotoğraf işlemeyi ve hata kodlarını mağaza panelinden alır; böylece ikisi hep aynı görünür. Öteki her şey `codela-merkez/` içindedir. Codela'da Merkez'e ait tek şey, siteyi hesaba bağlayan onaydır (`includes/store-app-account.php`).
- **codela.dev'e nasıl gider:** dağıtım hesabı yalnız Codela'nın klasörüne yazabilir. Bu yüzden kod Codela'nın sürümüyle birlikte `companions/codela-merkez/` altında gider; `plugins/codela-merkez/codela-merkez.php` tek satırla oraya bağlanır. İki eklenti hep aynı sürümden çalışır. Başka bir siteye kurulacaksa `codela-merkez/` klasörü olduğu gibi eklentidir.
- **Geçiş bitti:** codela.dev 28 Aralık 2026'da taşındı, geçişi yapan modül silindi. `plugins/codela-merkez/codela-merkez.php` kaybolursa yeniden yazılır: `codela-merkez/codela-merkez.php` dosyasının başlığı ve altında `require_once CODELA_PLUGIN_DIR . 'companions/codela-merkez/codela-merkez.php';` satırı. P1-62'den önceki bir sürüme geri dönülürse Merkez, Codela › Modüller'den yeniden açılır.
- Kayıtlar, adresler ve ayarlar aynı adlarla durur; taşınınca hiçbir şey değişmez. Eklenti silinse de kayıtlar silinmez.
- Deneme mağazalarında çalışmaz.

## Kayıtlar ve yetki

- `cdl_shop`: mağaza. Sahibi bir üyedir. Adres, durum (hazırlanıyor, açık, kapalı), hosting ve alan adı bilgileri tek kayıttadır.
- `cdl_shop_talk`: destek konuşması. Her mesaj ayrı satırdır; aynı anda yazılan iki mesaj birbirini silmez.
- İki tür de sitede, aramada, REST listelerinde ve wp-admin menüsünde görünmez. Okuma yalnız `codela/v1/merkez/*` üzerinden, sahibine veya ekibe açıktır. Başkasının kaydı "bulunamadı" döner.
- Üyeliği olmayan müşteri için ekip, adını da yazarak üyelik açar. Şifreyi kimse bilmez; WooCommerce müşteriye şifre belirleme linki gönderir.
- Destek e-postası yalnız "yeni mesaj var" der, mesajın kendisini taşımaz.
- Girişten sonra site her zaman Hesabım'a döndüğü için, Merkez'den gelen kişinin yolu 15 dakikalık bir çerezde tutulur ve kaldığı sayfaya dönülür. Site yöneticisi, başka bir yoldan gelmediyse girişten sonra Merkez'de başlar (P1-96).

## Mağaza durumu

Mağaza sayfası açılınca, son bakış 10 dakikadan eskiyse mağazanın ana sayfası bir ziyaretçi gibi açılır: cevap verip vermediği, süresi ve güvenlik sertifikasının bitişi yazılır. Aynı mağazaya dakikada birden çok bakılmaz.

Açık mağazalara ayrıca saatte bir bakılır (`Care::watch`). Açılmazsa iki saniye sonra bir daha denenir. Çalışma süresi yalnız bu saatlik ölçümlerden, son 30 gün için hesaplanır; bir günlük ölçüm birikmeden gösterilmez.

## Sahibine haber ve sahibinin kararları (P1-28)

- **Bildirimler:** yaklaşan yenileme (30, 7 ve 0 gün), açılmayan mağaza, iki haftadan az kalan sertifika, bitmek üzere olan deneme, Codela'nın cevabı ve girişi. Ayrı kayıt tutulmaz, var olan bilgilerden okunur; yalnız kişinin en son ne zaman baktığı saklanır.
- **Yenileme e-postası:** 30 ve 7 gün önce, her tarih için birer kez, 09.00–20.00 arasında gider. Müşteri Ayarlar'dan kapatır. Deneme mağazasının silinme haberi bundan ayrıdır ve kapatılmaz.
- **“Codela girebilsin”:** iznini yalnız mağazanın sahibi verir, 7 gün sonra kendiliğinden kapanır. Deneme mağazasında ekip ancak bu izinle girer; izin kapanınca içerideki oturum da biter ve sahibi girişi bildirimlerinde görür. Kendi hostingindeki mağazada izin şimdilik yalnız kayıttır, ekip görür.
- **“Mağazamı kapat”:** denemede hemen kapanır, 30 gün saklanır, deneme günleri bitene kadar yeniden açılır. Kendi hostingindeki mağazada kapatma isteği destek konuşması olarak ekibe gelir.
- **“Bilgilerimi indir”:** Merkez'in kişi hakkında tuttuğu her şey tek sayfada iner. Aynı bilgiler WordPress'in kişisel veri dışa aktarma ve silme araçlarına bağlıdır; silmede konuşmalar ve deneme mağazaları gider, kendi hostingindeki mağazanın kaydı kalır ve ekibe söylenir.
- **Konuşmaya fotoğraf (P1-32):** iki taraf da gönderir, her fotoğraf ayrı bir mesajdır. Sunucu fotoğrafı yeniden çizer (konum ve telefon bilgisi düşer), mühürleyip `uploads/codela-merkez-photos` içine yazar; adresi bilen de açamaz, yalnız konuşmanın iki tarafı `/merkez/foto/…` üzerinden görür. Konuşma silinince fotoğraf da silinir. Konuşma başına en çok 40.
- Yedek sıklığı hosting bilgilerine ekip tarafından yazılır.

## Deneme mağazası (P1-17)

Üye mağazasının adını yazar, birkaç saniye sonra kendi panelindedir. Karar (Muhammet, 27 Aralık 2026): deneme mağazaları ayrı sunucuda değil, codela.dev'in içinde durur.

**Nasıl çalışır**

- Mağazalar `codela.dev/deneme/<mağaza>/` adresindedir. WordPress, WooCommerce, Codela ve tema dosyaları codela.dev'in kendisidir; ikinci kez güncellenecek bir şey yoktur. Her mağazanın yalnız tabloları (`cdt<kayıt>_`), klasörü ve anahtarları ayrıdır.
- Önce dört **örnek mağaza** kurulur: Giyim, Ev, Kozmetik ve Diğer. Her biri, ekipten biri o türü ilk seçtiğinde kendiliğinden hazırlanır; hepsini yenilemek için Merkez › Ayarlar › Deneme mağazaları. Üyeler yalnız hazır olan türleri görür. Açılan her mağaza seçilen örneğin kopyasıdır: tablolar kopyalanır, adresler değiştirilir, tek hesap üyenin olur. Örnekleri kimse gezemez. Ev ürünleri eklentinin kendi şablonundan, öteki üçü `trial/samples/*.json` ve `trial/pictures/` klasöründen gelir.
- `codela-merkez/trial/` içindeki dosyaları Merkez `/deneme/` klasörüne yazar ve Codela güncellenince yeniler: `door.php` (hangi mağaza istendiğini söyleyip WordPress'i yükler), `rules.php` (her mağazada geçerli kurallar), `visitor.php` (görme linki), `build.php` (örneği kurar), `database.php` (kaydı ve veritabanı bilgisini okur). Dosyalar elle düzenlenmez.

**Açılış sahnesi (P1-19).** Mağazası olmayan üye Merkez'de tek bir tabela görür. Adını yazınca tabela yanar; “Mağazamı aç”a basınca dükkân iner, mağaza o sırada gerçekten kurulur, kapı açılır ve panele girilir. Görseller Codela'nın kendi üretimidir. Addan sonra “Vitrinine ne koyalım?” sorulur (P1-22): Giyim, Ev, Kozmetik ya da Diğer. Seçilen tür vitrinde hemen yanar, mağaza da o türün ürünleri, kategorileri ve yazılarıyla açılır. Tabelaya dokunmak adı yeniden yazdırır. Panel ilk gün boş grafik göstermez: mağazanın kendisi ve tek iş, “Ürün ekle”.

**Kurallar**

1. **Mağazaya yalnız sahibi, izin verirse Codela ekibi girer.** Şifre yoktur; giriş Merkez'den, bir dakika geçerli ve tek kullanımlık bir geçişle olur. Site yöneticisinin oturumu da mağazayı açmaz.
2. **WordPress yönetimi yoktur.** Yalnız mağaza sayfaları, `/panel/` ve onların istekleri çalışır. Hesap mağaza sahibi rolündedir, mağazada yönetici hesabı bulunmaz.
3. **Kod yazılamaz.** Bütün mağazalar codela.dev ile aynı adreste olduğu için hiçbir alana betik kaydedilmez, eklenti ve tema kurulmaz.
4. **Dışarı bir şey çıkmaz.** E-posta yalnız sahibinin Codela hesabına gider (günde en çok 60), başka sunucuya istek yapılmaz, kartla ödeme yoktur. Ödeme yöntemi seçilene kadar “Deneme siparişi” görünür; para alınmaz.
5. **14 gün sonra yalnız bakılır**, 30 gün daha saklanır, sonra silinir. Bitmeden ve silinmeden 7 gün ve 1 gün önce e-posta gider. Son haber verilmeden hiçbir mağaza silinmez.
6. **Kim açar:** ilk hali yalnız Codela ekibi. Yönetici istediği kadar mağaza açar ve menüsünden siler. “Üye olan herkes” seçilince her üyenin bir mağazası olur. Aynı anda en çok 20 deneme.

**Görme linki ve “Ben alırım” (P1-21)**

- Sahibi panelde Deneme sayfasından linki açar, telefonunun paylaş penceresiyle gönderir ve aynı yerden kapatır. Kapanan link bir daha çalışmaz, yenisi farklıdır. Deneme bitince link de biter.
- Linki açan mağazayı gezer ve arama yapar. Sepet, ödeme, hesap ve formlar kapalıdır. Her sayfanın altında deneme mağazası olduğu yazar.
- Ürün sayfasında sepet yerine “Ben alırım” vardır. Para alınmaz, ad veya e-posta sorulmaz. Kişi yalnız kendi çerezindeki rastgele bir numaradır; aynı kişi bir ürünü bir kez sayar. Panel hangi ürünü kaç kişinin istediğini gösterir.
- Kurallar `trial/visitor.php` dosyasındadır. Prototipteki “açılınca haber ver” e-postası henüz yoktur; kişisel veri topladığı için aydınlatma metniyle birlikte gelir.

**“Mağazamı aç” (P1-23)**

- Panelin ilk sayfasındaki satırdan açılır: alan adı (yeni alınır ya da zaten vardır), hosting paketi ya da müşterinin kendi hostingi, ilk yılın yaklaşık ücreti. Süresi dolan denemede de çalışır.
- Şimdilik **örnek görünümdür** ve yalnız Codela ekibinin mağazalarında çıkar; Merkez, sahibini içeri alırken kayda `team` yazar. Ödeme alınmaz, alan adı sorgulanmaz, mağaza taşınmaz; sayfalar bunu söyler. “Baştan al” seçimlere döndürür.
- “Mağazan kuruluyor” sayfasındaki dört adım gerçektir: kendi ürünü, satıcı bilgileri, kargo ücreti, ödeme yöntemi. Durumları mağazanın ayarlarından okunur.
- Fiyatlar WordPress.com'un yıllık paketlerinin yuvarlanmış lira karşılığıdır ve `trial/plan.php` içindedir; gerçek satıştan önce yenilenir.
- Yalnız deneme mağazasında olan panel sayfaları `trial/panel.js` ve `panel.css` dosyalarındadır, müşteri paketine girmez. Panel bunları `codela_store_app_page` ve `codela_store_app_home` filtreleriyle alır; başka mağazada yerinde boş `own.js` durur.

Kabul testi: `tools/test-merkez-trials.py` (kapı, yetki, süre sonu ve silme dahil).

**Herkese açmadan önce:** sahte üyeliğe karşı e-posta doğrulaması, aydınlatma metni ve yer sağlayıcı bildirimi (hukukçu).

## WordPress sitem var (P1-55)

- "Mağazanı aç" sayfasının altında; mağazası olan üye için Ayarlar'da. Deneme mağazası açabilen herkes kullanır (`Links::may()`), hesap başına en çok 5 site.
- **Dışarıdan bakış** (`class-links.php`): adres ziyaretçi gibi açılır, WordPress kendi veri kapısını söyler, oradan WooCommerce ve Codela'nın olup olmadığı okunur. Üyenin yazdığı adrese yalnız `wp_safe_remote_*` ile çıkılır; site kendisi hakkında ancak aynı alan adını (www dahil) söyleyebilir. On dakikada en çok 15 bakış.
- Eksik olan, sitenin kendi eklenti sayfasında eklenir. Codela sitede ne eksik gördüğünü kendisi söyler (`codela/v1/account`): WooCommerce yok, kapalı ya da 9.0'dan eski; kalıcı bağlantılar kapalı; `/panel/` adresinde sayfa var.
- **Onay:** üye 15 dakikalık, bir kez geçen bir anahtarla kendi sitesinin yönetimine gider. Yönetici "Ekle" deyince panel açılır ve anahtarın özeti sitede saklanır. Üye geri dönünce Merkez siteye sorar; site anahtarı tanırsa mağaza kaydı açılır. Site codela.dev'e hiçbir şey göndermez.
- Eklenen mağazanın hostingi ve alan adı bizim işimiz değildir, bu satırlar görünmez. "Hesabımdan çıkar" yalnız Merkez'deki kaydı kaldırır. Ekip hosting bilgisini yazarsa mağaza ötekiler gibi olur.
- Yeni kurulan Codela'da bütün modüller kapalı gelir; sitedeki eklentilerle iki kez aynı iş yapılmaz.
- Yalnız alan adının ana adresindeki siteler eklenir; `site.com/magaza` gibi klasördekiler eklenmez.

## Ürün mü, hizmet mi (P1-100)

- Adın yazıldığı ekranda iki seçenek vardır; "Ürün satıyorum" seçili gelir ve deneme akışı değişmez. "Hizmet veriyorum" seçilince aynı tabelaya işletmenin adı yazılır, deneme yerine teklif istenir (`merkez/ask`, `Shops::ask()`).
- İstek bir site kaydıdır: `service` işaretli, hazırlanıyor, adresi yok. Ekibe destek konuşması olarak da düşer, cevap oradan verilir. Deneme açabilen herkes isteyebilir; üyelik metni aynı biçimde kabul edilir.
- Tür kişide değil sitededir, çünkü bir kişinin ikisi de olabilir. Ekip Bilgiler sayfasından değiştirir. Eski kayıtlarda işaret yoktur, mağaza sayılır.
- Üye, hazırlık başlamadan (adres ya da firma yazılmadan) isteğini geri alabilir ve yeniden seçer (`Shops::wished()`).
- **Siteye geçişi:** isteği bekleyen üye sitesini "WordPress sitem var" ile eklerken tür linkle gider (`tur=hizmet`). Sitenin yöneticisi onay sayfasında "Hizmet veriyor" ya da "Ürün satıyor" der; panel ancak bu onayla Talepler görünümüne geçer. Site hizmet veriyorsa bekleyen istek kaydına bağlanır. Başka yoldan kurulan sitede tür hâlâ Teknik ayarlar › "Site ne yapıyor" ile seçilir.

## Nasıl başlamak istersin? (P1-63)

- Vitrin seçilip "Mağazamı aç"a basılınca mağaza hemen kurulmaya başlar, o sırada bu soru gelir. Cevap (`yeni`, `getir`) geçiş linkine `ac` diye eklenir; kapı (`trial/rules.php`) yalnız bu iki sayfayı tanır.
- Geçiş linki bir dakikalıktır. Üye daha uzun düşünürse yenisi istenir.

## Üyelik metinleri (P1-60)

- Ayarlar › Deneme mağazaları › Üyelik metinleri. Üyelik sözleşmesi ve aydınlatma metni sitede birer sayfadır, ekip burada seçer. **İkisi de yayında olmadan mağazayı yalnız ekip açar**; biri yayından kalkarsa üyelere yeniden kapanır (`Trials::for_members()`).
- Üye mağaza açarken ya da sitesini eklerken düğmenin altında metinlerin linkini görür. O anda sözleşmenin hangi hâlini kabul ettiği (sayfa, değişme tarihi, saat) üyede saklanır ve "Bilgilerimi indir"de yazar.
- Metinleri hukukçu yazar; sessiz kabul yerine işaretli kutu isterse `open.js` içindeki `terms()` değişir.

## Henüz olmayanlar

Denemenin satışa açılması (ekranları var, hostinge kopyalama ve ödeme yok), ödeme linki ve hosting bağlantısı, alan adı alma, yedek listesi ve geri yükleme, uzaktan güncelleme, mağazanın bütün verisini Merkez'den indirme.
