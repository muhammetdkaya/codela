# Codela Commerce Toolkit — ajan çalışma kuralları

Bu dosya bu depoda çalışan tüm ajanlar (Codex, Claude ve diğerleri) içindir. Yalnız güncel ve kalıcı kuralları içerir. Tarihli sürüm, doğrulama ve yayın kayıtları [docs/history/durum-kaydi.md](docs/history/durum-kaydi.md) dosyasındadır; 17 Aralık 2026 öncesindeki AGENTS.md içeriği de orada değiştirilmeden saklanır. Kullanıcının güncel talimatı her zaman önceliklidir.

## Başlarken

1. Bu dosyayı ve yapacağın işle ilgili belgeyi oku. 2.1 işlerinde önce [docs/2.1/README.md](docs/2.1/README.md), [docs/2.1/gorevler.md](docs/2.1/gorevler.md) ve [docs/2.1/calisma-modeli.md](docs/2.1/calisma-modeli.md) okunur; görev kimliği olmayan 2.1 işi başlatılmaz. İşi devralan ajan [docs/2.1/devir.md](docs/2.1/devir.md) dosyasını da okur.
2. Güncel main'i, açık PR'ları ve ilgili kodu incele. Belgelerdeki tarihli durumun hâlâ geçerli olduğunu doğrula; tamamlanmış işi yeniden yapma, başkasının açık değişikliğinin üzerine yazma.
3. Kullanıcıdan burada kayıtlı tercihleri yeniden anlatmasını isteme.

## Depo haritası

- `codela-commerce-toolkit/` — herkese açık eklenti kaynağı. WordPress.org ve GitHub paketleri yalnız buradan üretilir.
- `codela-merkez/` — codela.dev'in kendi eklentisi: Codela Merkez ve deneme mağazaları. Müşteri paketlerine girmez; ayrıntı: [docs/2.1/merkez.md](docs/2.1/merkez.md).
- `private-modules/` — yalnız codela.dev'e dağıtılan sahip modülleri (`customer-acquisition`). Paketlere girmez; ayrıntı: [docs/private-module-distribution.md](docs/private-module-distribution.md).
- `codela-commerce-toolkit/includes/theme-support.php` — tema köprüsü.
- `codela-commerce-toolkit/theme-package/codela-storefront/` — dondurulmuş 0.1.1 ilk kurulum yedeği; yeni tema değişikliklerini buraya yazma.
- `tools/`, `tests/`, `scripts/` — test, paket ve dağıtım araçları. `.github/workflows/` — CI, dağıtım ve yayın.
- `codela-commerce-toolkit/store-app/` ve `includes/store-app*.php` — mağaza sahibinin `/panel/` uygulaması; ayrıntı: [docs/2.1/magaza-uygulamasi.md](docs/2.1/magaza-uygulamasi.md).
- `codela-commerce-toolkit/modules/` — açılıp kapanan modüller. Dış firmaya bağlanan her şey (kargo, fatura, pazaryeri, reklam, SMS, ödeme) kendi modülünde durur, panelin çekirdeğine yazılmaz; düzen: [docs/2.1/magaza-uygulamasi.md](docs/2.1/magaza-uygulamasi.md) "Eklenti düzeni".
- `scripts/codela-kur.sh` ve `codela-commerce-toolkit/includes/store-setup.php` — mağaza kurulum tarifi (`wp codela kurulum`); ayrıntı: [docs/kurulum-tarifi.md](docs/kurulum-tarifi.md).
- `.releases/` — yayın talepleri (aşağıya bak). `docs/` — teknik belgeler.

İlgili depolar: güncel tema kaynağı `muhammetdkaya/codela-storefront` (`theme/codela-storefront/`). `muhammetdkaya/codela-site` tanıtım sitesidir; mağaza temasıyla karıştırma.

## Ortamlar, görünürlük ve dağıtım (17 Aralık 2026 kararı)

- İki depo GitHub kullanım limitleri nedeniyle bilinçli olarak herkese açıktır. `private-modules/` dahil her şey herkesçe okunabilir. Sır, parola, kişisel veri veya müşteri verisi commit etme; FTP bilgileri yalnız GitHub Secrets'tadır.
- codela.dev test ortamı olarak kullanılır; geliştirme sırasında bozulması kabul edilebilir. Eklenti dosyaları main'e girince `deploy-codela-dev.yml` otomatik olarak codela.dev'e dağıtır. Ayrıntı: [docs/codela-dev-deployment.md](docs/codela-dev-deployment.md).
- Müşteri sitelerine giden kanallar ayrıdır ve yalnız `.releases/` dosyalarındaki açık taleple ilerler: `.releases/github.json` GitHub Release'i, `.releases/wordpress-org*.json` dosyaları WordPress.org/SVN yayınını tetikler. Bu dosyaları yalnız kullanıcının açık talebiyle değiştir. WordPress.org güncellemesi 2.1 tamamlandığında yapılacak.
- codela.dev dağıtımı, GitHub Release, kararlı tema beslemesi, müşteri sitesine kurulum ve WordPress.org yayını ayrı durumlardır; birini diğerinin yerine sayma.

## Değişiklik akışı

