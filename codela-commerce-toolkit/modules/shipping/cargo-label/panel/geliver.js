/** Geliver: the connection, and the cargo label of an order. Buying follows the price on the button (class-geliver.php). */
import { boot, get, post, remember, forget } from 'codela-panel/api';
import { esc, icon, money, tap, val, row, info, group, hint, label, title, blank, ghosts, main, save, field, stepper, toggle, toast, when } from 'codela-panel/ui';

/* ------------------------------------------------------- Connection */

const kept = ( data, message, then = 'stay' ) => { remember( 'links', data ); boot.geliver = data.geliver.on; forget( 'orders/' ); forget( 'modules' ); toast( message ); return then; };
export const geliver = { tab: 'ayarlar', back: 'ayarlar/teslimat/firma', load: 'links', ghost: () => title( 'Geliver' ) + ghosts( 3 ),
	view( { geliver: g } ) {
		if ( ! g.on ) return title( 'Geliver', 'Kargo firmalarının fiyatları yan yana, barkod tek dokunuşla.' ) + `<form>${ group( [ field( 'key', 'Anahtar', '', { type: 'password', required: true, maxlength: 2000, autocapitalize: 'off', spellcheck: 'false', autocomplete: 'off' } ) ] ) }${ hint( 'Ücreti Geliver’e kendi bakiyenden ödersin. Alıcının adı, telefonu ve adresi Geliver’e gider.' ) }`
			+ group( [ row( { href: 'https://app.geliver.io/apitokens', extra: { target: '_blank', rel: 'noopener' } }, 'lock', 'Anahtarını Geliver’den al' ) ] )
			+ ( g.can ? save( 'Bağla', 'link' ) : `<div class="cta fixed"><button type="button" class="primary" disabled>Satışa açılınca bağlanır</button></div>` ) + '</form>';
		const out = { target: '_blank', rel: 'noopener' };
		return title( 'Geliver', g.broken ? '' : 'Bağlı' ) + ( g.broken ? `<p class="error" role="alert">${ g.broken === 'link_key' ? 'Geliver anahtarını artık kabul etmiyor. Bağlantıyı kesip yeni anahtarla bağla.' : 'Geliver şu an cevap vermiyor.' }</p>` : '' )
			+ group( [
				g.balance !== null && row( { href: 'https://app.geliver.io', extra: out }, 'card', 'Bakiyen', val( money( g.balance ), g.balance > 0 ? '' : 'warn' ) ),
				! g.broken && ! g.sender && row( { href: 'https://app.geliver.io', extra: out }, 'map', 'Gönderici adresi', val( 'Eksik', 'warn' ) ),
				boot.preview && toggle( 'test', 'flow', 'Ücretsiz deneme barkodu', g.test ),
			] ) + ( ! g.broken && ! g.sender ? hint( 'Geliver’de bir gönderici adresi ekle ve varsayılan yap.' ) : g.test ? hint( 'Deneme barkoduyla kargo gitmez, ücret alınmaz.' ) : hint( 'Siparişte “Kargoya ver” deyince fiyatlar gelir.' ) )
			+ '<button type="button" class="quiet danger" data-act="remove">Bağlantıyı kes</button>';
	},
	submit: ( _, data ) => post( 'links/geliver', data ).then( answer => kept( answer, 'Geliver bağlandı' ) ),
	async act( data, name, value, screen ) {
		if ( name === 'test' ) return kept( await post( 'links/geliver/test', { on: ! data.geliver.test } ), data.geliver.test ? 'Gerçek barkoda geçtin' : 'Deneme barkodu açık' );
		if ( name !== 'remove' ) return null;
		const button = screen.querySelector( '[data-act=remove]' );
		if ( ! button.dataset.sure ) { button.dataset.sure = 1; button.textContent = 'Kesmek için bir daha dokun'; return 'none'; }
		return kept( await post( 'links/geliver/remove', {} ), 'Bağlantı kesildi' );
	},
};

/* ------------------------------------------------------------- Label */

const path = id => `orders/${ id }/label`;
const states = { PRE_TRANSIT: 'Kurye bekleniyor', TRANSIT: 'Yolda', DELIVERED: 'Teslim edildi', RETURNED: 'Geri dönüyor', FAILURE: 'Teslim edilemedi' };
const steps = { pickup_scheduled: 'Kurye gelecek', pickup_out_for_collection: 'Kurye yola çıktı', pickup_failed: 'Kurye alamadı', package_processing: 'Aktarma merkezinde', delivery_scheduled: 'Teslim şubesinde', out_for_delivery: 'Dağıtımda', package_damaged: 'Paket hasarlı', package_lost: 'Kayboldu', delivery_rescheduled: 'Dağıtım günü değişti' };
export const parcel = l => steps[ l.sub ] || states[ l.state ] || 'Kurye bekleniyor';
const wrong = { label_phone: 'Alıcının cep telefonu eksik ya da yanlış.', label_address: 'Alıcının adresi, ilçesi ya da ili eksik.', label_abroad: 'Yurt dışına barkod buradan çıkmaz.' };

