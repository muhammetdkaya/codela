# Codela 2.1 çalışma planı

Güncelleme: 17 Aralık 2026. Bu dosya 2.1 çalışmasının depodaki tek giriş noktasıdır. Görevler [gorevler.md](gorevler.md), birlikte çalışma düzeni [calisma-modeli.md](calisma-modeli.md) dosyasındadır. İşi devralan ajan önce [devir.md](devir.md) dosyasını okur.

## Hedef

WordPress ve WooCommerce üzerinde, hazır e-ticaret altyapıları kadar kolay kurulan ve arka planda Codela'nın yönettiği bir mağaza. Satıcı WordPress yönetim paneliyle uğraşmaz. Mağaza ve verileri satıcıya aittir; satıcı istediğinde taşıyabilir. Kendi hostingi ve alan adıyla gelen satıcı da aynı sisteme bağlanır.

İlk ölçülebilir hedef: Codela'nın kurduğu yeni bir mağazada ilk gerçek sipariş. Hedef süre P0–P2 için 1–2 ay.

## Aşamalar

| Aşama | Kapsam | Çıkış kapısı |
| --- | --- | --- |
| P0 Karar ve düzen | Ticari model kararı; plan ve çalışma düzeni depoda; Dot ve Duet takibi; GitHub temizliği | Hosting modeli, fiyat ve ilk müşteri adayı belli |
| P1 Kurulum ve panel | Hosting firmasından bağımsız tek komutla kurulum; sade Mağazam paneli; resmî POS; uyumluluk (B02) | İç provada deneme siparişi uçtan uca geçer; tek tahsilat, tek stok düşümü |
| P2 İlk müşteri | Elle yönetilen pilot; canlı POS; yedek ve izleme; yasal metinler | Gerçek ödeme, POS paneli ve WooCommerce kaydında eşleşir |
| P3 Otomasyon | Kayıt ve ödeme; API ile site açma; kendi hostingiyle gelen satıcı; e-fatura ve kargo; WordPress.org'da 2.1 | P2 kapısından sonra ayrıntılandırılır |

İlerleme görev sayısıyla değil, kapılarla ölçülür. Bir aşamanın kapısı geçilmeden sonraki aşamanın görevleri başlatılmaz; P3 başlıkları için yalnız tasarım notu yazılabilir.

## Değişmeyen ilkeler

Bunlar her görevin kabul ölçütüne dahildir.

- codela.dev erişilemese de mağazada sepet, kasa ve sipariş çalışır.
- Aynı ödeme bildirimi tekrar gelse de tek tahsilat ve tek stok düşümü olur. Tarayıcı dönüşü ödeme kanıtı sayılmaz.
- Fiyat, stok ve toplamların tek kaynağı WooCommerce'tir.
- Kurulum her adımı kalıcı kaydeder; yarıda kalırsa kaldığı yerden devam eder, tekrar çalışınca kopya üretmez.
- Alan adı, yedek ve yönetici erişimi satıcıda kalır; Codela'dan ayrılmak satışı durdurmaz.
- Kartla ödeme Codela'nın kendi modülüyle, mağazanın kendi iyzico ya da PayTR hesabına bağlanır (P1-53, resmî modül kararının yerine geçti); ödeme anahtarları yalnız mağaza ayarında durur.
- "Yapıldı", "test edildi", "codela.dev'e dağıtıldı" ve "yayımlandı" ayrı durumlardır.

## Ticari kararlar

Depo herkese açık. Fiyat, hosting maliyeti, sözleşme ve müşteri bilgisi depoya yazılmaz; Muhammet'in özel belgelerinde tutulur. Depoya yalnız kararın teknik sonucu yazılır (ör. "P2'de müşteriye ait hosting hesabı kullanılır").

## Önceki 102 kartlık plan

14 Aralık 2026 tarihli 2.1 yol haritası (v2.1, 17 aşama, 102 kart) bu planla değiştirildi. Kabul alan 16 kartın kanıtları depo dışındaki devir arşivinde duruyor; yeniden yapılmaz. Eski kartlar aşağıdaki gibi eşlendi.

| Eski kart | Durumu | Yeni yeri |
| --- | --- | --- |
| A01–A06 | Kabul edildi (envanter, ölçüm, kapsam) | Arşiv; A05 yayın incelemesi P3-5 için girdi |
| B01 | Kabul edildi (yerel kanıt) | P3-3 için girdi |
| B02 | Açık | P1-1 |
| B03, B04 | Hazırlık belgesi | P3-3, P3-5 |
| B06, C05, C06 | Statik HTML prototip, kabul sayılmadı | P1-5a için tasarım girdisi |
| C01–C03 | Kabul edildi (depo dışı Python/SQLite prototip) | P1-2 için tasarım girdisi; gerçek temel mevcut tema demo kurucusu |
| R01 | Kabul edildi (sentetik Brain örneği) | P1-5a "öncelikler" alanı için girdi; ajanlar P3-6 |
| G02 | Kabul edildi (77 sepet beklentisi) | P1-3 test verisi |
| N01–N04 | Kabul edildi (hosting belge incelemesi) | P0-1 karar girdisi; P3-2 |
| F01 | Prototip, kabul yok | P1-5a için girdi |
| IC-01, IC-02 | Çalıştırılamadı | Kapandı; yerine gerçek WordPress CI |
| K02 hazırlığı | Ertelendi | P2-1 |
| SVN yazma koruması tasarım eki | Tasarım | P3-5 |
| C04, D01–D06, F02–F06, G01, G03–G06, H01–H06 | Başlamadı | P1 görevlerine dağıtıldı |
| E, J, K, L, M, N05–N06, P, R02–R06, S, V | Başlamadı | P2 veya P3 görevlerine dağıtıldı ya da ertelendi |
