# Codela Nokta (P1-16)

Güncelleme: 2 Ocak 2027. codela.dev'in açılışı ve müşterinin Codela hesabı: `codela.dev/nokta/`. Kendi eklentisidir (`codela-merkez/`, P1-62), yalnız codela.dev'de kuruludur; müşteri mağazalarında, Codela'nın modül listesinde ve paketlerde yoktur. WordPress › Eklentiler'den açılır kapanır.

## Kararlar

1. **Önce panel, sonra bağlantılar** (Muhammet, 27 Aralık 2026). Mağaza, hosting ve alan adı bilgilerini Codela ekibi elle yazar. Bir firma bağlanınca aynı alanları o doldurur.
2. **Codela para almaz.** Hosting ve alan adı hesabı müşterinin adınadır; ödeme firmanın kendi sayfasında yapılır. Panelde yalnız yenileme tarihi, yaklaşık ücret ve firma hesabına giden link durur.
3. **Bilinmeyen gösterilmez.** Yazılmamış satır görünmez. Puan veya tahmini ölçüm yoktur; mağazanın durumu gerçekten açılarak bakılır.
4. **Tek uygulama, iki görünüm.** Müşteri kendi mağazasını, site yöneticisi hepsini görür. Bilgileri yalnız ekip değiştirir.
5. **Mağaza paneliyle aynı görünüm ve işleyiş.** Sayfa kabuğu, bileşenler ve `machine.js` ortaktır; Nokta yalnız kendi sayfalarını getirir.

## İki panel (P1-106)

codela.dev'de ekibin iki paneli vardır: **Codela Nokta** müşterilerin siteleri, **codela.dev** (`/panel/`) sitenin kendi paneli. İkisinin sol menüsü aynı iki satırla başlar; biri işaretlidir, ötekine dokununca oraya geçilir. Başka yerde geçiş düğmesi yoktur. Üye bunu görmez, onun tek yeri Nokta'dır; mağazasının paneline oradan girer. Satırları `Plugin::places()` verir, kabuk çizer (`places`).

## Adı (P1-101)

Eklentinin adı 2 Ocak 2027'de Codela Merkez'den **Codela Nokta**'ya döndü; ad, logodaki amber noktadan gelir (Muhammet "merkez olmasın, kompakt bir isim" istedi). Görünen her yer ve adres (`/nokta/`) yenidir. Eski `/merkez/…` adresleri aynı sayfaya yönlenir. Site onlara bağlı olduğu için şunlar eski adıyla kalır ve değiştirilmez: `codela-merkez/` klasörü, `Codela\Merkez` ad alanı, `codela/v1/merkez/*` yolları, `codela_merkez_*` ayarları, çerez ve tablolar. `plugins/codela-merkez/codela-merkez.php` sitede elle durur; WordPress'in eklenti listesindeki adı `all_plugins` süzgeci yazar.

## Açılış (P1-101)

codela.dev'in ana sayfası. Kodu yalnız bu eklentidedir: temada ve müşteri paketlerinde yoktur. Ajans şablonu ve ana sayfanın kendisi olduğu gibi durur; başka şablon seçilince geri gelir.

