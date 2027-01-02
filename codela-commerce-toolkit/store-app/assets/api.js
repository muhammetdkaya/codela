/** Requests, the last answers, and the wording of every error code. */
export const boot = JSON.parse( document.getElementById( 'codela-panel-data' ).textContent );

/** Error code => what the person reads. A panel adds its own. */
export const words = {
	changed: 'Az önce değişti. Güncel hali açıldı.',
	paid: 'Ödemesi alınan sipariş iptal edilmez, iade edilir.',
	refund: 'İade tutarını 100 gibi yaz.',
	refused: 'Ödeme firması iadeyi kabul etmedi, para gitmedi. Sebebi siparişin geçmişinde yazar.',
	missing: 'Bu kayıt bulunamadı.',
	forbidden: 'Bunun için yetkin yok.',
	price: 'Fiyatı 1.250,90 gibi yaz.',
	sale: 'İndirimli fiyat, satış fiyatından düşük olmalı.',
	noprice: 'Önce fiyatını yaz.',
	stock: 'Adedi tam sayı yaz.',
	name: 'Ürün adını yaz.',
	code: 'Bu kod başka bir üründe var.',
	weight: 'Ağırlığı 1,5 gibi yaz.',
	category: 'Kategori kaydedilemedi.',
	carrier: 'Kargo firmasını seç.',
	rate: 'Yüzde 0 ile 100 arasında bir sayı yaz. Örnek: 2,99',
	photo: 'Fotoğraf yüklenemedi. JPG, PNG veya WebP dene.',
	file: 'Dosya yüklenemedi. PDF, ZIP, ses, video, görsel ya da Office dosyası dene.',
	filesize: 'Dosya bu site için çok büyük. Sıkıştırıp dene ya da ikiye böl.',
	filemost: 'Bir üründe en çok 10 dosya olur.',
	fileoptions: 'Bedenli ya da renkli ürün dosya olamaz.',
	nofile: 'Önce müşterinin indireceği dosyayı ekle.',
	lastfile: 'Ürün satışta. Önce yenisini ekle, sonra bunu kaldır.',
	empty: 'Önce yazını yaz.',
	store: 'Mağazanın adını yaz.',
	address: 'Adresini yaz ve ilini seç.',
	email: 'E-posta adresini kontrol et.',
	phone: 'Telefonu 0532 000 00 00 gibi yaz.',
	color: 'Renk kaydedilemedi.',
	parent: 'Bu özelliği Ayarlar’dan açabilirsin.',
	feed: 'Dosyanın linkini kontrol et.',
	missing_legal_text: 'Açık sözleşmelerin metnini ve onay yazısını doldur.',
	missing_comm_label: 'İzin başlığını ve izin metnindeki mağaza, amaç ve kanal alanlarını kontrol et.',
	endpoint: 'Bağlantı adresi https:// ile başlamalı.',
	secure: 'Vergi numarası sorulamıyor: güvenlik anahtarı kurulmamış. Site yöneticine söyle.',
	iban: 'IBAN’ı kontrol et: TR ile başlar, 26 karakterdir.',
	account: 'Hesap sahibini ve bankayı yaz.',
	noiban: 'Önce para gelecek hesabını ekle.',
	lastiban: 'Son hesabı silmek için önce havaleyi kapat.',
	fee: 'Tutarı 79,90 gibi yaz.',
	custom: 'Kargo ayarın özel kurulmuş, WordPress’te düzenlenir.',
	section: 'Kaydedilemedi. Yazıyı kısaltıp yeniden dene.',
	options: 'En fazla 8 beden ve 8 renk yazabilirsin.',
	optionname: 'Beden ya da renk adı 30 harfi geçmesin.',
	phone_address: 'Bu telefonun bildirim adresi alınamadı.',
	bill_file: 'Fatura eklenemedi. En fazla 10 MB’lık bir PDF seç.',
	mail: 'Gönderilemedi. Biraz sonra yeniden dene.',
	preset: 'Şablon değiştirilemedi. Biraz sonra yeniden dene.',
	bill_mail: 'Fatura gönderilemedi. Biraz sonra yeniden dene.',
	bill_number: 'Numara açılamadı. Biraz sonra yeniden dene.',
	bill_abroad: 'Yurt dışı faturası buradan kesilmez.',
	bill_money: 'Buradan yalnız TL fatura kesilir.',
	bill_refund: 'İade yapılan siparişin faturası buradan kesilmez.',
	bill_name: 'Alıcının adı ya da soyadı eksik.',
	bill_address: 'Alıcının fatura adresi eksik.',
	bill_tax: 'Firmanın vergi numarası ya da vergi dairesi eksik, ya da numara yanlış.',
	bill_sum: 'Siparişin tutarı faturaya dökülemiyor. Faturasını kendi programında kes.',
	bill_rate: 'KDV’si %1, %10 ya da %20 olmayan ürün var. Faturasını kendi programında kes.',
	bill_vat: 'Ürünün KDV oranını seç.',
	biller_key: 'Bilgiler kabul edilmedi. Yeniden kopyalayıp dene.',
	biller_down: 'Fatura firması şu an cevap vermiyor. Biraz sonra yeniden dene.',
	biller_no: 'Fatura firması kabul etmedi.',
	biller_right: 'Paraşüt’te “Uygulama Entegrasyonları” yetkin kapalı. Açıp yeniden bağla.',
	biller_again: 'Onayın süresi geçti. Yeniden dene.',
	biller_other: 'Bu faturanın firması artık bağlı değil.',
	market_key: 'Bilgiler kabul edilmedi. Hepsini yeniden kopyalayıp dene.',
	market_down: 'Pazaryeri şu an cevap vermiyor. Biraz sonra yeniden dene.',
	market_no: 'Pazaryeri kabul etmedi.',
	label_file: 'Barkod Geliver’den alınamadı. Biraz sonra yeniden dene.',
	bring_key: 'Shopier bu anahtarı kabul etmedi. Yenisini oluşturup yapıştır.',
	bring_shut: 'Shopier bu anahtarla ürünleri göstermiyor. Anahtarı oluştururken ürün iznini aç.',
	bring_down: 'Shopier şu an cevap vermiyor. Biraz sonra yeniden dene.',
	bring_none: 'Getirilecek ürün bulunamadı.',
	bring_busy: 'Ürünler zaten geliyor. Bitince yenisini başlat.',
	card_key: 'Anahtarlar kabul edilmedi. Panelinden yeniden kopyala.',
	card_down: 'Ödeme firması şu an cevap vermiyor. Biraz sonra yeniden dene.',
	card_no: 'Ödeme firması kabul etmedi.',
	sms_key: 'Abone numarası ya da şifre kabul edilmedi. API kullanıcısının şifresini yaz.',
	sms_header: 'Hesabında onaylı gönderici adı yok. Önce Netgsm’den al.',
	sms_down: 'Netgsm şu an cevap vermiyor. Biraz sonra yeniden dene.',
	sms_no: 'Netgsm kabul etmedi.',
	sms_wait: 'Az önce gönderdin. Yarım dakika bekle.',
	visit_google: 'Ölçüm kimliği G- ile başlar: G-AB12CD34EF gibi.',
	visit_meta: 'Pixel numarası yalnız rakamdır, 15 haneye yakındır.',
	visit_tiktok: 'Pixel numarası 20 harf ve rakamdır: C4ABCDEF12GH3IJKL456 gibi.',
	return_code: 'Kargo firmasını ve kodu yaz.',
	new_discount: 'İndirim, ürünlerin tutarından fazla olamaz.',
	cart_ask: 'Bu müşteri hatırlatma istemiyor.',
	cart_send: 'Hatırlatma gitmedi. E-posta ayarını kontrol et.',
	edit_stock: 'Stokta bu kadar yok.',
	edit_empty: 'En az bir ürün kalmalı. Hepsi çıkacaksa siparişi iptal et.',
	edit_address: 'Alıcı, adres, ilçe ve il boş kalmasın.',
	phone_off: 'Mağazanın sunucusu bildirim gönderemiyor.',
	phone_sent: 'Bildirim gitmedi. Biraz sonra yeniden dene.',
	etbis: 'ETBİS’in verdiği linki yapıştır. İçinde eticaret.gov.tr yazar.',
	part: 'Bu pakete en az bir ürün koy.',
	pickup: 'Müşterinin geleceği adresi yaz.',
	couponcode: 'Kodu harf ve rakamla yaz, en az 3 karakter. Örneğin BAHAR20.',
	taken: 'Bu kod başka bir kuponda var.',
	percent: 'Yüzdeyi 1 ile 100 arasında yaz.',
	amount: 'İndirim tutarını 100 gibi yaz.',
	last: 'Son günü bugün veya sonrası seç.',
	title: 'Bir başlık yaz.',
	every: 'Kaç üründe bir olacağını 2 ile 12 arasında seç.',
	min: 'Sepet tutarını 1.500 gibi yaz.',
	samerule: 'Bu kural zaten var.',
	mostrules: 'En çok 20 kural olur. Birini silip yenisini ekle.',
	nodelivery: 'Önce Kargo ayarında ücretsiz kargoyu aç.',
	used: 'Kullanılan kupon silinmez. Kapatabilirsin.',
	type: 'Bu ürün türü WordPress’te düzenlenir.',
	team_name: 'Adını ve soyadını yaz.',
	team_there: 'Bu kişi zaten ekipte.',
	team_more: 'Bu e-posta mağaza sahibinin ya da yöneticinin. Başka bir e-posta yaz.',
	team_full: 'Ekibin dolu. Yer açmak için birini çıkar.',
	team_mail: 'Davet gönderilemedi. Biraz sonra yeniden dene.',
	team_wait: 'Davet az önce gitti. Bir dakika sonra yeniden dene.',
	link_key: 'Geliver anahtarı kabul etmedi. Geliver’den yeniden kopyala.',
	link_down: 'Geliver şu an cevap vermiyor. Biraz sonra yeniden dene.',
	label_balance: 'Geliver bakiyen yetmiyor. Bakiye yükleyip yeniden dene.',
	label_sender: 'Geliver’de varsayılan gönderici adresin yok. Ekleyip yeniden dene.',
	label_address: 'Kargo firması adresi kabul etmedi. İlçeyi ve ili kontrol et.',
	label_phone: 'Alıcının cep telefonu eksik ya da yanlış.',
	label_abroad: 'Yurt dışına barkod buradan çıkmaz.',
	label_failed: 'Barkod çıkmadı. Başka bir firmayla dene.',
	label_unsure: 'Geliver’den cevap gelmedi. Yeniden dokun, ikinci kez ücret alınmaz.',
	trial_over: 'Deneme süren doldu. Ürünlerin duruyor; değişiklik için mağazanı aç.',
	offline: 'İnternet bağlantın yok gibi görünüyor.',
	failed: 'Olmadı. Biraz sonra yeniden dene.',
};
export class PanelError extends Error {
	/** `note`: what the other side said about it, in its own words. */
	constructor( code, note = '' ) { const said = words[ code ] || words.failed; super( note ? said.replace( /\.$/, ': ' ) + note : said ); this.code = code; }
}

