/** Siparişler: the list, one order, and the small pages that hang from it. */
import { boot, post, remember, forget } from 'codela-panel/api';
import { parcel } from 'codela-panel/geliver';
import * as market from 'codela-panel/market';
import { brought } from 'codela-panel/parts';
import { esc, icon, money, when, picture, tap, val, row, info, stack, group, hint, label, title, blank, ghosts, main, save, area, field, choice, stepper, share, toast } from 'codela-panel/ui';

const names = { review: 'İncelemede', ready: 'Hazırlanacak', wire: 'Havale bekliyor', wait: 'Ödeme bekliyor', ship: 'Kargoda', pickup: 'Müşteri alacak', done: 'Teslim edildi', refunded: 'İade edildi', cancelled: 'İptal edildi', failed: 'Ödeme olmadı' };
const tones = { review: 'red', ready: 'amber', wire: 'amber', wait: 'amber', ship: 'green', pickup: 'green', done: 'green', failed: 'red' };
export const stateName = o => o.label || ( o.state === 'done' && o.physical === false ? 'Tamamlandı' : names[ o.state ] || '' );
export const filters = [ [ 'all', 'Hepsi' ], [ 'ready', 'Hazırlanacak' ], [ 'wait', 'Ödeme bekleyen' ], [ 'wire', 'Havale onayı' ], [ 'review', 'İncelenecekler' ], [ 'late', 'Geciken kargolar' ], [ 'ship', 'Kargoda' ], [ 'pickup', 'Müşteri alacak' ], [ 'done', 'Teslim edildi' ], [ 'closed', 'İptal ve iade' ] ];

const path = id => 'orders/' + id;
const at = o => `siparisler/${ o.id }`;
const who = o => `#${ o.number } · ${ o.name }`;

