/** Mesajlar and Müşteriler: who writes, who buys, and how to reach them. */
import { boot, post, remember, forget } from 'codela-panel/api';
import { esc, icon, money, when, tap, val, row, info, stack, group, hint, label, title, blank, ghosts, toast, field, select, save } from 'codela-panel/ui';
import { orderRow, digits } from 'codela-panel/orders';
import { muteRow, openMail } from 'codela-panel/modules';
import { homing } from 'codela-panel/geliver';

const letters = name => ( String( name ).trim().split( /\s+/ ).map( w => [ ...w ][ 0 ] ).slice( 0, 2 ).join( '' ) || '?' ).toLocaleUpperCase( 'tr' );
const face = name => `<span class="face" aria-hidden="true">${ esc( letters( name ) ) }</span>`;

/* ---------------------------------------------------------- Messages */

const kinds = { payment: 'Ödeme', preparation: 'Siparişin durumu', shipping: 'Kargo', order_change: 'Sipariş değişikliği', cancellation: 'İptal isteği', invoice: 'Fatura', damage: 'Hasarlı veya eksik ürün', return: 'İade isteği', exchange: 'Değişim isteği', support: 'Destek' };
const states = { open: 'Cevap bekliyor', 'in-review': 'Cevap bekliyor', answered: 'Cevapladın', 'awaiting-customer-action': 'Cevapladın', approved: 'Onayladın', resolved: 'Çözüldü', rejected: 'Reddettin', closed: 'Kapandı' };
const kind = t => kinds[ t.type ] || kinds.support;
const about = t => kind( t ) + ( t.order ? ' · #' + t.order.number : '' );

export const messageRow = t => tap( { to: 'mesajlar/' + t.id, cls: 'item' + ( t.waiting ? '' : ' read' ) }, `${ face( t.name ) }<span class="grow"><b>${ esc( t.name || 'Müşteri' ) }</b><small>${ esc( about( t ) ) }</small></span><span class="end"><small>${ esc( when( t.at ) ) }${ t.waiting ? '<i class="new"></i><span class="sr">Cevap bekliyor</span>' : '' }</small></span>` );
export const messages = { root: true, tab: 'mesajlar',
	load: ( _, filter ) => `messages?filter=${ filter }`,
	ghost: () => title( 'Mesajlar' ) + ghosts( 5 ),
	view( data, _, filter ) {
		const closed = filter === 'closed';
		return title( 'Mesajlar', closed ? 'Kapananlar' : '' ) + ( data.mute && data.rows.length ? muteRow() : '' ) + `<div data-list>${ data.rows.map( messageRow ).join( '' ) || blank( 'inbox', closed ? 'Kapanan mesaj yok.' : 'Müşterilerin yazınca burada görünür.' ) }</div>` + ( data.more ? '<button type="button" class="quiet" data-act="more">Daha fazla</button>' : '' );
	},
	rows: messageRow,
	/** Turning the e-mails on refreshes this very list. */
	act: ( data, name ) => name === 'mail' ? openMail().then( next => { data.mute = false; remember( messages.load( null, new URLSearchParams( location.search ).get( 'durum' ) || 'all' ), data ); return next; } ) : null,
	menu: filter => [ [ 'all', 'Açık olanlar' ], [ 'closed', 'Kapananlar' ] ].map( ( [ key, name ] ) => ( { act: `filter:${ key }`, name, on: key === filter } ) ).concat( 'kalan' in boot.queues ? [ null, { to: 'mesajlar/giden', name: 'Gönderilenler', icon: 'send' } ] : [] ),
};