const offer = ( o, on ) => `<label class="row option"><input type="radio" name="offer" value="${ esc( o.id ) }" data-price="${ o.price }"${ on ? ' checked' : '' }><span class="grow">${ esc( o.firm ) }${ o.days || o.own ? `<small>${ esc( [ o.own && 'Kendi anlaşman', o.days && `Yaklaşık ${ o.days } gün` ].filter( Boolean ).join( ' · ' ) ) }</small>` : '' }</span><b class="price">${ money( o.price ) }</b><span class="pick"></span></label>`;
const list = data => ! data.offers || ! data.offers.length && ! data.done ? ghosts( 3 )
	: data.offers.length ? label( 'Kargo firması' ) + `<div role="radiogroup" aria-label="Kargo firması">${ group( data.offers.map( ( o, i ) => offer( o, ! i ) ), 'plain' ) }</div>` + hint( 'Ücret Geliver bakiyenden düşer.' )
		: blank( 'truck', data.due ? 'Kapıda ödemeyi alan bir firma çıkmadı.' : 'Bu adrese fiyat gelmedi.' );
let turn = 0;

/** Asks for the prices of a parcel and keeps the button on the chosen one. */
function pricing( screen, d, door, word ) {
	const form = screen.querySelector( 'form' );
	if ( ! form ) return;
	const mine = ++turn, box = form.querySelector( '[data-offers]' ), button = form.querySelector( '[type=submit]' ), desi = form.querySelector( '[name=desi]' );
	let last = d.offers ? d.desi : 0, timer = 0;
	const alive = () => mine === turn && form.isConnected;
	const count = () => { const on = form.querySelector( '[name=offer]:checked' ); button.disabled = ! on; button.innerHTML = icon( 'barcode', 19 ) + esc( word + ( on ? ' · ' + money( +on.dataset.price ) : '' ) ); };
	const show = data => { Object.assign( d, data ); box.innerHTML = list( data ); count(); };
	/** Firms answer one after another: the list is asked for again until all have. */
	const settle = async ( data, left = 12 ) => {
		if ( ! alive() ) return;
		if ( data.label ) { remember( door, data ); forget( `orders/${ d.id }` ); return 'label'; }
		show( data );
		if ( data.done || ! left ) { if ( ! data.offers?.length ) { data.offers = []; data.done = true; show( data ); } return; }
		await new Promise( done => setTimeout( done, 1500 ) );
		return alive() ? settle( await get( door ), left - 1 ) : undefined;
	};
	const ask = async () => {
		const n = Math.min( 100, Math.max( 1, parseInt( desi.value, 10 ) || 1 ) );
		if ( ! alive() || n === last ) return;
		last = n; d.offers = null; d.done = false; box.innerHTML = list( d ); count();
		try { return await settle( await post( door, { desi: n } ) ); } catch ( error ) {
			if ( ! alive() ) return;
			last = 0; box.innerHTML = `<p class="error" role="alert">${ esc( error.message ) }</p>`; count();
		}
	};
	form.addEventListener( 'change', count );
	desi.addEventListener( 'input', () => { clearTimeout( timer ); timer = setTimeout( ask, 700 ); } );
	count();
	return ( last ? d.done ? null : settle( d ) : ask() )?.then?.( answer => answer === 'label' ? 'stay' : undefined );
}

