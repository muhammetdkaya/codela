/** Ödeme linki: the products a customer asked for, as one address that opens the checkout. */
import { boot, get } from 'codela-panel/api';
import { esc, icon, money, picture, tap, row, group, hint, title, blank, ghosts, main, share } from 'codela-panel/ui';

/** "24x2-26": two of product 24, one of 26. The shop reads it back in StoreAppLink. */
export const linkTo = lines => boot.home + ( boot.home.includes( '?' ) ? '&' : '?' ) + 'al=' + lines.map( ( [ id, n ] ) => id + ( n > 1 ? 'x' + n : '' ) ).join( '-' );

const MOST = 20;
const SOURCE = 'link/products';

/** Choosing products and how many of each: the list, its buttons, and what has been chosen so far. */
export function picker( worth = l => l.price ) {
	/** Product number => { n, price, name }. */
	const chosen = new Map();
	/** Everything shown so far, one page after another. */
	let shown = [], last = 1;
	const count = l => { const n = chosen.get( l.id )?.n || 0;
		return n ? `<span class="stepper"><button type="button" data-act="less:${ l.id }" aria-label="${ esc( l.name ) }: azalt">${ icon( 'minus', 20 ) }</button><b>${ n }</b><button type="button" data-act="add:${ l.id }" aria-label="${ esc( l.name ) }: artır"${ n >= l.most ? ' disabled' : '' }>${ icon( 'plus', 20 ) }</button></span>`
			: `<button type="button" class="add" data-act="add:${ l.id }" aria-label="${ esc( l.name ) } ekle">${ icon( 'plus', 20 ) }</button>`; };
	const line = p => p.options.length
		? `<details class="picks"${ p.options.some( o => chosen.has( o.id ) ) ? ' open' : '' }><summary class="item">${ picture( p.image ) }<span class="grow"><b>${ esc( p.name ) }</b><small>${ p.options.length } seçenek</small></span>${ icon( 'down', 18 ) }</summary>${ p.options.map( o => `<div class="item option"><span class="grow"><b>${ esc( o.name ) }</b><small>${ money( worth( o ) ) }</small></span><span data-count="${ o.id }">${ count( o ) }</span></div>` ).join( '' ) }</details>`
		: `<div class="item">${ picture( p.image ) }<span class="grow"><b>${ esc( p.name ) }</b><small>${ money( worth( p ) ) }</small></span><span data-count="${ p.id }">${ count( p ) }</span></div>`;
	const list = data => shown.map( line ).join( '' ) || blank( 'box', 'Satışta ürünün yok.' );
	const rest = data => data.more ? '<button type="button" class="quiet" data-act="next">Daha fazla</button>' : '';
	return {
		chosen,
		sum: () => [ ...chosen.values() ].reduce( ( all, c ) => all + c.n * c.price, 0 ),
		view( data ) { shown = data.rows; last = 1; return `<div data-found>${ list( data ) }${ rest( data ) }</div>`; },
		/** True when the tap was one of the list's own. */
		async act( name, id, screen ) {
			if ( name === 'next' ) {
				const more = await get( SOURCE + '?page=' + ( last + 1 ) );
				last++; shown = [ ...shown, ...more.rows ];
				screen.querySelector( '[data-found]' ).innerHTML = list( more ) + rest( more );
				return true;
			}
			if ( name !== 'add' && name !== 'less' ) return false;
			const owner = shown.find( p => p.id === +id || p.options.some( o => o.id === +id ) ), l = owner?.options.find( o => o.id === +id ) || owner, n = ( chosen.get( +id )?.n || 0 ) + ( name === 'add' ? 1 : -1 );
			if ( ! l || name === 'add' && ! chosen.has( +id ) && chosen.size >= MOST ) return true;
			n > 0 ? chosen.set( +id, { n: Math.min( n, l.most ), price: worth( l ), name: owner === l ? l.name : owner.name + ' · ' + l.name, image: owner.image } ) : chosen.delete( +id );
			const cell = screen.querySelector( `[data-count="${ +id }"]` );
			cell.innerHTML = count( l );
			cell.querySelector( `[data-act^=${ name === 'less' && n > 0 ? 'less' : 'add' }]` )?.focus( { preventScroll: true } );
			return true;
		},
	};
}
export const byVoice = data => data.more ? group( [ row( { to: 'brain', cls: 'ask' }, 'mic', 'Adını söyle, ben bulayım' ) ], 'before' ) : '';

const basket = picker(), { chosen } = basket;
function total( screen ) {
	const button = screen.querySelector( '.cta .primary' );
	button.disabled = ! chosen.size;
	button.innerHTML = icon( 'share', 19 ) + ( chosen.size ? 'Linki gönder · ' + esc( money( basket.sum() ) ) : 'Önce ürün seç' );
}

export const payLink = { tab: 'siparisler', back: 'siparisler', load: () => SOURCE, ghost: () => title( 'Ödeme linki' ) + ghosts(),
	view: data => title( 'Ödeme linki', 'Müşterin açar, adresini yazar, öder.' )
		+ ( ! data.open ? group( [ row( { to: 'ayarlar/durum' }, 'store', 'Mağazan kapalı, link çalışmaz' ) ], 'before' ) : ! data.pay ? ( group( [ row( { to: 'ayarlar/odeme' }, 'card', 'Önce ödeme yöntemi aç' ) ], 'before' ) || hint( 'Önce mağaza sahibi ödeme yöntemi açmalı.' ) ) : '' )
		+ byVoice( data ) + basket.view( data ) + main( { act: 'send' }, 'share', 'Önce ürün seç' ),
	ready: screen => total( screen ),
	async act( data, name, id, screen ) {
		if ( name === 'send' ) return void await share( linkTo( [ ...chosen ].map( ( [ key, c ] ) => [ key, c.n ] ) ), 'Ödeme linkin' );
		if ( ! await basket.act( name, id, screen ) ) return null;
		total( screen );
	},
	left() { chosen.clear(); },
};
