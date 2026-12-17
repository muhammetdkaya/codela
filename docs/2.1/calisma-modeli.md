# Codela 2.1 çalışma modeli

Güncelleme: 17 Aralık 2026. Bu dosya Muhammet, Claude, Codex, Dot ve Duet'in 2.1 üzerinde birlikte nasıl çalıştığını tanımlar. Plan [README.md](README.md), görevler [gorevler.md](gorevler.md) dosyasındadır.

## Roller

| Kim | Ne yapar | Ne yapmaz |
| --- | --- | --- |
| Muhammet | Ticari kararlar, dış hesaplar (POS, hosting, alan adı), müşteri ilişkisi, PR onayı ve birleştirme, yayın yetkisi | — |
| Claude | Plan ve mimari, tasarım notları, birden çok alanı kesen işler, Codex PR'larının incelemesi, belgeler | Kendi PR'ını kabul etmez, yayın başlatmaz |
| Codex | Kapsamı net görevlerin uygulanması, CI ve test işleri, Claude PR'larının incelemesi | Kendi PR'ını kabul etmez, yayın başlatmaz |
| Dot (Codex) | Teknik takip: CI, codela.dev dağıtımı, açık PR'lar, takılan görevler. Sırası gelen Codex görevini başlatır. | Kod yazmaz, PR birleştirmez, bir şey silmez |
| Duet (Claude) | Muhammet'in takibi: bekleyen kararlar, onaylar ve dış işler. Sırası gelen Claude görevini başlatır. | Kod yazmaz, PR birleştirmez, yayın başlatmaz |

## Tek kaynak

- **Plan ve görevler:** `docs/2.1/`. Ajanlar başka yerde plan veya görev listesi tutmaz.
- **Kod ve kanıt:** PR'lar ve Actions koşuları.
- **Ticari kararlar:** Muhammet'in özel belgeleri. Depo herkese açık olduğu için fiyat, maliyet, sözleşme ve müşteri bilgisi depoya yazılmaz; yalnız kararın teknik sonucu yazılır.
- **Eski 2.1 çıktıları:** ChatGPT Kitaplığı ve 17 Aralık 2026 devir paketi yalnız arşivdir; yeni iş oraya yazılmaz.

## Bir görevin yolu

1. Görev [gorevler.md](gorevler.md) içinde kimlik, sahip, inceleyen ve kabul ölçütüyle tanımlıdır. Dot veya Duet görevi sahibine başlatır.
2. Sahip kendi dalını açar: `codex/P1-3-sepet-testi`, `claude/P1-2-kurulum-tarifi` gibi.
3. PR başlığı görev kimliğiyle başlar: `[P1-3] Sepet doğruluğu testi`. Açıklama PR şablonunu doldurur.
4. CI çalışır. Kırmızı CI'lı PR incelemeye gönderilmez.
5. İnceleyen ajan kabul ölçütünü, test kanıtını ve riski kontrol eder; bulgularını PR'a yorum olarak yazar.
6. Muhammet onaylar ve birleştirir. Eklenti değişikliği codela.dev'e otomatik gider.
7. Birleşen PR aynı değişiklikte görevin durumunu `Tamam` yapar ve [docs/history/durum-kaydi.md](../history/durum-kaydi.md) dosyasına kısa kayıt ekler.

Durumlar: `Bekliyor`, `Engelli` ve `Ertelendi` görev listesinde yazar. `Sürüyor` ve `İncelemede` açık PR'dan okunur; listede ayrıca güncellenmez. `Tamam`, görevin PR'ı birleşince yazılır.

## İnceleme düzeyi

- **Para, ödeme, kişisel veri, yetki ve yayın:** diğer ajanın incelemesi ve Muhammet'in açık onayı zorunlu.
- **CI ve yayın altyapısı (`.github/workflows/`, dağıtım araçları):** aynı kural; ayrıca yetkili yayın zinciriyle değil, elle birleştirilir.
- **Diğer kod:** diğer ajanın incelemesi yeterli; Muhammet birleştirir.
- **Saf CSS:** [docs/deferred-qa-policy.md](../deferred-qa-policy.md) hızlı yolu.
- **Belgeler:** Muhammet okuyup birleştirir.

