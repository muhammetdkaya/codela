/** Siparişi düzenle: how many, which size, and where it goes. A piece keeps the price it was sold for. */
import { boot, post, remember, forget } from 'codela-panel/api';
import { esc, money, picture, group, hint, title, label, blank, ghosts, save, field, select, toggle, icon, toast } from 'codela-panel/ui';

const cents = value => Math.round( value * 10 ** boot.decimals ) / 10 ** boot.decimals;

const line = i => `<div data-line="${ i.id }"><div class="line back">${ picture( i.image, 26 ) }<span class="grow"><b>${ esc( i.name ) }</b><small data-sum></small></span>${ i.most
	? `<span class="stepper"><button type="button" data-step="-1" aria-label="${ esc( i.name ) }: azalt">${ icon( 'minus', 20 ) }</button><input name="n${ i.id }" value="${ i.qty }" max="${ i.most }" inputmode="numeric" pattern="[0-9]*" autocomplete="off" aria-label="${ esc( i.name ) }: adet"><button type="button" data-step="1" aria-label="${ esc( i.name ) }: artır">${ icon( 'plus', 20 ) }</button></span>`
	: '' }</div>${ i.choices.length ? group( [ select( 'k' + i.id, 'Seçenek', i.kind, i.choices.map( c => [ c.id, c.name ] ) ) ] ) : '' }</div>`;

/** What has been changed so far, and what the order comes to then. */
function asked( o, form ) {
	const data = Object.fromEntries( new FormData( form ) ), counts = {}, kinds = {}, address = {};
	let was = 0, now = 0;
	for ( const i of o.items ) {
		const n = i.most ? Math.min( i.most, Math.max( 0, parseInt( data[ 'n' + i.id ], 10 ) || 0 ) ) : i.qty;
		if ( n !== i.qty ) counts[ i.id ] = n;
		if ( n && data[ 'k' + i.id ] && +data[ 'k' + i.id ] !== i.kind ) kinds[ i.id ] = +data[ 'k' + i.id ];
		was += i.sum; now += i.most ? i.sums[ n ] : i.sum;
	}
	for ( const key in o.address || {} ) if ( key in data && data[ key ].trim() !== o.address[ key ] ) address[ key ] = data[ key ].trim();
	const counted = Object.keys( counts ).length > 0;
	return { counts, kinds, address, goods: counted || Object.keys( kinds ).length > 0, empty: ! now && counted && o.items.every( i => counts[ i.id ] === 0 ), total: counted ? cents( now + o.fixed.stay + ( was ? o.fixed.off * now / was : 0 ) ) : o.total };
}

export const edit = { tab: 'siparisler', back: p => 'siparisler/' + p.id, load: p => `orders/${ p.id }/edit`, ghost: () => title( 'Siparişi düzenle' ) + ghosts( 4 ),
	view( o ) {
		const head = title( 'Siparişi düzenle', `#${ o.number } · ${ o.name }` ), a = o.address;
		if ( ! o.open ) return head + blank( 'check', 'Bu sipariş artık düzenlenmez.' );
		const lines = o.items.filter( i => i.most || i.choices.length );
		return head + `<form>${ lines.length ? `<div class="lines edit">${ lines.map( line ).join( '' ) }</div>` : '' }${ o.counts ? o.cut ? hint( 'İndirimli siparişte adet artmaz. Azalınca indirim de azalır.' ) : '' : lines.length ? hint( 'Ödenmiş siparişte adet değişmez, eksilen ürün için iade yap.' ) : '' }
			${ o.mail && lines.length ? `<div data-tell hidden>${ group( [ toggle( 'flip:notify', '', 'Müşteriye haber ver', true ) ], 'plain after' ) }<input type="hidden" name="notify" value="1"></div>` : '' }
			${ a ? ( lines.length ? label( 'Teslimat' ) : '' ) + group( [
				field( 'name', 'Alıcı', a.name, { required: true, maxlength: 120 } ),
				field( 'phone', 'Telefon', a.phone, { type: 'tel', inputmode: 'tel', maxlength: 30 } ),
				a.neighborhood && field( 'neighborhood', 'Mahalle', a.neighborhood, { maxlength: 100 } ),
				field( 'street', 'Adres', a.street, { required: true, maxlength: 200 } ),
				a.more && field( 'more', 'Adresin devamı', a.more, { maxlength: 200 } ),
				field( 'city', 'İlçe', a.city, { required: true, maxlength: 80 } ),
				o.states.length ? select( 'state', 'İl', a.state, [ ...( a.state ? [] : [ [ '', 'Seç' ] ] ), ...o.states.map( s => [ s.code, s.name ] ) ], { required: true } ) : field( 'state', 'İl', a.state, { maxlength: 80 } ),
				a.postcode && field( 'postcode', 'Posta kodu', a.postcode, { maxlength: 12 } ),
			] ) : '' }${ save() }</form>`;
	},
	/** The button says what the order comes to when that changes. */
	count( o, screen ) {
		const form = screen.querySelector( 'form' ), button = form.querySelector( '[type=submit]' ), now = asked( o, form );
		button.disabled = now.empty;
		button.textContent = now.empty ? 'En az bir ürün kalmalı' : 'Kaydet' + ( now.total !== o.total ? ' · ' + money( now.total ) : '' );
		const tell = form.querySelector( '[data-tell]' );
		if ( tell ) tell.hidden = ! now.goods;
		for ( const i of o.items ) {
			const el = form.querySelector( `[data-line="${ i.id }"]` ), n = now.counts[ i.id ] ?? i.qty;
			if ( ! el ) continue;
			el.querySelector( '.line' ).classList.toggle( 'none', ! n );
			el.querySelector( '[data-sum]' ).textContent = n ? ( i.most ? '' : n + ' adet · ' ) + money( cents( i.most ? i.sums[ n ] : i.sum ) ) : 'Çıkarılacak';
			el.querySelectorAll( '[data-step]' ).forEach( b => { b.disabled = +b.dataset.step < 0 ? ! n : n >= i.most; } );
			const kind = el.querySelector( 'select' );
			if ( kind ) kind.disabled = ! n;
		}
	},
	ready( screen, o ) {
		const form = screen.querySelector( 'form' );
		if ( ! form ) return;
		form.addEventListener( 'input', () => this.count( o, screen ) );
		this.count( o, screen );
	},
	async submit( o, data, form ) {
		const { counts, kinds, address, goods, empty } = asked( o, form );
		if ( empty ) return null;
		if ( ! goods && ! Object.keys( address ).length ) return 'back';
		const order = await post( `orders/${ o.id }/edit`, { counts, kinds, address, from: o.status, seen: o.seen, notify: goods && data.notify === '1' } );
		for ( const key of goods ? [ 'orders', 'home', 'products', 'reports', 'customers' ] : [ 'orders', 'customers' ] ) forget( key );
		remember( 'orders/' + o.id, order );
		toast( 'Sipariş değişti' );
		return 'back';
	},
};
