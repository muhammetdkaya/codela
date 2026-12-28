/** Toplu barkod: prices of the orders that wait, bought one after another, then printed as one file (Geliver::labels). */
import { boot, get, post, remember, forget } from 'codela-panel/api';
import { esc, icon, money, tap, val, row, info, group, hint, label, title, blank, ghosts, main, save, select, toast, when } from 'codela-panel/ui';

const path = id => `orders/${ id }/label`, NAME = 'Toplu barkod', PRINT = 'siparisler/barkodlar/yazdir';
const wait = ms => new Promise( done => setTimeout( done, ms ) );
const on = ( rows, form ) => rows.filter( r => form.querySelector( `[value="${ r.id }"]` )?.checked );
/** The offer of the chosen firm, or the cheapest. */
const pick = ( r, firm ) => r.offers?.find( o => ! firm || o.code === firm );
const name = r => r.name || '#' + r.number;
const sizes = now => [ ...new Set( [ now, 1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 12, 15, 20, 25, 30 ] ) ].sort( ( a, b ) => a - b );
let turn = 0;

export const labels = { tab: 'siparisler', back: 'siparisler', load: 'labels', ghost: () => title( NAME ) + ghosts(),
	view( d ) {
		if ( ! d.on || d.broken ) return title( NAME ) + blank( 'link', d.on ? 'Geliver’e ulaşılamadı. Bağlantını kontrol et.' : 'Geliver bağlı değil.' ) + ( boot.duty ? '' : main( { to: 'ayarlar/baglantilar/geliver' }, 'link', 'Geliver' ) );
		const good = d.rows.filter( r => ! r.why ), odd = d.rows.filter( r => r.why );
		return title( NAME, d.test ? 'Deneme barkodu, ücret alınmaz' : d.balance == null ? '' : 'Geliver bakiyen ' + money( d.balance ) )
			+ group( [ d.ready.length && row( { to: PRINT }, 'barcode', 'Yazdırılacaklar', val( d.ready.length ) ) ] )
			+ ( d.rows.length ? '' : blank( 'check', 'Barkod bekleyen sipariş yok.' ) )
			+ ( good.length ? '<form>' + group( [ select( 'firm', 'Kargo firması', '', [ [ '', 'En ucuzu' ] ] ) ] )
				+ group( good.map( r => `<label class="row option" data-row="${ r.id }"><input type="checkbox" value="${ r.id }" checked><span class="grow">${ esc( name( r ) ) }<small></small></span><span class="end"><b></b><select aria-label="${ esc( name( r ) ) }: desi">${ sizes( r.desi ).map( n => `<option value="${ n }"${ n === r.desi ? ' selected' : '' }>${ n } desi</option>` ).join( '' ) }</select></span><span class="pick"></span></label>` ), 'plain' )
				+ '<p class="hint" data-short hidden></p>' + save( '…', 'barcode' ) + '</form>' : '' )
			+ ( odd.length ? label( 'Tek tek bak' ) + group( odd.map( r => row( { to: `siparisler/${ r.id }/barkod` }, 'alert', name( r ), val( { label_phone: 'Telefon', label_address: 'Adres', label_abroad: 'Yurt dışı' }[ r.why ] || '#' + r.number, 'warn' ) ) ) ) : '' )
			+ ( d.more ? hint( 'Kalanlar bunlar bitince gelir.' ) : '' );
	},
	ready( screen, d ) {
		const form = screen.querySelector( 'form' );
		if ( ! form ) return;
		const mine = ++turn, rows = d.rows.filter( r => ! r.why ), button = form.querySelector( '[type=submit]' ), firm = form.querySelector( '[name=firm]' ), short = form.querySelector( '[data-short]' );
		const alive = () => mine === turn && form.isConnected && ! form.classList.contains( 'going' );
		const show = () => {
			const names = new Map( rows.flatMap( r => r.offers || [] ).map( o => [ o.code, o.firm ] ) );
			for ( const [ code, name ] of names ) if ( ! [ ...firm.options ].some( o => o.value === code ) ) firm.add( new Option( name, code ) );
			for ( const r of rows ) {
				const line = form.querySelector( `[data-row="${ r.id }"]` ), offer = pick( r, firm.value ), box = line.querySelector( 'input' ), none = ! r.busy && ! offer;
				line.querySelector( 'small' ).textContent = [ '#' + r.number, r.busy ? r.city : r.note || offer?.firm || ( firm.value ? 'Bu firma gitmiyor' : 'Fiyat gelmedi' ), r.due && ( r.busy || offer ) ? 'Kapıda ' + money( r.due ) : '' ].filter( Boolean ).join( ' · ' );
				line.querySelector( '.end b' ).textContent = offer ? money( offer.price ) : '';
				line.classList.toggle( 'busy', r.busy );
				if ( box.disabled !== none ) { box.disabled = none; box.checked = ! none; }
			}
			const list = on( rows, form ), left = list.filter( r => r.busy ).length, sum = list.reduce( ( all, r ) => all + ( pick( r, firm.value )?.price || 0 ), 0 );
			button.disabled = ! list.length || left > 0;
			button.innerHTML = icon( 'barcode', 19 ) + esc( left ? `Fiyatlar geliyor ${ list.length - left } / ${ list.length }` : list.length ? `${ list.length } barkod çıkar · ${ money( sum ) }` : 'Sipariş seç' );
			short.hidden = d.test || d.balance == null || left > 0 || sum <= d.balance;
			short.textContent = short.hidden ? '' : `Geliver bakiyen ${ money( d.balance ) }. Yetmezse kalan barkodlar çıkmaz.`;
		};
		/** Firms answer one after another: the list is asked for again until all have. */
		const ask = async r => {
			const now = r.turn, same = () => alive() && now === r.turn;
			try {
				let data = r.asked ? await get( path( r.id ) ) : null;
				r.asked = false;
				if ( ! same() ) return;
				if ( ! data || ! data.offers && ! data.label && data.open ) data = await post( path( r.id ), { desi: r.desi } );
				for ( let left = 12; left && same() && ! data.done && ! data.label && data.open; left-- ) { await wait( 1500 ); if ( same() ) data = await get( path( r.id ) ); }
				if ( ! same() ) return;
				r.offers = data.label || ! data.open ? [] : data.offers || [];
				r.note = data.label ? 'Barkodu var' : data.open ? r.offers.length || ! r.due ? '' : 'Kapıda ödeme alan yok' : 'Tamamlanmış';
			} catch ( error ) {
				if ( ! same() ) return;
				r.offers = []; r.note = error.message;
			}
			r.busy = false;
			show();
		};
		const queue = [ ...rows ];
		let hands = 0;
		const work = async () => { hands++; while ( queue.length && alive() ) await ask( queue.shift() ); hands--; };
		const start = () => { while ( hands < 3 && queue.length ) work(); };
		for ( const r of rows ) { r.turn = 0; r.busy = true; r.offers = null; r.note = ''; }
		form.addEventListener( 'change', event => {
			const line = event.target.closest( '[data-row]' ), r = line && event.target.tagName === 'SELECT' && rows.find( one => String( one.id ) === line.dataset.row );
			if ( r ) {
				Object.assign( r, { desi: +event.target.value, turn: r.turn + 1, busy: true, asked: false, offers: null, note: '' } );
				if ( ! queue.includes( r ) ) queue.push( r );
				start();
			}
			show();
		} );
		show();
		start();
	},
	/** One after another, each through its order's own door and only for the price on its row. Whoever leaves the page stops the walk; what is bought stays bought. */
	async submit( d, data, form ) {
		const list = on( d.rows, form ).map( r => [ r, pick( r, data.firm ) ] ), button = form.querySelector( '[type=submit]' );
		if ( ! list.length || list.some( ( [ r, offer ] ) => r.busy || ! offer ) ) return 'none';
		let made = 0, bad = 0;
		form.classList.add( 'going' );
		form.querySelectorAll( 'input, select' ).forEach( el => { el.disabled = true; } );
		forget( 'labels' ); forget( 'orders?' );
		for ( const [ r, offer ] of list ) {
			if ( ! form.isConnected ) return 'none';
			const line = form.querySelector( `[data-row="${ r.id }"]` ), say = ( text, tone = '' ) => { line.querySelector( '.end' ).innerHTML = val( text, tone ); };
			button.textContent = `${ made + bad + 1 } / ${ list.length }`;
			say( 'Çıkıyor' );
			line.scrollIntoView( { block: 'nearest', behavior: 'smooth' } );
			forget( path( r.id ) );
			try {
				remember( 'orders/' + r.id, await post( path( r.id ) + '/buy', { offer: offer.id, price: offer.price } ) );
				made++;
				say( 'Çıktı', 'green' );
			} catch ( error ) {
				bad++;
				say( 'Çıkmadı', 'red' );
				line.classList.add( 'snag' );
				line.querySelector( 'small' ).textContent = error.code === 'changed' ? 'Fiyat ya da sipariş değişti.' : error.message;
				forget( 'orders/' + r.id );
				// Without money or connection the rest would hear the same.
				if ( [ 'label_balance', 'offline', 'link_down', 'link_key' ].includes( error.code ) ) break;
			}
		}
		if ( ! form.isConnected ) return 'none';
		const rest = list.length - made;
		toast( rest ? `${ made } barkod çıktı, ${ rest } çıkmadı` : `${ made } barkod hazır`, rest ? 'alert' : 'check' );
		if ( ! rest ) return 'replace:' + PRINT;
		button.closest( '.cta' ).outerHTML = made ? main( { to: PRINT }, 'barcode', 'Çıkanları yazdır' ) : main( { to: 'siparisler' }, 'check', 'Siparişlere dön' );
		return 'none';
	},
};

