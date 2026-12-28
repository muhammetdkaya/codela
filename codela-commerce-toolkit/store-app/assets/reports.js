/** Raporlar: what was sold in a period, the best sellers and where the buyers came from. */
import { esc, money, picture, tap, val, row, group, title, blank, ghosts } from 'codela-panel/ui';
import { change, hours, daily, readable } from 'codela-panel/chart';

// Address filter => what the server calls it, the tab, the line above the total, what it is compared with.
const periods = {
	gun: [ 'day', 'Bugün', 'Bugün', 'dünün bu saatine göre' ],
	all: [ 'week', '7 gün', 'Son 7 gün', 'önceki 7 güne göre' ],
	ay: [ 'month', '30 gün', 'Son 30 gün', 'önceki 30 güne göre' ],
};
export const pick = filter => periods[ filter ] || periods.all;
const load = ( _, filter ) => `reports?period=${ pick( filter )[ 0 ] }`;
export const number = n => Number( n ).toLocaleString( 'tr-TR', { maximumFractionDigits: 2 } );
/** 0,8 but 12: a small share needs its decimal. */
export const percent = share => '%' + ( share * 100 ).toLocaleString( 'tr-TR', { maximumFractionDigits: share < .1 ? 1 : 0 } );
const from = s => ( { ad: s.name + ' reklamı', site: s.name, direct: 'Doğrudan gelen', manual: 'Elle eklenen', unknown: 'Bilinmeyen' }[ s.kind ] );

const tabs = filter => `<div class="segs" role="group" aria-label="Dönem">${ Object.entries( periods ).map( ( [ key, [ , name ] ] ) => tap( { act: 'filter:' + key, cls: 'seg', extra: { 'aria-pressed': String( pick( filter ) === periods[ key ] ) } }, name ) ).join( '' ) }</div>`;
const none = title( 'Raporlar' ) + blank( 'monitor', 'İlk siparişinle dolmaya başlar.' );

export const reports = {
	root: true, load,
	ghost: () => title( 'Raporlar' ) + '<div class="ghost-big" aria-hidden="true"></div>' + ghosts( 3 ),
	view( d, _, filter ) {
		if ( ! d.started ) return none;
		const [ , , name, versus ] = pick( filter ), day = d.period === 'day', deep = page => ( { act: `open:raporlar/${ page }:${ filter }` } );
		const stats = [ [ 'Sipariş', number( d.count ) ], [ 'Ort. sepet', money( Math.round( d.average ) ) ], [ 'Satılan ürün', number( d.units ) ] ];
		return title( 'Raporlar' ) + tabs( filter )
			+ `<div class="sales"><small data-sub>${ name }</small><strong data-total>${ money( d.total ) }</strong><span data-delta>${ change( d.total, d.before, versus ) }</span></div>${ day ? hours( d ) : daily( d.days ) }`
			+ `<dl class="stats">${ stats.map( ( [ label, value ] ) => `<div><dt>${ label }</dt><dd>${ esc( value ) }</dd></div>` ).join( '' ) }</dl>`
			+ group( [
				'visitor-count' in d.tools && row( deep( 'huni' ), 'filter', 'Dönüşüm hunisi', val( d.steps ? percent( d.steps.order / ( d.steps.visit || 1 ) ) : 'Başlat' ) ),
				d.waiting.count && row( { act: 'open:siparisler:wait' }, 'bank', 'Ödeme bekleyen', val( money( d.waiting.total ), 'warn' ) ),
				d.products.length && row( deep( 'urunler' ), 'box', 'En çok satanlar', val( d.products[ 0 ].name ) ),
				d.sources[ 0 ] && d.sources[ 0 ].kind !== 'unknown' && row( deep( 'kaynak' ), 'store', 'Satış nereden geldi', val( from( d.sources[ 0 ] ) ) ),
			] ) + group( [
				'profit' in d.tools && row( deep( 'karlilik' ), 'bank', 'Kârlılık', val( d.tools.profit ? '' : 'Başlat' ) ),
				'accounting-export' in d.tools && row( { to: 'raporlar/excel' }, 'doc', 'Excel’e aktar' ),
			] );
	},
	ready: readable,
};

const inner = ( name, list ) => ( { back: 'raporlar', tab: 'raporlar', load, ghost: () => title( name ) + ghosts( 5 ),
	view: ( d, _, filter ) => title( name, pick( filter )[ 2 ] ) + ( list( d ) || blank( 'monitor', 'Bu dönemde satış yok.' ) ) } );

export const soldRow = p => {
	const inside = `${ picture( p.image ) }<span class="grow"><b>${ esc( p.name ) }</b><small>${ number( p.count ) } adet</small></span><span class="end">${ money( p.total ) }</span>`;
	return p.id ? tap( { to: 'urunler/' + p.id, cls: 'item' }, inside ) : `<div class="item">${ inside }</div>`;
};
export const best = inner( 'En çok satanlar', d => d.products.map( soldRow ).join( '' ) );

export const origin = inner( 'Satış nereden geldi', d => {
	const all = d.sources.reduce( ( sum, s ) => sum + s.total, 0 ) || 1;
	return d.sources.length && `<ul class="shares">${ d.sources.map( s => `<li><span><b>${ esc( from( s ) ) }</b><span>${ money( s.total ) } · %${ Math.round( s.total / all * 100 ) }</span></span><i style="--w:${ Math.max( 1, s.total / all * 100 ).toFixed( 1 ) }%"></i><small>${ number( s.count ) } sipariş</small></li>` ).join( '' ) }</ul>`;
} );
