/**
 * Mağazanı aç: the scene in which a member's store is opened. The name is written on a sign,
 * the shop comes down below it while the store is really being made, its door opens and the
 * walk in ends in the store's own panel. The scene stays on the page; only its step changes:
 * name, work, in.
 */
import { boot, post, forget } from 'codela-panel/api';
import { esc } from 'codela-panel/ui';

const $ = q => document.querySelector( q ), scene = () => $( '.open' );
const calm = () => matchMedia( '(prefers-reduced-motion:reduce)' ).matches;
const wait = ms => new Promise( done => setTimeout( done, calm() ? 0 : ms ) );

/** The address as the server will make it; a name that is taken gets a number there. */
const slug = name => name.toLocaleLowerCase( 'tr' ).replace( /['’]/g, '' ).replace( /[çğıöşüâîû]/g, c => ( { ç: 'c', ğ: 'g', ı: 'i', ö: 'o', ş: 's', ü: 'u', â: 'a', î: 'i', û: 'u' }[ c ] ) ).normalize( 'NFD' ).replace( /[^a-z0-9]+/g, '-' ).slice( 0, 30 ).replace( /^-+|-+$/g, '' );
const address = name => name.trim() ? `Adresin: <b>${ esc( boot.trials ) }${ slug( name ).length > 1 ? slug( name ) : 'magaza' }</b>` : 'Dokun, mağazanın adını yaz';

const firstPanel = '<h1 tabindex="-1">Mağazanı aç, 14 gün ücretsiz</h1><button class="primary" type="submit" aria-disabled="true">Mağazamı aç</button>';
export const view = () => `<form class="open" data-scene="name">
	<div class="oa-scene"><div class="oa-floor"></div><div class="oa-spill"></div>
		<div class="oa-door"><i class="oa-way"></i><i class="oa-leaf"></i></div>
		<div class="oa-body"><i class="oa-dark"></i><i class="oa-lit"></i><i class="oa-win"></i></div>
		<div class="oa-board"><i class="oa-dark"></i><i class="oa-lit"></i></div>
		<div class="oa-sign"><input name="name" aria-label="Mağazanın adı" maxlength="28" autocomplete="off" autocapitalize="words" spellcheck="false" enterkeyhint="go" placeholder="Mağazanın adı"><span class="oa-sample" aria-hidden="true"></span></div></div>
	<div class="oa-col"><p class="oa-title" aria-hidden="true">Mağazanı aç,<b>14 gün ücretsiz</b></p><p class="oa-addr" role="status">${ address( '' ) }</p><div class="oa-panel">${ firstPanel }</div></div></form>`;

/* ---------------------------------------------------------- Where things stand */

let ruler;
/** Long names shrink so that they always fit the sign. */
function fit() {
	const el = scene(), input = el?.querySelector( 'input' );
	if ( ! input ) return;
	let size = 28;
	if ( input.value.trim() ) {
		const css = getComputedStyle( input );
		ruler ??= document.createElement( 'canvas' ).getContext( '2d' );
		ruler.font = `${ css.fontWeight } 100px ${ css.fontFamily }`;
		size = Math.max( 16, Math.min( el.dataset.scene === 'name' ? 48 : 44, 33000 / ( ruler.measureText( input.value ).width * .98 ) ) );
	}
	input.style.fontSize = size + 'px';
}
// The shop is drawn at 130 px per metre; its middle is 1.56 m from the left and the sign's top 3.32 m above the ground.
const M = 130, SX = 1.56, SY = 3.32, DOOR = { x: .93, y: 1.22 };
function place() {
	const el = scene();
	if ( ! el ) return;
	const shop = el.querySelector( '.oa-scene' ), panel = el.querySelector( '.oa-panel' ), step = el.dataset.scene, eye = window.visualViewport;
	if ( eye && eye.scale > 1.05 ) return;
	const full = document.documentElement.clientHeight, typing = !! eye && full - eye.height > 120, w = el.clientWidth, h = typing ? eye.height : full, css = getComputedStyle( el );
	const top = parseFloat( css.paddingTop ) || 0, low = typing ? 12 : Math.max( 20, ( parseFloat( css.paddingBottom ) || 0 ) + 4 );
	el.classList.toggle( 'is-typing', typing && step === 'name' );
	for ( const [ name, value ] of [ [ '--h', h ], [ '--y', typing ? eye.offsetTop : 0 ], [ '--low', low ] ] ) el.style.setProperty( name, value + 'px' );
	// The point (x, y) of the shop, in metres, is put on the screen point (left, down); one metre is u pixels.
	const put = ( u, x, y, left, down ) => { shop.style.transform = `translate3d(${ left - ( x + SX ) * u }px,${ down - ( SY - y ) * u }px,0) scale(${ u / M })`; };
	if ( step === 'in' ) return put( w < 700 ? Math.max( w / .8, h / 2 ) : h / 1.9, DOOR.x, DOOR.y, w / 2, h / 2 );
	if ( step === 'name' ) {
		const u = Math.min( w - 40, 400 ) / 3.04, head = full <= 620 ? 76 : 88, from = top + 16, to = h - low - 76, need = typing ? .8 * u + 40 : head + 34 + .8 * u + 40;
		const y = from + Math.max( 0, to - from - need ) * ( typing ? .5 : .44 ), sign = typing ? y : y + head + 34;
		el.style.setProperty( '--title', y + 'px' );
		el.style.setProperty( '--addr', sign + .8 * u + 18 + 'px' );
		return put( u, 0, 3.265, w / 2, sign );
	}
	const under = low + panel.offsetHeight, from = top + 50, room = h - under - 28 - from, u = Math.max( 40, Math.min( Math.min( w - 32, 430 ) / 3.04, room / SY ) );
	put( u, 0, -.05, w / 2, h - under - 28 - Math.max( 0, room - SY * u ) * .5 );
}
for ( const target of [ window, window.visualViewport ] ) target?.addEventListener( 'resize', place );
window.visualViewport?.addEventListener( 'scroll', place );
// Coming back with the browser's own button would show the open door again.
addEventListener( 'pageshow', event => { if ( event.persisted && scene()?.dataset.scene === 'in' ) location.reload(); } );

function go( step, panel ) {
	const el = scene();
	el.dataset.scene = step;
	el.toggleAttribute( 'data-lit', step !== 'name' );
	const input = el.querySelector( 'input' ), box = el.querySelector( '.oa-panel' );
	input.readOnly = step !== 'name';
	if ( step !== 'name' ) input.blur();
	if ( panel ) { box.classList.remove( 'is-new' ); box.innerHTML = panel; void box.offsetWidth; box.classList.add( 'is-new' ); }
	el.querySelector( '.oa-scene' ).classList.add( 'is-moving' );
	fit(); place();
}

/* ---------------------------------------------------------- The sign */

function write( input ) {
	const el = scene(), named = !! input.value.trim();
	el.toggleAttribute( 'data-named', named );
	el.querySelector( '.oa-addr' ).innerHTML = address( input.value );
	el.querySelector( '.primary' ).setAttribute( 'aria-disabled', String( ! named ) );
	fit();
}
/** Until the owner writes, the sign shows how it will look: a few names are written and wiped. */
const samples = [ 'Luna', 'Mavi Atölye', 'Ada Butik', 'Çınar Ev' ];
let timer = 0;
function show() {
	clearTimeout( timer );
	let word = 0, n = 0, wipe = false;
	const next = () => {
		const box = scene()?.querySelector( '.oa-sample' );
		if ( ! box ) return;
		if ( calm() ) { box.textContent = samples[ 0 ]; return; }
		let pause = wipe ? 45 : 105;
		if ( ! wipe && n < samples[ word ].length ) n++;
		else if ( ! wipe ) { wipe = true; pause = 1500; } else if ( n ) n--;
		else { wipe = false; word = ( word + 1 ) % samples.length; }
		box.textContent = samples[ word ].slice( 0, n );
		timer = setTimeout( next, pause );
	};
	next();
}
export function ready() {
	const el = scene();
	if ( ! el || el.dataset.ready ) return;
	el.dataset.ready = '1';
	el.querySelector( 'input' ).addEventListener( 'input', event => write( event.target ) );
	place(); show();
	document.fonts?.ready?.then( fit );
}

/** The phone's own bar follows the scene while it is on the page. */
export function bar() {
	const meta = $( 'meta[name=theme-color]' );
	if ( scene() ) meta.content = '#101113';
	else if ( meta.content === '#101113' ) meta.content = document.documentElement.dataset.theme === 'dark' ? '#101113' : '#f8f8f8';
}

/* ---------------------------------------------------------- The sample every store is copied from */

const steps = { install: 'Kuruluyor', shop: 'Mağaza ayarları yapılıyor', content: 'Ürünler ekleniyor', finish: 'Son kontrol' };
/** The sample is built step by step, inside itself; the page only asks for the next one. Codela's team alone may. */
export async function prepare( say ) {
	say( steps.install );
	const { door, key, step } = await post( 'trials/sample', {} );
	for ( let next = step, tries = 0; next; ) {
		// The host's own browser check knows us by a cookie; the door leaves the site's sign-in out by itself.
		const sent = await fetch( door + '?step=' + next, { headers: { 'X-Codela-Build': key }, credentials: 'same-origin', signal: AbortSignal.timeout?.( 120000 ) } ).catch( () => null );
		// Not our door that answered: trying again would only keep someone waiting.
		if ( sent && ! sent.headers.get( 'X-Codela-Door' ) ) throw new Error( `Sunucu mağaza klasörünü açmıyor (${ sent.status }). Bu ekranın görüntüsünü bize gönder.` );
		const answer = await sent?.json().catch( () => ( {} ) ) || {};
		if ( typeof answer.next !== 'string' ) {
			// The ready pictures come from outside: a slow minute there does not end the work here.
			if ( ++tries < 5 ) { say( `${ steps[ next ] }, yeniden deneniyor` ); await new Promise( done => setTimeout( done, 2000 * tries ) ); continue; }
			throw new Error( `Hazırlık “${ steps[ next ] }” adımında kaldı. ${ answer.error || '' }`.trim() );
		}
		tries = 0;
		next = answer.next;
		if ( next ) say( steps[ next ] + ( answer.at ? ` · ${ answer.at } / ${ answer.of }` : '' ) );
	}
	return post( 'trials/sample', { done: true } );
}
/** The very first store waits for the sample; the ones after it do not. */
const make = name => post( 'open', { name } ).catch( error => {
	if ( error.code !== 'unready' ) throw error;
	const note = scene().querySelector( '.oa-note' );
	return prepare( text => { note.textContent = text; } ).then( () => { note.textContent = 'Mağazan kopyalanıyor'; return post( 'open', { name } ); } );
} );

/* ---------------------------------------------------------- Opening it */

export async function submit( _, data, form ) {
	const input = form.querySelector( 'input' ), name = data.name.trim();
	if ( ! name ) { input.focus(); return; }
	go( 'work', '<h1 tabindex="-1">Mağazan açılıyor</h1><p class="oa-note" role="status">Birkaç saniye sürer</p>' );
	try {
		// The store is usually quicker than the shop on the screen; the light is given its moment.
		const [ made ] = await Promise.all( [ make( name ), wait( 2300 ) ] );
		forget( 'home' );
		go( 'in' );
		await wait( 1250 );
		location.assign( made.go );
		return new Promise( () => {} );
	} catch ( error ) {
		go( 'name', firstPanel );
		write( input );
		form.querySelector( '.oa-panel h1' ).insertAdjacentHTML( 'afterend', `<p class="oa-note is-wrong" role="alert">${ esc( error.message ) }</p>` );
		place();
	}
}