/* ----------------------------------------------------------- Printing */

const files = new Map(), PAPER = 'codela-panel-paper';
const paper = () => { try { return localStorage.getItem( PAPER ) === 'a4' ? 'a4' : 'label'; } catch { return 'label'; } };
const file = id => files.get( id ) || files.set( id, fetch( `${ boot.root }${ path( id ) }/file`, { credentials: 'same-origin', headers: { 'X-WP-Nonce': boot.nonce } } ).then( answer => { if ( ! answer.ok ) throw new Error(); return answer.arrayBuffer(); } ).catch( error => { files.delete( id ); throw error; } ) ).get( id );

/** All labels in one PDF: a page for each, or four on an A4 sheet when they fit there in their own size. */
async function join( parts, a4 ) {
	const { PDFDocument } = await import( './pdf-lib-1.17.1.js' ), out = await PDFDocument.create(), W = 595.28, H = 841.89;
	let sheet = null, spot = 0;
	for ( const part of parts ) {
		const from = await PDFDocument.load( part );
		for ( const page of from.getPages() ) {
			const { x, y, width, height } = page.getMediaBox(), crop = page.getCropBox(), fit = Math.min( W / 2 / width, H / 2 / height );
			// A label that is turned, cut or would have to shrink keeps a page of its own: its barcode must stay readable.
			const plain = a4 && ! x && ! y && crop.width === width && crop.height === height && page.getRotation().angle % 360 === 0 && fit >= .92;
			const box = plain ? await out.embedPage( page ).catch( () => null ) : null;
			if ( ! box ) {
				out.addPage( ( await out.copyPages( from, [ from.getPages().indexOf( page ) ] ) )[ 0 ] );
				continue;
			}
			if ( ! sheet || spot === 4 ) { sheet = out.addPage( [ W, H ] ); spot = 0; }
			const size = Math.min( 1, fit );
			sheet.drawPage( box, { x: spot % 2 * W / 2 + ( W / 2 - width * size ) / 2, y: ( spot < 2 ? H / 2 : 0 ) + ( H / 2 - height * size ) / 2, xScale: size, yScale: size } );
			spot++;
		}
	}
	return new File( [ await out.save() ], 'barkodlar.pdf', { type: 'application/pdf' } );
}

