/**
 * The opening of codela.dev: what is wanted, a design, the sign-in. Nothing moves on by itself, and the light of the
 * logo grows only when something is decided. The designs are the ones a store is really opened with (class-designs.php);
 * the sign-in is WooCommerce's own, sent from here so that nobody leaves the scene. It ends at the sign of the store
 * (open.js), which takes the chosen design from the address.
 */
const boot = JSON.parse( document.getElementById( 'codela-front-data' ).textContent );
const $ = ( q, r = document ) => r.querySelector( q ), $$ = ( q, r = document ) => [ ...r.querySelectorAll( q ) ];
const esc = text => String( text ).replace( /[&<>"']/g, c => `&#${ c.charCodeAt( 0 ) };` );
const calm = matchMedia( '(prefers-reduced-motion:reduce)' ).matches, wait = ms => new Promise( done => setTimeout( done, calm ? 0 : ms ) );
const tick = () => { try { navigator.vibrate?.( 8 ); } catch { /* A phone that does not. */ } };
const picture = name => `${ boot.pictures }${ name }.webp?v=${ boot.version }`;
const stage = $( '#stage' ), hello = $( '.hello' );

/* ---------------------------------------------------------- What a design looks like */

const face = d => `<div class="face is-${ d.style }"><img src="${ picture( d.picture ) }" alt=""><p>${ esc( d.words ) }</p></div>`;
const shopPage = ( { categories, products } ) => `<h2>Kategorileri keşfet</h2><ul class="cats">${ categories.map( ( [ name, img ] ) => `<li><img loading="lazy" src="${ picture( img ) }" alt=""><span><b>${ esc( name ) }</b><small>Keşfet</small></span></li>` ).join( '' ) }</ul>
	<h2>Yeni ürünler</h2><div class="goods">${ products.map( ( [ name, price, img ] ) => `<div><img loading="lazy" src="${ picture( img ) }" alt=""><p>${ esc( name ) }<b>${ esc( price ) }</b></p></div>` ).join( '' ) }</div>`;
const firmPage = d => `<h2>Ne yapıyoruz</h2><ul class="does">${ d.work.map( one => `<li>${ esc( one ) }</li>` ).join( '' ) }</ul><img class="wide" loading="lazy" src="${ picture( d.picture + '-genis' ) }" alt=""><div class="talk"><h2>Bize yazın</h2><i>Teklif iste</i></div>`;
const page = d => `<article class="page is-${ d.style }${ d.ground ? ' on-' + d.ground : '' }">${ face( d ) }${ d.kind ? shopPage( boot.samples[ d.kind ] ) : firmPage( d ) }</article>`;

/* ---------------------------------------------------------- The screens */

const field = ( name, label, more ) => `<input class="field" name="${ name }" placeholder="${ label }" aria-label="${ label }" ${ more }>`;
$( '.col' ).insertAdjacentHTML( 'beforeend', `<section class="scene join"><div class="kept"></div><div class="words"><h1 class="in" style="--i:3"></h1><p class="in" style="--i:4"></p></div><div class="foot"><div class="in" style="--i:5"><button type="button" class="main" data-go="mail">E-posta ile başla</button>${ boot.google ? '<button type="button" class="main second" data-go="google">Google ile devam et</button>' : '' }</div><div class="in" style="--i:6"><button type="button" class="also" data-go="mail">Hesabın var mı? <b>Giriş yap</b></button></div></div></section>
	<section class="scene mail"><div class="words"><h1 class="in">E-postanı yaz</h1><p class="in" style="--i:1">Hesabın yoksa şimdi açarız</p></div><form class="foot" novalidate><p class="wrong" role="alert"></p><div class="in" style="--i:2">${ field( 'email', 'E-posta adresin', 'type="email" inputmode="email" autocomplete="username email" autocapitalize="off" spellcheck="false" maxlength="254" enterkeyhint="next"' ) }</div><div class="in" style="--i:3"><button class="main"><span>Devam et</span></button></div>${ boot.google ? '<div class="in" style="--i:4"><button type="button" class="also" data-go="google">Google ile devam et</button></div>' : '' }</form></section>
	<section class="scene pass"><div class="words"><h1 class="in"></h1><p class="in" style="--i:1"></p></div><form class="foot" novalidate></form></section>
	<section class="scene arrive"><div class="words"><h1 class="in"></h1></div></section>` );
stage.insertAdjacentHTML( 'beforeend', `<section class="scene list"><div class="head"><h1 class="in"></h1><div class="chips in" style="--i:1" role="group" aria-label="Ne satıyorsun?"></div></div><div class="grid in" style="--i:2"></div></section>
	<div class="tour"><div class="pages"></div><div class="take"><button type="button" class="main">${ boot.contact ? 'Bu tasarımı konuşalım' : 'Bununla başla' }</button></div><p class="said" role="status"></p></div>` );
// The list lies under the column, so the logo and the buttons of the other screens stay in front of it.
stage.insertBefore( $( '.scene.list' ), $( '.col' ) );

const order = [ 'hello', 'list', 'join', 'mail', 'pass', 'arrive' ], scene = Object.fromEntries( order.map( name => [ name, $( '.scene.' + name ) ] ) );
const mark = $( '#mark' ), letter = $( '.letter' ), halo = $( '.halo' ), beam = $( '.beam' ), back = $( '#back' ), me = $( '#me' ), tools = $( '#tools' ), menu = $( '#menu' );
let W = 0, H = 0, at = 'hello', lit = false, side = '', sector = '', shown = [], current = 0, touring = false, chosen = null, full = false, keys = false;

/** x and y are shares of the screen, s the size of the logo, turn where its dot looks (90 is down); then the glow, and the length, width and strength of the light. */
function put( x, y, s, turn, glow = 1, length = .1, width = .5, on = 0, swing = false ) {
	mark.classList.toggle( 'swing', swing );
	mark.style.transform = `translate3d(${ innerWidth / 2 + ( x - .5 ) * W }px,${ y * H }px,0) rotate(${ turn }deg)`;
	letter.style.transform = `scale(${ s })`;
	halo.style.transform = `translate3d(${ 43 * s }px,0,0) scale(${ s * glow })`;
	beam.style.transform = `translate3d(${ 43 * s }px,0,0) scale(${ length * H / 720 },${ width })`;
	beam.style.opacity = on;
}
const places = {
	hello: () => lit ? put( .5, H < 620 ? .25 : .29, 1.02, 90, 1.7, .62, 1.15, 1, true ) : put( .5, H < 620 ? .25 : .29, 1.02, 0, 1.2 ),
	list: () => put( .5, 34 / H, .32, 90, touring ? 2.2 : 1.2 ),
	join: () => put( .5, .14, .5, 90, 1.9, .62, .9, 1 ),
	mail: () => keys ? put( .5, 62 / H, .4, 90, full ? 2.4 : 1.2 ) : put( .5, .29, .88, 90, full ? 2.1 : 1.2 ),
	pass: () => keys ? put( .5, 50 / H, .36, 90, full ? 2.4 : 1.2 ) : put( .5, .25, .8, 90, full ? 2.1 : 1.2 ),
	arrive: () => put( .5, .3, 1.02, 90, 1.9, .62, 1.15, 1 ),
};
function show( name ) {
	document.activeElement?.blur?.();
	at = name;
	if ( name === 'hello' ) { lit = false; hello.classList.remove( 'chosen' ); $$( '.lit' ).forEach( el => el.classList.remove( 'lit' ) ); }
	if ( name === 'mail' ) { const line = scene.mail.querySelector( '.field' ); line.value ||= last(); scene.mail.querySelector( '.main' ).classList.toggle( 'ready', right.email( line.form ) ); full = right.email( scene.mail.querySelector( 'form' ) ); say( scene.mail, '' ); fresh(); }
	if ( name === 'join' ) ahead();
	const n = order.indexOf( name );
	order.forEach( ( one, i ) => { scene[ one ].classList.toggle( 'on', i === n ); scene[ one ].classList.toggle( 'later', i > n ); } );
	back.classList.toggle( 'off', name === 'hello' || name === 'arrive' );
	tools.classList.toggle( 'off', name !== 'hello' && name !== 'list' );
	places[ name ]();
}

/* ---------------------------------------------------------- Forward and back: the phone's own back works too */

let moving = Promise.resolve();
const run = work => { moving = moving.then( work, work ); return moving; };
function forward( name, instead = false ) { history[ instead ? 'replaceState' : 'pushState' ]( { at: name }, '' ); show( name ); }
history.replaceState( { at: 'hello' }, '' );
addEventListener( 'popstate', event => run( async () => {
	if ( menu.open ) return menu.close();
	let to = event.state?.at || 'hello';
	if ( to === 'tour' ) to = 'list';
	// What a page that was read again no longer knows is asked from the start.
	if ( ! scene[ to ] || to === 'list' && ! side || to === 'pass' || to === 'arrive' ) to = to === 'pass' ? 'mail' : 'hello';
	if ( touring ) await close();
	if ( to !== at ) show( to );
} ) );
back.onclick = () => history.back();
// The menu is a step of its own, so the phone's back closes it.
$( '#more' ).onclick = () => { tick(); history.pushState( { at }, '' ); menu.showModal(); };
menu.onclick = event => { if ( event.target === menu || event.target.closest( '#shut' ) ) history.back(); };
menu.oncancel = event => { event.preventDefault(); history.back(); };

/* ---------------------------------------------------------- What is wanted */

hello.onclick = event => {
	const button = event.target.closest( '[data-side]' );
	if ( ! button || at !== 'hello' || lit ) return;
	tick(); lit = true; side = button.dataset.side; sector = '';
	button.classList.add( 'lit' ); hello.classList.add( 'chosen' ); places.hello(); list();
	run( async () => { await wait( 560 ); if ( at === 'hello' && lit ) forward( 'list' ); } );
};
if ( ! boot.shops.length ) $( '[data-side=shops]' ).hidden = true;

/* ---------------------------------------------------------- The designs */

const grid = $( '.grid' ), chips = $( '.chips' );
function list() {
	const all = boot[ side ], sectors = [ ...new Set( all.map( d => d.sector ) ) ];
	shown = all.filter( d => ! sector || d.sector === sector );
	$( '.head h1' ).textContent = side === 'shops' ? 'Bir tasarım seç' : 'Bir örnek seç';
	scene.list.classList.toggle( 'few', sectors.length < 2 || sectors.length === all.length );
	chips.innerHTML = [ '', ...sectors ].map( s => `<button type="button" data-sector="${ esc( s ) }" aria-pressed="${ s === sector }">${ esc( s || 'Hepsi' ) }</button>` ).join( '' );
	grid.innerHTML = shown.map( ( d, i ) => `<button type="button" class="card" data-i="${ i }" aria-label="${ esc( d.name ) }, ${ esc( d.sector ) }: içine bak">${ face( d ) }<span>${ esc( d.name ) }<small>${ esc( d.sector ) }</small></span></button>` ).join( '' );
	grid.scrollTop = 0;
}
chips.onclick = event => {
	const button = event.target.closest( 'button' );
	if ( ! button || button.dataset.sector === sector ) return;
	tick(); sector = button.dataset.sector;
	const x = chips.scrollLeft; list(); chips.scrollLeft = x;
	if ( ! calm ) $$( '.card' ).forEach( ( card, i ) => card.animate( [ { opacity: 0, transform: 'translateY(14px)' }, { opacity: 1, transform: 'none' } ], { duration: 320, delay: i * 40, easing: 'cubic-bezier(.2,.9,.3,1)', fill: 'backwards' } ) );
};
grid.onclick = event => { const card = event.target.closest( '.card' ); if ( card && ! touring ) run( () => enter( +card.dataset.i ) ); };

/* Inside a design: the card grows into its page and goes back into the card. The edge of the next one is seen beside it. */
const tour = $( '.tour' ), pages = $( '.pages' ), ROUND = 28, box = el => el.getBoundingClientRect();
const reach = i => { const p = pages.children[ i ]; return p.offsetLeft - ( pages.clientWidth - p.offsetWidth ) / 2; };
/** A copy of the page flies between two places: the card, the open page, or the small card of the sign-in. */
async function fly( from, r1, to, r2, ms ) {
	const wide = from.width > to.width ? from : to, el = document.createElement( 'div' );
	el.className = 'flying'; el.innerHTML = page( shown[ current ] ); el.style.cssText = `width:${ wide.width }px;height:${ wide.height }px`;
	stage.append( el );
	const spot = ( r, round ) => { const s = r.width / wide.width; return { transform: `translate3d(${ r.left }px,${ r.top }px,0) scale(${ s })`, clipPath: `inset(0 0 ${ Math.max( 0, wide.height - r.height / s ) }px 0 round ${ round / s }px)` }; };
	await el.animate( [ spot( from, r1 ), spot( to, r2 ) ], { duration: calm ? 1 : ms, easing: 'cubic-bezier(.3,.9,.2,1)', fill: 'both' } ).finished;
	return el;
}
function told() {
	[ ...pages.children ].forEach( ( p, i ) => p.classList.toggle( 'on', i === current ) );
	$( '.said' ).textContent = `${ shown[ current ].name }, ${ shown[ current ].sector }, ${ current + 1 } / ${ shown.length }`;
}
async function enter( i ) {
	if ( touring || at !== 'list' ) return;
	touring = true; tick(); current = i;
	history.pushState( { at: 'tour' }, '' );
	pages.innerHTML = shown.map( page ).join( '' ); pages.scrollLeft = reach( i ); told();
	const card = $( '.face', grid.children[ i ] ), from = box( card );
	card.style.visibility = 'hidden'; scene.list.classList.add( 'inside' ); tools.classList.add( 'off' ); places.list(); tour.classList.add( 'coming' );
	const el = await fly( from, 20, box( pages.children[ current ] ), ROUND, 520 );
	tour.classList.remove( 'coming' ); tour.classList.add( 'on' ); el.remove(); card.style.visibility = '';
}
/** On the way out the page first goes back to its top, then flies to where it is told. */
async function leave( to, round, ms ) {
	const p = pages.children[ current ];
	pages.scrollLeft = reach( current );
	if ( p.scrollTop > 2 ) { if ( p.scrollTop > H ) p.scrollTop = H; p.scrollTo( { top: 0, behavior: calm ? 'auto' : 'smooth' } ); await wait( 320 ); p.scrollTop = 0; }
	const from = box( p );
	touring = false; tour.classList.remove( 'on' );
	const el = await fly( from, ROUND, to(), round, ms );
	pages.innerHTML = '';
	return el;
}
async function close() {
	const card = $( '.face', grid.children[ current ] );
	grid.children[ current ].scrollIntoView( { block: 'nearest' } ); card.style.visibility = 'hidden';
	const el = await leave( () => { scene.list.classList.remove( 'inside' ); tools.classList.remove( 'off' ); places.list(); return box( card ); }, 20, 440 );
	card.style.visibility = ''; el.remove();
}
/** Chosen: who is signed in goes on to the sign at once, everyone else signs in first. */
async function take() {
	if ( ! touring ) return;
	tick(); chosen = shown[ current ];
	// Nothing can be opened yet: the talk starts where the firm already takes messages.
	if ( boot.contact ) return location.assign( boot.contact );
	if ( boot.signed ) return arrive();
	const spot = $( '.kept' ), [ head, text ] = chosen.kind ? [ '14 gün ücretsiz dene', 'Kart istemiyoruz' ] : [ 'Siten için teklif iste', 'Seçtiğin örnekten yola çıkarız' ];
	$( 'h1', scene.join ).textContent = head; $( 'p', scene.join ).textContent = text;
	spot.classList.remove( 'here' ); spot.innerHTML = face( chosen );
	const el = await leave( () => { forward( 'join', true ); return box( spot ); }, 16, 640 );
	spot.classList.add( 'here' ); el.remove(); scene.list.classList.remove( 'inside' );
}
$( '.take .main' ).onclick = () => run( take );
pages.addEventListener( 'scroll', () => {
	if ( ! touring || ! tour.classList.contains( 'on' ) ) return;
	const middle = pages.scrollLeft + pages.clientWidth / 2, i = [ ...pages.children ].findIndex( p => middle < p.offsetLeft + p.offsetWidth + 12 );
	if ( i >= 0 && i !== current ) { current = i; told(); }
}, { passive: true } );
const slide = i => { if ( pages.children[ i ] ) pages.scrollTo( { left: reach( i ), behavior: calm ? 'auto' : 'smooth' } ); };
pages.onclick = event => { const i = [ ...pages.children ].indexOf( event.target.closest( '.page' ) ); if ( i < 0 ) history.back(); else if ( i !== current ) slide( i ); };
addEventListener( 'keydown', event => { if ( ! touring ) return; if ( event.key === 'Escape' ) history.back(); if ( event.key === 'ArrowLeft' ) slide( current - 1 ); if ( event.key === 'ArrowRight' ) slide( current + 1 ); } );

/* ---------------------------------------------------------- The sign-in */

/** The address that signed in here last, kept in this browser alone: who signed out writes only the password. */
const last = address => { try { return address ? localStorage.setItem( 'codela.mail', address ) : localStorage.getItem( 'codela.mail' ) || ''; } catch { return ''; } };
const target = () => boot.next + ( chosen ? `ac/${ chosen.id }/` : '' );
/** The site's own account page knows every way in; it brings the person back to the same place. */
const elsewhere = () => location.assign( target() );
let keysOf = null, mail = '', member = false;
/** The keys of WooCommerce's forms are asked for when they are needed: this page may be an hour old. */
const fresh = () => { keysOf = boot.ask ? fetch( boot.ask + '?action=codela_sf_account_form_state', { credentials: 'same-origin', cache: 'no-store' } ).then( r => r.json() ) : Promise.reject(); keysOf.catch( () => {} ); return keysOf; };
const send = ( url, fields, more ) => { const body = new FormData(); for ( const [ key, value ] of Object.entries( fields ) ) body.append( key, value ); return fetch( url, { method: 'POST', body, credentials: 'same-origin', ...more } ); };
const mixed = word => /\p{L}/u.test( word ) && /[^\p{L}]/u.test( word );
/** What makes the button of a form light up. */
const right = {
	email: form => /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test( form.elements.email.value.trim() ),
	enter: form => form.elements.password.value !== '',
	join: form => form.elements.person.value.trim().split( /\s+/ ).length > 1 && ( ! form.elements.password || form.elements.password.value.length >= 8 && mixed( form.elements.password.value ) ),
};
const say = ( where, text ) => { const line = $( '.wrong', where ); if ( line ) line.textContent = text; };
function check( where, test ) {
	const ok = test( $( 'form', where ) );
	$( '.main', $( 'form', where ) ).classList.toggle( 'ready', ok );
	if ( ok !== full ) { full = ok; places[ at ](); }
}
/** The password of a membership that is there, or the name and the password of a new one. */
function drawPass() {
	const form = $( 'form', scene.pass );
	$( 'h1', scene.pass ).textContent = member ? 'Tekrar hoş geldin' : 'Seni tanıyalım';
	$( '.words p', scene.pass ).textContent = mail;
	form.innerHTML = `<input class="said" type="email" name="username" autocomplete="username" value="${ esc( mail ) }" tabindex="-1" aria-hidden="true" readonly><p class="wrong" role="alert"></p>` + ( member
		? `<div class="in" style="--i:2">${ field( 'password', 'Şifren', 'type="password" autocomplete="current-password" maxlength="200" enterkeyhint="go"' ) }</div><div class="in" style="--i:3"><button class="main"><span>Giriş yap</span></button></div><div class="in" style="--i:4"><a class="also" href="${ esc( boot.lost ) }">Şifremi unuttum</a></div>`
		: `<div class="in" style="--i:2">${ field( 'person', 'Adın soyadın', 'type="text" autocomplete="name" autocapitalize="words" maxlength="120" enterkeyhint="next"' ) }${ boot.password ? field( 'password', 'Şifre, en az 8 karakter', 'type="password" autocomplete="new-password" maxlength="200" enterkeyhint="go"' ) : '' }</div><div class="in" style="--i:3"><button class="main"><span>Hesabımı aç</span></button></div>` );
	full = false;
}
for ( const name of [ 'mail', 'pass' ] ) {
	const where = scene[ name ], test = form => name === 'mail' ? right.email( form ) : member ? right.enter( form ) : right.join( form );
	where.addEventListener( 'input', event => { say( where, '' ); check( where, test ); if ( name === 'pass' && ! member && event.target.name === 'password' && event.target.value.length >= 8 && ! mixed( event.target.value ) ) say( where, 'Bir harf ve bir rakam olsun.' ); } );
	$( 'form', where ).addEventListener( 'submit', event => {
		event.preventDefault();
		const form = event.target, button = $( '.main', form );
		if ( button.classList.contains( 'busy' ) ) return;
		// A password manager may have filled it without a word.
		check( where, test );
		if ( ! full ) { $$( '.field', form ).find( el => ! el.value.trim() || el === $$( '.field', form ).at( -1 ) )?.focus(); return; }
		tick(); button.classList.add( 'busy' ); say( where, '' );
		( name === 'mail' ? asked( form ) : signed( form ) ).catch( () => say( where, 'Bağlantı kurulamadı. Yeniden dene.' ) ).finally( () => button.classList.remove( 'busy' ) );
	} );
}
/** Is there a membership with this address? When the site will not say, its own page goes on. */
async function asked( form ) {
	mail = form.elements.email.value.trim();
	const keys = await keysOf.catch( fresh );
	if ( keys.authenticated ) return arrive();
	const answer = await send( boot.ask, { action: 'codela_sf_auth_lookup', token: keys.lookup_nonce, identity: mail } ).then( r => r.json() );
	if ( answer.status === 'authenticated' ) return arrive();
	if ( answer.status === 'closed' ) return say( scene.mail, 'Şu anda yeni üyelik açılmıyor.' );
	if ( answer.status !== 'existing' && answer.status !== 'new' ) return elsewhere();
	member = answer.status === 'existing';
	drawPass(); forward( 'pass' );
	// The phone brings its keyboard only for a field that is there when the tap ends; elsewhere the person taps it.
	if ( matchMedia( '(hover:hover)' ).matches ) wait( 420 ).then( () => $( '.field', scene.pass )?.focus( { preventScroll: true } ) );
}
/** WooCommerce checks and signs in; whether it did is asked again, never guessed from its answer. */
async function signed( form ) {
	const keys = await fresh(), value = name => form.elements[ name ]?.value ?? '', names = value( 'person' ).trim().split( /\s+/ );
	const fields = member ? { username: mail, password: value( 'password' ), rememberme: 'forever', 'woocommerce-login-nonce': keys.login_nonce, login: '1' }
		: { first_name: names.slice( 0, -1 ).join( ' ' ), last_name: names.at( -1 ), email: mail, ...( boot.password ? { password: value( 'password' ) } : {} ), 'woocommerce-register-nonce': keys.register_nonce, register: '1' };
	const answer = keys.authenticated ? null : await send( boot.account, fields, { redirect: 'manual' } );
	if ( keys.authenticated || ( await fresh() ).authenticated ) { last( mail ); return arrive(); }
	// Something else answered, like the host's own check of the browser: the account page goes on from there.
	const html = answer?.ok ? await answer.text() : '';
	if ( ! html.includes( 'woocommerce' ) ) return elsewhere();
	const text = new DOMParser().parseFromString( html, 'text/html' ).querySelector( '.woocommerce-error, .wc-block-components-notice-banner.is-error' )?.textContent.replace( /\s+/g, ' ' ).trim() || '';
	say( scene.pass, member && ( ! text || /şifre|parola|password/i.test( text ) ) ? 'Şifre doğru değil.' : text.replace( /^(hata|error):?\s*/i, '' ).slice( 0, 160 ) || 'Hesap açılamadı. Yeniden dene.' );
}
/** Signed in: the light opens and the sign of the store comes. */
async function arrive() {
	$( 'h1', scene.arrive ).textContent = ! chosen ? 'Hoş geldin' : chosen.kind ? 'Şimdi mağazana ad verelim' : 'Şimdi işletmenin adını yazalım';
	tour.classList.remove( 'on' ); touring = false;
	show( 'arrive' );
	await wait( 900 );
	location.replace( target() );
}
for ( const button of $$( '[data-go]' ) ) button.onclick = () => button.dataset.go === 'google' || ! boot.ask ? elsewhere() : forward( 'mail' );
me.onclick = event => { if ( boot.signed || ! boot.ask ) return; event.preventDefault(); chosen = null; forward( 'mail' ); };

/** The next page's own files are fetched while the sign-in is written, so it stands there at once. */
let fetched = false;
function ahead() {
	if ( fetched ) return;
	fetched = true;
	for ( const url of boot.ahead ) fetch( url, { credentials: 'same-origin', priority: 'low' } ).catch( () => {} );
}

/* ---------------------------------------------------------- The size of the screen, and the keyboard */

const eye = window.visualViewport;
function keyboard() {
	const k = Math.max( 0, innerHeight - eye.height - eye.offsetTop ), up = ( at === 'mail' || at === 'pass' ) && k > 120;
	for ( const name of [ 'mail', 'pass' ] ) $( 'form', scene[ name ] ).style.transform = up && at === name ? `translateY(${ 12 - k }px)` : '';
	stage.classList.toggle( 'typing', up );
	if ( up !== keys ) { keys = up; places[ at ](); }
}
eye?.addEventListener( 'resize', keyboard );
eye?.addEventListener( 'scroll', keyboard );
function size() {
	const w = Math.min( innerWidth, 440 );
	if ( w === W && document.activeElement?.tagName === 'INPUT' ) return;
	W = w; H = stage.clientHeight; places[ at ]();
	if ( touring && tour.classList.contains( 'on' ) ) pages.scrollLeft = reach( current );
}
addEventListener( 'resize', size );
document.addEventListener( 'touchstart', () => {}, { passive: true } ); // :active on iPhone.
// Coming back with the browser's own button would show the last screen again.
addEventListener( 'pageshow', event => { if ( event.persisted ) location.reload(); } );
W = Math.min( innerWidth, 440 ); H = stage.clientHeight;
put( .5, .29, .9, -40, .4 ); mark.getBoundingClientRect();
// Who signed out comes to the sign-in; the first screen is one step back.
if ( new URLSearchParams( location.search ).has( 'giris' ) && ! boot.signed && boot.ask ) {
	history.replaceState( { at: 'hello' }, '', location.pathname );
	$( '.words p', scene.mail ).textContent = 'Çıkış yapıldı. Buradan yeniden girebilirsin.';
	requestAnimationFrame( () => forward( 'mail' ) );
} else requestAnimationFrame( () => show( 'hello' ) );
// The faces of the designs are there before the list is asked for.
( window.requestIdleCallback || setTimeout )( () => [ ...boot.shops, ...boot.firms ].forEach( d => { new Image().src = picture( d.picture ); } ) );
