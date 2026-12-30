/**
 * Marketplaces: the connection, one stock in both places, and a marketplace's order (class-markets.php). Orders come
 * and go on by themselves; here one looks at them, says that packing has begun and prints the label.
 */
import { boot, post, remember, recall, forget } from 'codela-panel/api';
import { esc, icon, when, tap, val, row, info, stack, group, hint, label as head, title, blank, ghosts, main, save, field, option, toast } from 'codela-panel/ui';

export const firms = {
	trendyol: {
		name: 'Trendyol', at: 'Trendyol’da', to: 'Trendyol’a', from: 'Trendyol’dan', open: 'Trendyol’u aç', yours: 'Trendyol’daki', url: 'https://partner.trendyol.com/',
		fields: [ [ 'seller', 'Satıcı ID' ], [ 'key', 'API Key' ], [ 'secret', 'API Secret' ] ],
		keys: 'https://partner.trendyol.com/account/info?tab=integrationInformation', where: 'Üçü de Trendyol satıcı panelinde: Hesap Bilgilerim › Entegrasyon Bilgileri.',
	},
	n11: {
		name: 'N11', at: 'N11’de', to: 'N11’e', from: 'N11’den', open: 'N11’i aç', yours: 'N11’deki', url: 'https://so.n11.com/',
		fields: [ [ 'key', 'API anahtarı' ], [ 'secret', 'API şifresi' ] ],
		keys: 'https://so.n11.com/', where: 'İkisi de N11 mağaza panelinde: Hesabım › API Hesapları.',
	},
};
const out = { target: '_blank', rel: 'noopener' };
const alarm = text => `<p class="error" role="alert">${ esc( text ) }</p>`;
const wait = time => new Promise( done => setTimeout( done, time ) );

/* ------------------------------------------------------- Connection */

const put = answer => { const links = recall( 'links' ) || {}; forget( 'modules' ); return remember( 'links', { ...links, markets: { ...links.markets, ...answer.markets } } ); };
const kept = ( answer, message ) => { put( answer ); forget( 'orders' ); forget( 'home' ); toast( message ); return 'stay'; };
/** Goods are matched on the server a hundred at a time: the open page asks for the next hundred. */
const going = slug => async ( _, data ) => {
	if ( ! data.markets[ slug ].on || ! data.markets[ slug ].job ) return;
	await wait( 700 );
	put( await post( `links/market/${ slug }/work`, {} ) );
	return 'stay';
};
const progress = m => group( [ info( 'refresh', 'Ürünler eşleştiriliyor', m.job.done || '' ) ] );
const base = slug => ( { tab: 'ayarlar', back: 'ayarlar/baglantilar/' + slug, load: 'links', ghost: () => ghosts( 4 ), ready: going( slug ) } );
const cutOff = '<button type="button" class="quiet danger" data-act="remove">Bağlantıyı kes</button>';

const connection = slug => ( { ...base( slug ), back: 'ayarlar/ozellik/pazar',
	view( { markets } ) {
		const m = markets[ slug ], f = firms[ slug ], secret = { required: true, maxlength: 200, autocapitalize: 'off', spellcheck: 'false' };
		if ( ! m.on || m.broken ) return title( f.name, m.broken ? '' : 'Siparişler panele düşer, stok her yerde aynı kalır.' ) + ( m.broken ? alarm( `${ f.name } anahtarları artık kabul etmiyor. Yenilerini yazıp yeniden bağla.` ) : '' )
			+ `<form>${ group( f.fields.map( ( [ name, text ] ) => name === 'seller' ? field( name, text, m.seller, { required: true, maxlength: 12, inputmode: 'numeric', pattern: '[0-9]*' } ) : field( name, text, '', name === 'secret' ? { ...secret, type: 'password' } : secret ) ) ) }${ hint( f.where ) }${ group( [ row( { href: f.keys, extra: out }, 'lock', `${ f.from } al` ) ] ) }`
			+ ( m.can ? save( m.broken ? 'Yeniden bağla' : 'Bağla', 'link' ) : '<div class="cta fixed"><button type="button" class="primary" disabled>Satışa açılınca bağlanır</button></div>' ) + '</form>' + ( m.broken ? cutOff : '' );
		const found = m.found, ask = ! m.stock && ! m.job && found?.matched, here = 'ayarlar/baglantilar/' + slug;
		return title( f.name, 'Bağlı' ) + ( m.job ? progress( m ) : '' ) + group( [
			info( 'bag', 'Siparişler', m.at ? 'Son bakış ' + when( m.at ) : 'Birazdan gelir' ),
			found && row( { to: here + '/stok' }, 'store', 'Stoklar', val( ! m.stock ? 'Ayrı' : m.snag?.note || m.bad.length ? 'Kontrol et' : 'Eşit', ! m.stock || m.snag?.note || m.bad.length ? 'warn' : '' ) ),
			found?.loose > 0 && row( { to: here + '/urunler' }, 'tag', 'Eşleşmeyen ürünler', val( found.loose ) ),
			row( { href: f.url, extra: out }, 'monitor', f.open ),
		] ) + hint( 'Yeni sipariş birkaç dakika içinde kendiliğinden gelir.' ) + cutOff + ( ask ? main( { to: here + '/stok' }, 'refresh', 'Stokları eşitle' ) : '' );
	},
	async submit( _, data ) { return kept( await post( `links/market/${ slug }`, data ), firms[ slug ].name + ' bağlandı' ); },
	async act( _, name, __, screen ) {
		if ( name !== 'remove' ) return null;
		const button = screen.querySelector( '[data-act=remove]' );
		if ( ! button.dataset.sure ) { button.dataset.sure = 1; button.textContent = 'Kesmek için bir daha dokun'; return 'none'; }
		return kept( await post( `links/market/${ slug }/remove`, {} ), 'Bağlantı kesildi' );
	},
} );

