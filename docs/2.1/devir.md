# Codela 2.1 devir notu

## 29 Aralık 2026 · Güncel durum

- [Denetim](denetim.md) dokuz başlıkta yapıldı. Hangi kontrollerin yerel kaldığı ve hangi işlemlerin denenmediği ayrı yazıldı. Eski eklentiden güncelleme provası tamamlandı.
- P1-74, 75, 77–80 ve 84 düzeltmeleri ile P1-7, 8, 81–83 ve 85 işleri ana dala girdi. [Dağıtım kayıtları](../history/durum-kaydi.md) doğrulandı. Müşterilere sürüm gönderilmedi. Yayınlanan sürümler değişmedi.
- Bildirim telefonu, satıcı bilgileri ve mağaza iletişiminde ortak kaynaklar kullanılıyor. Panel ile yönetimdeki ayar değişiklikleri aynı geçmişe yazılıyor. Mesaj şablonları panelde. Yeni Geliver gönderilerinde doğrulanmış teklif varsa o bedel kullanılıyor. Bağlı Trendyol ve N11 hesaplarından ürünler önce taslağa alınabiliyor.
- P1-85 ile mevcut kampanyanın içinde yalnız bir uygun ürün eksikken hatırlatma gösterilir. Hatırlatma tutarı değiştirmez.
- Pazaryeri kesintilerini kesinleştirmek için finans erişimi ve Instagram bağlantısının hangi uygulamadan kurulacağı kararı bekleniyor. Ek erişim açılmadı. Pazaryeri gideri hâlâ tahmini. N11'de stok kodları ayrı işleniyor.
- **Sırada: Ayarlar ve sol menü.** Muhammet'in onayladığı düzen [ayarlar-ve-menu.md](ayarlar-ve-menu.md) dosyasında, işler P1-86'dan P1-93'e sırayla.
- Firma hesaplarıyla doğrulama, cihazda erişilebilirlik ve kullanıcı kararları açık. Müşteri yayını, gerçek para, hosting ve alan adı işleri için önceki sınırlar geçerli.

## 28 Aralık 2026 · Devir anındaki durum

- **Yapıldı ve codela.dev'de:** mağaza sahibinin paneli (`/panel/`), Codela Merkez (`/merkez/`, kendi eklentisi), 14 günlük deneme mağazaları (`/deneme/<mağaza>/`), temanın buna uyan parçaları.
- **Müşteride yok:** son müşteri sürümü eklenti 1.2.67 ve tema 0.1.467 (4-5 Aralık 2026). main'de sürüm numarası hâlâ 1.2.67'dir; ilk müşteri sürümünde yükseltilir. Panel müşteri mağazasında kapalı gelir.
- **Devir tarihinde bağımsız inceleme yapılmamıştı.** İki günde yaklaşık 60 PR birleşti; hepsini yazan ajan kendisi denetledi. Aşağıdaki denetim bunun içindir.
- **Gerçek hesapla denenmedi:** iyzico, PayTR, Shopier, Trendyol, N11, Geliver, KolayBi, Bizim Hesap, Paraşüt, Netgsm, Google, Meta, TikTok. Testler `tools/fake-*.php` taklitleriyle geçer. Bağlantılar firmaların belgelerine göre yazıldı.

## Çalışma düzeni

1. **Bir iş, bir dal, bir PR.** Görev kimliği ver (`P1-74`…), `gorevler.md` içine "İş" ve "Kabul" satırlarını yaz.
2. **Önce prototipe bak.** Onaylı tasarım prototiptir. Muhammet'in verdiği `Codela-prototip.html` tarayıcıda açılır; sayfa adları ve yazılar oradan alınır. Prototipte olmayan bir şey eklemeden önce gerçekten gerekli mi diye sor.
3. **Önce var olanı oku.** Panelin çoğu işi WooCommerce'in ya da bir modülün üstünde durur. İkinci bir kayıt, ikinci bir hesap yazma.
4. **Yaz, sonra gerçekten dene.** `php -l` ve test geçmesi yetmez: yerel mağazada sayfayı aç, düğmeye bas, WooCommerce'te sonucu oku, ekran görüntüsüne bak (telefon 393, küçük telefon 320, bilgisayar 1280; açık ve koyu).
5. **Kabul testini yaz.** Yeni her uç için `tools/test-store-app-<konu>-wordpress.php`; `store-setup.yml` içine satırı eklenir. Test, düzelttiği hatada kırmızı olmalıdır: eski kodla bir kez çalıştırıp gör.
6. **Para, yetki ve kişisel veri kodunu iki kez oku.** İkincisinde yalnız açık ara: aynı istek iki kez gelirse, tutar uymazsa, yetkisiz kişi çağırırsa, firma cevap vermezse.
7. **Belge:** `gorevler.md` durumu, `magaza-uygulamasi.md` kararı ve dosya satırı, `docs/history/durum-kaydi.md` üstüne kısa kayıt.
8. **Göndermeden önce:** `python3 tests/codela-release-chain.py`, `tests/codela-ci-feedback.py`, `tests/deferred-qa.py`, `tools/check-free-edition.py`, `tools/test-deploy-codela-dev.py`; commit'ten sonra `tools/production-secret-scan.py`.
9. **PR, yeşil CI, birleştir, dağıtımı doğrula.** main'e giren iş 4-10 dakikada codela.dev'e gider. Sonra `https://codela.dev/hesabim/` bir kez açılır: deneme mağazalarının dosyaları o zaman yenilenir. Ardından beklemeden sıradaki işe geçilir.

