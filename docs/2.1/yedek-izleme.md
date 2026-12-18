# P2-3 · Mağaza yedeği, kesinti bildirimi ve güncellemeler

Hosting, yedek deposu, izleme hesabı ve kurtarma anahtarları müşterinin adına açılır ve kendisinde kalır. Codela'ya gerektiğinde iptal edilebilir erişim verilir. Ayrılırken müşteri zamanlamaları, bildirimleri ve geri dönüşü kendi hesabından sürdürebilir.

## Günlük yedek

Tek siteli WordPress, siteye özel veritabanı ve InnoDB tabloları, WP-CLI ile çalışır bir SQL dışa aktarma aracı, Linux, Bash, GNU tar, sha256sum ve flock gerekir. Önce dosya kapsamını kontrol edin. Harici nesne deposu, bağlı dizinler ve web kökü dışındaki dosyalar ayrı yedeklenir. Sembolik bağlantı varsa araç durur. wp-config.php ve ortam dosyaları müşterinin ayrı şifreli kasasında tutulur. SQL dökümünde kişisel veri ve eklenti ayarları bulunabilir.

1. Web kökü dışında, yalnız site kullanıcısının erişebildiği şifreli bir diskte 0700 izinli dizin hazırlayın. Dizin başka bir sanal sunucudan da yayınlanmamalı. Deneme dosyalarının dışarıdan açılmadığını kontrol edin.
2. Müşterinin zamanlayıcısında her gece yerel 03.00'te aşağıdaki komutu site kullanıcısıyla çalıştırın. İş sırasında güncelleme ve toplu medya aktarımı yapmayın. SQL anlık görüntüsü ve dosya arşivi farklı anlara ait olabilir.
3. Başarılı dizini müşterinin ikinci, bağımsız şifreli deposuna kopyalayın. SHA256SUMS dosyasını orada da denetleyin. Özetler aktarım bozulmasını saptar. Özgünlük için güvenilen, sürümlü ve silme yetkisi ayrı bir depo kullanın. Saklama süresini müşteriyle belirleyin.
4. Zamanlayıcı başarısız çıkışta ve son doğrulanmış uzak kopya 26 saati aşınca müşteri ile yetkili desteğe alarm versin. Her gün son kopyayı doğrulayın. Günlük yedekten sonraki siparişler kaybolabilir. Canlıya geçmeden kabul edilebilir kaybı belirleyip gerekirse işlem günlükleriyle daha sık kurtarma noktaları sağlayın.

```bash
bash scripts/store-backup.sh backup "$SITE" "$VAULT"
```

## Ayrı ortama dönüş

Üç ayda bir ve büyük değişiklik öncesinde süre tutun. Üretime yazma yetkisi olmayan, dış ağ ve e-posta kapalı, zamanlanmış iş ve ödeme çalıştırmayan ayrı ortam kullanın. Kurtarma sunucusunu genel ağa açmayın.

1. Güvenilen kopyayı alın. Yeni dizini oluşturma ve bütünlük denetimini aşağıdaki komut yapar. SQL dosyası web kökünün dışında kalır.
2. Ayrı ve boş veritabanı açın. Yalnız bu veritabanında yetkili kullanıcıyla yeni wp-config.php oluşturun. Tablo öneki kaynakla eşleşsin. Yerel WP_HOME ve WP_SITEURL, DISABLE_WP_CRON ve WP_HTTP_BLOCK_EXTERNAL ayarlarını uygulayın. Kaynak üretim yapılandırmasını kopyalamayın.
3. Hedef sunucu ve veritabanı adını doğrulayın. Boş hedefe WP-CLI db import ile store.sql yükleyin. Kalıcı adres dönüşümü gerekiyorsa önce wp search-replace için dry-run kullanın. Eski ödeme, webhook, e-posta ve kullanıcı erişimlerini etkisizleştirmeden bağlantıları açmayın.
4. WordPress, etkin tema ve eklenti sürümleri, para birimi, ürün sayısı, medya dosyaları, stok ve son siparişleri yedek anıyla karşılaştırın. Ayrı ortamda yapılan işaret değişikliği kaynakta görünmemeli. Süre, yedek tarihi, sonuç ve eksikleri müşterinin özel kayıtlarına yazın. Üretime geçiş ayrı bir yetki gerektirir.

