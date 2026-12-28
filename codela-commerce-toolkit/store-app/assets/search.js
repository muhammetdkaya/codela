/** Ara: orders, customers and products from one box. */
import { get, recall } from 'codela-panel/api';
import { esc, icon, label, title, hint, blank } from 'codela-panel/ui';
import { orderRow } from 'codela-panel/orders';
import { customerRow } from 'codela-panel/people';
import { productRow } from 'codela-panel/products';

/** What was typed stays while the owner opens a result and comes back; the list searched from comes first. */
let words = '', from = '', turn = 0;
export const searchFrom = path => { words = ''; from = path; };

const parts = { siparisler: [ 'orders', 'Siparişler', orderRow ], musteriler: [ 'customers', 'Müşteriler', customerRow ], urunler: [ 'products', 'Ürünler', productRow ] };
const source = text => 'search?q=' + encodeURIComponent( text );
function results( data ) {
	if ( ! data ) return hint( 'Sipariş numarası, müşteri ya da ürün adı yaz.' );
	const order = [ ...new Set( [ from, ...Object.keys( parts ) ] ) ].filter( key => parts[ key ] && data[ parts[ key ][ 0 ] ].length );
	return order.map( key => { const [ name, head, row ] = parts[ key ]; return label( head ) + `<div>${ data[ name ].map( row ).join( '' ) }</div>`; } ).join( '' ) || blank( 'search', `“${ words }” bulunamadı.` );
}

export const search = { tab: '', back: '',
	view: () => title( 'Ara' ) + `<label class="find">${ icon( 'search', 20 ) }<input type="search" value="${ esc( words ) }" aria-label="Ara" placeholder="Sipariş, müşteri, ürün" autocomplete="off" autocapitalize="none" spellcheck="false" enterkeyhint="search" maxlength="80"><button type="button" data-act="clear" aria-label="Temizle"${ words ? '' : ' hidden' }>${ icon( 'x', 18 ) }</button></label><div data-found aria-live="polite">${ results( words && recall( source( words ) ) ) }</div>`,
	ready( screen ) {
		const box = screen.querySelector( '.find input' );
		let timer = 0;
		box.addEventListener( 'input', () => { screen.querySelector( '[data-act=clear]' ).hidden = ! box.value; clearTimeout( timer ); timer = setTimeout( () => this.find( screen, box.value.trim() ), 300 ); } );
		box.addEventListener( 'keydown', event => { if ( event.key === 'Enter' ) box.blur(); } );
		if ( ! words ) box.focus( { preventScroll: true } );
	},
	async find( screen, text ) {
		const mine = ++turn, show = data => { if ( mine === turn && screen.querySelector( '[data-found]' ) ) { words = text; screen.querySelector( '[data-found]' ).innerHTML = results( data ); } };
		if ( text.length < 2 && ! /^\d$/.test( text ) ) { show( null ); words = ''; return; }
		show( await get( source( text ) ) );
	},
	act( _, name, __, screen ) {
		if ( name !== 'clear' ) return null;
		const box = screen.querySelector( '.find input' );
		box.value = ''; words = ''; ++turn;
		screen.querySelector( '[data-act=clear]' ).hidden = true;
		screen.querySelector( '[data-found]' ).innerHTML = results( null );
		box.focus();
	},
};