const steps = { approved: [ 'check', 'Onayla' ], rejected: [ 'x', 'Reddet' ], resolved: [ 'check', 'Çözüldü' ], reopen: [ 'undo', 'Yeniden aç' ] };
const path = id => 'messages/' + id;
function kept( t, message ) {
	remember( path( t.id ), t ); forget( 'messages?' ); forget( 'home' );
	toast( message );
	return 'stay';
}
/** Bought at Geliver it has a page of its own that follows the parcel; a code of the shop's own is only a code. */
function cargoRow( { id, cargo: c } ) {
	if ( ! c || ! c.open && ! c.code && ! c.parcel ) return '';
	if ( c.parcel || c.geliver && c.open && ! c.code ) return row( { to: `mesajlar/${ id }/iade-kargosu` }, 'truck', 'İade kargosu', val( c.parcel ? homing( c.parcel ) : 'Kod ver', c.parcel?.state === 'DELIVERED' ? 'green' : '' ) );
	return c.open ? row( { to: `mesajlar/${ id }/kargo` }, 'truck', 'İade kargo kodu', val( c.code || 'Ver' ) ) : info( 'truck', 'İade kargo kodu', c.code );
}
/**
 * An answer Brain would give, from where the order stands. Only where the order holds a real answer:
 * a polite sentence that says nothing is not worth a tap. It goes when the owner sends it.
 */
