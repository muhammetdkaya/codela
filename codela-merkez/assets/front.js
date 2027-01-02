/**
 * The opening of codela.dev: what is wanted, a design, the sign-in. Nothing moves on by itself, and the light of the
 * logo grows only when something is decided. The designs are the ones a store is really opened with (class-designs.php),
 * and "Ön izle" opens that very shop. The sign-in is the theme's own panel, the one every page of the site opens from its
 * header; here it is a part of the page. It ends at the sign of the store (open.js), which takes the chosen design from
 * the address.
 */
const boot = JSON.parse( document.getElementById( 'codela-front-data' ).textContent );
const $ = ( q, r = document ) => r.querySelector( q ), $$ = ( q, r = document ) => [ ...r.querySelectorAll( q ) ];
const esc = text => String( text ).replace( /[&<>"']/g, c => `&#${ c.charCodeAt( 0 ) };` );
const calm = matchMedia( '(prefers-reduced-motion:reduce)' ).matches, wait = ms => new Promise( done => setTimeout( done, calm ? 0 : ms ) );
const tick = () => { try { navigator.vibrate?.( 8 ); } catch { /* A phone that does not. */ } };
const picture = name => `${ boot.pictures }${ name }.webp?v=${ boot.version }`;
const stage = $( '.cf-stage' ), hello = $( '.cf-hello' );

/* ---------------------------------------------------------- The screens */

const page = d => `<article class="cf-page is-${ d.style }"><img src="${ picture( d.picture ) }" alt=""><div class="cf-tell"><small>${ esc( d.sector ) }</small><p>${ esc( d.words ) }</p></div></article>`;
hello.insertAdjacentHTML( 'afterend', `<section class="cf-scene cf-list"><div class="cf-chips cf-in" style="--i:1" role="group" aria-label="Ne satıyorsun?"></div><div class="cf-grid cf-in" style="--i:2"></div></section>
	<div class="cf-tour"><div class="cf-pages"></div><div class="cf-take"><a class="cf-main is-second" target="_blank" rel="noopener">Ön izle</a><button type="button" class="cf-main">Bu tasarımı seç</button></div></div>
	<section class="cf-scene cf-sign" aria-label="Giriş"><div class="cf-kept"></div></section>
	<section class="cf-scene cf-arrive"><div class="cf-words"><h1 class="cf-in"></h1></div></section>` );
// The list lies under the logo, so the light of the next screen is never cut.
stage.insertBefore( $( '.cf-list' ), $( '.cf-mark' ) );

const order = [ 'hello', 'list', 'sign', 'arrive' ], scene = Object.fromEntries( order.map( name => [ name, $( '.cf-' + name ) ] ) );
const mark = $( '.cf-mark' ), letter = $( '.cf-letter' ), halo = $( '.cf-halo' ), beam = $( '.cf-beam' ), bar = $( '.cf-bar' ), heading = $( '.cf-title' );
let W = 0, H = 0, at = 'hello', lit = false, side = '', sector = '', shown = [], current = 0, touring = false, chosen = null;

/** x and y are points of the screen, s the size of the logo, turn where its dot looks (90 is down); then the glow, and the length, width and strength of the light. */
function put( x, y, s, turn, { glow = 1, length = .1, width = .5, on = 0, swing = false, seen = 1 } = {} ) {
	mark.classList.toggle( 'is-swing', swing );
	mark.style.transform = `translate3d(${ x }px,${ y }px,0) rotate(${ turn }deg)`;
	mark.style.opacity = seen;
	letter.style.transform = `scale(${ s })`;
	halo.style.transform = `translate3d(${ 43 * s }px,0,0) scale(${ s * glow })`;
	beam.style.transform = `translate3d(${ 43 * s }px,0,0) scale(${ length * H / 720 },${ width })`;
	beam.style.opacity = on;
}
/** Where the header shows the same logo. */
const home = () => { const r = $( '.sf-brand' )?.getBoundingClientRect(); return r?.width ? [ r.left + r.width / 2, r.top + r.height / 2 ] : [ 38, 34 ]; };
const safe = parseFloat( getComputedStyle( bar ).top ) - 66 || 0;
const places = {
	hello: () => put( W / 2, H * ( H < 620 ? .27 : .3 ), 1.02, lit ? 90 : 0, lit ? { glow: 1.7, length: .62, width: 1.15, on: 1, swing: true } : { glow: 1.2 } ),
	list: () => put( ...home(), .24, 0, { seen: 0 } ),
	sign: () => put( W / 2, 124 + safe, .66, 90, { glow: 1.9, length: .5, width: .9, on: .8 } ),
	arrive: () => put( W / 2, H * .32, 1.02, 90, { glow: 1.9, length: .62, width: 1.15, on: 1 } ),
};
function show( name ) {
	document.activeElement?.blur?.();
	at = name;
	if ( name === 'hello' ) { lit = false; hello.classList.remove( 'is-chosen' ); $$( '.is-lit', hello ).forEach( el => el.classList.remove( 'is-lit' ) ); }
	const n = order.indexOf( name );
	order.forEach( ( one, i ) => { scene[ one ].classList.toggle( 'is-on', i === n ); scene[ one ].classList.toggle( 'is-later', i > n ); } );
	bar.classList.toggle( 'is-off', name === 'hello' || name === 'arrive' );
	titled();
	seat( name === 'sign' );
	places[ name ]();
}
const titled = () => { heading.textContent = at !== 'list' ? '' : touring ? `${ current + 1 } / ${ shown.length }` : 'Bir tasarım seç'; };

/* ---------------------------------------------------------- Forward and back: the phone's own back works too */

let moving = Promise.resolve();
const run = work => { moving = moving.then( work, work ); return moving; };
/** WordPress marks each step with its own number and reads the page again when one comes back without it, so what is there is kept. */
const step = ( name, instead = false, url ) => history[ instead ? 'replaceState' : 'pushState' ]( { ...history.state, at: name }, '', url );
function forward( name, instead = false ) { step( name, instead ); show( name ); }
addEventListener( 'popstate', event => {
	let to = event.state?.at || 'hello';
	if ( to === 'tour' ) to = 'list';
	run( async () => {
		// What a page that was read again no longer knows is asked from the start.
		if ( ! scene[ to ] || to === 'list' && ! side || to === 'arrive' ) to = 'hello';
		if ( touring ) await close();
		if ( to !== at ) show( to );
	} );
} );
$( '.cf-back' ).onclick = () => history.back();

/* ---------------------------------------------------------- What is wanted */

hello.onclick = event => {
	const button = event.target.closest( '[data-side]' );
	if ( ! button || at !== 'hello' || lit ) return;
	tick(); lit = true; side = button.dataset.side; sector = '';
	button.classList.add( 'is-lit' ); hello.classList.add( 'is-chosen' ); places.hello(); list();
	run( async () => { await wait( 560 ); if ( at === 'hello' && lit ) forward( 'list' ); } );
};
if ( ! boot.shops.length ) $( '[data-side=shops]' ).hidden = true;

/* ---------------------------------------------------------- The designs */

const grid = $( '.cf-grid' ), chips = $( '.cf-chips' );
function list() {
	const all = boot[ side ], sectors = [ ...new Set( all.map( d => d.sector ) ) ];
	shown = all.filter( d => ! sector || d.sector === sector );
	scene.list.classList.toggle( 'is-few', sectors.length < 2 || sectors.length === all.length );
	chips.innerHTML = [ '', ...sectors ].map( s => `<button type="button" data-sector="${ esc( s ) }" aria-pressed="${ s === sector }">${ esc( s || 'Hepsi' ) }</button>` ).join( '' );
	grid.innerHTML = shown.map( ( d, i ) => `<button type="button" class="cf-card" data-i="${ i }" aria-label="${ esc( d.sector ) } tasarımı, ${ esc( d.name ) }"><img src="${ picture( d.picture ) }" alt=""><span>${ esc( d.sector ) }</span></button>` ).join( '' );
	grid.scrollTop = 0;
}
chips.onclick = event => {
	const button = event.target.closest( 'button' );
	if ( ! button || button.dataset.sector === sector ) return;
	tick(); sector = button.dataset.sector;
	const x = chips.scrollLeft; list(); chips.scrollLeft = x;
	if ( ! calm ) $$( '.cf-card' ).forEach( ( card, i ) => card.animate( [ { opacity: 0, transform: 'translateY(14px)' }, { opacity: 1, transform: 'none' } ], { duration: 320, delay: i * 40, easing: 'cubic-bezier(.2,.9,.3,1)', fill: 'backwards' } ) );
};
grid.onclick = event => { const card = event.target.closest( '.cf-card' ); if ( card && ! touring ) run( () => enter( +card.dataset.i ) ); };

/* One design, large: the picture of the card grows into its cover and goes back into the card. */
const tour = $( '.cf-tour' ), pages = $( '.cf-pages' ), look = $( '.cf-take a' ), ROUND = 28, box = el => el.getBoundingClientRect();
const reach = i => { const p = pages.children[ i ]; return p.offsetLeft - ( pages.clientWidth - p.offsetWidth ) / 2; };
/** The picture flies between two places, cut in each as it is cut there; nothing is measured again on the way. */
async function fly( from, r1, to, r2, ms ) {
	const width = Math.max( from.width, to.width ), height = Math.max( from.height, to.height ), el = document.createElement( 'div' );
	el.className = 'cf-flying'; el.innerHTML = `<img src="${ picture( shown[ current ].picture ) }" alt="">`; el.style.cssText = `width:${ width }px;height:${ height }px`;
	stage.append( el );
	const img = el.firstChild, a = img.naturalWidth || 2, b = img.naturalHeight || 3, cover = ( w, h ) => Math.max( w / a, h / b );
	const spot = ( r, round ) => ( { transform: `translate3d(${ r.left - ( width - r.width ) / 2 }px,${ r.top - ( height - r.height ) / 2 }px,0)`, clipPath: `inset(${ ( height - r.height ) / 2 }px ${ ( width - r.width ) / 2 }px round ${ round }px)` } );
	const size = r => ( { transform: `scale(${ cover( r.width, r.height ) / cover( width, height ) })` } ), how = { duration: calm ? 1 : ms, easing: 'cubic-bezier(.3,.9,.2,1)', fill: 'both' };
	img.animate( [ size( from ), size( to ) ], how );
	await el.animate( [ spot( from, r1 ), spot( to, r2 ) ], how ).finished;
	return el;
}
function told() {
	[ ...pages.children ].forEach( ( p, i ) => p.classList.toggle( 'is-on', i === current ) );
	look.hidden = ! shown[ current ].look;
	if ( shown[ current ].look ) look.href = shown[ current ].look;
	titled();
}
async function enter( i ) {
	if ( touring || at !== 'list' ) return;
	touring = true; tick(); current = i; ready();
	step( 'tour' );
	pages.innerHTML = shown.map( page ).join( '' ); pages.scrollLeft = reach( i ); told();
	const card = grid.children[ i ], from = box( card );
	card.style.visibility = 'hidden'; scene.list.classList.add( 'is-inside' ); tour.classList.add( 'is-coming' );
	const el = await fly( from, 22, box( pages.children[ current ] ), ROUND, 480 );
	tour.classList.remove( 'is-coming' ); tour.classList.add( 'is-on' ); el.remove(); card.style.visibility = '';
}
/** The cover flies to where it is told. */
async function leave( to, round, ms ) {
	pages.scrollLeft = reach( current );
	const from = box( pages.children[ current ] );
	touring = false; tour.classList.remove( 'is-on' );
	const el = await fly( from, ROUND, to(), round, ms );
	pages.innerHTML = '';
	return el;
}
async function close() {
	const card = grid.children[ current ];
	card.scrollIntoView( { block: 'nearest' } ); card.style.visibility = 'hidden';
	const el = await leave( () => { scene.list.classList.remove( 'is-inside' ); titled(); return box( card ); }, 22, 420 );
	card.style.visibility = ''; el.remove();
}
/** Chosen: who is signed in goes on to the sign at once, everyone else signs in first. The server keeps the choice meanwhile. */
async function take() {
	if ( ! touring ) return;
	tick(); chosen = shown[ current ];
	if ( boot.signed || ! own ) return arrive();
	keep();
	const el = await leave( () => { forward( 'sign', true ); return box( $( 'i', kept ) ); }, 13, 560 );
	kept.classList.add( 'is-here' ); await wait( 120 ); el.remove(); scene.list.classList.remove( 'is-inside' );
}
$( '.cf-take button' ).onclick = () => run( take );
look.onclick = tick;
pages.addEventListener( 'scroll', () => {
	if ( ! touring || ! tour.classList.contains( 'is-on' ) ) return;
	const middle = pages.scrollLeft + pages.clientWidth / 2, i = [ ...pages.children ].findIndex( p => middle < p.offsetLeft + p.offsetWidth + 12 );
	if ( i >= 0 && i !== current ) { current = i; told(); }
}, { passive: true } );
const slide = i => { if ( pages.children[ i ] ) pages.scrollTo( { left: reach( i ), behavior: calm ? 'auto' : 'smooth' } ); };
pages.onclick = event => { const i = [ ...pages.children ].indexOf( event.target.closest( '.cf-page' ) ); if ( i < 0 ) history.back(); else if ( i !== current ) slide( i ); };
addEventListener( 'keydown', event => { if ( ! touring ) return; if ( event.key === 'Escape' ) history.back(); if ( event.key === 'ArrowLeft' ) slide( current - 1 ); if ( event.key === 'ArrowRight' ) slide( current + 1 ); } );

/* ---------------------------------------------------------- The sign-in: the theme's panel, seated in this page */

const panel = $( '#sf-panel' ), account = $( '#sf-account' ), link = $( '.sf-header a[data-panel=account]' ), own = !! ( panel && account && link ), kept = $( '.cf-kept' );
const target = () => boot.next + ( chosen ? `ac/${ chosen.id }/` : '' );
/** Nokta remembers where the person was going, so every way of signing in ends there (Plugin::remember()). */
const keep = () => {
	fetch( target(), { method: 'HEAD', credentials: 'same-origin', redirect: 'manual' } ).catch( () => {} );
	kept.classList.remove( 'is-here', 'is-word' );
	if ( chosen ) kept.innerHTML = `<i><img src="${ picture( chosen.picture ) }" alt=""></i><span><small>Seçtiğin tasarım</small><b>${ esc( chosen.sector ) }</b></span>`;
	else kept.textContent = '';
	seated();
};
/** Where the card begins: under the logo and the choice; higher when it is too tall for that, and at the top while the keyboard is up. */
let typing = false;
function seated() {
	const word = kept.classList.contains( 'is-word' ), from = chosen ? 244 : word ? 232 : 178, card = $( '.woocommerce', account )?.offsetHeight || 0;
	const tall = ! typing && from + safe + card + 28 > H;
	stage.classList.toggle( 'cf-typing', typing ); stage.classList.toggle( 'cf-tall', tall );
	panel.style.setProperty( '--cf-seat', ( typing ? 70 : ! tall ? from : chosen || word ? 124 : 112 ) + 'px' );
}
/** What the panel needs is fetched while a design is being looked at, so it stands there at once. */
let fetched = false;
function ready() {
	if ( fetched || boot.signed ) return;
	fetched = true;
	link?.dispatchEvent( new Event( 'pointerdown', { bubbles: true } ) );
}
function seat( on ) {
	if ( ! own ) return;
	if ( ! on ) {
		if ( ! panel.classList.contains( 'cf-here' ) ) return;
		panel.classList.remove( 'cf-here', 'is-account-panel' ); panel.removeAttribute( 'open' ); account.hidden = true;
		typing = false; stage.classList.remove( 'cf-typing', 'cf-tall' );
		return;
	}
	if ( panel.open ) return; // The menu stands over the page; the panel is seated again when it closes.
	for ( const part of $$( ':scope > section', panel ) ) part.hidden = part !== account;
	panel.classList.remove( 'is-menu-panel', 'is-search-panel', 'is-cart-panel', 'is-filters-panel' ); // What it showed last.
	panel.classList.add( 'is-account-panel', 'cf-here' ); panel.setAttribute( 'open', '' ); panel.setAttribute( 'aria-label', 'Giriş' );
	account.dispatchEvent( new Event( 'codela:account-open' ) );
	seated(); ahead();
}
if ( own ) {
	// The card grows when a name and a password are asked for.
	const grows = new ResizeObserver( seated );
	new MutationObserver( () => { const card = $( '.woocommerce', account ); if ( card ) grows.observe( card ); } ).observe( account, { childList: true } );
	// The header's own button comes to this screen; the menu opens as it does everywhere.
	addEventListener( 'click', event => {
		if ( event.metaKey || event.ctrlKey || event.shiftKey ) return;
		const name = event.target.closest?.( '[data-panel]' )?.dataset.panel;
		if ( name === 'menu' ) return seat( false );
		if ( name !== 'account' ) return;
		event.preventDefault(); event.stopImmediatePropagation();
		if ( at === 'sign' ) return;
		tick(); run( async () => { if ( touring ) { await close(); step( 'list', true ); } chosen = null; keep(); forward( 'sign' ); } );
	}, true );
	panel.addEventListener( 'close', () => { if ( at === 'sign' ) seat( true ); } );
	// WooCommerce brings people back to the page a form was on; from here the way goes on through the account page.
	account.addEventListener( 'submit', event => {
		const form = event.target;
		if ( ! form.matches( 'form.woocommerce-form' ) ) return;
		form.action = link.href;
		if ( ! form.elements.redirect ) form.insertAdjacentHTML( 'beforeend', `<input type="hidden" name="redirect" value="${ esc( link.href ) }">` );
	}, true );
}
/** Signed in: the light opens and the sign of the store comes. */
function arrive() {
	$( 'h1', scene.arrive ).textContent = ! chosen ? 'Hoş geldin' : chosen.id in names ? 'Şimdi mağazana ad verelim' : 'Şimdi işletmenin adını yazalım';
	tour.classList.remove( 'is-on' ); touring = false;
	show( 'arrive' );
	location.assign( target() );
}
const names = Object.fromEntries( boot.shops.map( d => [ d.id, 1 ] ) );
/** The next page's own files are fetched while the sign-in is written, so it stands there at once. */
let sent = false;
function ahead() {
	if ( sent ) return;
	sent = true;
	for ( const url of boot.ahead ) fetch( url, { credentials: 'same-origin', priority: 'low' } ).catch( () => {} );
}

/* ---------------------------------------------------------- The size of the screen, and the keyboard */

const eye = window.visualViewport;
function keyboard() {
	if ( at !== 'sign' || ! own || eye.scale > 1.05 ) return;
	const k = innerHeight - eye.height, up = k > 120;
	panel.style.setProperty( '--cf-key', up ? k + 'px' : '' );
	panel.style.setProperty( '--cf-eye', up ? eye.offsetTop + 'px' : '' );
	if ( up !== typing ) { typing = up; seated(); }
}
eye?.addEventListener( 'resize', keyboard );
eye?.addEventListener( 'scroll', keyboard );
function size() {
	if ( innerWidth === W && document.activeElement?.tagName === 'INPUT' ) return;
	W = innerWidth; H = stage.clientHeight; places[ at ]();
	if ( at === 'sign' && own ) seated();
	if ( touring && tour.classList.contains( 'is-on' ) ) pages.scrollLeft = reach( current );
}
addEventListener( 'resize', size );
document.addEventListener( 'touchstart', () => {}, { passive: true } ); // :active on iPhone.
// Coming back with the browser's own button would show the last screen again.
addEventListener( 'pageshow', event => { if ( event.persisted ) location.reload(); } );

W = innerWidth; H = stage.clientHeight;
const asked = new URLSearchParams( location.search ), named = [ ...boot.shops, ...boot.firms ].find( d => d.id === asked.get( 'tasarim' ) );
step( 'hello', true, asked.has( 'giris' ) || asked.has( 'tasarim' ) ? location.pathname : undefined );
requestAnimationFrame( () => {
	// Chosen in the preview, which is a page of its own.
	if ( named ) { chosen = named; if ( boot.signed || ! own ) return arrive(); keep(); forward( 'sign' ); kept.classList.add( 'is-here' ); return; }
	// Who signed out comes to the sign-in; the first screen is one step back.
	if ( asked.has( 'giris' ) && ! boot.signed && own ) { keep(); kept.textContent = 'Çıkış yapıldı'; kept.classList.add( 'is-word', 'is-here' ); return forward( 'sign' ); }
	show( 'hello' );
} );
// The pictures of the designs are there before the list is asked for.
( window.requestIdleCallback || setTimeout )( () => [ ...boot.shops, ...boot.firms ].forEach( d => { new Image().src = picture( d.picture ); } ) );
