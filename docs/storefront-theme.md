## 29 Kasım 2026 — Projeler yönetimi (eklenti 1.2.45 adayı)

Aynı 1.2.45 adayına Müşteri Kazanımı alt sekmeleri eklendi: URL üretimi ve ayar görünümü ortak `subtab` kullanır; kayıt sonrası dönüşler aynı URL üreticisiyle ilgili sekmede kalır. Güncel main yayın manifesti korundu. Dört sekme ve geçersiz sekme dönüşü growth testinde doğrulanır.

Proje listesi destek modülüyle aynı record-page/panel ve AJAX yönlendiricisini kullanır. Eksik portal parametreleri allowlist'e eklendi; liste detayı, tür sekmeleri, arama ve yeni teslimat artık bağlamı kaybetmez. Mobilde müşteri/konu iki satır, filtre/arama iki sıra; dikey sekme büyümesi kaldırıldı. Brain Projeler kategorisini ve müşteri/proje/durum açıklamasını gösterir. Türkçe PO/MO etiketleri tamamlandı; eski MO kayıtları korundu. Proje detayına ilişkili talepler/teslimatlar ve proje seçili yeni teslimat eklendi.

Yerel PHP 8.5 sözdizimi, portal yetki/yaşam döngüsü, liste/detay/yeni teslimat render kontrolleri, JS syntax ve katalog korunması başarılı. Yerel Chromium socket kısıtı nedeniyle başlatılamadı; canlı/mobile görsel kabulü bekliyor. CI ve dağıtım henüz doğrulanmadı. Storefront kaynak/sürüm değişmedi.

## 1 Kasım 2026 — Codela 1.2.5 GitHub’da yayımlandı