function idea( t ) {
	const last = t.messages.at( -1 ), o = t.order;
	if ( t.ideas === false || ! t.waiting || t.closed || ! last || last.mine || [ 'return', 'exchange' ].includes( t.type ) ) return '';
	const q = last.text.toLocaleLowerCase( 'tr' ), hi = `Merhaba${ t.name ? ' ' + t.name.split( ' ' )[ 0 ] : '' }, `;
	if ( t.type === 'damage' && ! t.files.length && t.messages.length === 1 ) return hi + 'yaşadığınız sorun için üzgünüz. Ürünün bir fotoğrafını gönderir misiniz? Hemen bakalım.';
	if ( /^[^?]{0,80}(teşekkür|tesekkur|sağ ?ol|sagol)[^?]{0,40}$/.test( q ) ) return hi + 'rica ederiz, güle güle kullanın.';
	if ( ! o?.state ) return '';
	if ( t.type === 'shipping' || t.type === 'preparation' || /ne zaman|kargo|yola|nerede|gelir|gelecek|gelmedi|yetiş|takip/.test( q ) ) return ( {
		ship: () => hi + `siparişiniz ${ o.carrier ? o.carrier + ' ile ' : '' }yolda.${ o.tracking ? ` Takip numaranız ${ o.tracking }.` : '' }`,
		pickup: () => hi + 'siparişiniz mağazamızda hazır, gelip alabilirsiniz.',
		wire: () => hi + 'havalenizi kontrol ediyoruz. Onaylayınca siparişinizi hazırlayacağız.',
		wait: () => hi + 'siparişinizin ödemesi henüz bize ulaşmadı. Ulaşınca hazırlamaya başlayacağız.',
		ready: () => hi + ( o.physical ? 'siparişinizi hazırlıyoruz. Kargoya verince size haber vereceğiz.' : 'siparişinizle ilgileniyoruz.' ),
		done: () => hi + ( o.physical ? 'siparişiniz teslim edilmiş görünüyor. Size ulaşmadıysa bize yazın, hemen bakalım.' : 'siparişiniz tamamlandı.' ),
		cancelled: () => hi + 'bu siparişiniz iptal edilmiş görünüyor.',
	}[ o.state ]?.() || '' );
	return '';
}
/** A return is a decision, not a sentence. */
const decision = t => t.waiting && t.steps.includes( 'approved' ) && ! t.messages.at( -1 )?.mine;
const card = t => {
	const text = idea( t ), box = ( glyph, head, sub, yes, no ) => `<section class="group decide"><div>${ icon( glyph, 21 ) }<span><b>${ head }</b><small>${ esc( sub ) }</small></span></div><footer>${ tap( { act: yes[ 0 ], cls: 'primary' }, yes[ 1 ] ) }${ tap( { act: no[ 0 ], cls: 'outline' }, no[ 1 ] ) }</footer></section>`;
	return decision( t ) ? box( 'undo', 'Karar senin', t.type === 'exchange' ? 'Onaylarsan müşteriye haber gider, ürünü değiştirirsin.' : 'Onaylarsan müşteriye haber gider. Para, ürün gelince iade edilir.', [ 'step:approved', 'Onayla' ], [ 'step:rejected', 'Reddet' ] )
		: text ? box( 'spark', 'Brain’in önerisi', text, [ 'idea', 'Gönder' ], [ 'own', 'Düzelt' ] ) : '';
};
export const message = { tab: 'mesajlar', back: 'mesajlar', live: true, end: true, load: p => path( p.id ), ghost: () => ghosts( 4 ),
	view( t ) {
		const said = t.messages.map( m => `<div class="bubble${ m.mine ? ' mine' : '' }"><span class="sr">${ m.mine ? 'Sen' : esc( t.name ) }: </span>${ esc( m.text ) }<small>${ esc( when( m.at, true ) ) }</small></div>` ).join( '' );
		return title( t.name || 'Müşteri', states[ t.status ] || '' ) + group( [ t.order ? row( { to: 'siparisler/' + t.order.id }, 'bag', t.subject || kind( t ), val( '#' + t.order.number ) ) : info( 'message', t.subject || kind( t ), '' ), t.type === 'return' && t.status === 'approved' && t.order && row( { to: `siparisler/${ t.order.id }/iade` }, 'undo', 'Parayı iade et' ), cargoRow( t ) ] ) +
			`<div class="talk" role="log">${ said }</div>` + ( t.files.length ? `<div class="files">${ t.files.map( ( url, i ) => `<a href="${ esc( url ) }" target="_blank" rel="noopener" aria-label="Fotoğraf ${ i + 1 }"><img src="${ esc( url ) }" alt="" loading="lazy"></a>` ).join( '' ) }</div>` : '' ) + card( t ) +
			( t.closed ? hint( 'Bu konuşma kapandı. Yeniden açarsan yazabilirsin.' ) : `<form class="compose" data-form="reply"><textarea name="text" rows="1" maxlength="5000" required aria-label="Cevabın" placeholder="${ t.mail ? 'Cevabın, e-postayla haber gider' : 'Cevabın hesabında görünür' }"></textarea><button type="submit" aria-label="Gönder">${ icon( 'send', 22 ) }</button></form>` );
	},
	// What stands on the card is not said twice.
	menu: ( _, t ) => t.steps.filter( key => ! decision( t ) || ! [ 'approved', 'rejected' ].includes( key ) ).map( key => ( { act: 'step:' + key, name: steps[ key ][ 1 ], icon: steps[ key ][ 0 ] } ) ),
	act( t, name, to, screen ) {
		if ( name === 'idea' ) return post( path( t.id ), { text: idea( t ) } ).then( fresh => kept( fresh, 'Gönderildi' ) );
		if ( name === 'own' ) {
			const box = screen.querySelector( '.compose textarea' );
			box.value = idea( t );
			box.dispatchEvent( new Event( 'input', { bubbles: true } ) );
			box.focus();
			// It is being written now; the ready one would only be sent beside it.
			screen.querySelector( '.decide' ).remove();
			return null;
		}
		if ( name !== 'step' ) return null;
		const done = { approved: 'Onayladın', rejected: 'Reddettin', resolved: 'Çözüldü olarak kapandı', reopen: 'Yeniden açıldı' }[ to ];
		return post( path( t.id ), { to, from: t.status, count: t.messages.length } ).then( fresh => kept( fresh, done + ( fresh.mail && to !== 'reopen' ? ', müşteriye haber gitti' : '' ) ) );
	},
	submit: ( t, data ) => post( path( t.id ), data ).then( fresh => kept( fresh, 'Gönderildi' ) ),
};

