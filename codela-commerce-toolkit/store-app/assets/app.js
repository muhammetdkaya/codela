/**
 * Store app: which page answers which address, and how the owner moves between them.
 *
 * A page is a plain object: `load` names its request, `view` returns its markup,
 * `act`, `submit` and `files` carry out what is tapped, sent or picked on it.
 * They answer with where to go next: 'back', 'stay' (draw again), 'open:…',
 * 'replace:…', or nothing.
 */
import { boot, get, recall } from 'codela-panel/api';
import { esc, icon, tap, title, group, choice, blank, complain, toast } from 'codela-panel/ui';
import { createDock } from 'codela-panel/dock';
import { home } from 'codela-panel/home';
import * as O from 'codela-panel/orders';
import * as P from 'codela-panel/products';
import * as S from 'codela-panel/settings';
import * as V from 'codela-panel/storefront';
import * as M from 'codela-panel/modules';
import * as C from 'codela-panel/money';
import * as K from 'codela-panel/people';
import * as R from 'codela-panel/reports';
import * as G from 'codela-panel/campaigns';

const THEME = 'codela.panel.theme', dark = matchMedia( '(prefers-color-scheme: dark)' );
const readTheme = () => { try { return localStorage.getItem( THEME ) || 'system'; } catch { return 'system'; } };
function paint() {
	const mode = readTheme(), on = mode === 'dark' || mode === 'system' && dark.matches;
	document.documentElement.dataset.theme = on ? 'dark' : 'light';
	document.querySelector( 'meta[name=theme-color]' ).content = on ? '#101113' : '#f8f8f8';
}
dark.addEventListener( 'change', paint );
const looks = S.profile( () => `<div role="radiogroup" aria-label="Görünüm">${ group( [ [ 'system', 'Telefonun ayarı' ], [ 'light', 'Açık' ], [ 'dark', 'Koyu' ] ].map( ( [ key, name ] ) => choice( 'theme:' + key, name, readTheme() === key ) ) ) }</div>`,
	value => { try { localStorage.setItem( THEME, value ); } catch {} paint(); } );

const routes = [
	[ '', home ],
	[ 'siparisler', O.orders ], [ 'siparisler/:id', O.order ], [ 'siparisler/:id/durum', O.status ], [ 'siparisler/:id/musteri', O.customer ],
	[ 'siparisler/:id/teslimat', O.delivery ], [ 'siparisler/:id/odeme', O.payment ], [ 'siparisler/:id/gecmis', O.history ], [ 'siparisler/:id/not', O.note ],
	[ 'siparisler/:id/onay', O.confirm ], [ 'siparisler/:id/kargo', O.ship ], [ 'siparisler/:id/teslim', O.finish ], [ 'siparisler/:id/iptal', O.cancel ],
	[ 'urunler', P.products ], [ 'urunler/yeni', P.newProduct ], [ 'urunler/:id', P.product ], [ 'urunler/:id/fiyat', P.price ], [ 'urunler/:id/stok', P.stock ],
	[ 'urunler/:id/bilgi', P.about ], [ 'urunler/:id/kategori', P.category ], [ 'urunler/:id/kod', P.code ], [ 'urunler/:id/agirlik', P.weight ], [ 'urunler/:id/foto', P.photos ],
	[ 'raporlar', R.reports ], [ 'raporlar/urunler', R.best ], [ 'raporlar/kaynak', R.origin ],
	[ 'kampanyalar', G.campaigns ], [ 'kampanyalar/yeni', G.newCoupon ], [ 'kampanyalar/:id', G.coupon ],
	[ 'vitrin', V.storefront ], [ 'vitrin/logo', V.logo ], [ 'vitrin/renk', V.colour ], [ 'vitrin/menu', V.look ],
	[ 'vitrin/sayfa/:id', V.sections ], [ 'vitrin/sayfa/:id/:n', V.section ], [ 'vitrin/sayfa/:id/:n/:m', V.item ],
	[ 'mesajlar', K.messages ], [ 'mesajlar/:id', K.message ], [ 'musteriler', K.customers ], [ 'musteriler/:id', K.customer ],
	[ 'ayarlar', S.settings ], [ 'ayarlar/magaza', S.store ], [ 'ayarlar/durum', S.status ], [ 'ayarlar/iletisim', S.contact ],
	[ 'ayarlar/bildirimler', S.notices ], [ 'ayarlar/bildirimler/adres', S.mailbox ], [ 'ayarlar/profil', looks ], [ 'ayarlar/teknik', S.technical ],
	[ 'ayarlar/odeme', C.payment ], [ 'ayarlar/odeme/hesap', C.account ], [ 'ayarlar/odeme/hesap/:n', C.account ], [ 'ayarlar/kargo', C.shipping ], [ 'ayarlar/satici', S.seller ],
	[ 'ayarlar/moduller', M.modules ], [ 'ayarlar/moduller/:slug', M.module ],
].map( ( [ path, page ] ) => ( { page, test: new RegExp( '^' + path.replace( ':slug', '(?<slug>[a-z0-9-]+)' ).replace( /:(\w+)/g, '(?<$1>\\d+)' ) + '$' ) } ) );
const lost = { back: '', view: () => title( 'Sayfa bulunamadı' ) + blank( 'question', 'Bu adreste bir şey yok.' ) };
const tabs = [ '', 'siparisler', 'urunler' ];

const $ = q => document.querySelector( q ), screen = $( '#screen' ), header = $( '.sf-header' ), drawer = $( '#drawer' );
let here = null, data = null, turn = 0, busy = false;