Muhammet telefondan, kısa ve Türkçe yazar. Ona kısa, sade cevap ver: ne bitti, ne denenmedi, ondan ne gerekiyor. Dosya adı, dal, commit sayma. Kalabalık ekran, tekrar eden bilgi ve teknik söz istemez. "Devam" dediğinde sorma, sıradakine geç.

## Yerel mağaza

`codela-storefront` deposunu bu deponun yanına klonla, sonra:

```
tools/yerel/kur.sh                 # WordPress, WooCommerce, eklenti, tema; yarım dakika
tools/yerel/testler.sh             # bütün panel ve Merkez testleri; üç dakika
tools/yerel/testler.sh history     # yalnız biri
python3 tools/yerel/foto.py e.png light 393 magaza go:/panel/ shot "click:text=Ayarlar" shot
SITE=/tmp/codela-yerel/site SITE_URL=http://127.0.0.1:8899 ADMIN=yonetici WP=/tmp/codela-yerel/wp python3 tools/test-merkez-trials.py
```

Eklenti ve tema bağla gelir, dosyayı kaydedince değişiklik görünür. CI'da modüller kapalıdır: yeni testi bir de `wp option update codela_active_modules '[]' --format=json` ile çalıştır. CI ayrıca WordPress 6.5.5 ve WooCommerce 9.0.2 ile dener.

## Bilinmesi gerekenler

- **Panelin bütün kapıları `StoreAppApi::route`'tan geçer.** Yetki `StoreAppTeam::may` içindedir; yardımcının açabildiği kapılar listede yazılıdır, listede olmayan kapalıdır. Yeni bir POST yolu `StoreAppHistory::LINES` ya da `QUIET` listesine yazılmazsa geçmiş testi düşer.
- **Sunucu kısa kod döner, cümle JavaScript'tedir.** Yeni bir hata kodu `store-app/assets/api.js` içindeki `words` listesine de yazılır.
- **Yeni JS dosyası** `includes/store-app.php` içindeki `modules()` listesine eklenir. `machine.js` şu eylem adlarını kendine ayırır: `open`, `menu`, `filter`, `more`, `back`, `again`, `flip`, `copy`, `tools`, `untools`.
- **Dış firmaya bağlanan iş kendi modülündedir** (`modules/<grup>/<modül>/`), panelin çekirdeğine yazılmaz. Modülün paneldeki sayfası `panel/` klasöründedir.
- **Siparişi değiştiren iş `StoreAppApi::alone` kilidinin içinde yapılır** ve ekranın gördüğü durumu (`from`) karşılaştırır.
- **Deneme mağazasında** gerçek ödeme, kargo, pazaryeri ve müşteriye e-posta kapalıdır (`codela-merkez/trial/rules.php`). Yeni bir gönderim eklenince orada da kapanmalıdır.
- **Tema stilleri** kaynakta düzenlenir, `python3 scripts/build-assets.py` ile paketlenir (`--check` denetler). Temanın ödeme sayfasındaki adımlar ile eklentinin `modules/checkout` kodu birlikte çalışır; birini değiştiren ötekini dener.
- **Merkez** codela.dev'de `companions/codela-merkez/` altında gider; `plugins/codela-merkez/` yalnız tek satırlık bağdır.

## İlk denetim planı

Amaç yeniden yazmak değil, yanlışı bulmak. Sırayla git; her başlık için kodu oku, yerel mağazada dene, sonucu yaz. Bulunan hata yeni bir görevle ve önce kırmızı olan bir testle düzeltilir. Hata yoksa "bakıldı, sorun yok" yazmak yeterlidir; bakılmayan yer "bakılmadı" yazılır.

1. **Para** — `modules/checkout/card-payment/`, `includes/store-app-refund.php`, `store-app-edit.php`, `store-app-new.php`, `modules/growth/basket-rules/`, `modules/finance/e-invoice/`.
   Aynı bildirim iki kez, eksik ya da fazla tutar, başka para birimi, sayfayı kapatan müşteri, kısmi iade üstüne iade, kupon ve kural birlikte, KDV'li fiyat, kuruş yuvarlaması. Fatura kesilemezse ikinci kez kesiliyor mu?
