/**
 * Bağlantılar and Ekip ve yetkiler, drawn before they work (Muhammet, 28 December 2026: first the screens,
 * then what is behind them). Only a trial store and an administrator see them (`boot.preview`); nothing
 * here takes a key, a name or an address, and every page says that it is on its way.
 */
import { esc, icon, tap, val, row, option, group, hint, label, title, blank, field } from 'codela-panel/ui';

const groups = {
	kargo: [ 'Kargo', 'truck', [ 'Barkod tek dokunuşla çıkar', 'Takip numarası alıcıya kendiliğinden gider' ] ],
	pazar: [ 'Pazaryeri', 'store', [ 'Siparişler panele düşer', 'Stok her yerde aynı kalır' ] ],
	fatura: [ 'Fatura', 'receipt', [ 'Fatura tek dokunuşla kesilir', 'PDF’i siparişe eklenir' ] ],
	reklam: [ 'Reklam ve ölçüm', 'monitor', [ 'Satışların orada da görünür', 'Çerez izni vermeyen sayılmaz' ] ],
	mesaj: [ 'SMS', 'sms', [ 'Sipariş mesajları SMS ile de gider', 'Gece mesaj gitmez' ] ],
};
const firms = {
	geliver: [ 'Geliver', 'kargo', [ 'Anahtar' ] ], yurtici: [ 'Yurtiçi Kargo', 'kargo', [ 'Kullanıcı adı', 'Parola' ] ], aras: [ 'Aras Kargo', 'kargo', [ 'Müşteri kodu', 'Kullanıcı adı', 'Parola' ] ], hepsijet: [ 'HepsiJet', 'kargo', [ 'Firma kodu', 'Parola' ] ],
	trendyol: [ 'Trendyol', 'pazar', [ 'Satıcı numarası', 'Anahtar', 'Gizli anahtar' ] ], hepsiburada: [ 'Hepsiburada', 'pazar', [ 'Mağaza numarası', 'Servis anahtarı' ] ], n11: [ 'N11', 'pazar', [ 'Anahtar', 'Gizli anahtar' ] ],
	parasut: [ 'Paraşüt', 'fatura', [ 'Firma numarası', 'Anahtar', 'Gizli anahtar' ] ], bizimhesap: [ 'Bizim Hesap', 'fatura', [ 'Anahtar' ] ], qnb: [ 'QNB eFinans', 'fatura', [ 'Vergi no', 'Kullanıcı adı', 'Parola' ] ],
	meta: [ 'Meta', 'reklam', [ 'Pixel numarası', 'Erişim anahtarı' ] ], analytics: [ 'Google Analytics', 'reklam', [ 'Ölçüm kimliği' ] ], merchant: [ 'Google Merchant', 'reklam', [ 'Merchant Center numarası' ] ], tiktok: [ 'TikTok', 'reklam', [ 'Pixel numarası', 'Erişim anahtarı' ] ],
	netgsm: [ 'Netgsm', 'mesaj', [ 'Kullanıcı adı', 'Parola', 'Mesaj başlığı' ] ],
};
const later = text => `<div class="cta fixed"><button type="button" class="primary" disabled>${ esc( text ) }</button></div>`;

export const links = { tab: 'ayarlar', back: 'ayarlar',
	view: () => title( 'Bağlantılar', 'Çalıştığın firmaları buradan bağlarsın.' ) + Object.entries( groups ).map( ( [ key, [ name, glyph ] ] ) => label( name ) + group( Object.entries( firms ).filter( ( [ , f ] ) => f[ 1 ] === key ).map( ( [ id, f ] ) => row( { to: 'ayarlar/baglantilar/' + id }, glyph, f[ 0 ], val( 'Yakında' ) ) ) ) ).join( '' ),
};
export const link = { tab: 'ayarlar', back: 'ayarlar/baglantilar',
	view( _, { slug } ) {
		const firm = firms[ slug ];
		if ( ! firm ) return title( 'Bağlantı' ) + blank( 'link', 'Böyle bir bağlantı yok.' );
		const [ , glyph, gives ] = groups[ firm[ 1 ] ];
		return title( firm[ 0 ], groups[ firm[ 1 ] ][ 0 ] ) + label( 'Bağlanınca' ) + group( gives.map( text => `<div class="row">${ icon( 'check', 21 ) }<span class="grow">${ esc( text ) }</span></div>` ) )
			+ label( 'Senden istenecek' ) + group( firm[ 2 ].map( text => `<div class="row">${ icon( /anahtar|parola/i.test( text ) ? 'lock' : glyph, 21 ) }<span class="grow">${ esc( text ) }</span></div>` ) )
			+ hint( 'Bilgilerin mağazanda şifreli durur, panelde bir daha görünmez.' ) + later( 'Bağlantı yakında açılıyor' );
	},
};

const duties = [
	[ 'kargo', 'Kargo sorumlusu', 'Siparişleri görür, hazırlar, kargoya verir. Ciroyu görmez.' ],
	[ 'urun', 'Ürün sorumlusu', 'Ürün ekler, fiyat ve stok değiştirir. Siparişleri görmez.' ],
	[ 'destek', 'Müşteri sorumlusu', 'Mesajları ve yorumları cevaplar. İade onaylamaz.' ],
	[ 'yonetici', 'Mağaza yöneticisi', 'Ödeme yöntemleri ve ekip dışında her şeyi yapar.' ],
];
export const team = { tab: 'ayarlar', back: 'ayarlar', load: () => 'settings',
	view: ( { user } ) => title( 'Ekip ve yetkiler' ) + `<div class="group who"><i>${ esc( ( [ ...user.name.trim() ][ 0 ] || 'S' ).toLocaleUpperCase( 'tr' ) ) }</i><span class="grow"><b>${ esc( user.name ) }</b><small>${ esc( user.email ) }</small></span>${ val( 'Sen' ) }</div>`
		+ hint( 'Herkes kendi adıyla girer, yalnız kendi işini görür.' ) + `<div class="cta">${ tap( { to: 'ayarlar/ekip/yeni', cls: 'outline' }, icon( 'plus', 19 ) + 'Kişi ekle' ) }</div>`,
};
export const invite = { tab: 'ayarlar', back: 'ayarlar/ekip',
	view: () => title( 'Kişi ekle', 'E-postasına davet gider, şifresini kendi koyar.' ) + `<form>${ group( [ field( 'name', 'Ad soyad', '', { disabled: true } ), field( 'email', 'E-posta', '', { disabled: true } ) ] ) }`
		+ label( 'Görevi' ) + `<div role="radiogroup" aria-label="Görevi">${ group( duties.map( ( [ key, name ], i ) => option( 'duty', key, name, ! i ) ), 'plain' ) }</div><p class="hint" data-duty>${ esc( duties[ 0 ][ 2 ] ) }</p>${ later( 'Davet yakında açılıyor' ) }</form>`,
	ready( screen ) {
		screen.addEventListener( 'change', event => { const duty = duties.find( d => d[ 0 ] === event.target.value ), text = screen.querySelector( '[data-duty]' ); if ( duty && text ) text.textContent = duty[ 2 ]; } );
	},
};
