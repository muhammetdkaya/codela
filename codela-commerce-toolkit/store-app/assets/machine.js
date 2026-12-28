/**
 * The machine under the panels: which page answers which address, how one moves
 * between them, and what a tap or a form does. The store app and Codela Merkez
 * both run on it; each brings its own pages.
 *
 * A page is a plain object: `load` names its request, `view` returns its markup,
 * `act`, `submit` and `files` carry out what is tapped, sent or picked on it.
 * They answer with where to go next: 'back', 'stay' (draw again), 'open:…',
 * 'replace:…', or nothing.
 */
import { boot, get, recall } from 'codela-panel/api';
import { esc, icon, tap, title, group, choice, blank, complain, toast, keepTo } from 'codela-panel/ui';
import { createDock } from 'codela-panel/dock';

const THEME = 'codela.panel.theme', dark = matchMedia( '(prefers-color-scheme: dark)' );
const readTheme = () => { try { return localStorage.getItem( THEME ) || 'system'; } catch { return 'system'; } };
function paint() {
	const mode = readTheme(), on = mode === 'dark' || mode === 'system' && dark.matches;
	document.documentElement.dataset.theme = on ? 'dark' : 'light';
	document.querySelector( 'meta[name=theme-color]' ).content = on ? '#101113' : '#f8f8f8';
}
dark.addEventListener( 'change', paint );
/** Light, dark or as the phone says: kept on this device, one choice for every panel. */
export const looks = () => `<div role="radiogroup" aria-label="Görünüm">${ group( [ [ 'system', 'Telefonun ayarı' ], [ 'light', 'Açık' ], [ 'dark', 'Koyu' ] ].map( ( [ key, name ] ) => choice( 'theme:' + key, name, readTheme() === key ) ) ) }</div>`;
export function chooseLook( value ) { try { localStorage.setItem( THEME, value ); } catch {} paint(); }

let routes = [], tabs = [], hooks = {}, dock = { reset() {}, settle() {} };
const lost = { back: '', view: () => title( 'Sayfa bulunamadı' ) + blank( 'question', 'Bu adreste bir şey yok.' ) };
const $ = q => document.querySelector( q ), screen = $( '#screen' ), header = $( '.sf-header' ), drawer = $( '#drawer' );
let here = null, data = null, turn = 0, busy = false;

/** Where an address leads: the page, its parameters and the chosen filter. */
function locate( address = location ) {
	// A helper's day has no Panel page: the bare address means the first page of the duty.
	const path = decodeURI( address.pathname ).slice( boot.base.length ).replace( /\/+$/, '' ) || ( tabs.includes( '' ) ? '' : tabs[ 0 ] || '' );
	const hit = routes.map( r => ( { page: r.page, m: path.match( r.test ) } ) ).find( r => r.m );
	return { path, page: hit?.page || lost, params: { ...hit?.m.groups }, filter: new URLSearchParams( address.search ).get( 'durum' ) || 'all' };
}
/** Pages opened from the bottom or the side menu keep both menus; the ones behind them have a way back. */
const rooted = spot => tabs.includes( spot.path ) || !! spot.page.root;
const linkTo = ( path, filter = '' ) => boot.base + ( path ? path + '/' : '' ) + ( filter && filter !== 'all' ? '?durum=' + encodeURIComponent( filter ) : '' );
const parentOf = spot => typeof spot.page.back === 'function' ? spot.page.back( spot.params ) : spot.page.back ?? null;

