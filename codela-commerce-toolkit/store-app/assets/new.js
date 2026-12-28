/** Yeni sipariş: a sale made on the phone or over the counter. First what, then to whom. */
import { boot, post, remember, forget } from 'codela-panel/api';
import { esc, money, tap, group, hint, label, title, ghosts, main, save, field, unit, select, option, toast } from 'codela-panel/ui';
import { picker, byVoice } from 'codela-panel/link';

const basket = picker( l => l.gross ), { chosen } = basket;
const cents = value => Math.round( value * 10 ** boot.decimals ) / 10 ** boot.decimals;
/** "1.250,50" as it is typed in this shop; the server reads it by the same rule. */
const typed = text => { const n = String( text || '' ).trim().split( boot.comma === ',' ? '.' : ',' ).join( '' ).replace( boot.comma, '.' ); return n === '' ? 0 : +n; };
const pays = { ship: [ [ 'paid', 'Ödendi' ], [ 'wire', 'Havale bekliyorum' ], [ 'door', 'Kapıda ödeyecek' ] ], hand: [ [ 'cash', 'Nakit' ], [ 'card', 'Kart' ], [ 'paid', 'Havale' ] ] };
let key = '';

export const newOrder = { tab: 'siparisler', back: 'siparisler', load: () => 'link/products', ghost: () => title( 'Yeni sipariş' ) + ghosts(),
	view: data => title( 'Yeni sipariş', 'Ne sattın?' ) + byVoice( data ) + basket.view( data ) + main( { to: 'siparisler/yeni/musteri' }, '', 'Devam' ),
	ready( screen ) {
		const button = screen.querySelector( '.cta .primary' );
		button.innerHTML = chosen.size ? 'Devam · ' + esc( money( basket.sum() ) ) : 'Önce ürün seç';
		button.toggleAttribute( 'inert', ! chosen.size );
		button.style.opacity = chosen.size ? '' : .5;
	},
	async act( data, name, id, screen ) { if ( ! await basket.act( name, id, screen ) ) return null; this.ready( screen ); },
	left() { chosen.clear(); key = ''; },
};

/** What delivery costs for this basket by the shop's own rule. */
const usual = ( { mode, fee, limit } ) => mode === 'fixed' || mode === 'threshold' && basket.sum() < +limit ? String( fee ).replace( '.', boot.comma ) : '';

export const newBuyer = { tab: 'siparisler', back: 'siparisler/yeni', load: () => 'orders/new', ghost: () => title( 'Yeni sipariş' ) + ghosts( 4 ),
	view( o ) {
		if ( ! chosen.size ) return title( 'Yeni sipariş' ) + main( { to: 'siparisler/yeni' }, '', 'Ürün seç' );
		const seg = ( way, name, on ) => tap( { act: 'way:' + way, cls: 'seg', extra: { 'aria-pressed': String( on ) } }, name );
		const pay = way => `<div data-way="${ way }"${ way === 'ship' ? '' : ' hidden' }><div role="radiogroup" aria-label="Ödeme">${ group( pays[ way ].map( ( [ value, name ], i ) => option( 'pay_' + way, value, name, ! i ) ), 'plain' ) }</div></div>`;
		return title( 'Yeni sipariş', [ ...chosen.values() ].map( c => ( c.n > 1 ? c.n + ' × ' : '' ) + c.name ).join( ', ' ) ) +
			`<form><div class="segs" role="group" aria-label="Nasıl teslim edeceksin?">${ seg( 'ship', 'Kargoyla', true ) }${ seg( 'hand', 'Elden', false ) }</div><input type="hidden" name="way" value="ship">
			${ group( [ field( 'name', 'Alıcı', '', { maxlength: 120, autocomplete: 'off' } ), field( 'phone', 'Telefon', '', { type: 'tel', inputmode: 'tel', maxlength: 30 } ),
				`<div data-way="ship">${ field( 'street', 'Adres', '', { maxlength: 200 } ) }${ field( 'city', 'İlçe', '', { maxlength: 80 } ) }${ o.states.length ? select( 'state', 'İl', '', [ [ '', 'Seç' ], ...o.states.map( s => [ s.code, s.name ] ) ] ) : field( 'state', 'İl', '', { maxlength: 80 } ) }</div>`,
				field( 'email', 'E-posta', '', { type: 'email', inputmode: 'email', autocapitalize: 'off', placeholder: 'İsteğe bağlı' } ) ] ) }
			${ label( 'Ödeme' ) }${ pay( 'ship' ) }${ pay( 'hand' ) }<div data-way="ship">${ hint( 'Kartla kendisi ödeyecekse Ödeme linki gönder.' ) }</div>
			<div class="gap"></div>${ group( [ `<div data-way="ship">${ unit( 'fee', 'Kargo ücreti', usual( o.shipping ), boot.currency, { placeholder: 'Ücretsiz' } ) }</div>`, unit( 'discount', 'İndirim', '', boot.currency, { placeholder: 'Yok' } ) ] ) }${ save( 'Siparişi oluştur' ) }</form>`;
	},
	act( o, name, way, screen ) {
		if ( name !== 'way' ) return null;
		screen.querySelector( '[name=way]' ).value = way;
		screen.querySelectorAll( '.seg' ).forEach( el => el.setAttribute( 'aria-pressed', String( el.dataset.act === 'way:' + way ) ) );
		screen.querySelectorAll( '[data-way]' ).forEach( el => { el.hidden = el.dataset.way !== way; } );
		this.count( screen );
	},
	total( form ) {
		const data = Object.fromEntries( new FormData( form ) ), off = typed( data.discount ), fee = data.way === 'ship' ? typed( data.fee ) : 0;
		return { data, bad: ! ( off >= 0 && fee >= 0 ) || off > basket.sum(), total: cents( basket.sum() - off + fee ) };
	},
	count( screen ) {
		const form = screen.querySelector( 'form' ), { total, bad } = this.total( form ), button = form.querySelector( '[type=submit]' );
		button.textContent = 'Siparişi oluştur' + ( bad ? '' : ' · ' + money( total ) );
	},
	ready( screen ) {
		const form = screen.querySelector( 'form' );
		if ( ! form ) return;
		form.addEventListener( 'input', () => this.count( screen ) );
		this.count( screen );
	},
	async submit( o, _, form ) {
		const { data, total } = this.total( form );
		key ||= [ ...crypto.getRandomValues( new Uint8Array( 12 ) ) ].map( n => n.toString( 36 ).padStart( 2, '0' ) ).join( '' );
		const order = await post( 'orders/new', { key, way: data.way, pay: data[ 'pay_' + data.way ], lines: Object.fromEntries( [ ...chosen ].map( ( [ id, c ] ) => [ id, c.n ] ) ), fee: data.fee || '', discount: data.discount || '', total,
			...Object.fromEntries( [ 'name', 'phone', 'email', 'street', 'city', 'state' ].map( k => [ k, data.way === 'hand' && [ 'street', 'city', 'state' ].includes( k ) ? '' : data[ k ] || '' ] ) ) } )
			// A price has changed meanwhile: the choice starts again with today's.
			.catch( error => { if ( error.code === 'changed' ) { chosen.clear(); forget( 'link/' ); } throw error; } );
		for ( const part of [ 'orders', 'home', 'products', 'link/', 'reports', 'customers', 'notices' ] ) forget( part );
		remember( 'orders/' + order.id, order );
		chosen.clear(); key = '';
		toast( 'Sipariş oluştu' );
		return 'replace:siparisler/' + order.id;
	},
};