1. **Sitenin kendi sayfasıdır (P1-107).** Başlık, menü, giriş ve sayfalar arası geçiş temanındır; öteki sayfalarla birebir aynıdır. Açılış yalnız başlıkla sayfa sonu arasına kendi içeriğini koyar. Bu parçaların ikincisi yazılmaz: eksik bir şey varsa temada düzeltilir.
2. **Sıra:** e-ticaret mi kurumsal mı → tasarım → giriş → tabela (`/nokta/ac/<tasarım>/`) → panel. Hiçbir ekran kendiliğinden ilerlemez. Işık yalnız karar anında artar. Telefonun geri hareketi bir adım geri götürür, sayfa yeniden yüklenmez.
3. **Renk tektir:** zemin sitenin koyu zemini (`Plugin::GROUND`), dokunulan her şey başlıktaki düğmelerin antrasiti. Tabela da aynı zemindedir. Nokta ve codela.dev'in kendi paneli, kişi başka bir görünüm seçmediyse koyu açılır. Müşteri mağazalarının panelinde bu kural yoktur.
4. **Tasarım seçme:** listede resim ve tek kelime (Giyim, Ev, Mimarlık) vardır; ad ve slogan yazmaz. Dokununca yalnız kapak büyür, içinde aşağı kayan sayfa yoktur, yana kaydırınca sonraki gelir. İki düğme: “Ön izle” ve “Bu tasarımı seç”.
5. **Tasarımlar gerçektir.** Sekiz mağaza tasarımı; her biri tür, temanın stili (Klasik ya da Modern) ve mağazanın ilk görselidir (`class-designs.php`). Seçilen neyse açılan mağaza odur. Yalnız gerçekten açılabilen türler gösterilir.
6. **Ön izleme (P1-108)** yeni sekmede gerçek mağazayı açar: `/deneme/onizle-<tasarım>/`. Hazır örnek mağaza, seçilen tasarımla çizilir; ayrı tablosu ve fotoğrafı yoktur. Herkes gezer, kimse giriş yapmaz. Hiçbir şey yazılmaz: veritabanını değiştirecek her sorgu durdurulur (`trial/show.php`). Sepet düğmesi durur ama “Ön izlemede alışveriş kapalı” der. Sayfanın sonunda “Bu tasarımı seç” vardır. Arama motorlarına kapalıdır. Örnek yenilenirken ön izleme kalkar, bitince kendiliğinden gelir. Alt alan adı seçilmedi: hız kazandırmaz, her biri için DNS ve sertifika ister.
7. **Kurumsal örneklerden** yalnız “Ajans” gerçektir ve ön izlemesi sitenin ajans ana sayfasıdır (`/?acilis=ajans`). Öteki dördü konuşmaya başlamak içindir; gerçek şablonları olmadığı için “Ön izle” düğmeleri yoktur. Kategoriye göre yenileri ileride eklenir (Muhammet, 2 Ocak 2027).
8. **Giriş temanın hazır girişidir** (e-posta, Google, yüz tanıma, PIN), pencere olarak değil sayfanın içinde durur: üstte logo, altında seçilen tasarım, sonra giriş kutusu. Başlıktaki giriş simgesi de aynı ekrana gelir. Seçim sunucunun bıraktığı izle saklanır (`Plugin::remember()`), hangi yoldan girilirse girilsin aynı tasarıma dönülür.
9. **Bir şablondur (P1-103).** Ayarlar › Şablon listesinde ajans şablonunun yanında “Codela açılışı” adıyla durur; WordPress'teki Şablonlar sayfasında da vardır. Seçilince codela.dev'in ana sayfası açılıştır; seçilmeyince kimse görmez, ekip de. Giriş yapmış ekip ve sitesi olan üye ana sayfaya gelince doğrudan Nokta'ya geçer, yeniden site kurmaya çağrılmaz (P1-104). Sitesi olmayan üye tasarım seçmeye devam eder. Başka şablon seçilince kalkar. Hiçbir sayfaya ve menüye dokunmaz. Seçmeden bakmak için şablonun “Önizle” linki vardır; linki olan herkes bakar, aramaya kapalıdır.
10. **Açılmayan kapı söz verilmez, seçim de kaybolmaz.** Üyeler henüz mağaza açamıyorsa (üyelik metinleri + “Üye olan herkes”) ücretsiz deneme yazmaz. Seçen kişi yine girer, tabelaya adını yazar; isteği ve seçtiği tasarımın adı ekibe Destek konuşması olarak gelir (`Shops::ask()`). Hazır olunca aynı düğme kendiliğinden mağaza açar. Ekip her zaman açabilir.
11. **Çıkış:** Nokta'da ve panelde sol menünün en altında ve Ayarlar'ın sonunda durur. Çıkan kişi açılışın giriş ekranına düşer (`/?giris=1`). Hesabım'dan giren ekip ve sitesi olan üye de Nokta'da başlar.
12. Dosyalar: `class-front.php`, `front/page.php`, `assets/front.js`, `assets/front.css`, `assets/front/` (Codela'nın kendi görselleri, küçük ve sakin renkte), `class-designs.php`, `trial/show.php`.

## Ayrı eklenti (P1-62)

- **Codela Commerce Toolkit ister** (`Requires Plugins`). Sayfa kabuğunu, düğmeleri, fotoğraf işlemeyi ve hata kodlarını mağaza panelinden alır; böylece ikisi hep aynı görünür. Öteki her şey `codela-merkez/` içindedir. Codela'da Nokta'ya ait tek şey, siteyi hesaba bağlayan onaydır (`includes/store-app-account.php`).
- **codela.dev'e nasıl gider:** dağıtım hesabı yalnız Codela'nın klasörüne yazabilir. Bu yüzden kod Codela'nın sürümüyle birlikte `companions/codela-merkez/` altında gider; `plugins/codela-merkez/codela-merkez.php` tek satırla oraya bağlanır. İki eklenti hep aynı sürümden çalışır. Başka bir siteye kurulacaksa `codela-merkez/` klasörü olduğu gibi eklentidir.
- **Geçiş bitti:** codela.dev 28 Aralık 2026'da taşındı, geçişi yapan modül silindi. `plugins/codela-merkez/codela-merkez.php` kaybolursa yeniden yazılır: `codela-merkez/codela-merkez.php` dosyasının başlığı ve altında `require_once CODELA_PLUGIN_DIR . 'companions/codela-merkez/codela-merkez.php';` satırı. P1-62'den önceki bir sürüme geri dönülürse Nokta, Codela › Modüller'den yeniden açılır.
- Kayıtlar, adresler ve ayarlar aynı adlarla durur; taşınınca hiçbir şey değişmez. Eklenti silinse de kayıtlar silinmez.
- Deneme mağazalarında çalışmaz.

## Kayıtlar ve yetki

- `cdl_shop`: mağaza. Sahibi bir üyedir. Adres, durum (hazırlanıyor, açık, kapalı), hosting ve alan adı bilgileri tek kayıttadır.
- `cdl_shop_talk`: destek konuşması. Her mesaj ayrı satırdır; aynı anda yazılan iki mesaj birbirini silmez.
- İki tür de sitede, aramada, REST listelerinde ve wp-admin menüsünde görünmez. Okuma yalnız `codela/v1/merkez/*` üzerinden, sahibine veya ekibe açıktır. Başkasının kaydı "bulunamadı" döner.
- Üyeliği olmayan müşteri için ekip, adını da yazarak üyelik açar. Şifreyi kimse bilmez; WooCommerce müşteriye şifre belirleme linki gönderir.
- Destek e-postası yalnız "yeni mesaj var" der, mesajın kendisini taşımaz.
- Girişten sonra site her zaman Hesabım'a döndüğü için, Nokta'dan gelen kişinin yolu 15 dakikalık bir çerezde tutulur ve kaldığı sayfaya dönülür. Site yöneticisi, başka bir yoldan gelmediyse girişten sonra Nokta'da başlar (P1-96).

## Mağaza durumu

Mağaza sayfası açılınca, son bakış 10 dakikadan eskiyse mağazanın ana sayfası bir ziyaretçi gibi açılır: cevap verip vermediği, süresi ve güvenlik sertifikasının bitişi yazılır. Aynı mağazaya dakikada birden çok bakılmaz.

Açık mağazalara ayrıca saatte bir bakılır (`Care::watch`). Açılmazsa iki saniye sonra bir daha denenir. Çalışma süresi yalnız bu saatlik ölçümlerden, son 30 gün için hesaplanır; bir günlük ölçüm birikmeden gösterilmez.

## Sahibine haber ve sahibinin kararları (P1-28)

- **Bildirimler:** yaklaşan yenileme (30, 7 ve 0 gün), açılmayan mağaza, iki haftadan az kalan sertifika, bitmek üzere olan deneme, Codela'nın cevabı ve girişi. Ayrı kayıt tutulmaz, var olan bilgilerden okunur; yalnız kişinin en son ne zaman baktığı saklanır.
- **Yenileme e-postası:** 30 ve 7 gün önce, her tarih için birer kez, 09.00–20.00 arasında gider. Müşteri Ayarlar'dan kapatır. Deneme mağazasının silinme haberi bundan ayrıdır ve kapatılmaz.
- **“Codela girebilsin”:** iznini yalnız mağazanın sahibi verir, 7 gün sonra kendiliğinden kapanır. Deneme mağazasında ekip ancak bu izinle girer; izin kapanınca içerideki oturum da biter ve sahibi girişi bildirimlerinde görür. Kendi hostingindeki mağazada izin şimdilik yalnız kayıttır, ekip görür.
- **“Mağazamı kapat”:** denemede hemen kapanır, 30 gün saklanır, deneme günleri bitene kadar yeniden açılır. Kendi hostingindeki mağazada kapatma isteği destek konuşması olarak ekibe gelir.
- **“Bilgilerimi indir”:** Nokta'nın kişi hakkında tuttuğu her şey tek sayfada iner. Aynı bilgiler WordPress'in kişisel veri dışa aktarma ve silme araçlarına bağlıdır; silmede konuşmalar ve deneme mağazaları gider, kendi hostingindeki mağazanın kaydı kalır ve ekibe söylenir.
- **Konuşmaya fotoğraf (P1-32):** iki taraf da gönderir, her fotoğraf ayrı bir mesajdır. Sunucu fotoğrafı yeniden çizer (konum ve telefon bilgisi düşer), mühürleyip `uploads/codela-merkez-photos` içine yazar; adresi bilen de açamaz, yalnız konuşmanın iki tarafı `/nokta/foto/…` üzerinden görür. Konuşma silinince fotoğraf da silinir. Konuşma başına en çok 40.
- Yedek sıklığı hosting bilgilerine ekip tarafından yazılır.

## Deneme mağazası (P1-17)

Üye mağazasının adını yazar, birkaç saniye sonra kendi panelindedir. Karar (Muhammet, 27 Aralık 2026): deneme mağazaları ayrı sunucuda değil, codela.dev'in içinde durur.

**Nasıl çalışır**

- Mağazalar `codela.dev/deneme/<mağaza>/` adresindedir. WordPress, WooCommerce, Codela ve tema dosyaları codela.dev'in kendisidir; ikinci kez güncellenecek bir şey yoktur. Her mağazanın yalnız tabloları (`cdt<kayıt>_`), klasörü ve anahtarları ayrıdır.
- Önce dört **örnek mağaza** kurulur: Giyim, Ev, Kozmetik ve Diğer. Her biri, ekipten biri o türü ilk seçtiğinde kendiliğinden hazırlanır; hepsini yenilemek için Nokta › Ayarlar › Deneme mağazaları. Üyeler yalnız hazır olan türleri görür. Açılan her mağaza seçilen örneğin kopyasıdır: tablolar kopyalanır, adresler değiştirilir, tek hesap üyenin olur. Örnekleri kimse gezemez. Ev ürünleri eklentinin kendi şablonundan, öteki üçü `trial/samples/*.json` ve `trial/pictures/` klasöründen gelir.
- `codela-merkez/trial/` içindeki dosyaları Nokta `/deneme/` klasörüne yazar ve Codela güncellenince yeniler: `door.php` (hangi mağaza istendiğini söyleyip WordPress'i yükler), `rules.php` (her mağazada geçerli kurallar), `visitor.php` (görme linki), `build.php` (örneği kurar), `database.php` (kaydı ve veritabanı bilgisini okur). Dosyalar elle düzenlenmez.

**Açılış sahnesi (P1-19).** Mağazası olmayan üye Nokta'da tek bir tabela görür. Adını yazınca tabela yanar; “Mağazamı aç”a basınca dükkân iner, mağaza o sırada gerçekten kurulur, kapı açılır ve panele girilir. Görseller Codela'nın kendi üretimidir. Addan sonra “Vitrinine ne koyalım?” sorulur (P1-22): Giyim, Ev, Kozmetik ya da Diğer. Seçilen tür vitrinde hemen yanar, mağaza da o türün ürünleri, kategorileri ve yazılarıyla açılır. Tabelaya dokunmak adı yeniden yazdırır. Panel ilk gün boş grafik göstermez: mağazanın kendisi ve tek iş, “Ürün ekle”.

**Kurallar**

1. **Mağazaya yalnız sahibi, izin verirse Codela ekibi girer.** Şifre yoktur; giriş Nokta'dan, bir dakika geçerli ve tek kullanımlık bir geçişle olur. Site yöneticisinin oturumu da mağazayı açmaz.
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
- Şimdilik **örnek görünümdür** ve yalnız Codela ekibinin mağazalarında çıkar; Nokta, sahibini içeri alırken kayda `team` yazar. Ödeme alınmaz, alan adı sorgulanmaz, mağaza taşınmaz; sayfalar bunu söyler. “Baştan al” seçimlere döndürür.
- “Mağazan kuruluyor” sayfasındaki dört adım gerçektir: kendi ürünü, satıcı bilgileri, kargo ücreti, ödeme yöntemi. Durumları mağazanın ayarlarından okunur.
- Fiyatlar WordPress.com'un yıllık paketlerinin yuvarlanmış lira karşılığıdır ve `trial/plan.php` içindedir; gerçek satıştan önce yenilenir.
- Yalnız deneme mağazasında olan panel sayfaları `trial/panel.js` ve `panel.css` dosyalarındadır, müşteri paketine girmez. Panel bunları `codela_store_app_page` ve `codela_store_app_home` filtreleriyle alır; başka mağazada yerinde boş `own.js` durur.

Kabul testi: `tools/test-merkez-trials.py` (kapı, yetki, süre sonu ve silme dahil).

**Herkese açmadan önce:** üyelik sözleşmesi ve aydınlatma metni yayınlanır, yer sağlayıcı bildirimi gerekip gerekmediği öğrenilir.

## WordPress sitem var (P1-55)

- "Mağazanı aç" sayfasının altında; mağazası olan üye için Ayarlar'da. Deneme mağazası açabilen herkes kullanır (`Links::may()`), hesap başına en çok 5 site.
- **Dışarıdan bakış** (`class-links.php`): adres ziyaretçi gibi açılır, WordPress kendi veri kapısını söyler, oradan WooCommerce ve Codela'nın olup olmadığı okunur. Üyenin yazdığı adrese yalnız `wp_safe_remote_*` ile çıkılır; site kendisi hakkında ancak aynı alan adını (www dahil) söyleyebilir. On dakikada en çok 15 bakış.
- Eksik olan, sitenin kendi eklenti sayfasında eklenir. Codela sitede ne eksik gördüğünü kendisi söyler (`codela/v1/account`): WooCommerce yok, kapalı ya da 9.0'dan eski; kalıcı bağlantılar kapalı; `/panel/` adresinde sayfa var.
- **Onay:** üye 15 dakikalık, bir kez geçen bir anahtarla kendi sitesinin yönetimine gider. Yönetici "Ekle" deyince panel açılır ve anahtarın özeti sitede saklanır. Üye geri dönünce Nokta siteye sorar; site anahtarı tanırsa mağaza kaydı açılır. Site codela.dev'e hiçbir şey göndermez.
- Eklenen mağazanın hostingi ve alan adı bizim işimiz değildir, bu satırlar görünmez. "Hesabımdan çıkar" yalnız Nokta'daki kaydı kaldırır. Ekip hosting bilgisini yazarsa mağaza ötekiler gibi olur.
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

## E-posta doğrulaması (P1-102)

- Üye ilk kez mağaza açarken, teklif isterken ya da sitesini eklerken e-postasına gelen altı rakamlı kodu yazar. Tabelada ad dururken sorulur; hangi yoldan üye olunursa olunsun yer aynıdır. Kural sunucudadır (`class-mail.php`): doğrulanmamış adresle bu üç iş yapılmaz.
- Saklanan, doğrulanan adresin kendisidir; adres değişince yeniden sorulur. Google ile açılan üyelik, e-postadaki linkle belirlenen şifre ve WooCommerce'in kendi doğrulama linki de sayılır. Ekibe sorulmaz.
- Kod 10 dakika geçerlidir, 5 yanlıştan sonra geçmez. Bir dakikada bir, günde en çok 6 kod gider; adres değiştirmek ya da doğrulamak bu sayıyı sıfırlamaz. Kodun kendisi değil özeti saklanır. E-postada üyenin seçtiği hiçbir söz (adı dahil) yoktur, çünkü adres bir yabancının olabilir.

## Üyelik metinleri (P1-60)

- Ayarlar › Deneme mağazaları › Üyelik metinleri. Üyelik sözleşmesi ve aydınlatma metni sitede birer sayfadır, ekip burada seçer. **İkisi de yayında olmadan mağazayı yalnız ekip açar**; biri yayından kalkarsa üyelere yeniden kapanır (`Trials::for_members()`).
- Üye mağaza açarken ya da sitesini eklerken düğmenin altında metinlerin linkini görür. O anda sözleşmenin hangi hâlini kabul ettiği (sayfa, değişme tarihi, saat) üyede saklanır ve "Bilgilerimi indir"de yazar.
- İki metnin taslağı Muhammet'in özel Claude belgesindedir (2 Ocak 2027); unvan, adres ve hosting bilgisi belli olunca tamamlanır. Hukukçu sessiz kabul yerine işaretli kutu isterse `open.js` içindeki `terms()` değişir.

## Henüz olmayanlar

Denemenin satışa açılması (ekranları var, hostinge kopyalama ve ödeme yok), ödeme linki ve hosting bağlantısı, alan adı alma, yedek listesi ve geri yükleme, uzaktan güncelleme, mağazanın bütün verisini Nokta'dan indirme.
