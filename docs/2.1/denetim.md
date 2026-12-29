# Mağaza ve Merkez denetimi · 29 Aralık 2026

P1-76. **Müşteri sürümü için hazır kararı verilmedi.** Yerel deneme mağazasında yapay ürünler, hesaplar ve siparişler kullanıldı. Dış firmaların yanıtları benzetildi. Düzeltmelerin önceki kodla başarısız olan kontrolleri değişikliklerden sonra geçti. [Dağıtım kayıtları](../history/durum-kaydi.md) müşteri sürümünden ayrıdır.

Yerel WordPress ve WooCommerce kurulumu için `tools/yerel/kur.sh`, panel ve Merkez için `tools/yerel/testler.sh` kullanıldı. Son toplu çalıştırmada 37 test grubu geçti. Ayrı deneme mağazası çalıştırmasında 544 kontrol, sepet karşılaştırmasında 231 sonuç geçti. Ek tarayıcı denemeleri aşağıda belirtilmiştir.

## 1. Para

**Bakıldı.** Kart bildirimlerinde tekrar, tutar, para birimi ve bekleyen ödeme durumları denendi. Tek çekimde fazladan bir kuruş taksit farkı sayılabiliyordu. PayTR sayfası açıldıktan sonra para birimi değişen sipariş de ilerleyebiliyordu. İki durumda da işlem incelemeye ayrıldı (P1-74, 150 kontrol). Panelden satışta görülen toplam ile yeni toplam bir kuruş farklıysa artık sipariş oluşmuyor (P1-75, 56 kontrol). Kısmi iadelerin toplamı, kuponla sepet kuralı, KDV, yuvarlama ve yanıtı kaybolan fatura tekrarları yerel testlerde denendi. İki örnek sepette kupondan sonra ücretsiz kargo eşiği kaybediliyor. Karşılaştırma beklenen sonuçla eşleşti. P1-85 kapsamında sepet kuralının 48 denetimi geçti. Yalnız bir uygun ürün eksikken görünen satırın kazanılan indirime dönüşmesi iki sepet düzeninde kontrol edildi.

**Bakılmadı.** Gerçek tahsilat, banka dönüşü, kart ekranını kapatan müşterinin gerçek sağlayıcıdaki sonucu, gerçek para iadesi ve resmî fatura.

## 2. Yetki ve kişisel veri

**Bakıldı.** Ekip sınırları, Merkez'den tek kullanımlık geçiş, başka mağazaya geçememe, ziyaretçinin sipariş verememesi ve destek fotoğrafı kontrolleri denendi. Stok bekleme kayıtlarında kişisel veri araçları var. Ziyaret tablosu günlük takma kimlik kullanıyor ve geçmiş günleri sayılara dönüştürüyor. E-posta ile sorgulanacak bir hesap alanı yok. Panel geçmişinde eksik olan hesap bağı dışa aktarımı ve anonimleştirme eklendi. Panel kapalıyken, yinelenen istekte ve Brain kayıtları yanında denendi (P1-77).

**Bakılmadı.** Müşteri sunucusunun dosya çalıştırma ayarları, her hosting düzeninde yükleme dizininin davranışı ve hukuki uygunluk değerlendirmesi. Ziyaret sayılarının incelenmesi hukuki onay anlamına gelmez.

## 3. Yayınlanan sürümden güncelleme

**Bakıldı.** Yayınlanan eklenti 1.2.67 ve tema 0.1.467 ile geliştirme kopyalarının dört eşleşmesi denendi. Altı etkin modül ve izlenen ayarlar korundu. Panel kapalı kaldı. Kayıtlı adresi olmayan üyenin siparişi eski eklentiyle iki temada da tamamlanamadı. Güncel eklentiyle iki temada da tamamlandı. Önceden düzeltilmiş bu sorunun müşteri sürümüne henüz gitmediği doğrulandı.

**Bakılmadı.** Gerçek müşteri veritabanları ve üçüncü taraf eklentilerin tüm birleşimleri.

## 4. Stok

**Bakıldı.** Panelden satış, düzenleme, iptal, parçalı gönderim, stok bekleme ve benzetilmiş pazaryeri siparişleri kontrol edildi. Yerel denemede satış stoktan bir kez düştü. İptal ve tekrar denemelerinde ikinci hareket gözlenmedi.

**Bakılmadı.** Gerçek iki pazaryerinde eş zamanlı satış ve taşıyıcıdan geç gelen durum değişikliği.

## 5. Ödeme ve sipariş sayfası

