# Codela Merkez paneli (P1-16)

Güncelleme: 27 Aralık 2026. Müşterinin Codela hesabı: `codela.dev/merkez/`. Modül yalnız codela.dev'e gider (`private-modules/merkez/`), müşteri mağazalarında ve paketlerde yoktur. Kapalı gelir; Codela › Modüller'den açılır.

## Kararlar

1. **Önce panel, sonra bağlantılar** (Muhammet, 27 Aralık 2026). Mağaza, hosting ve alan adı bilgilerini Codela ekibi elle yazar. Bir firma bağlanınca aynı alanları o doldurur.
2. **Codela para almaz.** Hosting ve alan adı hesabı müşterinin adınadır; ödeme firmanın kendi sayfasında yapılır. Panelde yalnız yenileme tarihi, yaklaşık ücret ve firma hesabına giden link durur.
3. **Bilinmeyen gösterilmez.** Yazılmamış satır görünmez. Puan veya tahmini ölçüm yoktur; mağazanın durumu gerçekten açılarak bakılır.
4. **Tek uygulama, iki görünüm.** Müşteri kendi mağazasını, site yöneticisi hepsini görür. Bilgileri yalnız ekip değiştirir.
5. **Mağaza paneliyle aynı görünüm ve işleyiş.** Sayfa kabuğu, bileşenler ve `machine.js` ortaktır; Merkez yalnız kendi sayfalarını getirir.

## Kayıtlar ve yetki

- `cdl_shop`: mağaza. Sahibi bir üyedir. Adres, durum (hazırlanıyor, açık, kapalı), hosting ve alan adı bilgileri tek kayıttadır.
- `cdl_shop_talk`: destek konuşması. Her mesaj ayrı satırdır; aynı anda yazılan iki mesaj birbirini silmez.
- İki tür de sitede, aramada, REST listelerinde ve wp-admin menüsünde görünmez. Okuma yalnız `codela/v1/merkez/*` üzerinden, sahibine veya ekibe açıktır. Başkasının kaydı "bulunamadı" döner.
- Üyeliği olmayan müşteri için ekip, adını da yazarak üyelik açar. Şifreyi kimse bilmez; WooCommerce müşteriye şifre belirleme linki gönderir.
- Destek e-postası yalnız "yeni mesaj var" der, mesajın kendisini taşımaz.
- Girişten sonra site her zaman Hesabım'a döndüğü için, Merkez'den gelen kişinin yolu 15 dakikalık bir çerezde tutulur ve kaldığı sayfaya dönülür.

## Mağaza durumu

Mağaza sayfası açılınca, son bakış 10 dakikadan eskiyse mağazanın ana sayfası bir ziyaretçi gibi açılır: cevap verip vermediği, süresi ve güvenlik sertifikasının bitişi yazılır. Aynı mağazaya dakikada birden çok bakılmaz. Sürekli izleme henüz yoktur.

## Henüz olmayanlar

Üyelikle kendiliğinden açılan deneme mağazası, ödeme linki ve hosting bağlantısı, alan adı alma, yedek ve güncelleme, 30 ve 7 gün önce hatırlatma e-postası, mağazaya giriş izni, verileri indirme, mağazayı kapatma, konuşmaya fotoğraf ekleme, kişisel veri dışa aktarma ve silme (WordPress gizlilik araçları).