export const barcode = { tab: 'siparisler', back: p => 'siparisler/' + p.id, load: p => path( p.id ), ghost: () => title( 'Kargoya ver' ) + ghosts( 4 ),
	view( d ) {
		const l = d.label, sub = `#${ d.number } · ${ d.name }`;
		if ( l ) return title( l.firm, sub ) + group( [
			info( 'flow', 'Durum', parcel( l ), [ 'FAILURE', 'RETURNED' ].includes( l.state ) ? 'red' : '' ),
			l.barcode && info( 'barcode', 'Barkod', l.barcode ),
			l.tracking && l.tracking !== l.barcode && info( 'list', 'Takip no', l.tracking ),
			info( 'tag', 'Ücreti', l.test ? 'Deneme' : money( l.price ) ),
			info( 'clock', 'Çıkarıldı', when( l.at, true ) ),
		] ) + ( l.state === 'PRE_TRANSIT' ? group( [ row( { to: `siparisler/${ d.id }/kargo` }, 'truck', 'Kargoya verdim' ) ] ) + hint( 'Kargo firması paketi alınca sipariş kendiliğinden ilerler, müşteriye takip numarası gider.' ) : '' )
			+ ( l.url && l.state === 'PRE_TRANSIT' ? main( { href: l.url, extra: { target: '_blank', rel: 'noopener' } }, 'barcode', 'Barkodu yazdır' ) : '' );
		const byHand = `<button type="button" class="quiet" data-act="open:siparisler/${ d.id }/kargo">Takip numarasını kendim yazacağım</button>`;
		if ( ! d.on ) return title( 'Kargoya ver', sub ) + blank( 'link', 'Geliver bağlı değil.' ) + byHand;
		if ( ! d.open ) return title( 'Kargoya ver', sub ) + blank( 'check', 'Bu adım tamamlanmış.' );
		if ( d.why ) return title( 'Kargoya ver', sub ) + blank( 'map', wrong[ d.why ] || 'Adresi kontrol et.' ) + ( d.why === 'label_abroad' ? '' : group( [ row( { to: `siparisler/${ d.id }/duzenle` }, 'edit', 'Siparişi düzenle' ) ] ) ) + byHand;
		return title( 'Kargoya ver', sub ) + `<form>${ group( [ stepper( 'desi', 'Desi', d.desi, { max: 100 } ) ] ) }${ hint( 'Paketin kilosu daha büyükse kilosunu yaz.' ) }${ d.due ? group( [ info( 'card', 'Kapıda alınacak', money( d.due ) ) ] ) : '' }<div data-offers aria-live="polite">${ list( d ) }</div>${ byHand }${ save( 'Barkodu çıkar', 'barcode' ) }</form>`;
	},
	menu: ( _, d ) => d.label?.state === 'PRE_TRANSIT' ? [ { to: `siparisler/${ d.id }/barkod/iptal`, name: 'Barkodu iptal et', icon: 'x' } ] : [],
	ready: ( screen, d ) => pricing( screen, d, path( d.id ), 'Barkodu çıkar' ),
	async submit( d, data, form ) {
		const on = form.querySelector( '[name=offer]:checked' );
		if ( ! on ) return null;
		const order = await post( path( d.id ) + '/buy', { offer: on.value, price: +on.dataset.price } );
		turn++;
		return done( order, 'Barkod hazır' );
	},
};
export const voided = { tab: 'siparisler', back: p => `siparisler/${ p.id }/barkod`, load: p => path( p.id ), ghost: () => title( 'Barkodu iptal et' ) + ghosts( 2 ),
	view: d => title( 'Barkodu iptal et', `#${ d.number } · ${ d.name }` ) + ( d.label?.state === 'PRE_TRANSIT'
		? group( [ info( 'truck', 'Kargo firması', d.label.firm ), info( 'tag', 'Ücreti', d.label.test ? 'Deneme' : money( d.label.price ) ) ] ) + hint( 'Paketi kargoya verdiysen iptal etme. Ücretin iadesini Geliver hesabında görürsün.' ) + main( { act: 'yes' }, 'x', 'Barkodu iptal et' )
		: blank( 'check', 'İptal edilecek barkod yok.' ) ),
	act: ( d, name ) => name === 'yes' ? post( path( d.id ) + '/cancel', {} ).then( order => { done( order, 'Barkod iptal edildi' ); return 'replace:siparisler/' + d.id; } ) : null,
};
/** The order as it stands now; the label page itself is asked again. */
function done( order, message ) {
	forget( 'orders?' ); forget( path( order.id ) );
	remember( 'orders/' + order.id, order );
	toast( message );
	return 'back';
}

/* ------------------------------------------------- The way back (P1-51) */