// On the way out a late answer finds nobody signed in. It must not read the page again and so turn the person back.
let out = false;
document.addEventListener( 'click', event => { const link = event.target.closest?.( 'a' ); if ( link && boot.logout && link.href === new URL( boot.logout, location.href ).href ) out = true; }, true );
addEventListener( 'pageshow', () => { out = false; } );

async function send( path, options = {} ) {
	let response;
	try {
		response = await fetch( boot.root + path, { credentials: 'same-origin', ...options, headers: { 'X-WP-Nonce': boot.nonce, Accept: 'application/json', ...options.headers } } );
	} catch {
		throw new PanelError( 'offline' );
	}
	const data = await response.json().catch( () => null );
	if ( response.ok && data ) return data;
	// The sign-in has expired: the page itself knows the way to the login form and back.
	if ( response.status === 401 || data?.code === 'rest_cookie_invalid_nonce' ) {
		if ( ! out ) location.reload();
		return new Promise( () => {} );
	}
	throw new PanelError( String( data?.code || '' ).replace( /^(panel|rest)_/, '' ), data?.data?.note );
}

const seen = new Map();
/** The last answer for an address, so going back is instant while a fresh one loads. */
/** A screen can combine existing answers without copying them into another cache. */
export const recall = path => {
	if ( ! Array.isArray( path ) ) return seen.get( path );
	return path.every( key => seen.has( key ) ) ? Object.fromEntries( path.map( key => [ key, seen.get( key ) ] ) ) : undefined;
};
export const remember = ( path, data ) => { seen.set( path, data ); return data; };
export const forget = start => { for ( const key of seen.keys() ) if ( key.startsWith( start ) ) seen.delete( key ); };

export const get = async path => Array.isArray( path )
	? Object.fromEntries( await Promise.all( path.map( async key => [ key, await get( key ) ] ) ) )
	: remember( path, await send( path ) );
export const post = ( path, body ) => send( path, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify( body ) } );
export function upload( path, name, blob, filename ) {
	const form = new FormData();
	form.append( name, blob, filename );
	return send( path, { method: 'POST', body: form } );
}
