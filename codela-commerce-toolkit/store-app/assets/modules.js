/** Modüller: what the shop can do besides selling. Each is opened, looked at and switched on its own page. */
import { boot, post, remember, forget } from 'codela-panel/api';
import { icon, tap, val, group, toast } from 'codela-panel/ui';


/** Slug => name, one line for lists, icon, and what it does. A module without words here speaks with its own. */
const words = {
	growth: [ 'Satış araçları', 'Teslimat tahmini ve rozetler', 'zap', 'Ürün ve sepet sayfasına müşterinin kararını kolaylaştıran küçük bilgiler ekler.' ],
	'live-visitor': [ 'Canlı ziyaretçiler', 'Ürüne kaç kişi bakıyor', 'eye' ],
	'delivery-eta': [ 'Teslimat tahmini', 'Ne zaman kapıda olacağı', 'calendar' ],
	'urgency-badge': [ 'Aciliyet rozeti', 'Az kalan ürüne rozet', 'zap' ],
	'trust-badges': [ 'Güven rozetleri', 'Güvenli ödeme, iade, kargo', 'shield' ],
	'free-shipping-bar': [ 'Kargo ilerleme çubuğu', 'Ücretsiz kargoya kalan tutar', 'truck' ],
	'back-in-stock': [ 'Stok gelince haber', 'Müşteri tükenen ürünü bekler', 'bell' ],
	'visitor-count': [ 'Ziyaretçi sayacı', 'Kaç kişi girdi, kaçı aldı', 'people' ],
	'basket-rules': [ 'Sepet kuralları', '3 al 2 öde, kod istemez', 'cart' ],
	'whatsapp-button': [ 'WhatsApp düğmesi', 'Müşteri tek dokunuşla yazar', 'message' ],
	'cart-recovery': [ 'Sepet hatırlatma', 'Sepeti kalana mesaj', 'cart', 'Sepete ürün ekleyip ödemeyi bitirmeyen müşteriye hatırlatma e-postası gider.' ],
	'review-request': [ 'Yorum isteme', 'Siparişten sonra mesaj', 'star', 'Tamamlanan siparişten birkaç gün sonra müşteriden yorum ister.' ],
	'bank-transfer': [ 'Tahsilat', 'Havale bildirimi ve hatırlatma', 'inbox', 'Müşteri havale yaptığını bildirir, ödemesi gecikene hatırlatma gider.' ],
	'eft-notify': [ 'Havale bildirimi', 'Müşteri ödemesini bildirir', 'bank' ],
	'payment-reminder': [ 'Ödeme hatırlatma', 'Bekleyen havaleye mesaj', 'clock' ],
	taksit: [ 'Taksit', 'Taksit tablosu, banka oranları', 'card', 'Müşteri ürüne bakarken hangi kartla kaç taksit yapabileceğini görür. Oranları sen girersin, çekimi ödeme altyapın yapar.' ],
	checkout: [ 'Ödeme sayfası', 'Kartla ödeme, fatura bilgisi, adres', 'card', 'Ödemeyi adımlara böler, bireysel ve kurumsal fatura bilgisini sorar.' ],
	'checkout-pro': [ 'Adım adım ödeme', 'Adres defteri ve fatura alanları', 'list' ],
	'card-payment': [ 'Kartla ödeme', 'iyzico ya da PayTR hesabınla', 'card' ],
	address: [ 'İl, ilçe, mahalle', 'Adresi listeden seçtirir', 'map' ],
	'gift-wrap': [ 'Hediye paketi ve not', 'Müşteri ödeme sırasında ister', 'gift' ],
	finance: [ 'Fatura ve muhasebe', 'Fatura PDF, Excel, teklif', 'receipt', 'Faturayı siparişe eklersin, yalnız siparişin sahibi indirir. Siparişleri muhasebecin için Excel’e aktarır.' ],
	'invoice-pdf': [ 'Fatura PDF', 'Faturayı siparişe ekle', 'receipt' ],
	'e-invoice': [ 'e-Fatura', 'Faturayı siparişten kes', 'receipt' ],
	'accounting-export': [ 'Excel’e aktar', 'Siparişleri dosya olarak indir', 'doc' ],
	profit: [ 'Kârlılık', 'Giderler düşünce ne kaldı', 'bank' ],
	'quote-pdf': [ 'Teklif', 'Fiyat yerine teklif iste', 'tag' ],
	shipping: [ 'Kargo takibi', 'Takip, gecikme ve stok uyarısı', 'truck', 'Takip numarasını müşteriye gösterir, ilerlemeyen gönderiyi ve azalan stoku haber verir.' ],
	'cargo-tracking': [ 'Kargo takibi', 'Takip numarası ve mesajı', 'truck' ],
	'cargo-label': [ 'Kargo barkodu', 'Fiyatları karşılaştır, barkod çıkar', 'barcode' ],
	'store-pickup': [ 'Mağazadan teslim', 'Müşteri siparişini senden alır', 'store' ],
	'delay-monitor': [ 'Kargo gecikmesi', 'Geciken kargoda haber ver', 'clock' ],
	'stock-alert': [ 'Stok uyarıları', 'Azalınca sana haber ver', 'box' ],
	'marketplace-sync': [ 'CSV eşitleme', 'Tedarikçiden stok ve fiyat', 'refresh', 'Tedarikçinin dosyasını okur, eşleşen ürünlerin stok ve fiyatını günceller.' ],
	'product-import': [ 'Ürün getirme', 'Shopier ve Excel’den', 'download', 'Ürünler › Ürünlerini getir sayfasında başlar. Ürünler gelirken kendiliğinden açılır, bitince kapanır.' ],
	marketplaces: [ 'Pazaryerleri', 'Trendyol ve N11 siparişleri', 'store', 'Pazaryerindeki siparişlerin panele düşer, stok her yerde aynı kalır.' ],
	measurement: [ 'Reklam ve ölçüm', 'Google, Meta ve TikTok', 'monitor', 'Mağazanı kaç kişinin gezdiğini ve hangi reklamın sattığını görürsün. Ziyaretçi izin vermeden hiçbir şey sayılmaz.' ],
	notifications: [ 'Müşteri bildirimleri', 'WhatsApp, SMS, e-posta', 'bell', 'Siparişin durumu değişince müşteriye mesaj gider.' ],
	whatsapp: [ 'WhatsApp', 'WhatsApp Business hesabınla', 'message' ],
	sms: [ 'SMS', 'Kısa mesaj firmanla', 'sms' ],
	email: [ 'E-posta', 'E-postaların ulaştığını denetler', 'mail' ],
	helpdesk: [ 'Destek kutusu', 'Müşteri mesajı ve iade isteği', 'lifebuoy', 'Müşteri hesabından siparişiyle ilgili sana yazar, iade ve değişim ister. Hepsi menüde Mesajlar’da toplanır.' ],
	'store-appearance': [ 'Hesabım sayfası', 'Hesabım ve ürün galerisi', 'template', 'Müşterinin hesap sayfasını ve ürün fotoğraflarını sadeleştirir.' ],
	fraud: [ 'Sipariş koruması', 'Şüpheli siparişi ayırır', 'alert', 'Basit kurallarla riskli siparişi bulur ve sen bakana kadar bekletir.' ],
	kvkk: [ 'Yasal metinler', 'Sözleşme, KVKK, ileti izni', 'shield', 'Ödeme sayfasında satış sözleşmesini ve ön bilgilendirmeyi sorar, onayı saklar.' ],
	webhooks: [ 'Otomasyon', 'Sipariş olaylarını başka servise ilet', 'flow', 'Yeni sipariş veya durum değişikliğini bağlı servislere iletir.' ],
};
export const say = m => { const w = words[ m.slug ] || []; return { name: w[ 0 ] || m.name, sub: w[ 1 ] || m.about, icon: w[ 2 ] || 'grid', about: w[ 3 ] || m.about }; };
/** A module that writes to people, while Codela's e-mails are off. */
export const muteRow = () => group( [ tap( { act: 'mail', cls: 'row' }, icon( 'mail', 21 ) + '<span class="grow">E-postalar kapalı, kimseye gitmiyor</span>' + val( 'Aç', 'warn' ) ) ], 'mute' );
export const openMail = () => post( 'modules/mail', {} ).then( data => { remember( 'modules', data ); forget( 'messages' ); toast( 'E-postalar açıldı' ); return 'stay'; } );
export const turn = ( slug, on, name ) => post( 'modules/' + slug, { on } ).then( data => {
	remember( 'modules', data );
	Object.assign( boot, data.flags );
	// Orders, settings and connections show what the modules add.
	forget( 'links' ); forget( 'settings/templates' );
	forget( 'orders' ); forget( 'settings' ); forget( 'home' );
	forget( 'modules/' ); forget( 'storefront' ); forget( 'reports' ); forget( 'shipping' );
	const messages = document.querySelector( '#drawer [data-to=mesajlar]' );
	if ( slug === 'helpdesk' && messages ) messages.hidden = ! on;
	toast( name + ( on ? ' açıldı' : ' kapandı' ) );
	return 'stay';
} );