const stock = slug => ( { ...base( slug ),
	view( { markets } ) {
		const m = markets[ slug ], f = firms[ slug ], found = m.found;
		if ( ! m.on || ! found ) return title( 'Stoklar', f.name ) + ( m.job ? progress( m ) : blank( 'link', 'Önce mağazanı bağla.' ) );
		const plain = found.plain ? hint( `${ found.plain } ürünün adedi mağazanda yazılı değil; ona dokunulmaz.` ) : '';
		if ( m.stock ) return title( 'Stoklar', m.job ? f.name : `${ f.name } ile eşit tutuluyor` ) + ( m.job ? progress( m ) : '' )
			+ ( m.snag?.note ? alarm( `${ f.name } stokları almıyor: ${ m.snag.note }` ) : '' )
			+ ( m.bad.length ? head( `${ f.name } bunları almadı` ) + group( m.bad.map( b => stack( 'alert', b.name || b.code, [ b.why || 'Sebebi yazılmadı.' ] ) ) ) : '' )
			+ group( [ info( 'check', 'Eşleşen ürün', found.matched ) ] ) + hint( 'Biri satınca iki yerde de düşer. Fiyatlara dokunulmaz.' ) + plain
			+ '<button type="button" class="quiet danger" data-act="off">Eşitlemeyi kapat</button>';
		if ( ! found.matched ) return title( 'Stoklar', f.name ) + blank( 'tag', 'Eşleşen ürün yok.' );
		const more = found.differ - Math.min( 6, found.changes.length );
		return title( 'Hangi adetler doğru?', `${ found.matched } ürün eşleşti${ found.differ ? `, ${ found.differ } ürünün adedi farklı` : ', adetleri aynı' }.` )
			+ '<form>' + group( [ option( 'right', 'shop', 'Mağazamdaki adetler', true ), option( 'right', 'market', f.yours + ' adetler', false ) ], 'plain' ) + hint( 'Sonra biri satınca iki yerde de düşer. Fiyatlara dokunulmaz.' )
			+ ( found.changes.length ? head( 'Farklı olanlar' ) + group( found.changes.slice( 0, 6 ).map( c => stack( 'tag', c.name, [ `Mağazan: ${ c.ours } · ${ f.name }: ${ c.theirs }` ] ) ) ) + ( more > 0 ? hint( `Ve ${ more } ürün daha.` ) : '' ) : '' )
			+ plain + save( 'Stokları eşitle', 'refresh' ) + '</form>';
	},
	async submit( _, data ) { return kept( await post( `links/market/${ slug }/stock`, data ), 'Stoklar eşitleniyor' ); },
	act: async ( _, name ) => name === 'off' ? kept( await post( `links/market/${ slug }/stock`, { right: 'off' } ), 'Eşitleme kapandı' ) : null,
} );