function drawHeader() {
	// A page may bring a header of its own (Brain: what is being said).
	if ( here.page.bar ) { header.innerHTML = here.page.bar(); return; }
	const inner = ! rooted( here ), menu = data !== null && here.page.menu?.( here.filter, data, here.params ).length;
	const start = inner
		? `<button type="button" class="sf-ui-icon-button sf-ui-icon-button--soft" data-act="back" aria-label="Geri">${ icon( 'back', 24 ) }</button>`
		// Somebody with two pages has them both at the bottom: there is no side menu to open.
		: ! drawer.querySelector( ':scope>.menu-line,:scope>.menu-rest' ) ? '<span></span>' : `<button type="button" class="sf-ui-icon-button sf-ui-icon-button--soft sf-menu-trigger" data-act="menu" aria-label="Menü" aria-expanded="false" aria-controls="drawer"><span class="sf-menu-mark"><span></span><span></span></span></button>`;
	// One glass ground for everything on the right. A page with its own “…” or filter keeps it last.
	const end = [ hooks.corner?.( here, data, inner ), menu && `<button type="button" class="sf-ui-icon-button" data-act="tools" aria-label="İşlemler ve filtre" aria-haspopup="menu">${ icon( inner ? 'more' : 'tools', 22 ) }</button>` ].flat().filter( Boolean );
	header.innerHTML = `<span>${ start }</span>${ end.length ? `<span class="sf-actions sf-ui-surface">${ end.join( '' ) }</span>` : '' }`;
}
function drawMenu() {
	drawer.querySelectorAll( '[data-to]' ).forEach( el => {
		const on = el.dataset.to === ( tabs.includes( here.path ) ? here.path : here.page.tab ?? here.path );
		el.classList.toggle( 'chosen', on );
		on ? el.setAttribute( 'aria-current', 'page' ) : el.removeAttribute( 'aria-current' );
	} );
	const rest = drawer.querySelector( 'details' );
	if ( rest?.querySelector( '.chosen' ) ) rest.open = true;
}
// Where the page was read when the menu opened. The page slides back first and scrolls again after.
let held = null, releasing = 0;
function release( y = held ) {
	clearTimeout( releasing );
	if ( held === null ) return;
	held = null;
	document.body.classList.remove( 'menu-held' );
	window.scrollTo( 0, y );
	dock.settle();
}
function setMenu( on ) {
	const narrow = matchMedia( '(max-width:800px)' ).matches;
	clearTimeout( releasing );
	if ( on && narrow && held === null ) {
		held = window.scrollY;
		document.body.style.setProperty( '--held', held + 'px' );
		document.body.classList.add( 'menu-held' );
	}
	if ( ! on && held !== null ) releasing = setTimeout( release, 340 );
	document.body.classList.toggle( 'menu-open', on );
	drawer.inert = narrow && ! on; screen.inert = on;
	$( '.sf-menu-trigger' )?.setAttribute( 'aria-expanded', String( on ) );
	if ( on ) drawer.querySelector( 'a,button' )?.focus( { preventScroll: true } );
}

function draw( focus ) {
	const { page, params, filter } = here;
	screen.innerHTML = data === null && page.load ? ( page.ghost?.() ?? '' ) : page.view( data, params, filter );
	document.body.classList.toggle( 'has-cta', !! screen.querySelector( '.cta.fixed' ) );
	document.body.classList.toggle( 'has-compose', !! screen.querySelector( '.compose' ) );
	drawHeader(); drawMenu();
	dock.reset( ! rooted( here ) );
	document.title = ( screen.querySelector( 'h1' )?.textContent || 'Panel' ) + ' · ' + boot.store;
	if ( focus ) screen.querySelector( 'h1' )?.focus( { preventScroll: true } );
	if ( data !== null || ! page.load ) {
		// A page that learned something new by itself asks to be drawn again.
		const spot = here;
		Promise.resolve( page.ready?.( screen, data, params ) ).then( answer => { if ( here !== spot ) return; if ( answer === 'stay' ) redraw(); else if ( answer?.startsWith?.( 'replace:' ) ) open( answer.slice( 8 ), { replace: true } ); } ).catch( complain );
	}
	hooks.drawn?.( here, data );
}
/** The page once more, with the answer kept last for it. */
function redraw() {
	const { load } = here.page, source = typeof load === 'function' ? load( here.params, here.filter ) : load;
	if ( source ) data = recall( source ) ?? data;
	draw( false );
}
/** Numbers beside a menu line: every element marked `data-<name>` follows. */
export const badge = ( n, name ) => document.querySelectorAll( `[data-${ name }]` ).forEach( el => { el.textContent = n || ''; el.hidden = ! n; } );

