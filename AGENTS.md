# Codela — güncel Storefront durumu

## 18 Ekim 2026 — 1.1.4 gerçek sayfa önizlemesi (kabul/yayın bekliyor)

Eklenti **1.1.3 → 1.1.4**, editör varlık sürümü **1.0.1 → 1.0.2**. Son yayımlanan kompakt/odak modu korunur. Codela düzen başlığındaki Gerçek önizleme, native WordPress kayıt akışıyla taslak sayfayı taslak olarak kaydeder; yayındaki sayfada autosave kullanır. Aynı gerçek tema belgesi modal içindeki mobil/masaüstü iframe'de açılır; özel renderer, yeni içerik kaynağı, REST kayıt yolu veya mağazaya yeni JS eklenmez. Yenileme açık kullanıcı eylemidir; hatalı/kilitli düzenlerde engellenir. Önizleme hataları görünür ve yeniden deneme vardır.

JavaScript sözdizimi yerelde geçti. Gerçek WP6.5.5/Woo9.0.2 ve güncel WP/Woo Chromium/WebKit testleri yeni mobil iframe, masaüstü genişliği, güncel taslak içeriği, published içeriği değiştirmeme, draft durumunu koruma ve geçersiz düzen kilidi için genişletildi; CI sonucu bekliyor. Tema ayrı repoda **0.1.135 → 0.1.136** mobil source sizes düzeltmesini taşır. İki depo yayını henüz doğrulanmadı; WordPress.org, mevcut içerik ve ana sayfa ataması değişmez. Fiziksel cihaz ve gerçek kullanıcı içerikli performans ayrı kabul. Sıradaki iş: yeni tema kaynağına pin'li gerçek kabul, PR CI ve delta FTP sonuçlarını doğrula; iki durum belgesini kanıtla güncelle.

## 18 Ekim 2026 — Codela 1.1.3 mobil sayfa düzenleyicisi yayınlandı