const goods = slug => ( { ...base( slug ),
	view( { markets } ) {
		const m = markets[ slug ], f = firms[ slug ], list = m.found?.list || [];
		if ( m.job ) return title( 'Eşleşmeyen ürünler', f.name ) + progress( m );
		if ( ! m.on || ! list.length ) return title( 'Eşleşmeyen ürünler', f.name ) + blank( 'check', 'Hepsi eşleşti.' );
		return title( 'Eşleşmeyen ürünler', `${ f.at } var, mağazanda bulunamadı.` ) + hint( 'Ürünün mağazandaki stok koduna buradaki kodu yaz, sonra yeniden eşleştir.' )
			+ group( list.map( g => tap( { act: 'copy', cls: 'row stack', extra: { 'data-text': g.code, 'aria-label': `${ g.name }, kodu kopyala` } }, `${ icon( 'copy', 21 ) }<span class="grow"><small>${ esc( g.name ) }</small>${ esc( g.code ) }</span>` ) ) )
			+ ( m.found.loose > list.length ? hint( `Ve ${ m.found.loose - list.length } ürün daha.` ) : '' ) + main( { act: 'again' }, 'refresh', 'Yeniden eşleştir' );
	},
	act: async ( _, name ) => name === 'again' ? kept( await post( `links/market/${ slug }/match`, {} ), 'Yeniden bakılıyor' ) : null,
} );

/** Every page of the connections, ready for the list of routes. */
const pages = Object.keys( firms ).flatMap( slug => [ [ `ayarlar/baglantilar/${ slug }`, connection( slug ) ], [ `ayarlar/baglantilar/${ slug }/stok`, stock( slug ) ], [ `ayarlar/baglantilar/${ slug }/urunler`, goods( slug ) ] ] );
/** The rows on the page Bağlantılar. */
const rows = data => Object.entries( firms ).map( ( [ slug, f ] ) => {
	const m = data.markets[ slug ], trouble = m.on && ( m.broken || m.snag?.note );
	return row( { to: 'ayarlar/baglantilar/' + slug }, 'store', f.name, m.on ? val( trouble ? 'Kontrol et' : 'Bağlı', trouble ? 'warn' : '' ) : '' );
} );

/* ------------------------------------------------ A marketplace's order */

const at = o => 'siparisler/' + o.id;
const open = m => [ 'wait', 'new', 'picking' ].includes( m.state );
const late = m => open( m ) && m.due ? m.due * 1000 < Date.now() ? 'red' : m.due * 1000 < Date.now() + 864e5 ? 'warn' : '' : '';
/** On the order's page: its line, and the one main button. */
export const line = o => row( { to: at( o ) + '/pazar' }, 'store', o.market.name, val( open( o.market ) && o.market.due ? 'Son gün ' + when( o.market.due ) : o.market.carrier, late( o.market ) ) );
export const next = o => o.market.pick ? main( { act: 'pick' }, 'bag', 'Hazırlamaya başla' ) : o.market.state === 'picking' && o.market.code && o.state === 'ready' ? main( { to: at( o ) + '/etiket' }, 'barcode', 'Etiketi yazdır' ) : '';
export const pick = o => post( `orders/${ o.id }/market/pick`, {} );

const child = ( name, view, more = {} ) => ( { tab: 'siparisler', load: p => 'orders/' + p.id, ghost: () => ghosts( 5 ), back: p => 'siparisler/' + p.id, view: o => title( o.market ? name( o ) : 'Sipariş', `#${ o.number } · ${ o.name }` ) + ( o.market ? view( o, o.market ) : blank( 'store', 'Bu sipariş mağazandan geldi.' ) ), ...more } );

export const parcel = child( o => o.market.name, ( o, m ) => group( [
	info( 'list', 'Sipariş no', m.number ),
	m.carrier && info( 'truck', 'Kargo firması', m.carrier ),
	open( m ) && m.due && info( 'clock', 'Son gün', when( m.due, true ), late( m ) ),
	m.code && tap( { act: 'copy', cls: 'row stack', extra: { 'data-text': m.code, 'aria-label': 'Kargo kodunu kopyala' } }, `${ icon( 'copy', 21 ) }<span class="grow"><small>Kargo kodu</small>${ esc( m.code ) }</span>` ),
] ) + group( [
	m.code && open( m ) && row( { to: at( o ) + '/etiket' }, 'barcode', 'Kargo etiketi' ),
	m.link && ! open( m ) && row( { href: m.link, extra: out }, 'map', 'Kargom nerede?' ),
	row( { href: firms[ m.firm ].url, extra: out }, 'monitor', firms[ m.firm ].open ),
] ) + ( m.loose ? alarm( 'Bu siparişte mağazanla eşleşmeyen ürün var. Onun stoğu düşmedi.' ) : '' ) + hint( `${ m.name } siparişi orada ilerledikçe burada da ilerler. İptal ve iade ${ firms[ m.firm ].at } yapılır.` ) );