Eklenti **1.2.4 → 1.2.5**, tema **0.1.192 değişmedi**. [PR #24](https://github.com/muhammetdkaya/codela/pull/24) birleştirildi; kaynak ve v1.2.5 etiketi `ef89feaecb3c016a41042d8039967f80dffa5397`. Tema ayarları ortak Codela kart/başlık/liste/switch/düğme tasarımını kullanır; native kayıt, yetki/nonce ve demo/güncelleme motorları korunur. Ürün sürümü, CODELA_VERSION, build işareti ve readme 1.2.5 ile eşleşir.

[GitHub Release v1.2.5](https://github.com/muhammetdkaya/codela/releases/tag/v1.2.5) yayımlandı; taslak veya ön sürüm değildir. [Yayın koşusu 41295624228](https://github.com/muhammetdkaya/codela/actions/runs/41295624228) başarılı: PHP lint, tema schema/updater/render/cache/yetki testleri ve deterministik paket doğrulaması geçti. ZIP **996 dosya / 7.592.703 bayt**, tek `codela-commerce-toolkit/` kökü. SHA256 `f86a0d628f6886837cbd4ef4d3eb7466f405b9824cee137a325769bf8c13800c`; yayın günlüğü, Release notu ve GitHub asset digest eşleşir. ZIP ve checksum eki mevcuttur. Önceki yerel Chromium açık/koyu altı genişlik ve Google/repeater/demo kontrolleri geçerlidir; yeni gerçek WP/Woo/cihaz kabulü iddia edilmez.

Yayın yalnız GitHub’dadır; FTP, WordPress.org veya müşteri mağazası kurulumu yapılmadı. Yeni yayın akışı yalnız açık `.releases/github.json` sürüm/kaynak bildirimi ile çalışır. Sıradaki adım ZIP'in WordPress üzerinden kurulması ve gerçek yönetim panelinin kontrolüdür; tema paketi güncellenmez.

# Codela — güncel Storefront durumu

## 1 Kasım 2026 — Tema ayarları ortak Codela arayüzüne uyarlandı

Tema yönetimi, eklentinin Genel ayar ekranındaki `codela-card`, başlık/ikon, liste satırı, switch ve düğme bileşenlerini kullanır. Tema durumu, kurulu/kararlı sürümler, son kontrol ve native işlemler tek karttadır. Header/Ürün/Footer alanları tek görünüm kartında ve tek kayıt formunda hizalanır. Google formu mevcut temadan gelir; alanları aynı ölçü ve renklerle düzenlenir. Demo kurulumu da ortak kart, düğme ve erişilebilir ilerleme alanını kullanır. Yeni alt sayfa, görünüm seçeneği, font, ikon paketi veya bağımlılık eklenmedi.

Checkbox alanlarında gerçek etiket, açıklama bağlantısı, 44px hedef ve kapalı değeri gönderen hidden alan korunur. Repeater kopyaları açıklama kimliğini de günceller. Görünüm kaydı, Google kimlik bilgileri, tema işlemleri ve demo ayrı native akışlarda kalır. Mevcut ayarlar, şema doğrulama, yetki/nonce, güncelleme ve demo sunucu motorları değiştirilmedi. CSS/JS önbellek sürümleri 3.0.0 / 2.2.0 oldu; ürün sürümleri Codela 1.2.4 ve Storefront 0.1.192 olarak kaldı.

Doğrulama: yerel PHP 8.3 sözdizimi ve üretim schema/updater/render testleri; Chromium 153 üzerinde 320/390/600/768/1024/1440px × açık/koyu 12 görünümde taşma ve 44px anahtar; etiket/Space ile aç-kapa, kapalı form değeri ve diğer alanların korunması; reduced-motion; mevcut Storefront Google formunun ayrı POST/boş secret davranışı; AJAX sonrası tekrar bağlanmayan repeater/demo; satır ekleme, sıralama, silme ve açıklama ilişkileri başarılı. Sürüm servisi hatası, kurulu olmayan/etkin olmayan tema, sınırlı yetki ve multisite aksiyon görünürlüğü de kontrol edildi. Masaüstü/mobil açık ve koyu ekran çıktıları incelendi. Bunlar izole üretim PHP/CSS/JS testleridir; gerçek WP/Woo kurulumu veya fiziksel Safari kabulü değildir.

Kaynak `codex/theme-settings-design-2026-11-01` dalı için hazırlanmıştır. GitHub PR incelemesi sonrası paket/yayın yapılabilir; bu çalışmada main, Release, FTP veya müşteri kurulumu değişmez. Mevcut kota tercihi doğrultusunda yerel testler kullanıldı; commit `[skip ci]` taşır. Sonraki adım PR farkını inceleyip eklenti güncellemesini yayımlamaktır. Mağaza temasının frontend dosyaları ve dondurulmuş ilk kurulum paketi değişmedi.

## 24 Ekim 2026 — Actions kullanmadan 1.2.4 paket hazırlığı

Codela **1.2.3 → 1.2.4**: main üzerindeki PR #23 mobil bildirim biçimi/otomatik sayaç ve PR #17 Kurumsal etiketi düzeltmeleri farklı kurulumların sürüm kontrolünde ayırt edilebilsin diye paketlenir. Bu çalışmanın runtime farkı yalnız plugin header ve CODELA_VERSION değeridir; readme sürüm/notları güncellendi. WordPress.org yayını talep edilmedi.

996 paket dosyasının tümü `2e6b87495062163b179c6f847b98f9fd1702ce0d` ağacındaki Git blob hash'leriyle karşılaştırıldı; yalnız iki amaçlı sürüm/not dosyası farklıdır. Tek köklü ZIP CRC ve sürüm kontrolleri geçti: 7552100 bayt, SHA256 `8f1cdc1464342b207694c61668701106f3edc664065df0f727ca64f566db42b1`. Geliştirme araçları, testler ve Git dosyaları ZIP'te yoktur. Son dört runtime dosyası eski 1.2.3 Library ZIP'inden değil güncel depodan alınmıştır.

Yerel free-edition kontrolü ve module-toggle state-machine testi başarılı. Runtime için önceki başarılı gerçek GitHub koşuları yeniden doğrulandı: 40077506969 (mobil/sayaç/güvenlik), 40077507002 (WP/Woo endpoint), 40077840592 (main doğrulama/dağıtım). Bunlar yeni 1.2.4 koşusu değildir. Bu ortamda PHP yok; tarayıcı binary indirmesi başarısız, yeni PHP/browser/gerçek mağaza kabulü çalıştırılmadı. Kullanıcının kota talebi nedeniyle commit [skip ci] ile gönderilir; yeni FTP veya Actions çalışması başlatılmaz.

Tema **0.1.158** korunur: mevcut Release ve stable manifest doğrulandı, yeniden üretilen ZIP `bac55c73a46f91ab89dfca2a6aea99983cdeb7f85c2f2cbcd0a288d0fb4c3d47` ile aynıdır. Yerel 24 paket, cart-race ve cart-sync testleri geçti. Eski tema PR #14/#66/#67 ve eklenti PR #16 güncel kodla karşılandığı için kapatıldı; eski dallar birleştirilmedi.

**Açık:** Eklenti GitHub Release/ZIP eki henüz yayımlanmadı: bağlantı araçlarında Release yazma yok, tarayıcı GitHub oturumu kapalı. Sıradaki adım hazırlanmış 1.2.4 kaynağı için v1.2.4 Release oluşturup bu doğrulanmış ZIP'i eklemek. AZ Seramik ve diğer müşteri kurulumlarına yükleme yapılmadı. Tema güncellemesi Codela → Tema → Şimdi kontrol et → Şimdi güncelle; eklenti paketi native Eklentiler → Yeni ekle → Eklenti yükle üzerinden yüklenir. Tam WP/Woo güncel tema matrisi, codela PR #14 performans bütçesi, fiziksel cihaz ve gerçek Google/ödeme kabulü tamamlandı denmez.



## 24 Ekim 2026 — Bildirim sayacı codela.dev yayını doğrulandı

Kullanıcı onayıyla [PR #23](https://github.com/muhammetdkaya/codela/pull/23) `a6e5cbfa07ed35b45f4707a78635af25eb39abba` olarak birleştirildi. Kaynak `1c6f82b4b29119976b2b556cfdba6a061c62532d` için [mobil/sayaç/PHP güvenlik testleri](https://github.com/muhammetdkaya/codela/actions/runs/40077506969) ve [gerçek WordPress/Woo endpoint kabulü](https://github.com/muhammetdkaya/codela/actions/runs/40077507002) başarılı. [Main dağıtımı](https://github.com/muhammetdkaya/codela/actions/runs/40077840592) validate, deploy ve layout-performance aşamalarının tümü başarılı: 08:25:09 UTC, 996 dosya doğrulandı, 3 dosya aktarıldı ve 993 dosya sunucuda yeniden kullanıldı. Özel geri alma artefaktı saklandı. Sürüm 1.2.3 korundu; WordPress.org yayını yapılmadı.

**AZ Seramik henüz güncellenmedi.** Yönetici oturumu ve normal paket yükleme yolu mevcut; kurulu dosyaların güvenli geri alma kopyası ve hedef fark kontrolü için hosting erişimi bekleniyor. Kurulu 1.2.3'ün repo ile byte-byte aynı olduğu varsayılmamalı. Hosting erişimi sonrası yalnız ilgili eklentiyi yedekle/karşılaştır, onaylanmış düzeltmeyi uygula ve gerçek masaüstü/mobil sayaç davranışını doğrula. Müşteri siparişi veya sahte canlı bildirim oluşturma. Önceki taslak kayıtları bu kaynak için tamamlandı; AZ uygulaması açık kalır.


## 24 Ekim 2026 — Mobil yönetim menüsü bildirim düzeltmesi (taslak)

Kullanıcının sonraki onayıyla otomatik sayaç yenileme de eklendi: yalnız görünür Codela yönetim panelinde 30 saniyelik sorgu; gizli sekmede durur ve dönüşte gereken sorguyu yapar. Tek istek, 15 saniye timeout, hata halinde son bilinen sayı ve 60–300 saniye geri çekilme; 401/403 sonrası yeniden yüklemeye kadar durma. Masaüstü ve açık mobil kopya eşzamanlı güncellenir. Ayrı nonce, manage_options ve POST korumalı uç nokta yalnız sayı/yerelleştirilmiş etiket döndürür; Brain önbelleği zorla temizlenmez. Gerçek push veya kesin teslim süresi değildir. Sayaç yaşam döngüsü, PHP yetki sınırları ve gerçek WordPress endpoint testleri eklendi; son PR CI sonuçları esas alınmalıdır. Bu ekleme yayın onayı değildir, taslak henüz dağıtılmadı.

[PR #23](https://github.com/muhammetdkaya/codela/pull/23): AZ Seramik yönetim panelinde mobil Bildirimler eyleminin aşırı oval görünümü yeniden üretildi. Masaüstü düğmesinin `border-radius: 50% !important` kuralı mobil klona taşınıyordu; yalnız popup eylemlerindeki mevcut 12px kurala öncelik eklendi. Masaüstü düğmesi, gezinme ve ayarlar değişmez. Gerçek CSS ve mobil kontrolcü ile 320/390/768/1100px açık/koyu tema ve etkileşim regresyon testi eklendi. Yerel Node sözdizimi/modül testleri başarılı; son kaynak için GitHub CI sonucu kontrol edilmelidir. Eklenti sürümü 1.2.3 korunur. Taslak dal henüz birleştirilmedi veya dağıtılmadı; AZ Seramik kurulu dosyaları değişmedi. codela.dev dağıtımı AZ güncellemesi yerine geçmez.


## Son doğrulanmış devam noktası — 24 Ekim 2026: Kurumsal fatura etiketi

[PR #17](https://github.com/muhammetdkaya/codela/pull/17) güncel main ile eşitlendi ve `719cf82b0d7956cca9a62a711aa60ffb1f865e32` olarak birleştirildi. AGENTS.md eşzamanlı ekleme çakışması güncel kayıtlar korunarak çözüldü. Türkiye ortak checkout şeması `Corporate` anahtarını kullanır; kaynak PO ve derlenmiş MO üzerinde `Corporate → Kurumsal`, `Individual → Bireysel` doğrulandı. Tek runtime değişikliği etikettir; `company` veri değeri, Classic/Blocks ödeme, adres kaydı ve TCKN/VKN doğrulama kodları değişmedi. Eklenti sürümü **1.2.3** korunur; bağımsız tema değiştirilmedi.

**Doğrulama:** Test kaynağı `61ad386bf6ccc409be1283ccf9f3210d4c6f3556` ile merge dosya ağacı aynıdır (`de53dc596d8613b5eb2201f2617cd5c71e059b60`). [PHP/JS, tema tarayıcı ve dağıtım güvenlik kontrolleri](https://github.com/muhammetdkaya/codela/actions/runs/40070846816), [free-edition](https://github.com/muhammetdkaya/codela/actions/runs/40070840874), [izole WordPress modül çıktısı/dar ekran kontrolleri](https://github.com/muhammetdkaya/codela/actions/runs/40070840883) başarılı. Main [free-edition](https://github.com/muhammetdkaya/codela/actions/runs/40071041915) de başarılı. Yerel PHP bulunmadığından PHP kontrolleri GitHub CI üzerinde yürütüldü.

**Dağıtım:** [40071041905](https://github.com/muhammetdkaya/codela/actions/runs/40071041905) validate, deploy ve layout-performance aşamalarının tamamı başarılı. 24 Ekim 2026 **09:40:36 Türkiye saati**: codela.dev üzerinde `719cf82b0d7956cca9a62a711aa60ffb1f865e32` dağıtıldı; **995 dosya doğrulandı, 1 dosya aktarıldı, 994 sunucuda yeniden kullanıldı**. Özel geri alma paketi saklandı. WordPress.org yayını yapılmadı.

**Açık kalan:** AZ Seramik kurulu eklenti sürümü, etkin çeviri kaynağı, gerçek ödeme/adres ekranlarında Bireysel–Kurumsal geçişi ve gerçek gateway işlemi doğrulanmadı. codela.dev dağıtımı AZ Seramik güncellemesi değildir. Sıradaki adım hedef kurulumda sürüm/çeviri kaynağını doğrulayıp ilgili checkout ve adres görünümünü kontrol etmektir; önceki fiziksel cihaz ve ödeme sağlayıcısı kabulleri kapanmış sayılmaz.

## Son doğrulanmış devam noktası — 21 Ekim 2026: Codela 1.2.3 canlı

Codela **1.2.2 → 1.2.3**, [PR #21](https://github.com/muhammetdkaya/codela/pull/21), kaynak `2d143bd252dff9d88e779fc2d94864cd3b71242d`; merge ağacı test edilen `faba586b8493126df74d811126af6fc4a2945ee0` ile aynıdır. Tema tek sayfada kurulum/güncelleme, kompakt görünüm, Google ve demo sunar. WordPress bağlantı kartı, görünüm tekrarı ve tema alt sayfaları kaldırıldı; eski URL'ler aynı panele gider. Modüllerde Hızlı İşlemler sonrasına tema durumu/yönetim kutusu eklendi ve toplu modül işlemlerinden ayrıldı. Genel → Vitrin Tasarımı rengi modül açmayı gerektirmeden kaydeder; eski etkin tema rengi bir kez korunarak aktarılır. Storefront'ta font tema, köşe sabit 12px; başka temalardaki bağımsız görünüm seçenekleri korunur. Tercih kontrolleri dar sütunlara ve uzun kanal etiketlerine uyarlanır; izin kayıt mantığı değişmez.

**Doğrulama:** [39583759768](https://github.com/muhammetdkaya/codela/actions/runs/39583759768) PHP/JS, bridge yetki/nonce/atomik kayıt/cache, renk aktarımı ve 320–1440px Chromium form testleri başarılı. [39583759157](https://github.com/muhammetdkaya/codela/actions/runs/39583759157) WP6.5.5/Woo9.0.2 ve WP7.1.3/Woo11.2.1 tam eklentide native demo/kurulum/güncelleme, bozuk ZIP reddi, AJAX panel, Genel/Tema kaydı ve mağaza kontrollerini geçti; kabul Storefront `b42775c7ec08017f58d016ec5f6c910a53f80ccf` kaynağına pinliydi. İlk denemede renk kontrolünün isteğe bağlı modül sekmesine bağlanması yakalandı; finalde Genel'e taşındı. Sonraki Storefront arama breakpoint düzeltmeleri kendi Chromium/WebKit kapılarında doğrulandı.

**Canlı:** [39584046094](https://github.com/muhammetdkaya/codela/actions/runs/39584046094) validate, FTPS ve performans ölçümü başarılı. Gerçek deploy **10:23:50Z**: `995 files verified`, 14 dosya aktarıldı/981 sunucuda kullanıldı. [Google ortak panel kontrolü 39584046164](https://github.com/muhammetdkaya/codela/actions/runs/39584046164) ve free-edition39584046033 başarılı. Mobil gerçek panel görüntüsü incelendi. WordPress.org yayını yapılmadı; diğer müşteri kurulumları güncellenmiş sayılmaz.

**Ayrı tema/sıradaki:** Storefront **0.1.156** [PR #74](https://github.com/muhammetdkaya/codela-storefront/pull/74), kaynak `d3606e53a74381afa2a367d6fce19a4faf19a169`. Tema PR CI39584643207 başarılı; ana dal dağıtımı/kararlı yayın kendi devam kaydından izlenir. Fiziksel cihaz, gerçek Google/gateway ve önceki LCP hedefleri açık kalır; demo canlıda çalıştırılmadı.


## 21 Ekim 2026 — Tek tema paneli ve responsive Hesabım (hazırlanıyor)

Tema 0.1.155 → 0.1.156; eklenti 1.2.2 → 1.2.3. Kullanıcının yeni kararı önceki Görünüm/Demo/Güncelleme alt sayfaları kararının yerini alır: Tema tek sayfadır; kurulum/güncelleme, kompakt Header/Ürün/Footer formu, Google entegrasyonu ve demo aynı yerde sunulur. WordPress bağlantı kartı ve Ortak görünüm grubu kaldırılır. Vurgu renginin kaynağı Vitrin Tasarımıdır; eski etkin tema rengi yetkili yönetici girişinde bir defa ortak ayara aktarılır. Storefront fontu temadan miras, köşeler sabit 12px; başka temalarda eklentinin bağımsız tasarım seçenekleri korunur.

Modüllerde Hızlı İşlemler'den sonra native tema durumunu ve yönetim/kurulum bağlantısını sunan modül biçiminde kutu vardır; modül toplu aç/kapa işlemlerine katılmaz. Native güncelleme/nonce/yetki, demo journal ve Google form sahipliği korunur. Eski tema alt sayfa URL'leri aynı birleşik paneli açar; güncel bağlantılar panelin bölümüne gider.

Masaüstü menü seçimi 44px yüzeyin üst/alt kenarına oturur. Hesap yatay belge hareketi yalnız ≤800px; masaüstü menü/içerik aynı satırda sabittir. Tercih formunda sabit minimum sütun genişliği ve tek satır metin zorlaması kaldırılır; uzun kanal başlıkları kırılır, seçim hedefleri 44px'tir. Tercih izin/POST/kayıt mantığı değiştirilmedi.

Yerel 24 tema paket testi, tema-köprü yetki/nonce/atomik kayıt/cache testleri ve ilgili PHP/JS sözdizimi geçti. Yerel tarayıcı çalıştırılabilir dosyası yok; tarayıcı/gerçek WP-Woo CI ve dağıtım doğrulaması bekliyor. Canlı/kararlı yayın yapıldı denmez. Fiziksel cihaz ve gerçek OAuth/ödeme kabulü bu işte yapılmış sayılmaz. Sıradaki: iki depoda CI, ardından doğrulanan kaynakların dağıtımı ve yayın durumu kaydı.


## Son devam noktası — 20 Ekim 2026: Codela 1.2.2 hazırlanıyor

Eklenti1.2.1→1.2.2. Mevcut Tema → Görünüm paneline yalnız etkin temanın korumalı entegrasyon formunu sunabilmesi için codela_theme_settings_integrations kancası eklendi; manage_options kontrolü korunur. Storefront0.1.154 Google ayarlarını bu alanda sunar, kimlik bilgisi/OAuth işleme temada kalır. Eski temalarda kanca boş çalışır. Dondurulmuş tema paketi ve WordPress.org yayını değişmedi.

Yerel tema-köprü testleri, capability/kanca testi ve PHP lint başarılı. CI/dağıtım bekleniyor; tamamlandı deneme. Sonraki adım CI ve canlı dağıtımı doğrulayıp1.2.2 yükleme ZIPini üretmek. Storefront153 header/boş sepet düzeltmesi zaten yayında;154 kalan hesap/Google işleri içindir.


## Son doğrulanmış devam noktası — 20 Ekim 2026: Codela 1.2.1 canlı

**Sürüm:** Codela 1.2.0 → 1.2.1. [PR #18](https://github.com/muhammetdkaya/codela/pull/18), kaynak `e01c85cbdcfcb51bcf81275ed49d58f9a3e19ab5`; merge ağacı test edilen `041b27c84fd96c4e16b2e98a1ee97e509f085c34` ile aynıdır.

**Biten:** Tema ayarlarının CSS/JS dosyaları tüm Codela panel girişlerinde hazırdır; AJAX geçişinde demo/repeater tek kez bağlanır, demo ekranından ayrılınca yeni batch başlamaz. Tema ayarları mevcut Codela button/card/input görünümü ve sade responsive alan satırlarını kullanır. Brain, yetkili panel girişinde mevcut 12 saat başarı/15 dakika hata önbelleğinden tema sürümünü kontrol eder; yeni kararlı sürüm varsa Güncelleme bağlantısı gösterir. Brain render ve mağaza ziyaretçisi ağ isteği başlatmaz. Native yetki/nonce/paket doğrulaması korunur.

**Doğrulama:** PHP/JS, cache/AJAX lifecycle ve free-edition kontrolleri başarılı. [Tema yönetimi 39366476356](https://github.com/muhammetdkaya/codela/actions/runs/39366476356): WP6.5.5/Woo9.0.2 ve güncel WP/Woo gerçek yönetici oturumunda genel ayardan Tema/Demo geçişi, belge yenilenmeden stiller ve çalışan kontroller, kayıt ve native sepet/ödeme başarılı. [Tam Storefront matrisi 39366476326](https://github.com/muhammetdkaya/codela/actions/runs/39366476326): tema `026e757bdff6beb1a977537d7272bd56f8718a16`, iki nesil WP/Woo × Chromium/WebKit geçti. İlk güncel ortam WordPress indirmesinde DNS timeout verdi; kod değişmeden yeniden koşu geçti. Mobil ayar ve hesap görüntüleri incelendi.

**Dağıtım:** [Ana dal validate+FTPS 39367049497](https://github.com/muhammetdkaya/codela/actions/runs/39367049497), gerçek deploy günlüğü **03:59:14Z**: 995 dosya doğrulandı, 9 aktarıldı/986 sunucuda kullanıldı. Public HTML e01c85cb release yolunu kullanır. WordPress.org yayını yapılmadı; diğer mağazalarda eklenti 1.2.1 kurulmuş sayılmaz.

**Ayrı tema:** Storefront 0.1.151 [PR #70](https://github.com/muhammetdkaya/codela-storefront/pull/70), hesap/masaüstü ürün restorasyonu, arama/ikon/kompakt ürün sepeti. Tema dağıtım ve stable durumu kendi deposunun AGENTS/teknik belgesinden izlenir. Önceki fiziksel Safari/gerçek ödeme ve LCP kabul işleri açık; bu iş yeni performans kabulü değildir.

## Son doğrulanmış durum — 19 Ekim 2026: Tema yönetimi, demo ve native güncelleme CANLIDA

Bu kayıt aşağıdaki bekleyen uygulama notlarını kapatır. **Codela 1.1.8 → 1.2.0**, tema settings API **1.1.0 → 1.2.0**, Storefront **0.1.141 → 0.1.142**.

**Tamamlanan:** Codela → Tema, Görünüm / Demo kurulumu / Güncelleme olarak sadeleştirildi. Site adı/logo/simge, primary menü ve ana sayfa ataması WordPress kaynaklarını kullanır; ayrı marka/menü seçimi ve Codela Sayfalar ara ekranı kaldırıldı. Native sayfa alt paneli korunur. Ortak vurgu/köşe tek tema kaynağında; font temadan miras alınır. Eski option→sayfa aktarım/yönlendirme yolları kaldırıldı. Şablon editörünü geliştirmek kapsam dışıdır. Panel ortak cdl-layout ile kurulur; ilk turda görülen kart/form tıklama çakışması z-index/force-click yaması olmadan aynı yerleşim bileşimiyle düzeltildi.

**Demo:** 10 özgün optimize WebP (toplam **889682 bayt**), 8 kategori, 10 ürün (1 değişken / 2 varyasyon), ana sayfa/hakkımızda/iletişim ve native menü. 38 küçük iş, journal/marker/DB lease; kesinti sonrası devam, tekrar/kopya ve mevcut içerik üzerine yazma koruması. Ana sayfa/menü ataması açık tercih. Eksik Woo sayfaları yalnız istenen role kapsamlanmış **WC_Install::create_pages()** ile, tam native blok içeriği ve site diliyle oluşturulur; sahte yasal politika/form motoru eklenmez. Görseller tema ZIP'i dışında, yalnız kurulumda indirilir; mağaza kendi medya kütüphanesini kullanır. **Canlıda demo çalıştırılmadı; mevcut sayfalar, ana sayfa ataması, ürünler ve siparişler değiştirilmedi.**

**Güncelleme:** WordPress Update URI/native Theme_Upgrader, 12 saat başarı/15 dakika hata önbelleği ve elle kontrol; kurulum öncesi gereksinim/URL/SHA256/ZIP doğrulaması. Kullanıcının native otomatik güncelleme tercihi korunur. Geliştirme FTPS yayını ile kararlı müşteri yayını ayrıdır. Dondurulmuş 0.1.1 snapshot değiştirilmedi; artık offline kurulum fallback'i değildir.

**Kaynak/kabul:** [Eklenti PR12](https://github.com/muhammetdkaya/codela/pull/12), [native Woo sayfaları PR13](https://github.com/muhammetdkaya/codela/pull/13), eklenti kodu `48fc04433f352ac42e891cf8ea232250dfdd482a`; [tema PR60](https://github.com/muhammetdkaya/codela-storefront/pull/60), tema kodu `893057b88667ff994b0f76dd5c798e17772aed13`. [Native kurulum/güncelleme 39198518502](https://github.com/muhammetdkaya/codela/actions/runs/39198518502) ve [eksik native sepet/ödeme + gerçek browser form kabulü 39199442119](https://github.com/muhammetdkaya/codela/actions/runs/39199442119): WP6.5.5/Woo9.0.2 ve WP7.1.3/Woo11.2.1, tam eklenti/MariaDB başarılı. Geçerli subscriber nonce ve GET reddi, bozuk ZIP reddi, gerçek 0.1.141→0.1.142 güncellemede ayar/içerik korunumu, native varyasyon/medya, tekrar ve eşzamanlılık doğrulandı. [Sayfa paneli 39198518603](https://github.com/muhammetdkaya/codela/actions/runs/39198518603) iki sürüm × Chromium/WebKit başarılı. Tema paket/PHP/JS ve genel browser kapıları başarılı. Demo mobil hero641.4375px, belge4180px, footer4179.59375px; boş son alan yok. Görsel artefaktlar native belge geçişi tamamlandıktan sonra alınır.

**Canlı:** [Eklenti validate+FTPS 39199624290](https://github.com/muhammetdkaya/codela/actions/runs/39199624290), **04:29:38 UTC**, 995 dosya doğrulandı (1 aktarıldı, 994 kullanıldı); [tema validate+FTPS 39199627256](https://github.com/muhammetdkaya/codela-storefront/actions/runs/39199627256), **04:35:09 UTC**, deployed/checks passed. Önceki ana eklenti yayını 39198962102 de success. Yeni demo JS public release yolunda kaynakla byte-byte aynı, SHA256 `9c3bb058070d03f738880e583fb77011d0fb64df210dafa168eaf31f2de842c6`; 10 public demo görselinin SHA256'ları doğrulandı.

**Kararlı yayın:** [39200296823](https://github.com/muhammetdkaya/codela-storefront/actions/runs/39200296823) success; [v0.1.142](https://github.com/muhammetdkaya/codela-storefront/releases/tag/v0.1.142) public, draft/prerelease değildir. ZIP **130247 bayt**, SHA256 `94232756dc0d9d63fc3e07de92ac6c02d14a14b87788788b94ef09c92af5de13`; manifest ile GitHub'ın asset digest'i aynıdır. Public stable/manifest.json sürüm0.1.142 ve source893057b8'i verir. WordPress.org yayını yapılmadı.

**Kapanış/sınırlar:** Bu uygulama, kabul, canlı ve kararlı yayın kapsamı tamamlandı; yeniden kurmayın. Kullanıcı demo isterse Codela → Tema → Demo kurulumu → Demoyu yükle. Canlı yönetici oturumunda manuel kullanım, fiziksel Safari ve gerçek ödeme sağlayıcısı ayrıca test edilmiş sayılmaz. Önceki ürün/10 dolu bölüm LCP ve saha INP açık işleri bu yönetim çalışmasıyla kapanmaz. Yeni frontend yük/performans kazancı yüzdesi iddia edilmez.


## 19 Ekim 2026 — Tema yönetimi, native güncelleme ve demo (doğrulama sürüyor)

Kullanıcı onayıyla tema paneli **Görünüm / Demo kurulumu / Güncelleme** olarak sadeleştirildi. Site adı, logo, simge, menü konumu ve ana sayfa ataması WordPress kaynaklarına aittir. Codela Sayfalar ara ekranı ve eski option→sayfa geçiş yolları kaldırılır; native sayfa alt paneli korunur. Tema şablon editörünü geliştirmek kapsam dışıdır. Eski ayar/sürüm uyumluluk katmanı istenmedi. Bu kararlar aşağıdaki tarihli ayrı Header/Footer alt menüleri kuralının yerini alır.

**Sürümler:** Codela 1.1.8 → **1.2.0**, theme settings API 1.1.0 → **1.2.0**, Storefront 0.1.141 → **0.1.142**. Ortak vurgu/köşe tek tema ayarından gelir; yazı tipi temadan miras alınır; başka temaların bağımsız eklenti görünümü korunur. Yeni yönetim/demo varlıkları mağaza ziyaretçilerine yüklenmez.

**Güncelleme:** Native Update URI hook + WordPress Theme_Upgrader; GitHub `stable/manifest.json` ve immutable GitHub release ZIP, SHA256, gereksinim kontrolü, 12 saat başarı / 15 dakika hata önbelleği. Codela paneli native mekanizmayı kullanır. Eski 0.1.1 paket artık offline kurulum fallback'i değildir; snapshot değiştirilmedi. Test sitesi FTPS ile kararlı müşteri yayını ayrılır; `.releases/storefront.json` yalnız test edilmiş kaynak için açık yayın talebidir.

**Demo:** Ayrı, toplam ~890KB olan 10 özgün optimize WebP; 10 ürün (bir değişken ürün / iki varyasyon), 8 kategori, 3 içerik sayfası, eksik native Woo sayfaları ve WordPress menüsü. Tek `_codela_page_layout`; marker ve journal ile tekrar/ara verme, DB lease ile eşzamanlılık koruması. Ana sayfa/menü ataması açık tercihtir. Mevcut içerik, sipariş/müşteri/ödeme/para birimi/vergi ayarları üzerine yazılmaz. Gerçek iletişim/form motoru veya demo silme işlevi yoktur. Görseller kaynak demo paketinden gelir; yeni görsel motoru yok.

**Yerel doğrulama:** PHP schema/nonce/capability/cache/hook testleri, 24 tema paket testi, native sayfa şema testleri ve Chromium tek form/mobile testleri başarılı. İzole gerçek WordPress 7.2-alpha-64492 + Woo11.2.1 / SQLite üzerinde demo failure→retry, 38 adım, native responsive medya, varyasyonlar, duplicate koruması, merchant içeriği/ayarları korunumu, bozuk ZIP reddi ve gerçek Theme_Upgrader 0.1.141→0.1.142 başarılı. Bu bridge-only yerel kurulum tam eklenti kabulü yerine geçmez. Gerçek tam eklenti MySQL WP6.5.5/Woo9.0.2 + güncel WP/Woo CI, admin/frontend browser, PR/FTPS ve kararlı release doğrulaması bekliyor. Fiziksel Safari/hız açık işleri bu yönetim çalışmasıyla kapanmaz.

**Sıradaki somut iş:** PR'ları ve kaynak pinli tam eklenti kabulünü tamamla; önce eklenti, sonra tema main dağıtımını doğrula; doğrulanmış kaynak için ilk stable release'i yayınla. Canlı demo otomatik yüklenmeyecek. Kaynak, yayın ve kalanları takip eden belge kaydıyla kapat.


## Son doğrulanmış durum — 18 Ekim 2026: Hakkımızda / İletişim modülleri canlı

**Sürümler:** Codela **1.1.7 → 1.1.8**, panel varlıkları **1.3.0 → 1.4.0**, bağımsız Storefront **0.1.140 → 0.1.141**. Aşağıdaki bekleyen uygulama kaydı bu sonuçla kapanmıştır.

**Bitenler:** Aynı native sayfa alt panelinde Görsel + metin (isteğe bağlı ortak responsive/WebP görsel, sağ/sol, 2000 karakter metin), Bilgi kartları (8 kart, kart başına 500 karakter) ve İletişim bilgileri (telefon/e-posta/adres/saat/yol tarifi) vardır. Boş öğe/alan/bölümler ön yüzde gizlenir. Telefon/e-posta/URL doğrulaması hatalıysa native REST kaydı atomik reddedilir; eski metin/meta kalır. Hakkımızda ve İletişim başlangıçları yalnız boş panelde tek native undo edilebilir meta değişikliğidir; mevcut sayfa metni, yayın durumu ve ana sayfa ataması değişmez. 10 bölüm/48 ürün, tek meta/revizyon, ortak medya/Button/başlık, sıralama/gizleme/çoğaltma/silme geri alması korunur. Yeni ziyaretçi JS'i, harita iframe'i veya form motoru yoktur. Mevcut bir form, WP'nin içerik alanındaki kendi blok/kısa koduyla eklenebilir; üçüncü taraf kurulu form durumu/gerçek e-posta teslimi test edilmedi.

**Kabul:** [Gerçek WP/Woo 39152758087](https://github.com/muhammetdkaya/codela/actions/runs/39152758087) WP6.5.5+Woo9.0.2 ve güncel WP/Woo × Chromium/WebKit başarılı. Yeni modül ve uzun metin kayıt/yeniden açma, başlangıçların tek undo'su, contact çoğaltma, native text izolasyonu, güvenli tel/mailto, boş içerik, mobil taşma ve gallery/map/editor script yokluğu; önceki tüm panel kabulü başarılıdır. İlk turda güncel WP/WebKit metabox alt kenarındaki bütçe testi pointer tıklaması takıldı; yalnız bu bütçe senaryosu gerçek klavye Enter aktivasyonuna geçirildi (diğer pointer ekleme testleri korunur), eşikler/runtime gevşetilmedi. Tema PHP/JS/genel browser ve 24 paket kapısı geçti. Fiziksel Safari kabulü ayrıca yapılmış değildir.

**Kaynak/yayın:** [Plugin PR #11](https://github.com/muhammetdkaya/codela/pull/11), main `0b6f43b8c99df4092b52464a3a540a7f056ed571`; [validate+FTPS+canlı ölçüm 39153192007](https://github.com/muhammetdkaya/codela/actions/runs/39153192007) success, **18:15:18 UTC**, 992 dosya doğrulandı, 6 aktarıldı, 986 sunucudan kullanıldı. [Tema PR #59](https://github.com/muhammetdkaya/codela-storefront/pull/59), main `250c9f835cdfec9ada093425737a126c7b958de6`; [validate+FTPS 39152857635](https://github.com/muhammetdkaya/codela-storefront/actions/runs/39152857635) success, **18:14:36 UTC** deployed/checks passed. Public panel JS1.4.0 ve section CSS0.1.141 yerel kaynakla byte-byte aynı; JS SHA256 `2746b2698027f1f933fd0faf3180048e74a8d2f9ce65225e5b40e107a493f93b`. Canlı ana sayfa dört mevcut bölümü korur. WordPress.org, dondurulmuş tema kopyası ve codela-site değiştirilmedi.

**Hız ayrımı:** Son canlı 0.1.141 üç soğuk mobil ölçümün medyanı **2164ms LCP / CLS0**, bu turda 2800ms hedefi geçer. Yayın öncesi 0.1.140 turu da 2172ms idi; önceki 6252ms'den fark bu modüllerin hız kazancı diye atfedilmez. İzole 10 dolu bölüm medyanı **3428ms / CLS0**, 2800ms kapısını geçmez. İşlev/dağıtım success ile bütün hız hedeflerinin kapandığını söyleme. Ürün önceki3616ms, 10 bölüm bütçesi, fiziksel dokunma ve saha INP ayrı açık işlerdir.

**Kullanım / sıradaki adım:** Sayfa Düzenle → Codela Sayfa Yerleşimi → Bölüm ekle; boş panelde başlangıç düğmeleri. Kullanıcı kendi içeriğini doldurup native Güncelle ile kaydeder. Gerçek Hakkımızda/İletişim içerikleri otomatik oluşturulmadı/değiştirilmedi. Bir sonraki hız çalışmasında aynı dolu içerikle soğuk tekrarları ve kaynak önceliklerini yeniden doğrula; yeni modül motoru kurma.

## Çalışma — 18 Ekim 2026: Hakkımızda / İletişim modülleri (kabul ve yayın bekliyor)

Codela **1.1.7 → 1.1.8**, panel varlıkları **1.3.0 → 1.4.0**, Storefront **0.1.140 → 0.1.141**. Kullanıcının onayıyla aynı native sayfa alt paneline **Görsel + metin**, **Bilgi kartları**, **İletişim bilgileri** eklenir. Tek `_codela_page_layout`, native kayıt/autosave/revizyon, 10 bölüm / 48 ürün sınırları ve mevcut post_content korunur. Hakkımızda (hikâye + 3 boş kart) / İletişim başlangıçları yalnız boş panelde, tek undo edilebilir meta işlemiyle eklenir; mevcut içerik değiştirilmez. Görsel + metin tek öğe ve 2000 karakter metin, görsel isteğe bağlı/sağ-sol; bilgi kartları en fazla 8 ve kart başına 500 karakter. İletişim telefon/e-posta/adres/saat/yol tarifi alanları; boşları ve boş modülleri göstermez. E-posta/telefon/URL tür ve uzunluk denetimi sunucuda atomiktir. Ortak doğrulanmış WebP/responsive medya, Button ve başlıklar kullanılır. Statik modüller gallery/map/editor JS istemez; harita iframe'i, yeni form gönderim/spam altyapısı veya bağımlılık eklenmez. Depoda bağımsız iletişim formu motoru yoktur; mevcut WP içerik alanı bir form eklentisinin native blok/kısa kodunu barındırabilir. Üç modül ilk aşama kapsamıdır.

Yerel Node sözdizimi ve 24 paket testi geçti. PHP/gerçek WP6.5.5+Woo9.0.2 ve güncel WP/Woo Chromium/WebKit kabulü, tema CI ve her iki FTP yayını bekliyor; henüz canlı denmez. Yeni kabul uzun metin, güvenli iletişim bağlantıları, boş içerik gizleme, başlangıç düzeni atomik undo, çoğaltma ve native kayıt/yeniden açmayı kapsar. Önceki ana sayfa LCP6252ms/2800ms açık işi bu işte kapanmaz; fiziksel Safari/gerçek form teslimi ayrıca doğrulanmış değildir. Sıradaki adım: CI kabulü → tema ve plugin yayını → kanıtlı kapanış.

## Son doğrulanmış durum — 18 Ekim 2026: panel 1.1.7 / Storefront 0.1.140 canlı

**Sürümler:** Codela **1.1.6 → 1.1.7**, sayfa düzenleyici varlıkları **1.2.0 → 1.3.0**; bağımsız Storefront **0.1.139 → 0.1.140**. Bu kayıt aşağıdaki bekleyen/önceki uygulama notlarından daha günceldir.

**Tamamlananlar:** Native sayfa alt panelindeki özel gerçek önizleme düğmesi, iframe ve CSS kaldırıldı; WordPress'in kendi Önizle, metin alanı, kayıt, autosave ve revizyonları korunur. Yeni bölüm otomatik açılır, diğer bölüm alanları kapanır. Slider/tanıtımda native toplu görsel seçimi, içerik öncelikli alanlar, talep üzerine açılan ek ayarlar ve içerik adedi özeti vardır. Eksik görsel/kategori/erişilemeyen medya uyarıları, bölüm silme geri alması ve native undo ile tutarlılık, ürün adedi/çoğaltma/gösterme/geri alma bütçe korumaları eklendi. 10 bölüm, tek ilk vitrin, 48 ürün ve tek revisioned meta kaynağı değişmez. Panelde düzenleme kopyası için serialize→parse turu kaldırıldı; 128 kayıtla sınırlı oturumluk medya/pending istek önbelleği kullanılır. Yeni bağımlılık veya mağaza JS'i yok.

**Ölçümde bulunan hız hatası da düzeltildi:** Sayfa slider/kategori/tanıtım resimleri ürün galerisinde zaten kullanılan doğrulanmış PNG→WebP manifestini atlayıp büyük PNG sunuyordu. Ortak section-image helper aynı mevcut manifesti hem ana img hem ayrı mobil picture source için kullanır. Tam çözünürlük, native srcset/sizes, lazy/eager/öncelik ve orijinal dosyalar korunur; manifest yoksa native görsel kalır. Public istekte kodlama/metadata yazma veya yeni medya motoru yok.

**Kaynak ve doğrulama:** [Panel PR #10](https://github.com/muhammetdkaya/codela/pull/10), main `7fd5c3abd7b68c40a8dd28895383f725da6b9a71`; [gerçek WP/Woo kabul 39150373831](https://github.com/muhammetdkaya/codela/actions/runs/39150373831) iki sürüm ailesi × Chromium/WebKit başarılı: metin izolasyonu, medya/toplu seçim, metadata tekrar isteği, sıralama, bölüm geri alma, bütçe, kayıt/yeniden açma, legacy ve Classic. [Tema PR #58](https://github.com/muhammetdkaya/codela-storefront/pull/58), main `27e59f45d6828b7b7913209b630795aa96caba7f`; PHP/JS, 24 paket ve genel browser kapıları başarılı. Native PNG fixture yeni WP'nin original-format dönüşümünden izole edilerek eski PNG yüklemesini temsil eder; sıkıştırma faydası olmayan PNG için native fallback sözleşmesi kaldırılmadı. Paket sürüm assertion'ları 0.1.140'a güncellendi; hız eşikleri gevşetilmedi.

**Canlı yayın:** [Tema validate+FTPS 39150147368](https://github.com/muhammetdkaya/codela-storefront/actions/runs/39150147368) başarılı; **17:42:01 UTC** deployed/checks passed. [Eklenti validate+FTPS ve canlı ölçüm 39150845722](https://github.com/muhammetdkaya/codela/actions/runs/39150845722) başarılı; **17:44:01 UTC**, **992 dosya doğrulandı, 5 aktarıldı, 987 sunucudan kullanıldı**. Canlı release JS kaynakla byte-byte aynı; SHA256 `a90ed6ebe91484007ab863d760d431476257c313a909d34dc2fe8fc8bfeab0d6`; preview kaldırma, batch, undo ve cache doğrulandı. Public ana sayfa 0.1.140 ve dört dolu bölüm, 26 verified WebP URL referansı gösteriyor. WordPress.org yayını yapılmadı; kullanıcı metni/yerleşimi/ana sayfa ataması değiştirilmedi.

**Hız sonucu: iyileşti, hedef kapanmadı.** Aynı dört bölümlü üretim sayfası, üç bağımsız soğuk Chromium mobil bağlamı (390×844, DPR3, 4× CPU, 150ms, 1.6Mbps/0.75Mbps; sunucu cache purge yok):
- Önce (0.1.139): medyan LCP **56540ms**, CLS **0**, yaklaşık **11.109MB**.
- Sonra (0.1.140): LCP **6368 / 6220 / 6252ms**, medyan **6252ms**, CLS **0**, yaklaşık **1.126MB**. İndirme yükü yaklaşık **%90** azaldı; slider lab etkileşim süreleri **24/24/32ms** (saha INP değildir).
- **2800ms LCP hedefi hâlâ başarısızdır**; ölçüm işinin success olması hız bütçesinin geçtiği anlamına gelmez. Kabul 39150373831 yayın sırasında eski/yeni sürümü karışık ölçtü; bu turun production medyanı son durum diye kullanılmaz. Nihai üç örnek de 0.1.140'tır; sonuç/artifact [39150845722](https://github.com/muhammetdkaya/codela/actions/runs/39150845722) içinde `layout-live-performance-7fd5c3abd7b68c40a8dd28895383f725da6b9a71`.

**Açık işler / sıradaki somut adım:** LCP görseli `codela-sf-1514-1024.webp` (~203KB), ikinci örnekte ~5752ms aktarılıyor; ilk görsel bitmeden 1.7–1.8s'de ikincil WebP ve dört PNG ürün kartı (~377KB) isteniyor. Kaynak önceliği ve ortak ürün kartı görsel teslimini crop/kalite/no-JS davranışını koruyarak incele; aynı içerik ve profilde üç tekrar ile 2800ms/CLS0.1 kapısını doğrula. Bu gözlem gecikmenin tamamının nedensel açıklaması değildir. Fiziksel iPad/Safari dokunma kabulü, gerçek saha INP ve ürün sayfasının önceki ayrı 3616ms LCP işi açık. Panel uygulaması/yayınını yeniden kurma; hız işi tamamlandı diye sunma.


## 18 Ekim 2026 — sayfa paneli kullanım ve stabilite (1.1.7; doğrulama/yayın bekliyor)

Codela **1.1.6 → 1.1.7**, düzenleyici varlıkları **1.2.0 → 1.3.0**. Storefront **0.1.139 değişmedi**. Kullanıcı analizi onayladı: özel gerçek önizleme düğmesi/iframe/CSS kaldırıldı; WordPress'in kendi önizlemesi, normal sayfa editörü ve tek revizyonlu `_codela_page_layout` kaynağı korunur. Yeni bölüm otomatik açılır; bir bölüm düzenlenirken diğerleri kapanır. Slider/tanıtım toplu native medya seçimi, içerik öncelikli alanlar, isteğe bağlı ayarların talep üzerine açılması ve içerik adedi özeti eklendi. Eksik görsel/kategori ve erişilemeyen medya uyarıları, bölüm silme geri alması ve ürün/adet/çoğaltma/gösterme için önleyici bütçe kontrolleri vardır. 10 bölüm, 48 ürün ve tek ilk vitrin sözleşmesi değişmez.

Panelde düzenleme sırasında serialize→parse kopyası kaldırıldı; değişen veri için immutable blok kapsayıcıları kopyalanır, parse edilmiş ağaç aynı meta değeri için tekrar kullanılır. En fazla 128 medya kaydı/pending isteği oturum içinde paylaşılır; başarısız istek yeniden denenebilir. Kapalı ek ayarlar mount edilmez. Yeni bağımlılık/renderer/kayıt yolu veya mağaza JS'i yok.

**Doğrulama:** yerel JS sözdizimi başarılı; gerçek WordPress/Woo iki sürüm × Chromium/WebKit kayıt, metin izolasyonu, toplu medya, otomatik açılma, metadata tekrar istekleri, bölüm geri alma, bütçe ve Classic kabulü CI'da bekliyor. Yeni testler güncel 0.1.139 tema kaynağına sabitlenir. Kod hazır olması yayın kanıtı değildir; FTP henüz yapılmadı. WordPress.org yayını yok.

**Açık işler:** dolu üretim sayfasında üç soğuk mobil LCP/CLS ve etkileşim ölçümü; fiziksel iPad/Safari dokunma kabulü. Önceki ürün LCP 3616ms ayrı açık iş; bu panel optimizasyonu o sorunu çözdü diye sunulmaz. Sıradaki adım: PR/gerçek kabul kapıları → mevcut delta FTPS → kaynak ve dağıtım kanıtını kaydet.



## 18 Ekim 2026 — düzeltme: mevcut sayfa editörünün altında Codela paneli (kabul/yayın bekliyor)

Kullanıcı açıklaması önceki ayrı ekran kararını geçersiz kılar. WordPress Sayfa Düzenle ekranı, içerik alanı, başlık ve yayın kontrolleri korunur. Codela Sayfa Yerleşimi native normal-context metabox olarak içerik alanının altında bulunur; post.php başka ekrana yönlendirilmez. Yeni bölümler post_content içine eklenmez. Tek `_codela_page_layout` kayıtlı sayfa meta alanı native REST/kaydetme, autosave ve revizyonları kullanır. Aynı bölüm alanları, şema, renderer, Woo kartları ve galeri korunur; ayrı EditorProvider veya yönetim düzenleyicisi yoktur. Eski block-root içerikler kendiliğinden silinmez/taşınmaz; kullanıcı panelde taşı deyip normal Güncelle ile kaydeder. Normal metin ve karma sayfa içeriği korunur.

Eklenti 1.1.5 → 1.1.6, panel varlıkları 1.1.0 → 1.2.0; tema 0.1.136 → 0.1.137 metadata bölüm verisinin asset/navigation taramasında okunması içindir. Mevcut ana sayfa ataması ve içerikler değişmez; WordPress.org yayını yoktur. Yerel JS/PHP ve tema preview-contract kontrolü yapıldı; gerçek WP/Woo Gutenberg+Classic, native kayıt/yeniden açma, metin izolasyonu, medya/sıra, preview, eski içerik aktarımı ve revizyon kabulü ile iki FTP yayını bekliyor. Ürün LCP 3616ms açık işi değişmez. Fiziksel Safari/üretim oturumuyla kayıt ayrıca yapılmış sayılmaz.

Sıradaki somut iş: CI kabulünü tamamla; tema ve eklenti PR doğrulamaları sonrası canlı dağıtımları ve bu iki kaydı kanıtla kapat. Ayrı yönetim ekranı veya içerik içine blok eklemeye dönme.




## 18 Ekim 2026 — bağımsız Codela sayfa ekranı 1.1.5 canlı

**Son doğrulanmış devam noktası:** Codela **1.1.4 → 1.1.5**, düzenleyici varlıkları **1.0.2 → 1.1.0**; bağımsız tema **0.1.136 değişmedi**. Kullanıcının onayladığı ayrı Codela yönetim ekranı tamamlandı. Önceki Gutenberg odak modu bu hedefi karşılamıyordu; alanların editör içinde kalması bu sürümde düzeltildi.

**Davranış:** Tek Codela layout kökü bulunan sayfalar `admin.php?page=codela-page-layout&post=ID` ekranında açılır; eski post.php düzenleme adresleri de buraya yönlenir. Codela → Tema → Sayfalar yeni Codela taslağını aynı ekranda oluşturur. Sayfa başlığı, bölüm kartları, tek ekleme alanı, native medya, sıralama, geri alma/yineleme, taslak/yayın, gerçek mobil/masaüstü önizleme ve revizyon bağlantısı vardır. Ekranda Gutenberg metin/blok tuvali bulunmaz. Aynı alan bileşenleri ve native EditorProvider/core-data/block-editor, save/autosave, post_content ve post lock/heartbeat kullanılır; ikinci içerik kaynağı veya kayıt API'si yoktur. Native entity varsayılan bağlamı ve kullanıcı hazırlandıktan sonra provider açılır; child listesi tuval oluşturmadan tanımlanır; autosave aralığı WordPress sabitinden gelir.

**Kaynak ve test:** [PR #6](https://github.com/muhammetdkaya/codela/pull/6), squash [66a758cc](https://github.com/muhammetdkaya/codela/commit/66a758cc63d997fe810908a6119c6a958ba09482). [Gerçek WP/Woo kabulü39123317811](https://github.com/muhammetdkaya/codela/actions/runs/39123317811) WP6.5.5/Woo9.0.2 ve güncel WP/Woo, Chromium/WebKit'te başarılı: ayrı adres/sıfır Gutenberg tuvali, medya, varyant/veri korunumu, sürükleme ve düğmeyle sıralama, undo, 10 bölüm kilidi, kayıt/yeniden açma/revizyon, yayındaki içeriği değiştirmeyen önizleme, yeni taslak ve açık yayın eylemi, normal sayfa, migration/rollback. 390px Chromium/WebKit ekran görüntüleri incelendi; taşma yok. PHP/JS, şema/geçiş ve paket kapıları başarılı.

**Canlı yayın:** [Main validate + FTP39123605553](https://github.com/muhammetdkaya/codela/actions/runs/39123605553) başarılı. **18 Ekim 11:33:11 UTC**, sabit 66a758cc: **992 dosya doğrulandı, 7 aktarıldı, 985 sunucuda korundu**; public mapping/sağlık ve rollback artifact başarılı. [Free edition doğrulama39123605519](https://github.com/muhammetdkaya/codela/actions/runs/39123605519) başarılı. Mevcut canlı içerik ve ana sayfa ataması değiştirilmedi; normal/karışık sayfalar korunur. WordPress.org yayını, dondurulmuş tema kopyası ve codela-site değiştirilmedi.

**Kalanlar:** Oturumlu üretim admin ekranında kullanıcının gerçek içeriğiyle kayıt turu ve fiziksel iPhone Safari kabulü ayrıca yapılmadı; CI WebKit fiziksel cihaz kanıtı değildir. Önceki ürün cold LCP **3616ms / 2500ms** açık işi değişmedi; bu admin sürümü performans düzeltmesi diye sunulmaz. Sıradaki kullanıcı kontrolü: açık yönetim sayfasını yenileyip Codela → Tema → Sayfalar üzerinden ayrı ekranı kullanmak. Yeni talep olmadan odak modu veya editöre blok ekleme yaklaşımını yeniden uygulama.

## 18 Ekim 2026 — responsive medya ve gerçek önizleme canlı; ürün hız bütçesi açık

**Tema 0.1.135 → 0.1.136; Codela 1.1.3 → 1.1.4; editör varlıkları 1.0.1 → 1.0.2 canlı.** Mobil picture/source artık bölümün sizes değerini kullanır; dar kategoriler tam ekran görsel istemez. Önizleme yetenekleri queried autosave içeriğinden okunur. Kompakt Codela editörü korunarak native WordPress taslak/autosave belgesi mobil/masaüstü iframe'de açılır; yenileme, hata/kilit koruması ve iframe Escape vardır. İkinci renderer, içerik deposu veya kayıt API'si yok; kullanıcı içeriği/ana sayfa ataması değiştirilmedi.

**Kanıt:** tema PR #54 / squash [4a8e1a61](https://github.com/muhammetdkaya/codela-storefront/commit/4a8e1a613b2d4df09693559ca209186210855bf3), [PR CI39119705579](https://github.com/muhammetdkaya/codela-storefront/actions/runs/39119705579), [main validate+FTP39119945493](https://github.com/muhammetdkaya/codela-storefront/actions/runs/39119945493) başarılı; log 10:42:32 UTC deployed/checks passed. Eklenti PR #5 / squash [2eebd29d](https://github.com/muhammetdkaya/codela/commit/2eebd29d58122a2420a3d270aef922e5e4b914fa); [gerçek WP/Woo39120406821](https://github.com/muhammetdkaya/codela/actions/runs/39120406821) WP6.5.5/Woo9.0.2 + güncel WP/Woo Chromium/WebKit başarılı. [Main validate+FTP39120685260](https://github.com/muhammetdkaya/codela/actions/runs/39120685260) başarılı: 10:49:35 UTC **991 dosya doğrulandı, 5 aktarıldı, 986 korundu**. Free-edition39120685203 başarılı; WordPress.org yayımlanmadı.

Canlı galeri39120320672, WebKit39120320645, shell39120476562 ve document continuity39120476584 başarılı. Son iki QA aracı yönetilen ana sayfanın native belge sözleşmesine uyarlandı; test linkleri header altında kalmaz. Runtime için tekrar sürüm çıkarılmadı. Yerel PHP/JS, şema/geçiş ve 24 paket testi geçti. İlk test hataları ve düzeltmeleri [kabul kaydında](https://github.com/muhammetdkaya/codela-storefront/blob/main/docs/acceptance/2026-10-18-section-preview.md).

**Hız tamamlandı deneme:** [canlı performans39120320650](https://github.com/muhammetdkaya/codela-storefront/actions/runs/39120320650) ürün bütçesinde başarısız. Üç soğuk mobil laboratuvar örneğinde ürün medyan LCP **3616ms**, CLS **0.0187** (LCP hedefi2500ms). İlk WebP ~110KB ile ikincil medium PNG'ler ~232.5KB aynı soğuk yükleme sırasında isteniyor; nedensel kazanç henüz ölçülmedi. Mevcut ana sayfa LCP1372ms/CLS0 ama bölüm kökü boş olduğundan dolu yeni sayfa kabulü değildir. Ürün galeri yükleme kodu bu sürümde değiştirilmedi; eşikler gevşetilmedi.

**Sıradaki somut iş:** ürün soğuk medya bütçesini kalite/no-JS/native davranışı koruyarak iyileştir ve aynı içerik/ağ/cihazda üç tekrar ölç. Dolu gerçek sayfa düzeni LCP/CLS/INP ve fiziksel mobil Safari/yönetici kayıt turu ayrı açık kalır. Bu iki kod düzeltmesinin kaynak/test/FTP kapanışı tamam; aynı işi yeniden kurma.

## 18 Ekim 2026 — 1.1.4 gerçek sayfa önizlemesi (kabul/yayın bekliyor)

Eklenti **1.1.3 → 1.1.4**, editör varlık sürümü **1.0.1 → 1.0.2**. Son yayımlanan kompakt/odak modu korunur. Codela düzen başlığındaki Gerçek önizleme, native WordPress kayıt akışıyla taslak sayfayı taslak olarak kaydeder; yayındaki sayfada autosave kullanır. Aynı gerçek tema belgesi modal içindeki mobil/masaüstü iframe'de açılır; özel renderer, yeni içerik kaynağı, REST kayıt yolu veya mağazaya yeni JS eklenmez. Yenileme açık kullanıcı eylemidir; hatalı/kilitli düzenlerde engellenir. Önizleme hataları görünür ve yeniden deneme vardır.

JavaScript sözdizimi yerelde geçti. Gerçek WP6.5.5/Woo9.0.2 ve güncel WP/Woo Chromium/WebKit testleri yeni mobil iframe, masaüstü genişliği, güncel taslak içeriği, published içeriği değiştirmeme, draft durumunu koruma ve geçersiz düzen kilidi için genişletildi; CI sonucu bekliyor. Tema ayrı repoda **0.1.135 → 0.1.136** mobil source sizes düzeltmesini taşır. İki depo yayını henüz doğrulanmadı; WordPress.org, mevcut içerik ve ana sayfa ataması değişmez. Fiziksel cihaz ve gerçek kullanıcı içerikli performans ayrı kabul. Sıradaki iş: yeni tema kaynağına pin'li gerçek kabul, PR CI ve delta FTP sonuçlarını doğrula; iki durum belgesini kanıtla güncelle.

## 18 Ekim 2026 — sayfa bölümleri uygulaması; kabul/yayın bekliyor

Kullanıcı raporun uygulanmasını istedi. Eklenti 1.1.1 → 1.1.2, ayrı Page Sections API 1.0.0; tema 0.1.134 → 0.1.135 hazırlanıyor. Tek sayfa-owned post_content/InnerBlocks düzeni; 10 bölüm, tek ilk vitrin, 48 ürün bütçesi; altı kategori ve dört tanıtım görünümü; ortak Woo ürün kartı ve mevcut galeriden ayrılmış bağımsız yatay adaptör. Ana sayfanın eski ayrı renderer/CSS'i kaldırıldı; geçiş öncesi yalnız eski option verisini yeni sözleşmeye çeviren giriş adaptörü var. İçerik sessizce taşınmaz/yayınlanmaz; Codela → Tema → Sayfalar taslak aktarımı, açık ana sayfa ataması ve geri dönüş sunar. Yeni içerik sayfaları aynı editörü kullanır; global header/footer ayarları ayrı kalır.

Yerel kaynak doğrulaması: PHP/JS sözdizimi, şema/limit/URL/kimlik/geçiş, üretim renderer'larıyla Woo görünürlük/sorgu memoization, 24 paket testi ve Chromium 320/390/700/1280'de tüm varyantlar/10 bölüm/çoklu galeri/uzun metin geçti. Gerçek WordPress/Woo REST, revizyon, yetki ve Chromium/WebKit editör kabulü CI için eklendi; sonuç henüz bekleniyor. Canlı dağıtım veya gerçek cold LCP/CLS/INP ölçümü yapılmış sayılmaz. Dondurulmuş eklenti tema kopyası ve WordPress.org yayını değişmez. Mevcut delta/atomik dağıtım ve ürün/menü scroll sözleşmeleri korunur.

Sıradaki somut iş: iki PR doğrulaması ve gerçek WP/Woo kabulünü tamamla, bulunan hataları düzelt; önce eklenti sonra tema için mevcut codela.dev yayın kapılarını doğrula. Kullanıcı içeriğine otomatik geçiş yapma. Tamamlandı, test edildi, canlıda durumlarını ayrı kaydet. [Tasarım ve mimari raporu](https://github.com/muhammetdkaya/codela-storefront/blob/main/docs/page-sections-analysis-roadmap-2026-10-18.md) tarihli analizdir; bu kayıt uygulama ilerlemesidir.

## 18 Ekim 2026 — sayfa bölümleri analizi; uygulama bekliyor

Kullanıcı önce analiz ve yol haritası istedi; **runtime uygulama/yayın yetkisi bu aşamada kullanılmaz**. [Ayrıntılı analiz ve yol haritası](https://github.com/muhammetdkaya/codela-storefront/blob/main/docs/page-sections-analysis-roadmap-2026-10-18.md) kaynak incelemesiyle hazırlandı. Öneri: tek Codela sayfa düzenleyicisi, sayfaya ait native blok verisi, Codela Tema menüsünden aynı editöre giriş; global header/footer/tasarım ayarları ayrı. Yaklaşık 10 sıralanabilir bölüm; tek üst vitrin modeli, seçilebilir kategori görünümleri, aralara eklenebilen tanıtımlar ve ortak Woo ürün bölümleri. Mevcut repeater'a yama eklemek yerine sayfa düzeni modeli yeniden kurulacak; ortak galeri/ürün/UI korunacak. Önerilen veri modeli ve bütçeler henüz uygulanmış/onaylanmış ürün davranışı değildir.

İş sırası: editör/sözleşme → gerçek WP uçtan uca temel → tüm görünümler → hız/gezinme → güvenli içerik geçişi ve eski formların kapanışı → doğrulama/yayın. Sayfa altına ikinci içerik deposu ve iki canlı yazıcı kurulmayacak. Rapor gerçek admin oturumu veya canlı performans ölçümü değildir. Bu çalışma yalnız dokümantasyondur; sürüm artırılmadı, runtime test/yayın yapılmadı. Önceki canlı durum aşağıdaki kayıtlarda geçerlidir.

## 18 Ekim 2026 — yalnız değişen dosyaları aktaran atomik dağıtım

**Canlı doğrulama başarılı:** [kaynak0cc43893](https://github.com/muhammetdkaya/codela/commit/0cc4389371d85b9a3240e96fc313c804fef9eb54), [Actions39076806132](https://github.com/muhammetdkaya/codela/actions/runs/39076806132): validate117525539535 ve deploy117525736276 success.22:53:37Z script başladı,22:53:41Z `Delta plan: 0 changed/new, 986 reused, 0 removed`,22:53:51Z `Deployed 0cc4389371d85b9a3240e96fc313c804fef9eb54; 986 files verified; 0 package files transferred, 986 reused on server.` **Canlı geçiş14 saniye;15 saniye temizlik dahil deploy script'i29 saniye.** Bu gerçek sunucu kopyalama/eksiksiz hash doğrulama/atomik geçiş/public health kanıtıdır; uygulama dosyaları bu denemede aynıydı. Tek dosyalı CSS/PHP ve ekleme/silme/hata yolları35 CI testinde sınandı; gerçek değişen dosyalı ayrı bir canlı güncelleme bu oturumda yapılmadı. Süre tüm gelecekteki paketler için garanti değildir; CI testleri ayrıca çalışır. Geçici kopyalayıcı tüketildi/temizlendi; rollback artifact başarılı.

Kullanıcı küçük değişikliklerin tüm986 dosya için32 dakika aktarım+5 dakika temizlik beklemesini düzelttirmeyi istedi. `tools/deploy-codela-dev.py` artık HEAD^ diff'i veya ayrı in-place CSS yolu yerine **canlı bootstrap'ın işaret ettiği manifest hash'leriyle** hedef paketi karşılaştırır. Değişen/yeni dosyalar FTP üzerinden yüklenip geri okunur; değişmeyenler izole yeni release içine sunucuda bağımsız kopyalanır ve bütün hedef paket SHA256 ile doğrulanır. Silinenler yeni release'e alınmaz; önceki release dokunulmadan geri dönüş için kalır. Sonra aynı atomik bootstrap geçişi/public health/rollback uygulanır. İlk kurulumda doğrulanabilir bir base yoksa tam aktarım gerekir; bozuk manifest/hash sessiz fallback ile gizlenmez. Aynı sabit SHA zaten canlıysa paket tekrar yüklenmez.

Sunucu kopyalayıcısı yalnız ilgili izole release altında üretilir;15 dakika geçerli256-bit token'ın sadece hash'i kodda bulunur, token URL/loga yazılmaz ve POST header'ında kullanılır. Yönlendirme takip edilmez. Geçerli istek başında kendini siler; Python finally bloğu HTTP engeli halinde de temizler. İstekten path/kod kabul etmez; manifest hash'i, mevcut bootstrap hash'i, path/symlink ve kaynak/hedef dosya hash'leri doğrulanır. Kalıcı endpoint/eklenti modülü/yeni ürün özelliği yoktur.

Eski release temizliğinin varsayılan bütçesi300→15 saniye; kalan temizlik sonraki yayına bırakılır. Büyük ilk kurulum için60 dakika azami job süresi korunur; normal delta bu süreyi beklemez. CI deploy aracı/PHP kopyalayıcı değişikliklerinde de çalışır; mevcut tüm uygulama kapıları korunur.23 Python dağıtım testi + gerçek üretilen PHP üzerinde12 dosya sistemi testi **yerelde geçti**: CSS/PHP tek dosya,0 değişiklik, silme, bozulma, kaynak korunumu, mapping/health/rollback, token/method/expiry/path/symlink ve kopyalayıcı temizliği. Canlı deneme başarıyla tamamlandı; kanıt yukarıda. Runtime eklenti1.1.1/settings API1.1.0 ve Storefront0.1.134 değişmedi; WordPress.org yayını yok.

## 18 Ekim 2026 — ana sayfa ayar köprüsü de canlı; yayın tamamlandı

**Codela eklenti köprüsü canlı.** [39072208350](https://github.com/muhammetdkaya/codela/actions/runs/39072208350) sabit kaynak **d3ef4fc0eb72e64fa3756a3c6da1587f9cf50a5f** için validate117511971539 (PHP/JS, güvenlik testleri ve gerçek tema ayar renderer tarayıcı kabulü) ve deploy117512163855 **success**. Log: **2026-10-17T22:17:16.4621441Z Deployed d3ef4fc0eb72e64fa3756a3c6da1587f9cf50a5f; 986 files verified.** FTPS/public mapping, bütün dosyaların checksum readback'i, atomik bootstrap geçişi, public manifest ve WordPress REST sağlık kontrolü geçti.22:22:17Z bütçeli temizlik kalan eski release'leri sonraki yayına bıraktı; bu uyarı yayın başarısızlığı değildir. Özel rollback artifact adımı başarılı.

Önceki ödeme/limit başlangıç engeli bu denemede yoktu.893705c1 attempt3 doğrulaması geçti ancak800/986'da30 dakika zaman aşımına uğradı, atomik geçişe ulaşmadı. Tooling düzeltmesi deploy bütçesini60 dakikaya çıkardı; sadece deployment araçları değişmiş olsa bile çağrı sabit SHA paketini kurar. Parent diff canlı kaynak kanıtı sayılmaz. Root/mapping/checksum/health/rollback ve validate kapıları korunur;17 offline dağıtım regresyonu geçti. Eklenti ürün sürümü **1.1.1**, settings API **1.1.0**; WordPress.org yayını ve dondurulmuş0.1.1 tema paketi değişmedi.

**Tema0.1.134 zaten canlı:** kaynak c83ea719fb1166d809377309bd8730d12fead8e9, [CI+FTP39068409683](https://github.com/muhammetdkaya/codela-storefront/actions/runs/39068409683). Mobil ürün alt boşluğu, menü konum koruması, aynı galeriyle yatay ana sayfa slider'ı, kategori tanıtımları ve en fazla dört başlıklı/sıralı/kategori filtreli yeni-çok satan native Woo bölümü tamam. Varsayılan **legacy** korunur: kullanıcı Codela → Ayarlar → Tema altındaki Ana Sayfa · Slider / Kategoriler / Ürün Bölümleri içeriğini seçip Ana Sayfa · Genel → **Tema bölümleri** ile yeni düzeni açar. İçerikler otomatik seçilmedi/silinmedi.

**Sınırlar ve devam:** FTP dosya kurulumu plugin aktivasyonu veya oturumlu canlı admin kayıt turunun kanıtı değildir; bunlar bu oturumda ayrıca yapılmadı. Gerçek içerikle yeni ana sayfa cold LCP/CLS, fiziksel iPhone Safari ve gerçek ödeme sağlayıcısı kabulü iddia edilmez. Kaynak/test/yayın işi kapandı; yeni talep yoksa tekrar kod değiştirme/yayın başlatma. Aşağıdaki eski engel kayıtları tarihçedir; güncel durum bu bölümdür.

## 18 Ekim 2026 — yeniden deneme: doğrulama geçti, FTPS süre sınırı düzeltildi

Kullanıcının paylaştığı önceki Actions uyarısı başarısız hesap ödemesi/harcama limitiydi. [39067900727](https://github.com/muhammetdkaya/codela/actions/runs/39067900727) attempt3 bu engeli aştı: validate117505171185, tam kaynak ve gerçek tema ayar renderer tarayıcı kabulü başarılı. Deploy117505386839, 17 Ekim21:43:02 UTC'de 30 dakika sınırında iptal edildi; son ilerleme800/986 dosya. Atomik bootstrap değişimine ve sağlık kontrolüne ulaşmadı; yeni köprü canlı diye sunulmaz. Eski bootstrap korundu, tamamlanmamış release izole kaldı.

Deploy bütçesi60 dakika: mevcut hızda yaklaşık37 dakika aktarım + checksum, sağlık kontrolü, bütçeli temizlik ve özel rollback artifact için pay. Plugin değişikliği olmayan tooling/manuel dağıtım da sabit SHA paketini gerçekten kurar; HEAD^ diff'i canlı kaynak kanıtı değildir. Mapping/root/atomik geçiş/sağlık/rollback ve tüm validate kapıları korunur. Yeni offline tooling-only deploy/mapping regresyonları dahil17 test geçti. Yeni CI ve gerçek yayın sonucu bekleniyor; runtime eklenti1.1.1/settings API1.1.0 ve .org değişmez.

## 17 Ekim 2026 — ana sayfa köprüsü kaynakta tamam, canlı dağıtım engelli

[PR #2](https://github.com/muhammetdkaya/codela/pull/2) e3415c138f7ceddbbc2b3bd26efb80195582394c ile main'e alındı. Yerel PHP ve gerçek admin renderer tarayıcı testleri geçti; sıralama sonrası klavye odağı taşınan satırda korunur. Eklenti1.1.1 değişmez; settings API1.1.0, .org yayını yok. PR çalışması39067491434 iki denemede, main çalışması[39067791754](https://github.com/muhammetdkaya/codela/actions/runs/39067791754) ilk denemede **hiçbir adım başlamadan** failure oldu; steps boş, indirilebilir log yok, deploy skipped. Erişilebilir API çıktısı daha ayrıntılı neden sağlamadı; bunu kod/test başarısızlığı veya doğrulanmış faturalandırma nedeni diye sunma. Dağıtım/test kapıları kaldırılmadı.

**Açık engel:** GitHub Actions görevinin başlamasını önleyen depo/hesap uyarısı çözülüp normal validate/deploy tekrar çalışmalı. Sonra canlı Codela → Tema → Ana Sayfa alt menüleri ve kayıtları doğrulanmalı. Kodun main'de olması, ayar köprüsünün canlı olduğu anlamına gelmez. Storefront0.1.134 eski köprüde mevcut ana sayfaya geri düşer; kullanıcı içeriği silinmez. Yeni ana sayfa için köprünün gerçekten dağıtılması ve Tema bölümleri seçimi gerekir.


## 17 Ekim 2026 — Storefront 0.1.134 için yönetilebilir ana sayfa köprüsü (CI / dağıtım bekliyor)

Kullanıcı ana sayfada mevcut galeriyle yatay slider, kategori tanıtımları ve başlığı/sırası/kategori filtresi/yeni-çok satan sorgusu seçilebilen dört ürün bölümü istedi. Tema tanımları bağımsız Storefront deposundadır. Bu depoda yalnız genel `settings API1.1.0` köprüsü: güvenli select/textarea/URL/attachment/product_cat, bir seviyeli sınırlı repeater, atomik kayıt, kalıcı satır kimliği, medya seçici ve klavye/yukarı-aşağı/sürükleyerek sıralama. Diğer bölüm ayarları korunur; tema kodu admin'de çalıştırılmaz. Dondurulmuş0.1.1 tema kopyası ve eklenti sürümü1.1.1 değişmedi, WordPress.org yayını yapılmaz.

Yerel `tools/test-theme-support.php` eski yetki/nonce/şema testleriyle yeni nested doğrulama, URL/taxonomy/media/limit/reorder/atomic reddetme testlerini geçti. Gerçek renderer üzerinde `tools/test-theme-settings-browser.cjs` ekle/sil/sıra/medya/kimlik testleri geçti. Tema ayar ekranı için script/style yalnız ilgili admin sayfasına yüklenir. Yeni genel türler için deploy workflow'unda PHP ve tarayıcı kabulü kapısı vardır. CI ve codela.dev dağıtımı henüz bekleniyor; yetkili canlı ayar ekranı veya fiziksel Safari testi yapılmış sayılmaz. Sonraki iş bu köprüyü önce dağıtmak, ardından Storefront0.1.134 PR #52 CI/FTP sonuçlarını kaydetmek. Tema Genel → Tema bölümleri seçilene dek mevcut içerik korunur; kullanıcı içerikleri/görselleri kendisi seçebilir.


## Son doğrulanmış devam noktası — 17 Ekim 2026 / Storefront 0.1.117 → 0.1.120

**120 canlı:** ürün sheet köşeleri ortak control radius+8px; üst tutma çizgisi ve alt satın alma kontrolü kenar payları12px. Chevron kaldırıldı; erişilebilir gerçek70×44px tutma çizgisi toggle'ı ve doğrudan sürükleme korunur. Native Sepete Ekle44px yüksekliğe/200px azami hedefe, qty input44px/32px ölçüye küçüldü; −/+44px dokunma hedefleri aynı. Galeri/ilgili ürün geçişinde başlık, stok ve header sıkıştırması kaldırıldı; başlık–satın alma mesafesi ve kapalı panel yüksekliği sabit. Tek native form, özgün qty/submit, Footer dışarıda, ortak yüzey ve galeri akışı korunur. Eklenti **1.1.1 runtime/WordPress.org değişmedi**.

**Kaynak/yayın:** [120 kaynak9edae45b](https://github.com/muhammetdkaya/codela-storefront/commit/9edae45b07a605daf64df03952efd84105760eae), [CI+gerçek FTP38986579521](https://github.com/muhammetdkaya/codela-storefront/actions/runs/38986579521) başarılı. ZIP SHA256 `24318e848d4c206f8014e2397c63fd85790c6e2013907f67c194c74911ae8da2`; source/version manifest aynı. PHP/JS/24 paket ve bütün theme browser kontrolleri geçti.320/390/700'de eşit panel yüksekliği ve başlık–purchase aralığı,44px CTA, ok yokluğu, dengeli12px purchase padding; gerçek touch drag/resize, native variation/validation, no-JS/prepaint ve responsive restoration geçti.

**120 yayın sonrası kabul:** [Galeri38986844272](https://github.com/muhammetdkaya/codela-storefront/actions/runs/38986844272), [WebKit38986844259](https://github.com/muhammetdkaya/codela-storefront/actions/runs/38986844259), [shell38986844242](https://github.com/muhammetdkaya/codela-storefront/actions/runs/38986844242), [document38986844219](https://github.com/muhammetdkaya/codela-storefront/actions/runs/38986844219) başarılı. Gerçek120 CSS,390px tek form/qty, sabit başlık–kontrol boşluğu,44px CTA/chevron yokluğu;390/1280 native galeri ve inline zoom geçti. WebKit kapalı sheet358×142px, açık/kapalı alpha.78, compact header/qty.96;120 açık panel ekran görüntüsü incelendi. Footer dışarıda ve alt sınır/geometri regresyonları geçti. Push anında eski119'u gören38986579464 final kabul yerine sayılmaz.

**118–119 kapanışı:** önceki117 quantity düzeltmesi BÜYÜK panel talebini karşılamıyordu.118 ortak sf-ui-surface--glass-panel varyantıyla tüm panel tint'ini .96→.78 yaptı; compact dock/header.96 kaldı. Bu kasıtlı yoğunluk farkıdır, birebir alpha eşitliği veya kullanıcı görsel kabulü iddia edilmez.119 contain:layout yerine dock ile aynı identity translate3d+isolation yolunu kullandı; bu katman uyumu bir mitigasyondur, kanıtlanmış WebKit motor hatası değildir.119 [kaynakc745ee3a](https://github.com/muhammetdkaya/codela-storefront/commit/c745ee3aaaea5c5bdd3598ab691d003cafec3985), [CI+FTP38985771362](https://github.com/muhammetdkaya/codela-storefront/actions/runs/38985771362), dört final canlı fonksiyon38986242775/38986242766/38986242816/38986242790 başarılı;119 açık WebKit görüntüsü de incelendi.119 ZIP `d5a2af7fd9702d42055b7142048c1dd114c56e9a47285c89dc71b80c4d476921`.120 bu materyali değiştirmez.

**Kalan/sıradaki:** bu kullanıcı isteğinin kod/yayın/otomatik fonksiyonel kabulü tamam. Yeni talep gelmedikçe paneli tekrar geliştirmeye başlama; güncel main'den devam et. Fiziksel iPhone Safari/GPU/toolbar ve algısal materyal kabulü ayrıca yapılmadı. Yeni izole gerçek WP/Woo matrisi çalıştırılmadı;114 runner/cross-repo engeli ve eski ağır PNG cold-LCP işi kullanıcı kapattığı kapsamdan tekrar açılmadı.119 performance audit38986242780 başarısızdı;120 ayrı audit fonksiyonel kabulden bağımsız, tüm gate'ler geçti denmez. Gerçek ödeme sağlayıcısı ayrıca test edilmedi.

## Son doğrulanmış devam noktası — 17 Ekim 2026 / Storefront 0.1.114 → 0.1.117

**İstenen düzenleme canlı:** ürün paneli açık/kapalı aynı ortak dock16px yan boşluk,430px azami genişlik ve4px alt mesafe+safe-area token'larını kullanır. Tek ortak components cam materyali korunur. Footer artık ürün paneline taşınmaz; özgün sayfa sonunda kalır, linkleri panelin arkasına düşmez. Hidden dock'un ikinci90px body reserve'i kaldırıldı. Yeni motor/form/bağımlılık yok. Eklenti **1.1.1 runtime/WordPress.org değişmedi**.

**Son kullanıcı görseliyle düzeltme:** ana sayfa/header/sheet canlıda aynı rgba(247,247,249,.96),blur10px,saturation1.15 almasına rağmen native quantity kapsülü product.css'ten ayrı #fff alıyordu.117'de o dolgu kaldırıldı. Quantity mevcut sf-ui-surface ile AYNI components selector grubunu (opaque/reduced-transparency/forced-colors dahil) kullanır; sheet de sf-ui-surface sınıfını taşır. Kopya paint veya ikinci purchase yüzeyi eklenmedi. Desktop quantity görünümü değişmez. CSS property eşitliği, farklı fotoğraf arka planlarında fiziksel Safari'de algılanan rengin birebir kanıtı değildir; bunun için kullanıcı görsel kabulü ayrı kalır.

**Kaynak/yayın:** [117 kaynak5869aa48](https://github.com/muhammetdkaya/codela-storefront/commit/5869aa4857a746179719b14af40477458d47cbe9), [CI+gerçek FTP38983793003](https://github.com/muhammetdkaya/codela-storefront/actions/runs/38983793003) **başarılı**. Deterministik117 ZIP SHA256 `53a7ef613c98388a5049ebaf5c9b74dd31b25471888d1492fdbc9da1936f8cfb`. PHP/JS,24 paket ve bütün theme browser suite geçti.320/390/700 dock materyal/merkez/genişlik/bottom-gap, native qty/sheet renk eşitliği, gerçek navigation.css+hidden dock ile Footer tail0–28px ve geç Footer'ın panel dışında tek kalması sınandı; mevcut no-JS/slow-prepaint/touch/variation/validation/desktop restoration regresyonları korundu.

**117 yayın sonrası kabul:** [Galeri38984057891](https://github.com/muhammetdkaya/codela-storefront/actions/runs/38984057891), [WebKit38984057791](https://github.com/muhammetdkaya/codela-storefront/actions/runs/38984057791), [shell38984057798](https://github.com/muhammetdkaya/codela-storefront/actions/runs/38984057798), [document38984057909](https://github.com/muhammetdkaya/codela-storefront/actions/runs/38984057909) **başarılı**. Gerçek117 CSS,390/1280 tek form/native qty ve inline galeri; quantity ile sheet renk+blur eşitliği geçti. Mobil WebKit home dock/header ve product header/sheet aynı .96/blur10/shadow0 3px12 rgba(.1); panel358px×130px. Footer dışarıda ve son link–panel **24.234375px**;60-frame belge alt sınırı stabil, drift0/reverse0 ve native top refresh korunur. Push anı eski116'yı gören38983793158 final kabul yerine kullanılmaz.

**Ara paketler/kalanlar:**115 genişlik/Footer kodu CI+FTP geçti, native hidden dock90px fazlalığı canlıda yakalandı;116 düzeltmesi dört canlı fonksiyon testini geçti. Kullanıcının yeni fotoğrafı üzerine117'de ayrı quantity beyaz zemini kaldırıldı; eski115/116 kabulü117 yerine sayılmaz. [117 performans38984057919](https://github.com/muhammetdkaya/codela-storefront/actions/runs/38984057919) son sorguda çalışıyordu; önceden açık ağır PNG cold-LCP bütçesi bu görsel işte düzeltildi denmez. Bu sınırlı görünüm değişikliği için yeni izole gerçek WP/Woo matrisi çalıştırılmadı;114 runner/cross-repo erişim engeli bu istekle yeniden başlatılmadı. Fiziksel iPhone Safari/ödeme sağlayıcısı ayrı.

**Sıradaki iş:** bu görünüm kodu, CI ve canlı fonksiyonel kabul tamam. Kullanıcının yeni görsel geri bildiriminden güncel HEAD/ortak UI sözleşmesiyle devam et; sırf dokümantasyon için sürüm yükseltme/yayın başlatma. Ayrı quantity beyaz dolgusu veya Footer'ı sheet içine taşıyan listener'ı geri getirme.

## Son doğrulanmış devam noktası — 16 Ekim 2026 / Storefront 0.1.111 → 0.1.113

**Uygulandı ve canlıya aktarıldı:** yenilemede geçici native büyük başlık/açıklama/satın alma görünümü için erken, tek WordPress-queued adapter mount'u ve mobil pending/fail-open; native galeri ilk fotoğrafının opacity beklemesi kaldırıldı. Galeri→ilgili ürünlerde 15px başlık override'ı kaldırıldı. Mevcut alt panel pointermove sırasında parmağı cached sınırlar içinde anlık izler; ters yön ve bırakınca mesafe/hız snap'i, cancel/lostcapture/blur/resize/Escape temizliği, ilk mount transition engeli var. Kapalı panelde kargo/contact gizliliği korunur. Yeni bağımlılık, form/sepet/galeri motoru yok. Eklenti **1.1.1 runtime/WordPress.org değişmedi**.

**Yayın kanıtı:** [kaynak 3bb6f4cf](https://github.com/muhammetdkaya/codela-storefront/commit/3bb6f4cfb3985c3926b11fbf5ddeff5f546f36d2), [CI + gerçek FTP 38946967028](https://github.com/muhammetdkaya/codela-storefront/actions/runs/38946967028) başarılı. Final ZIP SHA256 `0f7027824068190974822966c4a2e2893a766ecbd4600eda046f206e05738602`. Canlı ürün tarayıcısında CSS **0.1.113** ve tek `codela-storefront-product-information-js` doğrulandı (1363px desktop; bu mobil gesture kabulü değildir). Ara 112 sürümü final kabul yerine kullanılmaz.

**Geçen doğrulama:** final113 CI PHP/JS/24 paket ve bütün theme browser suite başarılı. Üretim PHP bootstrap/template streaming senaryoları, yavaş adapter/footer sırasında eski summary/purchase gizliliği, parser loading iken mount ve geç footer'ın tek taşınması, no-JS native purchase ve 4s fail-open; 320/390/700 genişlikte held-pointer100px/geri50px ve font paritesi mevcut native form/validation/variation/responsive/reduced-motion regresyonlarıyla geçti.

**Açık doğrulama engeli:** final FTP sonrası beş canlı koşu 38948170221 (WebKit), 38948170196 (shell), 38948170188 (document), 38948170176 (gallery), 38948170170 (performance) GitHub tarafından failure sonuçlandı; hepsinde runner_id=0 ve steps=[]: testler hiç başlamadı. Gerçek WP6.5.5/Woo9.0.2 ve WP7.1.3/Woo11.2.1 × Chromium/WebKit [matrisi 38947909603](https://github.com/muhammetdkaya/codela/actions/runs/38947909603), test-only kaynak [d5b6ac78](https://github.com/muhammetdkaya/codela/commit/d5b6ac78e8e6d0826c31ab653c4d1769841468b9), ilk ve yeniden denemede aynı biçimde runner atanmadan durdu; hiçbir113 Woo assertion'ı çalışmadı. Kesin GitHub nedeni mevcut connector'dan görülemedi; billing/quota diye tahmin edilmez. Tarayıcıdaki özel GitHub koşusu oturumsuz404 verdi; sırf ek teşhis için kullanıcıdan giriş istenmedi. Eski111 veya113 FTP öncesi canlı koşuları final113 kabulü sayılmaz.

**Sıradaki iş:** GitHub runner engeli çözüldüğünde aynı kaynak/hash ile yukarıdaki final FTP sonrası canlı koşular ve 38947909603 failed job'ları yeniden çalıştır; test loglarında113 paketini ve yeni held-pointer/font/parser-loading assertion'larını doğrula, sonra kabulü kapat. Kod ve dağıtım tamam; geniş canlı/Woo kabulü engelli. Fiziksel iPhone Safari toolbar/gesture ve önceden bilinen ağır PNG cold-LCP işi ayrıca açık. Yalnız bu belgeleri güncellemek için sürüm yükseltme/yeni dağıtım yapma.

## Önceki sürüm kaydı (111)

## Son doğrulanmış devam noktası — 16 Ekim2026 /0.1.111 satın alma paneli canlı

Tema **0.1.110→0.1.111 canlı**, eklenti **1.1.1 runtime/WordPress.org değişmedi**. Kullanıcının son görseli uygulandı: kapalı mobil panelde ücretsiz kargo metni/çubuğu ve inline WhatsApp yok. Tek native Woo qty + ortak quiet44px −/+ ve kompakt CTA; stok/min/max/readonly ve input/change olayları native input üzerinde. Açık panelde özgün ETA ve live shipping düğümleri native Teslimat ve kargo disclosure'ına, özgün WhatsApp linki ayrı bilgi satırına taşınır. Etkin taksit/native bilgi/yorum callback'leri aynı, kapalı modül üretilmez. Mobil bilgi bölümleri başlangıçta kapalı; desktop'a dönüşte özgün node/form/konumlar geri gelir. Örnek tarih/stok/iade metni veya yeni modül hesabı eklenmedi.

**Yayın:** [PR37](https://github.com/muhammetdkaya/codela-storefront/pull/37), [kaynak5ddad40c](https://github.com/muhammetdkaya/codela-storefront/commit/5ddad40caea54dc1ad84bd8145534e3451d80db8), [CI+gerçek FTP38941485667](https://github.com/muhammetdkaya/codela-storefront/actions/runs/38941485667) başarılı. Gerçek indirilen111 ZIP SHA256 **6fe33f03b6c20bdea9bd5c5fe72b1f91c96c95394c31e9f5d36cd2efc4a76a0e** iki WP/Woo kurulumunda doğrulandı; public CSS111 ayrıca tarayıcıda görüldü. PHP/JS/24 paket ve bütün theme browser suite geçti.

**Canlı kabul:** [Galeri38942389017](https://github.com/muhammetdkaya/codela-storefront/actions/runs/38942389017), [WebKit38942388870](https://github.com/muhammetdkaya/codela-storefront/actions/runs/38942388870), [shell38942388684](https://github.com/muhammetdkaya/codela-storefront/actions/runs/38942388684), [document38942389028](https://github.com/muhammetdkaya/codela-storefront/actions/runs/38942389028) başarılı.390px tek form/qty/submit, kapalı kargo/contact yokluğu, native stepping, açık contact satırı; fotoğraf drift0px/reverse0px/birer geçiş ve son kart–panel **7.3125px**.1280 native galeri/zoom da geçti. Push anındaki38941485652 eski110'u gördüğü için başarısızdı; yayın sonrası111 kabulü38942389017'dir.

**Gerçek Woo:** Test-only kaynak [12285649](https://github.com/muhammetdkaya/codela/commit/122856496d0951c323babcff65244d39de7ba47a), aynı111 ZIP/hash/theme kaynağı. [38943731140](https://github.com/muhammetdkaya/codela/actions/runs/38943731140) **başarılı**: WP6.5.5/Woo9.0.2 ve WP7.1.3/Woo11.2.1 × Chromium/WebKit, ortam başına7 panel+16 native+5 modül, **4/4 ortam ve112 başarılı kayıt**. Gerçek native miktar stepping/variation POST/grouped, etkin ETA/live shipping disclosure ve ayrı WhatsApp satırı, kapalı kargo/contact yokluğu, server cart değişince40% progress, disabled modül yokluğu ve cart CSS izolasyonu geçti.

Önceki38941565704 attempt1 FTP öncesi paket404'tü. Attempt2/3 yeni ortam WebKit initial-loop product navigation networkidle30s timeout'unda kaldı; eski ortam aynı111 paketle56 kaydı geçti. Kesin timeout nedeni belirlenmedi. Test-only12285649 navigasyonu load+görünür panel+galeri hazır kontrolüne bağladı; işlev assertion'ları kaldırılmadı, tema paketi değiştirilmedi. Yeni38943731140 ile bütün ortamlar geçti; eski başarısız koşular başarılı diye gösterilmez.

**Kalan/sıradaki:**İstenen panel kod/yayın/canlı ve gerçek WP/Woo fonksiyonel kabulü tamam. Yeni taleplerde güncel HEAD'den devam et; bu düzenlemeyi yeniden başlatma. [Performans38942388850](https://github.com/muhammetdkaya/codela-storefront/actions/runs/38942388850) eski ağır PNG cold-LCP bütçesinde başarısız: home14500ms/product15784ms, ürünCLS0.019287; secondary232507byte eski106/107 ile aynı. Bu ayrı açık performans işidir; tüm gate'ler geçti denmez. Fiziksel Safari/GPU/toolbar ve gerçek harici gateway ayrıca doğrulanmadı.

Tema **0.1.106→0.1.107 canlı**, eklenti **1.1.1 runtime ve frozen0.1.1 değişmedi**. Kullanıcı “Uygula” ile popup kaldırma/üç önizleme önerisini onayladı ve uygulandı. Product PhotoSwipe theme support/flag kapalı; ayrı popup yerine Woo'nun mevcut jQuery Zoom plugin'i ilk dokunma/tıklamada özgün fotoğrafın içinde başlar. Yeni zoom/pan/galeri motoru, dialog veya satın alma kopyası yok. Native responsive fotoğraf, form/variation ve106 sabit fotoğraf/snap/keşif geometrisi korunur. İlk istekten önce zoom orijinali/zoomImg yok; ikinci tıklama, Escape ve belge scroll zoom'u kapatır. Enter/Space, aria-pressed, dekoratif zoomImg aria-hidden, yerel Türkçe kontrol adı; touch scroll prevent edilmez. Modern wc-zoom veya legacy zoom handle kayıt durumuna göre seçilir, varyasyonda eski native zoom instance temizlenir.

**Önizlemeler:** en fazla3 özgün shared IconButton görünür; seçili fotoğraf yakınındaki pencere kayar. Gizli kontroller focus/AX akışından çıkar,1/5 toplam sayacı ve tüm fotoğraflara doğal scroll/keyboard erişimi kalır. Mobilde gerçek thumbnail, mevcut seçili outline ve4px yerleşim aralığı; yeni paint/renk yok. Doğru oranlı medium önizleme ve gerçek niyette komşu fotoğraf defer'i aynı; ürün verisi/medya/settings değiştirilmedi.

**Yayın:** [kaynak5bed7a8b](https://github.com/muhammetdkaya/codela-storefront/commit/5bed7a8bf08172879f1d0782d38e7a634a7e2e75); [CI+gerçek FTP38901747977](https://github.com/muhammetdkaya/codela-storefront/actions/runs/38901747977) başarılı,12:43:20Z. Gerçek CI ZIP, public manifest/source ve public ZIP SHA256 **39857d4b72d49523589cbc1cd7048aad15a6200e0dae33fae3a6ecca3ff1d3a7** eşleşir. Sonraki QA/dokümantasyon commitleri runtime paketini değiştirmez.

**Fonksiyonel kabul:** PHP/JS/24 paket ve bütün browser regresyonları geçti. Beş resimli fixture ilk/son konumda üç görünür kontrol ve current öğenin görünürlüğünü, cold secondary defer'i korur. [Gerçek WP/Woo38902232031](https://github.com/muhammetdkaya/codela/actions/runs/38902232031) **başarılı**: WP6.5.5/Woo9.0.2 ve WP7.1.3/Woo11.2.1 × Chromium/WebKit, ortam başına7 panel/zoom+16 mevcut+5 modül, **4/4 ortam ve112 başarılı kayıt**. Test kaynağıb77b2148cf2352e4a7bc07e3f6f85a1cadaccfed, aynı107 source/hash/ZIP. Yeni WebKit ilk denemede ürün sayfasına networkidle navigasyonunda30s timeout oldu; assert kaldırılmadan ve kod/paket değiştirilmeden yalnız failed job yeniden çalıştırıldı (attempt2) ve tüm kontroller geçti. Timeout'un kesin nedeni belirlenmedi; runtime hatası olarak sunulmaz.

**Canlı:** [Sıkı galeri/zoom38902609902](https://github.com/muhammetdkaya/codela-storefront/actions/runs/38902609902) başarılı; QA kaynağıe803f3d644f13c89dd2f596ddc1b6750e6656a28. Gerçek5 fotoğraflı Kavis390/1280: popup false, previewCount3, nativeZoom true. Gerçek touch tap, boyanmış zoom opacity1, Escape/Space/ikinci tıklama, mobil scroll ile kapanma, aynı URL/native satın alma ve değişmeyen fotoğraf koordinatları doğrulandı.90'ar frame gidiş/dönüşte drift0px/reverse0px/flips1, hedef sapması<0.4px. Normal görünüm ve aktif inline zoom390px ekranları artefact'tan incelendi;3 resimli pencere, seçili outline, yerinde büyütme ve görünür satın alma doğrulandı. WebKit38902533909, document38902533758 ve shell38902533402 başarılı. İlk38901748242 QA FTP öncesi eski106 sürümünü test etti;107 kabulü sayılmaz. Yayın sonrası38902534440 temel zoom/galeri kabulü de başarılı.

**Performans:** [38902533700](https://github.com/muhammetdkaya/codela-storefront/actions/runs/38902533700) cold mobil lab bütçesi başarısız: home14240ms/ürün15836ms, CLS0/0.02130; secondary median232507byte (106 ile aynı). İlk isteğe kadar zoom orijinali eklenmez; bütün büyük PNG'lerin başlangıçta indirilmesi regresyonu geri gelmedi. Önceki ağır PNG cold-LCP işi ayrı açık; tüm gate'ler geçti denmez.

**Kalan/sıradaki:** kullanıcıdan yeni istek gelmedikçe popup/3 önizlemeyi tekrar uygulama; bu işin kod/yayın/otomatik işlevsel kabulü tamam. Fiziksel Safari/GPU/toolbar/native yenileme ve gerçek harici gateway ayrıca kontrol edilmedi. Pinch motoru eklenmedi; bu sürüm aynı görselde dokunma/tıklama zoom'u sağlar. Kullanıcıdan tekrar uygulama izni isteme; kod/yayın/canlı işlevsel uygulama tamamdır.
## Storefront0.1.107 — 16 Ekim2026 / inline zoom ve üç önizleme kabulü hazırlanıyor

Tema106→107; eklenti1.1.1 runtime/frozen0.1.1 değişmedi. Kullanıcı ayrı popup'ın kaldırılmasını ve aynı anda3 küçük görsel gösterilmesini onayladı. Product PhotoSwipe desteği ve flag kapalı; Woo'nun mevcut jQuery Zoom plugin'i ilk istek üzerine orijinal fotoğrafta açılır. Yeni zoom motoru/dialog yok. Tekrar tıklama, Escape ve doğal scroll kapatır; Enter/Space/aria-pressed, native form/variation ve106 sabit galeri geometrisi korunur. Native zoom handle modern wc-zoom veya eski zoom kaydından seçilir. Üç görünür thumbnail seçili fotoğrafla ilerler; bütün fotoğraflar ve toplam sayacı korunur. Doğru oranlı cold preview defer değişmedi; zoom orijinalleri başlangıçta indirilmez.

Tema kaynağı 5bed7a8bf08172879f1d0782d38e7a634a7e2e75; gerçek CI ZIP SHA256 39857d4b72d49523589cbc1cd7048aad15a6200e0dae33fae3a6ecca3ff1d3a7. CI38901747977 PHP/JS/24 paket ve tüm browser regresyonları geçti; gerçek FTP ve bu yeni7 panel/zoom+16 mevcut+5 modül × iki Woo nesli × Chromium/WebKit matrisi henüz bekleniyor. Canlı inline zoom/popup yokluğu/3 preview ve performans da doğrulanacak. Önceki ağır PNG cold-LCP bütçesi ve fiziksel Safari/GPU/toolbar/pinch kabulü ayrıca açık.107 kabulü106 sonuçlarıyla tamamlandı sayılmaz.

## Son doğrulanmış devam noktası — 16 Ekim 2026 / 0.1.106 galeri ve geçiş canlı

Tema **0.1.104→0.1.105→0.1.106 canlı**, eklenti **1.1.1 runtime değişmedi**. İkinci ve sonraki fotoğrafların100×100 kare thumbnail kaynağına düşmesi native `woocommerce_gallery_image_size=woocommerce_single` ile giderildi; bütün fotoğraflar doğru intrinsic oran ve responsive kaynaklarını korur. Galeri mevcut native Woo düğümleri, PhotoSwipe, variation ve form sahibi olarak kalır. Doğru oranlı medium önizleme, gerçek galeri niyeti/görünürlükte özgün kaynağa mevcut adapter üzerinden geçer; komşu fotoğraf hazırlanır, tüm büyük PNG'ler başlangıçta indirilmez.

**Titreme düzeltmesi:** fotoğraf blokları100lvh tabanında sabit; `scroll-margin-bottom:100svh - 100lvh` yalnız snap alanını küçültür, root scroll-padding mevcut/küçük viewport farkı+normal panel payını karşılar. Normal fotoğraf payı genişlik başına ölçülür; panel compaction/height-only toolbar resize fotoğraf/snap koordinatlarını değiştirmez. Keşif rezervi normal panel yüksekliğinde sabit, track overflow-anchor:none. Keşif55/65% hysteresis ve tek rAF, IO yalnız genişlik değişince yeniden kurulur. Native belge overscroll:auto/pull-to-refresh yolu, açık panel root lock/bağımsız scroll ve gapless fotoğraflar korunur.

**Yayın:** kaynak [cf07ccff](https://github.com/muhammetdkaya/codela-storefront/commit/cf07ccff52ddfe24d050a4a6fbcf9a78ed5d4479); [CI+gerçek FTP38897448536](https://github.com/muhammetdkaya/codela-storefront/actions/runs/38897448536) başarılı,12:06:06Z. Gerçek CI ZIP, public manifest/source ve indirilen public ZIP SHA256 **b0f7713511ede4cbdf3bf823ad7d24c6ee7f5ca60c05f8377ac2e1d59ebfbdb4** aynı. Sonraki yalnız QA/dokümantasyon commitleri runtime paketini değiştirmez.

**Kabul:** PHP/JS/24 paket ve bütün browser regresyonları geçti. Üretim fixture'ı üç tekrarlı keşif gidiş/dönüş ve toolbar yükseklik simülasyonunda TÜM fotoğraf mutlak koordinatlarını ve keşif rezervini doğrular. [Gerçek WP/Woo38897793510](https://github.com/muhammetdkaya/codela/actions/runs/38897793510) iki nesil × Chromium/WebKit: ortam başına7 panel+16 mevcut+5 modül, **4/4 ortam ve112 başarılı kayıt**. Test kaynağı915a1b19f65b084eafe843fe560aaa928cb3c542, aynı106 ZIP/hash/source'a pin'li. Native form/variation POST/cart/checkout/account ve modüller geçti.

**Canlı:** WebKit38898205430, document38898205493 ve shell38898205482 başarılı. Sıkı [galeri38899177570](https://github.com/muhammetdkaya/codela-storefront/actions/runs/38899177570) gerçek beş fotoğraflı Kavis ürünü390/1280 kalite, doğru oran, decoded currentSrc, PhotoSwipe ve paneli doğruladı.90'ar animation frame ölçümünde keşfe gidiş/dönüşte **fotoğraf konum kayması0px, ters scroll düzeltmesi0px, durum geçişi1**, hedef sapması<0.4px. QA kaynağı0dc395aa0448cee73956fe99a5f5bd7e0d65c769. İlk canlı QA yanlışlıkla180px kısa çekiş kullanıyor, doğal ilk fotoğrafa geri oturmayı hata sayıyordu; yalnız harness gerçek fotoğraf yüksekliğinin%80'i olan kısmi harekete uyarlandı. Çıktı/konum assertion'ları kaldırılmadı ve runtime bu nedenle değiştirilmedi.

**Performans sınırı:** [38898205318](https://github.com/muhammetdkaya/codela-storefront/actions/runs/38898205318) cold mobil lab bütçesi hâlâ başarısız: home14448ms/ürün15884ms; ürün CLS0.02130.105'te tüm secondary orijinallerin başlangıçta indirilmesiyle oluşan53428ms/8184988byte regresyonu giderildi:106 secondary median **232507byte** (üç örnekte aynı), eski15s düzeyine döndü. Önceki ağır PNG cold-LCP işi ayrı açık; bütün gate'ler başarılı denmez. Medya dosyası/metadata'sı, ürünler, para birimi veya modül ayarları değiştirilmedi.

**Kalan/sıradaki:** bu kalite ve koordinat düzeltmesi kod/yayın/otomatik işlevsel kabul açısından tamam. Fiziksel Safari/GPU/toolbar/native yenileme hareketi cihazda ayrıca kontrol edilmeli; simülasyon gerçek cihaz kanıtı değildir. Gerçek harici gateway ve medya optimizasyonu ayrı açık. Kullanıcının son popup ve önizleme sayısı sorusuna öneri: aynı alanda yakınlaştırma, ayrı popup gerekmeyebilir; aynı anda3 önizleme veya yalnız1/5 sayacı. Bu yalnız öneridir; PhotoSwipe kaldırma/3 önizleme henüz uygulanmadı.

## Storefront 0.1.106 — 16 Ekim 2026 / sabit geçiş kabulü hazırlanıyor

Tema105→106; eklenti1.1.1 runtime/frozen0.1.1 değişmedi. Safari toolbar hareketinden bağımsız fotoğraf/snap konumları; genişlik başına normal panel payı, sabit keşif rezervi,55/65% hysteresis, rAF scroll ve width-only IO reconnect. Doğru oranlı medium önizlemelerden gerçek niyet/görünürlükte özgün responsive kaynaklara mevcut adapter geçer; başlangıçta bütün büyük PNG'ler indirilmez. Kaynak cf07ccff52ddfe24d050a4a6fbcf9a78ed5d4479; gerçek CI ZIP b0f7713511ede4cbdf3bf823ad7d24c6ee7f5ca60c05f8377ac2e1d59ebfbdb4. Tema CI38897448536 PHP/JS/24 paket ve bütün browser regresyonlarını, üç tekrarlı keşif/toolbar koordinat kontrolünü geçti; FTP ve bu yeni gerçek WP/Woo matrisi henüz bekleniyor.105 ürün panel/kalite dört ortamda geçti fakat genel matris38896666300 yeni WebKit block-checkout badge timeout'unda kaldı.105 cold ürün LCP53428ms ve8.18MB secondary regresyonu106 başlangıç defer düzeltmesiyle yeniden ölçülecek; önceki büyük PNG bütçesi de ayrı açık. Fiziksel Safari/GPU/toolbar hareketi otomatik test değildir.

## Storefront 0.1.105 — 16 Ekim 2026 / galeri kalite ve snap kabulü hazırlanıyor

Tema104→105: FlexSlider kapalıyken Woo'nun secondary fotoğraflara verdiği100×100 kare thumbnail yerine native woocommerce_single kaynağı; srcset ve doğru intrinsic oran korunur, hero eager/secondary browser lazy. Mobil native belge mandatory snap ve panelle eşleşen snapport; ilgili ürünler uzun native akış, açık panel bağımsız scroll. Eklenti1.1.1 runtime ve frozen0.1.1 değişmedi. Bu commit yalnız harness/dokümantasyon; gerçek105 CI ZIP/source/hash pin'li WP6.5.5/Woo9.0.2 + WP7.1.3/Woo11.2.1 × Chromium/WebKit yeni kısmi wheel hareketi ve bütün fotoğraf kaynak/ratio kabulünü çalıştırır. Matris/FTP/canlı sonucu henüz bekleniyor. Fiziksel Safari native yenileme ve önceki büyük PNG cold-LCP bulgusu ayrı açık.

## Son kabul — 16 Ekim 2026 / Storefront 0.1.99 ürün paneli canlı

## Storefront0.1.104 — 16 Ekim2026 kabul tamam

Tema101→104 canlı; eklenti1.1.1 runtime değişmedi. Fotoğraf/panel rezerv şeridi ve native Woo inline-block satır aralıkları kaldırıldı; görünür ürün kadrajı ve24px panel örtüşmesi korunur. Kapalı üründe native belge scroll/overscroll auto; açık panelde root lock. Aynı shared soft Button materyali. Gerçek WP/Woo38891126955 iki nesil × Chromium/WebKit,27şer kayıt,108 başarılı;104 CI ZIP a35e64aa80a3031f56e143a9cc482003fc514e0516408f31db7268b39409495c / kaynak68046d532d315e085c6a3037714dad44c41960bf. FTP38890740099 ve dört canlı işlev gate başarılı; sıkı WebKit38892115514 gerçek5 fotoğraflı Kavis kenarlarını ve decoded/opacity1 ekranını doğruladı. Fiziksel Safari native pull-to-refresh/toolbar hareketi otomatik kanıtlanmaz; root yolu doğrulandı. Ağır PNG cold-LCP lab bütçesi hâlâ başarısız. Medya/ayarlar, WordPress.org/frozen0.1.1 değişmedi. Ayrıntı: docs/storefront-integration-2026-10-16-photo-scroll.md. Bu tasarım işi kod/yayın/fonksiyonel kabul açısından tamam.


## Storefront0.1.101 — 16 Ekim2026 kabul tamam

Tema0.1.101 canlı; eklenti1.1.1 runtime değişmedi. Native ilgili ürünler fotoğrafların ardından, kısalan alt panel ve aynı shared soft Button materyali. Gerçek WP/Woo38861942257: iki nesil × Chromium/WebKit,27şer kayıt,108 başarılı.100 padding-only yükseklik hatası101’de düzeltildi. Gerçek FTP38861617638 ve dört canlı işlev gate başarılı; ağır PNG cold-LCP bütçesi açık ve başarısız. WordPress.org/frozen0.1.1 paketi değişmedi. Fiziksel Safari/gerçek gateway ayrıca açık. Ayrıntı: docs/storefront-integration-2026-10-16-product-discovery.md. Tasarımın kod/yayın/fonksiyonel kabulü tamamlandı.


Tema0.1.98→0.1.99 runtime kaynak **6e0f24bc142225b5520ebc65ab65343a648fe9df**, [CI+gerçek FTP38856773404](https://github.com/muhammetdkaya/codela-storefront/actions/runs/38856773404) başarılı. Gerçek CI ZIP/canlı manifest SHA256 **729406f2c749ccb0df0fc2c23527727f9a09cfe1b1a5930db8e384dd87ec322f**. Codela1.1.1 runtime, WordPress.org, dondurulmuş tema ve canlı mağaza ayarları değişmedi; bu depoda yalnız test/workflow/belge değişti.

Mobilde native dikey fotoğraf galerisi ve iki durumlu alt ürün paneli; özgün Woo form/quantity/variation_id/submit aynı DOM'da kalır. Etkin modüller ve native bilgi/yorumlar panelde, satın alma sabit. Eksik varyasyon/grouped seçim, invalid input, Escape/hash, native lightbox, bağımsız scroll ve masaüstüne tam DOM dönüşü test edildi.

[Gerçek kabul38857752496](https://github.com/muhammetdkaya/codela/actions/runs/38857752496) **başarılı**: WP6.5.5/Woo9.0.2 ve WP7.1.3/Woo11.2.1 × Chromium/WebKit; her ortam16 mevcut+5 growth+6 panel, **4/4 ortam ve108 kayıt**. Test kaynağı68870d15344e9b614e178f600d8611db10af0fe7. İlk fba194c testinde variation_id set edildikten sonra native disabled sınıfı kalkmadan tıklama yarışı görüldü; test Woo hazır durumunu bekler. Runtime/hash/source değişmedi ve assertion kaldırılmadı.

Final canlı WebKit38857865372, galeri38857865412, continuity38857663132 ve shell38857375207 başarılı. Eski demo ürünleri silindiğinden public read-only QA güncel Store API ürünü bulur. Gerçek mağazadaki10 üründe tek fotoğraf var; çoklu fotoğraf gezintisi izole3 görselli gerçek Woo ürünüyle4 ortamda geçti.

**Performans ayrı açık:** 38857662928 lab bütçesi BAŞARISIZ:1.6Mbps/150ms/4x CPU cold mobil median LCP home14708ms/ürün14772ms; PNG görseller ağır. Fonksiyonel kabul performans başarısı değildir. Medya/orijinaller değiştirilmedi; yedekli PNG türev optimizasyonu ayrı iş. Fiziksel Safari/görsel kabul, gerçek payment-provider ve eski JPEG backfill de ayrıca açık. Paneli yeniden kurma veya canlı modülleri kendiliğinden açma. [Ayrıntılı tema kabulü](https://github.com/muhammetdkaya/codela-storefront/blob/main/docs/acceptance/2026-10-16-product-sheet.md).

## Son kabul — 16 Ekim 2026 / Storefront 0.1.98 canlı, 84 gerçek kayıt başarılı

Tema0.1.97→0.1.98 son kaynak e9ea84afba345be111597ae3101eebaab1ab5d74, [CI+gerçek FTP38844898361](https://github.com/muhammetdkaya/codela-storefront/actions/runs/38844898361) ve beş final canlı gate başarılı. ZIP SHA256 8866f5171ba0ad964d9e94d5c961c9dfcf7e599275b4a2cbe11a24a6460a7569. Codela eklentisi1.1.1 runtime, WordPress.org ve dondurulmuş tema değişmedi; bu depoda yalnız workflow/test/belge güncellendi.

[Gerçek kabul38845599342](https://github.com/muhammetdkaya/codela/actions/runs/38845599342) başarılı: WP6.5.5/Woo9.0.2 ve WP7.1.3/Woo11.2.1 × Chromium/WebKit; her ortam16 mevcut akış+5 gerçek growth kabulü, **4/4 ortam,84 başarılı kayıt**. Test kaynağı 3d658ba41296804a994e84d21099dd2905f26f52. İlk denemede eski ortam WebKit mevcut block-cart rozetinde timeout oldu; growth kısmına gelmedi. Aynı paket/kodla failed job yeniden çalıştırıldı (attempt2), tamamı geçti; timeout nedeni kesinleştirilmedi, assertion kaldırılmadı.

Native galeride sabit ziyaretçi, fiyat yanında urgency, kompakt ETA/contact, %100 içerik genişliğinde shipping, bilgi bölümlerinin altında trust; yalnız ürün sayfasında tema CSS sahibi. Original callback/REST/script/ayarlar eklentide; cart default CSS'i test edildi. Store API $20→$40/$100 gerçek ilerleme; kapalı modüllerde markup yok. Canlı modül ayarları ve değerler değiştirilmedi. [Ayrıntılı kayıt](docs/storefront-integration-2026-10-16-product-modules.md), [tema devam noktası](https://github.com/muhammetdkaya/codela-storefront/blob/main/AGENTS.md).

**Sıradaki:** uygulama/yayın/otomatik kabul tamam; bu işi yeniden kurma veya canlı modülleri kendiliğinden açma. Kullanıcı görsel kabulü/fiziksel Safari/safe-area, gerçek gateway/üçüncü taraf medya ve eski JPEG backfill ayrı kalır. Önceki97 matris38779779538 attempt2 ve performance38780472484 de başarılı; tarihî pending notlar kapanmıştır.

## Önceki hazırlık kaydı — 16 Ekim 2026 / Storefront 0.1.98 ürün modülleri

Tema0.1.97→0.1.98 kaynak [e9ea84af](https://github.com/muhammetdkaya/codela-storefront/commit/e9ea84afba345be111597ae3101eebaab1ab5d74), [CI+gerçek FTP38844898361](https://github.com/muhammetdkaya/codela-storefront/actions/runs/38844898361) başarılı. Ürün sayfasında etkin altı growth modülünün görünüm sahibi tema; yedi default CSS handle'ı yalnız üründe kaldırılır. Orijinal veri/REST/live scriptler/şartlar eklentide; plugin runtime1.1.1 ve WordPress.org/dondurulmuş tema değişmedi.

Gerçek CI ZIP SHA256 8866f5171ba0ad964d9e94d5c961c9dfcf7e599275b4a2cbe11a24a6460a7569. Bu commit yalnız test/workflow/belge değiştirir; yeni pakete pin'li iki WP/Woo ailesi × Chromium/WebKit kabulü ve gerçek fiziksel ürünle altı modül testi başlayacak. Sonuç henüz doğrulanmadı. [Kabul kaydı](docs/storefront-integration-2026-10-16-product-modules.md). Canlı modül ayarları değiştirilmedi; örnek değerler yazılmadı. Fiziksel Safari ve gerçek gateway ayrı kalır.

Önceki97 matris38779779538 attempt2 ve performance38780472484 sonradan başarılı doğrulandı; eski bekliyor notları tarihîdir, bu sonuçlar98'in kabulü sayılmaz.

## Son kabul —Storefront0.1.91

15 Ekim2026: **tema0.1.90→0.1.91 canlı**, Codela1.1.1 değişmedi. [Kaynak eadd2c55](https://github.com/muhammetdkaya/codela-storefront/commit/eadd2c55043b31083a7c209271946db5b32daee7), [CI+gerçek FTP38712509087](https://github.com/muhammetdkaya/codela-storefront/actions/runs/38712509087) başarılı; gerçek deploy09:26:31Z.

Ürün adları temanın sans-serif ailesi13/14px500, fiyat16/17px500. Tek beyaz kartta dış çizgi kaldırıldı; footer ayırıcı surface-muted. Native secondary Button mevcut sf-ui-surface ortak materyaline bağlandı; açık dolgu, saydam kenar, inset olmayan gölge ve opaque/forced-colors fallback'leri aynı deklarasyonlardan gelir.44px, native SVG/Woo URL/AJAX/ARIA ve1360px katalog korunur; yeni JS/bağımlılık yok.

CI PHP/JS/paket ve tüm Chromium regresyonları başarılı; katalog5 bağlam×5 genişlikte sans-serif/500/ince ayırıcı/tek düğme yüzeyi doğrulandı. Canlı WebKit38712961618, shell38712961983, galeri38712961912, belge38712961878, performans38712962046 başarılı. Gerçek Türkçe ürün arama görüntüsü incelendi; home/search/product CSS0.1.91 doğrulandı. Hız artış yüzdesi iddia edilmez.

Gerçek WP/Woo yeni91 matrisi: [38713426329](https://github.com/muhammetdkaya/codela/actions/runs/38713426329) başarılı: WP6.5.5/Woo9.0.2 ve WP7.1.3/Woo11.2.1, Chromium/WebKit13'er check (4/4 ortam52 kayıt). Test kaynağı597f6b2260d3e581e4e1899fac4a07d2fe71bb8c;91 ZIP SHA25646a31a2e34ccb3e52ea07440dce6ef56e5042706dbb93382e97e2bd1075bfa7e. İlk38713073692 çalışması gruplu ürünün90'dan beri tam satırda olan metinli aksiyonunu yanlış biçimde kompakt düğme saydı; test kompakt/simple-variable ve metinli/grouped-external yerleşimlerini ayrı doğrulayacak şekilde düzeltildi, aynı91 tema paketi yeniden başarılı sınandı..
Kalan: kullanıcının yeni fiziksel cihaz görsel kabulü, gerçek ödeme sağlayıcısı/üçüncü taraf medya ve kullanıcı istemeden yeniden giriş istenmeyecek eski JPEG backfill.

# Bağımsız Storefront0.1.88 —15 Ekim2026

Tema88 [CI+gerçek FTP38678440344](https://github.com/muhammetdkaya/codela-storefront/actions/runs/38678440344) başarılı; kaynakd64106c4d12e58e57d459eb802d5238c7a5a568b. Native kart tüm liste bağlamlarında1:1 contain/tek görsel, iki satır küçük başlık, aynı footer'da native fiyat+ortak secondary Button. Simple Add, variable Options; stok yoksa badge/aksiyonsuz. Woo native URL/AJAX/data/ARIA korunur; yeni JS veya kopya paint yok. Signed-in Codela hesap değişmedi.

Bu commit test/workflow/docs: ZIP SHA-256 f7787712741facc62317f0af678f746b9a4d41b57a1e99e0899b0f3aa4e1962f.5 native kart bağlamında footer/stockless/secondary/44px/typography kontrolü genişletildi. [88 gerçek matrisi38678750705](https://github.com/muhammetdkaya/codela/actions/runs/38678750705) başarılı: iki WP/Woo ailesi, Chromium/WebKit13'er check;4/4 ortam52 kayıt. Her native kart bağlamında1:1/footer/secondary44px/stockless doğrulandı. Beş canlı gate ve gerçek Türkçe screenshot incelemesi başarılı. [Kabul](storefront-integration-2026-10-15-catalog.md). Sıradaki iş görsel kullanıcı onayı/fiziksel cihaz; aynı yayını/testleri tekrarlama. Eklenti1.1.1 runtime/WordPress.org ve dondurulmuş0.1.1 tema değişmez.

## Önceki tarihli kayıtlar

# Bağımsız tema —15 Ekim2026 /0.1.87

Tema0.1.87 CI+gerçek FTP [38676747269](https://github.com/muhammetdkaya/codela-storefront/actions/runs/38676747269) başarılı; kaynak 252b51d5a9574e8ac3073ce9227b5d348dd8107b. Mobil tek Cart mevcut soft IconButton'ı Menu ile aynı44×44 dış ölçü/materyal/etkileşimde kullanır. Desktop ortak grup korunur; yeni paint/JS/controller yok.

Bu commit yalnız test/workflow/docs:87 ZIP SHA-256 74acd93066dd2cbc428b2a5280a296fdb58f9f65aed19be97d338152399b8f6d; [Gerçek matris38677123189](https://github.com/muhammetdkaya/codela/actions/runs/38677123189) başarılı: iki WP/Woo ailesi, Chromium/WebKit13'er check;4/4 ortam52 kayıt. Native Woo Header kontrolüne dış ölçü/materyal eşitliği eklendi.87'nin kendi52 kaydı ve genişletilmiş Cart/Menu eşitliği geçti. Canlı WebKit38677093388 ve diğer dört canlı gate başarılı; [87 kabul](storefront-integration-2026-10-15-icon-buttons.md). Sıradaki iş fiziksel iPhone kabulü; aynı düzeltmeyi/testi/yayını yeniden başlatma. Codela1.1.1 runtime/WordPress.org ve dondurulmuş0.1.1 tema değişmedi.

## Önceki kayıtlar

# Bağımsız tema —15 Ekim2026

Tema **0.1.86 canlı**, Codela eklentisi **1.1.1**. İki WP/Woo ailesinde Chromium ve WebKit'in13'er gerçek akışı başarılı (4/4 ortam,52 kontrol). [Son gerçek kabul](storefront-integration-2026-10-15.md), [güncel tema teknik kaydı](https://github.com/muhammetdkaya/codela-storefront/blob/main/docs/storefront-theme.md). Eklenti runtime/WordPress.org yayını değiştirilmedi; dondurulmuş0.1.1 bootstrap tema kopyası değiştirilmez.

## Önceki tarihli kayıtlar

Aşağıdaki güncel/bekliyor ifadeleri yazıldıkları aşamaya aittir; üstteki kaynak esas alınır.

# Güncel bağımsız tema durumu —14 Ekim2026

Tema **0.1.84 canlı**, Codela eklentisi **1.1.1**. İki WP/Woo ailesinde Chromium ve WebKit'in 11'er gerçek akışı başarılı (4/4 ortam). [Güncel tema kaydı](https://github.com/muhammetdkaya/codela-storefront/blob/main/docs/storefront-theme.md), [gerçek entegrasyon sonucu](storefront-integration-2026-10-14.md). Eklenti runtime ve WordPress.org yayını değişmedi; dondurulmuş0.1.1 paketini değiştirme.

## Tarihli kayıtlar

Aşağıdaki bekliyor/henüz ifadeleri yazıldıkları aşamayı gösterir; üstteki güncel kaynak esas alınır.

# Bağımsız tema deposuna geçiş — 10 Ekim 2026

Güncel tema kaynağı artık [muhammetdkaya/codela-storefront](https://github.com/muhammetdkaya/codela-storefront), `theme/codela-storefront/`. Tema kaynakları 0.1.1 olarak değişmeden taşındı. Eklenti 1.1.1; tema ayarları ve köprü bu depoda kalır. Header/Footer ayrı alt menü gerekliliği korunur; henüz uygulanmadı.

Tema dağıtımı ayrı workflow ile yalnız tema dizinini günceller, bağımsız ZIP/manifest yayımlar. Eklenti yükleyicisi sabit codela.dev manifest'ini kısa önbellekle okur, sabit ZIP URL'sini ve SHA-256'yı doğrular. Eski paket yalnız dondurulmuş 0.1.1 bootstrap yedeğidir; yeni tema geliştirmelerini buraya kopyalama. Remote manifest yoksa yedek sürüm bildirilir; seçilen remote ZIP doğrulanamazsa daha eski pakete sessiz geçilmez.

Tema commit: 3c6fabf3684aca41997c1df1ddaf63baec10941a. Actions 38051320461: validate başarılı (PHP lint, JS sözdizimi, altı test, ZIP). Deploy: CODELA_FTP_PASSWORD eksik, FTP bağlantısı kurulmadı. Secret yeni depoya eklendikten sonra workflow yeniden çalıştırılmalıdır. codela-site hesabındaki tema FTP şifresi gerekir; plugin FTP hesabını karıştırma.

Köprü manifest ve offline fallback testleri eklendi; bu commit'in CI sonucu bekleniyor. Gerçek tarayıcı/admin bar ve canlı tema 0.1.1 henüz doğrulanmadı.

## Taşıma öncesi kayıt

# Codela Storefront 0.1.0 — first live-test release

## Decisions

Speed first, then stability, usability and styling. The theme requires Codela;
Codela remains independent of the theme. No SPA/headless stack, page builder,
font CDN or animation library. WordPress block templates/theme.json provide the
layout; WordPress Interactivity API activates the header actions. The WooCommerce
Store API owns cart state, stock, quantity limits, tax and money calculations.

Approved header: logo left, search/bag/menu right. All three panels fill the screen,
slide down to open and slide up to close with synchronized icons (340 ms).
Reduced-motion preferences disable animation. Native dialog supplies modality and
keyboard containment; closing restores the original scroll position and focus.

## Installation

Codela > Settings > Theme is part of the existing settings screen (including AJAX
navigation). Install, update, activate, download and save use separate POST actions
with per-action nonces and WordPress capabilities. Installation never activates.
WordPress 6.5+, PHP 8.0+, WooCommerce 9.0+ required. Multisite is intentionally
managed through Network Admin; the site-level installer declines it.

The reviewed source lives in `codela-commerce-toolkit/theme-package/codela-storefront/`.
The plugin builds a temporary ZIP from that fixed folder using WordPress PclZip.
No external package URL or uploaded source is accepted. Theme_Upgrader performs
installation; its upgrade method supplies core temporary-backup/rollback handling.
Temporary archives are removed. The downloadable ZIP supports manual installation.

Codela.dev's existing plugin deployment carries these source files. Its existing
`codela-site` marketing theme/repository is unchanged. The owner can install and
then activate Storefront from Codela settings for a live test. WordPress.org
publication is a separate action; this release does not trigger it.

## Shared settings and data

Brand text, menu and optional featured product ID live in `codela_theme_settings`.
Existing Codela Store Appearance colors and storefront font/corner settings are
reused. A menu selected in Codela or the registered `primary` location is used;
otherwise visible product categories become navigation. Custom logo uses the
standard WordPress custom-logo storage.

A static homepage with content renders that editable content. Otherwise the
server-rendered product selection is the initial homepage. Product and catalog
use WooCommerce's legacy-template block to preserve Codela hooks, variable-product
forms and extensions inside a block theme. Cart/checkout/account pages keep their
existing content/blocks/shortcodes. Their final bespoke designs remain future work.
No products, pages, checkout content, menus or store settings are auto-created.

Search matches titles/content with WordPress search plus exact SKU (including a
variation SKU's parent). It honors search visibility, publication/password and
out-of-stock visibility. Results are bounded to eight. Unicode matching follows
the site's database collation; typo tolerance and a dedicated search index are not
part of this first release. Browser requests are debounced, canceled and sequence
checked. Results/prices are not cached across customers.

Cart is requested on opening, with same-origin cookies and no-store. Nonces come
from the uncached cart GET response, not cacheable page HTML. Mutations are serialized
and authoritative data is reloaded after failures. A cart GET refreshes expired
nonces. Amounts, currency precision, variations and server quantity limits are used.
Checkout links to the real WooCommerce checkout. The first view does not fetch the
cart just to populate its badge; the badge becomes current on the first cart open.

## Validation

- `php tools/test-theme-support.php`: method, nonce, capability, multisite,
  dependencies and package contracts. Included in deployment validation.
- `node --input-type=module --check < codela-commerce-toolkit/theme-package/codela-storefront/assets/storefront.js`
- PHP lint for all changed PHP files (also part of existing deployment validation).
- `tools/test-theme-wordpress.php setup|verify`: isolated real WordPress/WooCommerce
  integration: builds and installs ZIP through Theme_Upgrader, confirms installation
  leaves active theme unchanged, separately activates, checks public/hidden/draft/
  password/SKU visibility, REST argument validation, rendering, cart mutations and
  stock limits. Run only in an empty disposable site, with the theme bridge loaded.

Test harness used WordPress 7.1.3, WooCommerce 11.2.0 and PHP 8.3.6 with SQLite.
The isolated harness loads the actual theme bridge and shared appearance files;
it does not substitute for regression tests of every Codela module. Existing plugin
CI checks still gate deployment. Real-device Safari animation/performance and the
store's payment-provider flow remain live acceptance tests. No purchase was made.


## Icon audit and fix — 10 October 2026

- Root cause: Settings > Theme requested `codela_render_icon('layout')`,
  but `admin-icons.css` had no corresponding mask. Added the layout mask and
  the matching WordPress Dashicon fallback mapping.
- Existing admin approach is local SVG data-URI masks (53,347 bytes before this
  fix), with no icon JavaScript runtime or CDN. It is suitable for the existing
  admin UI; loading that whole stylesheet on the storefront is unnecessary.
- The theme already uses eight local Lucide SVG assets, 309–417 bytes each.
  Keep that selective loading model. Shared visual contract: 24×24 viewBox,
  stroke width 2, round linecaps/joins, monochrome. The new layout icon follows
  that contract. Shared language does not require loading admin assets in the theme.
- Migrate legacy plugin icons incrementally when their screens are changed;
  preserve existing renderer names/aliases. Do not claim the whole plugin now
  uses one icon family: legacy/custom drawings remain.
- Theme stays 0.1.0; this is an admin icon correction, not a new theme package.
- Validation: layout renderer/mask linkage and decoded SVG structure checked.
  Browser rendering could not run: the local Playwright browser is not installed;
  local PHP is also unavailable. Repository CI subsequently passed PHP validation.
  No full plugin regression, real iPhone/Safari or live admin visual check yet.
- Publication: source commit [ab81d02](https://github.com/muhammetdkaya/codela/commit/ab81d02f4faa97965b658fa288530ca71c74afb2).
  [Actions run 38027985553](https://github.com/muhammetdkaya/codela/actions/runs/38027985553)
  passed validation (including PHP lint and existing deployment gates), but both
  deployment attempts stopped at `connect (RuntimeError)` before file transfer.
  The fix is committed, not deployed; WordPress.org was not published. Resolve
  the FTPS connection failure and rerun the deployment before live visual acceptance.
- Next: confirm the Theme icon in live Codela settings, then continue the
  previously recorded mobile panel/search/cart acceptance checks.


## Settings organization and working cadence — 10 October 2026

User-approved requirement: Codela > Settings > Theme must contain separate
submenus for Header (Üst alan), Footer (Alt alan), and other theme sections as
they are developed. Add each section's necessary settings in the same work as
its theme design; do not postpone plugin integration until the theme is finished.
Reuse shared appearance settings instead of duplicating them. This navigation
requirement is recorded, not yet implemented.

Small source changes may continue to trigger the existing codela.dev deployment.
No separate development branch or disabled automatic deployment is requested.
Batch related edits, read relevant files only, and avoid repeatedly polling
workflow status. These preferences do not authorize WordPress.org publication.


## Deployment retry and actual cause — 10 October 2026

The earlier `connect (RuntimeError)` label covered several later operations.
Retry run [38038077634](https://github.com/muhammetdkaya/codela/actions/runs/38038077634)
identified the actual failure as verification of the existing plugin bootstrap.
The script required the old `Codela Commerce Toolkit` display name, while the
last deployed package has the new checkout/shipping/notifications name.

Commit [df06f862](https://github.com/muhammetdkaya/codela/commit/df06f862565b7ddaa7e8f2ac2df34128f163fde1)
accepts the known new name only with the exact `codela-commerce-toolkit` text
domain and retains historical-name support. Unrelated names and wrong text
domains are rejected before writes. Connection diagnostics now report precise
stages without exposing credentials. All 16 offline deployment tests passed;
GitHub validation also passed.

Deployment [38038229863](https://github.com/muhammetdkaya/codela/actions/runs/38038229863)
completed successfully: validate and deploy passed (confirmed 10 October).
This establishes plugin package deployment; it does not establish authenticated
admin visual acceptance. No product version changed for that deployment.


## Storefront 0.1.1 — admin toolbar and panel controls — 10 October 2026

Theme 0.1.0 → 0.1.1; plugin remains 1.1.1. Theme asset versions also move to
0.1.1 so installed updates invalidate browser caches.

- Scroll lock captures the body's rendered top instead of assuming its origin
  equals negative scrollY. This retains WordPress's html admin-toolbar margin.
- The toolbar keeps its current screen position during scroll lock, including
  WordPress's absolute mobile toolbar. Original inline body/toolbar styles and
  page scroll are restored when closing.
- Native dialog starts below the visible toolbar and subtracts that space from
  its height; offscreen/hidden/missing toolbars reserve no panel space. Resize
  recalculates the offset.
- Close/action buttons, search field/container and cart quantity controls reuse
  the existing shared small/box radius variables. Default theme controls use
  12px when no token is available; an explicit square setting still applies.
  No duplicate corner setting was added.
- Validation: JS module syntax passed; six offline admin-bar/scroll scenarios
  passed, including desktop 32px, mobile 46px, scrolled/offscreen, hidden/missing
  toolbar, inline-style restoration and scroll restoration. These are logic
  tests, not a substitute for browser layout tests. Browser download failed.
- Publication: source [11e4f3b2](https://github.com/muhammetdkaya/codela/commit/11e4f3b20799c972f3ab3a9ab1969a94eb563f21);
  [Actions 38049696933](https://github.com/muhammetdkaya/codela/actions/runs/38049696933)
  validation passed and deployment is running. Installed-theme update is
  not yet confirmed. Plugin deployment carries the bundled theme package only.
  Update the installed theme from Codela > Settings > Theme to apply 0.1.1.
- Next: confirm deployment and theme update, then visually check all three
  panels logged in/out and on a scrolled mobile page. Header/Footer settings
  submenus remain required future work.


## Güncel çalışma — 11 Ekim 2026 / Storefront 0.1.17 ayar köprüsü

- Storefront'un kendi `config/settings.json` şemasındaki `checkbox` alan türü desteklenir. Alan kimliği/etiketi/varsayılanı temadan gelir; eklentiye tema seçeneği hard-code edilmez. Boolean varsayılanı UI'da korunur; açık/kapalı kayıtları true/false olur, bozuk değerler atomik olarak reddedilir. Sadece seçilen bölüm kaydedilir; diğer tema ayarları korunur.
- Admin formunda checkbox ve açık bir hidden=0 alanı vardır. Tema alanı etiket/açıklamaları temanın çeviri domain'i üzerinden gösterilir. Yetki, nonce ve POST sınırları değişmez.
- Tema 0.1.17 bununla Header alt menüsünde “Mobil alt menü” aç/kapa alanı sunar; asıl header/alt menü kaynakları bağımsız codela-storefront deposundadır. Dondurulmuş eklenti tema paketi, Hesabım ve diğer modüller değiştirilmez.
- Eklenti sürümü 1.1.1 kalır; WordPress.org yayını yapılmaz. PHP lint ve `tools/test-theme-support.php` geçti: default/on/off, gerçek admin form checked çıktısı, hatalı değerler, CSRF/yetki ve bölüm izolasyonu. Köprü `07418c938e2d099e330e6c03d332a826e3c3b67f`, [Actions 38130707958](https://github.com/muhammetdkaya/codela/actions/runs/38130707958) validate + deploy başarılı: 983 dosya checksum ile doğrulandı, bootstrap geçişi ve public sağlık kontrolleri geçti. Free edition [38130707988](https://github.com/muhammetdkaya/codela/actions/runs/38130707988) başarılı.
- Storefront 0.1.17 kaynak `5679b4a6ef9f24b1eb7fa0ac7d3fb9555c76dca8`, [Actions 38130928343](https://github.com/muhammetdkaya/codela-storefront/actions/runs/38130928343) validate + FTPS deploy başarılı. Mevcut footer ve plugin-owned oturum içi Hesabım izolasyonu korunur. Sıradaki iş: canlı ayar ekranı ve gerçek iPhone Safari kabulü. FTPS dağıtımı tek başına oturum açılmış UI testini doğrulamaz; canlı ayar değiştirilmedi.







