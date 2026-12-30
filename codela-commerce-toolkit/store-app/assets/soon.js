/**
 * Bağlantılar. The firms that work come from their modules (parts.js); the others are drawn before they do (Muhammet,
 * 28 December 2026: first the screens, then what is behind them). Only a trial store and an administrator see those
 * (`boot.preview`); nothing on them takes a key, and each says that it is on its way.
 */
import { boot, get } from 'codela-panel/api';
import { parts } from 'codela-panel/parts';
import { say, turn } from 'codela-panel/modules';
import { esc, icon, tap, val, row, group, hint, label, title, blank, ghosts } from 'codela-panel/ui';

const groups = {
	odeme: [ 'Kartla ödeme', 'card', [] ],
	kargo: [ 'Kargo', 'truck', [ 'Barkod tek dokunuşla çıkar', 'Takip numarası alıcıya kendiliğinden gider' ] ],
	pazar: [ 'Pazaryeri', 'store', [ 'Siparişler panele düşer', 'Stok her yerde aynı kalır' ] ],
	fatura: [ 'Fatura', 'receipt', [ 'Fatura tek dokunuşla kesilir', 'PDF’i siparişe eklenir' ] ],
	reklam: [ 'Reklam ve ölçüm', 'monitor', [] ],
	mesaj: [ 'SMS', 'sms', [] ],
};
const firms = {
	yurtici: [ 'Yurtiçi Kargo', 'kargo', [ 'Kullanıcı adı', 'Parola' ] ], aras: [ 'Aras Kargo', 'kargo', [ 'Müşteri kodu', 'Kullanıcı adı', 'Parola' ] ], hepsijet: [ 'HepsiJet', 'kargo', [ 'Firma kodu', 'Parola' ] ],
	hepsiburada: [ 'Hepsiburada', 'pazar', [ 'Mağaza numarası', 'Servis anahtarı' ] ],
	isbasi: [ 'Logo İşbaşı', 'fatura', [ 'Kullanıcı adı', 'Anahtar' ] ],
};
export function previews( key ) {
	return boot.preview ? Object.entries( firms ).filter( ( [ , f ] ) => f[ 1 ] === key )
		.map( ( [ id, f ] ) => row( { to: 'ayarlar/baglantilar/' + id }, groups[ key ][ 1 ], f[ 0 ], val( 'Yakında' ) ) ) : [];
}
const later = text => `<div class="cta fixed"><button type="button" class="primary" disabled>${ esc( text ) }</button></div>`;

/** A firm is connected here, but its module was switched off under Modüller. */
const paused = slug => { const m = say( { slug } ); return tap( { act: 'wake:' + slug, cls: 'row' }, icon( m.icon, 21 ) + `<span class="grow">${ esc( m.name ) }</span>` + val( 'Aç', 'warn' ) ); };
export const links = { tab: 'ayarlar', back: 'ayarlar',
	load: 'links', ghost: () => title( 'Bütün bağlantılar' ) + ghosts( 3 ),
	view: data => title( 'Bütün bağlantılar', 'Çalıştığın firmaları buradan bağlarsın.' ) + ( data.paused.length ? label( 'Kapalı' ) + group( data.paused.map( paused ) ) : '' ) + Object.entries( groups ).map( ( [ key, [ name, glyph ] ] ) => {
		const list = group( [
			...parts.flatMap( part => part.joins?.[ key ]?.( data ) || [] ),
			...previews( key ),
		] );
		return list && label( name ) + list;
	} ).join( '' ),
	act: ( _, name, slug ) => name === 'wake' ? turn( slug, true, say( { slug } ).name ).then( () => get( 'links' ) ).then( () => 'stay' ) : null,
};
export const link = { tab: 'ayarlar', back: ( { slug } ) => ( {
	kargo: 'ayarlar/teslimat/firma', fatura: 'ayarlar/fatura/program', pazar: 'ayarlar/ozellik/pazar',
} )[ firms[ slug ]?.[ 1 ] ] || 'ayarlar/baglantilar',
	view( _, { slug } ) {
		const firm = firms[ slug ];
		if ( ! firm ) return title( 'Bağlantı' ) + blank( 'link', 'Böyle bir bağlantı yok.' );
		const [ , glyph, gives ] = groups[ firm[ 1 ] ];
		return title( firm[ 0 ], groups[ firm[ 1 ] ][ 0 ] ) + label( 'Bağlanınca' ) + group( gives.map( text => `<div class="row">${ icon( 'check', 21 ) }<span class="grow">${ esc( text ) }</span></div>` ) )
			+ label( 'Senden istenecek' ) + group( firm[ 2 ].map( text => `<div class="row">${ icon( /anahtar|parola/i.test( text ) ? 'lock' : glyph, 21 ) }<span class="grow">${ esc( text ) }</span></div>` ) )
			+ hint( 'Bilgilerin mağazanda şifreli durur, panelde bir daha görünmez.' ) + later( 'Bağlantı yakında açılıyor' );
	},
};
