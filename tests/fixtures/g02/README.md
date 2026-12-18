# G02 sepet beklentileri (P1-3 test verisi)

Bu iki dosya G02 teslimidir (15 Aralık 2026, plan `04e20b1b60cd81ad`, katalog Ev ve Dekorasyon 1.0.0, karşılaştırma `G02-1.0.0-72bc700728250547`). Değiştirilmeden saklanır; [sepet doğruluğu testi](../../../tools/test-cart-accuracy.cjs) SHA-256 değerlerini denetler.

| Dosya | SHA-256 |
|---|---|
| `G02_katalog_1.0.0_72bc700728250547.csv` | `b77f3b30a9160da320b8779fe77f480f4e239530226a61f42c89eba2b82ff163` |
| `G02_sepet_beklentileri_1.0.0_72bc700728250547.csv` | `3df897acc522ad3c2b2b1cde4266591f3a55b5b82a6ad2687341b42101e4adda` |

- Katalog: demo verisindeki 11 fiyat seçeneği (U01–U11), kuruş cinsinden.
- Sepetler: 11 tekli ve 66 ikili (11'i aynı ürünün iki adedi), toplam 77 benzersiz sepet; yalnız ürün toplamı. Q03 ve Q59 "KRİTİK" işaretlidir.
- Biçim: UTF-8 BOM, noktalı virgül ayracı.

Demo ürün fiyatı değişirse bu dosyalar düzenlenmez: yeni katalog sürümü ve yeni parmak izli dosyalar üretilir, eskileri korunur. Test, mağazadaki fiyat katalogla aynı değilse bunu söyleyerek durur.

Kasa kuralları (1.500 TL ücretsiz kargo eşiği, 129 TL kargo, 100 TL sepet kuponu) ve üç durum testin kendisindedir; ayrıntı [kurulum tarifi belgesinde](../../../docs/kurulum-tarifi.md#sepet-doğruluğu-testi-p1-3).
