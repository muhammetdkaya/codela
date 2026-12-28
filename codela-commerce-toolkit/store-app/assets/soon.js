/**
 * Bağlantılar. Geliver (geliver.js), three invoice firms (biller.js) and Trendyol (market.js) work; the others are drawn before they do (Muhammet, 28 December 2026:
 * first the screens, then what is behind them). Only a trial store and an administrator see those
 * (`boot.preview`); nothing on them takes a key, and each says that it is on its way.
 */
import { boot } from 'codela-panel/api';
import { linked } from 'codela-panel/geliver';
import { firms as billers } from 'codela-panel/biller';
import { rows as markets } from 'codela-panel/market';
import { esc, icon, val, row, group, hint, label, title, blank, ghosts } from 'codela-panel/ui';

const groups = {
	kargo: [ 'Kargo', 'truck', [ 'Barkod tek dokunuşla çıkar', 'Takip numarası alıcıya kendiliğinden gider' ] ],
	pazar: [ 'Pazaryeri', 'store', [ 'Siparişler panele düşer', 'Stok her yerde aynı kalır' ] ],
	fatura: [ 'Fatura', 'receipt', [ 'Fatura tek dokunuşla kesilir', 'PDF’i siparişe eklenir' ] ],
	reklam: [ 'Reklam ve ölçüm', 'monitor', [ 'Satışların orada da görünür', 'Çerez izni vermeyen sayılmaz' ] ],
	mesaj: [ 'SMS', 'sms', [ 'Sipariş mesajları SMS ile de gider', 'Gece mesaj gitmez' ] ],
};
const firms = {
	yurtici: [ 'Yurtiçi Kargo', 'kargo', [ 'Kullanıcı adı', 'Parola' ] ], aras: [ 'Aras Kargo', 'kargo', [ 'Müşteri kodu', 'Kullanıcı adı', 'Parola' ] ], hepsijet: [ 'HepsiJet', 'kargo', [ 'Firma kodu', 'Parola' ] ],
	hepsiburada: [ 'Hepsiburada', 'pazar', [ 'Mağaza numarası', 'Servis anahtarı' ] ], n11: [ 'N11', 'pazar', [ 'Anahtar', 'Gizli anahtar' ] ],
	isbasi: [ 'Logo İşbaşı', 'fatura', [ 'Kullanıcı adı', 'Anahtar' ] ],
	meta: [ 'Meta', 'reklam', [ 'Pixel numarası', 'Erişim anahtarı' ] ], analytics: [ 'Google Analytics', 'reklam', [ 'Ölçüm kimliği' ] ], merchant: [ 'Google Merchant', 'reklam', [ 'Merchant Center numarası' ] ], tiktok: [ 'TikTok', 'reklam', [ 'Pixel numarası', 'Erişim anahtarı' ] ],
	netgsm: [ 'Netgsm', 'mesaj', [ 'Kullanıcı adı', 'Parola', 'Mesaj başlığı' ] ],
};
const later = text => `<div class="cta fixed"><button type="button" class="primary" disabled>${ esc( text ) }</button></div>`;

export const links = { tab: 'ayarlar', back: 'ayarlar',
	load: 'links', ghost: () => title( 'Bağlantılar' ) + ghosts( 3 ),
	view: data => title( 'Bağlantılar', 'Çalıştığın firmaları buradan bağlarsın.' ) + Object.entries( groups ).map( ( [ key, [ name, glyph ] ] ) => {
		const list = group( [
			key === 'kargo' && row( { to: 'ayarlar/baglantilar/geliver' }, glyph, 'Geliver', linked( data ) ? val( data.geliver.broken ? 'Kontrol et' : 'Bağlı', data.geliver.broken ? 'warn' : '' ) : '' ),
			...( key === 'fatura' ? Object.entries( billers ).map( ( [ id, f ] ) => row( { to: 'ayarlar/baglantilar/' + id }, glyph, f.name, data.biller.firm === id ? val( data.biller.broken ? 'Kontrol et' : 'Bağlı', data.biller.broken ? 'warn' : '' ) : '' ) ) : [] ),
			...( key === 'pazar' ? markets( data ) : [] ),
			...( boot.preview ? Object.entries( firms ).filter( ( [ , f ] ) => f[ 1 ] === key ).map( ( [ id, f ] ) => row( { to: 'ayarlar/baglantilar/' + id }, glyph, f[ 0 ], val( 'Yakında' ) ) ) : [] ),
		] );
		return list && label( name ) + list;
	} ).join( '' ),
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
