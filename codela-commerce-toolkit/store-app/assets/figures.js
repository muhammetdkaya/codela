/** Under Raporlar: how far visitors get, what is left of the sales, and the orders as an Excel file. */
import { boot, get, post, forget, remember } from 'codela-panel/api';
import { esc, icon, money, tap, val, row, group, hint, title, blank, ghosts, unit, save, picture, toast } from 'codela-panel/ui';
import { pick, number, percent } from 'codela-panel/reports';
import { stateName } from 'codela-panel/orders';
import { workbook, hand } from 'codela-panel/xlsx';

const load = name => ( _, filter ) => `reports/${ name }?period=${ pick( filter )[ 0 ] }`;
/** The page of something that is still off: one sentence and one button. */
const closed = ( name, text ) => title( name, text ) + `<div class="cta open">${ tap( { act: 'begin', cls: 'primary' }, icon( 'plus', 19 ) + 'Başlat' ) }</div>`;
const period = () => pick( new URLSearchParams( location.search ).get( 'durum' ) || 'all' )[ 0 ];
const open = async ( slug, message, page ) => {
	await post( 'reports/open', { slug } );
	[ 'reports', 'modules', 'products' ].forEach( forget );
	await get( page.includes( '?' ) ? page : `${ page }?period=${ period() }` );
	toast( message );
	return 'stay';
};
const line = ( name, value, share, note = '', tone = '' ) => `<li${ tone && ` class="${ tone }"` }><span><b>${ esc( name ) }</b><span>${ esc( value ) }</span></span><i style="--w:${ Math.min( 100, Math.max( share > 0 ? 1 : 0, share ) ).toFixed( 1 ) }%"></i>${ note && `<small>${ esc( note ) }</small>` }</li>`;

/* ---------------------------------------------------------- Visitors */

const names = { visit: 'Mağazaya girdi', product: 'Ürüne baktı', cart: 'Sepete ekledi', checkout: 'Ödemeye geçti', order: 'Sipariş verdi' };
/** Where most people are lost, and the page that helps. Said only when there are enough of them to mean something. */
function leak( s ) {
	if ( s.visit < 100 ) return '';
	const tips = [
		[ s.product / s.visit, .3, 'Girenlerin çoğu ürüne bakmadan çıkıyor. Ana sayfada en çok satanları öne al.', 'vitrin', 'Vitrini aç' ],
		[ s.cart / ( s.product || 1 ), .05, 'Bakanların azı sepete ekliyor. Fotoğrafı, fiyatı ve açıklamayı gözden geçir.', 'urunler', 'Ürünleri aç' ],
		[ s.checkout / ( s.cart || 1 ), .4, 'Sepete ekleyenlerin çoğu ödemeye geçmiyor. Kargo ücretini gözden geçir.', 'ayarlar/kargo', 'Kargo ayarını aç' ],
		[ s.order / ( s.checkout || 1 ), .4, 'Ödeme sayfasından dönen çok. Kartla ödeme ya da havale açık mı, bak.', 'ayarlar/odeme', 'Ödeme yöntemlerini aç' ],
	].filter( ( [ rate, low ] ) => rate < low ).sort( ( a, b ) => a[ 0 ] / a[ 1 ] - b[ 0 ] / b[ 1 ] )[ 0 ];
	return tips ? hint( tips[ 2 ] ) + group( [ row( { to: tips[ 3 ] }, 'spark', tips[ 4 ] ) ] ) : '';
}
export const steps = { tab: 'raporlar', back: 'raporlar', load: load( 'steps' ), ghost: () => title( 'Dönüşüm hunisi' ) + ghosts( 5 ),
	view( d, _, filter ) {
		if ( ! d.on ) return closed( 'Dönüşüm hunisi', 'Mağazana kaç kişi girdi, kaçı ürüne baktı, kaçı aldı? Bugünden saymaya başlar. Çerez kullanmaz, kimseyi tanımaz.' );
		const s = d.steps, since = d.since && new Date( d.since + 'T12:00' ).toLocaleDateString( 'tr-TR', { day: 'numeric', month: 'long' } );
		return title( 'Dönüşüm hunisi', since ? since + ' gününden beri' : pick( filter )[ 2 ] ) + ( ! s.visit ? blank( 'people', 'İlk ziyaretçinle dolmaya başlar.' )
			: `<ul class="shares">${ Object.entries( names ).map( ( [ key, name ] ) => line( name, number( s[ key ] ) + ( key === 'visit' ? '' : ' · ' + percent( s[ key ] / s.visit ) ), s[ key ] / s.visit * 100 ) ).join( '' ) }</ul>` + hint( 'Aynı kişi bir günde bir kez sayılır. Sen ve ekibin sayılmazsınız.' ) + leak( s ) );
	},
	act: ( _, name ) => name === 'begin' ? open( 'visitor-count', 'Saymaya başladı', 'reports/steps' ) : null,
};

/* ------------------------------------------------------ What is left */

