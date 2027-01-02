# Codela durum kaydı

Tarihli sürüm, doğrulama ve yayın kayıtları burada tutulur; en yeni kayıt en üstte. Kalıcı kurallar [AGENTS.md](../../AGENTS.md) dosyasındadır.

## 2 Ocak 2027 — P1-107 ve P1-108 Açılış sitenin sayfası, gerçek ön izleme

- Eklenti 1.2.67 değişmedi; Codela Nokta 0.3.4 → 0.3.5. Müşteri yayını yok.
- Açılış artık temanın sayfasında durur: başlık, menü, giriş ve geçişler sitenin hazır parçalarıdır. Renkler başlığın antrasitidir. Nokta ve codela.dev'in paneli, başka görünüm seçilmediyse koyu açılır.
- Tasarımlar tek kelimeyle listelenir; büyüyünce yalnız kapak, “Ön izle” ve “Bu tasarımı seç” vardır. “Ön izle” her mağaza tasarımını gerçek mağaza olarak açar. Kurumsala gerçek “Ajans” tasarımı eklendi; öteki dört örneğin ön izlemesi yoktur.
- Üyeler mağaza açamazken seçen kişi İletişim'e gitmez: girer, adını yazar, isteği tasarımın adıyla ekibe gelir.
- Panelde çıkış sol menünün altında ve Ayarlar'ın sonundadır; Ayarlar'ın sağ üstündeki “Profil” yazısı simge oldu.
- Yerel WordPress 7.1.3, WooCommerce 11.2.1 üzerinde `test-merkez-front.py` (156), `test-merkez-trials.py` (740), `test-merkez-wordpress.php`, `test-merkez-link-wordpress.php` ve panelin dört testi geçti. Yol Chrome motoruyla 375, 393 ve 1280 pikselde yüründü. Ön izlemede gezmeden önce ve sonra hazır mağazanın tablolarının özeti aynı kaldı. Yavaşlatılmış bağlantıda sayfa geçişi kare kare bakıldı, açık renkli kare yok. Safari motoru yalnız bulutta çalışır. Gerçek telefon, Google ve yüz tanıma ile giriş denenmedi.

## 2 Ocak 2027 — P1-105 Açılış yolu gerçek tarayıcıda

- Eklenti 1.2.67 ve tema 0.1.467 değişmedi; Codela Nokta 0.3.4. Müşteri yayını yok.
- `tools/test-merkez-yol.cjs` açılıştan mağazanın paneline, çıkışa ve yeniden girişe kadar yolu bulut testinde yürür: Chrome motoru iki WordPress sürümünde, Safari motoru en yenisinde.
- Testin bulduğu hata düzeldi: çıkarken geciken bir istek sayfayı yeniliyor, kişi giriş ekranı yerine Hesabım'a düşüyordu.
- Yerelde Chrome motoruyla 375, 393 ve 1280 pikselde geçti. Safari motoru yalnız bulutta çalışır; sonucu birleşmeden önce GitHub Actions'ta arandı ve geçti. Gerçek iPhone denenmedi.
- main: PR #322 (`02cd15a`), codela.dev'e dağıtıldı ([koşu](https://github.com/muhammetdkaya/codela/actions/runs/53292690513)).

## 2 Ocak 2027 — P1-106 Üst menü, çıkış ve iki panel

- Eklenti 1.2.67 ve tema 0.1.467 değişmedi; Codela Nokta 0.3.3 → 0.3.4. Müşteri yayını yok.
- Açılışın sağ üstünde telefon, giriş ve menü simgeleri var. Çıkan kişi giriş ekranına düşer. Nokta ile codela.dev panelinin sol menüsü aynı geçişle başlar.
- Yerel WordPress 7.1.3, WooCommerce 11.2.1 üzerinde `test-merkez-front.py` geçti. 320, 393 ve 1280 pikselde tıklanarak yürütüldü: menü aç kapat (düğme, geri tuşu, Esc), giriş, Nokta'dan panele ve geri, çıkış. Gerçek telefon, Safari ve Google ile giriş denenmedi.
- main: PR #324 (`855835f`), codela.dev'e dağıtıldı ([koşu](https://github.com/muhammetdkaya/codela/actions/runs/53289873142)). Ziyaretçi olarak üst simgeler, menü ve çıkış sonrası giriş ekranı canlıda görüldü. Ekip oturumuyla paneller arası geçiş canlıda denenmedi.

## 2 Ocak 2027 — P1-104 Ana sayfa giriş yapanı paneline götürür

- Eklenti 1.2.67 ve tema 0.1.467 değişmedi; Codela Nokta 0.3.2 → 0.3.3. Müşteri yayını yok.
- Ekip ve sitesi olan üye ana sayfayı açınca Nokta'ya geçer. Paneldeki “Sitemi gör” yöneticiye önizlemeyi açar.
- Yerel WordPress 7.1.3, WooCommerce 11.2.1 üzerinde `test-merkez-front.py` ve `test-store-app-presets-wordpress.php` geçti; yönetici girişiyle 393 pikselde tıklanarak denendi. Gerçek telefon denenmedi.
- main: PR #321 (`8d9a1f4`). Dağıtım sonucu GitHub Actions üzerinden izlenir.

## 2 Ocak 2027 — P1-103 Açılış bir şablon olur

- Eklenti 1.2.67 ve tema 0.1.467 değişmedi; Codela Nokta 0.3.1 → 0.3.2. Müşteri yayını yok.
- “Codela açılışı” panelde Ayarlar › Şablon'da ve WordPress'teki Şablonlar sayfasında seçilir. Seçilen şablonu herkes görür. Nokta › Ayarlar › Açılış sayfası kalktı.
- Üyeler mağaza açamıyorken ziyaretçinin düğmesi İletişim sayfasına gider.
- Yerel WordPress 7.1.3, WooCommerce 11.2.1 üzerinde bütün panel ve Nokta testleri geçti. Seçim 393 pikselde panelden (mağaza ve hizmet sitesi), 1280 pikselde WordPress'ten tıklanarak denendi. Ajans şablonuna dönüş yerelde tıklanmadı, çünkü ajans içeriği yalnız codela.dev'de kurulu; aynı kod e-ticaret şablonuyla denendi.
- main: PR #318 (`edf66c0`), codela.dev'e dağıtıldı ([koşu](https://github.com/muhammetdkaya/codela/actions/runs/53284641277)). Muhammet şablonu seçti; ziyaretçinin açılışı gördüğü canlıda doğrulandı.
- Kalan: yok. Sıradaki iş: açılış yolunun Safari motorunda denenmesi.

## 2 Ocak 2027 — P1-102 E-posta doğrulaması

- Eklenti 1.2.67 ve tema 0.1.467 değişmedi; Codela Nokta 0.3.0 → 0.3.1. Müşteri yayını yok.
- Üye ilk mağazasını açarken, teklif isterken ya da site eklerken e-postasına gelen kodu yazar. Kural sunucudadır.
- Yerel WordPress 7.1.3, WooCommerce 11.2.1 üzerinde `test-merkez-wordpress.php`, `test-merkez-link-wordpress.php`, `test-merkez-trials.py` ve `test-merkez-front.py` geçti. Kod adımı 320, 393 ve 1280 pikselde, benzetilen klavyeyle yürütüldü: yanlış kod, doğru kod, tabelaya dönme. İkinci okumada bulunan iki açık kapatıldı ve teste yazıldı: doğrulayan üyenin günlük sınırı sıfırlanıyordu, üyenin adı yabancıya giden e-postaya giriyordu. E-postanın gerçek bir posta kutusuna ulaştığı ve telefonun kodu kendiliğinden önerdiği denenmedi.
- main: PR #316 (`32eee7e`). codela.dev'e dağıtıldı ([koşu](https://github.com/muhammetdkaya/codela/actions/runs/53270863727)); doğrulama yollarının canlıda açıldığı görüldü. Canlıda kodla üyelik denenmedi, açılış hâlâ yalnız ekibe açık.
- Kalan: üyelik metinleri unvan, adres ve hosting bilgisini bekliyor. Sıradaki iş o gün kurumsal site şablonu yazılmıştı; Muhammet bunun şimdinin işi olmadığını söyledi.

## 2 Ocak 2027 — P1-101 codela.dev'in açılışı ve Codela Nokta adı

