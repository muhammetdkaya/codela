# Codela 2.1 görevleri

Güncelleme: 29 Aralık 2026. Aşamalar ve kapılar [README.md](README.md), iş akışı ve roller [calisma-modeli.md](calisma-modeli.md) dosyasındadır.

**Durumlar:** `Bekliyor` (önkoşulları tamamlanınca başlatılabilir) · `Engelli` (nedeni yazılır) · `Ertelendi` (aşama kapısından önce başlatılmaz) · `Tamam` (PR birleşti). `Sürüyor` ve `İncelemede` durumları listeye yazılmaz; açık PR'dan okunur.

**Kurallar:** PR başlığı görev kimliğiyle başlar (`[P1-3] …`). Görevin PR'ı birleşince aynı değişiklik bu dosyada durumu `Tamam` yapar. Görev eklemek, çıkarmak veya kabul ölçütünü değiştirmek ayrı bir belge PR'ıyla olur.

## P0 — Karar ve düzen

### P0-1 Ticari model kararı
- Sahip: Muhammet · Destek: Claude · Önkoşul: yok · Durum: Tamam
- İş: Hosting modeli (satıcıya ait hesap, Codela'ya ait hesap veya Codela'nın kendi altyapısı), fiyat ve konum, hedef müşteri, mevcut müşterilerin pilottaki yeri.
- Kabul: Karar Muhammet'in özel belgesinde yazılı. Depoya yalnız teknik sonucu yazılır (README "Ticari kararlar").
- Teknik sonuç (Muhammet, 18 Aralık 2026): hosting, alan adı ve ödeme (POS) hesapları satıcı adına açılır ve satıcıda kalır; bedellerini satıcı ilgili firmaya doğrudan öder. P1–P2'de Codela'nın tahsilat altyapısı gerekmez (P3-1 ertelendi).

### P0-2 Plan ve çalışma düzeni depoda
- Sahip: Claude · İnceleyen: Muhammet · Önkoşul: yok · Durum: Tamam
- İş: AGENTS.md sadeleştirilir; `docs/2.1/` altında plan, görevler ve çalışma modeli; PR şablonu.
- Kabul: Dosyalar main'de; Codex ve Claude sonraki görevlerini bu dosyalardan alır.

### P0-3 Dot ve Duet takibi
- Sahip: Muhammet · Destek: Claude · Önkoşul: P0-2 · Durum: Bekliyor
- İş: [calisma-modeli.md](calisma-modeli.md) içindeki Dot ve Duet talimatları tanımlanır.
- Kabul: İlk Dot özeti ve ilk Duet listesi geldi; ikisi de bu dosyadaki durumlarla tutarlı.

### P0-4 GitHub durum temizliği
- Sahip: Dot (liste hazırlar) · Onay: Muhammet · Uygulama: Codex · Önkoşul: P0-3 · Durum: Bekliyor
- İş: Açık PR'lar için kapat, güncelle veya beklet önerisi. 17 Aralık akşamı codela'da 4 açık PR ve 58 açık issue görünüyordu; 14 Aralık listesi codela #86, #56, #27, #14 ve codela-storefront #304, #125, #84, #81 idi. Güncel liste Dot'un ilk özetinden alınır. Otomatik `[Codela CI]` kayıtlarının toplu kapatılması. Birleşmiş veya 30 günden eski dalların listesi (17 Aralık'ta codela'da 127, codela-storefront'ta 327 dal var).
- P1-1 incelemesiyle listeye eklendi. `.github/workflows/storefront-integration.yml` içindeki `SF_THEME_VERSION: 0.1.114` sabitlemesini ve bu sürüme bağlı eski paket kontrollerini kaldır. Güncel Storefront doğrulaması için `store-setup.yml` matrisinin kapsamını koru. Bu kayıt iş akışını değiştirmez.
- Kabul: Muhammet'in onayladığı liste uygulandı. Onaysız hiçbir dal, PR veya issue kapatılmadı ya da silinmedi.