/** Where an address leads: the page, its parameters and the chosen filter. */
function locate( address = location ) {
	const path = decodeURI( address.pathname ).slice( boot.base.length ).replace( /\/+$/, '' );
	const hit = routes.map( r => ( { page: r.page, m: path.match( r.test ) } ) ).find( r => r.m );
	return { path, page: hit?.page || lost, params: { ...hit?.m.groups }, filter: new URLSearchParams( address.search ).get( 'durum' ) || 'all' };
}
/** Pages opened from the bottom or the side menu keep both menus; the ones behind them have a way back. */
const rooted = spot => tabs.includes( spot.path ) || !! spot.page.root;
const linkTo = ( path, filter = '' ) => boot.base + ( path ? path + '/' : '' ) + ( filter && filter !== 'all' ? '?durum=' + encodeURIComponent( filter ) : '' );
const parentOf = spot => typeof spot.page.back === 'function' ? spot.page.back( spot.params ) : spot.page.back ?? null;

function drawHeader() {
	const inner = ! rooted( here ), menu = here.page.menu && data !== null;
	const start = inner
		? `<button type="button" class="sf-ui-icon-button sf-ui-icon-button--soft" data-act="back" aria-label="Geri">${ icon( 'back', 24 ) }</button>`
		: `<button type="button" class="sf-ui-icon-button sf-ui-icon-button--soft sf-menu-trigger" data-act="menu" aria-label="Menü" aria-expanded="false" aria-controls="drawer"><span class="sf-menu-mark"><span></span><span></span></span></button>`;
	const end = here.path === '' ? tap( { href: boot.home, cls: 'sf-ui-icon-button sf-ui-icon-button--soft', extra: { 'aria-label': 'Mağazamı gör' } }, icon( 'store', 22 ) )
		: menu ? `<button type="button" class="sf-ui-icon-button sf-ui-icon-button--soft" data-act="tools" aria-label="İşlemler ve filtre" aria-haspopup="menu">${ icon( inner ? 'more' : 'tools', 22 ) }</button>` : '';
	header.innerHTML = `<span>${ start }</span><span class="sf-actions">${ end }</span>`;
}
function drawMenu() {
	drawer.querySelectorAll( '[data-to]' ).forEach( el => {
		const on = el.dataset.to === ( tabs.includes( here.path ) ? here.path : here.page.tab ?? here.path );
		el.classList.toggle( 'chosen', on );
		on ? el.setAttribute( 'aria-current', 'page' ) : el.removeAttribute( 'aria-current' );
	} );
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
	if ( data !== null || ! page.load ) Promise.resolve( page.ready?.( screen, data, params ) ).catch( complain );
	if ( here.path === '' && data ) {
		badge( data.ready ); badge( data.waiting, 'waiting' );
		if ( data.orders ) for ( const name of [ 'raporlar', 'musteriler' ] ) drawer.querySelector( `[data-to=${ name }]` ).hidden = false; // The first order came while the app was open.
	}
}
const badge = ( n, name = 'ready' ) => document.querySelectorAll( `[data-${ name }]` ).forEach( el => { el.textContent = n || ''; el.hidden = ! n; } );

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
function open( path, { filter = '', replace = false, slide } = {} ) {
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
	const items = here.page.menu( here.filter, data );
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
		// Lists and counts were set aside by the change: the badge on Siparişler follows at once.
		if ( answer && ! recall( 'home' ) ) get( 'home' ).then( day => { badge( day.ready ); badge( day.waiting, 'waiting' ); } ).catch( () => {} );
		if ( answer === 'back' ) back();
		else if ( answer === 'stay' ) {
			const { load } = here.page, source = typeof load === 'function' ? load( here.params, here.filter ) : load;
			if ( source ) data = recall( source ) ?? data;
			const restore = typing ? unsaved() : null;
			draw( false );
			restore?.();
			if ( here.page.end && ! typing ) window.scrollTo( 0, 1e6 );
		} else if ( answer?.startsWith?.( 'open:' ) ) open( answer.slice( 5 ) );
		else if ( answer?.startsWith?.( 'replace:' ) ) open( answer.slice( 8 ), { replace: true } );
	} catch ( error ) {
		// The record moved on without us: show it as it is now.
		if ( error.code === 'changed' ) { toast( error.message, 'alert' ); if ( here.page.back && here.params.id && ! here.page.live ) back(); else show( '', true ); } else {
			const form = screen.querySelector( 'form' );
			form?.querySelector( '.error' )?.remove();
			if ( form && error.code !== 'offline' ) { ( form.querySelector( '.cta' ) || form ).insertAdjacentHTML( 'beforebegin', `<p class="error" role="alert">${ esc( error.message ) }</p>` ); form.querySelector( '.error' )?.scrollIntoView( { block: 'center', behavior: 'smooth' } ); } else complain( error );
		}
	} finally {
		busy = false; button?.removeAttribute( 'aria-busy' ); if ( button?.isConnected ) button.disabled = false;
	}
}

document.addEventListener( 'click', event => {
	const step = event.target.closest( '[data-step]' );
	if ( step ) {
		const input = step.parentElement.querySelector( 'input' );
		input.value = Math.max( 0, ( parseInt( input.value, 10 ) || 0 ) + +step.dataset.step );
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

const dock = createDock( $( '.sf-mobile-dock' ), { go: view => open( view ), current: () => tabs.includes( here?.path ) ? here.path : null } );
paint(); badge( boot.ready ); badge( boot.waiting, 'waiting' );
history.scrollRestoration = 'manual';
history.replaceState( { depth: history.state?.depth || 0, y: history.state?.y || 0 }, '' );
depthNow = history.state.depth;
const push = history.pushState.bind( history );
history.pushState = ( state, ...rest ) => { depthNow = state?.depth ?? depthNow; push( state, ...rest ); };
show();
