/** The same events, channels and steps as the WordPress canvas. */
import { boot, post, remember, forget } from 'codela-panel/api';
import { esc, icon, tap, val, row, toggle, group, hint, title, label, area, field, select, save, main, toast, ghosts } from 'codela-panel/ui';
import { nameOf } from 'codela-panel/topics';
import { template } from 'codela-panel/tune';

const root = 'ayarlar/otomasyon', load = 'settings/automations';
const base = { tab: 'ayarlar', back: root, load, ghost: () => ghosts( 5 ) };
const events = {
	sepet: [ 'Siparişten önce', 'Sepet yarım kalınca', 'cart' ],
	'sepet-dondu': [ 'Siparişten önce', 'Kalan sepet satışa dönünce', 'cart' ],
	yeni: [ 'Sipariş', 'Yeni sipariş gelince', 'bag' ],
	bekliyor: [ 'Sipariş', 'Ödeme beklenirken', 'clock' ],
	hazirlaniyor: [ 'Sipariş', 'Sipariş hazırlanırken', 'box' ],
	kargoda: [ 'Sipariş', 'Kargoya verilince', 'truck' ],
	teslim: [ 'Sipariş', 'Teslim edilince', 'check' ],
	iptal: [ 'Sipariş', 'İptal edilince', 'x' ],
	iade: [ 'Sipariş', 'İade edilince', 'undo' ],
	supheli: [ 'Sipariş', 'Şüpheli sipariş gelince', 'shield' ],
	takip: [ 'Kargo ve sonrası', 'Takip numarası yazılınca', 'barcode' ],
	gecikme: [ 'Kargo ve sonrası', 'Kargo gecikince', 'alert' ],
	yorum: [ 'Kargo ve sonrası', 'Yorum zamanı gelince', 'star' ],
	odeme: [ 'Ödeme', 'Ödeme gecikince', 'card' ],
	havale: [ 'Ödeme', 'Havale bildirilince', 'bank' ],
	onay: [ 'Ödeme', 'Havale onaylanınca', 'bank' ],
	teklif: [ 'Ödeme', 'Teklif istenince', 'tag' ],
	mesaj: [ 'Mesajlar', 'Müşteri sana yazınca', 'inbox' ],
	cevap: [ 'Mesajlar', 'Sen cevap yazınca', 'message' ],
	azaldi: [ 'Stok', 'Stok azalınca', 'box' ],
	bitti: [ 'Stok', 'Stok bitince', 'alert' ],
};
const ways = { email: [ 'E-posta', 'mail' ], sms: [ 'SMS', 'sms' ], whatsapp: [ 'WhatsApp', 'message' ] };
const kinds = {
	bekle: [ 'Bekle', 'clock', 'Sonraki adım biraz sonra olsun' ], musteri: [ 'Müşteriye yaz', 'people', 'E-posta, SMS ya da WhatsApp' ], sana: [ 'Bana haber ver', 'bell', 'E-posta, SMS ya da WhatsApp' ],
	durum: [ 'Siparişin durumunu değiştir', 'refresh', 'Örneğin “Hazırlanıyor” yap' ], not: [ 'Siparişe not ekle', 'edit', 'Yalnız sen görürsün' ], servis: [ 'Başka programa gönder', 'send', 'Muhasebe, depo ya da kendi yazılımın' ],
};
const detail = key => root + '/' + ( key === 'yeni' ? 'yeni-siparis' : key );
const keyOf = p => p.slug === 'yeni-siparis' ? 'yeni' : p.slug;
const copy = ( sign, name, sub = '' ) => '<i>' + icon( sign, 22 ) + '</i><span class="grow"><b>' + esc( name ) + '</b>' + ( sub ? '<small>' + esc( sub ) + '</small>' : '' ) + '</span>';
const tile = ( ...words ) => '<div class="mod on">' + copy( ...words ) + '</div>';
const arrow = '<div class="akis-ok" aria-hidden="true"></div>';
const grouped = ( data, existing, line ) => {
	const keys = Object.keys( events ).filter( k => data.flows[ k ]?.exists === existing );
	return [ ...new Set( keys.map( k => events[ k ][ 0 ] ) ) ].map( g => label( g ) + group( keys.filter( k => events[ k ][ 0 ] === g ).map( k => line( k, data.flows[ k ] ) ) ) ).join( '' );
};
const update = async ( data, key, op, fields, message, next = 'stay' ) => {
	const fresh = await post( load, { key, op, revision: data.revision, ...fields } );
	for ( const path of [ 'modules', 'settings', 'history', 'home', 'links' ] ) forget( path );
	remember( load, fresh );
	forget( 'settings/templates' );
	if ( fresh.flows[ key ].module ) forget( 'modules/' + fresh.flows[ key ].module );
	if ( op === 'power' && fresh.flows[ key ].module === 'helpdesk' ) {
		const line = document.querySelector( '#drawer [data-to=mesajlar]' );
		if ( line ) line.hidden = ! fresh.flows[ key ].active;
	}
	if ( message ) toast( message );
	return next;
};
const list = { ...base, back: 'ayarlar/ozellik/mesaj',
	view: data => title( 'Otomasyonlar', 'Bir şey olunca ne yapılsın?' ) + grouped( data, true, ( k, f ) => {
		const types = f.steps.map( s => s.kind );
		const sub = [ types.includes( 'musteri' ) && 'Müşteriye', types.includes( 'sana' ) && 'Sana' ].filter( Boolean ).join( ' ve ' ) || ( types.length ? types.length + ' adım' : 'Adım yok' );
		const signs = f.steps.flatMap( s => s.ways ? Object.keys( ways ).filter( w => s.ways[ w ] ).map( w => ways[ w ][ 1 ] ) : [ kinds[ s.kind ]?.[ 1 ] || 'flow' ] );
		const badges = signs.length ? '<span class="yollar" aria-hidden="true">' + signs.slice( 0, 4 ).map( n => '<u>' + icon( n, 15 ) + '</u>' ).join( '' ) + '</span>' : val( 'Sessiz' );
		return tap( { to: detail( k ), cls: 'mod' + ( f.on ? ' on' : '' ) }, copy( events[ k ][ 2 ], events[ k ][ 1 ], sub ) + ( f.on ? badges : val( 'Kapalı' ) ) + icon( 'next', 16 ) );
	} ) + main( { to: root + '/yeni' }, 'plus', 'Yeni otomasyon' ),
};
const create = { ...base,
	view: data => title( 'Ne olunca?', 'Birini seç, sonra ne yapılacağını söyle.' ) + grouped( data, false, k => tap( { act: 'choose:' + k, cls: 'mod on' }, copy( events[ k ][ 2 ], events[ k ][ 1 ] ) + icon( 'next', 16 ) ) ) + hint( 'Diğerleri zaten listende.' ),
	act: ( data, name, key ) => name === 'choose' && update( data, key, 'new', {}, '', 'replace:' + detail( key ) ),
};
const duration = n => n % 60 ? n + ' dakika' : n % 1440 ? n / 60 + ' saat' : n / 1440 + ' gün';
function card( data, key, s, i ) {
	const flow = data.flows[ key ], [ name, sign ] = kinds[ s.kind ] || [ 'Akış adımı', 'flow' ];
	const remove = s.native || flow.locked || s.kind === 'bekle' && flow.tail !== s.id ? '' : tap( { act: 'remove:' + i, cls: 'akis-sil', extra: { 'aria-label': name + ' adımını kaldır' } }, icon( 'x', 18 ) );
	const settings = 'ayarlar/a/' + flow.module;
	if ( flow.locked ) return group( [ tile( sign, name ) ], 'akis-kutu' );
	if ( s.kind === 'bekle' ) return group( [ tap( { ...( s.native ? { to: settings } : { act: 'delay:' + i } ), cls: 'mod on' }, copy( sign, duration( s.minutes ) + ' bekle', 'Değiştirmek için dokun' ) ) + remove ], 'akis-kutu' );
	if ( ! s.ways ) return group( [ tile( sign, name, { durum: 'Hazırlanıyor', not: 'Otomasyon yazdı', servis: 'Adresini yaz' }[ s.kind ] ) + remove ], 'akis-kutu' );
	const to = ! s.native ? detail( key ) + '/yazi/' + i : Object.keys( flow.messages || {} ).length && key !== 'gecikme' ? detail( key ) + '/bildirim' : flow.own ? settings : s.template ? 'ayarlar/sablonlar/' + s.template : flow.module && ! [ 'helpdesk', 'fraud' ].includes( flow.module ) ? settings : '';
	return group( [ tile( sign, name ) + remove, ...Object.entries( ways ).map( ( [ way, [ text, glyph ] ] ) => {
		if ( ! data.connected.includes( way ) && ( way === 'whatsapp' || ! s.native && way === 'sms' ) ) return row( { to: 'ayarlar/baglantilar' }, glyph, text, val( 'Bağla' ) );
		return Object.hasOwn( s.ways, way ) && toggle( 'channel:' + i + ':' + way, glyph, text, s.ways[ way ] );
	} ), to && tap( { to, cls: 'row stack' }, icon( 'edit', 21 ) + '<span class="grow"><small>' + ( s.native && flow.own ? 'Yazısı ve ayarları' : 'Yazısı' ) + '</small>' + esc( s.text || 'Yaz' ) + '</span>' + icon( 'next', 16 ) ) ], 'akis-kutu' );
}
const flow = { ...base,
	view( data, p ) {
		const key = keyOf( p ), f = data.flows[ key ], e = events[ key ];
		if ( ! e || ! f?.exists ) return title( 'Otomasyon bulunamadı' );
		const heading = f.own ? nameOf( f.module ) : e[ 1 ];
		if ( ! f.on && ! f.locked ) return title( heading, f.own ? e[ 1 ] + '. Şimdi kapalı.' : 'Bu otomasyon kapalı.' ) + '<div class="cta open">' + tap( { act: 'power', cls: 'primary' }, icon( 'plus', 19 ) + 'Aç' ) + '</div>';
		const both = data.both && [ 'kargoda', 'takip' ].includes( key );
		return title( heading ) + ( both ? hint( 'Kargoya verildi ve kargo takip mesajları birlikte açık. Müşteriye iki mesaj gidebilir.' ) : '' ) + '<div class="akis">' +
			group( [ tile( e[ 2 ], e[ 1 ], 'Bu olunca başlar' ) ], 'akis-kutu ilk' ) + f.steps.map( ( s, i ) => arrow + card( data, key, s, i ) ).join( '' ) +
			( ! f.locked && key === 'gecikme' && Object.keys( f.messages || {} ).length ? group( [ row( { to: detail( key ) + '/bildirim' }, 'bell', 'Bana da haber ver' ) ] ) : '' ) +
			( f.locked ? '</div>' + hint( 'Bu akış yalnızca kanvasta düzenlenebilir.' ) : arrow + tap( { to: detail( key ) + '/ekle', cls: 'akis-ekle' }, icon( 'plus', 18 ) + ( f.steps.length ? 'Adım ekle' : 'Ne yapılsın?' ) ) + '</div><button type="button" class="quiet danger" data-act="power">Otomasyonu kapat</button>' );
	},
	act( data, op, value, screen, p ) {
		const key = keyOf( p ), f = data.flows[ key ];
		if ( op === 'power' ) return update( data, key, op, { on: ! f.on }, f.on ? 'Otomasyon kapalı' : 'Otomasyon açık' );
		const [ i, way ] = value.split( ':' ), s = f.steps[ i ];
		if ( ! s ) return;
		if ( op === 'channel' ) {
			if ( ! s.native && ! s.text ) return 'open:' + detail( key ) + '/yazi/' + i;
			const on = ! s.ways[ way ];
			return update( data, key, op, { way, step: s.id, on }, ways[ way ][ 0 ] + ( on ? ' gidecek' : ' gitmeyecek' ) );
		}
		return update( data, key, op, { step: s.id }, op === 'remove' ? 'Adım kaldırıldı' : '' );
	},
};
const child = { ...base, back: p => detail( keyOf( p ) ) };
const add = { ...child,
	view: ( data, p ) => title( 'Ne yapılsın?' ) + group( Object.entries( kinds ).filter( ( [ k ] ) =>
		( k !== 'servis' || boot.admin ) && ( ! [ 'durum', 'not' ].includes( k ) || [ 'yeni', 'bekliyor', 'hazirlaniyor', 'kargoda', 'teslim', 'iptal', 'iade' ].includes( keyOf( p ) ) )
	).map( ( [ k, [ n, i, sub ] ] ) => tap( { act: 'add:' + k, cls: 'mod on' }, copy( i, n, sub ) + icon( 'plus', 18 ) ) ) ),
	act: ( data, op, kind, screen, p ) => update( data, keyOf( p ), op, { kind }, 'Adım eklendi', 'back' ),
};
const edit = { ...child,
	view( data, p ) {
		const key = keyOf( p ), s = data.flows[ key ]?.steps[ p.id ];
		if ( ! s?.id || ! s.ways ) return title( 'Otomasyon bulunamadı' );
		return title( 'Yazısı', events[ key ][ 1 ] ) + '<form data-form="yazi">' + group( [ area( 'text', 'Mesaj', s.text, { maxlength: 500, required: true } ) ] ) + save() + '</form>';
	},
	submit: ( data, answers, form, p ) => update( data, keyOf( p ), 'text', { step: data.flows[ keyOf( p ) ].steps[ p.id ].id, text: answers.text }, 'Kaydedildi', 'back' ),
};
const notification = { ...base, back: p => detail( keyOf( p ) ),
	view( data, p ) {
		const key = keyOf( p ), entries = Object.entries( data.flows[ key ]?.messages || {} );
		if ( ! entries.length ) return title( 'Bulunamadı' );
		return title( key === 'gecikme' ? 'Bana da haber ver' : 'Yazısı', events[ key ][ 1 ] ) + '<form>' + group( entries.map( ( [ k, v ] ) => {
			if ( k.startsWith( 'notify_admin_' ) ) return select( k, ways[ k.slice( 13 ) ][ 0 ], +v, [ [ 0, 'Kapalı' ], [ 1, 'Açık' ] ] );
			if ( k === 'admin_email' ) return field( k, 'E-posta adresi', v, { type: 'email' } );
			if ( k.includes( 'subject' ) ) return field( k, 'E-posta konusu', v );
			return area( k, k.includes( 'whatsapp' ) ? 'WhatsApp' : k.includes( 'sms' ) ? 'SMS' : 'E-posta', v );
		} ) ) + save() + '</form>';
	},
	submit: ( d, fields, _, p ) => update( d, keyOf( p ), 'messages', { fields }, 'Kaydedildi', 'back' ),
};
const redirect = { view: () => ghosts( 3 ), ready: () => 'replace:' + root };
export const automations = [
	[ root + '/:slug/bildirim', notification ], [ root, list ], [ root + '/yeni', create ], [ root + '/:slug', flow ], [ root + '/:slug/ekle', add ], [ root + '/:slug/yazi/:id', edit ],
	[ 'ayarlar/sablonlar', redirect ], [ 'ayarlar/sablonlar/:slug', { ...template, back: root } ],
];
