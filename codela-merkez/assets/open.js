/**
 * Mağazanı aç: the scene in which a member's store is opened. The name is written on a sign,
 * the shop comes down below it, what is sold is put in its window, and while the store is really
 * being made its door opens and the walk in ends in the store's own panel. The scene stays on the
 * page; only its step changes: name, kind, how, work, in. Who offers a service has nothing to try:
 * the same sign takes the name of the business and an offer is asked for. Who comes from the opening
 * (front.js) has chosen a design there, so nothing is asked twice: the name is written and the lights go on.
 * The first time, a code sent to the member's address is asked under the sign before anything is made.
 */
import { boot, post, forget, remember } from 'codela-panel/api';
import { esc, icon, tap, toast } from 'codela-panel/ui';

const $ = q => document.querySelector( q ), scene = () => $( '.open' );
const calm = () => matchMedia( '(prefers-reduced-motion:reduce)' ).matches;
const wait = ms => new Promise( done => setTimeout( done, calm() ? 0 : ms ) );

/** The address as the server will make it; a name that is taken gets a number there. */
const slug = name => name.toLocaleLowerCase( 'tr' ).replace( /['’]/g, '' ).replace( /[çğıöşüâîû]/g, c => ( { ç: 'c', ğ: 'g', ı: 'i', ö: 'o', ş: 's', ü: 'u', â: 'a', î: 'i', û: 'u' }[ c ] ) ).normalize( 'NFD' ).replace( /[^a-z0-9]+/g, '-' ).slice( 0, 30 ).replace( /^-+|-+$/g, '' );
/** What is asked first: whether the member sells goods or offers a service. The words on the screen follow it. */
const sides = {
	shop: { name: 'Ürün satıyorum', head: [ 'Mağazanı aç', '14 gün ücretsiz' ], sign: 'Mağazanın adı', tap: 'Dokun, mağazanın adını yaz', samples: [ 'Luna', 'Mavi Atölye', 'Ada Butik', 'Çınar Ev' ] },
	service: { name: 'Hizmet veriyorum', head: [ 'Siten için', 'teklif iste' ], sign: 'İşletmenin adı', tap: 'Dokun, işletmenin adını yaz', samples: [ 'Ada Mimarlık', 'Mavi Klinik', 'Çınar Hukuk', 'Luna Stüdyo' ] },
};
/** While members cannot open a store themselves, the same sign sends their wish to the team. */
if ( boot.wish ) sides.shop.head = [ 'Mağazanı kuralım', 'adını yaz' ];
const side = () => scene()?.dataset.side || ( pick?.firm ? 'service' : 'shop' ), serves = () => side() === 'service', wishes = () => serves() || boot.wish;
const address = name => wishes() || ! name.trim() ? ( name.trim() ? ( serves() ? 'Teklifi bu adla hazırlarız' : 'İsteğini bu adla alırız' ) : sides[ side() ].tap ) : `Adresin: <b>${ esc( boot.trials ) }${ slug( name ).length > 1 ? slug( name ) : 'magaza' }</b>`;

/** What the window can be filled with; each is a sample store of its own on the server (class-trials.php). */
const kinds = {
	giyim: [ 'Giyim', 'Giyim ve aksesuar', 'M12 9V7.6a2.1 2.1 0 1 0-2.1-2.1M12 9l8.4 6.3c1 .8.5 2.2-.7 2.2H4.3c-1.2 0-1.7-1.4-.7-2.2z' ],
	ev: [ 'Ev', 'Ev ve yaşam', 'M8.5 4h7l3.5 9H5zM12 13v7M8.5 20h7' ],
	kozmetik: [ 'Kozmetik', 'Kozmetik ve bakım', 'M8 10h8a1.5 1.5 0 0 1 1.5 1.5V19a1.5 1.5 0 0 1-1.5 1.5H8A1.5 1.5 0 0 1 6.5 19v-7.5A1.5 1.5 0 0 1 8 10zM10 10V7h4v3M12 7V3.5h4' ],
	genel: [ 'Diğer', 'Diğer', 'M12 3.5l7.5 4v9l-7.5 4-7.5-4v-9zM4.5 7.5l7.5 4 7.5-4M12 11.5v9' ],
};
const choices = () => Object.keys( kinds ).filter( kind => boot.kinds.includes( kind ) );
/** The design chosen in the opening: its id, and the kind of shop or the example it stands for. */
let pick = null;
const asks = () => ! pick && choices().length > 1;

/** Said beside the button that opens the store. */
export const terms = cls => { const { member, notice } = boot.terms, link = ( one, text ) => `<a href="${ esc( one.url ) }" target="_blank" rel="noopener">${ text }</a>`; return member ? `<p class="${ cls }">Devam edersen ${ link( member, 'üyelik sözleşmesini' ) } kabul etmiş olursun.${ notice ? ' ' + link( notice, 'Aydınlatma metni' ) : '' }</p>` : ''; };
const firstPanel = () => `<h1 tabindex="-1">${ sides[ side() ].head.join( ', ' ) }</h1>${ pick ? '' : `<div class="oa-sides" role="group" aria-label="Ne yapıyorsun?">${ Object.entries( sides ).map( ( [ key, one ] ) => `<button type="button" data-side="${ key }" aria-pressed="${ key === side() }">${ one.name }</button>` ).join( '' ) }</div>` }<button class="primary" type="submit" aria-disabled="true">${ serves() ? 'Teklif iste' : boot.wish ? 'İstek gönder' : asks() ? 'İleri' : 'Mağazamı aç' }</button>${ asks() && ! wishes() ? '' : terms( 'oa-terms' ) }${ pick || boot.wish ? '' : tap( { to: 'magaza/bagla', cls: 'oa-alt' }, 'WordPress sitem var' ) }`;
const kindPanel = () => `<h1 tabindex="-1">Vitrinine ne koyalım?</h1><div class="oa-kinds" role="group" aria-label="Ne satıyorsun?">${ choices().map( kind => `<button type="button" class="oa-kind" data-kind="${ kind }" aria-pressed="false" aria-label="${ kinds[ kind ][ 1 ] }"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="${ kinds[ kind ][ 2 ] }"/></svg>${ kinds[ kind ][ 0 ] }</button>` ).join( '' ) }</div><button class="primary" type="submit" aria-disabled="true">Mağazamı aç</button>${ terms( 'oa-terms' ) }`;
/** Asked while the store is being made: where the panel opens. The door knows these words (trial/rules.php). */
const ways = [ [ 'yeni', 'camera', 'İlk ürünümü ekleyeyim' ], [ 'getir', 'box', 'Ürünlerimi getireyim', 'Shopier ya da Excel’den' ], [ 'fikir', 'spark', 'Ne satacağımı bulalım', 'Elinden geleni söyle, fikir getirelim' ], [ '', 'eye', 'Önce bir bakayım' ] ];
const howPanel = () => `<h1 tabindex="-1">Nasıl başlamak istersin?</h1><div class="oa-ways">${ ways.map( ( [ way, name, text, sub ] ) => `<button type="button" data-way="${ way }">${ icon( name, 22 ) }<span>${ text }${ sub ? `<small>${ sub }</small>` : '' }</span></button>` ).join( '' ) }</div><p class="oa-note" role="status">Mağazan hazırlanıyor</p>`;
const heading = key => `${ sides[ key ].head[ 0 ] }${ key === 'shop' ? ',' : '' }<b>${ sides[ key ].head[ 1 ] }</b>`;
const start = () => pick?.firm ? 'service' : 'shop';
export const view = ( design = '' ) => { pick = boot.designs[ design ] ? { id: design, ...boot.designs[ design ] } : null; return `<form class="open" data-scene="name" data-side="${ start() }"${ pick ? ' data-picked' : '' }${ pick?.kind ? ` data-kind="${ pick.kind }"` : '' }>
	<svg class="oa-mark" viewBox="170 170 680 680" aria-hidden="true"><path d="M705 359 A246 246 0 1 0 705 665" fill="none" stroke="#dcdce2" stroke-width="102" stroke-linecap="round"/><circle cx="756" cy="512" r="58" fill="#f59e0b"/></svg>
	<div class="oa-scene"><div class="oa-floor"></div><div class="oa-spill"></div>
		<div class="oa-door"><i class="oa-way"></i><i class="oa-leaf"></i></div>
		<div class="oa-body"><i class="oa-dark"></i><i class="oa-lit"></i>${ [ 'ev', 'kozmetik', 'genel' ].map( kind => `<i class="oa-win is-${ kind }"></i>` ).join( '' ) }</div>
		<div class="oa-board"><i class="oa-dark"></i><i class="oa-lit"></i></div>
		<div class="oa-sign"><input name="name" aria-label="${ sides[ start() ].sign }" maxlength="28" autocomplete="off" autocapitalize="words" spellcheck="false" enterkeyhint="go" placeholder="${ sides[ start() ].sign }"><span class="oa-sample" aria-hidden="true"></span></div></div>
	<div class="oa-col"><p class="oa-title" aria-hidden="true">${ heading( start() ) }</p><p class="oa-addr" role="status">${ address( '' ) }</p><div class="oa-panel">${ firstPanel() }</div></div></form>`; };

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
		const u = Math.min( w - 40, 400 ) / 3.04, head = full <= 620 ? 76 : 88, from = top + 16, to = h - low - panel.offsetHeight - 20, need = typing ? .8 * u + 40 : head + 34 + .8 * u + 40;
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
	// The window stays dark until it is known what goes in it.
	el.toggleAttribute( 'data-lit', step === 'how' || step === 'work' || step === 'in' || step === 'kind' && !! el.dataset.kind );
	const input = el.querySelector( 'input' ), box = el.querySelector( '.oa-panel' );
	input.readOnly = step !== 'name';
	if ( step !== 'name' ) input.blur();
	el.querySelector( '.oa-sign' ).toggleAttribute( 'data-back', step === 'kind' );
	if ( panel ) { box.classList.remove( 'is-new' ); box.innerHTML = panel; void box.offsetWidth; box.classList.add( 'is-new' ); }
	el.querySelector( '.oa-scene' ).classList.add( 'is-moving' );
	fit(); place();
}

/* ---------------------------------------------------------- The address is theirs */

export const codeInput = more => `<input name="code" aria-label="E-postana gelen kod" required inputmode="numeric" autocomplete="one-time-code" maxlength="7" enterkeyhint="go" ${ more }>`;
export const wrongMail = () => `Adres yanlışsa <a href="${ esc( boot.account ) }">Hesabım sayfasından</a> değiştir.`;
let free = 0, clock = 0;
/** The button that sends another code counts down until it may. */
function count() {
	const button = $( '[data-again]' ), left = Math.max( 0, Math.ceil( ( free - Date.now() ) / 1000 ) );
	if ( ! left ) clearInterval( clock );
	if ( button ) { button.textContent = left ? `Kodu yeniden gönder · ${ left }` : 'Kodu yeniden gönder'; button.setAttribute( 'aria-disabled', String( left > 0 ) ); }
}
/** A code goes to the address; the one that went a moment ago still holds. `asked`: by a tap on that button. */
export const resend = ( asked = false ) => asked && Date.now() < free ? Promise.resolve( 'none' ) : post( 'mail', {} ).then( answer => {
	if ( answer.known ) { boot.known = true; return 'stay'; }
	free = Date.now() + answer.again * 1000;
	clearInterval( clock ); clock = setInterval( count, 1000 ); count();
	if ( asked ) toast( 'Yeni kod gönderildi' );
	return 'none';
} );
export const prove = code => post( 'mail/confirm', { code: String( code ).replace( /\D/g, '' ).padStart( 6, '0' ).slice( 0, 6 ) } ).then( () => { boot.known = true; } );
const codePanel = () => `<h1 tabindex="-1">E-postana gelen kodu yaz</h1>${ codeInput( 'class="oa-code" placeholder="6 rakamlı kod"' ) }<button class="primary" type="submit" aria-disabled="true">Devam et</button><button type="button" class="oa-alt" data-again>Kodu yeniden gönder</button><p class="oa-terms">${ wrongMail() }</p>`;
/** The sign stays lit with its name while the code is asked below it; a tap on the sign goes back to writing. */
function asking( on ) {
	const el = scene(), input = el.querySelector( '.oa-sign input' );
	el.toggleAttribute( 'data-asking', on );
	go( 'name', on ? codePanel() : firstPanel() );
	input.readOnly = on;
	el.querySelector( '.oa-sign' ).toggleAttribute( 'data-back', on );
	el.querySelector( '.oa-title' ).innerHTML = on ? 'E-postana bak,<b>kodu yaz</b>' : heading( side() );
	if ( on ) { input.blur(); count(); el.querySelector( '.oa-addr' ).innerHTML = `<b>${ esc( boot.email ) }</b>`; }
	else write( input );
	place();
}
const wrong = text => { const box = scene().querySelector( '.oa-panel' ); box.querySelector( '.is-wrong' )?.remove(); if ( text ) box.querySelector( 'h1' ).insertAdjacentHTML( 'afterend', `<p class="oa-note is-wrong" role="alert">${ esc( text ) }</p>` ); place(); };

/* ---------------------------------------------------------- The sign */

function write( input ) {
	const el = scene(), named = !! input.value.trim();
	el.toggleAttribute( 'data-named', named );
	el.querySelector( '.oa-addr' ).innerHTML = address( input.value );
	el.querySelector( '.primary' ).setAttribute( 'aria-disabled', String( ! named ) );
	fit();
}
/** Until the owner writes, the sign shows how it will look: a few names are written and wiped. */
let timer = 0;
function show() {
	clearTimeout( timer );
	const { samples } = sides[ side() ];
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
/** The other side is chosen: same sign, other words. What was written on it stays. */
function turn( key ) {
	const el = scene(), input = el.querySelector( 'input' ), box = el.querySelector( '.oa-panel' );
	if ( key === side() ) return;
	el.dataset.side = key;
	input.placeholder = sides[ key ].sign;
	input.setAttribute( 'aria-label', sides[ key ].sign );
	el.querySelector( '.oa-title' ).innerHTML = heading( key );
	box.classList.remove( 'is-new' );
	box.innerHTML = firstPanel();
	box.querySelector( `[data-side=${ key }]` ).focus( { preventScroll: true } );
	write( input ); place(); show();
}
/** What is chosen is seen at once: its light goes on in the window. */
function fill( kind ) {
	const el = scene();
	el.dataset.kind = kind;
	el.toggleAttribute( 'data-lit', true );
	for ( const button of el.querySelectorAll( '.oa-kind' ) ) button.setAttribute( 'aria-pressed', String( button.dataset.kind === kind ) );
	el.querySelector( '.primary' )?.setAttribute( 'aria-disabled', 'false' );
}
const ask = () => { go( 'kind', kindPanel() ); if ( scene().dataset.kind ) fill( scene().dataset.kind ); };

export function ready() {
	const el = scene();
	if ( ! el || el.dataset.ready ) return;
	el.dataset.ready = '1';
	el.addEventListener( 'click', event => {
		const kind = event.target.closest( '.oa-kind' )?.dataset.kind, way = event.target.closest( '[data-way]' ), key = event.target.closest( '[data-side]' );
		if ( event.target.closest( '[data-again]' ) ) return resend( true ).then( () => wrong( '' ), error => wrong( error.message ) );
		if ( el.hasAttribute( 'data-asking' ) ) { if ( event.target.closest( '.oa-sign' ) ) { asking( false ); el.querySelector( 'input' ).focus(); } return; }
		if ( key?.matches( 'button' ) ) return turn( key.dataset.side );
		if ( way ) return chosen?.( way.dataset.way );
		if ( kind ) fill( kind );
		// The name is still on the sign: a tap there goes back to writing it.
		else if ( el.dataset.scene === 'kind' && event.target.closest( '.oa-sign' ) ) { go( 'name', firstPanel() ); const input = el.querySelector( 'input' ); write( input ); input.focus(); }
	} );
	el.addEventListener( 'input', event => {
		if ( event.target.name !== 'code' ) return write( event.target );
		el.querySelector( '.primary' ).setAttribute( 'aria-disabled', String( event.target.value.replace( /\D/g, '' ).length !== 6 ) );
		if ( el.querySelector( '.is-wrong' ) ) wrong( '' );
	} );
	place(); show();
	document.fonts?.ready?.then( fit );
}

/** The phone's own bar follows the scene while it is on the page. */
export function bar() {
	const meta = $( 'meta[name=theme-color]' );
	if ( scene() ) { meta.content = '#09090c'; return; }
	$( 'style[data-ground]' )?.remove(); // The dark ground the opening left behind.
	if ( meta.content === '#09090c' ) meta.content = document.documentElement.dataset.theme === 'dark' ? '#101113' : '#f8f8f8';
}

/* ---------------------------------------------------------- The sample every store is copied from */

const steps = { install: 'Kuruluyor', shop: 'Mağaza ayarları yapılıyor', content: 'Ürünler ekleniyor', finish: 'Son kontrol' };
/** The sample is built step by step, inside itself; the page only asks for the next one. Codela's team alone may. */
export async function prepare( kind, say ) {
	say( steps.install );
	const { door, key, step } = await post( 'trials/sample', { kind } );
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
	return post( 'trials/sample', { kind, done: true } );
}
/** The very first store of a kind waits for its sample; the ones after it do not. */
const make = ( name, kind, design = pick?.id || '' ) => post( 'open', { name, kind, design } ).catch( error => {
	if ( error.code !== 'unready' ) throw error;
	const note = text => { const el = scene()?.querySelector( '.oa-note' ); if ( el ) el.textContent = text; };
	return prepare( kind, note ).then( () => { note( 'Mağazan kopyalanıyor' ); return post( 'open', { name, kind, design } ); } );
} );

/* ---------------------------------------------------------- Opening it */

/** What the member taps on the question; set while it is on the screen. */
let chosen = null;
export async function submit( _, data, form ) {
	const input = form.querySelector( 'input' ), name = data.name.trim();
	if ( ! name ) { input.focus(); return; }
	if ( ! boot.known ) {
		try {
			if ( ! scene().hasAttribute( 'data-asking' ) ) { await resend(); if ( ! boot.known ) return void asking( true ); }
			else if ( String( data.code ).replace( /\D/g, '' ).length !== 6 ) return void form.querySelector( '.oa-code' ).focus();
			else { await prove( data.code ); asking( false ); }
		} catch ( error ) { return void wrong( error.message ); }
	}
	if ( wishes() ) return post( 'ask', { name, design: pick?.id || '' } ).then( made => { forget( 'home' ); remember( 'shops/' + made.id, made ); toast( 'İsteğin bize ulaştı' ); return 'replace:magaza/' + made.id; } );
	if ( asks() ) {
		if ( scene().dataset.scene === 'name' ) return void ask();
		if ( ! scene().dataset.kind ) return;
	} else fill( pick?.kind || choices()[ 0 ] );
	const kind = scene().dataset.kind;
	go( 'how', howPanel() );
	try {
		// It is made while the question is read: whoever answers late does not wait at all.
		const making = make( name, kind );
		let since = 0;
		making.then( () => { since = Date.now(); forget( 'home' ); const note = scene()?.querySelector( '.oa-ways + .oa-note' ); if ( note ) note.textContent = 'Mağazan hazır'; }, () => {} );
		const way = await Promise.race( [ new Promise( done => { chosen = done; } ), making.then( () => new Promise( () => {} ) ) ] );
		chosen = null;
		go( 'work', '<h1 tabindex="-1">Mağazan açılıyor</h1><p class="oa-note" role="status">Birkaç saniye sürer</p>' );
		let [ made ] = await Promise.all( [ making, wait( 900 ) ] );
		// The pass into the store is good for a minute; whoever thought longer gets a new one.
		if ( Date.now() - since > 3e4 ) made = await post( `shops/${ made.id }/enter`, {} );
		go( 'in' );
		await wait( 1250 );
		location.assign( made.go + ( way ? '&ac=' + way : '' ) );
		return new Promise( () => {} );
	} catch ( error ) {
		chosen = null;
		go( 'name', firstPanel() );
		write( input );
		form.querySelector( '.oa-panel h1' ).insertAdjacentHTML( 'afterend', `<p class="oa-note is-wrong" role="alert">${ esc( error.message ) }</p>` );
		place();
	}
}
