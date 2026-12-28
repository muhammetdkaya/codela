/** İade: what came back, what it is worth, and how the money returns. The server says what each count is worth. */
import { boot, post, remember, forget } from 'codela-panel/api';
import { esc, money, picture, tap, info, group, hint, title, blank, ghosts, save, unit, toggle, icon, toast } from 'codela-panel/ui';

const at = o => `siparisler/${ o.id }`;
const cents = value => Math.round( value * 10 ** boot.decimals ) / 10 ** boot.decimals;
/** Switches that are sent with the form, each on at first. */
const flips = ( list, cls = 'plain' ) => { const on = list.filter( Boolean ); return group( on.map( ( [ name, label ] ) => toggle( 'flip:' + name, '', label, true ) ), cls ) + on.map( ( [ name ] ) => `<input type="hidden" name="${ name }" value="1">` ).join( '' ); };

/** One product counts from none to all that is left of it; a single one is only taken or not. */
const line = l => { const most = l.sums.length - 1, name = 'l' + l.id;
	return `<div class="line back" data-line="${ l.id }">${ picture( l.image, 26 ) }<span class="grow"><b>${ esc( l.name ) }</b><small>${ esc( ( most > 1 || l.left > 1 ? l.left + ' adet · ' : '' ) + money( l.sums[ most ] ) ) }</small></span>${ most > 1
		? `<span class="stepper"><button type="button" data-step="-1" aria-label="${ esc( l.name ) }: azalt">${ icon( 'minus', 20 ) }</button><input name="${ name }" value="${ most }" max="${ most }" inputmode="numeric" pattern="[0-9]*" autocomplete="off" aria-label="${ esc( l.name ) }: iade adedi"><button type="button" data-step="1" aria-label="${ esc( l.name ) }: artır">${ icon( 'plus', 20 ) }</button></span>`
		: tap( { act: 'flip:' + name, extra: { role: 'switch', 'aria-checked': 'true', 'aria-label': l.name } }, '<span class="switch"></span>' ) + `<input type="hidden" name="${ name }" value="1">` }</div>`; };

/** What the form asks for now: the very numbers the server will work out again. */
function asked( o, form ) {
	const data = Object.fromEntries( new FormData( form ) );
	if ( data.by === 'amount' ) {
		// "1.250,50" as it is typed in this shop; the server reads it by the same rule.
		const text = data.amount.trim(), typed = text.split( boot.comma === ',' ? '.' : ',' ).join( '' ).replace( boot.comma, '.' );
		return { amount: text, total: text && typed > 0 ? cents( +typed ) : 0, over: +typed > o.rest };
	}
	const lines = {};
	let sum = data.extra ? o.extra : 0, all = !! data.extra || ! o.extra;
	for ( const l of o.lines ) {
		const most = l.sums.length - 1, n = Math.min( most, Math.max( 0, parseInt( data[ 'l' + l.id ], 10 ) || 0 ) );
		if ( n ) lines[ l.id ] = n;
		sum += l.sums[ n ];
		all = all && n === most;
	}
	return { lines, extra: !! data.extra, stock: !! data.stock, total: all ? o.full : Math.min( o.rest, cents( sum ) ) };
}

const how = card => ( card ? 'Para, ödeme firması üzerinden müşterinin kartına döner. Geri alınamaz.' : 'Parayı müşteriye sen gönderirsin, burada kaydı tutulur.' ) + ' Müşteriye e-posta gider.';

