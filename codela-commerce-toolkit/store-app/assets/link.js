/** Ödeme linki: the products a customer asked for, as one address that opens the checkout. */
import { boot, get, recall } from 'codela-panel/api';
import { esc, icon, money, picture, tap, row, group, hint, title, blank, ghosts, main, share } from 'codela-panel/ui';

/** "24x2-26": two of product 24, one of 26. The shop reads it back in StoreAppLink. */
export const linkTo = lines => boot.home + ( boot.home.includes( '?' ) ? '&' : '?' ) + 'al=' + lines.map( ( [ id, n ] ) => id + ( n > 1 ? 'x' + n : '' ) ).join( '-' );

const MOST = 20;
/** Product number => { n, price }. Kept while the owner searches; forgotten when the page is left. */
const chosen = new Map();
const SOURCE = 'link/products';

const count = l => { const n = chosen.get( l.id )?.n || 0;
	return n ? `<span class="stepper"><button type="button" data-act="less:${ l.id }" aria-label="${ esc( l.name ) }: azalt">${ icon( 'minus', 20 ) }</button><b>${ n }</b><button type="button" data-act="add:${ l.id }" aria-label="${ esc( l.name ) }: artır"${ n >= l.most ? ' disabled' : '' }>${ icon( 'plus', 20 ) }</button></span>`
		: `<button type="button" class="add" data-act="add:${ l.id }" aria-label="${ esc( l.name ) } ekle">${ icon( 'plus', 20 ) }</button>`; };
const line = p => p.options.length
	? `<details class="picks"${ p.options.some( o => chosen.has( o.id ) ) ? ' open' : '' }><summary class="item">${ picture( p.image ) }<span class="grow"><b>${ esc( p.name ) }</b><small>${ p.options.length } seçenek</small></span>${ icon( 'down', 18 ) }</summary>${ p.options.map( o => `<div class="item option"><span class="grow"><b>${ esc( o.name ) }</b><small>${ money( o.price ) }</small></span><span data-count="${ o.id }">${ count( o ) }</span></div>` ).join( '' ) }</details>`
	: `<div class="item">${ picture( p.image ) }<span class="grow"><b>${ esc( p.name ) }</b><small>${ money( p.price ) }</small></span><span data-count="${ p.id }">${ count( p ) }</span></div>`;
const every = data => data.rows.flatMap( p => p.options.length ? p.options : [ p ] );

let words = '', turn = 0;
const source = page => `${ SOURCE }?search=${ encodeURIComponent( words ) }` + ( page > 1 ? '&page=' + page : '' );
/** Everything shown so far: the pages of the present search, one after another. */
let shown = [];
const list = data => shown.map( line ).join( '' ) || blank( 'box', words ? 'Bu adla satılan ürün yok.' : 'Satışta ürünün yok.' );
const rest = data => data.more ? '<button type="button" class="quiet" data-act="next">Daha fazla</button>' : '';

function total( screen ) {
	const button = screen.querySelector( '.cta .primary' ), sum = [ ...chosen.values() ].reduce( ( all, c ) => all + c.n * c.price, 0 );
	button.disabled = ! chosen.size;
	button.innerHTML = icon( 'share', 19 ) + ( chosen.size ? 'Linki gönder · ' + esc( money( sum ) ) : 'Önce ürün seç' );
}

export const payLink = { tab: 'siparisler', back: 'siparisler', load: () => `${ SOURCE }?search=`, ghost: () => title( 'Ödeme linki' ) + ghosts(),
	view( data ) {
		words = ''; shown = data.rows;
		return title( 'Ödeme linki', 'Müşterin açar, adresini yazar, öder.' )
			+ ( ! data.open ? group( [ row( { to: 'ayarlar/durum' }, 'store', 'Mağazan kapalı, link çalışmaz' ) ], 'before' ) : ! data.pay ? group( [ row( { to: 'ayarlar/odeme' }, 'card', 'Önce ödeme yöntemi aç' ) ], 'before' ) : '' )
			+ ( data.rows.length ? `<label class="find">${ icon( 'search', 20 ) }<input type="search" placeholder="Ürün ara" aria-label="Ürün ara" autocomplete="off" enterkeyhint="search" maxlength="80"></label>` : '' )
			+ `<div data-found>${ list( data ) }${ rest( data ) }</div>` + main( { act: 'send' }, 'share', 'Önce ürün seç' );
	},
	ready( screen ) {
		total( screen );
		const box = screen.querySelector( '.find input' );
		let timer = 0;
		box?.addEventListener( 'input', () => { clearTimeout( timer ); timer = setTimeout( () => this.find( screen, box.value.trim() ), 250 ); } );
	},
	async find( screen, text, page = 1 ) {
		const mine = ++turn;
		words = text;
		const data = ( page === 1 && recall( source( 1 ) ) ) || await get( source( page ) );
		if ( mine !== turn || ! screen.querySelector( '[data-found]' ) ) return;
		shown = page === 1 ? data.rows : [ ...shown, ...data.rows ];
		this.page = page;
		screen.querySelector( '[data-found]' ).innerHTML = list( data ) + rest( data );
	},
	async act( data, name, id, screen ) {
		if ( name === 'next' ) return void await this.find( screen, words, ( this.page || 1 ) + 1 );
		if ( name === 'send' ) return void await share( linkTo( [ ...chosen ].map( ( [ key, c ] ) => [ key, c.n ] ) ), 'Ödeme linkin' );
		if ( name !== 'add' && name !== 'less' ) return null;
		const l = every( { rows: shown } ).find( x => x.id === +id ), n = ( chosen.get( +id )?.n || 0 ) + ( name === 'add' ? 1 : -1 );
		if ( ! l || name === 'add' && ! chosen.has( +id ) && chosen.size >= MOST ) return;
		n > 0 ? chosen.set( +id, { n: Math.min( n, l.most ), price: l.price } ) : chosen.delete( +id );
		const cell = screen.querySelector( `[data-count="${ +id }"]` );
		cell.innerHTML = count( l );
		cell.querySelector( `[data-act^=${ name === 'less' && n > 0 ? 'less' : 'add' }]` )?.focus( { preventScroll: true } );
		total( screen );
	},
	left() { chosen.clear(); words = ''; },
};
