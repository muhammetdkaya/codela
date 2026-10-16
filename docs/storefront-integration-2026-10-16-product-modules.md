# Storefront 0.1.98 — gerçek ürün modülleri kabulü

16 Ekim 2026. Kaynak e9ea84afba345be111597ae3101eebaab1ab5d74; gerçek CI paket SHA256 8866f5171ba0ad964d9e94d5c961c9dfcf7e599275b4a2cbe11a24a6460a7569. Tema CI+gerçek FTP 38844898361 başarılı. Codela eklentisi 1.1.1 runtime değişmedi; bu commit yalnız izole test/workflow/belge içerir, WordPress.org yayını değildir.

İzole loopback sitede önce mevcut iki WP/Woo nesli × Chromium/WebKit kabulü, sonra fiziksel ürünle gerçek altı modül testi çalışır: gerçek ziyaretçi ping'i, fiyat yanında urgency, native galeri dış çerçevesine taşınan tek visitor host, teslimat, tam içerik genişliğinde shipping track, trust'ın bilgi bölümlerinin altında olması, native WhatsApp ve isteğe bağlı floating IconButton; yedi default CSS handle'ının yalnız ürün sayfasında kalkması. Store API miktarı 1→2 ile gerçek $20→$40/$100 shipping ilerlemesi, native review/keyboard/hash ve kapalı modüllerde markup olmaması da sınanır. Sepet default shipping CSS'i ayrıca korunur.

Bu aşamada matris sonucu henüz yoktur. Test sonuçlarını final workflow kayıtları ve JSON çıktılarıyla tamamla; sentetik tema testlerini gerçek WP/Woo kabulü diye yazma. Canlıda kapalı modüller zorla açılmadı veya örnek değerlerle doldurulmadı.

Önceki0.1.97 matris38779779538 attempt2 ve performance38780472484 sonradan başarıyla kapandı; bu kanıtlar98'e mal edilmez.