/** The code the customer says at the cargo office. A shop usually has one, so the last one is ready in the form. */
export const returnCargo = { tab: 'mesajlar', back: p => 'mesajlar/' + p.id, load: p => path( p.id ), ghost: () => title( 'İade kargo kodu' ) + ghosts( 2 ),
	view( t ) {
		const head = title( 'İade kargo kodu', [ t.order && '#' + t.order.number, t.name ].filter( Boolean ).join( ' · ' ) ), c = t.cargo;
		if ( ! c?.open ) return head + blank( 'check', 'Önce iade isteğini onayla.' );
		const now = c.code ? c : c.last, firms = now.carrier && ! c.carriers.includes( now.carrier ) ? [ now.carrier, ...c.carriers ] : c.carriers;
		return head + `<form>${ group( [
			c.carriers.length ? select( 'carrier', 'Kargo firması', now.carrier, [ [ '', 'Seç' ], ...firms.map( name => [ name, name ] ) ], { required: true } ) : field( 'carrier', 'Kargo firması', now.carrier, { required: true, maxlength: 60 } ),
			field( 'code', 'Kod', now.code, { required: true, maxlength: 40, autocapitalize: 'characters', spellcheck: 'false' } ),
		] ) }${ hint( 'Kargo firmanın sana verdiği iade kodu. Müşteriye mesaj olarak gider.' ) }${ save( 'Müşteriye gönder', 'send' ) }</form>`;
	},
	submit: ( t, data ) => post( path( t.id ) + '/cargo', data ).then( fresh => { kept( fresh, 'Kod gönderildi' ); return 'back'; } ),
};

/* --------------------------------------------------------- Customers */

export const customerRow = c => tap( { to: 'musteriler/' + c.id, cls: 'item' }, `${ face( c.name ) }<span class="grow"><b>${ esc( c.name || 'Adsız müşteri' ) }</b><small>${ esc( c.city ) }</small></span><span class="end"><small>${ c.orders } sipariş</small></span>` );
export const customers = { root: true, tab: 'musteriler', load: () => 'customers?filter=all', ghost: () => title( 'Müşteriler' ) + ghosts(),
	view: data => title( 'Müşteriler' ) + `<div data-list>${ data.rows.map( customerRow ).join( '' ) || blank( 'people', 'İlk siparişinle birlikte burada görünür.' ) }</div>` + ( data.more ? '<button type="button" class="quiet" data-act="more">Daha fazla</button>' : '' ),
	rows: customerRow,
};
export const customer = { tab: 'musteriler', back: 'musteriler', load: p => 'customers/' + p.id, ghost: () => ghosts( 5 ),
	view( c ) {
		const phone = c.phone.replace( /[^\d+]/g, '' ), out = { target: '_blank', rel: 'noopener' };
		const reach = [ phone && [ { href: 'tel:' + phone }, 'call', 'Ara' ], phone && [ { href: 'https://wa.me/' + digits( c.phone ), extra: out }, 'message', 'WhatsApp' ], c.email && [ { href: 'mailto:' + c.email }, 'mail', 'E-posta' ] ].filter( Boolean );
		return title( c.name || 'Adsız müşteri', [ c.city, c.count && c.count + ' sipariş', c.count && money( c.total ) ].filter( Boolean ).join( ' · ' ) ) +
			( reach.length ? `<div class="reach">${ reach.map( ( [ to, name, text ] ) => tap( to, icon( name, 22 ) + `<span>${ text }</span>` ) ).join( '' ) }</div>` : '' ) +
			label( 'Siparişleri' ) + `<div>${ c.orders.map( o => orderRow( o, true ) ).join( '' ) }</div>` + label( 'Bilgileri' ) + group( [
				c.phone && stack( 'phone', 'Telefon', [ c.phone ] ), c.email && stack( 'mail', 'E-posta', [ c.email ] ), c.address.length && stack( 'map', 'Adres', c.address ),
				info( 'people', 'Üyelik', c.member ? when( c.member, true ) : 'Üye değil' ),
			] );
	},
};