/* ------------------------------------------------------------- Label */

/** Code 128: how wide each bar and gap of every sign is. */
const signs = '212222222122222221121223121322131222122213122312132212221213221312231212112232122132122231113222123122123221223211221132221231213212223112312131311222321122321221312212322112322211212123212321232121111323131123131321112313132113132311211313231113231311112133112331132131113123113321133121313121211331231131213113213311213131311123311321331121312113312311332111314111221411431111111224111422121124121421141122141221112214112412122114122411142112142211241211221114413111241112134111111242121142121241114212124112124211411212421112421211212141214121412121111143111341131141114113114311411113411311113141114131311141411131211412211214211232'.match( /.{6}/g );
/** Two digits to a sign; a last single one, and a code with letters in it, sign by sign. */
export function code128( text ) {
	const pairs = /^\d\d+$/.test( text ) ? text.slice( 0, text.length - text.length % 2 ).match( /../g ).map( Number ) : [], one = c => c.charCodeAt( 0 ) - 32;
	const list = pairs.length ? [ 105, ...pairs, ...( text.length % 2 ? [ 100, one( text.at( -1 ) ) ] : [] ) ] : [ 104, ...[ ...text ].map( one ) ];
	list.push( list.reduce( ( sum, sign, i ) => sum + sign * ( i || 1 ), 0 ) % 103 );
	const widths = [ ...list.map( sign => signs[ sign ] ).join( '' ) + '2331112' ].map( Number );
	let x = 10, bars = '';
	widths.forEach( ( width, i ) => { if ( i % 2 === 0 ) bars += `M${ x } 0h${ width }v60h-${ width }z`; x += width; } );
	return `<svg viewBox="0 0 ${ x + 10 } 60" preserveAspectRatio="none" shape-rendering="crispEdges" role="img" aria-label="Kargo kodu ${ esc( text ) }"><path d="${ bars }" fill="#000"/></svg>`;
}

export const label = child( () => 'Kargo etiketi', ( o, m ) => ! m.code ? blank( 'barcode', 'Kargo kodu henüz gelmedi.' )
	: `<div class="ship-label"><div class="top"><b>${ esc( m.carrier || m.name ) }</b><span>${ esc( m.name ) }</span></div>${ code128( m.code ) }<p class="number">${ esc( m.code ) }</p>
		<div class="to"><small>Alıcı</small><b>${ esc( o.to || o.name ) }</b>${ o.address.map( esc ).join( '<br>' ) }</div>
		<ul>${ o.items.map( i => `<li><b>${ i.qty } ×</b> ${ esc( [ i.name, i.options ].filter( Boolean ).join( ', ' ) ) }</li>` ).join( '' ) }</ul>
		<div class="foot"><span>Sipariş ${ esc( m.number ) }</span><span>${ esc( boot.store ) }</span></div></div><style>@media print{@page{size:100mm 150mm;margin:0}}</style>`
	+ ( m.own ? hint( 'Bu paketi kendi kargo anlaşmanla gönderiyorsun.' ) : '' ) + main( { act: 'print' }, 'barcode', 'Yazdır' ), {
	back: p => 'siparisler/' + p.id,
	act: ( _, name ) => { if ( name !== 'print' ) return null; window.print(); return 'none'; },
} );

/* ----------------------------------------------- On the page Fatura */

export const billStrip = o => {
	const m = o.market;
	if ( ! m || ! o.file || o.biller?.test ) return '';
	return m.state === 'bad' ? alarm( `${ m.name } faturayı almadı${ m.note ? ': ' + m.note : '.' }` ) + ( m.on ? group( [ row( { act: 'market' }, 'refresh', 'Yeniden gönder' ) ] ) : '' )
		: group( [ m.state === 'sent' ? info( 'check', m.name, 'Gönderildi' ) : m.state === 'wait' ? info( 'clock', m.name, 'Gönderiliyor' ) : m.on && row( { act: 'market' }, 'out', firms[ m.firm ].to + ' gönder' ) ] );
};
export const sendBill = o => post( `orders/${ o.id }/market/bill`, {} );

/* ----------------------------------------------- What the app takes (parts.js) */

export const routes = [ ...pages, [ 'siparisler/:id/pazar', parcel ], [ 'siparisler/:id/etiket', label ] ];
export const duty = { cargo: [ 'siparisler/:id/pazar', 'siparisler/:id/etiket' ] };
export const joins = { pazar: rows };