- Eklenti 1.2.67 ve tema 0.1.467 değişmedi; Codela Nokta 0.2.0 → 0.3.0. Müşteri yayını yok.
- Yeni açılış `codela-merkez/` içindedir: e-ticaret ya da kurumsal, tasarım, üyelik, tabela, panel. Sekiz mağaza tasarımı tür ve stil olarak açılan mağazaya geçer. Kurumsal örnek teklif isteğine yazılır. Ajans şablonu değişmedi.
- Codela Merkez'in görünen adı ve adresi Codela Nokta, `/nokta/` oldu; eski adresler yönlenir. Klasör, REST yolları ve kayıt adları aynıdır.
- Açılışı şimdilik yalnız ekip görür. Herkese açmak için üyelik sözleşmesi, aydınlatma metni ve "Üye olan herkes" seçimi gerekir.
- Yerel WordPress 7.1.3, WooCommerce 11.2.1 üzerinde `tools/test-merkez-front.py`, `tools/test-merkez-trials.py`, bütün panel testleri ve `test-gecis.py` geçti. Açılış 320, 393 ve 1280 pikselde baştan sona yürütüldü: yeni üye, var olan üye, yanlış şifre, geri tuşu, yenileme, mağaza açma ve teklif isteme. Dört kat yavaşlatılmış tarayıcıda 34 ms'yi geçen kare yok. Gerçek telefon, gerçek klavye, Safari ve Google ile giriş denenmedi.
- [PR #314](https://github.com/muhammetdkaya/codela/pull/314) birleşti, [codela.dev dağıtımı](https://github.com/muhammetdkaya/codela/actions/runs/53263459458) başarılı. Canlıda eski adresin `/nokta/`'ya yönlendiği ve ziyaretçinin ajans sayfasını gördüğü doğrulandı. Açılışın kendisi canlıda ekip oturumuyla denenmedi.
- Kalan: herkese açma kararı. Sıradaki iş: kurumsal site şablonu.

## 1 Ocak 2027 — P1-100 Ürün mü, hizmet mi

- Eklenti 1.2.67 ve tema 0.1.467 değişmedi. Müşteri yayını yok.
- Merkez'de ad yazılan ekranda üye ürün sattığını ya da hizmet verdiğini söyler. Hizmet veren teklif ister; tür site kaydında durur ve site hesaba eklenirken yöneticinin onayıyla panele geçer. codela.dev'in ana sayfası değişmedi.
- Merkez ve panel testleri yerel WordPress 7.1.3, WooCommerce 11.2.1 üzerinde çalıştı. `test-store-app-history-wordpress.php` yerelde düştü; kayıtlar günlük satırlara bölündüğü ve test tek satır beklediği için, günlerdir kullanılan yerel sitede sayı tutmadığı düşünülüyor. Bu işle değişen kod değildir, sonuç CI'ın temiz sitesinden izlenir.
- Ekranlara 320, 393 ve 1280 pikselde bakıldı; istek gönderme, geri alma, seçim değiştirme ve ekibin kaydı düzenlemesi tıklanarak denendi. Gerçek telefon denenmedi.
- Kalan: hizmet veren müşteri için teklif formlu şablon ve deneme yok. Sıradaki iş: codela.dev'in açılışı, Muhammet'in kararını bekliyor.

## 31 Aralık 2026 — P1-99 Kurumsal sitenin paneli

- Eklenti 1.2.67 ve tema 0.1.467 değişmedi. Müşteri yayını yok.
- Hizmet veren site aynı paneli Talepler, Sayfalar ve sade Ayarlar ile kullanır. Tür yalnız Teknik ayarlar'dan seçilir; var olan mağazalar değişmez.
- `tools/test-store-app-requests-wordpress.php` ve bütün panel testleri yerel WordPress 7.1.3, WooCommerce 11.2.1 üzerinde geçti. Ekranlara 320 (koyu), 393 (açık ve koyu) ve 1280 (açık) pikselde bakıldı; tür değiştirme ve talep durumu tıklanarak denendi. Gerçek telefon ve gerçek bildirim denenmedi. Dağıtım sonucu GitHub Actions üzerinden izlenir.
- Kalan: kurumsal müşteri sitesi için teklif formu olan bir şablon yok. Sıradaki iş: codela.dev'in açılışı.

## 30 Aralık 2026 — P1-98 Telefonda kendiliğinden çıkış

- Değişiklik temadadır: [codela-storefront#386](https://github.com/muhammetdkaya/codela-storefront/pull/386). Eklenti 1.2.67 ve tema 0.1.467 değişmedi. Müşteri yayını yok.
- Yönetici girişi cihaz doğrulamasıyla 14 gün saklanır, "Beni hatırla" işaretli gelir. [Dağıtım](https://github.com/muhammetdkaya/codela-storefront/actions/runs/52832347865) başarılı. Gerçek iPhone'da denenmedi; ayrıntı tema deposunun durum kaydındadır.

## 30 Aralık 2026 — P1-97 Akıcı geçişler

- Eklenti 1.2.67 ve tema 0.1.467 değişmedi. Müşteri yayını yok.
- Menü ve iç sayfa kayarken ekranın yeniden çizilmesi, menüden seçimde iki hareketin üst üste binmesi ve geri dönüşün hızlanarak bitmesi giderildi. Menü parmakla açılıp kapanır.
- `tools/yerel/test-gecis.py` eski kodda düştü, yeni kodda panel ve Merkez'de 320 (koyu) ve 393 (açık) pikselde geçti. 1280 pikselde koyu görünüme bakıldı. Gerçek iPhone ve Android'de, Safari'de denenmedi.
- `test-v71.py` yerel mağazada mesaj şablonu adımında durdu; eski kodda da aynı yerde duruyor. `test-grafik.py` ve `test-gecmis.py` yerel mağazada sipariş ve ayar geçmişi olmadığı için eski kodda da çalışmadı.

## 30 Aralık 2026 — P1-96 Girişte role göre sayfa

- Eklenti 1.2.67 ve tema 0.1.467 değişmedi. Müşteri yayını yok.
- Yönetici panelde, codela.dev'de Merkez'de başlar. WooCommerce mağaza yöneticisi panele girebilir. Ödeme sayfasından giren ödemeye döner. Panel izni kapalı kişi artık 403 yerine Hesabım'ı görür.
- Yerel WordPress 7.1.3, WooCommerce 11.2.1 ve Storefront 0.1.467 üzerinde rol, ekip ve Merkez testleri geçti. Altı kullanıcıyla gerçek form girişi denendi; panel 320, 393 ve 1280 pikselde, Merkez 393 pikselde açıldı. Yeni testler eski kodla kırmızıydı. Parmak iziyle giriş yalnız sunucu yanıtında sınandı, gerçek cihazda denenmedi. Dağıtım sonucu GitHub Actions üzerinden izlenir.

## 30 Aralık 2026 — P1-95 Ayarlar v7.1

- Mağazam, Özellikler, ödeme ve otomasyonlar sadeleşti. Vitrin kapağı yalnız Ayarlar'da kaldı.
- Yerel mağazada 320, 393, 1280 pikselde açık ve koyu Ayarlar görüntüleri incelendi. Özellik, otomasyon, ekip, yetki ve ayar testleri geçti.
- Eklenti ve tema sürümleri değişmedi. Müşteri yayını ve gerçek mesaj gönderimi yok.

## 30 Aralık 2026 — P1-94 Vitrin üst görseli

- Eklenti 1.2.67 ve tema 0.1.467 değişmedi. Müşteri yayını yok.
- Vitrin listesi Logo ile başlar. Yükleme sırasında kapak alanı ayrılmaz. Ayarlar kapağı ve Ana görsel düzenleyicisi durur.
- Yerel mağazada eski kodda başarısız olan `tools/yerel/test-vitrin.py` 320, 393 ve 1280 pikselde açık ve koyu görünümde geçti. Ayarlar ve içerik testleri de geçti. Fiziksel cihazda denenmedi. Dağıtım sonucu GitHub Actions üzerinden izlenir.

## 30 Aralık 2026 — P1-93 WordPress’te tek kapı

- Eklenti 1.2.67 ve tema 0.1.467 değişmedi. Müşteri yayını yok.
- Yerel Türkçe açık panelde Codela doğrudan /panel/ açar. İngilizce benzetimi ve kapalı panelde eski menüler doğrulandı. 320, 393 ve 1280 pikselde yedek ekran açıldı. Geçersiz nonce ve mağaza sahibinin isteği 403 aldı. Tek taksit özelliği durduruldu, kayıtları korundu ve yeniden açıldı.

## 30 Aralık 2026 — P1-92 Panelde olmayan ayarlar

- Eklenti 1.2.67 ve tema 0.1.467 değişmedi. Müşteri yayını yok.
- Yerel mağazada 46 WordPress formu ve varsayılanlarla 351 alan sayıldı. CSV ile tek örnek ürünün fiyatı ve stoku doğrulandı. 320, 393 ve 1280 pikselde panel ve taslak karşılaştırıldı. Gerçek mesaj ve eski sözleşme aktarımı yapılmadı.

## 30 Aralık 2026 — P1-91 Teknik ayarlar ve yetki

- Eklenti 1.2.67 ve tema 0.1.467 değişmedi. Müşteri yayını yok.
- Ekipte 181 kapı ve 1.306 kontrol geçti. Yerel yönetici oturumunda yanlış yedek ve tekrar kullanım reddedildi, doğru dosya doğrulandı. Üç genişlik ve iki temada menü ve ekranlar denendi. Yapılandırma yazma, canlı şifreleme ve sıfırlama çalıştırılmadı. Sırada P1-92 var.

## 29 Aralık 2026 — P1-90 Şablon seçimi

- Eklenti 1.2.67 ve tema 0.1.467 değişmedi. Müşteri yayını yok.
- Dört şablonun seçimi, örnek ürün isteği, sayfa, başlık ve siparişlerin korunması yerel mağazada sınandı. Merkez 551 kontrolü geçti. Üç ekran genişliğinde açık ve koyu tema denendi. Canlı sitede şablon değiştirilmedi. Sırada P1-91 var.

## 29 Aralık 2026 — P1-89 Teklif isteyenler ve Gönderilenler

- Eklenti 1.2.67 ve tema 0.1.467 değişmedi. Müşteri yayını yok.
- Yerel iki mağazada fiyat ve başarısız mesaj ikinci kez gönderilmedi. Ekip testinde 175 kapı, 1.266 kontrol geçti. 320, 393 ve 1280 pikselde açık ve koyu tema, teklif reddi ve gönderim filtreleri denendi. Gerçek e-posta ve SMS gönderilmedi. Sırada P1-90 var.

## 29 Aralık 2026 — P1-88 Otomasyonlar

- Eklenti 1.2.67 ve tema 0.1.467 değişmedi. Müşteri yayını yok.
- Panel ve kanvasın aynı kayda yazması, yetki sınırı, bilinmeyen düğüm, yinelenen adım ve kapalı akış denendi. Gönderimler yerel dağıtıcı sınırında sayıldı. Gerçek ileti ve fiziksel cihaz yok. Yerel 320, 393 ve 1280 pikselde açık ve koyu karşılaştırıldı. Hedefi olmayan durum ve servis adımı pasif. Sırada P1-89 var.
- P1-86 ana dal 70213bc, Actions 52573304198 dağıtımında 1.310 dosya doğrulandı. /hesabim/ HTTP 200 ve canlı topics.js özeti ana dalla eşleşti.

## 29 Aralık 2026 — P1-87 Sol menü

- Eklenti 1.2.67 ve tema 0.1.467 aynı kaldı. Sol menü, yetkiye göre sayaçlar ve üç sipariş süzgeci eklendi. HPOS ile tek havalede iki siparişin dönmesi düzeltildi.
- Yerel WP 7.1.3 ve WooCommerce 11.2.1 üzerinde panel, karar, ekip, sepet ve yorum kontrolleri geçti. Chromium'da 320, 393 ve 1280 pikselde iki tema karşılaştırıldı. Fiziksel telefon ve gerçek gönderim denenmedi. Müşteri yayını yok. Sırada P1-88 var.

## 29 Aralık 2026 — P1-86 Ayarlar

- Eklenti 1.2.67 ve tema 0.1.467 sürümleri değişmedi. Mağaza kutusu, satış eksikleri, genel ayarlar, altı özellik başlığı ve eski bağlantılardan geçiş eklendi. Kayıt düzeni ve WordPress ekranları korundu.
- Yerel WordPress 7.1.3 ve WooCommerce 11.2.1 üzerinde mağaza, özellikler, ekip, ayarlar, bağlantı ve geçmiş testleri geçti. 320, 393 ve 1280 pikselde açık ve koyu ekranlar incelendi. Fiziksel cihaz ve gerçek firma işlemleri denenmedi. Dağıtım doğrulaması birleşme sonrasında yapılacak. Müşteri yayını yok. Sırada P1-87.

## 29 Aralık 2026 — Ayarlar ve sol menünün yeni düzeni yazıldı

- Yalnız belge. Eklenti 1.2.67 ve tema 0.1.467 aynı kaldı. Muhammet'in taslak üzerinde onayladığı Ayarlar ve sol menü düzeni [ayarlar-ve-menu.md](../2.1/ayarlar-ve-menu.md) dosyasına, işler P1-86 – P1-93 olarak görev listesine yazıldı.
- Taslak tarayıcıda örnek kayıtlarla denendi. Gerçek kayıtlarla hiçbir parçası yapılmadı; kanvasla eşleşme denenmedi. Sıradaki iş P1-86.

## 29 Aralık 2026 — P1-76 Mağaza ve Merkez denetimi

- Eklenti 1.2.67 → 1.2.67, tema 0.1.467 → 0.1.467. [Dokuz başlıkta denetim ve sınırları](../2.1/denetim.md). Altı etkin modülle güncelleme, dört tema ve eklenti eşleşmesi, 37 test grubu, 231 sepet sonucu ve 544 deneme mağazası kontrolü incelendi.
- Aşağıdaki değişiklikler ana dala girdi. Her dağıtımın codela.dev doğrulaması geçti. Her birinin ardından Hesabım sayfası HTTP 200 döndürdü. Bu kayıt önceki maddelerde bekleyen dağıtım doğrulamalarını tamamlar.
- Gerçek firma hesapları ve fiziksel ekran okuyucu denenmedi. Müşteri yayını yapılmadı. Sırada pazaryeri finans erişimi ve Instagram bağlantısı kararları var.

| İş | PR | Birleşme | codela.dev dağıtımı |
| --- | --- | --- | --- |
| P1-74 | #282 | `1a8697af241a` | [52380282703](https://github.com/muhammetdkaya/codela/actions/runs/52380282703) |
| P1-75 | #283 | `008f15d25001` | [52414098189](https://github.com/muhammetdkaya/codela/actions/runs/52414098189) |
| P1-77 | #284 | `ac3ff5f9deb6` | [52414816232](https://github.com/muhammetdkaya/codela/actions/runs/52414816232) |
| P1-78 | #285 | `1b577dbf2cf1` | [52415348713](https://github.com/muhammetdkaya/codela/actions/runs/52415348713) |
| P1-79 | #286 | `525382626d8e` | [52416008332](https://github.com/muhammetdkaya/codela/actions/runs/52416008332) |
| P1-80 | #287 | `233cfb739077` | [52416497295](https://github.com/muhammetdkaya/codela/actions/runs/52416497295) |
| P1-7 | #288 | `e04602ea4096` | [52417794615](https://github.com/muhammetdkaya/codela/actions/runs/52417794615) |
| P1-8 | #289 | `874af5d0cdc8` | [52419080955](https://github.com/muhammetdkaya/codela/actions/runs/52419080955) |
| P1-81 | #290 | `6b930bddf272` | [52456818605](https://github.com/muhammetdkaya/codela/actions/runs/52456818605) |
| P1-82 | #291 | `c4b0ffd41401` | [52458660300](https://github.com/muhammetdkaya/codela/actions/runs/52458660300) |
| P1-83 | #292 | `902256dbdf0e` | [52459125683](https://github.com/muhammetdkaya/codela/actions/runs/52459125683) |
| P1-84 | #293 | `f1162f781acf` | [52459583263](https://github.com/muhammetdkaya/codela/actions/runs/52459583263) |
| P1-85 | #294 | `69be9f97b1fc` | [52513926715](https://github.com/muhammetdkaya/codela/actions/runs/52513926715) |

Tema tarafında P1-85 için [#384](https://github.com/muhammetdkaya/codela-storefront/pull/384) ile `f07b4fbd380c` birleşti. [Tema dağıtımı](https://github.com/muhammetdkaya/codela-storefront/actions/runs/52461061373) doğrulandı.

## 29 Aralık 2026 — P1-85 Sepette bir ürün eksik

- Sepet kuralının uygun ürünleriyle bir eksik kontrolü eklendi. İndirim kazanılınca, süre bitince ve uyumsuz kupon kullanıldığında satır yok. Önceki sürümde duran kontrol dahil 48 yerel denetim geçti. Varsayılan temada blok sepetin ilk açılışında eksik olan satır, WooCommerce sepet verisi hazırlanmadan önce kaydedilerek düzeltildi. Adet artınca kaybolduğu, azalınca geri geldiği görüldü.
- Storefront ile yerelde blok ve klasik sepet sayfalarında adet 1 → 2 → 3 → 2 → 1 değiştirildi. İki üründe hatırlatma, üç üründe indirim göründü. 320, 393 ve 1280 pikselde açık ve koyu görünümler kontrol edildi.
- Eklenti 1.2.67 ve tema 0.1.467 değişmedi. Gerçek işlem ve müşteri yayını yok. Dağıtım birleşme sonrasında doğrulanacak.

## 29 Aralık 2026 — P1-84 Satış grafiği

- Küçük ekrandaki yatay taşma, görünmeyen klavye odağı ve grafikten çıkınca eski değerin okunması düzeltildi. Önceki kodda başarısız olan yerel tarayıcı deneyi 320, 360, 361, 393 ve 1280 pikselde geçti. Özet ve raporlar açık ve koyu görünümde ayrıca denendi.
- Fiziksel ekran okuyucuyla denenmedi. Eklenti 1.2.67 ve tema 0.1.467 aynı kaldı. Müşteri yayını yok. Dağıtım birleşme sonrasında doğrulanacak.

## 29 Aralık 2026 — P1-83 Pazaryeri ürünleri

- Bağlı Trendyol ve N11 katalogları için önizleme eklendi. Yerel mağazada iki benzetimden birer taslak alındı. Açık ve koyu görünümde 320, 393, 1280 pikselde kaynak ve önizleme ekranları denendi.
- Ürün almada 50, ekip yetkisinde 1.214, geçmişte 51 kontrol geçti. Seçenekli ürün, stok, tekrar, kapalı bağlantı ve salt okuma sınandı. Gerçek firma hesabı kullanılmadı.
- Eklenti 1.2.67 ve tema 0.1.467 aynı kaldı. Müşteri yayını yok. Dağıtım birleşmeden sonra kontrol edilecek.

## 29 Aralık 2026 — P1-82 Müşteri mesaj şablonları

- Yerel panelde on bir mesaj türü açıldı. SMS metnine sipariş numarası ekleme, kanal değiştirme, kaydetme ve sayfayı yenileme denendi. WhatsApp metni korundu. Liste ve iki düzenleyici 320, 393 ve 1280 pikselde açık ve koyu görünümle kontrol edildi.
- Modül ayarında 111, ekipte 1.208, geçmişte 51 kontrol geçti. Kapalı kanallar, tasarlanmış e-posta, bağlantısı eksik metin ve diğer kanalın korunması sınandı. Gerçek mesaj veya müşteri sürümü gönderilmedi.
- Eklenti 1.2.67 ve tema 0.1.467 aynı kaldı. Dağıtım birleşmeden sonra doğrulanacak.

## 29 Aralık 2026 — P1-81 Kârlılıkta gönderi bedeli

- Geliver çıkış barkodundaki onaylı tutar, ortalama giderle üst üste yazılmadan rapora alındı. Yalnızca siparişteki kayıt okunur. Rapor açılırken firmaya istek gitmez.
- Yerel benzetimle barkodun kayıp cevabı, iptal, deneme, sıfır bedel ve ortalamaya dönüş sınandı. WooCommerce'in iki kayıt düzeninde de Geliver için 88, rapor için 28 denetim geçti. Panelin kârlılık sayfası 320, 393 ve 1280 pikselde açık ve koyu görünümle açıldı.
- Gerçek hesap, ödeme, yeni finans bağlantısı ve müşteri yayını yok. Eklenti 1.2.67, tema 0.1.467. Dağıtım birleşmeden sonra doğrulanacak.

## 29 Aralık 2026 — P1-8 Ayar geçmişi

- WordPress yönetimindeki ayar kaydı ve paneldeki değişiklikler aynı geçmişte görünür. Güvenli değerler ayrı ayrı gösterilir. Diğer değerler ve değişken alan adları korunur.
- Yerel WordPress'te 51 kontrol geçti. Teklif süresi yönetimden değiştirilip iki ekrandan okundu. Yönetim izni, aynı ayarı kaydetme, kayıt yazma hatası, saklanan ve ekrana gelen değerler sınandı. Her iki geçmiş 320, 393 ve 1280 pikselde açık ve koyu sistem ayarı ile açıldı.
- Eklenti 1.2.67 ve tema 0.1.467 değişmedi. Gerçek müşteri bilgisi kullanılmadı. Müşteri yayını yok. Dağıtım birleşmeden sonra doğrulanacak.

## 29 Aralık 2026 — P1-7 Ortak bilgiler

- Bildirim telefonu, satıcı bilgileri ve mağaza WhatsApp numarası kendi kaynaklarına bağlandı. Önceki kodda iki bildirim numarası ayrıldı. Yerel WordPress'te taşıma, tekrar, çakışma ve yönetici seçimi denendi.
- Deneme ekranında iki farklı numaradan biri seçildi. Teklif formundan yapılan değişiklik sözleşme önizlemesine geldi. İki önizlemenin PDF çıktılarındaki unvan ve adres karşılaştırıldı. Seçim ekranı 320, 393 ve 1280 pikselde açık ve koyu sistem ayarıyla açıldı.
- Eklenti 1.2.67 ve tema 0.1.467 numaraları değişmedi. Müşteri yayını ve gerçek gönderim yok. Dağıtım sonucu birleşmeden sonra doğrulanacak.

## 28 Aralık 2026 — P1-80 Kurumsal siparişin fatura unvanı

- Codela'da saklanan şirket adı WooCommerce'in fatura unvanında boş kalıyordu. Yeni kontrol önceki kodla durdu, düzeltmeden sonra teslimat ve unvan için dokuz kontrol geçti. Bireysel sipariş ve önceden dolu unvan denendi.
- Yerel klasik kasada yapay şirket siparişiyle iki kayıt aynı unvanı verdi. Kimlik kaydı için test mağazasının kurtarma denemesi ve yazma hazırlığı kontrol edildi. 320, 393 ve 1280 pikselde iki görünüm denendi.
- Sürüm numaraları değişmedi. Gerçek veri, para ve müşteri yayını yok. Dağıtım birleşmeden sonra doğrulanacak.

## 28 Aralık 2026 — P1-79 Eski bağlantıdan satıcı bilgilerine dönüş

- Modül kapalıyken eski bağlantı teknik hata veriyordu. Eski kodda tarayıcı kabulü durdu. Düzeltmeden sonra kapalıyken Ayarlar'a dönüş, açıkken satıcı formu denendi.
- 320, 393 ve 1280 pikselde iki görünüm denendi. Kayıt yolu ve yetkiler değişmedi. Sürüm değişikliği ve müşteri yayını yok. Dağıtım birleşmeden sonra doğrulanacak.

## 28 Aralık 2026 — P1-78 Brain ile ürün bulma

- Benzer adları sayılarıyla ayıran test eski kodda durdu. Düzeltmeden sonra tam ad, ürün yetkisi, stok kodu, sipariş numarası ve eylemler yerel mağazada denendi.
- 5.000 ürün, 20.000 siparişli yapay mağazada üç tam ad aynı sekiz ürünü gösteriyordu. Düzeltmeyle üçü de tek ve doğru sonuç verdi. Sunucu içi aynı üç istek bir ölçümde 521–582 ms sürerken değişiklikle 8–39 ms sürdü. Bu ölçüm ağ ve tarayıcıyı içermez.
- İlk ürün 320, 393 ve 1280 pikselde açık ve koyu görünümle Brain'e yazılarak bulundu. Sürümler değişmedi, müşteri yayını yok. Dağıtım sonucu birleşme sonrasında doğrulanacak.

## 28 Aralık 2026 — P1-77 Değişiklik geçmişi ve kişisel veri araçları

- WordPress dışa aktarma ve silme araçlarına paneldeki hesap bağları eklendi. Eski kod yeni kabulde durdu. Yerelde ekip, aynı numaralı ürün, tekrar, kapalı panel, iki sayfa kayıt ve Brain işleri denendi.
- Mağaza sahibi Ayarlar üzerinden geçmişi açtı. 320, 393 ve 1280 pikselde açık ve koyu görünüm denendi. Denemeler yapay hesaplarla sınırlı.
- Sürüm numaraları değişmedi, müşteri yayını yok. Dağıtım sonucu birleştirmeden sonra doğrulanacak.

## 28 Aralık 2026 — P1-75 Panelde yeni siparişin toplamı

- İkili sayı gösterimi yüzünden bir kuruşluk fark atlanabiliyordu. Yeni test eski kodda durdu. Düzeltmeyle 56 kontrol geçti. İki yönde de tutar değişince sipariş ve stok korunuyor.
- Yerel WordPress ve WooCommerce mağazasında elden satış denendi. Tek sipariş tamamlandı, stok bir azaldı. Form 320, 393 ve 1280 pikselde açık ve koyu görünümle denendi.
- Sürüm numaraları değişmedi. Müşteri yayını ve gerçek tahsilat yapılmadı. Dağıtım sonucu birleştirmeden sonra doğrulanacak.

## 28 Aralık 2026 — P1-74 Kart tahsilatı ve sipariş tutarı

- Eklenti 1.2.67 ve tema 0.1.467 sürüm numaraları değişmedi. Tek çekimdeki fazlalık, siparişin değişen para birimi ve PayTR taksit doğrulaması ele alındı.
- Yerel WordPress 7.1.3 ve WooCommerce 11.2.1 üzerinde önceki kodla yeni testler hata verdi. Düzeltmeyle kartın 150 kontrolü geçti. PayTR bağlantı ekranı 320, 393 ve 1280 pikselde açık ve koyu görünümle açıldı.
- Ödeme firmaları testte taklit edildi. Gerçek hesap ve müşteri yayını yok. Dağıtım sonucu birleştirmeden sonra doğrulanacak. Sırada P1-75 var.

## 28 Aralık 2026 — Devir notu ve yerel mağaza

- Bileşen: yalnız belge ve `tools/yerel/`; eklenti ve tema değişmedi.
- Biten: `docs/2.1/devir.md`; yerel mağazayı kuran, testleri koşan ve ekran görüntüsü alan üç araç.
- Doğrulama: araç boş bir klasörde sıfırdan kuruldu, panel ve Merkez testlerinin hepsi orada geçti.
- Sıradaki: bağımsız denetim, 1.2.67'den güncelleme provası.

## 28 Aralık 2026 — P1-73 Ne satacağımı bulalım

- Bileşen: eklenti 1.2.67 ve Codela Merkez, sürüm yükseltilmedi.
- Biten: "Nasıl başlamak istersin?" sorusunun dördüncü seçeneği ve fikir sayfaları. Merkez'i modülden eklentiye taşıyan geçici modül silindi (P1-62).
- Doğrulama: `tools/test-merkez-trials.py`, `tools/test-deploy-codela-dev.py`; telefon, küçük telefon ve bilgisayarda bakıldı.
- Yayın: main'e girince codela.dev'e gider. Müşteri kanalı değişmedi.

## 28 Aralık 2026 — P1-71 Değişiklik geçmişi, P1-72 Brain'in bitirdiği işler

- Bileşen: eklenti 1.2.67, sürüm yükseltilmedi. Yeni tablo: `codela_panel_log`.
- Biten: Ayarlar › Değişiklik geçmişi; Ayarlar › Brain ve Bitirdiği işler; ana sayfada "Brain bugün N iş bitirdi".
- Doğrulama: `tools/test-store-app-history-wordpress.php`, bütün panel ve Merkez testleri.
- Yayın: main'e girince codela.dev'e gider. Müşteri kanalı değişmedi.

## 28 Aralık 2026 — P1-69 Sayfa ve blog yazısı, P1-70 Vitrin stili

- Bileşen: eklenti 1.2.67, sürüm yükseltilmedi. Temadaki karşılığı codela-storefront PR 382.
- Biten: Vitrin › Sayfa ve yazılar; Vitrin › Stil ve renk (sade, klasik, modern).
- Doğrulama: `tools/test-store-app-contents-wordpress.php`, bütün panel ve Merkez testleri; yerelde sayfa, blog yazısı ve blog listesi sitede.
- Yayın: main'e girince codela.dev'e gider. Müşteri kanalı değişmedi.

## 28 Aralık 2026 — P1-67 Sepet kuralları

- Bileşen: eklenti 1.2.67, sürüm yükseltilmedi. Yeni modül: Sepet kuralları. Temadaki karşılığı codela-storefront PR 381 (sepette indirim satırı).
- Biten: Kampanyalar › Sepet kuralları; ürün sayfasında kampanya satırı; sepette ve ödemede kendiliğinden uygulanan indirim.
- Doğrulama: `tools/test-store-app-rules-wordpress.php`, modüller açık ve kapalı; yerelde telefonda ürün, sepet ve ödeme.
- Yayın: main'e girince codela.dev'e gider. Müşteri kanalı değişmedi.

## 28 Aralık 2026 — P1-66 Dönüşüm hunisi, kârlılık ve Excel

- Bileşen: eklenti 1.2.67, sürüm yükseltilmedi. Yeni modüller: Ziyaretçi sayacı, Kârlılık. Yeni tablo: `codela_visit_steps` (kaldırmada silinir).
- Biten: Raporlar › Dönüşüm hunisi, Kârlılık (giderler, ürün maliyeti, ne kazandırdı), Excel'e aktar; ürünün Fiyat sayfasında "Maliyeti".
- Doğrulama: `tools/test-store-app-figures-wordpress.php` (25 denetim), `tools/test-xlsx.mjs` (7), indirilen dosya openpyxl ve LibreOffice ile açıldı; tarayıcıda yedi ziyaretçiyle sayım, temanın sayfa geçişi dahil.
- Yayın: main'e girince codela.dev'e gider. Müşteri kanalı değişmedi.

## 28 Aralık 2026 — P1-65 Şüpheli siparişi inceleme ve cevap önerisi

- Bileşen: eklenti 1.2.67, sürüm yükseltilmedi.
- Biten: siparişin "Sipariş koruması" sayfası, Panel'de "Şüpheli sipariş" işi, mesaj sayfasında "Brain'in önerisi" ve iade kararı kartı.
- Doğrulama: `tools/test-store-app-guard-wordpress.php` (14 denetim), bütün panel ve Merkez testleri, 393 ve 320 piksel, açık ve koyu görünüm.
- Yayın: main'e girince codela.dev'e gider. Müşteri kanalı değişmedi.

## 28 Aralık 2026 — P1-68 Teslimatta kaybolan ilçe ve mahalle

- Bileşen: eklenti 1.2.67, sürüm yükseltilmedi.
- Hata: üye olmadan ya da adresi elle yazarak alışveriş eden müşteri faturayla aynı adrese gönderim istediğinde, kapalı teslimat formunun boş alanları WooCommerce'in kopyaladığı ilçenin üstüne yazılıyordu. Kargo etiketinde ve siparişte ilçe ile mahalle eksik kalıyordu.
- Düzeltme: `canonicalize_checkout_posted_address()` böyle siparişte teslimat ilçesini ve mahallesini faturadan alır.
- Doğrulama: `tools/test-checkout-delivery-wordpress.php` (eski kodda kırılır, yenide geçer); yerelde ödeme sayfasından gerçek sipariş.
- Yayın: main'e girince codela.dev'e gider. Müşteri kanalı değişmedi; bir sonraki müşteri sürümünde yer almalı.

## 28 Aralık 2026 — P1-64 Ürün türü ve Google görünümü

- Bileşen: eklenti 1.2.67, sürüm yükseltilmedi. Temadaki karşılığı codela-storefront PR 380.
- Biten: ürün sayfasında "Tür" (ürün, hizmet ya da ders, dosya), "Dosya" ve "Google görünümü"; hizmet ve dosyada kısa ödeme sayfası, kargosuz sipariş.
- Doğrulama: `tools/test-store-app-goods-wordpress.php` (32 denetim, modüller açık ve kapalı), bütün panel ve Merkez testleri, yerelde hizmet, dosya ve kargolu ürünle siparişin sonuna kadar; indirilen dosya yüklenenle aynı, klasördeki dosyanın kendi adresi 403.
- Yayın: main'e girince codela.dev'e gider. Müşteri kanalı değişmedi.

## 28 Aralık 2026 — P1-63 Nasıl başlamak istersin?

- Yapılan: mağaza açılışında soru, panelin seçilen sayfada açılması. Denendi: deneme mağazası kabulü; tarayıcıda 393, 320 koyu, 1280.

## 28 Aralık 2026 — P1-62 Codela Merkez ayrı eklenti

- Yapılan: `codela-merkez/` klasörü, dağıtımda `companions/` yolu, bir kez çalışan taşıyıcı modül.
- Denendi: codela.dev düzeninin yereli (taşıma, ikinci açılış, klasöre yazılamayan durum); Merkez testleri, deneme mağazası kabulü (1185), dağıtım testi; tarayıcıda.

## 28 Aralık 2026 — P1-61 Modül ayarları panelde

- Yapılan: 19 modülün günlük ayarları panelde açılıyor; WordPress'teki modül adları panelle aynı; İngilizce kalan 137 yazı ve Türkçe harfsiz yazılmış 25 yazı (yorum isteme e-postası dahil) düzeltildi.
- Düzelen hata: panelden açılan "Ödeme hatırlatma" kendi içindeki ikinci anahtar kapalı olduğu için çalışmıyordu.
- Denendi: `tools/test-store-app-tune-wordpress.php` (modüller açıkken ve hepsi kapalıyken), ekip kabulü; tarayıcıda telefon ve bilgisayar.
- Yorum isteme metnini kaydetmiş mağazada eski yazı durur; kaydetmemişte yenisi kendiliğinden gelir.

## 28 Aralık 2026 — P1-60 ETBİS kaydı ve üyelik metinleri

- Yapılan: `modules/kvkk/class-etbis.php`, panelde ETBİS sayfası; Merkez'de `class-terms.php` ve "Üyelik metinleri" sayfası.
- **Etkisi:** codela.dev'de "Üye olan herkes" seçiliyse, iki metin seçilene kadar yeni mağazayı yalnız ekip açar. Açılmış mağazalar değişmez.
- Denendi: `tools/test-store-app-etbis-wordpress.php`, `tools/test-merkez-link-wordpress.php`, deneme mağazası kabulü; tarayıcıda.
- Denenmedi: ETBİS'in gerçek linki (site bu ortamdan açılmadı).

## 28 Aralık 2026 — P1-59 Parçalı kargo

- Yapılan: `modules/shipping/cargo-tracking/class-parcels.php`, panelde "Bir kısmını gönder" sayfası.
- Bulunan ve düzeltilen: kargo görevlisi mağazadan teslim siparişinde "Hazır, müşteriye haber ver" düğmesini görmüyordu (P1-56).
- Denendi: `tools/test-store-app-parcels-wordpress.php`, bütün panel testleri; tarayıcıda iki paketli sipariş.
- Denenmedi: gerçek Geliver hesabıyla kalan ürünlere barkod.

## 28 Aralık 2026 — P1-58 Stok gelince haber

- Yapılan: yeni modül `modules/growth/back-in-stock/`. Temada kutu, telefonda satın alma düğmesinin yerine geçer (codela-storefront).
- Denendi: `tools/test-store-app-waiting-wordpress.php`, modül önizlemeleri; tarayıcıda telefon ve bilgisayar, tek ve seçenekli ürün.

## 28 Aralık 2026 — P1-56 Mağazadan teslim

- Yapılan: yeni modül `modules/shipping/store-pickup/`. Panelde ayar sayfası, sipariş adımı ve "Müşteri alacak" süzgeci. Kargo takip çubuğu bu siparişlerde çıkmaz.
- Denendi: `tools/test-store-app-pickup-wordpress.php`, bütün panel testleri; tarayıcıda ödeme sayfası, sipariş ve panel.
- Denenmedi: WooCommerce'in blok ödeme sayfası.

## 28 Aralık 2026 — P1-55 WordPress sitem var

- Yapılan: Merkez'de `class-links.php` ve `assets/link.js`, eklentide `includes/store-app-account.php`. Var olan WooCommerce sitesi, yöneticisinin onayıyla Codela hesabına eklenir.
- Denendi: `tools/test-merkez-link-wordpress.php`; tarayıcıda ayrı bir WordPress sitesi (Twenty Twenty-Five teması) ile baştan sona, panel sayfaları o temada.
- Denenmedi: internetteki gerçek bir site. WordPress.org'daki eski sürümde panel olmadığı için yayından önce denenemez.

## 28 Aralık 2026 — P1-54 Ürünlerini getir

- Yapılan: yeni modül `modules/product-import/`. Deneme mağazasının dışarı kapısı `WP_HTTP_BLOCK_EXTERNAL` yerine `trial/rules.php` içindeki `codela_trial_out` ile tutulur; yalnız ürün getirme istekleri çıkar.
- Denendi: `tools/test-product-sheet.mjs` (dosya türleri), `tools/test-store-app-bring-wordpress.php` (sahte Shopier ve fotoğraflar), `tools/test-merkez-outside-wordpress.php`, tarayıcıda mağaza ve deneme mağazası.
- Denenmedi: gerçek Shopier hesabı.

## 28 Aralık 2026 — P1-53 Kartla ödeme: iyzico ve PayTR

- Yapılan: yeni modül `modules/checkout/card-payment/`. Bağlantılar'da "Kartla ödeme", Ödeme yöntemleri'nde kart satırı, WordPress'te aynı ayarlar. Klasik ve blok ödeme sayfasında çalışır.
- Denendi: `tools/test-store-app-card-wordpress.php` (sahte iyzico ve PayTR), tarayıcıda red, ödeme, sayfa kapatma, panelden iade, aynı anda gelen altı istek.
- Denenmedi: gerçek ya da deneme hesabı. İlk mağazada küçük bir ödeme ve iade yapılmalı.

## 28 Aralık 2026 — P1-52 Bağlantılar modül oldu

- Yapılan: panelin içine yazılmış beş bağlantı `modules/` altına taşındı; ortak buluşma yeri `includes/store-app-connections.php`. Panelin görünüşü değişmedi, Modüller'e dört satır geldi.
- Bulunan ve düzeltilen: panelde yöneticinin "Ayarları" satırı WordPress'te "izin yok" sayfasına gidiyordu. Bağlantı kodu, kullanmayan mağazada da her sayfada yükleniyordu.
- Denendi: `tools/test-store-app-connections-wordpress.php` ve bütün panel testleri; tarayıcıda panel ve WordPress ekranları.
- Denenmedi: gerçek firma hesapları.

## 28 Aralık 2026 — P1-51 İade barkodu

- Yapılan: Mesajlar'daki onaylanmış iadede "İade kargosu": fiyatlar, kod, müşteriye mesaj, paketin durumu, iptal. Müşterinin konuşmasındaki adresler artık dokunulabilir.
- Bulunan ve düzeltilen: 320 piksel ekranda konuşma sayfası 6 piksel yana kayıyordu.
- Denendi: `tools/test-store-app-geliver-wordpress.php` (onaysız istek, kaybolan cevap, ikinci alım, imzalı haber, saatlik kontrol, iptal), ekip kapıları; tarayıcıda Geliver taklidiyle 320, 393 ve 1280 piksel.
- Denenmedi: gerçek Geliver hesabı.

## 28 Aralık 2026 — P1-50 Toplu kargo barkodu

- Yapılan: Siparişler menüsünde "Toplu barkod" ve "Barkodları yazdır".
- Bulunan ve düzeltilen: ağır bir siparişin desisi, ağırlığı yazılmamış sonraki siparişlere geçiyordu.
- Denendi: `tools/test-store-app-geliver-wordpress.php`; tarayıcıda Geliver taklidiyle 320, 393 ve 1280 piksel, biten bakiye, etiket kâğıdı ve A4 dosyası.
- Denenmedi: gerçek Geliver hesabı ve gerçek yazıcı.

## 28 Aralık 2026 — P1-49 Toplu fatura

- Yapılan: Siparişler menüsünde "Toplu fatura".
- Denendi: `tools/test-store-app-biller-wordpress.php` (liste, eski sipariş, iptal, eksik ad); tarayıcıda KolayBi taklidiyle 320 ve 393 piksel, cevap vermeyen firma.
- Denenmedi: gerçek fatura firması hesabı.

## 28 Aralık 2026 — P1-48 SMS

- Yapılan: Netgsm bağlantısı, müşteriye giden altı haberin açılıp kapanması ve yazısı, gece bekletme, deneme mesajı, kalan SMS. Kaynak: netgsm.com.tr/dokuman.
- Bulunan ve düzeltilen: WhatsApp, SMS ve Codela e-postaları pazaryerinden gelen müşteriye de gidebiliyordu; artık `Notifications\Module::notify` bunu durdurur.
- Denendi: `tools/test-store-app-sms-wordpress.php` (Netgsm taklidiyle: yanlış şifre, değişen şifre, cevap vermeyen Netgsm, gece, tekrar, iptal, takipsiz kargo, yurt dışı numara, İYS); tarayıcıda 320, 393 ve 1280 piksel.
- Denenmedi: gerçek Netgsm hesabı. Hesap sahibinin şifresi gerekir.

## 28 Aralık 2026 — P1-47 Reklam ve ölçüm

- Yapılan: Google Analytics, Meta ve TikTok bağlantısı, mağazada çerez izni, Google Merchant ürün listesi. Kaynak: developers.google.com (consent mode), support.google.com/merchants (ürün verisi), ads.tiktok.com (standart olaylar).
- Bulunan ve düzeltilen: blok temada "Sipariş alındı" sayfasında jQuery sayfanın ortasında basılıyor, üstteki WooCommerce dosyaları hata veriyordu. `codela_enqueue_inline_script` artık sayfa başlığından önce basmaz, sıraya bırakır.
- Denendi: `tools/test-store-app-visit-wordpress.php`; tarayıcıda 320, 393 ve 1280 piksel, aydınlık ve koyu: izin yokken hiç istek yok, ret, yalnız sayım, sonradan vazgeçme, listeden ve ürün sayfasından sepete ekleme, ödeme, sipariş, sayfayı yenileme. Firmaların dosyaları boş dosyayla değiştirildi, onlara verilen bilgiye bakıldı.
- Denenmedi: gerçek Google, Meta, TikTok ve Merchant hesapları. Hesap sahibinin numarası gerekir.
- Hepsiburada (P1-46) bekliyor: anahtarı yalnız kendi listesindeki entegratöre veriyor, başvuru gerekir.

## 28 Aralık 2026 — P1-45 N11

- Yapılan: N11 bağlantısı, Trendyol'un ortak yürüyüşü üstüne; fatura linki. Kaynak: developer.n11.com ve N11'in açık istemcileri.
- Denendi: `tools/test-store-app-n11-wordpress.php` (N11 ve Trendyol taklidiyle birlikte: üç yerde tek stok, ileri yazılan saat, bölünen paket, tahmin edilen fatura linki); harfli kargo kodunun barkodu okuyucuyla; tarayıcıda 320 ve 393 piksel.
- Denenmedi: gerçek N11 hesabı. Hesap sahibinin anahtarı gerekir.

## 28 Aralık 2026 — P1-44 Trendyol

- Yapılan: Trendyol bağlantısı; siparişlerin panele düşmesi ve ilerlemesi, hazırlanıyor bildirimi, kargo etiketi, stok eşitleme, faturanın Trendyol'a gitmesi. Kaynak: developers.trendyol.com.
- Denendi: `tools/test-store-app-market-wordpress.php` (Trendyol taklidiyle; iki sipariş kayıt biçiminde, kaybolan cevaplar, bölünen paket, sahte haber, reddedilen stok); etiketin barkodu okuyucuyla; tarayıcıda 320, 393 ve 1280 piksel, aydınlık ve koyu.
- Denenmedi: gerçek Trendyol hesabı. Hesap sahibinin anahtarı gerekir.

## 28 Aralık 2026 — P1-43 Fatura firmaları

- Yapılan: KolayBi, Bizim Hesap ve Paraşüt bağlantısı; siparişte "Faturayı kes", arka planda tamamlama, PDF'in siparişe eklenmesi. Kaynak: developer.kolaybi.com, apidocs.bizimhesap.com, devhub.parasut.com ve Paraşüt'ün API tanımı.
- Denendi: `tools/test-store-app-biller-wordpress.php` (firmaların taklidiyle; kaybolan cevaplar, tutmayan toplam, 25 rastgele sepette kuruşu kuruşuna tutar, süresi dolan geçiş); tarayıcıda 320, 393 ve 1280 piksel, aydınlık ve koyu.
- Denenmedi: gerçek KolayBi, Bizim Hesap ve Paraşüt hesabı. Hesap sahibinin bilgileri gerekir.
- Logo İşbaşı yok: API belgesi açık yayınlanmıyor.

## 28 Aralık 2026 — P1-42 Geliver ile kargo barkodu

- Yapılan: Bağlantılar'da Geliver, siparişte fiyatlar ve barkod, imzalı haber ve saatlik kontrolle siparişin ilerlemesi, iptal. Kaynak: docs.geliver.io ve Geliver'in açık PHP istemcisi.
- Denendi: `tools/test-store-app-geliver-wordpress.php` (Geliver taklidiyle; cevabı kaybolan alım, yetmeyen bakiye, kapıda ödeme, sahte haber); tarayıcıda 320, 393 ve 1280 piksel, aydınlık ve koyu.
- Denenmedi: gerçek Geliver hesabı ve gerçek barkod. Hesap sahibinin anahtarı gerekir.

## 28 Aralık 2026 — P1-41 Ekip ve yetkiler

- Yapılan: davet, dört görev, sunucuda ayrı yetki, göreve göre menü, çıkarma. Rol yalnız `read` taşır; panel kapıları görev listesiyle açılır.
- Denendi: `tools/test-store-app-team-wordpress.php` (77 kapı, altı kişi); tarayıcıda davetten şifreye ve panele, 320, 393 ve 1280 piksel, aydınlık ve koyu; wp-admin adresleri kapalı.
- Denenmedi: gerçek posta kutusuna giden davet.

## 28 Aralık 2026 — P1-40 Bağlantılar ve Ekip ekranları

- Yapılan: iki sayfanın görseli. Çalışmıyorlar; deneme mağazasında ve yöneticide görünür.
- Denendi: tarayıcıda 320, 393 ve 1280 piksel, aydınlık ve koyu; mağaza sahibinin görmediği.

## 28 Aralık 2026 — P1-39 Sepette kalanlar

- Yapılan: bırakılan sepetler listesi, sepet sayfası, elle hatırlatma.
- Denendi: `tools/test-store-app-carts-wordpress.php`; tarayıcıda 320, 393 ve 1280 piksel, aydınlık ve koyu.

## 28 Aralık 2026 — P1-38 Yeni sipariş

- Yapılan: ürün seçimi, alıcı, ödeme ve indirimle elle sipariş.
- Denendi: `tools/test-store-app-new-wordpress.php`, vergili ve vergisiz; tarayıcıda 320, 393 ve 1280 piksel, aydınlık ve koyu.

## 28 Aralık 2026 — P1-37 Panelde yorumlar

- Yapılan: yorum listesi, ürünün yorumları, yayınlama ve cevap.
- Denendi: `tools/test-store-app-reviews-wordpress.php`; tarayıcıda 320, 393 ve 1280 piksel, aydınlık ve koyu; cevabın mağazada göründüğü.

## 28 Aralık 2026 — P1-36 Karar senin kartları

- Yapılan: Panel'de karar kartları, Ödeme sayfasında havale bildirimi ve dekont.
- Denendi: `tools/test-store-app-asks-wordpress.php`; tarayıcıda 320, 393 ve 1280 piksel, aydınlık ve koyu.

## 28 Aralık 2026 — P1-35 İade kargo kodu

- Yapılan: iade kargo kodu sayfası. Düzeltilen: onaylı iadede müşteriye yazınca "Parayı iade et" satırı kayboluyordu.
- Denendi: `tools/test-store-app-wordpress.php`; tarayıcıda 320, 393 ve 1280 piksel, aydınlık ve koyu.

## 28 Aralık 2026 — P1-34 Panelde fatura

- Yapılan: fatura bilgileri, PDF ekleme, indirme, silme, müşteriye gönderme. Fatura e-postasının Türkçesi eklentinin kendi dil dosyasına da kondu; o güne kadar yalnız WordPress'in indirdiği dil paketinde vardı.
- Denendi: `tools/test-store-app-bill-wordpress.php`; tarayıcıda 320, 393 ve 1280 piksel, aydınlık ve koyu. Yerelde e-posta sunucusu olmadığı için gerçek gönderim denenmedi.

## 28 Aralık 2026 — P1-33 Siparişi düzenle

- Yapılan: adet, ürün çıkarma, aynı fiyatlı beden/renk değişimi, teslimat bilgisi. Düzeltilen: panelde teslimat adresinde mahalle yoktu; telefon numarası hatasında yanlış cümle çıkıyordu.
- Denendi: `tools/test-store-app-edit-wordpress.php`; vergili ve vergisiz siparişler, tarayıcıda 320, 393 ve 1280 piksel.

## 28 Aralık 2026 — P1-32 Merkez konuşmasına fotoğraf

- Yapılan: destek konuşmasında fotoğraf gönderme, mühürlü saklama, bilgilerini indirme dosyasında fotoğraflar.
- Denendi: `tools/test-merkez-wordpress.php`; tarayıcıda müşteri ve ekip olarak 320 ve 393 piksel, aydınlık ve koyu.

## 28 Aralık 2026 — P1-31 Telefona bildirim

- Yapılan: Web Push ile telefona ve bilgisayara haber; ana ekrana eklenebilen panel; Ayarlar ve Bildirimler'de açma sayfası.
- Denendi: `tools/test-store-app-phone-wordpress.php` 39 kontrol (standardın kendi örneği dahil), bağımsız kütüphaneyle şifre çözme ve imza; Chromium'da gerçek arka plan parçasına bildirim; 320, 393 ve 1280 piksel, aydınlık ve koyu.
- Denenmeyen: gerçek iPhone ve Android'e Apple ya da Google üzerinden gelen bildirim.

## 28 Aralık 2026 — P1-30 Beden ve renk

- Yapılan: ürüne beden ve renk ekleme, değiştirme, kaldırma; seçeneğe ayrı fiyat.
- Denendi: `tools/test-store-app-options-wordpress.php`; tarayıcıda 320, 393 ve 1280 piksel, aydınlık ve koyu.

## 28 Aralık 2026 — P1-29 Mağazayla büyüyen menü

- Yapılan: üç aşamalı alt ve sol menü, "Diğer sayfalar", "Yeni" işareti.
- Denendi: `tools/test-store-app-wordpress.php`, `tools/test-merkez-trials.py` 1084 kontrol; tarayıcıda deneme mağazası ve on siparişi geçmiş mağaza.

## 28 Aralık 2026 — P1-28 Codela Merkez'de kalan ekranlar

- Yapılan: bildirimler, saatlik kontrol ve çalışma süresi, yenileme e-postası, giriş izni, mağazayı kapatma, bilgileri indirme, başka hostinge ve firmaya geçiş sayfaları, yedek sıklığı.
- Denendi: `tools/test-merkez-wordpress.php`, `tools/test-merkez-trials.py` 1083 kontrol; tarayıcıda müşteri ve ekip olarak 320, 393 ve 1280 piksel, aydınlık ve koyu.
- Denenmeyen: codela.dev'de gerçek bir müşterinin yenileme e-postası.

## 28 Aralık 2026 — P1-27 Panelde Brain'le konuşma

- Yapılan: P1-26'daki arama sayfası ve büyüteç kaldırıldı (Muhammet'in 22 Aralık kararına aykırıydı); yerine Brain'le konuşma geldi. Sağ üstteki simgeler tek zeminde birleşti, "Mağazamı gör" yalnız Vitrin'de kaldı.
- Denendi: `tools/test-store-app-brain-wordpress.php` 67 kontrol; `tools/test-merkez-trials.py` süresi biten deneme mağazası; tarayıcıda 320, 393 ve 1280 piksel, aydınlık ve koyu, taklit mikrofonla.
- Denenmeyen: gerçek telefonda mikrofon ve ses tanıma.

## 28 Aralık 2026 — P1-26 Arama

- Yapılan: tek arama sayfası, üç listenin üstünde büyüteç.
- Düzeltilen: Siparişler listesinde ilk satır dışında müşteri adı yerine ürün adı yazıyordu.
- Denendi: `tools/test-store-app-wordpress.php`; tarayıcıda numara, ad, stok kodu, e-posta ve bulunmayan söz.

## 28 Aralık 2026 — P1-25 Ödeme linki

- Yapılan: Siparişler'den ve ürün sayfasından ödeme linki; müşteri tarafında sepeti dolduran adres; ödemesi yarım kalan siparişin linkini gönderme.
- Denendi: `tools/test-store-app-link-wordpress.php` 32 kontrol (link gerçek adresinden açılıp sepete bakıldı); tarayıcıda seçimden kasaya bütün yol. Denenmeyen: gerçek telefonun paylaş penceresi, WhatsApp önizlemesi.

## 28 Aralık 2026 — P1-24 Panelde iade ve bildirimler

- Yapılan: siparişten iade (ürün seçerek ya da tutar yazarak), karta geri gönderme, kapıdan dönen siparişin iptali, Bildirimler sayfası ve ana sayfadaki zil.
- Denendi: `tools/test-store-app-refund-wordpress.php` 321 kontrol (24 rastgele sipariş, vergili ve vergisiz, parça parça iade); tarayıcıda mesajdan iadeye bütün yol, 320, 393 ve 1280 piksel, koyu görünüm. Denenmeyen: gerçek bir ödeme firmasının iade cevabı.
- Düzeltilen: “Mağazamı aç” sayfasında yanlış yazılan alan adı için doğru uyarı görünmüyordu.

## 28 Aralık 2026 — P1-23 “Mağazamı aç” ekranları

- Yapılan: panelde Mağazanı aç, Alan adı, Hosting, ödeme yerine örnek sayfa ve “Mağazan kuruluyor”. Dört hazırlık adımı gerçek ayarlardan okunur. Yalnız ekibin deneme mağazalarında görünür.
- Eklenti: panel, mağazayı çalıştıranın kendi sayfalarını alabilir (`codela_store_app_page`, `codela_store_app_home`). Deneme sayfası da eklentiden Merkez'e taşındı; müşteri paketinde artık yok.
- Yerelde denendi: 320, 393 ve 1280 piksel, koyu görünüm, dört adımın gerçekten tamamlanması. `tools/test-merkez-trials.py` 960 kontrol geçti. Olmayan: gerçek ödeme, alan adı sorgusu, hostinge taşıma.

## 27 Aralık 2026 — P1-22 Dört hazır mağaza

- Yapılan: “Vitrinine ne koyalım?” adımı; Giyim, Kozmetik ve Diğer için altışar ürün, kategoriler ve sayfa yazıları. Eklentinin örnek kurucusu içeriği artık `codela_theme_demo_manifest` filtresiyle dışarıdan alabilir; müşteri sitelerindeki şablon değişmedi.
- Görseller: Giyim yapay zekayla üretildi (V4 prototipinden, büyütüldü); Kozmetik ve Diğer Blender'da çizildi. Üçünde de marka yok.
- codela.dev'de daha önce hazırlanan örnek Ev mağazası olarak kalır.
- Yerelde denendi: dört türden mağaza, 320, 393 ve 1280 piksel, tek tür hazırken sorunun atlanması. `tools/test-merkez-trials.py` 923 kontrol geçti.

## 27 Aralık 2026 — P1-21 Görme linki ve “Ben alırım”

- Yapılan: panelde Deneme sayfası, paylaşılan ve kapatılan link, ziyaretçinin gezdiği mağaza, ürün başına “Ben alırım” sayısı. Merkez, linki açık mağazayı söyler.
- Örnek mağazanın sayfa adları (Ürünler, Sepet, Ödeme, Hesabım) artık çeviri dosyasına bağlı değil; örnek yeniden hazırlanınca gelir.
- Yerelde denendi: 320, 393 ve 1280 piksel, seçenekli ve seçeneksiz ürün, arama, aynı kişinin ikinci dokunuşu, kapanan ve süresi dolan link. `tools/test-merkez-trials.py` 498 kontrol geçti. Denenmeyen: gerçek telefonun paylaş penceresi ve WhatsApp önizlemesi.

## 27 Aralık 2026 — codela.dev'de ilk deneme mağazası açılmadı

- Belirti: ekran “Kuruluyor”da kaldı; `/deneme/` 403, içindeki her adres sitenin 404 sayfasını verdi.
- Neden: `wp_mkdir_p()` üstteki klasörün iznini verir. cPanel'de site klasörü 0750 ve grubu web sunucusunundur; yeni klasörün grubu kullanıcının kendisi olduğu için web sunucusu içine giremedi. Klasörler artık 0755, dosyalar 0644 açılır; önceden kapalı açılan klasör düzeltilir. Kabul testi site klasörünü 0750 yaparak çalışır; eski kodda düşer.
- Aynı yerde ikinci hata: `.htaccess` içindeki `<IfModule !mod_rewrite.c> Require all denied`. LiteSpeed `<IfModule>` koşullarına bakmaz ([belge](https://docs.litespeedtech.com/cp/cpanel/switch-apache)); dosyada koşul bırakılmadı.
- Kapı `X-Codela-Door` başlığıyla kendini tanıtır; başka bir cevap gelirse ekran beklemez, nedenini hemen söyler.
- Örnek mağazanın görselleri Merkez'le birlikte gelir; hazırlık dışarıdan bir şey indirmez. Test makineleri de görselleri depodan alır, gerçek indirme haftalık koşuda denenir.
- Kurulum tarifinde tema sürüm bilgisi alınamazsa beş kez, aralıklı denenir.

## 27 Aralık 2026 — Deneme mağazası tek adımda

- Muhammet'in isteği: yönetici hızlıca birden fazla deneme mağazası açabilsin.
- Yapılan: örnek mağaza ilk açılışta kendiliğinden hazırlanır, ayrıca “Hazırla” gerekmez. Mağazanın menüsüne “Mağazayı sil” eklendi.
- Yerelde denendi: hiç hazırlık yokken ilk mağaza 8 saniyede, ikincisi 4 saniyede açıldı (sahne dahil); biri silinince öteki durdu.

## 27 Aralık 2026 — P1-19 Mağazanı aç sahnesi ve ilk gün

- Yapılan: tabela, inen dükkân ve açılan kapı gerçek mağaza açılışına bağlandı. Sahne en az 3,5 saniye sürer; mağaza bundan önce hazır olur.
- Panelin ilk günü: satış yoksa ve bütün ürünler örnekse mağazanın görüntüsü ve “Ürün ekle” görünür.
- Yerelde denendi: 320, 393 ve 1280 piksel, uzun ad, boş ad, dolu yer. Denenmeyen: gerçek telefon ve klavyesi, Safari.

## 27 Aralık 2026 — P1-17 Deneme mağazası

- Muhammet'in kararı: deneme mağazaları codela.dev'in içinde durur.
- Yapılan: örnek mağaza, kopyadan açılış, Merkez'den tek kullanımlık giriş, mağaza kuralları, 14 gün deneme ve 30 gün saklama, haber ve silme. Birleşince codela.dev'de hiçbir şey değişmez: klasör ve tablolar, ekip Merkez'de “Hazırla”ya basınca oluşur.
- Yerelde Apache ve MariaDB ile denendi: örnek 7 saniyede kuruldu, mağaza yarım saniyede açıldı, üç adımlı kasadan deneme siparişi panele düştü. Aynı anda gelen beş istekten tek mağaza çıktı. `tools/test-merkez-trials.py` 78 kontrol geçti.
- İkinci okuma (yetki ve kişisel veri): mağazanın istekleri vitrindekilerle sınırlandı; e-posta, mağaza içinde değiştirilen adrese değil Codela hesabının adresine gider.
- Denenmeyen: codela.dev'in kendi sunucusunda hazırlama ve açılış süresi, gerçek e-posta, gerçek telefon.

## 27 Aralık 2026 — P1-18 Kayıtlı adresi olmayan üyenin kasası

- Hata: klasik kasada, giriş yapmış ve kayıtlı adresi olmayan müşterinin siparişi tarayıcıda sessizce duruyordu. Misafir ve kayıtlı adresi olan üye etkilenmez. 1.2.67 müşteri sürümünde de vardır; yeni sürüm Muhammet'in onayını bekler.
- Düzeltme: kayıtlı adres denetimi yalnız kayıtlı adres kutusu olan kasada çalışır.
- Doğrulama: `tools/test-checkout-member-browser.cjs` eski kodda “Sipariş hiç gönderilmedi” ile düştü, yeni kodda sipariş alındı. Test `store-setup.yml` içinde iki WooCommerce sürümünde çalışır.

## 27 Aralık 2026 — İnceleme beklenmez

- Muhammet'in kararı: hiçbir iş Codex incelemesini beklemez. Müşteri kanalına yayın, gerçek para ve gerçek müşteri verisi yine Muhammet'in açık onayını ister.
- P1-11, P1-13, P1-15 ve P1-16'nın para, kişisel veri ve yetki kodu sahibi tarafından ikinci kez okundu; birleşmeyi geri aldıracak bulgu çıkmadı.

## 27 Aralık 2026 — P1-16 Codela Merkez paneli

- Muhammet'in kararı: Merkez'in paneli hosting bağlantısı beklenmeden kurulur; bağlantılar ve özellikler sonra tek tek eklenir. P3 başlıkları bunun dışında bekler.
- Yapılan: yalnız codela.dev'e giden `merkez` modülü. Müşteri tarafı: genel bakış, mağaza durumu, hosting, alan adı, destek, ayarlar. Ekip tarafı: mağaza listesi, yeni mağaza, bilgiler, müşteriye yazma. Modül kapalı gelir.
- Mağaza uygulamasının sayfa kabuğu (`shell.php`) ve işleyişi (`machine.js`) iki panelin ortak parçası oldu; mağaza panelinin bütün yürüyüşleri yeniden geçti.
- Yerelde denendi: ekip mağaza ekledi, müşteri girişten kaldığı sayfaya döndü, yazdı, cevap aldı, konuyu kapattı. 320, 393 ve 1280 piksel, açık ve koyu tema.
- Denenmeyen: gerçek telefon, Safari, gerçek e-posta, gerçek bir mağazanın açılış süresi ve sertifikası.

## 27 Aralık 2026 — P1-11, P1-13 ve P1-15 main'de

- Muhammet'in kararı: üç parça Codex incelemesi beklenmeden codela.dev'e konur. Panel müşteri mağazalarında kapalı gelir. Codex incelemesi panel müşteriye açılmadan önce yapılır; panel o zamana kadar müşteriye açılmaz.
- Bulunan (eski sürüm testinde): WooCommerce 9.0.2 kuponun kapalı durumunu kaydetmiyor, kapatılan kupon indirim vermeye devam ediyordu. Birleşmeden önce düzeldi.

## 27 Aralık 2026 — P1-15 Kampanyalar

- Yapılan: `/panel/kampanyalar/`, yeni kupon ve kupon sayfası. Yayında ürün yokken menüde görünmez.
- Yan düzeltme: ücretsiz kargo çubuğu, kupon kargoyu ücretsiz yaptığında "şu kadar daha ekle" demiyor.
- Yerelde denendi: kupon panelden açıldı, üç adımlı gerçek ödeme sayfasında kullanıldı (769 ₺ → 690 ₺, kargo ücretsiz); en az sepet, kapalı kupon ve Türkçe klavye denendi.
- Denenmeyen: gerçek telefon, Safari'de tarih alanı.

## 27 Aralık 2026 — P1-13 Mesajlar ve Müşteriler

- Yapılan: `/panel/mesajlar/`, `/panel/musteriler/`; Panel'de "cevap bekliyor" satırı ve menüde sayı; siparişten müşteriye geçiş.
- Bulunan: E-posta modülü kapalıyken Codela'nın müşteri e-postaları sessizce gitmiyordu. Panel artık söylüyor ve tek dokunuşla açıyor.
- Yerelde denendi (WordPress 7.1.3, WooCommerce 11.2.1, Chromium): müşteri sitedeki formdan iki istek gönderdi (biri fotoğraflı iade), sahip panelden cevapladı ve karara bağladı, müşteri cevabı sipariş sayfasında gördü. Müşteri listesi WooCommerce'in yeni ve eski sipariş kayıt düzeninde aynı sonucu verdi. 320, 393 ve 1280 piksel, açık ve koyu tema.
- Denenmeyen: gerçek telefon, Safari, gerçek e-posta, binlerce müşterili mağaza.

## 27 Aralık 2026 — P1-11 ödeme, kargo ve satıcı bilgileri

- Yapılan: havale hesapları ve kapıda ödeme, kargo ücreti ve ücretsiz kargo sınırı, sözleşmedeki satıcı bilgileri; Modüller'in mağaza sahibine açılması. Kurallar: [magaza-uygulamasi.md](../2.1/magaza-uygulamasi.md).
- Bulunan ve düzelen: ücretsiz kargo sınırı aşılınca sepette önce ücretli kargo seçili geliyordu. Uygulamadan kaydedilince ücretsiz kargo önce gelir ve ücretli seçenek gizlenir.
- Yerelde denendi (WordPress 7.1.3, WooCommerce 11.2.1, Chromium): 26 adım gerçek dokunuşla; sonuç sepet hesabından, ödeme sayfasından ve sözleşme metninden okundu. Hiç kargo bölgesi olmayan, İstanbul'a ayrı ücretli ve formüllü mağazalar ayrıca denendi.
- Denenmeyen: gerçek telefon, Safari, gerçek e-posta.

## 27 Aralık 2026 — P1-14 Raporlar

- Yapılan: `/panel/raporlar/`, en çok satanlar ve satışın geldiği yer sayfaları. İlk siparişten önce menüde görünmez. Yalnız okur; kayıt değiştirmez, müşteri bilgisi göstermez.
- Yerelde denendi: 114 örnek sipariş siparişleri tek tek açan ayrı bir hesapla karşılaştırıldı; bugün, 7 ve 30 gün, WooCommerce'in yeni ve eski sipariş kayıt düzeninde aynı sonucu verdi. 30 günde 10.251 siparişli denemede ilk açılış 3,8 saniye, sonraki 5 dakika anında.
- Denenmeyen: gerçek telefon, Safari.

## 27 Aralık 2026 — Destek fotoğrafları ve e-posta satırları

- Bulunan (P1-13 denemesinde): müşterinin destek talebine eklediği fotoğraf, dosya türü boş kaydedildiği için ne müşteride ne yöneticide açılıyordu (403). Yeni fotoğraflar türüyle kaydedilir; eskilerin türü dosyanın içeriğinden okunur. Kimin görebileceği değişmedi.
- E-posta modülünün düz yazı gönderdiği mesajlarda satırlar birbirine yapışıyordu; satırlar korunuyor.
- Müşteri mağazalarına ulaşması için yayın gerekir; yayın Muhammet'in onayına bağlıdır.

## 27 Aralık 2026 — P1-12 Modüller

- Yapılan: Ayarlar › Modüller. Modüller konularına göre listelenir; her biri kendi sayfasında açılır, kapanır, alt modülleri seçilir. Şimdilik yalnız site yöneticisi görür; mağaza sahibine açılması yetki değişikliği olduğu için Codex incelemesini bekler.
- Yerelde gerçek dokunuşlarla denendi (Chromium, 393 piksel); kabul testi anahtarı, üst ve alt modül kuralını ve sahibin reddini denetler.

## 27 Aralık 2026 — P1-10 Ayarlar ve Vitrin

- Bileşen: Toolkit 1.2.67 (sürüm değişmedi), tema 0.1.467 değişmedi. Müşteri kanalına yayın yok.
- Yapılan: `/panel/ayarlar/` ve `/panel/vitrin/`. Mağaza bilgileri, mağaza durumu, iletişim, sahibe gelen e-postalar, profil; logo, vurgu rengi, menü ve ürün görünümü, ana sayfa ve öteki sayfaların bölümleri. Menüdeki iki satır artık wp-admin yerine bu sayfaları açar.
- Yerelde denendi (WordPress 7.1.3, WooCommerce 11.2.1, Storefront 0.1.467, Chromium): 36 adım gerçek dokunuşla yapıldı; her değişiklik kayıttan ve ziyaretçinin sayfasından okundu. Ziyaretçi ve müşteri on bir veri kapısında reddedildi. Yöneticinin sayfaya yazdığı HTML, sahibin kaydından sonra aynen kaldı. E-ticaret ve ajans ana sayfaları, 320, 393 ve 1280 piksel, açık ve koyu tema.
- Denenmeyen: gerçek telefon, Safari.
- Kalan: P1-11 (ödeme, kargo ücreti, satıcı bilgileri), Codex incelemesi.

## 27 Aralık 2026 — P1-9 telefon denemesinden ilk düzeltmeler

- Muhammet uygulamayı codela.dev'de iPhone Safari'de açtı; uygulama çalışıyor.
- Ürünü olmayan mağazaya "Mağazan hazır, bekleyen iş yok" deniyordu. Panel ilk siparişe kadar sıradaki tek işi gösteriyor: ilk ürünü ekle, satışa kapalı ürünü yayına al, sonra mağazaya bak.
- Menü açıkken Safari araç çubuğunun arkasında koyu şerit kalıyordu; karartma katmanı sabit konumdan çıkarıldı. Safari'de henüz doğrulanmadı.
- Kaydırılmış sayfada menüyü açıp kapatmak veya uygulamaya geri dönmek listeyi başa alıyordu; yer korunuyor.
- Yerelde boş mağaza ve dolu mağaza ile denendi (Chromium, 393 piksel).

## 27 Aralık 2026 — P1-9 mağaza uygulaması, ilk parça

- Bileşen: Toolkit 1.2.67 (sürüm değişmedi), tema 0.1.467 değişmedi. PR #197 ile main'e birleşti; codela.dev'e otomatik dağıtımla gider. Müşteri kanalına yayın yok.
- Yapılan: `/panel/` adresinde Panel, Siparişler ve Ürünler. Header ve alt menü Storefront'tan alındı, koyu renkleri eklendi. Codela › Genel ayarından açılır, kapalı gelir. Tasarım notu: [magaza-uygulamasi.md](../2.1/magaza-uygulamasi.md).
- Yerelde denendi (WordPress 7.1.3, WooCommerce 11.2.1, Storefront 0.1.467, Chromium): temanın giriş formundan panele giriş; havale onayı, kargoya verme (kargo takibi modülü kapalı ve açık), teslim, iptal; not ekleme ve silme; fiyat, stok, ad, kategori, yayın, fotoğraf yükleme, yeni ürün. Her adım WooCommerce kaydından okundu. Ziyaretçi, müşteri ve mağaza yetkisi alınmış hesap bütün veri kapılarında reddedildi. 320, 393 ve 1280 piksel, açık ve koyu tema. `tools/test-store-app-wordpress.php` geçti ve kurulum CI'ına eklendi.
- CI (PR #197, `b1769e3`): bütün denetimler geçti. Mağaza uygulaması testi WordPress 6.5.5 + WooCommerce 9.0.2 çiftinde ve en yeni sürümlerde çalıştı.
- Denenmeyen: gerçek telefon, Safari, gerçek e-posta ve kargo bildirimi, binlerce siparişli mağaza.
- Karar (Muhammet, 27 Aralık 2026): uygulama kapalı geldiği için Codex incelemesi beklenmeden birleşir. Codex incelemesi (kişisel veri ve yetki) müşteri kanalına yayından önce yapılır.
- Kalan: Codex incelemesi, Muhammet'in codela.dev'de telefon denemesi. Sıradaki parça: Vitrin, Ayarlar, Mesajlar ve Modüller.

## 19 Aralık 2026 — P1-7 ve P1-8 görevleri eklendi

- Bileşen: belgeler. Eklenti 1.2.67 ve tema 0.1.467 değişmedi. Yayın: yok.
- Muhammet'in kararıyla [görev listesine](../2.1/gorevler.md) iki görev eklendi. P1-7 mükerrer ayarları tek kaynağa indirir (Claude). P1-8 ayar değişikliği kaydını ekler (Codex). İkisi de mağaza uygulamasının ayar haritasından çıktı ve P1 kapısına dahil değil.
- Kod değişmedi, uygulama testi gerekmedi. Sıradaki iş: P1-7. Tamamlanma ölçütü görevin kabul maddeleridir.

## 18 Aralık 2026 — P2-1: avukat incelemesi yapılmayacak

- Bileşen: belgeler. Eklenti 1.2.67 ve tema 0.1.467 değişmedi. Yayın: yok.
- Muhammet'in kararı: P2-1'de avukat incelemesi yapılmayacak. Örnek metinler resmî kaynaklarla (Mesafeli Sözleşmeler Yönetmeliği, KVKK rehberleri) karşılaştırılarak kullanılır; hukuki sorumluluk satıcıdadır.
- Bulgu: Toolkit'in KVKK modülündeki Türkçe varsayılan mesafeli satış ve ön bilgilendirme metinleri eksik. Cayma süresi teslim yerine "sözleşmenin kurulduğu tarihten" başlatılıyor; ön bilgilendirmede cayma koşulları, iade kargo firması, teslimat süresi ve uyuşmazlık yolu yok (Yönetmelik md. 5; 1 Ocak 2026 değişiklikleri). Muhammet onayladı; düzeltme main'de (c008945, birleştirme f3b6b4a): `modules/kvkk/default-texts.php` tek kaynak, hiç düzenlenmemiş eski varsayılanlar okunurken yenisine geçer, sahibin kendi metni korunur. Yerelde WordPress 7.2 + WooCommerce 11.4.1 üzerinde `tools/test-kvkk-default-texts.php` geçti (boş ayar, dört eski varsayılan ve satır sonu biçimleri, sahibin metni, gerçek siparişle çıktı). Kurulum CI'ına eklendi: `Store setup recipe acceptance` #30 (run 50217591503) iki uçta geçti; codela.dev dağıtımı #610 (run 50217591406) başarılı. Avukat incelemesi yok; metinlerden satıcı sorumludur.
- Bulgu (P2-2 için): Kurulum tarifiyle açılan mağazada Codela bölgesi `global` kalıyor ve KVKK modülü kapalı; yani ödeme sayfasında mesafeli satış sözleşmesi ve ön bilgilendirme onayı hiç gösterilmiyor. Canlı mağazada bölge Türkiye seçilmeli, KVKK modülü açılmalı ve satıcı bilgileri (unvan, adres, telefon, e-posta, vergi, MERSİS) doldurulmalı; sipariş e-postasına sözleşme eki ayarı da açılmalı. Tarife eklenmesi sepet ve iç prova testlerinin onay kutusunu da göndermesini gerektirir.

## 18 Aralık 2026 — P1-6 kapıda ödeme iç provası

- Toolkit 1.2.67 ve Storefront 0.1.467 değişmedi. Kaynak ccf4270. [Deneme kodu](https://github.com/muhammetdkaya/codela/tree/8daae99ae05972cadf423ec4b5fd15a3886c5d90/tests/p1-6) ve yalnız prova dalında çalışan [Actions koşusu](https://github.com/muhammetdkaya/codela/actions/runs/50208205166) iki bağımsız WordPress kurulumunu sıfırdan hazırladı. Müşteri verisi ve gerçek ödeme yok. Müşteri kanallarına ve codela.dev'e dağıtım yapılmadı.
- Mağaza sahibi Chromium ile Mağazam'dan 10 stoklu bir ürün ekledi. Misafir ürün sayfası açıldı. Kasa işlemi WooCommerce Store API ile yapıldı. Ürün 600 TL, kargo 50 TL, sipariş toplamı 650 TL. Sahip siparişi WooCommerce ekranında açtı. Kapıda teslim, sipariş durumu tamamlandı olarak ayarlanarak canlandırıldı. Aynı durum ikinci kez uygulandı ve sonuç ayrı bir işlemde tekrar okundu.

| Ortam | Ürün | Sipariş | Sipariş sayısı | Stok | Stok düşümü / tamamlanma olayı |
|---|---:|---:|---|---|---|
| [WordPress 6.5.5 ve WooCommerce 9.0.2](https://github.com/muhammetdkaya/codela/actions/runs/50208205166/job/154845872474) | 42 | 43 | 0 → 1 → 1 | 10 → 9 → 9 | 1 / 1 |
| [WordPress 7.2 ve WooCommerce 11.4.1](https://github.com/muhammetdkaya/codela/actions/runs/50208205166/job/154845872855) | 43 | 44 | 0 → 1 → 1 | 10 → 9 → 9 | 1 / 1 |

- Her iki sipariş işleniyor durumunda başladı. Teslimle kaydedilen ödeme zamanı ikinci çağrı ve son okumada değişmedi. Ekran görüntüleri ve JSON kayıtları koşu çıktılarında 14 gün saklanır. Gerçek nakit tahsilatı, kart işlemi, POS bildirimi tekrarı ve kasa ekranının elle kullanımı sınanmadı. P1-4 ertelenmiş durumda. P2-2 için P2-1 ve Muhammet'in onayı beklenir.

## 18 Aralık 2026 — P1-5b ve P2-3 son doğrulama

- [#193](https://github.com/muhammetdkaya/codela/pull/193) 31021b6. Toolkit 1.2.67 ve Storefront 0.1.467 sürüm numaraları korundu. [codela.dev dağıtımı](https://github.com/muhammetdkaya/codela/actions/runs/50206322206) bu kaynakta tamamlandı. 1.033 dosya doğrulandı, dağıtım sonrası performans denetimi geçti. Storefront 1c9773c için [main koşusu](https://github.com/muhammetdkaya/codela-storefront/actions/runs/50203905724) da geçti. Müşteri yayını yapılmadı.
- [Son kurulum matrisi](https://github.com/muhammetdkaya/codela/actions/runs/50206322234) WordPress 6.5.5 ve WooCommerce 9.0.2 ile WordPress 7.2 ve WooCommerce 11.4.1 çiftlerinde geçti. Her birinde 231/231 sepet sonucu eşleşti ve 231 deneme siparişi kaldırıldı. Mağazam rolü, 403 yanıtları, girişler, hatalı form yönlendirmeleri ve yönetici erişimi doğrulandı. WordPress 6.4.5 ret denemesi geçti.
- [P2-3 son denemesi](https://github.com/muhammetdkaya/codela/actions/runs/50206322234/job/154839575665) ayrı dizin ve veritabanında 3,725 saniye sürdü. Yerel alıcı kesinti ve düzelme olaylarını aldı. Müşteri hesabında zamanlayıcı veya bildirim kurulmadı. Sıradaki P1-6 iç provasında havale/EFT veya kapıda ödeme kullanılacak. P1-4 ertelendi.

## 18 Aralık 2026 — P1-5b incelemesi ve eksik form koruması

- Toolkit 1.2.67 ve Storefront 0.1.467 değişmedi. [#185](https://github.com/muhammetdkaya/codela/pull/185) 792a721. Mağazam yetkisi ve işlem yetkisi birlikte aranır. Giriş hedefi, işlem nonce kontrolleri, yasak ekranlarda 403, yöneticinin erişimi ve TR fiyat biçimi [iki sürüm çiftinde geçti](https://github.com/muhammetdkaya/codela/actions/runs/50204010510). Kaldırma denemesi gerçek geri çağrıyı veri temizliği kapalıyken çalıştırdı. Eklenti dosyaları silinmedi. Çöp kutusu kapalıyken kalıcı silme engeli kaynakta kontrol edildi.
- P2-3 [#189](https://github.com/muhammetdkaya/codela/pull/189) cc31f51. [İkinci geri yükleme](https://github.com/muhammetdkaya/codela/actions/runs/50204294196/job/154832879074) 4,905 saniye sürdü. Kesinti ve düzelme alındı. [#185 dağıtımında](https://github.com/muhammetdkaya/codela/actions/runs/50204990968) yeni test araçları nedeniyle kaynak denetimi FTP öncesinde durdu.
- P1-5b devamı. Eksik logo alanı logoyu kaldırabiliyor, tanımsız görünürlük değeri mağazayı kapatabiliyordu. Geçerli nonce ile hatalı form denemeleri eklendi. Yeni kaynak doğrulaması ve codela.dev sonucu Actions üzerinden izlenir. Müşteri yayını yok.

## 18 Aralık 2026 — P2-3 geri dönüş ve bildirim provası, P1-2 düzeltmesi

- Toolkit 1.2.67 ve Storefront 0.1.467 değişmedi. Müşteri yayını, müşteri hesabına erişim veya gerçek ödeme yok.
- [P2-3 provasında](https://github.com/muhammetdkaya/codela/actions/runs/50203099111/job/154829064336) WordPress 6.5.5 ve WooCommerce 9.0.2 mağazası ayrı dizine ve veritabanına 5,290 saniyede geri yüklendi. İlk bildirimi reddeden yerel HTTP alıcısı sonraki denemede kesintiyi, ardından düzelmeyi birer kez kaydetti. Yayın ve CI geri bildirim sözleşmeleri 8 + 4 geçti. [Rutin](../2.1/yedek-izleme.md) müşteri hesabında uygulanır. P2-2 sırasında gerçek alıcı ve uzak yedek ayrıca doğrulanacak.
- [P1-2 #188](https://github.com/muhammetdkaya/codela/pull/188) 6b5d946. MyISAM bildirimi benzetimi, gerçek InnoDB geri alma, yabancı alt kayıt ve değişmiş SKU koruması [iki uçta geçti](https://github.com/muhammetdkaya/codela/actions/runs/50203448655). Gerçek MyISAM dönüşümü yapılmadı. WooCommerce kancalarının dış etkileri SQL ile geri alınamaz.
- Storefront [#373](https://github.com/muhammetdkaya/codela-storefront/pull/373) 1c9773c. İş akışının kendi jetonu herkese açık Toolkit sürümünü okudu. 11 yayın ve 4 CI sözleşmesi geçti, elle birleştirildi. Kararlı besleme değişmedi.

## 18 Aralık 2026 — P1-1 ve P1-3 incelemesi, P0-4 listesi

- Toolkit 1.2.67 ve Storefront 0.1.467 değişmedi. Müşteri yayını yok. [11. koşunun](https://github.com/muhammetdkaya/codela/actions/runs/50199085997) üç işi de geçti. Bash pipefail etkin. Destek dışı WordPress 6.4.5 denetimi etkinleştirme reddini, önceden etkin eklentinin yüklenmesini, tarifin reddini, para birimi ve tema durumunu sınar. Bütün seçeneklerin karşılaştırması yapılmıyor.
- [#186](https://github.com/muhammetdkaya/codela/pull/186) gereksinim metnindeki eski WordPress 5.9 ifadesini 6.5 ve WooCommerce 9.0 ile eşleştirdi. [PR koşusu](https://github.com/muhammetdkaya/codela/actions/runs/50202208612) geçti. Eski entegrasyonun 0.1.114 sabitlemesi P0-4'e eklendi.
- [#187](https://github.com/muhammetdkaya/codela/pull/187) G02 denemesini yerel mağazayla ve temizliği tek koşuyla sınırladı. [İki sürüm çiftinde](https://github.com/muhammetdkaya/codela/actions/runs/50202301679) ayrı ayrı 231/231 eşleşme var. Eşik kupondan sonra hesaplandığında Q03 ve Q59 toplamları 29 TL artıyor. Önce hesaplandığında artış yok. Gerçek tahsilat denenmedi.

## 18 Aralık 2026 — Muhammet'in kararları

- Bileşen: belgeler. Eklenti 1.2.67 ve tema 0.1.467 değişmedi. Yayın: yok.
- P0-1 Tamam (teknik sonuç): hosting, alan adı ve POS hesapları satıcı adına açılır ve satıcıda kalır; bedelleri satıcı ilgili firmaya öder. P1–P2'de Codela tahsilat altyapısı yok.
- P1-4 Ertelendi: POS deneme ödemesi şimdilik yapılmıyor. P1-6 iç provası havale/EFT veya kapıda ödemeyle yapılacak; önkoşullardan P1-4 çıkarıldı.
- Ücretsiz kargo eşiği kupondan önce hesaplanır (P1-3 bulgusu); P2-2 kurulumuna not edildi.
- P2-1 için örnek hukuki metinler özel bir Claude belgesinde hazırlandı; avukat kontrolü bekliyor. Depoya metin konmadı.
- Codex'e devir metni Muhammet'e verildi: P1-5b (öncelikli, yetki kodu), P1-1, P1-3 ve P1-2 düzeltmesinin incelemesi; P2-3 başlatılabilir.
- Sıradaki: P1-6 iç prova (Muhammet), P2-1 avukat kontrolü ve aday işletme (Muhammet), P2-3 (Codex).

## 18 Aralık 2026 — Gece: P1-5b, P1-1 ve P1-3 main'de

- Bileşen: eklenti kodu, test araçları, CI ve belgeler. Eklenti sürümü 1.2.67 olarak kaldı (sürüm yükseltmesi ve yayın yok); tema 0.1.467 değişmedi. Üç görev 17 Aralık gecesi Muhammet'in onayıyla Codex'ten Claude'a geçti; testler geçince birleşti, Codex incelemesi birleşmeden sonra.
- P1-5b Mağazam paneli MVP: `includes/store-panel.php`, panel CSS/JS ve Türkçe çeviri dosyası; `codela_store_owner` rolü (shop_manager eksi `unfiltered_html`, `edit_users`, `edit_theme_options`, `import`, `export`), beş başlıklı menü, hızlı ürün ekleme, Vitrin, Ayarlar, mağaza sahibinin girişte Mağazam'a yönlenmesi, yasak ekranlarda 403. Main: 083ba24. codela.dev dağıtımı başarılı (`Deploy tested Codela to codela.dev` #595); `https://codela.dev/magazam/` artık `wp-admin/admin.php?page=codela-magazam` adresine yönleniyor, yani kod canlıda.
- P1-1 Uyumluluk: eklenti başlığı ve readme WordPress 6.5+ / WooCommerce 9.0+ (Tested up to 7.2, WC tested up to 11.4); `store-setup.yml` her Toolkit değişikliğinde iki uçta (6.5.5 + 9.0.2 ve güncel) çalışır; yeni `unsupported-wordpress` işi WordPress 6.4.5'te etkinleştirmenin reddini, zaten etkin eklentinin çalışmayı sürdürmesini ve `wp codela kurulum`un hiçbir ayarı değiştirmeden 6.5 mesajıyla durmasını sınar. Tarif tema şartlarını en başta denetler. Main: f48a4f7, 72949b9; düzeltmeler 0464862, 12e40e5. codela.dev dağıtımı #596 başarılı.
- P1-3 Sepet doğruluğu: G02 dosyaları `tests/fixtures/g02/` (SHA-256 denetimli); `tools/test-cart-accuracy.cjs` her sepeti yeni misafir sepeti olarak Store API'den geçirip kapıda ödeme siparişi verir; sepet ve sipariş tutarları kuruşu kuruşuna karşılaştırılır. Main: 302d932, 0e749bc.
- CI düzeltmesi: `store-setup.yml` artık `bash -eo pipefail` ile çalışıyor. Önceden `node … | tee` biçimindeki adımlar testin başarısızlığını gizliyordu: 7. koşuda 6.5.5 işi "Ürün sayfasında TL fiyat yok" hatası verdiği hâlde başarılı göründü. Fiyat denetimi fiyat öğesini 20 saniye bekliyor ve başarısızlıkta nedenini yazıyor; başarısız işin son günlüğü herkese açık açıklama olarak yazılıyor.
- Doğrulama (GitHub): `Store setup recipe acceptance` #8 (run 50194691565, commit 0e749bc): iki uç da pipefail ile geçti — kurulum, kesinti/devam, ikinci çalıştırmada fark olmaması, ziyaretçi ekranları, Mağazam ve 231 sepet sonucu. Aynı koşuda `unsupported-wordpress` düştü: bu işte `wp` komutları çıktısız ve çıkış 0 ile dönüyordu (7., 8. ve 9. koşular), yani ret denetimleri hiçbir şey sınamıyordu. Kurulum işindeki WP-CLI denetimi bu işe de eklendi, denetim artık 'WP-CLI version' satırını istiyor ve WordPress sürümü 6.4.5 okunmadan iş ilerlemiyor (0464862, 12e40e5). `Store setup recipe acceptance` #10 (run 50196521471): `unsupported-wordpress` geçti — WordPress 6.4.5'te etkinleştirme reddedildi, zaten etkin Toolkit yüklendi, tarif 6.5 mesajıyla ve ayar değiştirmeden durdu, site açıldı.
- Doğrulama (yerel): WordPress 7.2 + WooCommerce 11.4.1 (SQLite): 231/231 sonuç eşleşti, Q03 ve Q59 kuponla +29 TL; test sonunda eklediklerini geri aldı ve ikinci tarif çalıştırmasında durum farkı yok. WordPress 6.4.5 + WooCommerce 9.0.2: etkinleştirme reddi, etkin eklentinin yüklenmesi, tarifin para birimini değiştirmeden durması. Çevrimdışı testler (free edition, sözleşme testleri, gizli bilgi taraması 0 bulgu) geçti.
- P1-2 hatası bulundu ve düzeltildi: Kurulum şablonu bir ürün adımının ortasında zorla durdurulup devam ettirilince o örnek ürün yayında ama fiyatsız kalabiliyordu. WooCommerce `_price`, kategori ve arama tablosu kayıtlarını yalnız değişen alanlar için yazıyor; yarıda kalan kaydı tamamlamak fiyatı hiç yazmıyordu. CI'da 10. koşuda ürün sayfasında fiyatın görünmemesi bu yüzdendi (6. ve 7. koşulardaki aynı hata da). Yerelde ürün adımlarında 24 zorla durdurmanın 4'ünde fiyatsız ürün, 1'inde işaretsiz taslak kopya oluştu. Düzeltme (`includes/theme-demo.php`): hiç bitmemiş örnek ürün sıfırdan yeniden oluşturulur; şablon kayıtları işaretleriyle birlikte tek veritabanı işleminde yazılır. Sonra 18 zorla durdurmanın hiçbirinde sorun kalmadı. Tarifin son denetimi artık her örnek ürünün fiyatını, kategorisini, görselini ve TL gösterimini sınıyor (önceki denetim boş fiyatı 0 TL sayıp geçiyordu); CI ikinci zorla durdurmayı ürün adımlarının içinde yapıyor. Main: 4bba896. `Store setup recipe acceptance` #11 (run 50199085997): üç iş de geçti — iki uçta kurulum (iki zorla durdurma dahil), ziyaretçi ekranları, 231 sepet sonucu, Mağazam ve WordPress 6.4.5 reddi.
- Bulgu (ürün kararı, Muhammet): Ücretsiz kargo eşiği kupondan sonra hesaplanan mağazada ürün toplamı 1.500–1.599 TL olan sepetlerde 100 TL kupon müşteriye 29 TL fazladan ödetir. WooCommerce'te "Apply minimum order rule before coupon discount" açık olursa bu olmaz.
- Yayın: Yok. Müşteri kanalları ve `.releases/` değişmedi.
- Kalan: Codex incelemesi (P1-5b, P1-1, P1-3); P1-4 test hesabı bekliyor. `storefront-integration.yml` Storefront 0.1.114'e sabit eski bir besleme sınıyor; güncel eşleşmeyi `store-setup.yml` sınıyor, eski iş akışının kaldırılması P0-4 temizliğine bırakıldı. P1-1 kapsamındaki Storefront notu doğrulandı: `codela` deposu herkese açık olduğu için Storefront yayın zincirindeki Toolkit sürüm sorgusu ayrı `CODELA_DEPENDENCY_READ_TOKEN` olmadan iş akışının kendi jetonuyla yapılabilir; yayın zinciri güvenlik kodu olduğu için bu değişiklik ayrı iş olarak Codex incelemesiyle yapılmalı, bu gece dokunulmadı. Otomatik açılan `[Codela CI]` kayıtları (6. ve 7. koşular) geçersiz.
- Sıradaki: P1-6 iç prova P1-4'ü bekliyor. Claude için sıradaki iş P2 hazırlığı veya Muhammet'in seçeceği görev.

## 17 Aralık 2026 — P1-5a Mağazam paneli tasarım notu

- Bileşen: belgeler. Eklenti 1.2.67 ve tema 0.1.467 değişmedi.
- Biten: [docs/2.1/magazam-paneli.md](../2.1/magazam-paneli.md). Panel WordPress yönetiminin içinde, beş başlıklı sabit menü; sipariş ve ürünün ağır ekranları WooCommerce'in kendi ekranları; Codela yalnız ana ekran, hızlı ürün ekleme, Vitrin ve Ayarlar'ı yazar. `codela_store_owner` rolü `shop_manager` yetkilerinden `unfiltered_html`, `edit_users`, `edit_theme_options`, `import`, `export` çıkarılarak kurulur. Ekran listesi, rol ve yetki tablosu, P1-5b kabul denetimleri ve kapsam dışı listesi yazıldı. Görev listesinde P1-5a `Tamam`; P1-5b Codex'e hazır.
- Doğrulama: belge; yetki listesi WooCommerce 11.4.1 kaynağındaki `shop_manager` tanımıyla karşılaştırıldı. Kod veya CI değişikliği yok. Yayın: yok.
- Sıradaki: P1-5b (Codex, Claude birleşmeden önce inceler); Claude için sıradaki görev yok, P1-1/P1-3/P1-4 Codex'te.

## 17 Aralık 2026 — P1-2 main'de, ajanlar kendi işini birleştirir

- Bileşen: kurallar ve belgeler. Eklenti 1.2.67 ve tema 0.1.467 değişmedi.
- P1-2 (#179) main'e birleşti: fa5577d. codela.dev dağıtımı başarılı: `Deploy tested Codela to codela.dev` run 50139491792 (validate, deploy, layout-performance geçti). Yayın: yok; müşteri kanalları değişmedi.
- Kural: Muhammet'in kararıyla ajanlar günlük işi onaya getirmez; testler geçince sahip ajan main'e kendisi birleştirir, diğer ajanın incelemesi birleştirmeyi bekletmez (para, ödeme, kişisel veri ve yetki kodunda birleşmeden önce yapılır). Muhammet'in açık onayı yalnız müşteri kanalları, gerçek para ve müşteri verisi, ticari ve hukuki kararlar ve toplu silme için gerekir. AGENTS.md ve [çalışma modeli](../2.1/calisma-modeli.md) güncellendi; codela-storefront AGENTS.md aynı kuralla güncellendi (6ee720a).
- Kalan: P1-2'nin Codex incelemesi (birleşmeden sonra). #180 ve #181 otomatik CI kayıtları geçersiz; Dot kapatabilir.

## 17 Aralık 2026 — P1-2 mağaza kurulum tarifi v0

- Bileşen: eklenti kodu, betik, CI ve belgeler. Eklenti sürümü 1.2.67 olarak kaldı (sürüm yükseltmesi ve yayın yok); tema 0.1.467 değişmedi.
- Biten: `scripts/codela-kur.sh` ve WP-CLI komutu `wp codela kurulum` (`includes/store-setup.php`, yalnız WP-CLI'da yüklenir). Boş WordPress'e Türkçe dil, WooCommerce, Toolkit, Türkiye varsayılanları, kararlı beslemeden doğrulanmış Storefront ve başlangıç şablonu kurar; yeniden çalıştırma güvenli, yarıda kalan kurulum kaldığı yerden sürer. Yeni CI: `.github/workflows/store-setup.yml`. Belge: [docs/kurulum-tarifi.md](../kurulum-tarifi.md). P0-5 (codela-storefront #372) ve P1-2 görev listesinde `Tamam`.
- Doğrulama (yerel): WordPress 6.5.5 + WooCommerce 9.0.2, SQLite üzerinde; adım sınırında durma ve devam, şablon ortasında üç kez zorla sonlandırma ve devam, başka isteğin kilidini bekleme, ikinci tam çalıştırmada durum farkı olmaması, kopya içerik olmaması, ziyaretçi ekran görüntüleri (TL fiyat `2.490,00 ₺`). Türkçe dil paketi ve MariaDB yerelde denenmedi (indirme adresi kapalı); bunlar CI'da. Mevcut çevrimdışı testler (free edition, tema ayarları, ana anahtar yükleyici, gizli bilgi taraması) geçti.
- Doğrulama (GitHub): İlk koşu (run 50133948466, commit 3243947) iki işte de başarısız oldu. En güncel sürümde neden yerelde bulundu: WordPress 7.2'nin varsayılan teması Twenty adlı değil (Ipsum), WooCommerce 11 ise ölçü birimlerini lbs/in olarak başlatıyor; tarif ikisini de mağaza sahibinin seçimi saydı. 6.5.5 işi kesinti, zorla sonlandırma, devam ve tekrar adımlarını geçti, ekran testinde durdu. Loglar GitHub oturumu olmadan görülemediği için kesin neden doğrulanamadı; olası neden WordPress'in Türkçe sayfada `lang="tr"` vermesi, testin `tr-TR` beklemesi. Üçü düzeltildi; hata ayrıntıları artık koşu özetine ve uyarı satırına yazılıyor. İkinci koşu (run 50136574579, commit ad9629b) iki işte de geçti.
- Doğrulama (GitHub, devam): `Deploy tested Codela to codela.dev` PR doğrulaması iki commit'te de düştü (#180, #181): yayın zinciri sözleşme testi, PR'da çalışan her iş akışının `codela-release-chain.yml` listesinde olmasını istiyor. Yeni iş akışı listeye eklendi; böylece yayınlar da kurulum tarifi testinin geçmesini bekler. Commit dd1dafc'de PR'ın dört denetimi de geçti: Store setup recipe acceptance (run 50137720032), Deploy tested Codela to codela.dev (run 50137720054), Validate Codela free edition, Optional commerce paired acceptance. Düşen koşular için otomatik açılan #180 ve #181 kayıtları artık geçersiz.
- Doğrulama (yerel, düzeltmeden sonra): WordPress 7.2 + WooCommerce 11.4.1 üzerinde adım sınırı, devam, ikinci çalıştırmada fark olmaması ve ekran görüntüleri geçti.
- Yayın: Yok. Birleşince eklenti dosyaları codela.dev'e otomatik dağıtılır. Kurulum komutunu içeren ilk GitHub sürümü ayrı onay ister.
- Kalan: Toolkit GitHub sürümü (Muhammet onayı), panelden "Mağaza aç" (P1-5), ödeme yöntemi (P1-4).
- Sıradaki: P1-5a tasarım notu (Claude); Codex için P1-1 ve P1-3.

## 17 Aralık 2026 — AGENTS.md sadeleştirildi, 2.1 planı yeniden yapılandırıldı

- Bileşen: belgeler. Eklenti 1.2.67 ve tema 0.1.467 değişmedi.
- Biten: AGENTS.md yalnız güncel ve kalıcı kurallara indirildi; 17 Aralık 2026 öncesindeki tüm AGENTS.md içeriği aşağıya değiştirilmeden taşındı. 14 Aralık tarihli 102 kartlık 2.1 yol haritası, dört aşamalı yeni planla değiştirildi: [docs/2.1/README.md](../2.1/README.md), [görevler](../2.1/gorevler.md), [çalışma modeli](../2.1/calisma-modeli.md). PR şablonu eklendi.
- Doğrulama: Arşivlenen içerik eski AGENTS.md ile birebir karşılaştırıldı; belge içi bağlantılar kontrol edildi. Kod veya CI değişikliği yok.
- Yayın: Yok; belge değişikliği codela.dev dağıtımını tetiklemez.
- Sıradaki: P0-1 ticari model kararı (Muhammet), P0-3 Dot ve Duet takibi, P1-1 ve P1-2.

---

# 17 Aralık 2026 öncesi AGENTS.md kayıtları (değiştirilmeden taşındı)

## 7 Aralık 2026 — Güncel çalışma kararları

Ulak araştırma veya geliştirme yapmaz; uzman ajan görevlerini tetikler, takip eder ve sonuçları bildirir. Müşteri Kazanımı yalnız dış araştırmadan onaylı aday alır; eski keşif, sağlayıcılar ve geri dönüş #171 ile kaldırıldı. Güncel sözleşme: [docs/growth-experimental.md](docs/growth-experimental.md). Doğrudan Ulak entegrasyonu henüz uygulanmış sayılmaz. Frontend Brain ve ana sayfa kaydırması kullanıcı tarafından tamamlandı; yeni talep olmadan açık iş sayılmaz. Aşağıdaki tarihli kayıtlar geçmiş durumu anlatır ve bu güncel kararın önüne geçmez.

## 6 Aralık 2026 — Ertelenmiş toplu QA

Yeni yayın kuralı: [docs/deferred-qa-policy.md](docs/deferred-qa-policy.md). Saf CSS canlı yayınları için test beklenmez; PHP/JS/güvenlik ve altyapı testleri korunur. Dot yalnız bakım ve hata takibini yapar.

## 6 Aralık 2026 — Müşteri Kazanımı, Dot geçişi

Eklenti 1.2.65 → 1.2.67. 1.2.66 için hazırlanan firma filtreleri ve #169 içindeki onaylı aday aktarımı bu sürümde birlikte yer alır. Codela.dev ilk açılışta Dot modunu kullanır. Brain → Firmalar içinden seçilen adaylar mevcut kayıtlara eklenir. Eski keşif ayarları yalnızca yönetici açıkça geri dönerse kullanılır. Tema sürümü 0.1.467.

Yerel PHP regresyonları ile WordPress 6.8.3 üzerinde SQLite ve sabit örnek alan adlarıyla yükseltme, aktarım ve geri dönüş senaryoları geçti. Gerçek üretim verisi kullanılmadı. Sürüm adayı için GitHub kontrolleri, canlı dağıtım ve paket doğrulaması bekleniyor.

## Brain 1.2.59 — header etkileşim düzeltmesi

1.2.58 kararlı yayın manifesti doğrulandı. #132 ilk CI koşusunda masaüstü hamburgerinin mobil-only overlay açmaya çalışması başarısız oldu; masaüstü sidebar korunup düğme yalnız mobilde gösterilir. Brain araması aktif yönetim bölümlerini kullanır ve mevcut AJAX yönlendirmesiyle çalışır. Mobil gerçek tıklamalar, görünüm değişimi, 320/390/1280 genişliği, hesap ikonu ve arama dönüşü kabulü genişletildi. Bu yeni revizyonun CI ve yayın sonucu henüz bekleniyor. Canlı oturum/fiziksel cihaz kabulü iddia edilmez.

## 1 Aralık 2026 — Brain kabul ve ikon tamamlama, 1.2.59 adayı

1.2.58 PR #131 tüm beş PR workflow'unda geçti ve 54b8bb910cd8200b3e7731ed6a27d5b2ff336a0b olarak birleştirildi. FTP/Release zinciri ayrıca kontrol edilecek. Gerçek WordPress 6.5.5 ve latest tarayıcı testlerinde iki kalıcı talep ilk HTML'de, AJAX dönüşünde ve admin panelinde aynı sayaçla doğrulandı. Yerel PHP 8.3 Playground WordPress'te WooCommerce ve Storefront etkin değilken ilk HTML/admin aynı iki kaydı ve 2 sayacını gösterdi; anon 302/no-store, abone 403 ve özel veri yok; shell noindex/no-store doğrulandı. Tarayıcı indirmesi 403 nedeniyle yerel görsel kabul yok.

1.2.59: hesap menüsü mevcut users ikon maskesini kullanır; ilk adayın user-round anahtarının ortak maskede karşılığı yoktu. Gerçek tarayıcı testine menü, arama, ekran görüntüleri ve abone erişim reddi eklendi. Tema kaynak/sürümü 0.1.463 korunur. Yeni CI/görsel inceleme ve yayın bekleniyor; tamamlandı denmez.

## 1 Aralık 2026 — Brain ortak yönetim arayüzü, 1.2.58 adayı

Eklenti 1.2.57 → 1.2.58; tema 0.1.463 değişmedi. İlk frontend isteğinde is_admin() kapısı yüzünden dışlanan portal ve manuel görevler, yetkili yönetim bağlamında aynı veri yolunu kullanır. Özel görevler ortak transient içine yazılmaz; sayaç/özet aynı bağlamı kullanır. Brain/Modüller/Ayarlar tek header yardımcısına taşındı; bağımsız shell sekmesiz hesap menüsü ve mevcut görünüm kayıt endpoint'ini kullanır. Ortak StoreAppearance paleti yönetim CSS tokenlarına bağlandı; kayıtlı vurgu korunur, yeni kurulum varsayılanı kehribar. Bilinmeyen runtime kanıtı günlük bulgulardan çıkarıldı; sağlık özeti verisi korunur.

Doğrulama: JS syntax ve diff kontrolü yerelde geçti. Gerçek WordPress kabulüne iki kalıcı proje talebi, ilk HTTP HTML kontrolü, AJAX dönüşü/sayaç eşitliği ve iki ekran genişliğinde görünüm değişimi eklendi. Bu testlerin CI sonucu henüz bekleniyor. Yerel PHP/tarayıcı ortamı hazırlanıyor. Kod hazırlığı yayın değildir; PR/CI/FTP/Release doğrulaması tamamlanmadı. Kalan: gerçek kabul sonucu, görsel inceleme ve yetkili yayın zinciri. Yeni sürümün yayımlandığını iddia etmeyin.

## Son devam noktası — 30 Kasım 2026: Müşteri Kazanımı 1.2.54 adayı

Codela 1.2.53 → 1.2.54; tema değişmedi. Kullanıcının güncel kararı önceki dört alt sekmenin yerini alır: Müşteri Kazanımı ayarları tek kompakt sayfadır. Keşif, gönderim, yanıt takibi ve taslak sağlayıcısı ortak Kaydet işlemini kullanır; API anahtarları ve isteğe bağlı gönderen özelleştirmeleri kapalı ek ayarlardadır. Firmalar, araştırma kayıtları ve taslak düzenleme mevcut Brain `views/manage.php` yapısına taşındı. Gönderim onayları Brain'de kalır; veri şeması veya kayıtlar taşınmaz.

Yerel PHP 8.3 WASM üzerinde mevcut kanıt/onay testleri, birleşik form kayıt/doğrulama/yetki, boş/dolu Brain görünümü ve form bütünlüğü kontrolleri geçti. Yerel tarayıcı binary eksik ve indirme engelli; görsel veya fiziksel iPhone kabulü yapılmış değildir. CI/yayın henüz doğrulanmadı. Devam: PR kontrolleri ve yetkili yayın zinciri. WordPress.org ve diğer açık PR'lar kapsam dışı.

## Son doğrulanmış devam noktası — 29 Kasım 2026: Projeler 1.2.45 adayı

Aynı 1.2.45 adayına Müşteri Kazanımı alt sekmeleri eklendi: URL üretimi ve ayar görünümü ortak `subtab` kullanır; kayıt sonrası dönüşler aynı URL üreticisiyle ilgili sekmede kalır. Güncel main yayın manifesti korundu. Dört sekme ve geçersiz sekme dönüşü growth testinde doğrulanır.

Codela 1.2.44 → 1.2.45. AJAX geçişinde portal parametreleri korunur; ortak kayıt sayfası/paneli kullanılır, sekmeler dikey büyümez. Türkçe katalog, Brain müşteri/proje bağlamı ve proje içindeki talep/teslimat bağlantıları tamamlandı. Projeden yeni teslimat bağlı proje ile açılır. Ortak filtre bağlantıları aramadan sonra güncellenir.

PHP sözdizimi, mevcut portal yetki/yaşam döngüsü ve yeni liste/detay/teslimat render kontrolleri geçti. JS syntax ve mevcut MO çevirilerinin korunması doğrulandı. Yerel tarayıcı işletim sistemi socket kısıtı nedeniyle açılamadı; fiziksel iPhone veya canlı oturum görsel kabulü yapılmış değildir. Yayın/CI henüz doğrulanmadı; yetkili olay zinciri sonucu izlenecek. Tema ve WordPress.org değişmedi.

## 1 Kasım 2026 — Codela 1.2.5 GitHub’da yayımlandı

Eklenti **1.2.4 → 1.2.5**, tema **0.1.192 değişmedi**. [PR #24](https://github.com/muhammetdkaya/codela/pull/24) birleştirildi; kaynak ve v1.2.5 etiketi `ef89feaecb3c016a41042d8039967f80dffa5397`. Tema ayarları ortak Codela kart/başlık/liste/switch/düğme tasarımını kullanır; native kayıt, yetki/nonce ve demo/güncelleme motorları korunur. Ürün sürümü, CODELA_VERSION, build işareti ve readme 1.2.5 ile eşleşir.

[GitHub Release v1.2.5](https://github.com/muhammetdkaya/codela/releases/tag/v1.2.5) yayımlandı; taslak veya ön sürüm değildir. [Yayın koşusu 41295624228](https://github.com/muhammetdkaya/codela/actions/runs/41295624228) başarılı: PHP lint, tema schema/updater/render/cache/yetki testleri ve deterministik paket doğrulaması geçti. ZIP **996 dosya / 7.592.703 bayt**, tek `codela-commerce-toolkit/` kökü. SHA256 `f86a0d628f6886837cbd4ef4d3eb7466f405b9824cee137a325769bf8c13800c`; yayın günlüğü, Release notu ve GitHub asset digest eşleşir. ZIP ve checksum eki mevcuttur. Önceki yerel Chromium açık/koyu altı genişlik ve Google/repeater/demo kontrolleri geçerlidir; yeni gerçek WP/Woo/cihaz kabulü iddia edilmez.

Yayın yalnız GitHub’dadır; FTP, WordPress.org veya müşteri mağazası kurulumu yapılmadı. Yeni yayın akışı yalnız açık `.releases/github.json` sürüm/kaynak bildirimi ile çalışır. Sıradaki adım ZIP'in WordPress üzerinden kurulması ve gerçek yönetim panelinin kontrolüdür; tema paketi güncellenmez.

# Codela — güncel Storefront durumu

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

## 18 Ekim 2026 — sayfa yerleşimlerinin görünmemesi: düzeltildi ve canlı

**Sorun:** Yerleşim editöründeki bölümler sayfaya ait tek `_codela_page_layout` meta alanına kaydediliyor; ana sayfa olarak başka bir sayfa atanmışsa bu bölümler doğal olarak o ana sayfada görünmez. Ayrıca seçili statik ana sayfanın meta bölümleri olsa bile önceki `homepage_mode=sections` seçimi eski ana sayfa renderer'ını çalıştırıp yeni bölümleri görünmez bırakabiliyordu.

**Düzeltme:** Storefront **0.1.138**, yalnızca WordPress'te halihazırda **ana sayfa olarak atanmış, yayımlanmış** sayfanın kayıtlı, geçerli ve en az bir bölümü olan native meta yerleşimine öncelik verir. Atanmamış, taslak, boş veya geçersiz yerleşimlerde eski düzen aynen kalır; otomatik ana sayfa değiştirme, içerik taşıma veya ikinci depolama yok. Codela native meta paneli sayfanın taslak/ana sayfa/diğer yayınlanmış sayfa durumunu açıklar, diğer sayfalar için ön yüz bağlantısı ile WordPress **Ayarlar → Okuma** yönetimine yönlendirir. Eklenti ürün sürümü **1.1.6** değişmedi.

**Kanıtlar:** [Tema PR #56](https://github.com/muhammetdkaya/codela-storefront/pull/56), kaynak [ee5160c6](https://github.com/muhammetdkaya/codela-storefront/commit/ee5160c65f58ee324bcf33b9749e8b40cb20810f), [tema CI ve FTP 39131015514](https://github.com/muhammetdkaya/codela-storefront/actions/runs/39131015514) **success**; son dağıtım logu 2026-10-18T13:26:02Z `Storefront deployed; checks passed.` [Eklenti PR #8](https://github.com/muhammetdkaya/codela/pull/8), kaynak [f8d93769](https://github.com/muhammetdkaya/codela/commit/f8d93769a2df24a9b0c1e2a510af0b84933f74da), [gerçek WordPress/Woo kabul 39130645621](https://github.com/muhammetdkaya/codela/actions/runs/39130645621) güncel WP/Woo ve WP6.5.5/Woo9.0.2 Chromium/WebKit başarılı; [eklenti main CI + FTPS 39130954916](https://github.com/muhammetdkaya/codela/actions/runs/39130954916) **success**; 992 dosya doğrulandı, 1 aktarıldı, 991 yeniden kullanıldı. Frontpage kaynak regresyonu ve tema genel browser/package doğrulaması başarılı.

**Ayrım:** Bu teknik düzeltme yapılırken canlı WordPress Reading seçenekleri, seçili ana sayfa ve sayfa yayın durumları değiştirilmedi. Eğer kullanıcı düzenlediği sayfayı ana sayfa olarak atamadıysa, **Ayarlar → Okuma** üzerinden yayımlanmış doğru sayfayı seçmesi gerekir. Oturumlu canlı admin editörü ile gerçek kullanıcı verilerinin hâlihen görünmesini test etmeden bu kabul iddia edilmez. Ürün cold-mobile LCP açık işi bu kapsamda değişmedi.

## 18 Ekim 2026 — native WordPress alt panel 1.1.6 / Storefront 0.1.137 CANLIDA

**Son doğrulanmış durum:** Kullanıcının düzelttiği hedef uygulandı: WordPress `post.php` sayfa editörü, başlık, mevcut yazı/blok içeriği ve yayın düğmeleri korunur. **Codela Sayfa Yerleşimi** metin alanının altında, `normal` konumlu native metabox'tır; yerleşim bölümleri `post_content` içine konmaz. Yalnız `_codela_page_layout` kayıtlı, revizyonlu meta alanında tutulur. Eski blok düzeni yalnız kullanıcının açıkça **Mevcut düzeni alt panele taşı** eylemi ve normal Kaydet/Güncelle ile aktarılır. Kısa yollar standart editöre götürür; bağımsız 1.1.5 ekranı geriye dönük yönlendirme dışında kullanılmaz. Tek renderer, ortak Woo ürün kartları/galeri ve hız bütçeleri korunur.

**Kaynak ve kabul:** [Eklenti PR #7](https://github.com/muhammetdkaya/codela/pull/7) squash [bcc086a9](https://github.com/muhammetdkaya/codela/commit/bcc086a9db03a10c8ad8347c86e18eefe1f71944), [tema PR #55](https://github.com/muhammetdkaya/codela-storefront/pull/55) / [f185004e](https://github.com/muhammetdkaya/codela-storefront/commit/f185004e574fb16c905b58e4247bf31c4b3d6a7d). [Gerçek WP/Woo kabul 39128475857](https://github.com/muhammetdkaya/codela/actions/runs/39128475857) başarılı: güncel WP/Woo ve WP 6.5.5 + Woo 9.0.2 için Chromium/WebKit, metin izolasyonu, medya, sıralama, kayıt/yeniden açma, autosave önizleme, eski blokların açık aktarımı ve Classic sayfa formu. [Eklenti main validate 39128764294](https://github.com/muhammetdkaya/codela/actions/runs/39128764294) başarılı. [Tema main CI+FTPS 39125909410](https://github.com/muhammetdkaya/codela-storefront/actions/runs/39125909410) başarılı. [Eklenti main validate+FTPS 39128764487](https://github.com/muhammetdkaya/codela/actions/runs/39128764487) başarılı; kaynak `bcc086a9`, 992 paket dosyası doğrulandı, 7 aktarıldı, 985 sunucuda yeniden kullanıldı, public mapping ve rollback artifact kontrol edildi. Eklenti **1.1.6**, editör varlıkları **1.2.0**, bağımsız Storefront **0.1.137** canlıda. WordPress.org yayını yapılmadı; mevcut sayfa içeriği/ana sayfa ataması sessizce değiştirilmedi.

**Açık ayrı kontroller:** Canlı yönetici oturumunda kullanıcının gerçek sayfasında manuel kayıt/yenileme ve fiziksel Safari dokunma kabulü bu CI'nın kanıtladığı testlerden ayrıdır. Ürün sayfası cold-mobile LCP **3616ms / 2500ms bütçe** hâlâ açık; sayfa paneli işi bu performans sorununu çözmüş sayılmaz. 1.1.5'in eski bağımsız çalışma alanı kayıtları aşağıda yalnız tarihçe olarak okunmalıdır.

## 18 Ekim 2026 — önceki bekleyen uygulama kaydı (tamamlandı; yukarıdaki canlı kanıt geçerli)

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
- Tema paneli tek sayfadır: kurulum/güncelleme, kompakt Header/Ürün/Footer ayarları, Google entegrasyonu ve demo birlikte sunulur; ayrı tema alt sayfaları ve WordPress bağlantı kartı yoktur. Vurgu rengi Genel → Vitrin Tasarımı alanından gelir; Storefront fontu temadan miras, köşeleri sabit 12px'tir. Diğer temalardaki eklenti tasarım seçenekleri korunur. Sayfa içerikleri native sayfa alt panelindedir.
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

## Olay tabanlı yayın kuralı — 26 Kasım 2026

- Kullanıcı geliştirmeyi ve yayını yetkilendirdiğinde testlerin bitmesini sohbet içinde beklemek yerine yeni sürümü normal, güncel main tabanlı PR'a kaydet. PR'ın tam head SHA'sını, mevcut main SHA'sını ve artırılan sürüm numarasını doğrula; depo sahibi hesabıyla PR'a tek satır `/codela-publish HEAD_SHA BASE_SHA VERSION` yaz. Bu yayın komutu yalnızca yetkilendirilmiş çalışma içindir; kod incelemesi, taslak ve eski PR'ları yayınlama.
- Olay tabanlı `Codela authorized release chain` workflow'u gereken kontrollerden sonra merge, exact-source FTP dağıtımı, GitHub release ve güncelleme doğrulamasını yürütür. Tekrar onay isteme; başarısız kontrolde gerçek nedeni düzelt ve yeni head/base için yetki satırını güncelle. Ana dal değişmişse güvenli rebase ve yeni test gereklidir.
- CI/yayın güvenlik altyapısı değişiklikleri otomatik yayınlanmaz; ayrı kontrol ve manuel birleştirme gerektirir. WordPress.org yayın yetkisi ayrıdır. Zincirin kullanım belgesi: `docs/automatic-release.md`.

- CI hatalarında `Codela CI failure feedback` tarafından oluşturulan `[Codela CI]` Issue kaydını ve Actions loglarını incele. Test veya güvenlik kontrollerini atlama; yalnız kullanıcı tarafından yetkilendirilmiş kapsamda düzelt, yeni SHA için yeniden yayın komutu ver. FTP/release hatasında mevcut dağıtım ve checksum durumunu doğrulamadan tekrar yayınlama. Aynı run için ayrı Issue oluşturma.