/** Show the page of the current address: the last answer at once, a fresh one as soon as it is here. */
async function show( slide = '', stay = false ) {
	const mine = ++turn, before = here, y = history.state?.y || 0;
	if ( ! stay ) { setMenu( false ); closeTools(); }
	here = locate();
	const { page, params, filter } = here, source = typeof page.load === 'function' ? page.load( params, filter ) : page.load;
	data = source ? recall( source ) ?? null : null;
	const put = () => { draw( !! before ); release( 0 ); window.scrollTo( 0, page.end ? 1e6 : slide === 'back' ? y : 0 ); dock.reset( ! rooted( here ) ); };
	if ( stay && data !== null ) {
		// Only the numbers may change; a list opened further is left as it is.
		if ( data.page > 1 ) return;
	} else if ( slide && before && document.startViewTransition && ! matchMedia( '(prefers-reduced-motion:reduce)' ).matches ) {
		document.documentElement.dataset.slide = slide;
		const move = document.startViewTransition( put );
		move.ready.catch( () => {} ); // Turning the phone mid-slide skips the slide, not the page.
		move.finished.finally( () => { if ( mine === turn ) delete document.documentElement.dataset.slide; } );
		await move.updateCallbackDone.catch( () => {} );
	} else put();
	if ( ! source ) return;
	const old = JSON.stringify( data );
	try {
		const fresh = await get( source );
		if ( mine !== turn || JSON.stringify( fresh ) === old ) return;
		// Someone is already typing: their words matter more than a redraw.
		if ( data !== null && screen.querySelector( 'form:focus-within' ) ) { data = fresh; return; }
		const first = data === null, restore = unsaved();
		// A conversation follows its last message, unless the owner is reading further up.
		const low = window.scrollY + innerHeight > document.documentElement.scrollHeight - 80;
		data = fresh; draw( false ); restore();
		if ( page.end && ( first || low ) ) window.scrollTo( 0, 1e6 );
	} catch ( error ) {
		if ( mine !== turn ) return;
		if ( data !== null ) return complain( error );
		screen.innerHTML = title( 'Açılamadı' ) + blank( 'alert', error.message ) + '<div class="cta"><button type="button" class="outline" data-act="again">Yeniden dene</button></div>';
	}
}
const keep = () => history.replaceState( { ...history.state, y: held ?? window.scrollY }, '' );
export function open( path, { filter = '', replace = false, slide } = {} ) {
	const url = linkTo( path, filter );
	if ( ! replace && url === location.pathname + location.search ) { setMenu( false ); release( 0 ); window.scrollTo( { top: 0, behavior: 'smooth' } ); return; }
	keep();
	const depth = ( history.state?.depth || 0 ) + ( replace ? 0 : 1 );
	history[ replace ? 'replaceState' : 'pushState' ]( { depth, y: 0 }, '', url );
	show( slide ?? ( tabs.includes( path ) ? '' : 'forward' ) );
}
/** Back through the app when we came from it; otherwise up to the page this one belongs to. */
function back() {
	if ( history.state?.depth > 0 ) history.back();
	else open( parentOf( here ) ?? '', { replace: true, slide: 'back' } );
}
let depthNow = 0;
addEventListener( 'popstate', event => {
	const depth = event.state?.depth || 0, slide = depth < depthNow ? 'back' : 'forward';
	depthNow = depth;
	show( slide );
} );

/** Menu behind the header's right button. */
function closeTools() { $( '.pop' )?.remove(); }
function openTools() {
	const items = here.page.menu( here.filter, data, here.params );
	document.body.insertAdjacentHTML( 'beforeend', `<div class="pop"><button type="button" data-act="untools" aria-label="Kapat"></button><div class="pop-in" role="menu">${ items.map( x => ! x ? '<hr>' : tap( { ...x, cls: 'pop-item' + ( x.on ? ' on' : '' ), extra: { role: 'menuitem' } }, ( x.icon ? icon( x.icon, 21 ) : '' ) + `<span>${ esc( x.name ) }</span>` + ( x.on ? icon( 'check', 18 ) : '' ) ) ).join( '' ) }</div></div>` );
	$( '.pop-in a, .pop-in button' )?.focus( { preventScroll: true } );
}

