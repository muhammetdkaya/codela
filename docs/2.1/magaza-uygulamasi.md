# Mağaza uygulaması (P1-9)

Güncelleme: 27 Aralık 2026. Mağaza sahibinin siparişlerini ve ürünlerini WordPress yönetimine girmeden, sitenin kendi adresinde (`/panel/`) yönettiği ekranlar. Bu not [Mağazam paneli tasarım notunun](magazam-paneli.md) "ayrı bir ön yüz uygulaması kurulmaz" ve "listeler yeniden yazılmaz" kararlarının yerini alır (Muhammet, 18–20 ve 27 Aralık 2026). Rol, yetki ve wp-admin ekranlarıyla ilgili bölümleri geçerlidir.

## Kararlar

1. **Tasarımın ölçüsü 2.1 panel prototipidir (0.1.73).** Header ve alt menü Storefront temasınınkidir: aynı cam yüzey, ölçü, hareket ve sınıf adları. Temadaki bir görünüm değişikliği `store-app/assets/shell.css` ve `dock.js` dosyalarına da işlenir.
2. **Kapalı gelir.** Codela › Genel › "Mağaza uygulaması (Önizleme)" ile açılır. Kapalıyken adres, veri kapıları ve yönlendirme yoktur; wp-admin'deki Mağazam aynen çalışır. Müşteri mağazalarında kendiliğinden açılmaz.
3. **İkinci bir kayıt tutulmaz.** Ürün, sipariş, stok ve fiyat WooCommerce'indir. Her değişiklik WooCommerce nesneleriyle ya da işin sahibi modülle (kargo takibi) yapılır; e-posta, stok ve kancalar wp-admin'deki gibi çalışır. Fiyat okuma wp-admin formuyla aynıdır (`StorePanel::parse_price`).
4. **Temadan bağımsızdır.** Sayfa `wp_head()` çağırmaz; tema ve diğer eklentiler panele karışmaz.
5. **Sipariş yalnız sıradaki adıma geçer.** Adımı sunucu hesaplar (`next_step`). İstek, ekranda görülen durumu da gönderir; sipariş o sırada değiştiyse işlem yapılmaz, güncel hali açılır.
6. **Ödenmiş sipariş buradan iptal edilmez.** Para iadesi şimdilik WooCommerce'in sipariş sayfasındadır.
7. **Yazılar Türkçedir.** Uygulamanın dili JavaScript dosyalarındadır; sunucu yalnız kısa hata kodu döner.

## Dosyalar

| Dosya | İş |
|---|---|
| `includes/store-app.php` | Adres, giriş ve yetki, sayfanın ilk verisi |
| `includes/store-app-api.php` | `codela/v1/panel/*` veri kapıları |
| `store-app/shell.php` | Sayfanın kendisi: header, menüler, zemin |
| `store-app/assets/app.js` | Hangi adres hangi sayfa, geçişler, dokunuşlar |
| `store-app/assets/{home,orders,products}.js` | Ekranlar |
| `store-app/assets/{ui,api,icons,dock}.js` | Ortak bileşenler, istekler, simgeler, alt menü |
| `store-app/assets/{shell,app}.css` | Temadan gelen çubuklar; uygulamanın kendi görünümü |

Derleme adımı ve dış kütüphane yoktur. Inter yazı tipi pakettedir (`store-app/NOTICE.txt`).

## Yetki

Her veri kapısı önce `codela_manage_store`, sonra kaydın kendi WooCommerce yetkisini ister (`edit_shop_orders`, `edit_products`, `publish_products`, `upload_files`); tek kayıtta ayrıca o kaydı düzenleme yetkisine bakılır. İstekler oturum çerezi ve WordPress REST jetonu ister. Sayfa önbelleğe alınmaz ve aranmaz. Tam sayfa önbelleği kullanan sunucularda `/panel/` hariç tutulmalıdır.

## İlk parça ve sonrası

| Parça | Kapsam | Durum |
|---|---|---|
| 1 | Panel, Siparişler, Ürünler | Dalda; bu görev |
| 2 | Vitrin, Ayarlar, Mesajlar, Müşteriler, Raporlar, Kampanyalar, Modüller | Sırada. O zamana kadar menüdeki Vitrin ve Ayarlar wp-admin'deki Mağazam sayfalarını açar |
| 3 | Codela Merkez: üyelik, deneme, alan adı, hosting | Hosting firmasının iznini bekler |

İlk parçada bilerek olmayanlar: Brain'le konuşma, bildirimler, iade, fatura, sipariş düzenleme, seçenek ekleme, mağazayla büyüyen menü. "Brain önerileri" şimdilik kurallıdır: hazırlanacak ve ödeme bekleyen siparişler, azalan ve tükenen stok.