2. **Yetki ve kişisel veri** — `includes/store-app-team.php`, `store-app-history.php`, `store-app-people.php`, `codela-merkez/class-trials.php`, `trial/door.php`, `trial/rules.php`, `trial/visitor.php`, `class-links.php`.
   Yardımcı kendi görevi dışında bir şey görüyor mu? Bir deneme mağazasının sahibi ötekine ya da codela.dev'e geçebiliyor mu? Geçiş linki ikinci kez çalışıyor mu? Yüklenen dosya çalıştırılabilir mi? KVKK dışa aktarma ve silme yeni tabloları (`codela_waiting`, `codela_visit_steps`, `codela_panel_log`) kapsıyor mu?
3. **1.2.67'den güncelleme** — hiç denenmedi. Modülleri açık bir 1.2.67 mağazasına main'deki eklentiyi kur: açık modüller açık kalıyor mu, ayarlar yerinde mi, ödeme ve sepet çalışıyor mu, eski tema (0.1.467'nin yayınlanan hali) yeni eklentiyle, yeni tema eski eklentiyle ne yapıyor? `main` ile `v1.2.67` arasında 47 bin satır fark var.
4. **Stok** — `modules/marketplaces/`, `modules/growth/back-in-stock/`, parçalı kargo, sipariş düzenleme, iptal. Bir satış stoğu bir kez mi düşürüyor, iptal bir kez mi geri veriyor?
5. **Ödeme sayfası** — bireysel ve şirket, başka adrese gönder, mağazadan teslim, hizmet, dosya, bedenli ürün, kupon. P1-68 burada bulundu: teslimat ilçesi siparişte boş kalıyordu. Benzeri var mı?
6. **Brain'in gece işi** — `includes/store-app-jobs.php`. Sormadan açık gelir ve ürün fotoğraflarının açıklamasını, boylarını değiştirir. Geri alma tam mı, büyük mağazada sunucuyu yoruyor mu?
7. **Büyük mağaza** — 5.000 ürün ve 20.000 siparişle ana sayfa, raporlar, huni, Brain araması. Ölçülmedi.
8. **Erişilebilirlik** — klavye, ekran okuyucu, büyük yazı. Sistemli bakılmadı.
9. **Prototip karşılaştırması** — Muhammet'in verdiği `Codela-prototip-karsilastirma.md` dosyasındaki "var" satırlarını panelde bul. Bulunmayanı düzelt ya da "yok" yaz.

Denetim bitince Muhammet'e tek kısa liste ver: bulunan ve düzeltilen hatalar, bakılamayanlar, müşteri sürümü için hazır mı.

## 28 Aralık tarihli iş sırası

1. Denetim ve bulunanların düzeltilmesi.
2. 1.2.67'den güncelleme provası (yukarıda 3).
3. **P1-7** Mükerrer ayarlar tek kaynağa. **P1-8** ayar kaydının eksik yanı: P1-71 panelde yapılanı yazar, wp-admin'de yapılan değişikliği ve ayarın eski ile yeni değerini yazmaz.
4. Küçük eksikler: kârlılıkta pazaryeri ve Geliver'in gerçek kesintisi; panelde müşteri mesaj şablonları; Instagram ve pazaryerinden ürün getirme; sepette "1 ürün daha ekle" hatırlatması.
5. Müşteri sürümü — yalnız Muhammet "gönder" derse. P1-68 düzeltmesi müşterilerde yoktur, bu yüzden uzun bekletilmemeli.
6. Gerçek hosting ve alan adı alma. Muhammet bunu en sona bıraktı; o söylemeden başlanmaz.

**Bilerek yapılmadı** (Muhammet sadelik istedi): Çarşı, hediye çeki, toplu duyuru, çıkış teklifi, dil ve para birimi, güven karnesi, talep önerileri, müşteri grupları, puan, abonelik, paket ürün, çoklu depo. İstemeden eklenmez.

## Muhammet'te bekleyenler

- Firma hesapları: anahtarları hesap sahibi panele kendisi girer. Ajan istemez, yazmaz, depoya koymaz.
- Üyelik sözleşmesi ve aydınlatma metni (Merkez › Ayarlar › Deneme mağazaları › Üyelik metinleri). P1-60 "hukukçu yazacak" der, P2-1'deki 18 Aralık kararı avukatsız ilerlemeyi seçer; hangisinin geçerli olduğunu Muhammet söyler. Hizmet ve dosya satışındaki cayma hakkı cümlesi de buna bağlıdır.
- Hepsiburada başvurusu (P1-46).
- Eski açık PR'lar kapatılsın mı: codela 14, 27, 56, 86; codela-storefront 81, 84, 125, 304. Ajan kendiliğinden kapatmaz.

## Sınırlar

`.releases/` dosyalarına, `/codela-publish` yorumuna, kararlı tema beslemesine ve WordPress.org'a yalnız Muhammet açıkça "gönder" deyince dokunulur. Toplu silme, gerçek para, gerçek müşteri verisi ve ticari ya da hukuki karar da onundur. Codela üzerinden para geçmez. İki depo herkese açıktır: şifre, anahtar, müşteri bilgisi, fiyat ve ticari plan yazılmaz.