async function more( button ) {
	const list = screen.querySelector( '[data-list]' ), page = here.page, spot = here;
	button.disabled = true;
	const next = ( data.page || 1 ) + 1, path = page.load( here.params, here.filter ) + '&page=' + next;
	const answer = await get( path );
	if ( here !== spot ) return;
	list.insertAdjacentHTML( 'beforeend', answer.rows.map( page.rows ).join( '' ) );
	data.page = next;
	answer.more ? button.disabled = false : button.remove();
}

/** What has been typed but not saved yet; a switch on the same page must not throw it away. */
function unsaved() {
	const changed = el => el.matches( 'select' ) ? ! el.selectedOptions[ 0 ]?.defaultSelected : ! /radio|checkbox|file/.test( el.type ) && el.value !== el.defaultValue;
	const list = [ ...screen.querySelectorAll( 'form [name]' ) ].filter( changed ).map( el => [ el.name, el.value ] );
	return () => list.forEach( ( [ name, value ] ) => { const el = screen.querySelector( `form [name="${ name }"]` ); if ( el ) el.value = value; } );
}
/** Carry out one action at a time and follow its answer. */
async function run( work, button, typing = false ) {
	if ( busy ) return;
	busy = true; button?.setAttribute( 'aria-busy', 'true' ); if ( button?.matches( '.primary,.outline' ) ) button.disabled = true;
	try {
		const answer = await work();
		if ( answer ) hooks.changed?.();
		if ( answer === 'back' ) back();
		else if ( answer === 'stay' ) {
			const restore = typing ? unsaved() : null;
			redraw();
			restore?.();
			if ( here.page.end && ! typing ) window.scrollTo( 0, 1e6 );
		} else if ( answer?.startsWith?.( 'open:' ) ) open( answer.slice( 5 ) );
		else if ( answer?.startsWith?.( 'replace:' ) ) open( answer.slice( 8 ), { replace: true } );
	} catch ( error ) {
		// The record moved on without us: show it as it is now.
		if ( error.code === 'changed' ) { toast( error.message, 'alert' ); if ( here.page.back && here.params.id && ! here.page.live ) back(); else show( '', true ); } else {
			const form = screen.querySelector( 'form' );
			form?.querySelector( '.error' )?.remove();
			// Above a line that is being written there is no room for a sentence.
			if ( form && ! form.matches( '.compose' ) && error.code !== 'offline' ) { ( form.querySelector( '.cta' ) || form ).insertAdjacentHTML( 'beforebegin', `<p class="error" role="alert">${ esc( error.message ) }</p>` ); form.querySelector( '.error' )?.scrollIntoView( { block: 'center', behavior: 'smooth' } ); } else complain( error );
		}
	} finally {
		busy = false; button?.removeAttribute( 'aria-busy' ); if ( button?.isConnected ) button.disabled = false;
	}
}