Kullanıcının onayladığı kompakt sayfa bölümü paneli için [PR #4](https://github.com/muhammetdkaya/codela/pull/4) **squash main 5239a5777d86653fd0edbc23205dd0098b3132ab** olarak birleştirildi. Eklenti sürümü **1.1.3**, sayfa düzenleyici varlık sürümü **1.0.1**, tema ayrı repoda hâlâ **0.1.135**. [Gerçek WordPress/WooCommerce kabul matrisi](https://github.com/muhammetdkaya/codela/actions/runs/39114179710) WordPress 6.5.5/WooCommerce 9.0.2 ile güncel WordPress/WooCommerce, Chromium ve WebKit'te **success**; tek ekleme düğmesi, 10 bölüm, yalnız Codela sayfasında odak görünümü, karışık içerikte normal editöre otomatik dönüş, SSR, izin ve migration rollback denendi. [Ana dal doğrulama + FTP yayını](https://github.com/muhammetdkaya/codela/actions/runs/39114388530) **success**: 18 Ekim 09:13:11 UTC **991 dosya doğrulandı, 5 dosya aktarıldı, 986 sunucuda korundu**.

**Çalışma şekli:** Sadece tek `codela/page-layout` kök bloğu bulunan sayfalarda `cdl-layout-workspace-active` odak modu otomatik açılır. Gutenberg'in genel blok araçları geri plana alınır, sayfa başlığı/önizleme/kaydetme/revizyonlar ve WordPress editör veri deposu korunur. PluginDocumentSettingPanel üzerinden standart düzenleyiciye dönülebilir. Metin/başka Gutenberg blokları olan sayfada mod otomatik kapanır, diğer bloklar silinmez. Codela kartları kapalıyken özet ve açma düğmesi görülür, işlemler açılınca ortaya çıkar; tek "Bölüm ekle" alanı vardır, vitrin ilk sıraya eklenir. Frontend değişmedi, ikinci içerik/yazma sistemi kurulmadı. Editör **yeni bağımsız wp-admin route değildir**; mevcut WordPress sayfa düzenleyicisindeki güvenli odak görünümüdür.

**Kalan gerçek kabul:** FTP, gerçek sitede WordPress eklentisinin etkin olduğunu veya yönetici oturumundaki iPhone Safari arayüzünü bizzat doğrulamaz; gerçek içerikle kayıt/önizleme, fiziksel iPhone ve WP admin mobil kontrolleri ayrı bakılmalıdır. Dokunmatik sürükleme için varsayılan Gutenberg mekanizması yanında yukarı/aşağı düğmeleri korunur; ayrıca özel bir sürükleme motoru eklenmedi. Ana sayfa ataması/var olan post_content değiştirilmedi, WordPress.org yayımlanmadı. Sonraki işlerde yalnız yüzey ihtiyacı için ikinci React state kaynağı, ikinci WP admin kaydetme modeli ya da tekrar eden Woo kartları yazılmamalı.

## 18 Ekim 2026 — Page Sections yayında; doğrulanmış kapanış

**Güncel yayın:** Codela eklentisi **1.1.2** ve Page Sections API **1.0.0**, tema **0.1.135**. Eklenti PR #3 squash main **c70eb5a7fb0dbb1d502958e2027b8d4343758d54**; gerçek WordPress 6.5.5/WooCommerce 9.0.2 ile güncel WordPress/WooCommerce, Chromium/WebKit düzenleyici, görünüm değiştirme, limit, revizyon, yetki, taslak/etkinleştirme/geri alma kabulü [39107965550](https://github.com/muhammetdkaya/codela/actions/runs/39107965550) **success**. Eklenti doğrulama+FTPS [39108239618](https://github.com/muhammetdkaya/codela/actions/runs/39108239618) **success**: 18 Ekim 07:36:52 UTC sabit c70eb5a, **991 dosya doğrulandı, 10 aktarıldı, 981 sunucudan kullanıldı**.

Tema PR #53 squash main **28290af0eb6586e0c212518a651ee80c90bc58c1**; PR CI [39101147457](https://github.com/muhammetdkaya/codela-storefront/actions/runs/39101147457) ve main validation+FTP [39108387407](https://github.com/muhammetdkaya/codela-storefront/actions/runs/39108387407) **success**. FTP günlüğü **18 Ekim 07:44:44 UTC: Storefront deployed; checks passed.** Theme 0.1.135 kaynak/test/yayın zinciri kapandı. Daha eski aşağıdaki 'kabul/yayın bekliyor' bölümü tarihsel kayıttır.

**Davranış:** Tek Codela sayfa düzenleyicisi post_content/InnerBlocks ve WordPress taslak/revizyon modeli kullanır. En fazla 10 bölüm, bir ilk vitrin, 6 kategori, 4 tanıtım varyantı, 48 ürün bütçesi; ortak Woo/galeri/UI korunur. Codela → Tema → Sayfalar, aynı sayfa düzenleyicisine yönlendirir. Eski ana sayfa içeriği **otomatik atanmadı, silinmedi, yeni düzene geçirilmedi**; manuel taslak/önizleme/etkinleştirme ve geri dönüş gerekir.

**Hâlâ gerçek canlı kabul gerekenler:** Yönetici oturumunda gerçek içerikle sayfa hazırlama ve isteğe bağlı ana sayfa atama; fiziksel iPhone Safari görsel/dokunma kontrolü; gerçek görsellerle cold LCP/CLS/INP ölçümü. CI sentetik ve izolasyonlu WordPress ortamında başarılıdır, üretim admin kayıt turu veya saha performansı kanıtı değildir. WordPress.org ayrı yayını yapılmadı. Bağımsız açık sepet PR #14 bu işin parçası değildir. Yeni değişiklikte iki ayrı içerik kaynağı veya ikinci slider/kart motoru kurulmayacak.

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

## Çalışma —16 Ekim2026 /Storefront0.1.111 satın alma paneli

Tema111 paket/source/hash pin'i ve gerçek QA güncellendi. Kapalı panelde kargo/contact yokluğu, native miktar stepping, açık panelde özgün ETA/live shipping disclosure ve WhatsApp satırı kontrol edilir. Eklenti runtime1.1.1 ve WordPress.org değişmedi. [Yeni kabul kaydı](docs/storefront-integration-2026-10-16-product-sheet-111.md); matris sonucu henüz bekleniyor.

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

## Güncel — Storefront 0.1.97 ortak zemin canlı

15 Ekim2026: Tema0.1.96→0.1.97 CSS-only ortak sayfa canvas düzeltmesi [CI+gerçek FTP38779434836](https://github.com/muhammetdkaya/codela-storefront/actions/runs/38779434836) başarılı. Body/ürün/footer ve page/panel zeminleri canlı tarayıcıda #f8f7f4; beyaz kart/input ve Header/dock materyali ayrı kalır. Codela1.1.1 runtime/WordPress.org/dondurulmuş0.1.1 tema değişmedi. Workflow gerçek97 kaynak327f090dac39b9078731cbf6372e7d734b647919 ve ZIP SHA256b895ba0a4a4a192f082c5e1f58776b1fc29479f3804f9a5a899247bb19bf9f67'a pin'li.

[Matris38779779538](https://github.com/muhammetdkaya/codela/actions/runs/38779779538) ilk denemede FTP bitmediği için paket404'te kurulumda durdu; tema testleri çalışmadı. Canlı dağıtımdan sonra aynı paketle failed job'lar yeniden başlatıldı (attempt2); sonucu ayrıca doğrulanacak. Önceki0.1.96 64 kontrol97'ye mal edilmez. [Güncel tema kabulü](https://github.com/muhammetdkaya/codela-storefront/blob/main/docs/acceptance/2026-10-15-page-canvas.md).

## Son kabul — Storefront 0.1.96 mağaza/kategori filtreleri

15 Ekim 2026: Tema0.1.96 [kaynak5ba4c0cd](https://github.com/muhammetdkaya/codela-storefront/commit/5ba4c0cd6394ffd6e407f74dcd2db8ffbc574dca), [CI+gerçek FTP38775799204](https://github.com/muhammetdkaya/codela-storefront/actions/runs/38775799204) ve beş canlı gate başarılı. Codela1.1.1 runtime/WordPress.org yayını/dondurulmuş0.1.1 tema değişmedi. Tek mevcut dialog/Header IconButton içinde Filters, native GET fiyat/sıralama, kategori scope/reset; gerçek Türkçe canlı tarayıcıda doğrulandı.

Bu depoda yalnız test/workflow güncellendi. [Gerçek kabul38776765741](https://github.com/muhammetdkaya/codela/actions/runs/38776765741): iki WP/Woo nesli × Chromium/WebKit16'şar, toplam64 başarılı. Test kaynağı4874d0e43724466d511cde641955b11b0048813f. Gerçek CI ZIP hash17999f0f5c366303d4131ba15355c1348a7b787f64ac81ea1de92ed15d2b5405. Önceki hash-pin ve kaldırılmış select.orderby fixture hataları düzeltildi; yeni runtime yayını değil. [Güncel tema kabulü](https://github.com/muhammetdkaya/codela-storefront/blob/main/docs/acceptance/2026-10-15-catalog-filters.md) esas alınır. Fiziksel Safari/kullanıcı görsel kabulü, gerçek gateway/üçüncü taraf medya ve yetkili eski JPEG backfill ayrı kalır.

## Son kabul —Storefront0.1.91

15 Ekim2026: **tema0.1.90→0.1.91 canlı**, Codela1.1.1 değişmedi. [Kaynak eadd2c55](https://github.com/muhammetdkaya/codela-storefront/commit/eadd2c55043b31083a7c209271946db5b32daee7), [CI+gerçek FTP38712509087](https://github.com/muhammetdkaya/codela-storefront/actions/runs/38712509087) başarılı; gerçek deploy09:26:31Z.

Ürün adları temanın sans-serif ailesi13/14px500, fiyat16/17px500. Tek beyaz kartta dış çizgi kaldırıldı; footer ayırıcı surface-muted. Native secondary Button mevcut sf-ui-surface ortak materyaline bağlandı; açık dolgu, saydam kenar, inset olmayan gölge ve opaque/forced-colors fallback'leri aynı deklarasyonlardan gelir.44px, native SVG/Woo URL/AJAX/ARIA ve1360px katalog korunur; yeni JS/bağımlılık yok.

CI PHP/JS/paket ve tüm Chromium regresyonları başarılı; katalog5 bağlam×5 genişlikte sans-serif/500/ince ayırıcı/tek düğme yüzeyi doğrulandı. Canlı WebKit38712961618, shell38712961983, galeri38712961912, belge38712961878, performans38712962046 başarılı. Gerçek Türkçe ürün arama görüntüsü incelendi; home/search/product CSS0.1.91 doğrulandı. Hız artış yüzdesi iddia edilmez.

Gerçek WP/Woo yeni91 matrisi: [38713426329](https://github.com/muhammetdkaya/codela/actions/runs/38713426329) başarılı: WP6.5.5/Woo9.0.2 ve WP7.1.3/Woo11.2.1, Chromium/WebKit13'er check (4/4 ortam52 kayıt). Test kaynağı597f6b2260d3e581e4e1899fac4a07d2fe71bb8c;91 ZIP SHA25646a31a2e34ccb3e52ea07440dce6ef56e5042706dbb93382e97e2bd1075bfa7e. İlk38713073692 çalışması gruplu ürünün90'dan beri tam satırda olan metinli aksiyonunu yanlış biçimde kompakt düğme saydı; test kompakt/simple-variable ve metinli/grouped-external yerleşimlerini ayrı doğrulayacak şekilde düzeltildi, aynı91 tema paketi yeniden başarılı sınandı..
Kalan: kullanıcının yeni fiziksel cihaz görsel kabulü, gerçek ödeme sağlayıcısı/üçüncü taraf medya ve kullanıcı istemeden yeniden giriş istenmeyecek eski JPEG backfill.

# Codela — çalışma ve devamlılık kuralları

Bu dosya depo genelinde çalışan asistanlar içindir. Kullanıcının güncel talimatları önceliklidir.


## Son devam noktası —15 Ekim2026 /Storefront0.1.88

Tema0.1.88 canlı: [kaynakd64106c4](https://github.com/muhammetdkaya/codela-storefront/commit/d64106c4d12e58e57d459eb802d5238c7a5a568b), [CI+gerçek FTP38678440344](https://github.com/muhammetdkaya/codela-storefront/actions/runs/38678440344) başarılı; deploy03:54:21.1422094Z. Ortak native kart1:1 tek görsel, küçük başlık, native fiyat+mevcut secondary Button; stoksuzda badge ve aksiyon yok. Header87 eşitliği korunur; yeni kart JS/paint/controller yok.

88 workflow paket/hash/source pin'i ve native 5 bağlam kart kontrolü güncellendi; [88 matrisi38678750705](https://github.com/muhammetdkaya/codela/actions/runs/38678750705) başarılı: iki WP/Woo ailesinde Chromium/WebKit13'er check (4/4 ortam,52 kayıt).5 bağlamda native footer/secondary44px/stockless/1:1 ortak kart doğrulandı. Beş canlı gate başarılı, gerçek Türkçe screenshot incelendi. [Kabul](docs/storefront-integration-2026-10-15-catalog.md). Sıradaki iş kullanıcının görsel onayı ve fiziksel cihaz kabulü; yeniden yayın/test başlatma. Codela1.1.1 runtime/WordPress.org/dondurulmuş0.1.1 tema değişmedi. Fiziksel iPhone ve eski JPEG canlı backfill açık; kullanıcı istemeden admin girişi isteme.

## Güncel doğrulama — 14 Ekim2026 / Storefront0.1.84

Bağımsız tema0.1.84 canlı, Codela eklentisi1.1.1. Eklenti runtime/WordPress.org yayını değiştirilmedi. Yalnız gerçek entegrasyon workflow/test/docs eklendi. İki WP/Woo ailesinde Chromium ve WebKit'in 11'er gerçek akışı başarılı (4/4 ortam). [Kabul kaydı](docs/storefront-integration-2026-10-14.md) ve [güncel tema devam noktası](https://github.com/muhammetdkaya/codela-storefront/blob/main/AGENTS.md) esas alınır.

Canlı eski JPEG backfill **yapılmadı**. WordPress yönetici giriş ekranı görüldü; güvenli giriş isteği kullanıcı tarafından iptal edildi, yönetici oturumu doğrulanmadı. Tekrar giriş isteme; kullanıcı devam etmek isterse metadata/dosya yedeği ve küçük örnekten sonra native Medya → Image Optimization batch'ini doğrula. İzole CI encoder başarısı canlı host desteğini kanıtlamaz. Fiziksel iPhone Safari GPU/toolbar/safe-area kabulü ayrıca açık; CI WebKit fiziksel cihaz değildir.

Aşağıdaki sürüm/deploy notları tarihli kayıtlardır, güncel bağımsız tema işleri diye yeniden uygulanmaz. Dondurulmuş0.1.1 tema paketi değiştirilmez.

## Her yeni tema çalışmasına başlarken

1. Bu dosyayı ve `docs/storefront-theme.md` dosyasını oku.
2. Güncel dalı, son commitleri ve ilgili kodu incele. Belgelerdeki tarihli durumun hâlâ geçerli olduğunu doğrula; tamamlanmış işleri yeniden yapma.
3. Kullanıcıdan burada kayıtlı tercihleri tekrar anlatmasını isteme. “Codela temasına devam” talebinde aşağıdaki sıradaki işlerden ve güncel durumdan devam et.
4. Her anlamlı çalışma sonunda `docs/storefront-theme.md` içindeki durum, testler, eksikler ve sonraki adımı güncelle. Kalıcı ürün kararları değişirse bu dosyayı da güncelle. Yapıldı, test edildi ve canlıya dağıtıldı durumlarını birbirine karıştırma.

## Her gerçek sürüm yükseltmesinde zorunlu kapanış

Bu kural tema ve eklentinin gerçek sürüm yükseltmeleri için geçerlidir; kullanıcının hatırlatmasını bekleme.

- Sürüm koduyla birlikte bu dosyanın **Son doğrulanmış devam noktası** bölümünü ve ilgili teknik durum belgesini güncelle. Tema için belge `docs/storefront-theme.md` dosyasıdır.
- Tarih, ilgili bileşen ve eski → yeni sürüm numarasını yaz. Tema ile eklenti sürümlerini ayrı belirt.
- **Biten işler:** bu sürümde gerçekten tamamlanan değişiklikleri somut olarak yaz; bitenleri sıradaki iş listesinden çıkar.
- **Doğrulama:** yapılan testleri ve sonuçlarını, yapılmayan kontrollerden ayır.
- **Yayın durumu:** kodun commit/tag bağlantısını ve varsa dağıtım/yayın sonucunun kanıtını kaydet. Kodun hazırlanması, paketin yüklenmesi, temanın etkinleşmesi ve WordPress.org yayını farklı durumlardır.
- **Kalanlar:** bilinen eksikleri, hataları ve engelleri açıkça yaz.
- **Sıradaki iş:** Yeni codela-storefront deposuna CODELA_FTP_PASSWORD secret'ı eklendikten sonra bağımsız tema dağıtımını doğrula. Header/Footer alt menüleri ve sayfa tasarımları sonraki geliştirme adımlarıdır.
- Sürüm commit'inde yalnız o anda doğrulanmış bilgileri yaz. Commit SHA veya dağıtım sonucu sonradan belli olursa belgeleri takip eden bir dokümantasyon commit'iyle tamamla; bekleyen ya da başarısız yayını başarılı gösterme.
- Bu iki durum kaydı güncellenmeden sürüm çalışmasını tamamlandı diye kapatma. Çalışma yarıda kalırsa mevcut aşamayı ve devam adımını kaydet.
- Ayrıntılı sürüm geçmişini teknik belgede koru; AGENTS.md içindeki devam noktası en güncel durumu kısa ve tutarlı biçimde göstermeli.
- Yalnız dokümantasyon değişikliği için ürün sürümünü artırma veya yeni ürün yayını başlatma. Bu kayıtlar yeni bir yayın yetkisi vermez.

## Tema için kalıcı ürün kararları

- Öncelik sırası: **hız → sağlam altyapı → kullanım kolaylığı → görsel tasarım**. Renkler ve görünüm değişebilir; altyapı bu önceliklere göre kurulmalı.
- Mobil uygulama hissi; hızlı tepki, tutarlı gezinme ve düzgün geçişler demektir. Bu his için gereksiz kod, ağır bağımlılık veya SPA/headless mimarisi ekleme.
- Modern WordPress blok tema, theme.json ve Interactivity API kullanılır. Sepet işlemlerinde WooCommerce Store API esas alınır; para, stok ve miktar hesabının kaynağı sunucudur.
- **Tema Codela eklentisine bağımlıdır; eklenti temadan bağımsız çalışır.**
- Tema ayarları mevcut Codela ayar sayfasında yönetilir. Ortak görünüm ayarları yeniden oluşturulmaz.
- Tema ayarlarının altında Header (Üst alan), Footer (Alt alan) ve geliştirilen diğer bölümler için ayrı alt menüler bulunmalı; tüm ayarları tek uzun forma yığma. Bir tema bölümü geliştirilirken gerekli ayarları aynı çalışmada ilgili alt menüye ekle; temanın tamamlanmasını bekleme.
- Küçük değişikliklerde de mevcut codela.dev otomatik dağıtımı açık kalır. Bağlantılı değişiklikleri topluca yap, yalnız ilgili dosyaları incele ve dağıtım sonuçlarını gereksiz tekrarlarla sorgulama. WordPress.org yayını ayrı yetki gerektirir.
- Tasarım sade ve ürün odaklıdır. Kullanıcının aradığı özgünlük, karmaşık veya bilim kurgu dekorları eklemek anlamına gelmez. Sayfaları kullanım amacı ve örneklerle değerlendirerek tek tek geliştir.
- Header: logo solda; arama, sepet ve menü sağda.
- Menü, arama ve sepet aynı görsel/etkileşim dilinde **tam ekran** açılır. Onaylanan yön Apple örneğindeki tam ekran menüdür; sayfayı yana iten menü önceki alternatifti.
- Açılışta panel aşağı iner, kapanışta yukarı çıkar; ikon hareketi panelle eşzamanlıdır. Hareket azaltma tercihi, klavye, odak ve kaydırma konumu korunur.
- Arama hızlı ve doğru olmalı; gecikmiş eski sonuç yeni sorguyu ezmemeli. Mevcut sürümün yazım hatası toleransı olmayan aramasını gelişmiş arama gibi tanıtma.
- Tutarlı ikon dili: Lucide temelli 24×24 çizim alanı, 2 birim çizgi, yuvarlatılmış uç/köşe ve tek renk. Temada yalnız kullanılan yerel SVG dosyaları yüklenir; tüm paketi, ikon fontunu, CDN veya ikon JavaScript çalışma zamanını ekleme. Eklentinin mevcut SVG maskeleri korunur; yeni/değişen ikonlar bu standarda kademeli geçirilir. Yönetim ikon CSS dosyasını mağazaya yükleme.
- Ana sayfa, hakkımızda ve iletişim içerikleri kullanıcı tarafından rahatça düzenlenebilmelidir. İçerik düzenleme deneyimi henüz kesinleşmedi; mevcut WordPress metin/blok alanının tek başına kullanıcı ihtiyacını çözdüğünü varsayma. Elementor veya başka ağır bir sayfa oluşturucuyu kendiliğinden ekleme.
- Ürün, mağaza, sepet ve ödeme sayfalarının standart tasarımını tema yönetir; bunlar için kullanıcıya sayfa oluşturucu düzenleme zorunluluğu getirme.

## Depo ve yayın sınırları

- Mağaza temasının güncel kaynağı ayrı `muhammetdkaya/codela-storefront` deposundaki `theme/codela-storefront/` dizinidir. Bu depodaki `codela-commerce-toolkit/theme-package/codela-storefront/` yalnız dondurulmuş 0.1.1 ilk kurulum yedeğidir; yeni tema değişikliklerini oraya yazma.
- Tema köprüsü: `codela-commerce-toolkit/includes/theme-support.php`.
- Ayrı `muhammetdkaya/codela-site` deposu tanıtım sitesidir; mağaza temasıyla karıştırma.
- Tema yükleme, güncelleme, indirme ve etkinleştirme Codela panelindedir. Yükleme otomatik etkinleştirme değildir.
- WordPress.org yayını ayrı bir işlemdir; tema geliştirme veya codela.dev dağıtımı için verilmiş yetki .org yayını anlamına gelmez.
- Yeni kullanıcı talimatı ve mevcut yetki kapsamına göre ilerle; burada kayıtlı tercihleri tekrar onaylatma.

## Son doğrulanmış devam noktası — 10 Ekim 2026

- Codela Storefront 0.1.0, ortak ayarlar, tema kurucusu, tam ekran paneller, ürün araması ve Store API sepeti uygulandı.
- Uygulama commit'i: `fade057e5b9f8bf2ebf1be0669cf2378df6e0544`.
- codela.dev dağıtımı: GitHub Actions `38007128401`; validate ve deploy başarılı.
- Tema bu çalışma sırasında canlıda otomatik etkinleştirilmedi. Sonraki çalışmada mevcut etkinlik durumunu doğrula; kullanıcının daha sonra etkinleştirmiş olabileceğini hesaba kat.
- İzole WordPress/WooCommerce kurulum, güncelleme, yetki, arama görünürlüğü ve sepet testleri yapıldı. Tüm Codela modüllerinin regresyonu, gerçek cihaz animasyonları veya canlı ödeme sağlayıcısı testi tamamlandı deneme.
- 10 Ekim: Tema **0.1.0 → 0.1.1**, eklenti **1.1.1 (değişmedi)**. Admin barlı panel açılışında sayfanın gerçek üst konumu korunur; panel görünür toolbarın altına hizalanır. Kapatma, arama alanı ve sepet kontrolleri ortak köşe ayarını kullanır.
- Doğrulama: JavaScript sözdizimi ve altı admin bar/kaydırma senaryosunda kilitleme, stilleri geri yükleme ve kaydırma korunması geçti. Yerel tarayıcı indirilemedi; gerçek tarayıcı/Safari görsel doğrulaması yapılmadı.
- Önceki ikon/dağıtım düzeltmesi `df06f862` için Actions `38038229863` validate ve deploy başarılı. 0.1.1 kaynak commit'i `11e4f3b20799c972f3ab3a9ab1969a94eb563f21`; Actions `38049696933` validate başarılı, deploy çalışıyor. Kurulu temanın güncellenmesi henüz doğrulanmadı; paketin eklentiye taşınması kurulu temayı kendiliğinden güncellemez.
- **Sıradaki iş:** 0.1.1 paketinin dağıtım sonucunu doğrula, Codela > Ayarlar > Tema üzerinden kurulu temayı güncelle; admin bar açık/kapalı ve mobil kaydırılmış konumda üç paneli kontrol et. Ardından Header/Footer alt menülerini ve sayfa tasarımlarını geliştir.
- Gerçek cihaz hız ölçümleri ve içerik sayfalarının kolay düzenlenmesi hâlâ değerlendirilmesi gereken işlerdir.

- 10 Ekim taşıma: tema kaynağı [codela-storefront@3c6fabf3684aca41997c1df1ddaf63baec10941a](https://github.com/muhammetdkaya/codela-storefront/commit/3c6fabf3684aca41997c1df1ddaf63baec10941a) deposuna taşındı. Tema sürümü 0.1.1 ve eklenti 1.1.1 korunur. Tema CI'sında PHP/JS ve altı test geçti; Actions 38051320461 dağıtımı yeni depo secret'ı eksik olduğu için bağlantı kurmadan durdu. Eklenti yükleyicisi sabit vendor manifest/ZIP ve SHA-256 kontrolü kullanır; remote metadata yoksa dondurulmuş paket çalışır. Bu köprü için CI doğrulaması bekliyor.


## Güncel devam noktası — Storefront 0.1.2 / Codela eklenti 1.1.1 — 10 Ekim 2026

- Storefront 0.1.2 bağımsız tema kaynağı `muhammetdkaya/codela-storefront@f8e6200`; Actions 38078468464 validate ve deploy **başarılı**. Paket/manifest codela.dev sunucusuna yüklendi. Bu kayıt temanın WordPress içinde etkin olduğunu kanıtlamaz.
- Eklenti temasal yönetim motoru `c5a383d`: kurulu temanın yerel `config/settings.json` bildiriminden Header, Homepage ve Footer alt menüleri üretilir; önceden kaydedilmiş `codela_theme_settings` anahtarları korunur; yalnız tanımlı bölüm kaydedilir.
- Eklenti kaynak değişikliği Actions 38078271353 ile **başarıyla dağıtıldı** (983 dosya doğrulandı). Eklenti sürümü hâlâ 1.1.1; WordPress.org yayınlanmadı.
- Yeni kayıt/şema/sanitizasyon regresyonları `tools/test-theme-support.php` içine eklendi; doğrulama-only Actions 38078903175 **başarılı**. Tema ana sekmesinde de alt menü grubunun açık kalması için küçük UI düzeltmesi yapıldı; düzeltmenin kendine ait dağıtım sonucu ayrıca doğrulanmalı.
- Sıradaki iş: son UI düzeltmesinin Actions sonucunu kontrol etmek; WordPress yönetiminde kurulu sürüm/etkinlik, Header/Homepage/Footer alt menüleri ve kaydetme davranışını gerçek tarayıcıda doğrulamak; ardından admin bar açık/kapalı mobil, sepet, arama, menü panelleri ve Footer görünümünü test etmek.


## Güncel çalışma — 11 Ekim 2026 / Storefront 0.1.17 ayar köprüsü

- Storefront'un kendi `config/settings.json` şemasındaki `checkbox` alan türü desteklenir. Alan kimliği/etiketi/varsayılanı temadan gelir; eklentiye tema seçeneği hard-code edilmez. Boolean varsayılanı UI'da korunur; açık/kapalı kayıtları true/false olur, bozuk değerler atomik olarak reddedilir. Sadece seçilen bölüm kaydedilir; diğer tema ayarları korunur.
- Admin formunda checkbox ve açık bir hidden=0 alanı vardır. Tema alanı etiket/açıklamaları temanın çeviri domain'i üzerinden gösterilir. Yetki, nonce ve POST sınırları değişmez.
- Tema 0.1.17 bununla Header alt menüsünde “Mobil alt menü” aç/kapa alanı sunar; asıl header/alt menü kaynakları bağımsız codela-storefront deposundadır. Dondurulmuş eklenti tema paketi, Hesabım ve diğer modüller değiştirilmez.
- Eklenti sürümü 1.1.1 kalır; WordPress.org yayını yapılmaz. PHP lint ve `tools/test-theme-support.php` geçti: default/on/off, gerçek admin form checked çıktısı, hatalı değerler, CSRF/yetki ve bölüm izolasyonu. Köprü `07418c938e2d099e330e6c03d332a826e3c3b67f`, [Actions 38130707958](https://github.com/muhammetdkaya/codela/actions/runs/38130707958) validate + deploy başarılı: 983 dosya checksum ile doğrulandı, bootstrap geçişi ve public sağlık kontrolleri geçti. Free edition [38130707988](https://github.com/muhammetdkaya/codela/actions/runs/38130707988) başarılı.
- Storefront 0.1.17 kaynak `5679b4a6ef9f24b1eb7fa0ac7d3fb9555c76dca8`, [Actions 38130928343](https://github.com/muhammetdkaya/codela-storefront/actions/runs/38130928343) validate + FTPS deploy başarılı. Mevcut footer ve plugin-owned oturum içi Hesabım izolasyonu korunur. Sıradaki iş: canlı ayar ekranı ve gerçek iPhone Safari kabulü. FTPS dağıtımı tek başına oturum açılmış UI testini doğrulamaz; canlı ayar değiştirilmedi.