export const refund = { tab: 'siparisler', back: p => 'siparisler/' + p.id, load: p => `orders/${ p.id }/refund`, ghost: () => title( 'İade' ) + ghosts( 4 ),
	view( o ) {
		const head = title( 'İade', `#${ o.number } · ${ o.name }` );
		if ( ! o.open ) return head + blank( 'check', 'Bu siparişte iade edilecek para yok.' );
		// Every product has come back and only some money is left: there is nothing to choose.
		const by = o.lines.length || o.extra ? 'lines' : 'amount', shown = key => by === key ? '' : ' hidden';
		return head + `<form><div class="segs" role="group" aria-label="Neyi iade ediyorsun?">${ [ [ 'lines', 'Ürün seç' ], [ 'amount', 'Tutar yaz' ] ].map( ( [ key, name ] ) => tap( { act: 'by:' + key, cls: 'seg', extra: { 'aria-pressed': String( by === key ) } }, name ) ).join( '' ) }</div><input type="hidden" name="by" value="${ by }">
			<div data-by="lines"${ shown( 'lines' ) }>${ o.lines.length ? `<div class="lines">${ o.lines.map( line ).join( '' ) }</div>` : '' }${ o.cut ? hint( 'Tutarlardan sipariş indirimi düşüldü.' ) : '' }${ flips( [ o.extra && [ 'extra', ( o.fees ? 'Kargo ve ek ücret' : 'Kargo ücreti' ) + ' · ' + money( o.extra ) ], o.stock && [ 'stock', 'Ürünü stoğa geri koy' ] ] ) }</div>
			<div data-by="amount"${ shown( 'amount' ) }>${ group( [ unit( 'amount', 'İade tutarı', '', boot.currency, { placeholder: 'En çok ' + money( o.rest ).replace( ' ' + boot.currency, '' ) } ) ] ) }${ hint( 'Stok değişmez.' ) }</div>
			${ flips( [ o.card && [ 'card', 'Parayı karta geri gönder' ] ], 'plain after' ) }<p class="hint" data-how>${ esc( how( o.card ) ) }</p>${ save( 'İade et', 'undo' ) }</form>`;
	},
	act( o, name, by, screen ) {
		if ( name !== 'by' ) return null;
		screen.querySelector( '[name=by]' ).value = by;
		screen.querySelectorAll( '[data-act^="by:"]' ).forEach( el => el.setAttribute( 'aria-pressed', String( el.dataset.act === 'by:' + by ) ) );
		screen.querySelectorAll( '[data-by]' ).forEach( el => { el.hidden = el.dataset.by !== by; } );
		this.count( o, screen );
		if ( by === 'amount' ) screen.querySelector( '[name=amount]' ).focus();
	},
	/** The button always carries the amount that goes back. */
	count( o, screen ) {
		const form = screen.querySelector( 'form' ), button = form.querySelector( '[type=submit]' ), { total, over } = asked( o, form ), card = !! form.elements.card?.value;
		button.disabled = ! total || !! over;
		button.innerHTML = icon( 'undo', 19 ) + esc( over ? 'En çok ' + money( o.rest ) : total ? money( total ) + ( card ? ' iade et' : ' iadeyi kaydet' ) : 'İade et' );
		form.querySelector( '[data-how]' ).textContent = how( card );
		form.querySelectorAll( '[data-line]' ).forEach( el => el.classList.toggle( 'none', ! +el.querySelector( 'input' ).value ) );
	},
	ready( screen, o ) {
		const form = screen.querySelector( 'form' );
		if ( ! form ) return;
		form.addEventListener( 'input', () => this.count( o, screen ) );
		// A switch writes its answer after the tap has reached the page.
		form.addEventListener( 'click', () => setTimeout( () => form.isConnected && this.count( o, screen ) ) );
		this.count( o, screen );
	},
	async submit( o, data, form ) {
		const { over, ...what } = asked( o, form );
		if ( over || ! what.total ) return null;
		const order = await post( `orders/${ o.id }/refund`, { ...what, from: o.status, seen: o.seen, card: !! data.card } );
		for ( const key of [ 'orders', 'home', 'products', 'reports', 'customers', 'notices' ] ) forget( key );
		remember( 'orders/' + o.id, order );
		toast( money( what.total ) + ( data.card ? ' iade edildi' : ' iade kaydedildi' ) );
		return 'back';
	},
};