document.addEventListener( 'click', event => {
	const step = event.target.closest( '[data-step]' );
	if ( step ) {
		const input = step.parentElement.querySelector( 'input' );
		input.value = Math.min( input.max || Infinity, Math.max( 0, ( parseInt( input.value, 10 ) || 0 ) + +step.dataset.step ) );
		return input.dispatchEvent( new Event( 'input', { bubbles: true } ) );
	}
	const link = event.target.closest( 'a[data-to]' );
	if ( link && ! event.metaKey && ! event.ctrlKey && ! event.shiftKey && event.button === 0 ) {
		event.preventDefault();
		return open( link.dataset.to );
	}
	const button = event.target.closest( '[data-act]' );
	if ( ! button ) return;
	const [ name, ...rest ] = button.dataset.act.split( ':' ), value = rest.join( ':' );
	if ( button.matches( '.pop-item' ) ) closeTools();
	switch ( name ) {
		case 'menu': return setMenu( ! document.body.classList.contains( 'menu-open' ) );
		case 'back': return back();
		case 'tools': return openTools();
		case 'untools': return closeTools();
		case 'again': return show();
		case 'more': return void more( button ).catch( error => { button.disabled = false; complain( error ); } );
		case 'filter': return open( here.path, { filter: value, replace: true, slide: '' } );
		case 'open': return open( rest[ 0 ], { filter: rest[ 1 ], slide: '' } );
		case 'flip': {
			const on = button.getAttribute( 'aria-checked' ) !== 'true';
			button.setAttribute( 'aria-checked', String( on ) );
			screen.querySelector( `[name=${ value }]` ).value = on ? '1' : '';
			return;
		}
		case 'copy': return void navigator.clipboard.writeText( button.dataset.text ).then( () => toast( 'Kopyalandı' ), () => toast( 'Kopyalanamadı', 'alert' ) );
	}
	if ( here.page.act && ( data !== null || ! here.page.load ) ) {
		// Choosing a radio is instant; only real work locks the page.
		run( () => here.page.act( data, name, value, screen, here.params ), button, true );
	}
} );
document.addEventListener( 'submit', event => {
	event.preventDefault();
	const form = event.target, page = here.page;
	document.activeElement?.blur?.();
	form.querySelector( '.error' )?.remove();
	if ( page.submit ) run( () => page.submit( data, Object.fromEntries( new FormData( form ) ), form, here.params ), form.querySelector( '[type=submit]' ) );
} );
document.addEventListener( 'change', event => {
	if ( ! event.target.matches( '[data-photos]' ) || ! event.target.files.length || ! here.page.files ) return;
	const list = [ ...event.target.files ];
	event.target.closest( '.pickers' )?.classList.add( 'busy' );
	run( () => here.page.files( data, list, here.params ), null, true ).finally( () => screen.querySelector( '.pickers' )?.classList.remove( 'busy' ) );
} );
document.addEventListener( 'keydown', event => {
	if ( event.key !== 'Escape' ) return;
	if ( $( '.pop' ) ) return closeTools();
	if ( document.body.classList.contains( 'menu-open' ) ) setMenu( false );
} );
matchMedia( '(max-width:800px)' ).addEventListener( 'change', () => setMenu( false ) );
// Coming back to the phone's browser after a while: the day may have moved on.
let left = 0;
document.addEventListener( 'visibilitychange', () => { if ( document.hidden ) left = Date.now(); else if ( left && Date.now() - left > 3e4 && ( here.page.live || ! screen.querySelector( 'form' ) ) ) show( '', true ); } );
// A conversation that is open keeps up with the customer.
setInterval( () => { if ( here?.page.live && ! document.hidden && ! busy && data !== null ) show( '', true ); }, 2e4 );

/** Bring the pages in and show the one the address asks for. */
export function start( config ) {
	hooks = config;
	tabs = config.tabs || [];
	routes = config.routes.map( ( [ path, page ] ) => ( { page, test: new RegExp( '^' + path.replace( ':slug', '(?<slug>[a-z0-9-]+)' ).replace( /:(\w+)/g, '(?<$1>\\d+)' ) + '$' ) } ) );
	if ( boot.duty ) keepTo( path => routes.some( r => r.test.test( path ) ) );
	if ( $( '.sf-mobile-dock' ) ) dock = createDock( $( '.sf-mobile-dock' ), { go: view => open( view ), current: () => tabs.includes( here?.path ) ? here.path : null } );
	paint();
	history.scrollRestoration = 'manual';
	history.replaceState( { depth: history.state?.depth || 0, y: history.state?.y || 0 }, '' );
	depthNow = history.state.depth;
	const push = history.pushState.bind( history );
	history.pushState = ( state, ...rest ) => { depthNow = state?.depth ?? depthNow; push( state, ...rest ); };
	show();
}