const back = id => `messages/${ id }/cargo/label`, HEAD = 'İade kargosu';
export const homing = l => ( { PRE_TRANSIT: 'Müşteri bekleniyor', TRANSIT: 'Yolda', DELIVERED: 'Sana ulaştı', RETURNED: 'Müşteriye dönüyor', FAILURE: 'Teslim edilemedi' } )[ l.state ] || 'Müşteri bekleniyor';
/** The request itself is asked again; its page shows the new message. */
const moved = ( p, d ) => { forget( 'messages/' + p.id ); forget( 'messages?' ); return remember( back( p.id ), d ); };
export const homeward = { tab: 'mesajlar', back: p => 'mesajlar/' + p.id, load: p => back( p.id ), ghost: () => title( HEAD ) + ghosts( 4 ),
	view( d, p ) {
		const l = d.label, sub = `#${ d.number } · ${ d.name }`;
		if ( l ) return title( HEAD, sub ) + group( [
			info( 'flow', 'Durum', homing( l ), [ 'FAILURE', 'RETURNED' ].includes( l.state ) ? 'red' : l.state === 'DELIVERED' ? 'green' : '' ),
			info( 'truck', 'Kargo firması', l.firm ),
			info( 'barcode', 'Kod', l.barcode || 'Hazırlanıyor' ),
			info( 'tag', 'Ücreti', l.test ? 'Deneme' : money( l.price ) ),
			info( 'clock', 'Alındı', when( l.at, true ) ),
		] ) + ( l.state !== 'PRE_TRANSIT' ? '' : d.given ? hint( `Kod müşteriye gitti. Paketi ${ l.firm } şubesine bu kodla verir.` ) : l.barcode ? main( { act: 'give' }, 'send', 'Kodu müşteriye gönder' ) : hint( 'Kod gelince buradan müşteriye gönderirsin.' ) );
		const byHand = `<button type="button" class="quiet" data-act="open:mesajlar/${ p.id }/kargo">Kodu kendim yazacağım</button>`;
		if ( ! d.on ) return title( HEAD, sub ) + blank( 'link', 'Geliver bağlı değil.' ) + byHand;
		if ( ! d.open ) return title( HEAD, sub ) + blank( 'check', 'Önce iade isteğini onayla.' );
		if ( d.why ) return title( HEAD, sub ) + blank( 'map', wrong[ d.why ] || 'Adresi kontrol et.' ) + byHand;
		return title( HEAD, sub ) + `<form>${ group( [ stepper( 'desi', 'Desi', d.desi, { max: 100 } ) ] ) }<div data-offers aria-live="polite">${ list( d ) }</div>${ hint( 'Kod müşteriye mesaj olarak gider.' ) }${ byHand }${ save( 'Kodu gönder', 'barcode' ) }</form>`;
	},
	menu: ( _, d, p ) => d.label?.state === 'PRE_TRANSIT' ? [ { to: `mesajlar/${ p.id }/iade-kargosu/iptal`, name: 'İade kargosunu iptal et', icon: 'x' } ] : [],
	ready: ( screen, d, p ) => pricing( screen, d, back( p.id ), 'Kodu gönder' ),
	async submit( d, data, form, p ) {
		const on = form.querySelector( '[name=offer]:checked' );
		if ( ! on ) return null;
		const now = moved( p, await post( back( p.id ) + '/buy', { offer: on.value, price: +on.dataset.price } ) );
		turn++;
		toast( now.given ? 'Kod müşteriye gitti' : 'Kod alındı', now.given ? 'check' : 'clock' );
		return now.given ? 'back' : 'stay';
	},
	async act( d, name, _, screen, p ) {
		if ( name !== 'give' ) return null;
		await post( `messages/${ p.id }/cargo`, { carrier: d.label.firm, code: d.label.barcode } );
		moved( p, { ...d, given: true } );
		toast( 'Kod müşteriye gitti' );
		return 'back';
	},
};
export const unsent = { tab: 'mesajlar', back: p => `mesajlar/${ p.id }/iade-kargosu`, load: p => back( p.id ), ghost: () => title( 'İade kargosunu iptal et' ) + ghosts( 2 ),
	view: d => title( 'İade kargosunu iptal et', `#${ d.number } · ${ d.name }` ) + ( d.label?.state === 'PRE_TRANSIT'
		? group( [ info( 'truck', 'Kargo firması', d.label.firm ), info( 'barcode', 'Kod', d.label.barcode ), info( 'tag', 'Ücreti', d.label.test ? 'Deneme' : money( d.label.price ) ) ] ) + hint( 'Müşterideki kod geçersiz olur, ona haber ver. Ücretin iadesini Geliver hesabında görürsün.' ) + main( { act: 'yes' }, 'x', 'İade kargosunu iptal et' )
		: blank( 'check', 'İptal edilecek kargo yok.' ) ),
	act: ( d, name, _, screen, p ) => name === 'yes' ? post( back( p.id ) + '/cancel', {} ).then( now => { moved( p, now ); toast( 'İade kargosu iptal edildi' ); return 'replace:mesajlar/' + p.id; } ) : null,
};

/* ----------------------------------------------- What the app takes (parts.js) */

export const routes = [ [ 'ayarlar/baglantilar/geliver', geliver ], [ 'siparisler/:id/barkod', barcode ], [ 'siparisler/:id/barkod/iptal', voided ], [ 'mesajlar/:id/iade-kargosu', homeward ], [ 'mesajlar/:id/iade-kargosu/iptal', unsent ] ];
export const duty = { cargo: [ 'siparisler/:id/barkod', 'siparisler/:id/barkod/iptal' ] };
export const joins = { kargo: ( { geliver: g } ) => [ row( { to: 'ayarlar/baglantilar/geliver' }, 'truck', 'Geliver', g.on ? val( g.broken ? 'Kontrol et' : 'Bağlı', g.broken ? 'warn' : '' ) : '' ) ] };