/** In a list of all orders the buyer comes first; among one person's orders, what was bought. `map` also passes a row's index: only `true` counts. */
export const orderRow = ( o, one = false ) => tap( { to: at( o ), cls: 'item' }, `${ picture( o.image ) }<span class="grow"><b>${ esc( ( one === true ? o.goods : o.name ) || '#' + o.number ) }</b><small>${ o.via ? esc( `${ o.via } · ${ when( o.at ) } · #${ o.number }` ) : `#${ esc( o.number ) } · ${ esc( when( o.at ) ) }` }</small></span><span class="end">${ money( o.total ) }<small class="${ tones[ o.state ] || '' }">${ esc( stateName( o ) ) }</small></span>` );

export const orders = {
	root: true, tab: 'siparisler',
	load: ( _, filter ) => `orders?filter=${ filter }`,
	ghost: () => title( 'Siparişler' ) + ghosts(),
	view( data, _, filter ) {
		const name = filters.find( f => f[ 0 ] === filter )?.[ 1 ];
		const none = filter === 'all' ? blank( 'bag', 'İlk siparişin burada görünecek.' ) : blank( 'bag', 'Bu filtrede sipariş yok.' );
		return ( [ 'wire', 'review', 'late', 'wait' ].includes( filter ) ? title( name, 'Siparişler' ) : title( 'Siparişler', filter === 'all' ? '' : name ) ) + `<div data-list>${ data.rows.map( orderRow ).join( '' ) || none }</div>` + ( data.more ? '<button type="button" class="quiet" data-act="more">Daha fazla</button>' : '' );
	},
	rows: orderRow,
	menu( filter ) {
		const tools = [ 'quote' in boot.queues && { to: 'siparisler/teklifler', name: 'Teklif isteyenler', icon: 'doc' }, ...( boot.links ? [ { to: 'siparisler/yeni', name: 'Yeni sipariş', icon: 'plus' }, { to: 'siparisler/link', name: 'Ödeme linki', icon: 'link' }, boot.carts && { to: 'siparisler/sepetler', name: 'Sepette kalanlar', icon: 'cart' } ] : [] ), ...brought( 'tools' ) ].filter( Boolean );
		return [ ...( tools.length ? [ ...tools, null ] : [] ), ...filters.filter( ( [ key ] ) => [ 'wire', 'review', 'late' ].includes( key ) ? key in boot.queues : key !== 'pickup' || boot.pickup || filter === key ).map( ( [ key, name ] ) => ( { act: `filter:${ key }`, name, on: key === filter } ) ) ];
	},
};

const base = { tab: 'siparisler', load: p => path( p.id ), ghost: () => ghosts( 5 ) };
const step = { review: [ 'shield', 'inceleme' ], confirm: [ 'bank', 'onay' ], ship: [ 'truck', 'kargo' ], call: [ 'bell', 'hazir' ], finish: [ 'check', 'teslim' ] };
/** With Geliver connected an order is sent by making its label; a label that is there is printed first. */
const stepTo = o => at( o ) + '/' + ( o.next === 'ship' && ( boot.geliver || o.parcel ) ? 'barkod' : step[ o.next ][ 1 ] );
const stepName = o => o.next === 'review' ? 'İncele' : o.next === 'confirm' ? ( o.state === 'wire' ? 'Havaleyi kontrol et' : 'Ödemeyi kontrol et' ) : o.next === 'ship' ? 'Kargoya ver' : o.next === 'call' ? 'Hazır, müşteriye haber ver' : o.state === 'ready' ? 'Tamamlandı olarak işaretle' : 'Teslim edildi olarak işaretle';
const paidText = o => o.refunded >= o.total && o.total ? 'İade edildi' : o.refunded ? 'Kısmi iade' : o.paidAt ? 'Ödendi' : [ 'cancelled', 'failed' ].includes( o.state ) ? 'Alınmadı' : 'Bekleniyor';

const bills = { here: 'Eklendi', none: 'Ekle', free: 'Kes', making: 'Hazırlanıyor', made: 'Kesildi', sent: 'Gönderildi', failed: 'Kesilemedi', unsure: 'Kontrol et' };

/** Behind the “…” of an order and of its delivery page. */
const tools = ( _, o ) => [ o.canEdit && { to: at( o ) + '/duzenle', name: 'Siparişi düzenle', icon: 'edit' }, o.left.length && { to: at( o ) + '/parca', name: 'Bir kısmını gönder', icon: 'layers' } ].filter( Boolean );

export const order = { ...base, back: 'siparisler', menu: tools,
	view( o ) {
		const unpaid = ! o.paidAt && [ 'wire', 'wait' ].includes( o.state );
		return title( 'Sipariş #' + o.number, when( o.at, true ) ) +
			`<div class="lines">${ o.items.map( i => `<div class="line">${ picture( i.image, 26 ) }<span class="grow"><b>${ esc( i.name ) }</b><small>${ esc( [ i.options, i.qty + ' adet' ].filter( Boolean ).join( ' · ' ) ) }</small></span><span>${ money( i.total ) }</span></div>` ).join( '' ) }</div>
			<dl class="sums">${ o.physical && o.address.length && ! o.market && ! o.pickup || o.shipping ? `<dt>Kargo</dt><dd>${ o.shipping ? money( o.shipping ) : 'Ücretsiz' }</dd>` : '' }${ o.fees ? `<dt>${ o.fees < 0 ? 'İndirim' : 'Ek ücret' }</dt><dd>${ money( o.fees ) }</dd>` : '' }${ o.discount ? `<dt>İndirim</dt><dd>-${ money( o.discount ) }</dd>` : '' }<dt class="total">Toplam</dt><dd class="total">${ money( o.total ) }</dd>${ o.refunded ? `<dt>İade edilen</dt><dd>-${ money( o.refunded ) }</dd>` : '' }</dl>` +
			group( [
				row( { to: at( o ) + '/durum' }, 'flow', 'Durum', val( stateName( o ), { amber: 'warn', red: 'red' }[ tones[ o.state ] ] ) ),
				o.market && market.line( o ),
				o.phone || o.email ? row( { to: at( o ) + '/musteri' }, 'people', 'Müşteri', val( o.name ) ) : o.name && info( 'people', 'Müşteri', o.name ),
				o.pickup ? row( { to: at( o ) + '/teslimat' }, 'store', 'Teslimat', val( 'Mağazadan' ) ) : o.physical && o.address.length && row( { to: at( o ) + '/teslimat' }, 'truck', 'Teslimat', val( o.city ) ),
				o.parcel && row( { to: at( o ) + '/barkod' }, 'barcode', o.parcel.firm, val( parcel( o.parcel ), [ 'FAILURE', 'RETURNED' ].includes( o.parcel.state ) ? 'red' : '' ) ),
				row( { to: at( o ) + '/odeme' }, 'card', 'Ödeme', val( paidText( o ), unpaid ? 'warn' : '' ) ),
				o.bill !== 'shut' && ( ! [ 'none', 'off', 'free' ].includes( o.bill ) || ! [ 'cancelled', 'failed' ].includes( o.state ) ) && row( { to: at( o ) + '/fatura' }, 'receipt', 'Fatura', val( bills[ o.bill ] || '', [ 'failed', 'unsure' ].includes( o.bill ) ? 'warn' : '' ) ),
			] ) + group( [
				row( { to: at( o ) + '/not' }, 'edit', 'Mağaza notu', val( o.notes.length ? ( o.notes.length > 1 ? o.notes.length + ' not' : 'Var' ) : 'Ekle' ) ),
				row( { to: at( o ) + '/gecmis' }, 'clock', 'Geçmiş' ),
			] ) + ( o.next === 'ship' && o.parcel?.url ? main( { href: o.parcel.url, extra: { target: '_blank', rel: 'noopener' } }, 'barcode', 'Barkodu yazdır' ) : o.market ? market.next( o ) : o.next ? main( { to: stepTo( o ) }, step[ o.next ][ 0 ], stepName( o ) ) : '' );
	},
	async act( o, name ) {
		if ( name !== 'pick' ) return null;
		const now = await market.pick( o );
		store( now, now.market.state === 'picking' ? `${ market.firms[ o.market.firm ].to } bildirildi` : 'Sipariş bu arada değişmiş' );
		return 'stay';
	},
};

const child = ( name, view, more = {} ) => ( { ...base, back: p => 'siparisler/' + p.id, view: o => title( typeof name === 'function' ? name( o ) : name, more.sub === false ? '' : who( o ) ) + view( o ), ...more } );

export const status = child( 'Durum', o => {
	const closed = [ 'refunded', 'cancelled', 'failed', 'other', 'review' ].includes( o.state );
	const flow = closed ? [ o.state ] : [ ...( [ 'wire', 'wait' ].includes( o.state ) ? [ o.state ] : [] ), 'ready', ...( o.pickup ? [ 'pickup' ] : o.physical ? [ 'ship' ] : [] ), 'done' ];
	const now = flow.indexOf( o.state ), label = key => key === 'done' && ! o.physical ? 'Tamamlandı' : key === 'other' ? o.label : names[ key ];
	const list = flow.map( ( key, i ) => i === now ? `<div class="row now" aria-current="step"><span class="grow">${ esc( label( key ) ) }</span>${ icon( 'check', 20 ) }</div>`
		: i === now + 1 && o.next ? tap( { to: stepTo( o ), cls: 'row' }, `<span class="grow">${ esc( label( key ) ) }</span>${ icon( 'next', 16 ) }` )
			: `<div class="row off"><span class="grow">${ esc( label( key ) ) }</span></div>` );
	return group( list, 'plain' ) + ( o.market ? hint( `${ market.firms[ o.market.firm ].at } ilerledikçe kendiliğinden değişir.` ) : '' ) +
		group( [
			o.canCancel && row( { to: at( o ) + '/iptal' }, 'x', [ 'ship', 'pickup' ].includes( o.state ) ? 'Teslim alınmadı' : 'Siparişi iptal et' ),
			o.canRefund && row( { to: at( o ) + '/iade' }, 'undo', 'İade et' ),
			o.next === 'review' && row( { to: at( o ) + '/inceleme' }, 'shield', 'Neden incelemede?' ),
		] );
}, { sub: false } );

export const digits = phone => { const d = String( phone ).replace( /\D/g, '' ).replace( /^00/, '' ); return d.startsWith( '90' ) && d.length === 12 ? d : d.length === 11 && d[ 0 ] === '0' ? '9' + d : d.length === 10 && d[ 0 ] === '5' ? '90' + d : d; };
export const customer = child( o => o.name || 'Müşteri', o => group( [
	o.phone && row( { href: 'tel:' + o.phone.replace( /[^\d+]/g, '' ) }, 'call', o.phone, val( 'Ara' ) ),
	o.phone && row( { href: 'https://wa.me/' + digits( o.phone ), extra: { target: '_blank', rel: 'noopener' } }, 'message', 'WhatsApp’tan yaz' ),
	o.email && row( { href: 'mailto:' + o.email }, 'mail', o.email ),
] ) + group( [ o.email && row( { to: 'musteriler/' + o.id }, 'bag', 'Bütün siparişleri' ) ] ) || blank( 'people', 'İletişim bilgisi yok.' ), { sub: false } );

/** Each parcel with what is in it; what still waits is said under them. */
const parcels = o => o.parcels.map( ( x, n ) => label( `${ n + 1 }. paket · ${ when( x.at, true ) }` ) + group( [
	stack( 'box', x.firm || 'Kargoya verildi', x.items.map( i => `${ i.name } × ${ i.qty }` ) ),
	x.tracking && ( x.url ? row( { href: x.url, extra: { target: '_blank', rel: 'noopener' } }, 'map', x.tracking, val( 'Nerede?' ) ) : info( 'list', 'Takip no', x.tracking ) ),
] ) ).join( '' ) + ( o.state === 'ready' ? hint( 'Kalan ürünler hazırlanmayı bekliyor.' ) : '' );
export const delivery = child( 'Teslimat', o => o.pickup ? group( [
	info( 'people', 'Alacak kişi', o.name ),
	o.phone && row( { href: 'tel:' + o.phone.replace( /[^\d+]/g, '' ) }, 'call', o.phone, val( 'Ara' ) ),
	o.pickup.address && stack( 'store', 'Buradan alacak', [ ...o.pickup.address.split( '\n' ), o.pickup.hours ].filter( Boolean ) ),
] ) + ( o.note ? group( [ stack( 'message', 'Müşterinin notu', [ o.note ] ) ] ) : '' ) : group( [
	info( 'people', 'Alıcı', o.to || o.name ),
	o.phone && info( 'phone', 'Telefon', o.phone ),
	o.address.length ? stack( 'map', 'Adres', o.address ) : '',
	o.address.length ? tap( { act: 'copy', cls: 'row', extra: { 'data-text': [ o.to || o.name, ...o.address, o.phone ].filter( Boolean ).join( '\n' ) } }, icon( 'copy', 21 ) + '<span class="grow">Adresi kopyala</span>' ) : '',
] ) + ( o.note ? group( [ stack( 'message', 'Müşterinin notu', [ o.note ] ) ] ) : '' ) + ( o.parcels.length ? parcels( o ) : o.cargo.tracking ? group( [
	info( 'truck', 'Kargo firması', o.cargo.carriers.find( c => c.id === o.cargo.carrier )?.name || o.cargo.carrier ),
	info( 'list', 'Takip no', o.cargo.tracking ),
	o.cargo.url && row( { href: o.cargo.url, extra: { target: '_blank', rel: 'noopener' } }, 'map', 'Kargom nerede?' ),
] ) : '' ), { sub: false, menu: tools } );

export const payment = child( 'Ödeme', o => group( [
	info( 'card', 'Yöntem', o.method || 'Belirtilmedi' ),
	info( 'check', 'Durum', paidText( o ), ! o.paidAt && [ 'wire', 'wait' ].includes( o.state ) ? 'warn' : '' ),
	o.paidAt && info( 'clock', 'Ödendi', when( o.paidAt, true ) ),
	info( 'tag', 'Tutar', money( o.total ) ),
	...o.refunds.map( r => info( 'undo', 'İade · ' + when( r.at, true ), '-' + money( r.amount ) ) ),
] ) + ( o.told ? group( [
	stack( 'message', 'Müşteri parayı gönderdiğini yazdı', [ [ o.told.bank, o.told.amount ].filter( Boolean ).join( ' · ' ), when( o.told.at, true ) ].filter( Boolean ) ),
	o.told.receipt && row( { href: o.told.receipt, extra: { target: '_blank', rel: 'noopener' } }, 'receipt', 'Dekontu aç' ),
] ) : '' ) + ( o.payUrl ? group( [ row( { act: 'send' }, 'share', 'Ödeme linkini gönder' ) ] ) : '' ) + ( o.next === 'confirm' ? main( { to: at( o ) + '/onay' }, 'bank', stepName( o ) ) : '' ), {
	sub: false,
	act: async ( o, name ) => name === 'send' ? void await share( o.payUrl, 'Sipariş #' + o.number ) : null,
} );

/** Who did it, when that was somebody else. */
const by = n => n.by && n.by !== boot.user ? ' · ' + n.by : '';
export const history = child( 'Geçmiş', o => group( o.history.map( h => stack( 'clock', when( h.at, true ) + by( h ), h.text.split( '\n' ) ) ) ) || blank( 'clock', 'Henüz bir şey olmadı.' ) );

export const note = child( 'Mağaza notu', o => ( o.notes.length ? group( o.notes.map( n => `<div class="row stack"><span class="grow"><small>${ esc( when( n.at, true ) + by( n ) ) }</small>${ esc( n.text ).replace( /\n/g, '<br>' ) }</span><button type="button" data-act="unnote:${ n.id }" aria-label="Notu sil">${ icon( 'trash', 20 ) }</button></div>` ), 'plain' ) : '' ) +
	`<form data-form="note"${ o.notes.length ? ' style="margin-top:16px"' : '' }>${ group( [ area( 'text', 'Not', '', { maxlength: 1000, placeholder: 'Paketleme veya teslimat notu', required: true } ) ] ) }${ hint( 'Müşteri görmez.' ) }${ save() }</form>`, {
	async submit( o, data ) { return store( await post( path( o.id ), { do: 'note', text: data.text } ), 'Not eklendi' ); },
	async act( o, name, id ) { if ( name === 'unnote' ) { store( await post( path( o.id ), { do: 'unnote', note: +id } ), 'Not silindi' ); return 'stay'; } },
} );

/** Every change answers with the order as it now stands; lists and the Panel are asked again. */
function store( data, message ) {
	forget( 'orders?' ); forget( 'home' );
	remember( path( data.id ), data );
	toast( message );
	return 'back';
}
const act = ( o, name, more, message ) => post( path( o.id ), { do: name, from: o.status, ...more } ).then( data => store( data, message ) );
/** A step that is no longer the order's next one: opened from an old link, or done meanwhile. */
const past = () => blank( 'check', 'Bu adım tamamlanmış.' );
const confirmPage = ( open, name, note, label, glyph, run ) => child( name, o => ! open( o ) ? past() : group( [ info( 'tag', 'Tutar', money( o.total ) ), info( 'card', 'Ödeme', o.method ) ] ) + hint( typeof note === 'function' ? note( o ) : note ) + main( { act: 'yes' }, glyph, typeof label === 'function' ? label( o ) : label ), { act: ( o, name_ ) => name_ === 'yes' ? run( o ) : null } );

export const confirm = confirmPage( o => o.next === 'confirm', o => o.state === 'wire' ? 'Havale geldi mi?' : 'Ödeme geldi mi?', o => `Önce hesabına ${ money( o.total ) } geçtiğini kontrol et. Onaylayınca sipariş hazırlanacaklara geçer, müşteriye e-posta gider.`, 'Ödemeyi onayla', 'bank', o => act( o, 'confirm', {}, 'Ödeme onaylandı' ) );
export const finish = confirmPage( o => o.next === 'finish', o => o.physical ? 'Teslim edildi mi?' : 'Tamamlandı mı?', o => o.physical ? 'Müşteriye siparişinin tamamlandığı yazılır.' : 'İş bittiyse ya da dosya gönderildiyse işaretle.', o => o.physical ? 'Teslim edildi' : 'Tamamlandı', 'check', o => act( o, 'finish', {}, o.physical ? 'Teslim edildi' : 'Tamamlandı' ) );
/** Why the order was stopped, in the words of the shop. */
const doubt = w => ( {
	address_repeat: () => `Aynı adrese ${ w.days } günde ${ w.count } sipariş verilmiş`,
	ip_repeat: () => `Aynı internet bağlantısından ${ w.days } günde ${ w.count } sipariş gelmiş`,
	min_amount: () => `Tutar ${ money( w.limit ) } sınırının altında`,
	max_amount: () => `Tutar ${ money( w.limit ) } sınırının üstünde`,
	blocked_country: () => 'Satış yapmadığın bir ülkeden geldi: ' + w.where,
	blacklisted: () => ( { email: 'E-postası', phone: 'Telefonu', ip: 'İnternet bağlantısı' }[ w.on?.[ 0 ] ] || 'Müşteri' ) + ' sipariş alma dediğin listede',
	first: () => 'Bu e-postayla ilk siparişi',
	apart: () => `Fatura ili ${ w.from }, teslimat ili ${ w.to }`,
	text: () => w.text,
}[ w.kind ]?.() );
export const guard = child( 'Sipariş koruması', o => {
	if ( ! o.guard ) return past();
	const phone = o.phone.replace( /[^\d+]/g, '' );
	return group( o.guard.map( doubt ).filter( Boolean ).map( text => info( 'alert', text, '' ) ), 'reasons' ) +
		hint( 'Sen karar verene kadar kargoya verilemez. Emin değilsen önce müşteriyi ara.' ) +
		group( [ phone && row( { href: 'tel:' + phone }, 'call', 'Müşteriyi ara', val( o.phone ) ), o.canCancel && row( { to: at( o ) + '/iptal' }, 'x', 'Siparişi iptal et' ), o.canRefund && row( { to: at( o ) + '/iade' }, 'undo', 'Parayı iade et' ) ] ) +
		main( { act: 'yes' }, 'check', 'Sorun yok, devam et' );
}, { act: ( o, name ) => name === 'yes' ? act( o, 'review', {}, 'Sipariş devam ediyor' ) : null } );

/** The customer comes for it: ready, and told so. */
export const call = child( 'Sipariş hazır mı?', o => o.next !== 'call' ? past() : group( [ info( 'people', 'Alacak kişi', o.name ), o.pickup.address && stack( 'store', 'Buradan alacak', [ ...o.pickup.address.split( '\n' ), o.pickup.hours ].filter( Boolean ) ) ] ) + hint( 'Müşteriye adres ve saatlerle haber gider.' ) + main( { act: 'yes' }, 'bell', 'Hazır, haber ver' ), { act: ( o, name ) => name === 'yes' ? act( o, 'call', {}, 'Müşteriye haber gitti' ) : null } );
const away = o => [ 'ship', 'pickup' ].includes( o.state );
export const cancel = confirmPage( o => o.canCancel, o => away( o ) ? 'Teslim alınmadı mı?' : 'Siparişi iptal et', o => o.state === 'pickup' ? 'Müşteri gelmedi. Sipariş iptal olur, ürünler stoğa geri döner.' : o.state === 'ship' ? 'Kapıda ödeme alınmadı. Sipariş iptal olur, ürünler stoğa geri döner.' : 'Ürünler stoğa geri döner, müşteriye e-posta gider.', 'Siparişi iptal et', 'x', o => act( o, 'cancel', {}, 'Sipariş iptal edildi' ) );

const LAST = 'codela.panel.carrier';
/** Who carries it, under which number, and whether the customer hears of it. */
function carriage( o ) {
	let last = ''; try { last = localStorage.getItem( LAST ) || ''; } catch {}
	const now = o.cargo.carrier || o.parcel?.carrier || ( o.cargo.carriers.some( c => c.id === last ) ? last : '' );
	const list = [ ...o.cargo.carriers ].sort( ( a, b ) => ( b.id === now ) - ( a.id === now ) ), pickCarrier = c => choice( 'carrier:' + c.id, c.name, c.id === now );
	return `<input type="hidden" name="carrier" value="${ esc( now ) }"><div role="radiogroup" aria-label="Kargo firması" data-carriers>${ group( [ ...list.slice( 0, 5 ).map( pickCarrier ), list.length > 6 && `<button type="button" class="row off" data-act="others"><span class="grow">Diğer firmalar</span>${ icon( 'down', 18 ) }</button><div data-others hidden>${ list.slice( 5 ).map( pickCarrier ).join( '' ) }</div>` ] ) }</div>
		<div style="margin-top:16px">${ group( [ field( 'tracking', 'Takip no', o.cargo.tracking || o.parcel?.tracking || '', { placeholder: 'İsteğe bağlı', autocapitalize: 'characters', spellcheck: 'false', maxlength: 60 } ), `<button type="button" class="row" role="switch" aria-checked="true" data-act="flip:notify"><span class="grow">Müşteriye haber ver</span><span class="switch"></span></button>` ], 'plain' ) }<input type="hidden" name="notify" value="1"></div>`;
}
function pickOne( name, value, screen ) {
	if ( name === 'others' ) { screen.querySelector( '[data-act=others]' ).remove(); screen.querySelector( '[data-others]' ).hidden = false; return 'none'; }
	if ( name !== 'carrier' ) return;
	screen.querySelector( '[name=carrier]' ).value = value;
	screen.querySelectorAll( '[data-carriers] [role=radio]' ).forEach( el => el.setAttribute( 'aria-checked', String( el.dataset.act === 'carrier:' + value ) ) );
	return 'none';
}
function carried( data ) {
	if ( data.tracking.trim() && ! data.carrier ) throw Object.assign( new Error( 'Kargo firmasını seç.' ), { field: '' } );
	try { if ( data.carrier ) localStorage.setItem( LAST, data.carrier ); } catch {}
	return { carrier: data.carrier, tracking: data.tracking.trim(), notify: data.notify === '1' };
}
export const ship = child( 'Kargoya ver', o => {
	if ( o.next !== 'ship' ) return past();
	if ( ! o.cargo.on ) return group( [ info( 'people', 'Alıcı', o.to || o.name ), info( 'map', 'Şehir', o.city ) ] ) + ( boot.duty === 'cargo' ? '' : hint( 'Müşteriye kargo takip numarası göndermek için Codela’da Kargo takibi özelliğini aç.' ) ) + main( { act: 'yes' }, 'truck', 'Kargoya verildi' );
	return `<form data-form="ship">${ carriage( o ) }${ save( 'Kargoya ver', 'truck' ) }</form>`;
}, {
	act: ( o, name, value, screen ) => name === 'yes' ? act( o, 'ship', {}, 'Kargoya verildi' ) : pickOne( name, value, screen ),
	submit: ( o, data ) => act( o, 'ship', carried( data ), 'Kargoya verildi' ),
} );
/** Some of it now, the rest later. */
export const part = child( 'Bir kısmını gönder', o => ! o.left.length ? past()
	: `<form data-form="part">${ label( 'Bu pakette ne var?' ) }${ group( o.left.map( x => stepper( 'n' + x.id, x.name, x.qty, { max: x.qty } ) ) ) }${ hint( 'Kalanlar “Hazırlanacak”ta bekler, sonra ayrı paketle gider.' ) }<div style="margin-top:16px">${ carriage( { ...o, cargo: { ...o.cargo, tracking: '' } } ) }</div>${ save( 'Bu paketi kargoya ver', 'truck' ) }</form>`, {
	act: ( _, name, value, screen ) => pickOne( name, value, screen ),
	submit( o, data ) {
		const items = Object.fromEntries( o.left.map( x => [ x.id, Math.min( x.qty, Math.max( 0, parseInt( data[ 'n' + x.id ], 10 ) || 0 ) ) ] ) );
		return act( o, 'part', { items, sent: o.parcels.length, ...carried( data ) }, 'Paket kargoya verildi' );
	},
} );