export const profit = { tab: 'raporlar', back: 'raporlar', load: load( 'profit' ), ghost: () => title( 'Kârlılık' ) + '<div class="ghost-big" aria-hidden="true"></div>' + ghosts( 4 ),
	view( d, _, filter ) {
		if ( ! d.on ) return closed( 'Kârlılık', 'Ürünün maliyeti, kargo, kart kesintisi ve reklam düşünce sana ne kaldı? Rakamları bir kez yazarsın, gerisini hesaplar.' );
		const deep = page => ( { act: `open:raporlar/karlilik/${ page }:${ filter }` } );
		const ask = d.unknown.length && row( deep( 'maliyet' ), 'tag', 'Maliyeti yazılmamış', val( d.unknown.length + ' ürün', 'warn' ) );
		const costs = row( deep( 'gider' ), 'sliders', 'Kargo, kart ve reklam gideri', val( d.costs.told ? '' : 'Yaz', 'warn' ) );
		if ( ! d.count ) return title( 'Kârlılık', pick( filter )[ 2 ] ) + blank( 'bank', 'Bu dönemde satış yok.' ) + group( [ costs ] );
		// Before anything is written down there is nothing to work out: sales are not what is left.
		if ( ! d.costs.told && ! d.rows.length ) return title( 'Kârlılık', 'Bu ikisini bir kez yaz, sana ne kaldığını hesaplayalım.' ) + group( [ ask, costs ] );
		const share = d.left / ( d.sales || 1 ), of = ( name, sum ) => sum ? line( name, '−' + money( sum ), sum / ( d.sales || 1 ) * 100 ) : '';
		const cargo = [ d.labels && `${ number( d.labels ) } gönderide Geliver ücreti`, d.averages && `${ number( d.averages ) } gönderide ortalama ücret` ].filter( Boolean ).join( ', ' );
		return title( 'Kârlılık' ) + `<div class="sales"><small>${ pick( filter )[ 2 ] }, ${ number( d.count ) } satıştan sana kalan</small><strong>${ money( Math.round( d.left ) ) }</strong><span class="delta ${ d.left < 0 ? 'down' : 'up' }">${ d.left < 0 ? 'Bu dönem zarar ettin' : `Her 100 ${ boot.currency } satışın ${ number( Math.round( share * 100 ) ) } ${ boot.currency }’si` }</span></div>` +
			( ask ? group( [ ask ] ) + hint( 'Bu ürünlerin maliyeti henüz düşülmedi; sana kalan bundan az.' ) : '' ) +
			`<ul class="shares">${ line( 'Satış', money( d.sales ), 100, '', 'good' ) }${ of( 'Ürün maliyeti', d.goods ) }${ of( 'Kargo', d.cargo ) }${ of( 'Kart kesintisi', d.card ) }${ of( 'Pazaryeri kesintisi', d.market ) }${ of( 'Reklam', d.ads ) }</ul>` +
			group( [ d.rows.length && row( deep( 'urunler' ), 'box', 'Hangi ürün ne kazandırdı?' ), costs ] ) +
			hint( ( cargo ? cargo + ' kullanıldı. ' : '' ) +
				( d.market ? 'Pazaryeri kesintisi tahminidir. ' : '' ) + 'Vergi, kira ve maaş dahil değil.' + ( d.lost ? ` Silinen ${ number( d.lost ) } ürünün maliyeti bilinmiyor.` : '' ) );
	},
	act: ( _, name ) => name === 'begin' ? open( 'profit', 'Kârlılık açıldı', 'reports/profit' ) : null,
};

const part = ( name, view, more = {} ) => ( { tab: 'raporlar', back: 'raporlar/karlilik', load: load( 'profit' ), ghost: () => title( name ) + ghosts( 4 ), view: ( d, _, filter ) => title( name, more.sub === false ? '' : pick( filter )[ 2 ] ) + view( d, filter ), ...more } );
/** The answer is the same page worked out again: kept for this period, forgotten for the others. */
const again = ( path, body ) => post( path, { ...body, period: period() } ).then( d => { forget( 'reports/profit' ); forget( 'products' ); remember( `reports/profit?period=${ period() }`, d ); toast( 'Kaydedildi' ); return 'back'; } );

export const spend = part( 'Giderler', d => `<form>${ group( [
	unit( 'cargo', 'Bir kargo', d.costs.cargo, boot.currency, { placeholder: '0' } ),
	unit( 'card', 'Kart kesintisi', d.costs.card, '%', { placeholder: '0' } ),
	d.markets && unit( 'market', 'Pazaryeri kesintisi', d.costs.market, '%', { placeholder: '0' } ),
	unit( 'ads', 'Aylık reklam', d.costs.ads, boot.currency, { placeholder: '0' } ),
] ) }${ hint( 'Ortalamasını yazman yeter. Kart kesintisi, ödeme firmanın aldığı yüzdedir.' ) }${ save() }</form>`, { sub: false, submit: ( d, data ) => again( 'reports/profit/costs', { market: d.costs.market, ...data } ) } );