- Her iş ayrı dalda yapılır: `claude/<konu>`, `codex/<konu>` gibi. Bir iş tek ajana atanır; aynı dosyaları eşzamanlı değiştiren iki iş açma.
- Muhammet'in 17 Aralık 2026 kararı: ajanlar işlerini Muhammet'in onayına getirmez. İş dalda yapılır; testler geçince sahip ajan main'e kendisi birleştirir. main'e giren değişiklik codela.dev'e gider; codela.dev test ortamıdır, bozulursa ileri düzeltilir. Muhammet'in açık onayı yalnız müşteri kanalları (`.releases/`, `/codela-publish`, kararlı tema beslemesi, WordPress.org), gerçek para ve müşteri verisi, ticari ve hukuki kararlar ve toplu silme için gerekir. Ayrıntı: [docs/2.1/calisma-modeli.md](docs/2.1/calisma-modeli.md). Mevcut çalışma zamanı CSS dosyalarındaki saf CSS değişiklikleri için [docs/deferred-qa-policy.md](docs/deferred-qa-policy.md) içindeki hızlı yol geçerlidir.
- Hiçbir iş diğer ajanın incelemesini beklemez (Muhammet, 27 Aralık 2026). Para, ödeme, kişisel veri ve yetki kodunda sahip ajan kendi değişikliğini birleşmeden önce ikinci kez, açık arayan gözle okur ve yetki denetimini otomatik teste yazar. Diğer ajanın bulgusu gelirse yeni bir düzeltmeyle çözülür.
- Yetkili yayın zinciri: kullanıcı yayını yetkilendirdiğinde depo sahibi hesabı PR'a `/codela-publish HEAD_SHA BASE_SHA VERSION` yazar. Ayrıntı: [docs/automatic-release.md](docs/automatic-release.md). CI/yayın güvenlik altyapısı değişiklikleri yetkili yayın zinciriyle otomatik yayınlanmaz; ajan, birleştirmeden önce `tests/codela-release-chain.py` ve `tests/codela-ci-feedback.py` sözleşme testlerini çalıştırır.
- CI hatasında `Codela CI failure feedback` tarafından açılan `[Codela CI]` Issue kaydını ve Actions loglarını incele. Test veya güvenlik kontrollerini atlama. FTP/release hatasında mevcut dağıtım ve checksum durumunu doğrulamadan tekrar yayınlama. Aynı run için ayrı Issue açma.
- Ertelenmiş toplu QA: saf CSS canlı yayınlarında uygulama testi beklenmez; PHP/JS/güvenlik ve altyapı testleri korunur. Canlı dağıtıma `[skip ci]` ekleme.

## Sürüm ve kayıt kuralları

- Gerçek sürüm yükseltmesinde eklenti başlığındaki `Version`, `CODELA_VERSION` ve readme `Stable tag` birlikte güncellenir.
- Yalnız belge değişikliği için sürüm artırma veya yayın başlatma. Kayıtlar yeni bir yayın yetkisi vermez.
- Her anlamlı çalışma veya sürüm sonunda [docs/history/durum-kaydi.md](docs/history/durum-kaydi.md) dosyasının en üstüne kısa kayıt ekle: tarih; bileşen ve eski → yeni sürüm (eklenti ve tema ayrı); biten işler; yapılan ve yapılmayan doğrulamalar; yayın durumu ve kanıtı (commit, Actions koşusu); kalanlar; sıradaki iş.
- Yalnız doğrulanmış bilgiyi yaz. "Yapıldı", "test edildi", "codela.dev'e dağıtıldı" ve "yayımlandı" ayrı durumlardır; bekleyen veya başarısız işi başarılı gösterme. SHA veya dağıtım sonucu sonradan belli olursa ayrı bir belge commit'iyle tamamla.
- AGENTS.md'ye tarihli durum kaydı ekleme; yalnız kalıcı kural değişince güncelle.

## Roller

- Muhammet (depo sahibi): ürün kararları, yayın onayı ve gerçek müşteri sınırları.
- Claude ve Codex: görevleri uygular, testleri geçen kendi işlerini main'e birleştirir; birbirinin işini beklemeden inceleyebilir. Ayrıntılı iş bölümü: [docs/2.1/calisma-modeli.md](docs/2.1/calisma-modeli.md).
- Dot (Codex): bakım, hata ve teknik takip. Deferred QA özetini, CI'ı, codela.dev dağıtımlarını ve açık PR'ları izler; sırası gelen Codex görevini başlatır. Sayıları sıfırlamaz veya uydurmaz; kod yazmaz, PR birleştirmez.
- Duet (Claude): Muhammet'in bekleyen karar ve onaylarını izler; sırası gelen Claude görevini başlatır. Kod yazmaz, PR birleştirmez.
- Ulak: uzman ajan görevlerini tetikler, takip eder, sonuçları ve onay isteklerini bildirir; araştırma veya geliştirme yapmaz. Doğrudan Ulak entegrasyonu henüz uygulanmış sayılmaz.
- Müşteri Kazanımı yalnız dış araştırmadan gelen onaylı adayları alır. Eski keşif ve sağlayıcılar #171 ile kaldırıldı; geri getirme. Sözleşme: [docs/growth-experimental.md](docs/growth-experimental.md).
- Frontend Brain ve ana sayfa kaydırması kullanıcı tarafından tamamlandı; yeni talep olmadan açık iş sayılmaz.

## Tema köprüsü

- Tema Codela eklentisine bağımlıdır; eklenti temadan bağımsız çalışır.
- Tema ayarları mevcut Codela ayar sayfasında yönetilir; ortak görünüm ayarlarını yeniden oluşturma.
- Tema yükleme, güncelleme, indirme ve etkinleştirme Codela panelindedir; panelde yükleme otomatik etkinleştirme değildir. İstisna: kurulum tarifi (`wp codela kurulum`) açıkça çalıştırıldığında Storefront'u kurar ve etkinleştirir; etkin tema WordPress'in varsayılan teması değilse `--tema-degistir` olmadan durur.
- Temanın kalıcı ürün ve tasarım kararları `muhammetdkaya/codela-storefront` deposundaki AGENTS.md dosyasında ("Tema için kalıcı ürün kararları") tutulur. Bu depoda kopyası tutulmaz; eski kopya güncel kararlarla çelişiyordu.