### P0-5 Storefront AGENTS.md sadeleştirmesi
- Sahip: Claude · İnceleyen: Muhammet · Önkoşul: P0-2 · Durum: Tamam (codela-storefront #372)
- İş: `codela-storefront` deposundaki yaklaşık 1.700 satırlık AGENTS.md, bu depodaki gibi yalnız güncel kurallara indirilir; tarihli kayıtlar değiştirilmeden ayrı bir durum kaydına taşınır. "Tema için kalıcı ürün kararları" bölümü korunur.
- Kabul: Arşiv eski dosyayla birebir aynı; kalıcı kararların hiçbiri kaybolmadı.

## P1 — Kurulum ve panel

### P1-1 Uyumluluk (eski B02)
- Sahip: Claude (17 Aralık gecesi Codex'ten devralındı) · İnceleyen: Codex · Önkoşul: P0-2 · Durum: Tamam
- İş: Toolkit 1.2.67 ve Storefront 0.1.467 gerçek WordPress/WooCommerce matrisinde, desteklenen en düşük ve güncel sürüm çiftinde sınanır. `storefront-integration.yml` bugün yalnız kendi dosyaları değişince çalışıyor; eklenti değişikliklerinde de çalışacak veya elle tetiklenebilecek hale gelir. Toolkit'in en düşük sürüm beyanı (WordPress 5.9, WooCommerce 6.0) sınanan aralığa çekilir; Storefront'un WordPress 6.5 şartıyla çelişki kalmaz.
- Kabul: İki uçta CI yeşil. Eklenti başlığı, readme ve CI matrisi aynı aralığı söylüyor. Desteklenmeyen WordPress'te tema kurulumu açık bir mesajla reddediliyor ve eklenti çalışmaya devam ediyor.
- Not: CI altyapısı değişikliğidir; elle birleştirilir.
- Çıktı: desteklenen aralık WordPress 6.5+ ve WooCommerce 9.0+; `store-setup.yml` her Toolkit değişikliğinde iki uçta ve WordPress 6.4.5'te çalışır. Ayrıntı: [kurulum tarifi belgesi](../kurulum-tarifi.md#desteklenen-sürümler-p1-1).

### P1-2 Kurulum tarifi v0
- Sahip: Claude · İnceleyen: Codex · Önkoşul: P0-2 · Durum: Tamam
- İş: Tek komut (WP-CLI), boş bir WordPress'e WooCommerce, Toolkit ve Storefront'u kurar; Türkiye varsayılanlarını (TL, İstanbul saat dilimi, gerekli WooCommerce sayfaları) ve şablonu uygular. Hosting firmasından bağımsızdır. Mevcut tema demo kurucusunu ve güncelleme yolunu yeniden kullanır.
- Kabul: CI'da temiz WordPress'te iki kez çalıştırılınca aynı sonuç, kopya içerik yok. Yarıda kesilip yeniden çalıştırılınca kaldığı yerden devam ediyor. Sonuç ekran görüntüsüyle CI'da görülebiliyor.
- Girdi: Eski C01–C03 prototipi (devir arşivi).
- Çıktı: [scripts/codela-kur.sh](../../scripts/codela-kur.sh), `wp codela kurulum` ve [kurulum tarifi belgesi](../kurulum-tarifi.md).

### P1-3 Sepet doğruluğu testi (eski G02–G04)
- Sahip: Claude (17 Aralık gecesi Codex'ten devralındı) · İnceleyen: Codex · Önkoşul: P1-1 · Durum: Tamam
- İş: G02'nin 77 sepeti, gerçek WooCommerce kasasında üç durumda karşılaştırılır: kuponsuz, ücretsiz kargo eşiği kupondan önce, eşik kupondan sonra (231 sonuç). 1.500 TL eşik, 129 TL kargo, 100 TL kupon. G02 CSV dosyaları test verisi olarak depoya eklenir.
- Kabul: Bütün sonuçlar beklentiyle kuruşu kuruşuna eşleşiyor. Kupon sonrası toplamı artan Q03 ve Q59 (+29 TL) raporda ayrıca gösteriliyor.
- Çıktı: [tools/test-cart-accuracy.cjs](../../tools/test-cart-accuracy.cjs), [G02 test verisi](../../tests/fixtures/g02/README.md); CI'da kurulum tarifinin mağazasında iki uçta çalışır. Ayrıntı: [kurulum tarifi belgesi](../kurulum-tarifi.md#sepet-doğruluğu-testi-p1-3).

### P1-4 Resmî POS ile deneme ödemesi (eski H01–H04)
- Sahip: Codex · İnceleyen: Claude · Önkoşul: P1-2 ve Muhammet'in açtığı iyzico veya PayTR test hesabı · Durum: Ertelendi
- Not: Muhammet 18 Aralık 2026'da bu görevi şimdilik atladı. POS sözleşmesini satıcı kendi adına yapar; ilk canlı mağazada (P2-2) satıcının POS'u satıcı ve Muhammet tarafından bağlanır. P1-6 iç provası POS beklemeden havale/EFT veya kapıda ödemeyle yapılır.
- İş: Resmî WooCommerce ödeme modülü kurulum tarifine eklenir; test hesabıyla deneme siparişi verilir.
- Kabul: Tek sipariş ve tek stok düşümü. Aynı ödeme bildirimi tekrar geldiğinde ikinci tahsilat yok. Tutar POS panelindekiyle eşleşiyor. Ödeme anahtarları yalnız mağaza ayarında; depoda, loglarda ve CI çıktısında yok.

### P1-5a Mağazam paneli tasarım notu (eski F01–F04)
- Sahip: Claude · İnceleyen: Codex · Önkoşul: P0-2 · Durum: Tamam
- İş: Satıcının WordPress menülerini görmeden ürün, sipariş ve temel ayarları yönettiği panelin kapsamı, ekranları ve yetki modeli. Mevcut Codela yönetim arayüzü bileşenleri esas alınır.
- Kabul: `docs/2.1/` altında ekran listesi, rol ve yetki tablosu, kapsam dışı bırakılanlar.
- Girdi: Eski F01 prototipi, B06/C05/C06 HTML prototipleri, R01 öncelik örneği (devir arşivi).
- Çıktı: [magazam-paneli.md](magazam-paneli.md).

### P1-5b Mağazam paneli MVP
- Sahip: Claude (17 Aralık gecesi Codex'ten devralındı) · İnceleyen: Codex · Önkoşul: P1-5a · Durum: Tamam
- Not: Muhammet'in kararıyla testler geçince birleşir; Codex incelemesi birleşmeden sonra, müşteri sürümünden önce yapılır.
- İş: [Mağazam paneli tasarım notundaki](magazam-paneli.md) kapsamın uygulanması. İlk uygulamayı Claude yaptı, Codex birleşme sonrasında inceledi.
- Kabul: Mağaza sahibi rolüyle girişte yalnız Mağazam görünür. Ürün ekleme ve sipariş görüntüleme WooCommerce kayıtlarını kullanır. Yönetici erişimi kaybolmaz. codela.dev'de görülebilir.
- Çıktı: `includes/store-panel.php` (rol `codela_store_owner`, Mağazam, hızlı ürün, Vitrin, Ayarlar). codela.dev'de görmek için: Kullanıcılar → Yeni ekle → rol "Mağaza sahibi" (İngilizce yönetimde "Store owner"); yönetici menüde Mağazam'ı da görür. Codex incelemesi tamamlandı. [#185](https://github.com/muhammetdkaya/codela/pull/185) panel yetkisini, 403 yanıtlarını, rol kaldırmayı, giriş hedefini ve fiyat ayrıştırmayı düzeltti.

### P1-6 İç prova (P1 kapısı)
- Sahip: Muhammet · Rapor: Dot · Önkoşul: P1-1, P1-2, P1-3, P1-5b · Durum: Tamam
- İş: Kurulum tarifiyle sıfırdan mağaza; panelden ürün ekleme; havale/EFT veya kapıda ödemeyle deneme siparişi (P1-4 ertelendiği için kartla ödeme denenmez).
- Kabul: README'deki P1 kapısı.
- Çıktı: [18 Aralık kapıda ödeme provası](https://github.com/muhammetdkaya/codela/actions/runs/50208205166) iki temiz mağazada geçti. Her mağazada tek sipariş, tek stok düşümü ve tek tamamlanma kaydı doğrulandı. Teslim tekrarında ödeme zamanı değişmedi. P1-4 ve gerçek POS tahsilatı bu provaya dahil değil.

### P1-7 Mükerrer ayarları tek kaynağa indirme
- Sahip: Codex · İnceleme: ikinci okuma · Önkoşul: P0-2 · Durum: Tamam
- Not: Muhammet'in 19 Aralık 2026 kararı. Mağaza uygulamasının (front Codela) ayar haritasından çıktı; P1 kapısına dahil değil.
- İş: Eklentide iki yerde tutulan üç bilgi tek kaynağa indirilir:
  1. Mağaza sahibinin bildirim telefonu: Bildirim Merkezi WhatsApp ve SMS `admin_phone`.
  2. Satıcı yasal bilgileri: KVKK modülü `seller_*` alanları ile Teklif ve PDF `company_name`, `company_tax`, `company_address`.
  3. Mağazanın WhatsApp numarası: tema iletişim bilgisi `whatsapp` ile WhatsApp düğmesi `phone`.
- Eski alanlar bir kez yeni kaynağa taşınır. Modüller yeni kaynaktan okur. WP ekranları aynı kaynağı düzenler.
- Kabul: Bir ekranda değişen değer diğer modülde aynen görünür. Sözleşme PDF'i ile teklif PDF'i aynı satıcı bilgisini gösterir. Taşıma iki kez çalışınca sonuç aynıdır. İki eski değer farklıysa taşıma birini sessizce seçmez; WP'de hangisinin kalacağını sorar ve o zamana kadar mevcut davranışı korur. Testlerde gerçek telefon, adres veya vergi numarası yoktur.

### P1-8 Ayar değişikliği kaydı
- Sahip: Codex · İnceleme: ikinci okuma · Önkoşul: P0-2 · Durum: Tamam
- Not: Muhammet'in 19 Aralık 2026 kararı. Mağaza uygulamasındaki Ayarlar › Değişiklik geçmişi bu kaydı okur; P1 kapısına dahil değil.
- İş: Codela modül, genel ve tema ayarı kaydedilince bir kayıt tutulur: zaman, kullanıcı, modül ve ayar adı, eski ve yeni değer. Kayıt WP'de okunur.
- Kabul: API anahtarı, token, parola ve şifreleme anahtarının değeri kayda yazılmaz, yalnız "değişti" yazılır. Telefon, e-posta, adres ve vergi numarası maskelenir. Kayıt yazılamazsa ayar yine kaydedilir. Kaydın sınırlı bir saklama süresi vardır ve bu süre belgede yazılıdır. Gizli değerlerin kayıtta, logda ve CI çıktısında olmadığı testle gösterilir.

### P1-9 Mağaza uygulaması, ilk parça: Panel, Siparişler, Ürünler
- Sahip: Claude · İnceleyen: Codex (kişisel veri ve yetki; Muhammet'in 27 Aralık 2026 kararıyla birleşmeden sonra, müşteri yayınından önce) · Önkoşul: P1-5b · Durum: Tamam
- Not: Muhammet'in 27 Aralık 2026 kararı: prototip (0.1.73) gerçeğe çevrilir; header ve alt menü temadan gelir. P1 kapısına dahil değil.
- İş: Mağaza sahibi `/panel/` adresinde günün satışını görür, siparişi ödeme onayından teslime kadar yürütür, ürün ekler ve düzenler. Ayrıntı: [magaza-uygulamasi.md](magaza-uygulamasi.md).
- Kabul: Kapalı gelir; kapalıyken wp-admin'deki Mağazam değişmez. Ziyaretçi ve müşteri hiçbir veriye ulaşamaz. Her değişiklik WooCommerce kaydında aynen görünür. `tools/test-store-app-wordpress.php` desteklenen iki uçta geçer.

### P1-10 Mağaza uygulaması: Ayarlar ve Vitrin
- Sahip: Claude · İnceleyen: Codex (P1-9 ile birlikte, müşteri yayınından önce) · Önkoşul: P1-9 · Durum: Tamam
- Sonuç: Mağaza sahibi mağaza bilgilerini, açık veya "Çok yakında" durumunu, iletişim bilgilerini, kendine gelen e-postaları, logoyu, vurgu rengini, menü ayarlarını ve sayfaların bölümlerini (sıra, görünürlük, yazı, görsel) uygulamadan yönetir.
- Kabul: Her değişiklik WordPress ve WooCommerce kaydından ve ziyaretçinin gördüğü sayfadan okunur; hatalı girdi hiçbir şeyi değiştirmez; yetkisiz istek reddedilir; sayfanın bölüm dışındaki içeriği aynen kalır.

### P1-11 Mağaza uygulaması: Ödeme yöntemleri, kargo ücreti, satıcı bilgileri
- Sahip: Claude · İnceleyen: Codex (panel müşteriye açılmadan önce) · Önkoşul: P1-10 · Durum: Tamam
- Sonuç: Havale hesapları, kapıda ödeme, kargo ücreti ve ücretsiz kargo sınırı ile sözleşmedeki satıcı bilgileri uygulamadan yönetilir.
- Kabul: Kayıtlar WooCommerce'in kendi ayarlarıdır; ödeme sayfasında ve sepette doğru görünür; başka eklentinin ödeme yöntemi bozulmaz.

### P1-12 Mağaza uygulaması: Modüller
- Sahip: Claude · İnceleyen: Codex (P1-9 ile birlikte, müşteri yayınından önce) · Önkoşul: P1-10 · Durum: Tamam
- Sonuç: Site yöneticisi modülleri uygulamada, müşterinin anlayacağı adlarla görür, açar ve kapatır. Modülün ayrıntılı ayarları wp-admin'de açılır.
- Kabul: Anahtar wp-admin ile aynı kayıttır (`codela_active_modules`). Üst modül kapalıyken alt modül açılmaz, üst modül kapanınca alt seçimler korunur.
- Not: Modüllerin mağaza sahibine açılması yetki değişikliğidir; P1-11 dalındadır ve onunla birlikte incelenir.

### P1-13 Mağaza uygulaması: Mesajlar ve Müşteriler
- Sahip: Claude · İnceleyen: Codex (panel müşteriye açılmadan önce) · Önkoşul: P1-11 · Durum: Tamam
- Sonuç: Mağaza sahibi müşterinin mesajını, iade ve değişim isteğini uygulamada okur, cevaplar ve karara bağlar; müşterilerini siparişleriyle görür, tek dokunuşla arar veya yazar.
- Kabul: Müşterinin sitedeki formundan gelen mesaj panelde görünür, cevap müşterinin sipariş sayfasında ve e-postasında görünür. Eski ekrandan karar verilemez. Ziyaretçi ve müşteri hiçbir kaydı okuyamaz.

### P1-14 Mağaza uygulaması: Raporlar
- Sahip: Claude · İnceleyen: Codex (panel müşteriye açılmadan önce) · Önkoşul: P1-9 · Durum: Tamam
- Sonuç: Mağaza sahibi bugünün, 7 ve 30 günün satışını, en çok satan ürünlerini ve satışın nereden geldiğini uygulamada görür.
- Kabul: Tutarlar siparişleri tek tek toplayan ayrı hesapla aynıdır; iade düşülür, ödeme bekleyen ayrı görünür. Ziyaretçi ve müşteri okuyamaz.

### P1-15 Mağaza uygulaması: Kampanyalar
- Sahip: Claude · İnceleyen: Codex (panel müşteriye açılmadan önce) · Önkoşul: P1-14 · Durum: Tamam
- Sonuç: Mağaza sahibi yüzde, tutar veya ücretsiz kargo kuponu açar, sınır koyar, kapatır ve kodu kopyalar.
- Kabul: Kupon gerçek ödeme sayfasında yazılan indirimi verir; sınırı dolan, süresi biten ve kapatılan kupon geçmez. Yanlış alan hiçbir şeyi değiştirmez.

### P1-16 Codela Merkez paneli
- Sahip: Claude · İnceleyen: Codex (kişisel veri; müşteriye açılmadan önce) · Önkoşul: P1-9 · Durum: Tamam
- Sonuç: Müşteri codela.dev/merkez adresinde mağazasını, hostingini, alan adını ve destek yazışmalarını görür; Codela ekibi bütün mağazaları aynı yerden yönetir. Bilgileri ekip elle yazar. Tasarım: [merkez.md](merkez.md).
- Kabul: Müşteri yalnız kendi mağazasını görür ve hiçbir bilgiyi değiştiremez. Ziyaretçi ve başka üye hiçbir kaydı okuyamaz. Destek mesajının içeriği e-postaya yazılmaz.

### P1-17 Deneme mağazası
- Sahip: Claude · Önkoşul: P1-16 · Durum: Tamam
- Sonuç: Üye Merkez'de mağazasının adını yazar, örnekten kopyalanan mağazası codela.dev/deneme altında hemen açılır. Tasarım: [merkez.md](merkez.md).
- Kabul: Mağazaya yalnız sahibi girer. Mağazadan siteye ve başka mağazaya geçilemez. Süre dolunca yazma kapanır, haber verilmeden silinmez. Silme yalnız o mağazanın tablolarını ve klasörünü siler.

### P1-19 Mağazanı aç sahnesi ve ilk gün
- Sahip: Claude · Önkoşul: P1-17 · Durum: Tamam
- Sonuç: Prototipteki açılış sahnesi gerçek mağaza açılışına bağlandı. Yeni mağazanın paneli mağazanın görüntüsünü ve tek işi gösterir.
- Kabul: Sahne 320, 393 ve 1280 pikselde sığar; sunucu “yer yok” derse ad kaybolmadan söylenir; hareketi kapatan telefonda animasyonsuz çalışır.

### P1-21 Görme linki ve “Ben alırım”
- Sahip: Claude · Önkoşul: P1-17 · Durum: Tamam
- Sonuç: Mağaza sahibi deneme mağazasını bir linkle gösterir. Linki açan gezer, beğendiği ürüne “Ben alırım” der; panel ürün ürün kaç kişi istediğini gösterir.
- Kabul: Linki açan sipariş veremez, giriş yapamaz, panele ve başka mağazaya geçemez. Kapanan veya süresi dolan link çalışmaz. Aynı kişi bir ürünü iki kez saymaz.

### P1-22 Dört hazır mağaza
- Sahip: Claude · Önkoşul: P1-19 · Durum: Tamam
- Sonuç: Mağaza açan kişi ne sattığını seçer; vitrini ve mağazası Giyim, Ev, Kozmetik ya da Diğer örnekleriyle dolar.
- Kabul: Bir örneğin hazırlanması ya da silinen mağaza öteki örnekleri değiştirmez. Üye yalnız hazır olan türleri görür. Görsellerin özetleri dosyada tutulur ve kurulumda doğrulanır.

### P1-23 “Mağazamı aç” ekranları
- Sahip: Claude · Önkoşul: P1-17, P1-22 · Durum: Tamam
- Karar (Muhammet, 28 Aralık 2026): önce ekranlar panelde görünür, teknik kısım sonra bağlanır.
- Sonuç: Panelde alan adı, hosting ve ücret seçilir; ödeme ve kurulum örnek görünümdür. Beklerken yapılan dört hazırlık (ürün, satıcı bilgileri, kargo, ödeme) gerçek ayarlardır.
- Kabul: Yalnız Codela ekibinin deneme mağazasında görünür. Çalışmayan her sayfa “Örnek görünüm” der; ödeme veya kart bilgisi istenmez. Hazırlık adımları mağazanın gerçek durumundan okunur, örnek ürünler sayılmaz.

### P1-24 Panelde iade ve bildirimler
- Sahip: Claude · Önkoşul: P1-13 · Durum: Tamam
- Sonuç: Mağaza sahibi iadeyi WooCommerce'e girmeden yapar; neler olduğunu tek listede görür.
- Kabul: Vergili, kuponlu, indirimli siparişler parça parça iade edildiğinde toplam kuruşu kuruşuna siparişin tutarıdır ve stok geri döner. İkinci dokunuş ikinci iade olmaz. Reddedilen kart iadesi kayıt bırakmaz. Yetkisi olmayan göremez.

### P1-25 Ödeme linki
- Sahip: Claude · Önkoşul: P1-9 · Durum: Tamam
- Sonuç: Mağaza sahibi seçtiği ürünleri tek linkle gönderir; müşteri doğrudan ödemeye gelir.
- Kabul: Linkten gelen sepet seçilenle aynıdır, ikinci açılışta katlanmaz. Taslak, tükenen ve seçeneği belirsiz ürün satılmaz. Bozuk link sepete dokunmaz. Kapalı mağazada çalışmaz.

### P1-26 Arama
- Sahip: Claude · Önkoşul: P1-9 · Durum: Kaldırıldı, yerine P1-27
- Sebep: Panelde arama olmayacağı 22 Aralık'ta kararlaştırılmıştı; arama sayfası bu karara aykırıydı.

### P1-27 Panelde Brain'le konuşma
- Sahip: Claude · Önkoşul: P1-9 · Durum: Tamam
- Sonuç: Mağaza sahibi konuşarak ya da yazarak sorar; fiyat, stok, indirim ve kupon işini onaylayarak yaptırır.
- Kabul: Onaydan önce hiçbir kayıt değişmez, onaylanan ile yazılan aynıdır, geri alınır. Arada değişen kaydın üstüne yazılmaz. İade, iptal, silme ve havale onayı yapılmaz. Yetkisi olmayan ürün göremez, değiştiremez.

### P1-107 Açılış sitenin kendi sayfası olur
- Sahip: Claude · Önkoşul: P1-106 · Durum: Tamam
- İş: Muhammet, 2 Ocak 2027: başlık düğmeleri, menü ve giriş için hazır olanlar kullanılsın, yenisi uydurulmasın; ajans sayfalarından ana sayfaya geçişte beyaz ekran gelmesin; kutular başlığın antrasitiyle aynı tonda olsun; çıkış kolay bulunsun, Ayarlar'ın sağ üstünde “Profil” yazmasın.
- Kabul: Açılış temanın belgesi içinde çizilir; başlık, menü ve giriş öteki sayfalarla aynıdır. Giriş pencere değil sayfanın parçasıdır. İletişim ya da Hakkımızda'dan ana sayfaya geçişte açık renkli kare çıkmaz. Seçim girişte ve üyeler mağaza açamazken de kaybolmaz. Çıkış sol menünün altında ve Ayarlar'ın sonundadır.

### P1-108 Gerçek ön izleme
- Sahip: Claude · Önkoşul: P1-107 · Durum: Tamam
- İş: Muhammet, 2 Ocak 2027: tasarım kartında tek yazı olsun; büyüyen kart kaydırılan sayfa değil kapak olsun; “Bu tasarımı seç” ve yanında gerçek şablonu yeni sekmede açan “Ön izle” olsun.
- Kabul: Her mağaza tasarımı kendi adresinde gerçek mağaza olarak gezilir. Gezmek hiçbir şey yazmaz; giriş, sipariş ve panel kapalıdır. Gerçek şablonu olmayan örnekte düğme görünmez.

### P1-105 Açılış yolu gerçek tarayıcıda yürünür
- Sahip: Claude · Önkoşul: P1-103 · Durum: Tamam
- İş: Açılıştan mağazanın paneline kadar bütün yol, bulut testinde Chrome'un ve Safari'nin motoruyla üç ekran boyutunda baştan sona yürünür.
- Kabul: `tools/test-merkez-yol.cjs` iki motorda geçer. Hiçbir ekran yana taşmaz, sayfa hatası çıkmaz, yazı alanları iPhone'da ekranı büyütmez.

### P1-106 Üst menü, çıkış ve iki panel
- Sahip: Claude · Önkoşul: P1-104 · Durum: Tamam
- İş: Muhammet, 2 Ocak 2027: üst menü eskisi gibi sağda ara, giriş ve menü olsun; çıkış yapan kolayca yeniden girsin; codela.dev'de Nokta ile panel arasındaki geçiş karışık.
- Kabul: Açılışta üç simge ve sitenin kendi menüsü vardır. Çıkan kişi giriş ekranına düşer, geri gidince ilk ekran gelir. Nokta ve panelin menüsü aynı geçişle başlar; üye ve başka siteler bunu görmez.

### P1-104 Ana sayfa giriş yapanı paneline götürür
- Sahip: Claude · Önkoşul: P1-103 · Durum: Tamam
- İş: Muhammet, 2 Ocak 2027: giriş yaptıktan sonra ana sayfaya gidince yeniden site kurma ekranı çıkıyor; ana sayfa açılınca panel açılsın.
- Kabul: Ekip ve sitesi olan üye ana sayfada Nokta'ya geçer. Sitesi olmayan üye ve ziyaretçi açılışı görür. Yönlendirme saklanmaz. Yönetici sitesini “Sitemi gör” ve “Önizle” ile görür.

### P1-103 Açılış bir şablon olur
- Sahip: Claude · Önkoşul: P1-101, P1-90 · Durum: Tamam
- İş: Muhammet, 2 Ocak 2027: yeni açılışın kodu Nokta'da kalsın, ama eklentinin şablonlarında görünsün; codela.dev için oradan seçilsin. Giriş yapana ayrı, ziyaretçiye ayrı ana sayfa gösterilmesi kalkar.
- Kabul: Seçilince ziyaretçi, üye ve ekip aynı ana sayfayı görür; ajans ya da mağaza şablonu seçilince açılış kalkar, sayfalar yerinde durur. Nokta kurulu olmayan sitede hiçbir şey değişmez. Yönetici olmayan göremez ve seçemez.

### P1-102 E-posta doğrulaması
- Sahip: Claude · Önkoşul: P1-101 · Durum: Tamam
- İş: Üyelik herkese açılmadan önce, kimse başkasının e-postasıyla mağaza açamasın. Kurallar [merkez.md](merkez.md) "E-posta doğrulaması" başlığındadır.
- Kabul: Doğrulanmamış adresle mağaza, teklif ve site ekleme sunucuda kapalıdır. Kod bir üyeye, bir adrese ve bir süreye bağlıdır; deneme yanılmayla bulunamaz. Google ile gelen ve şifresini e-postadan belirleyen ikinci kez doğrulamaz.

### P1-101 codela.dev'in açılışı ve Codela Nokta adı
- Sahip: Claude · Önkoşul: P1-100 · Durum: Tamam; nasıl seçildiği P1-103 ile değişti
- İş: Muhammet'in onayladığı koyu açılış gerçeğe taşınır ve tabelalı mağaza kurulumuna bağlanır. Ajans şablonu ayrıca kalır; açılış şablonlarda görünmez, kodu müşterilere gitmez. Codela Merkez'in adı Codela Nokta olur (Muhammet, 2 Ocak 2027). Kurallar [merkez.md](merkez.md) "Açılış" ve "Adı" başlıklarındadır.
- Kabul: Seçilen tasarım açılan mağazada birebir durur. Üyeler mağaza açamıyorken ziyaretçi açılışı görmez. Giriş WooCommerce'in kendisidir. Eski adresler çalışır. `tools/test-merkez-front.py` geçer.

### P1-100 Üye ne yapıyor: ürün mü, hizmet mi
- Sahip: Claude · Önkoşul: P1-99 · Durum: Tamam
- İş: Merkez'de ad yazılan ekranda üye "Ürün satıyorum" ya da "Hizmet veriyorum" der (Muhammet, 31 Aralık 2026). Ürün satan denemeye, hizmet veren teklif istemeye gider. Kurallar [merkez.md](merkez.md) "Ürün mü, hizmet mi" başlığındadır.
- Kabul: Tür kişide değil site kaydında durur. Hizmet isteğine deneme mağazası açılmaz. Site hesaba eklenirken yöneticisi türü onaylar, panel ona göre açılır. Var olan kayıtlar mağaza kalır.

### P1-99 Kurumsal sitenin paneli
- Sahip: Claude · Önkoşul: P1-95 · Durum: Tamam
- İş: Hizmet veren site aynı paneli kullanır; sipariş, ürün ve kargo yerine teklif isteklerini görür (Muhammet, 31 Aralık 2026). Kurallar [magaza-uygulamasi.md](magaza-uygulamasi.md) "Hizmet veren site" başlığındadır.
- Kabul: Türü yalnız yönetici değiştirir. Hizmet sitesinde mağaza kapıları sunucuda da kapalıdır, mağazaya dönünce kayıtlar yerindedir. Var olan mağazaların paneli değişmez.

### P1-98 Telefonda kendiliğinden çıkış
- Sahip: Claude · Durum: Tamam, tema deposunda ([#386](https://github.com/muhammetdkaya/codela-storefront/pull/386))
- İş: Yönetici girişi, telefon tarayıcıyı arka planda kapatınca kaybolmaz. Cihaz doğrulamasıyla giriş 14 gün saklanır, "Beni hatırla" işaretli gelir (Muhammet, 30 Aralık 2026).
- Kabul: Oturum çerezleri silinince panel açık kalır. İşareti kaldıran, tarayıcı kapanınca çıkar.

### P1-96 Girişte role göre sayfa
- Sahip: Claude · Önkoşul: P1-95 · Durum: Tamam
- İş: Hesabım'dan giriş yapan herkes rolüne göre doğru sayfada başlar. Kurallar [magaza-uygulamasi.md](magaza-uygulamasi.md) "Girişten sonra" başlığındadır.
- Kabul: Kimse WordPress yönetimine gönderilmez. Panel açıkken yönetici ve mağaza yöneticisi panele, codela.dev'de yönetici Merkez'e gider. Ödeme sayfasından giren ödemeye döner. Panel izni kapalı kişi 403 görmez.

### P1-97 Akıcı geçişler
- Sahip: Claude · Önkoşul: yok · Durum: Tamam
- İş: Panelde ve Merkez'de menü ile iç sayfa geçişlerindeki takılmayı gider; menü parmakla açılıp kapansın.
- Kabul: Hareket sürerken ekran yeniden çizilmez, menüden sayfa seçince tek hareket olur, geri dönüş yavaşlayarak durur. `tools/yerel/test-gecis.py` eski kodda düşer, yeni kodda geçer.

### P1-95 Ayarlar v7.1
- Sahip: Codex · İnceleyen: Claude · Önkoşul: P1-94 · Durum: Tamam
- İş: Ayarlar'ı onaylı v7.1 düzenine taşı. Mağazam, Özellikler, ödeme, otomasyonlar ve Vitrin yollarını sadeleştir.
- Kabul: Eksikler tek noktada açılır. Üst sayfa adı ve kaydetmeden çıkış uyarısı görünür. Kanvas, mesaj düzenleyicisi, özel ve herkese açık adresler ile sunucu yetkileri korunur.

### P1-94 Vitrin üst görseli
- Sahip: Codex · İnceleyen: Claude · Önkoşul: P1-86 · Durum: Tamam
- İş: Vitrin listesinin üstündeki kapak ve yükleme yer tutucusu kalkar.
- Kabul: Vitrin başlığından sonra Logo gelir. Ayarlar mağaza kartı ve Ana sayfa içindeki Ana görsel düzenleyicisi korunur.

### P1-93 WordPress'te tek kapı
- Sahip: Codex · Önkoşul: P1-88 – P1-92 · Durum: Tamam
- İş: WordPress menüsünde yalnız Codela kalır ve paneli açar. Eski ekranlar gizlenir, küçük bir yedek sayfa kalır. [ayarlar-ve-menu.md](ayarlar-ve-menu.md) "WordPress'te Codela".
- Kabul: Türkçe olmayan sitede ve panel kapalıyken bugünkü ekranlar çalışır. Panel açılmazsa yönetici yedek sayfadan özellikleri kapatabilir. Hiçbir ayar ya da kayıt silinmez.

### P1-92 Panelde olmayan ayarlar
- Sahip: Codex · Önkoşul: P1-86, P1-88, P1-91 · Durum: Tamam
- İş: WordPress'te olup panelde olmayan her ayar, [ayarlar-ve-menu.md](ayarlar-ve-menu.md) tablosundaki yerine konur.
- Kabul: Bir test WordPress'teki her Codela ayarını sayar; panelde yeri olmayan ve "alınmayanlar" listesinde yazmayan ayar testi düşürür. Panelden kaydedilen değer WordPress'tekiyle aynı doğrulamadan geçer.

### P1-91 Teknik ayarlar ve yetki
- Sahip: Codex · Önkoşul: P1-86 · Durum: Tamam
- İş: Bölge ve hazır metinler, şifreleme, hatalar, güncellemeler, siteyi başa döndürme panelde. Ekip sayfasında "Panele girebilsin" ve "Teknik ayarları görsün" anahtarları.
- Kabul: Anahtarı kapalı kişi teknik kapıların hiçbirini çağıramaz. Şifreleme ve anahtarların kendisi yalnız yöneticinindir. Yedek anahtar doğrulanmadan şifreleme açılmaz.

### P1-90 Şablon seçimi
- Sahip: Codex · Önkoşul: P1-86 · Durum: Tamam
- İş: Ayarlar › Şablon: dört şablon, önizleme, isteğe bağlı örnek ürünler. Üç şablon Merkez'den eklentiye taşınır, site tipi seçimi kalkar.
- Kabul: Şablon değişince kendi ürünleri, siparişleri, yazdığı sayfalar ve değiştirdiği yazılar durur; önceki şablona dönülür. Ajans yalnız codela.dev'de görünür. Merkez deneme mağazasını aynı dosyalardan kurar.

### P1-89 Teklif isteyenler ve Gönderilenler
- Sahip: Codex · Önkoşul: P1-87 · Durum: Tamam
- İş: İki yeni liste: teklif isteyen müşteriye fiyat verme, giden ve gitmeyen mesajlar.
- Kabul: Teklif yalnız bir kez gider. Gitmeyen mesaj yeniden gönderilir, giden bir daha gitmez. Destek ve kargo görevlisi yalnız yetkisi olanı görür.

### P1-88 Otomasyonlar
- Sahip: Codex · Önkoşul: P1-86 · Durum: Tamam
- İş: Flowboard kaydı panelde sade kutularla gösterilir ve düzenlenir. Mesaj şablonları (P1-82) buraya girer, Ayarlar'daki satırı kalkar.
- Kabul: Panelde değişen kanvasta, kanvasta değişen panelde görünür. Dallı akış ve tanınmayan düğüm korunur. Aynı olay için müşteriye ikinci mesaj gitmez.

### P1-87 Sol menü
- Sahip: Codex · Önkoşul: P1-86 · Durum: Tamam
- İş: Mesajlar, acil listeler, sayısıyla Bekleyen işler, sayfalar, Ayarlar. "Diğer sayfalar" ve Vitrin satırı kalkar. Siparişlerde `wire`, `review` ve `late` süzgeçleri.
- Kabul: Menüdeki sayı açılan listedeki satır sayısıyla aynı. Kapalı özelliğin ve boş listenin satırı yok. Soldan açılan her sayfada menü düğmesi var, başlık satırın adıyla aynı. Yardımcı yetkisi olmayan listeyi ve sayısını görmez.

### P1-86 Ayarlar üç parça
- Sahip: Codex · Önkoşul: P1-82 · Durum: Tamam
- İş: Mağaza kutusu, eksikler, Genel ayarlar, Özellikler. Her özellik aynı düzende tek sayfa. [ayarlar-ve-menu.md](ayarlar-ve-menu.md).
- Kabul: Muhammet'in verdiği taslakla ekran ekran aynı (393, 320, 1280; açık ve koyu). Her satırın açtığı sayfanın başlığı satırla aynı. Ekranda "modül" sözü yok. Her modül bir başlıkta. Eski panel adresleri yeni sayfaya gider. Eksik uyarısı doldurunca kaybolur.

### P1-85 Sepette bir ürün eksik
- Sahip: Codex · Önkoşul: P1-67 · Durum: Tamam
- İş: Etkin adet kampanyasında yalnızca bir uygun ürün eksikken sepetin içinde bir kez hatırlat.
- Kabul: Kategori ve indirimli ürün koşulları korunur. İndirim kazanılmışsa, birden çok ürün eksikse, kural bittiyse veya kupon birleşmiyorsa satır yok. Adet değişince satır yenilenir. Tutar değişmez.

### P1-84 Satış grafiği ve klavye odağı
- Sahip: Codex · Önkoşul: P1-73 · Durum: Tamam
- İş: Özet grafiğinin küçük telefonda ekranı genişletmesini engelle ve klavyeyle odaklandığında sınırını göster.
- Kabul: 320, 360, 361, 393 ve 1280 pikselde normal ve büyük yazıyla yatay taşma yok. Grafiğin odağı görünür, ok tuşları satış anları arasında gezer. Odaktan çıkınca görünen ve okunan değer birlikte özete döner.

### P1-83 Bağlı pazaryerinden ürün getirme
- Sahip: Codex · İnceleme: ikinci okuma · Önkoşul: P1-63 · Durum: Tamam
- İş: Mağaza sahibi Trendyol veya N11 listesini mevcut bağlantı üzerinden görür, onayladığı ürünleri mevcut aktarıcı ile getirir.
- Kabul: Önizleme ürün oluşturmaz. Müşteri, ziyaretçi ve yardımcı katalog okuyamaz. İkinci denemede aynı ürün gelmez. Dış mağazaya yazılmaz.

### P1-82 Panelde müşteri mesajları
- Sahip: Codex · İnceleme: ikinci okuma · Önkoşul: P1-8 · Durum: Tamam
- İş: Mağaza sahibi açık modüllerin mesajlarını bir listeden, gönderim yoluna göre düzenler. WordPress'teki mevcut ayarları kullanır.
- Kabul: Farklı kanaldaki yazı ve tasarlanmış e-posta korunur. Bir olayın açılması diğer olayları açmaz. Kapalı modüle, yönetici mesajına ve bağlantı bilgilerine bu ekrandan erişilmez. Kaydetmek hiçbir mesaj göndermez.

### P1-81 Geliver gönderi bedeli
- Sahip: Codex · İnceleme: ikinci okuma · Önkoşul: P1-66 · Durum: Tamam
- İş: Yeni giden barkodun kabul edilmiş Geliver teklifini ortalama kargo giderinin yerine kullan. Deneme, iptal, ayrı taşıyıcı sözleşmesi ve belirsiz tutarı gerçek gider sayma.
- Kabul: Sıfır tutar dahil aynı sipariş için iki kargo gideri yazılmaz. Kârlılık raporu doğrulanan ve ortalamayla hesaplanan gönderi sayılarını gösterir. İki sipariş veri deposunda yerel deneme geçer.

### P1-80 Kurumsal siparişin fatura unvanı
- Sahip: Codex · İnceleme: ikinci okuma · Önkoşul: P1-79 · Durum: Tamam
- İş: Klasik kasada şirket adının WooCommerce fatura alanına yazıldığını doğrula.
- Kabul: Kurumsal unvan yeniden okunan siparişte vardır. Var olan unvan korunur. Bireysel siparişe şirket adı eklenmez.

### P1-79 Kapanmış satıcı ayarına dönüş
- Sahip: Codex · İnceleme: ikinci okuma · Önkoşul: P1-78 · Durum: Tamam
- İş: Modül kapatıldıktan sonra eski satıcı bilgileri bağlantısı açıldığında teknik hata gösterme.
- Kabul: Kapalı halde form görünmez, ayarlara dönülür. Modül açıkken form ve kayıt akışı korunur.

### P1-78 Brain'de tam ürün adı
- Sahip: Codex · İnceleme: ikinci okuma · Önkoşul: P1-77 · Durum: Tamam
- İş: Tam ürün adıyla aramada eski ürünleri ve sayılı adları bul.
- Kabul: Aynı sözcükleri taşıyan iki sayılı ad ayrılır. Yetkisi olmayan ürün göremez. Sipariş numarası, stok kodu ve eylemler korunur.

### P1-77 Panel geçmişindeki hesap bağları
- Sahip: Codex · İnceleme: ikinci okuma · Önkoşul: P1-75 · Durum: Tamam
- İş: WordPress kişisel veri araçları, işlem yapan ve ekip işleminin konusu olan hesabı da kapsasın.
- Kabul: Yalnız ilgili kişinin işlem ve zamanları çıkar, anonimleştirme diğer kişiyi ve Brain kayıtlarını değiştirmez. Tekrarı zararsızdır.

### P1-76 Mağaza ve Merkez denetimi
- Sahip: Codex · Önkoşul: P1-73 · Durum: Tamam (sınırlar [denetim kaydında](denetim.md))
- İş: Devir notundaki dokuz başlığı yalıtılmış mağazada sırayla denetle.
- Kabul: Bakılan ve bakılamayan işler, güncelleme provası ve düzeltme kayıtları ayrı gösterilir.

### P1-75 Panelden siparişte kuruş kontrolü
- Sahip: Codex · İnceleme: ikinci okuma · Önkoşul: P1-74 · Durum: Tamam
- İş: Yeni siparişte satıcının gördüğü toplam ile güncel tutarı mağazanın ondalık hassasiyetinde karşılaştır.
- Kabul: Bir kuruş eksik ve fazla istekte sipariş oluşmaz, stok değişmez. Güncel tutarla tek işlem olur.

### P1-74 Kartla ödemede tutar ve para birimi
- Sahip: Codex · İnceleme: ikinci okuma · Önkoşul: P1-73 · Durum: Tamam
- İş: Ödeme sayfası açıldıktan sonra siparişin para birimi değişirse veya tek çekimde fazla tutar gelirse siparişi incelemeye ayır.
- Kabul: Sipariş hazırlığa geçmez, fazlalık vade farkı sayılmaz. Geçerli taksit ve yinelenen bildirim aynı sonucu korur.

### P1-73 Ne satacağımı bulalım
- Sahip: Claude · İnceleyen: Muhammet · Önkoşul: P1-63, P1-64 · Durum: Tamam
- İş: Mağaza açılışındaki dördüncü seçenek. "Elinden ne geliyor?" sorusundan altı fikir çıkar; seçilen fikir adı ve türüyle (ürün, hizmet, dosya) yeni ürün sayfasında açılır.
- Kabul: En çok iki soru sorulur, fiyat önerilmez. Ürünü olmayan her mağazada "Ürün ekle" altında da durur.

### P1-72 Brain'in kendi bitirdiği işler
- Sahip: Claude · İnceleyen: Muhammet · Önkoşul: P1-27 · Durum: Tamam
- İş: Ayarlar › Brain: iki anahtar ve "Bitirdiği işler". Her gece ürün fotoğraflarının eksik açıklaması yazılır, fotoğraflar hafifler; modüllerin kendi yaptığı işler (sepet ve ödeme hatırlatması, stok haberi, yorum isteği, teslim, pazaryeri siparişi) sayılır.
- Kabul: Fotoğraf işi geri alınır, geri alınan fotoğrafa bir daha dokunulmaz, sahibin yazdığı açıklama değişmez. Para, fiyat, stok, mesaja cevap ve silme burada yapılmaz.

### P1-71 Değişiklik geçmişi
- Sahip: Claude · İnceleyen: Muhammet · Önkoşul: P1-9 · Durum: Tamam
- İş: Ayarlar › Değişiklik geçmişi: panelde kim, neyi, ne zaman değiştirdi. Üründe eski ve yeni fiyat ile stok yazar.
- Kabul: Gönderilen bilgi, müşteri adı ve anahtar saklanmaz. Değişmeyen kayıt geçmişe girmez. Yalnız mağaza sahibi görür, 90 gün tutulur. Tanınmayan yeni bir kapı testi düşürür.

### P1-70 Vitrin stili
- Sahip: Claude · İnceleyen: Muhammet · Önkoşul: P1-10 · Durum: Tamam
- İş: Vitrin › Stil ve renk: sade, klasik, modern. Stil temanın ayarıdır (`shop_style`), renkle birlikte kaydedilir.
- Kabul: Seçim kaydedilmeden küçük vitrinde görülür. Sade stil siteye ek dosya yüklemez, harici font indirilmez.

### P1-69 Sayfa ve blog yazısı
- Sahip: Claude · İnceleyen: Muhammet · Önkoşul: P1-10 · Durum: Tamam
- İş: Vitrin › Sayfa ve yazılar: sayfa ve blog yazısı eklemek, düzenlemek, menüye koymak, yayından kaldırmak.
- Kabul: Yazı düz metin olarak yazılır, WordPress bloğu olarak saklanır. Panelin gösteremediği biçimi (tablo, kalın yazı) olan sayfa burada düzenlenmez, WordPress'e gider. İlk blog yazısı Blog sayfasını da getirir.

### P1-67 Sepet kuralları
- Sahip: Claude · İnceleyen: Muhammet · Önkoşul: P1-11 · Durum: Tamam
- İş: Kod istemeyen kampanyalar: "3 al 2 öde", "2. ürüne %50", "1.500 ₺ üstüne %15". Kampanyalar › Sepet kuralları sayfasından açılır, `basket-rules` modülüyle çalışır.
- Kabul: Kural sepette kendiliğinden uygulanır, hak bitince kendiliğinden çıkar. Birden çok kural varsa müşteriye en çok kazandıran geçer. İndirim siparişin satırlarına WooCommerce kuponu olarak yazılır; fatura ve iade buna göre çalışır.
- Kalan: sepette "1 ürün daha ekle" hatırlatması.

### P1-66 Dönüşüm hunisi, kârlılık ve Excel
- Sahip: Claude · İnceleyen: Muhammet · Önkoşul: P1-17 · Durum: Tamam
- İş: Raporlar'da üç sayfa: mağazaya girenlerin kaçı aldı, giderler düşünce ne kaldı, siparişler Excel dosyası olarak. Her biri bir modüldür (`visitor-count`, `profit`, `accounting-export`) ve kendi sayfasından açılır.
- Kabul: Sayaç çerez kullanmaz, kimseyi tanımaz. Maliyeti yazılmamış ürün varsa sayfa bunu söyler. Excel dosyasındaki tutarlar sayı, sipariş numarası ve adlar yazı olarak durur.
- Kalan: pazaryerinin kesin kesintisi. Yeni Geliver çıkış barkodundaki tutar P1-81 ile kullanılır.

### P1-65 Şüpheli siparişi inceleme ve cevap önerisi
- Sahip: Claude · İnceleyen: Muhammet · Önkoşul: P1-9, P1-16 · Durum: Tamam
- İş: Sipariş korumasının durdurduğu siparişin nedenleri panelde okunur ve karar orada verilir. Müşteri mesajına, siparişin durumundan yazılan hazır cevap önerilir.
- Kabul: İncelemedeki sipariş karar verilmeden kargoya verilemez. Hazır cevap satıcı göndermeden gitmez; siparişte cevabı olmayan soruya öneri çıkmaz.

### P1-68 Teslimatta kaybolan ilçe ve mahalle
- Sahip: Claude · İnceleyen: Muhammet · Önkoşul: yok · Durum: Tamam
- İş: Müşteri "teslimat adresim farklı" demeden sipariş verince siparişin teslimat ilçesi ve mahallesi boş kalıyordu. Fatura adresindeki ilçe ve mahalle teslimata da yazılır.
- Kabul: Ödeme sayfasından verilen siparişte teslimat ilçesi ve mahallesi dolu; başka adrese giden sipariş ve kayıtlı adresler eskisi gibi.

### P1-64 Ürün türü ve Google görünümü
- Sahip: Claude · İnceleyen: Muhammet · Önkoşul: P1-9 · Durum: Tamam
- İş: Panelde ürünün türü seçilir: ürün, hizmet ya da ders, dosya. Ürünün Google'da görünen başlığı, açıklaması ve adresi panelden yazılır.
- Kabul: Hizmet ve dosyada kargo ve uzun adres sorulmaz, kapıda ödeme çıkmaz, müşteriye kargo adımları gösterilmez. Dosyanın linki ödemesi geçen müşteriye gider; dosya klasörü dışarıya kapalıdır.
- Kalan: dijital ürün ve hizmette cayma hakkı istisnasının sözleşmelere yazılması bir hukukçuya sorulur.

### P1-63 Nasıl başlamak istersin?
- Sahip: Claude · İnceleyen: Muhammet · Önkoşul: P1-19, P1-54 · Durum: Tamam
- İş: Deneme mağazası hazırlanırken üye nasıl başlayacağını seçer: ilk ürünü ekle, ürünlerini getir, önce bak. Panel o sayfada açılır.
- Kabul: Soru kurulumu bekletmez, mağaza arkada hazırlanır. Bir dakikadan uzun düşünen de girer. Cevap verilmeden çıkılırsa mağaza yine durur.
- Kalan: Instagram bağlantısı. Trendyol ve N11 aktarımı P1-83'te.

### P1-62 Codela Merkez ayrı eklenti
- Sahip: Claude · İnceleyen: Muhammet · Önkoşul: P1-16 · Durum: Tamam
- İş: Merkez, Codela'nın modülü olmaktan çıkar, `codela-merkez/` eklentisi olur.
- Kabul: Codela'nın modül listesinde Merkez yoktur. codela.dev'de geçiş kendiliğinden olur, Merkez bir an kapanmaz, kayıt değişmez.
- Taşıyıcı modül, codela.dev taşındıktan sonra silindi.

### P1-61 Modül ayarları panelde
- Sahip: Claude · İnceleyen: Muhammet · Önkoşul: P1-52 · Durum: Tamam
- İş: Modülün günlük ayarları prototipteki gibi panelde açılır. WordPress'te tam liste kalır, modül adları iki yerde aynıdır.
- Kabul: Panel ve WordPress aynı kaydı aynı metotla yazar. Sayfa olduğu gibi kaydedilince hiçbir şey değişmez. Anahtar, oran ve hukuki metin isteyen modüller mağaza sahibine açılmaz.
- Kalan: sipariş mesajları (Müşteri bildirimleri), taksit oranları ve yasal metinler WordPress'te.

### P1-60 ETBİS kaydı ve üyelik metinleri
- Sahip: Claude · İnceleyen: Muhammet · Önkoşul: P1-17 · Durum: Tamam (yeri hazır; metinleri hukukçu yazacak)
- İş: Satıştaki mağazaya ETBİS kaydı hatırlatılır, verdiği link mağazanın altında görünür. Merkez'de üyelik sözleşmesi ve aydınlatma metni için yer açılır.
- Kabul: Yalnız eticaret.gov.tr linki alınır. "Bana gerekmiyor" denince bir daha hatırlatılmaz. İki metin yayında olmadan "Üye olan herkes" seçilemez. Kimin hangi metni ne zaman kabul ettiği saklanır.
- Kalan: metinler; ETBİS'in kimler için zorunlu olduğu ve süresi bir uzmanla doğrulanmalı.

### P1-59 Parçalı kargo
- Sahip: Claude · İnceleyen: Muhammet · Önkoşul: P1-46 · Durum: Tamam
- İş: Bir sipariş birden çok paketle gönderilir; hangi paketin içinde ne olduğu ve takip numarası panelde ve müşteride görünür.
- Kabul: Kalan ürün varken sipariş "Hazırlanacak"ta bekler. Müşteriye her pakette o paketin içi yazılır. Aynı ürün iki kez gönderilemez. Kapıda ödemeli sipariş bölünmez.

### P1-58 Stok gelince haber
- Sahip: Claude · İnceleyen: Muhammet · Önkoşul: yok · Durum: Tamam
- İş: Müşteri tükenen üründe (ya da bedende) e-postasını bırakır, ürün gelince bir kez haber alır.
- Kabul: Herkese bir kez gider. Yanlışlıkla girilip geri alınan stok haber olmaz. Haber gidince adres silinir. Panelde yalnız kaç kişinin beklediği görünür.

### P1-57 Fiyattaki ₺ işaretinin yeri
- Sahip: Claude · Önkoşul: yok · Durum: Tamam (codela-storefront #376)
- İş: Açılan sepette ve aramada fiyat, mağazanın para birimi ayarına göre yazılır.

### P1-56 Mağazadan teslim
- Sahip: Claude · İnceleyen: Muhammet · Önkoşul: P1-12 · Durum: Tamam
- İş: Müşteri siparişini mağazadan alır; panelde hazır olunca haber verilir, alınınca kapanır.
- Kabul: Ödeme sayfasında kargonun yanında seçenek olur, adres ve saat yazar. Hazır denince müşteriye bir kez e-posta gider (Netgsm bağlıysa SMS). Sipariş kargoya verilemez. Modül kapanınca yarım kalan sipariş ilerleyebilir.

### P1-55 WordPress sitem var
- Sahip: Claude · İnceleyen: Muhammet · Önkoşul: P1-16, P1-17 · Durum: Tamam
- İş: WordPress ve WooCommerce sitesi olan üye onu Codela hesabına ekler, panelini oradan açar.
- Kabul: Eksikler dışarıdan görülür ve sitenin kendi sayfasına götürür. Sitenin yöneticisi onaylamadan mağaza eklenmez. Panel başka bir temada açılır. Site hesaptan çıkınca sitede bir şey değişmez.
- Açılmadan önce: "Üye olan herkes" seçilmeden bu sürüm WordPress.org'da yayınlanmış olmalı; oradaki eski sürümde panel yok. `readme.txt` içindeki "Codela account" bölümüne codela.dev'in gizlilik sayfası yazılmalı.

### P1-54 Ürünlerini getir: Shopier, Excel ve CSV
- Sahip: Claude · Önkoşul: P1-52 · Durum: Tamam (Shopier gerçek hesapla deneme bekliyor)
- Sonuç: Başka yerdeki ürünler fotoğrafı, fiyatı, stoğu, beden ve rengiyle panelden gelir; deneme mağazasında da.
- Kabul: Trendyol, Shopify ve WooCommerce dosyaları elle ayar istemeden okunur. Aynı liste ikinci kez ürün yaratmaz, mağazadaki ürünü değiştirmez. Sayfa kapanınca iş sürer. Son tur geri alınabilir. Shopier anahtarı iş bitince silinir.

### P1-53 Kartla ödeme: iyzico ve PayTR
- Sahip: Claude · Önkoşul: P1-52 · Durum: Tamam (gerçek hesapla deneme bekliyor)
- Sonuç: Mağaza sahibi iyzico ya da PayTR anahtarlarını panelde yapıştırır, kartla ödeme ödeme sayfasında ilk sırada açılır. İade panelden karta döner.
- Kabul: Tek sipariş, tek stok düşümü; aynı bildirim ikinci kez gelince ikinci işlem yok. Tutarı uymayan ödeme siparişi hazırlatmaz. Sayfayı kapatan müşterinin ödemesi bulunur. Vade farkı kuruşu kuruşuna. Anahtarlar yalnız mağazada ve şifreli; depoda, loglarda ve CI çıktısında yok.
- Bekleyen: gerçek ya da deneme hesabıyla bir ödeme ve bir iade (P1-4'ün kabulü bununla kapanır).

### P1-52 Bağlantılar modül oldu
- Sahip: Claude · Önkoşul: P1-42 … P1-51 · Durum: Tamam
- Sonuç: Kargo barkodu, e-Fatura, pazaryerleri, reklam ve ölçüm kendi modülünde; Netgsm SMS modülünde. Panel sayfalarını modüllerden alır, aynı ayarlar WordPress'te de vardır.
- Kabul: Firma bağlanınca modül açılır, son firma ayrılınca kapanır. Kapalı modül çalışmaz, mağaza sayfasında yüklenmez, kaydı silinmez. Önceden bağlanmış mağazada bağlantı kesilmez. Panel kapalıyken bağlantılar çalışır ve WordPress'ten yönetilir.

### P1-51 İade barkodu
- Sahip: Claude · Önkoşul: P1-42 · Durum: Tamam; gerçek Geliver hesabıyla denenmedi
- Sonuç: Onaylanan iadede kargo kodu Geliver'den alınır, müşteriye mesaj olarak gider, dönen paketin nerede olduğu panelde görünür.
- Kabul: Onaylanmayan isteğe kod alınmaz. Kod yalnız görülen fiyatla, bir kez alınır; cevap kaybolursa ikinci kez ücret gitmez. İade kargosu siparişin kendi barkodunu ve durumunu değiştirmez. Mesaj gitmezse kod kaybolmaz, yeniden gönderilir. İptal edilince kod da kalkar.

### P1-50 Toplu kargo barkodu
- Sahip: Claude · Önkoşul: P1-42 · Durum: Tamam; gerçek Geliver hesabıyla denenmedi
- Sonuç: Hazırlanacak siparişlerin fiyatları tek listede görünür, barkodları arka arkaya çıkar ve tek dosyada yazdırılır.
- Kabul: Her barkod siparişin kendi kapısından, yalnız satırında görülen fiyatla alınır; aynı siparişe ikinci barkod alınmaz. Bakiye bitince durur. Adresi ya da telefonu eksik olan ayrı durur. Etiket küçültülmez; A4'te yalnız sığanlar dörtlü dizilir.

### P1-49 Toplu fatura
- Sahip: Claude · Önkoşul: P1-43 · Durum: Tamam; gerçek fatura firmasıyla denenmedi
- Sonuç: Faturası kesilmemiş siparişler tek listede; işaretlenenlerin faturası arka arkaya kesilir.
- Kabul: Firma bağlanmadan önceki sipariş, iptal edilen ve faturası olan listeye girmez. Her fatura siparişin kendi kapısından geçer: aynı sipariş iki kez kesilmez. Bilgisi eksik olan ayrı durur. Sayfadan çıkılınca kalanlar kesilmez, sonra yeniden listelenir.

### P1-48 SMS
- Sahip: Claude · Önkoşul: P1-40 · Durum: Tamam; gerçek Netgsm hesabıyla denenmedi
- Sonuç: Mağaza sahibi kendi Netgsm hesabını bağlar; sipariş haberleri müşteriye SMS ile gider, yazıları panelden değişir.
- Kabul: Mesaj müşterinin ödeme sayfasını bekletmez. Aynı haber bir siparişe bir kez gider; sipariş o durumda değilse gitmez. Gece 22.00–09.00 arası gelen haber sabaha kalır. Pazaryeri müşterisine yazılmaz. Ticari mesaj İYS kontrolüyle gider. Şifre şifreli durur, panelde görünmez.

### P1-47 Reklam ve ölçüm
- Sahip: Claude · Önkoşul: P1-40 · Durum: Tamam; gerçek Google, Meta ve TikTok hesabıyla denenmedi
- Sonuç: Mağaza sahibi yalnız bir numara yazar; ziyaretler, sepete eklenenler ve satışlar Google Analytics, Meta ve TikTok'ta görünür. Google Merchant için ürün listesinin adresi hazırlanır.
- Kabul: Ziyaretçi izin vermeden bu firmalara hiçbir istek gitmez, çerez yazılmaz. "Reddet" ile "Kabul et" aynı büyüklüktedir, karar sonra değiştirilir. Ad, e-posta, telefon, adres ve siparişin anahtarı gitmez. Satış bir kez sayılır; başarısız, iptal ya da ödemesi bekleyen sipariş sayılmaz. Ekip sayılmaz. Listede örnek, gizli, fotoğrafsız ve fiyatsız ürün olmaz.

### P1-46 Hepsiburada
- Sahip: Muhammet (başvuru), sonra Claude · Önkoşul: P1-45 · Durum: Bekliyor
- Sebep: Hepsiburada yalnız kendi listesindeki entegratöre anahtar verir. Satıcı panelinde entegratör seçer, "Servis Anahtarı"nı onun için alır. Codela listede yok; önce entegratör başvurusu, test ortamı ve Hepsiburada'nın kontrolü gerekir (developers.hepsiburada.com, Sıkça Sorulan Sorular 1 ve 12, 28 Aralık 2026).
- Hazır olan: ortak yürüyüş (`StoreAppMarket`). Farkı: sipariş önce paketlenir, durum siparişin satırlarından okunur, fatura link ile gider.

### P1-45 N11
- Sahip: Claude · Önkoşul: P1-44 · Durum: Tamam; gerçek N11 hesabıyla denenmedi
- Sonuç: N11 siparişleri panele düşer, etiketi basılır, stok Trendyol ve mağazayla birlikte aynı kalır, fatura N11'e gider.
- Kabul: P1-44'ün kabulleri N11 için de geçerlidir. Bir yerdeki satış öbür iki yerden düşer. Fatura linki tahmin edilemez, yalnız o faturayı açar.

### P1-44 Trendyol
- Sahip: Claude · Önkoşul: P1-42, P1-43 · Durum: Tamam; gerçek Trendyol hesabıyla denenmedi
- Sonuç: Trendyol siparişleri panele düşer, kargo etiketi panelden basılır, stok iki yerde aynı kalır, fatura Trendyol'a da gider.
- Kabul: Bir paket iki sipariş olmaz, aynı satış iki kez düşmez. Mağaza sahibi hangi adedin doğru olduğunu söylemeden stoğa dokunulmaz; fiyata hiç dokunulmaz. Dışarıdan gelen habere inanılmaz. Anahtarlar ve alıcının kimlik numarası mağazada açık durmaz. Trendyol'un müşterisine mağazadan e-posta gitmez.

### P1-43 Fatura firmaları
- Sahip: Claude · Önkoşul: P1-34, P1-41, P1-42 · Durum: Tamam; gerçek hesapla denenmedi
- Sonuç: Mağaza sahibi KolayBi, Bizim Hesap ya da Paraşüt hesabını bağlar, faturayı siparişten keser; PDF siparişe eklenir.
- Kabul: Cevap kaybolsa da aynı siparişe ikinci fatura kesilmez. Fatura ödenen tutardadır, tutmayan resmileşmez. Görülmeyen bilgiyle kesilmez. Kimlik numarası ve anahtarlar panele gelmez.

### P1-42 Geliver ile kargo barkodu
- Sahip: Claude · Önkoşul: P1-40, P1-41 · Durum: Tamam; gerçek Geliver hesabıyla denenmedi
- Sonuç: Mağaza sahibi siparişten kargo fiyatlarını görür, barkodu tek dokunuşla çıkarır; sipariş kargoyla birlikte kendiliğinden ilerler.
- Kabul: Aynı siparişe iki kez ücret gitmez, görülmeyen fiyatla alınmaz. Kapıda ödemede parayı almayan firma çıkmaz. İmzasız haber kabul edilmez, haberin sözüne inanılmaz. Anahtar açıkta durmaz.

### P1-41 Ekip ve yetkiler
- Sahip: Claude · Önkoşul: P1-40 · Durum: Tamam
- Sonuç: Mağaza sahibi yardımcısını davet eder; yardımcı panelde yalnız görevini görür ve yapar.
- Kabul: Panelin her kapısı her görevle denenir, listede olmayan kapalıdır. wp-admin ve WooCommerce kapıları kapalıdır, ödünç yetki istekten sonra kalmaz. Görev, davet e-postasından şifre konunca başlar. Çıkarılan kişi hemen dışarıda kalır.

### P1-40 Bağlantılar ve Ekip ekranları
- Sahip: Claude · Önkoşul: P1-10 · Durum: Tamam; ekip P1-41, bağlantılar P1-42 … P1-53 ile çalışıyor
- Sonuç: Taslaktaki iki sayfa panelde görünür.
- Kabul: Satış yapan mağazanın sahibi görmez, sayfa hiçbir bilgi almaz.

### P1-39 Sepette kalanlar
- Sahip: Claude · Önkoşul: P1-10 · Durum: Tamam
- Sonuç: Ödemeyi bitirmeyen müşteri panelde görünür, tek dokunuşla hatırlatılır.
- Kabul: İzin vermeyene mesaj gitmez, alışverişi süren sepet listelenmez.

### P1-38 Yeni sipariş
- Sahip: Claude · Önkoşul: P1-25, P1-33 · Durum: Tamam
- Sonuç: Telefonla ya da mağazada yapılan satış panelden siparişe yazılır.
- Kabul: Sipariş düğmedeki tutardadır, eksik formdan yarım sipariş kalmaz, aynı form iki sipariş yapmaz.

### P1-37 Panelde yorumlar
- Sahip: Claude · Önkoşul: P1-10 · Durum: Tamam
- Sonuç: Mağaza sahibi yorumu panelden okur, yayınlar, cevaplar.
- Kabul: Yorumu yazanın ürünü alıp almadığı görünür, cevap yorum sayılmaz, puan doğru kalır.

### P1-36 Karar senin kartları
- Sahip: Claude · Önkoşul: P1-24, P1-27 · Durum: Tamam
- Sonuç: İade isteği ve havale bildirimi ilk sayfadan tek dokunuşla cevaplanır; dekont siparişte görünür.
- Kabul: Kart eski bilgiyle işlem yapmaz, aynı iş iki yerde sayılmaz.

### P1-35 İade kargo kodu
- Sahip: Claude · Önkoşul: P1-24 · Durum: Tamam
- Sonuç: Onaylanan iade isteğinde kargo kodu iki dokunuşla müşteriye gider.
- Kabul: Kod yalnız onaylı istekte gönderilir, konuşmada kalır, müşteriye yazmak onayı kaldırmaz.

### P1-34 Panelde fatura
- Sahip: Claude · Önkoşul: P1-10 · Durum: Tamam
- Sonuç: Sipariş sayfasından fatura bilgileri kopyalanır, kesilen PDF eklenir, müşteriye gönderilir.
- Kabul: Vergi numarası dokunmadan görünmez, dosyayı sahibinden ve müşterisinden başkası açamaz, PDF olmayan dosya alınmaz.

### P1-33 Siparişi düzenle
- Sahip: Claude · Önkoşul: P1-24, P1-30 · Durum: Tamam
- Sonuç: Mağaza sahibi siparişin adedini, bedenini, ürünlerini ve teslimat adresini panelden değiştirir. Panelde görünmeyen mahalle de teslimat adresine eklendi.
- Kabul: Yeni toplam düğmede yazanla aynıdır, stok ve vergi doğru kalır, ödenmiş siparişin tutarı değişmez.

### P1-32 Merkez konuşmasına fotoğraf
- Sahip: Claude · Önkoşul: P1-28 · Durum: Tamam
- Sonuç: Müşteri sorunun ekran görüntüsünü konuşmaya atar, ekip de fotoğrafla cevap verir.
- Kabul: Fotoğraf sunucuda açık durmaz, konum bilgisi taşımaz, konuşmanın iki tarafından başkası göremez, konuşmayla silinir.

### P1-31 Telefona bildirim
- Sahip: Claude · Önkoşul: P1-24 · Durum: Tamam
- Sonuç: Mağaza sahibi sipariş, havale ve mesajı panel kapalıyken de telefonundan öğrenir.
- Kabul: Bildirim standarda uygun şifrelenir ve müşterinin adını taşımaz. Her sipariş bir kez haber olur, müşterinin sayfası beklemez. Uydurma adres kabul edilmez. Çıkan, şifresi değişen ya da yetkisi alınan kişiye haber gitmez.

### P1-30 Beden ve renk
- Sahip: Claude · Önkoşul: P1-9 · Durum: Tamam
- Sonuç: Mağaza sahibi ürününe beden ve renk ekler, WordPress'e girmez.
- Kabul: Kalan seçeneğin numarası, fiyatı ve stoğu değişmez. İkinci dokunuş seçenekleri ikiye katlamaz. Hatalı alan hiçbir şeyi değiştirmez. WordPress'te başka türlü kurulan seçenek bozulmaz.

### P1-29 Mağazayla büyüyen menü
- Sahip: Claude · Önkoşul: P1-9 · Durum: Tamam
- Sonuç: Yeni mağaza sahibi yalnız işine yarayan sayfaları görür; Vitrin alt menünün ortasındadır.
- Kabul: Her aşamada dokuz sayfanın hepsine ulaşılır. Menü küçülmez. Satışı olan mağaza tam menüyle başlar.

### P1-28 Codela Merkez'de kalan ekranlar
- Sahip: Claude · Önkoşul: P1-16 · Durum: Tamam
- Sonuç: Mağaza sahibi yenilemeyi, mağazasının açılmadığını ve cevabı bildirimlerden görür; giriş iznine, mağazasını kapatmaya ve bilgilerini indirmeye kendisi karar verir.
- Kabul: Ekip izinsiz giremez, izin kapanınca içeride kalamaz. Yenileme e-postası her tarih için iki kez, istemeyene hiç gitmez. Ölçülmemiş süre gösterilmez. Kimse başkasının bildirimini ya da bilgisini göremez.

### P1-18 Kayıtlı adresi olmayan üyenin kasası
- Sahip: Claude · Önkoşul: yok · Durum: Tamam
- Sorun: Klasik kasada giriş yapmış ama kayıtlı adresi olmayan müşteri “Siparişi onayla”ya basınca hiçbir şey olmuyordu. Kayıtlı adresleri denetleyen kod, seçilecek adres yokken de siparişi durduruyordu. 1.2.67 sürümünde de vardır.
- Kabul: Kayıtlı adresi olmayan üye sipariş verir; kayıtlı adresi eksik olan yine durdurulur. Test eski kodda düşer, yeni kodda geçer.

### P1-20 Sipariş alındı sayfası
- Sahip: Claude · Önkoşul: yok · Durum: Tamam · Depo: codela-storefront (#374)
- Sonuç: Alıcının siparişten sonra gördüğü sayfa temanın ölçülerinde görünür; havale seçen müşteri banka hesabını özetin hemen altında bulur.
- Kabul: Kapıda ödeme, havale ve başarısız siparişte 320, 393 ve 1000 pikselde taşma yok. Onay işareti yalnız geçerli siparişte çıkar.

## P2 — İlk müşteri

### P2-1 İlk müşteri ve hukuki hazırlık
- Sahip: Muhammet · Destek: Duet · Önkoşul: P0-1 · Durum: Bekliyor
- İş: Aday işletme, sözleşme, KVKK görüşü, mesafeli satış ve iade metinleri.
- Kabul: Muhammet'in özel belgesinde kayıtlı. Depoya kişisel veya ticari bilgi yazılmaz.
- Not (18 Aralık 2026): Claude, Muhammet'in isteğiyle örnek metinleri özel bir Claude belgesinde hazırladı (hizmet sözleşmesi, ön bilgilendirme formu, mesafeli satış sözleşmesi, cayma ve iade politikası, KVKK aydınlatma metni, çerez ve ileti onayı). Muhammet'in 18 Aralık kararı: avukat incelemesi yapılmayacak; metinler resmî kaynaklarla karşılaştırılarak kullanılır, hukuki sorumluluk satıcıdadır.

### P2-2 Canlı mağazanın kurulması
- Sahip: Claude · İnceleyen: Codex · Onay: Muhammet · Önkoşul: P1-6, P2-1 · Durum: Bekliyor
- İş: Seçilen hosting'de kurulum tarifiyle canlı mağaza; canlı POS bağlantısı Muhammet ve satıcı tarafından yapılır.
- Kabul: Mağaza açık, deneme ürünü kaldırıldı, canlı POS satıcının hesabına bağlı.
- Not: Canlı mağazada Codela bölgesi Türkiye seçilir, KVKK modülü açılır ve satıcı bilgileri doldurulur; aksi halde ödeme sayfasında mesafeli satış sözleşmesi ve ön bilgilendirme onayı görünmez (kurulum tarifi bunları henüz yapmıyor).
- Not: Ücretsiz kargo eşiği kuruluyorsa eşik kupondan önce hesaplanır (WooCommerce ücretsiz kargo ayarında "Apply minimum order rule before coupon discount" açık; Muhammet'in 18 Aralık kararı, P1-3 bulgusu).

### P2-3 Yedek, izleme ve güncelleme rutini
- Sahip: Codex · İnceleyen: Claude · Önkoşul: P1-2 · Durum: Tamam
- İş: Günlük yedek, kesinti bildirimi, eklenti ve tema güncelleme adımları.
- Kabul: Yedekten ayrı bir ortama geri dönüş bir kez denendi ve süresi yazıldı. Kesinti bildirimi deneme ile doğrulandı.
- Çıktı: [Müşteri hesabında yedek, izleme ve güncelleme rutini](yedek-izleme.md). [Sentetik WordPress provasında](https://github.com/muhammetdkaya/codela/actions/runs/50203099111/job/154829064336) geri dönüş 5,290 saniye sürdü. Yerel HTTP alıcısı kesinti ve düzelme bildirimlerini aldı.

### P2-4 İlk gerçek sipariş (P2 kapısı)
- Sahip: Muhammet · Rapor: Dot ve Duet · Önkoşul: P2-2, P2-3 · Durum: Bekliyor
- Kabul: README'deki P2 kapısı.

## P3 — Otomasyon

Bu görevler P2 kapısından sonra ayrıntılandırılır; o zamana kadar yalnız tasarım notu yazılabilir.

| Kimlik | Görev | Eski kartlar | Durum |
| --- | --- | --- | --- |
| P3-1 | Kayıt ve Codela aboneliği ödemesi | L04, L05 | Ertelendi |
| P3-2 | Seçilen hosting firmasında API ile site açma | N05, N06, P01–P06 | Ertelendi |
| P3-3 | Kendi hostingiyle gelen satıcı | B01, B03, E01–E06, M01–M06 | Ertelendi |
| P3-4 | e-Fatura ve kargo | J01–J06 | Kargo P1-42 ile başladı; e-Fatura ertelendi |
| P3-5 | SVN yazma koruması ve WordPress.org'da 2.1 | A05, B04, S01–S04 | Ertelendi |
| P3-6 | Brain ajanları ve uzaktan işlem | R02–R06 | Ertelendi |