export const goods = part( 'Ürün maliyeti', d => ! d.unknown.length ? blank( 'check', 'Satılan her ürünün maliyeti yazılı.' ) : `<form>${ group( d.unknown.map( p => `<label class="field unit cost">${ picture( p.image ) }<span>${ esc( p.name ) }</span><span><input name="${ p.id }" autocomplete="off" inputmode="decimal" placeholder="0" aria-label="${ esc( p.name ) }: maliyeti">${ esc( boot.currency ) }</span></label>` ) ) }${ hint( 'Bir adedi sana kaça geliyor? Bilmediğini boş bırak. Müşteri görmez.' ) }${ save() }</form>`,
	{ sub: false, submit: ( _, data ) => again( 'reports/profit/goods', { costs: Object.fromEntries( Object.entries( data ).filter( ( [ , v ] ) => v.trim() ) ) } ) } );

export const earned = part( 'Ne kazandırdı?', d => d.rows.map( p => {
	const inside = `${ picture( p.image ) }<span class="grow"><b>${ esc( p.name ) }</b><small>${ number( p.count ) } adet · maliyeti ${ money( p.cost ) }</small></span><span class="end${ p.left < 0 ? ' red' : '' }">${ money( p.left ) }</span>`;
	return p.id ? tap( { to: `urunler/${ p.id }/fiyat`, cls: 'item' }, inside ) : `<div class="item">${ inside }</div>`;
} ).join( '' ) + hint( 'Satış fiyatından ürünün maliyeti düşüldü.' ) );

/* ------------------------------------------------------------- Excel */

const spans = [ [ 'week', 'Son 7 gün' ], [ 'month', 'Bu ay' ], [ 'last', 'Geçen ay' ], [ 'year', 'Bu yıl' ] ];
const date = text => text.split( ' ' )[ 0 ].split( '-' ).reverse().join( '.' ) + text.slice( 10 );
/** Two sheets: an order on each line for the accountant, and what was in them. */
export const table = rows => workbook( [
	{ name: 'Siparişler', widths: [ 10, 17, 24, 22, 14, 16, 22, 40, 12, 12, 12, 13, 12, 13 ], money: [ 8, 9, 10, 11, 12, 13 ], rows: [ [ 'Sipariş', 'Tarih', 'Müşteri', 'Firma', 'İl', 'Durum', 'Ödeme', 'Ürünler', 'İndirim', 'Kargo', 'KDV', 'Toplam', 'İade', 'Kalan' ],
		...rows.map( o => [ o.number, date( o.at ), o.name, o.company, o.city, stateName( o ), o.via || o.method, o.goods.map( g => ( g[ 2 ] === 1 ? '' : g[ 2 ] + ' × ' ) + g[ 0 ] ).join( ', ' ), o.discount, o.shipping, o.tax, o.total, o.refunded, Math.round( ( o.total - o.refunded ) * 100 ) / 100 ] ) ] },
	{ name: 'Ürünler', widths: [ 10, 17, 40, 16, 9, 13 ], money: [ 5 ], rows: [ [ 'Sipariş', 'Tarih', 'Ürün', 'Stok kodu', 'Adet', 'Tutar' ], ...rows.flatMap( o => o.goods.map( g => [ o.number, date( o.at ), g[ 0 ], g[ 1 ], g[ 2 ], g[ 3 ] ] ) ) ] },
] );
export const excel = { tab: 'raporlar', back: 'raporlar', load: () => 'reports?period=week', ghost: () => title( 'Excel’e aktar' ) + ghosts( 4 ),
	view( d ) {
		if ( ! d.tools[ 'accounting-export' ] ) return closed( 'Excel’e aktar', 'Siparişlerini Excel dosyası olarak indir, muhasebecine gönder.' );
		return title( 'Excel’e aktar', 'Siparişlerini dosya olarak indir, muhasebecine gönder.' ) + `<form data-form="excel"><div role="radiogroup" aria-label="Hangi dönem?">${ group( spans.map( ( [ key, name ], i ) => `<label class="row option"><input type="radio" name="span" value="${ key }"${ i === 2 ? ' checked' : '' }><span class="grow">${ name }</span><span class="pick"></span></label>` ), 'plain' ) }</div>${ save( 'Dosyayı hazırla', 'download' ) }</form>`;
	},
	act: ( _, name ) => name === 'begin' ? open( 'accounting-export', 'Excel’e aktarma açıldı', 'reports?period=week' ) : null,
	async submit( _, { span } ) {
		const rows = [];
		let answer, page = 1;
		do {
			answer = await get( `reports/sheet?span=${ span }&page=${ page++ }` );
			rows.push( ...answer.rows );
		} while ( answer.more && page <= 200 );
		forget( 'reports/sheet' );
		if ( ! rows.length ) { toast( 'Bu dönemde sipariş yok', 'alert' ); return; }
		if ( await hand( table( rows ), `siparisler-${ answer.from }-${ answer.to }.xlsx` ) ) toast( rows.length + ' sipariş dosyada' );
	},
};