**Bakıldı.** Bireysel ve şirket siparişi, farklı teslimat ilçesi, mağazadan teslim, hizmet, dosya, bedenli ürün ve kuponla oluşan WooCommerce kayıtları okundu. Güvenli kimlik kaydı hazır olmadığında işlem durdu. Deneme ortamı hazırlandığında şirket bilgisi kaydedildi. WooCommerce fatura unvanının boş kalması düzeltildi (P1-80). Müşteri hesabından başarısız siparişin ödeme ekranı açıldı, kargo bağlantısındaki deneme numarası kontrol edildi. Bir ürün için iade talebi oluşturuldu ve kaydı okundu.

**Bakılmadı.** Gerçek kart reddi sonrası yeniden tahsilat, kargo firmasının takip sayfası ve iadenin banka hesabına ulaşması.

## 6. Brain'in gece işi

**Bakıldı.** 5.000 ürünlü yerel mağazada 120 yapay JPEG ve PNG yaklaşık 18 saniyede işlendi. 600 fotoğraf denemesinde beş tur toplam yaklaşık 89 saniye sürdü. En yüksek PHP bellek kullanımı yaklaşık 65 MB oldu. Planlanan devam noktaları beklemeden çalıştırıldı. Geri alma sonrası 600 fotoğrafın açıklamaları, kayıtlı boyutları ve eski dosyaların varlığı kontrol edildi.

**Bakılmadı.** Gerçek gece zamanlayıcısı, farklı sunucu kotaları, her görsel biçimi ve dosyaların bayt düzeyinde karşılaştırması.

## 7. Büyük mağaza

**Bakıldı.** Yapay 5.000 ürün ve 20.000 tek ürünlü siparişle yerel sunucu süreleri ölçüldü. Özet ilk istekte 768 ms, tekrarda 41–50 ms sürdü. Raporlar ilk istekte 1.141 ms, tekrarda 42–44 ms sürdü. Hunide günlük toplamlardan okuma 31–37 ms sürdü. Brain üç tam adı da binlerce benzer sonuç arasından ayıramıyordu. Tam ad eşleşmesini öne alan düzeltmeyle üçü de bulundu (8–39 ms, P1-78).

**Bakılmadı.** Eş zamanlı kullanıcı yükü, gerçek müşteri ağı ve canlı sunucu süreleri. Süreler bir performans garantisi sağlamaz.

## 8. Erişilebilirlik

**Bakıldı.** Sekiz panel yolunda 320, 393 ve 1280 pikselde kök yazı boyutu iki katına çıkarıldı. Klavye geçişleri, erişilebilir adlar ve tarayıcının sunduğu değerler incelendi. Özet grafiği küçük telefonda altı piksel taşıyordu. Klavye odağı görünmüyor, odak çıkınca eski satış değeri okunabiliyordu. Düzeltme beş genişlikte normal ve büyütülmüş yazıyla geçti. Özet ile günlük rapor açık ve koyu görünümde de kontrol edildi (P1-84, `tools/yerel/test-grafik.py`).

**Bakılmadı.** Fiziksel cihazda VoiceOver ve TalkBack, sistem yazı boyutu ve tüm ekranlarda kesintisiz klavye kullanımı.

## 9. Onaylı tasarımla karşılaştırma

**Bakıldı.** Onaylı tasarım tarayıcıda açıldı. Karşılaştırmanın 46 mevcut satırı için panel, Merkez, mağaza, modül kodu ve kabul testleri kullanıldı. Panelde 39 yol açıldı. Kapalı modüllerin etkisi ayrıca incelendi. Kapalı satıcı ayarına eski bağlantıdan girince oluşan boş ekran düzeltildi (P1-79).

- Sipariş tutarı değiştiğinde iade işlemi var. Ödenmiş siparişe sonradan fark tahsilatı için ayrı bir akış bulunamadı.
- Satıcının deneme siparişi kuralı var. Ziyaretçinin ödeme yapamadığı denendi.
- Yeniden ödeme, kargo takibi ve iade talebi için 5. maddedeki müşteri hesabı denemesi yapıldı. Özelleştirilmiş kart reddi ekranının tüm adımları doğrulanmadı.
- İzin kaydı için bağlantı noktası var. Bağımsız İYS aktarımı bulunamadı.

**Bakılmadı.** Her satırdaki her düğme elle denenmedi. Telefon bildirimi, mikrofon, gerçek firma bağlantıları ve cihaz izinlerinin tamamı doğrulanmadı. Prototip ile karşılaştırma dosyaları depoya eklenmedi.