const today = at => new Date( at * 1000 ).toDateString() === new Date().toDateString();
export const print = { tab: 'siparisler', back: 'siparisler', load: 'labels?ready=1', ghost: () => title( 'Barkodları yazdır' ) + ghosts(),
	view( d ) {
		if ( ! d.ready.length ) return title( 'Barkodları yazdır' ) + blank( 'check', 'Yazdırılacak barkod yok.' );
		const fresh = d.ready.some( r => today( r.at ) );
		return title( 'Barkodları yazdır', 'Kuryeyi bekleyen paketler' ) + '<form>' + group( [ select( 'paper', 'Kâğıt', paper(), [ [ 'label', 'Etiket kâğıdı' ], [ 'a4', 'A4, sayfada dört' ] ] ) ] )
			+ group( d.ready.map( r => `<label class="row option" data-row="${ r.id }"><input type="checkbox" value="${ r.id }"${ ! fresh || today( r.at ) ? ' checked' : '' }><span class="grow">${ esc( name( r ) ) }<small>#${ esc( r.number ) } · ${ esc( r.firm ) }</small></span><span class="val">${ esc( when( r.at ) ) }</span><span class="pick"></span></label>` ), 'plain' )
			+ '<div class="cta fixed" data-out></div></form>';
	},
	/** The file is made before the tap, so that the tap itself opens it: a browser lets nothing open later. */
	ready( screen, d ) {
		const form = screen.querySelector( 'form' );
		if ( ! form ) return;
		const box = form.querySelector( '[data-out]' ), kind = form.querySelector( '[name=paper]' );
		const button = text => { box.innerHTML = `<button type="button" class="primary" disabled>${ icon( 'barcode', 19 ) }${ esc( text ) }</button>`; };
		let mine = 0, url = '';
		const make = async () => {
			const now = ++mine, list = on( d.ready, form ), same = () => now === mine && form.isConnected, parts = [];
			if ( url ) { URL.revokeObjectURL( url ); url = ''; }
			if ( ! list.length ) return button( 'Barkod seç' );
			button( `Hazırlanıyor 0 / ${ list.length }` );
			for ( const r of list ) {
				const part = await file( r.id ).catch( () => null );
				if ( ! same() ) return;
				const cell = form.querySelector( `[data-row="${ r.id }"] .val` );
				if ( part ) { parts.push( part ); cell.textContent = when( r.at ); } else cell.textContent = 'Alınamadı';
				cell.classList.toggle( 'red', ! part );
				button( `Hazırlanıyor ${ parts.length } / ${ list.length }` );
			}
			if ( ! parts.length ) return button( 'Barkodlar alınamadı' );
			let pdf;
			try { pdf = await join( parts, kind.value === 'a4' ); } catch { if ( same() ) button( 'Barkodlar birleşmedi' ); return; }
			if ( ! same() ) return;
			url = URL.createObjectURL( pdf );
			box.innerHTML = tap( { href: url, cls: 'primary', extra: { target: '_blank', rel: 'noopener' } }, icon( 'barcode', 19 ) + esc( `${ parts.length } barkodu yazdır` ) );
			// An app on the iPhone's home screen has no tab to open: its share sheet has "Yazdır".
			if ( navigator.standalone && navigator.canShare?.( { files: [ pdf ] } ) ) box.firstElementChild.addEventListener( 'click', event => { event.preventDefault(); navigator.share( { files: [ pdf ] } ).catch( () => {} ); } );
		};
		form.addEventListener( 'change', event => {
			if ( event.target === kind ) try { localStorage.setItem( PAPER, kind.value ); } catch { /* A private window keeps nothing. */ }
			make();
		} );
		make();
	},
	submit: () => 'none',
};

export const routes = [ [ 'siparisler/barkodlar', labels ], [ PRINT, print ] ];
export const duty = { cargo: [ 'siparisler/barkodlar', PRINT ] };
export const tools = () => boot.geliver ? [ { to: 'siparisler/barkodlar', name: 'Toplu barkod', icon: 'barcode' } ] : [];
