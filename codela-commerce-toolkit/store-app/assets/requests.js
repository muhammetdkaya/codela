/** Talepler: who asked for an offer. The first page and the list of a site that offers a service. */
import { boot, post, remember, forget } from 'codela-panel/api';
import { welcome } from 'codela-panel/phone';
import { esc, icon, tap, when, row, stack, group, choice, label, title, blank, ghosts, toast } from 'codela-panel/ui';

const states = { open: 'Yeni', review: 'Görüşülüyor', done: 'Bitti' };
const who = r => r.name || 'İsimsiz';
const line = r => tap( { to: 'talepler/' + r.id, cls: 'item' + ( r.status === 'open' ? '' : ' read' ) },
	`<span class="face" aria-hidden="true">${ esc( [ ...who( r ) ][ 0 ].toLocaleUpperCase( 'tr' ) ) }</span><span class="grow"><b>${ esc( who( r ) ) }</b><small>${ esc( r.text ) }</small></span><span class="end"><small>${ esc( when( r.at ) ) }${ r.status === 'open' ? '<i class="new"></i><span class="sr">Yeni</span>' : '' }</small></span>` );

export const requests = { root: true, tab: 'talepler',
	load: ( _, filter ) => 'requests?filter=' + filter, ghost: () => title( 'Talepler' ) + ghosts( 5 ), rows: line,
	view: ( data, _, filter ) => title( 'Talepler', states[ filter ] || '' ) + `<div data-list>${ data.rows.map( line ).join( '' ) || blank( 'inbox', filter === 'all' ? 'Sitenden teklif isteyen burada görünür.' : 'Burada talep yok.' ) }</div>` +
		( data.more ? '<button type="button" class="quiet" data-act="more">Daha fazla</button>' : '' ),
	menu: filter => [ [ 'all', 'Hepsi' ], ...Object.entries( states ) ].map( ( [ key, name ] ) => ( { act: 'filter:' + key, name, on: key === filter } ) ),
};

export const request = { tab: 'talepler', back: 'talepler', load: p => 'requests/' + p.id, ghost: () => ghosts( 5 ),
	view: r => title( who( r ), when( r.at, true ) ) +
		group( [ r.phone && row( { href: 'tel:' + r.phone.replace( /[^\d+]/g, '' ) }, 'call', r.phone ), r.email && row( { href: 'mailto:' + r.email }, 'mail', r.email ) ] ) +
		group( [ stack( 'message', 'Yazdığı', r.text.split( '\n' ) ) ] ) +
		label( 'Durumu' ) + `<div role="radiogroup" aria-label="Durumu">${ group( Object.entries( states ).map( ( [ key, name ] ) => choice( 'move:' + key, name, r.status === key ) ), 'plain' ) }</div>`,
	async act( r, name, to ) {
		if ( name !== 'move' || to === r.status ) return;
		const fresh = await post( 'requests/' + r.id, { to, from: r.status } );
		for ( const key of [ 'requests', 'home' ] ) forget( key );
		remember( 'requests/' + r.id, fresh );
		toast( 'Kaydedildi' );
		return 'stay';
	},
};

/** The first page: how many wait, then the newest of them. */
export const desk = { load: 'home', ghost: () => '<div class="ghost-big" aria-hidden="true"></div>' + ghosts( 3 ),
	view: data => ( data.all
		? tap( { act: 'open:talepler:open', cls: 'sales' }, `<small>Yeni talepler${ icon( 'next', 14 ) }</small><strong>${ data.open }</strong><span>Bu ay ${ data.month } talep geldi</span>` ) +
			'<h2>Cevap bekleyenler</h2>' + ( data.rows.map( line ).join( '' ) || blank( 'check', 'Bekleyen talep yok.' ) )
		: title( 'Siten hazır', 'İlk teklif isteğin gelince burada görünür.' ) + `<div class="cta">${ tap( { href: boot.look, cls: 'outline' }, icon( 'eye', 19 ) + 'Sitemi gör' ) }</div>` ) + welcome(),
};