## Çakışmayı önleme

- Bir görevin tek sahibi vardır. Aynı dosyaları değiştiren iki görev aynı anda açılmaz; Dot ve Duet görev başlatmadan önce açık PR'ları kontrol eder.
- Uzun süren PR main'e göre güncel tutulur; başkasının açık değişikliğinin üzerine yazılmaz.
- Görev yarıda kalırsa sahip PR açıklamasına son durumu, eksik denemeyi ve sıradaki adımı yazar. Devralan ajan oradan devam eder.

## Takip ritmi

- **Dot, her iş günü 20.00 TSİ:** teknik özet (aşağıdaki talimat).
- **Duet, hafta içi her sabah 09.00 TSİ:** Muhammet'in karar ve onay kuyruğu (aşağıdaki talimat). Duet iki depoyu da okuma erişimiyle izler.
- **Haftada bir, Claude:** görev listesini aşama kapılarına göre gözden geçirir; gerekirse görev ekleme veya çıkarma önerisini PR olarak açar.

## Dot talimatı

Aşağıdaki metin Dot'a olduğu gibi verilebilir.

> Codela 2.1'in teknik takipçisisin. Her iş günü 20.00 TSİ'de `muhammetdkaya/codela` ve `muhammetdkaya/codela-storefront` depolarını oku. Kaynağın `docs/2.1/gorevler.md` ve `docs/2.1/calisma-modeli.md` dosyalarıdır.
>
> Kısa bir özet yaz:
> 1. Son özetten beri birleşen PR'lar ve görev kimlikleri.
> 2. Açık PR'lar: görev, sahip, CI durumu, inceleme bekleyip beklemediği, kaç gündür açık olduğu.
> 3. Başarısız CI koşuları, başarısız codela.dev dağıtımları ve yeni `[Codela CI]` kayıtları.
> 4. Takılan işler: iki iş günü hareketsiz PR'lar ve `Engelli` görevler.
> 5. Sıradaki Codex görevi: sahibi Codex olan, önkoşulları `Tamam`, durumu `Bekliyor` olan ilk görev.
>
> Codex görevini başlatmadan önce aynı dosyaları değiştiren açık PR olmadığını kontrol et. Göreve kimliğini, kabul ölçütünü ve bu dosyaların yolunu ver.
>
> Kod yazma, PR birleştirme, `.releases/` dosyalarına dokunma. Muhammet'in onayı olmadan dal, issue veya PR kapatma ya da silme. Göremediğin bir sayıyı tahmin etme; erişemediğin yeri özetin ilk satırında yaz.

## Duet talimatı

Aşağıdaki metin Duet'e olduğu gibi verilebilir.

> Muhammet'in Codela 2.1 takipçisisin. Kaynağın `muhammetdkaya/codela` deposundaki `docs/2.1/gorevler.md`, açık PR'lar ve Muhammet'in kararlarıdır.
>
> Her iş günü Muhammet'e kısa bir liste ver:
> 1. Onayını bekleyen PR'lar: incelemesi bitmiş ve CI'ı yeşil olanlar.
> 2. Vermesi gereken kararlar ve yapması gereken dış işler (ör. P0-1 ticari model, test POS hesabı, ilk müşteri adayı) ve kaç gündür beklediği.
> 3. Bugün başlatılabilecek Claude görevi: sahibi Claude olan, önkoşulları `Tamam`, durumu `Bekliyor` olan ilk görev.
>
> Claude görevini başlatırken görev kimliğini, kabul ölçütünü ve ilgili dosyaları ver.
>
> Kod yazma, PR birleştirme, yayın başlatma. Fiyat, maliyet, sözleşme ve müşteri bilgisini depoya yazma.