```bash
bash scripts/store-backup.sh unpack "$BACKUP" "$NEW_SITE"
```

## Kesinti bildirimi

Müşterinin hostingden bağımsız ikinci hesabında Python 3 ile her beş dakikada bir aşağıdaki komutu çalıştırın. Her mağazanın dizini ayrı ve 0700, içindeki config.json 0600 olmalı. Örnekteki değerleri değiştirin. Ana sayfanın yönlendirmesiz son HTTPS adresini ve ilk 1 MiB içinde beklenen sabit bir mağaza metnini kullanın. Webhook adresini ve gerçek ayarları depoya koymayın.

```json
{"label":"demo","site":"https://shop.example.test/","marker":"demo-store","webhook":"https://notify.example.test/receipt"}
```

```bash
python3 scripts/store-monitor.py "$MONITOR_DIR"
```

HTTP 200 ve metin birlikte aranır. Kesintide down, düzelmede up olayı JSON POST ile iletilir. Alıcı 2xx dönmezse komut hata verir ve durum değişikliği kaydedilmez. Zamanlayıcı hatasını ayrı kanaldan izleyin. Aynı olay tekrar gelirse alıcı tek bildirim üretmeli. Webhook kabulü insanın mesajı okuduğunu kanıtlamaz. Müşteri hesabını devreye alırken test adresiyle kesinti ve düzelmeyi son alıcıda da doğrulayın.

## Güncelleme ve geri alma

Haftalık olarak çekirdek, eklenti ve tema güncellemelerini gözden geçirin. Acil güvenlik düzeltmelerini aynı gün değerlendirin. Önce sürümleri ve son siparişi kaydedip yeni yedek alın. Ayrı kopyada bağımlılık sırasına göre WordPress, WooCommerce, Toolkit ve Storefront uyumunu kontrol edin. Her bileşeni tek tek sınayın. Storefront için Codela tema panelini kullanın. Yönetici ve mağaza sahibi girişi, ürün, sepet, kargo, kasa ve sentetik havale veya kapıda ödeme siparişinde tek stok düşümü doğrulanmalı.

Yalnız müşteriyle kararlaştırılan bakım aralığında ve yetkiyle aynı sürümleri uygulayın. Sonuçları ve bildirimleri izleyin. Hata halinde ilerlemeyi durdurun. Şema değişmediyse doğrulanmış önceki dosyalara dönün. Şema değiştiyse sipariş alımını durdurup güncel veriyi koruyun. Yedek sonrasındaki ödeme, sipariş ve stok farklarını uzlaştırmadan eski veritabanını üretime yüklemeyin.

## 18 Aralık 2026 deneme kaydı

[GitHub Actions çıktısı](https://github.com/muhammetdkaya/codela/actions/runs/50203099111/job/154829064336) · WordPress 6.5.5, WooCommerce 9.0.2 ve MariaDB 10.11 üzerinde sentetik mağaza.

- Geri dönüş **5,290 saniye** sürdü. Ölçüm yerel yedeğin bütünlük kontrolünden başladı ve ayrı dizine açma, yeni yapılandırma, ayrı veritabanı oluşturma, içe aktarma, mağaza doğrulaması ve kaynak yalıtımı denetimiyle bitti. Yedek alma ve uzak depodan indirme bu süreye dahil değil.
- Kurulum denetimi 10 ürün, 10 görsel kaydı, TL, Türkiye ayarları ve etkin tema ile tamamlandı. Kopyada oluşturulan deneme seçeneği kaynakta bulunmadı. Bu ölçüm gerçek mağazanın kurtarma süresi için taahhüt oluşturmaz.
- Yerel HTTP alıcısı ilk bildirim denemesinde 503 verdi. Devam eden kesintide sonraki denemeyi kabul etti. Kesinti boyunca bir down, iyileşmede bir up kaydetti. Harici alıcıya mesaj gönderilmedi. Müşteri ortamında özel depo, zamanlayıcı ve gerçek alıcı kurulumu P2-2 sırasında doğrulanır.
