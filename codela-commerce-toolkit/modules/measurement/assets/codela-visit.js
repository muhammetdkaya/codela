/**
 * Reklam ve ölçüm on the shop's pages (class-visits.php). Asks the visitor once, small and in two equal
 * answers; until the answer is yes nothing of Google, Meta or TikTok is loaded and none of their cookies is set.
 */
( () => {
	'use strict';
	const data = window.codelaVisit;
	if ( ! data || ! data.firms ) return;
	const { firms, words, page } = data;
	const NAMES = { google: 'Google Analytics', ads: 'Google Ads', meta: 'Meta', tiktok: 'TikTok' };
	const COUNT = [ 'google' ], ASKED = Object.keys( firms );
	const shown = ASKED.filter( firm => ! COUNT.includes( firm ) ), counted = ASKED.filter( firm => COUNT.includes( firm ) );

	/* ---------------------------------------------------------- The answer */

	const read = name => decodeURIComponent( ( document.cookie.match( new RegExp( '(?:^|; )' + name + '=([^;]*)' ) ) || [] )[ 1 ] || '' );
	const safe = location.protocol === 'https:' ? '; Secure' : '';
	const write = ( name, value, days ) => { document.cookie = `${ name }=${ encodeURIComponent( value ) }; path=${ data.path }; max-age=${ Math.round( days * 86400 ) }; SameSite=Lax${ safe }`; };
	/** firm => said yes; a firm that is missing here has not been asked about. */
	const said = () => Object.fromEntries( [ ...read( 'codela_cerez' ).split( '.' )[ 0 ].matchAll( /(\w+):([01])/g ) ].map( m => [ m[ 1 ], m[ 2 ] === '1' ] ) );
	const keep = yes => write( 'codela_cerez', ASKED.map( firm => `${ firm }:${ yes.includes( firm ) ? 1 : 0 }` ).join( ',' ) + '.' + Math.round( Date.now() / 1000 ), 180 );

	/** Whoever takes the yes back gets rid of the firms' cookies too. They may sit on this host or on any part of it above. */
	function sweep() {
		const hosts = location.hostname.split( '.' ).map( ( _, i, all ) => all.slice( i ).join( '.' ) );
		document.cookie.split( '; ' ).map( one => one.split( '=' )[ 0 ] ).filter( name => /^(_ga|_gid|_gcl_|_fb[pc]$|_ttp$|_tt_|ttcsid|codela_eklenen$)/.test( name ) ).forEach( name => {
			[ '', ...hosts.flatMap( host => [ '; domain=' + host, '; domain=.' + host ] ) ].forEach( where => [ '/', data.path ].forEach( path => { document.cookie = `${ name }=; path=${ path }; max-age=0${ where }`; } ) );
		} );
	}

	/* ----------------------------------------------------------- The firms */

	const load = src => { const tag = document.createElement( 'script' ); tag.async = true; tag.src = src; document.head.append( tag ); };
	const lira = value => Math.round( value * 100 ) / 100;
	const units = event => event.items.map( i => i.unit );
	const many = event => event.kind === 'view' && event.items[ 0 ].many ? 'product_group' : 'product';

	const firm = {
		google: {
			start( id, yes ) {
				window.dataLayer = window.dataLayer || [];
				window.gtag = window.gtag || function () { window.dataLayer.push( arguments ); };
				const ads = yes.ads ? 'granted' : 'denied';
				window.gtag( 'consent', 'default', { analytics_storage: 'denied', ad_storage: 'denied', ad_user_data: 'denied', ad_personalization: 'denied' } );
				window.gtag( 'consent', 'update', { analytics_storage: 'granted', ad_storage: ads, ad_user_data: ads, ad_personalization: ads } );
				window.gtag( 'js', new Date() );
				window.gtag( 'config', id, { page_location: location.href } );
				load( 'https://www.googletagmanager.com/gtag/js?id=' + id );
			},
			tell( event ) {
				const name = { view: 'view_item', add: 'add_to_cart', checkout: 'begin_checkout', sale: 'purchase' }[ event.kind ];
				window.gtag( 'event', name, {
					currency: data.currency, value: event.value,
					...( event.kind === 'sale' ? { transaction_id: event.number, tax: event.tax, shipping: event.shipping, coupon: event.coupon || undefined } : {} ),
					items: event.items.map( i => ( { item_id: i.id, item_name: i.name, item_category: i.sort, item_variant: i.variant, price: i.price, quantity: i.count } ) ),
				} );
			},
		},
		meta: {
			start( id ) {
				if ( ! window.fbq ) {
					const fbq = window.fbq = function () { fbq.callMethod ? fbq.callMethod.apply( fbq, arguments ) : fbq.queue.push( arguments ); };
					window._fbq = window._fbq || fbq;
					fbq.push = fbq; fbq.loaded = true; fbq.version = '2.0'; fbq.queue = [];
					load( 'https://connect.facebook.net/en_US/fbevents.js' );
				}
				// Only what is told below goes out, not the buttons somebody presses.
				window.fbq( 'set', 'autoConfig', false, id );
				window.fbq( 'init', id );
				window.fbq( 'track', 'PageView' );
			},
			tell( event ) {
				const name = { view: 'ViewContent', add: 'AddToCart', checkout: 'InitiateCheckout', sale: 'Purchase' }[ event.kind ];
				window.fbq( 'track', name, {
					currency: data.currency, value: event.value, content_type: many( event ), content_ids: units( event ),
					contents: event.items.map( i => ( { id: i.unit, quantity: i.count, item_price: i.price } ) ),
				}, event.kind === 'sale' ? { eventID: 'siparis-' + event.order } : {} );
			},
		},
		tiktok: {
			start( id ) {
				if ( ! window.ttq ) {
					const src = 'https://analytics.tiktok.com/i18n/pixel/events.js', ttq = window.ttq = [];
					window.TiktokAnalyticsObject = 'ttq';
					ttq.methods = [ 'page', 'track', 'identify', 'instances', 'debug', 'on', 'off', 'once', 'ready', 'alias', 'group', 'enableCookie', 'disableCookie', 'holdConsent', 'revokeConsent', 'grantConsent' ];
					ttq.setAndDefer = ( to, name ) => { to[ name ] = function () { to.push( [ name ].concat( Array.prototype.slice.call( arguments, 0 ) ) ); }; };
					ttq.methods.forEach( name => ttq.setAndDefer( ttq, name ) );
					ttq.instance = key => { const one = ttq._i[ key ] || []; ttq.methods.forEach( name => ttq.setAndDefer( one, name ) ); return one; };
					ttq._i = { [ id ]: [] }; ttq._i[ id ]._u = src; ttq._t = { [ id ]: Date.now() }; ttq._o = { [ id ]: {} };
					load( `${ src }?sdkid=${ id }&lib=ttq` );
				}
				window.ttq.page();
			},
			tell( event ) {
				const name = { view: 'ViewContent', add: 'AddToCart', checkout: 'InitiateCheckout', sale: 'Purchase' }[ event.kind ];
				window.ttq.track( name, {
					currency: data.currency, value: event.value, content_type: many( event ),
					contents: event.items.map( i => ( { content_id: i.unit, content_name: i.name, quantity: i.count, price: i.price } ) ),
				}, event.kind === 'sale' ? { event_id: 'siparis-' + event.order } : {} );
			},
		},
	};

	/** The address of the page after an order holds that order's key, and links from e-mails hold others: firms get the address without them. */
	function hide() {
		const url = new URL( location.href ), secret = [ ...url.searchParams.keys() ].filter( name => /^(key|login|token|e-?mail|e-?posta|_?wpnonce|nonce|code|state|codela_.*)$/i.test( name ) );
		if ( ! secret.length ) return;
		if ( url.searchParams.has( 'key' ) ) {
			try { sessionStorage.setItem( 'codela:' + location.pathname, location.search ); } catch { return; }
		}
		secret.forEach( name => url.searchParams.delete( name ) );
		history.replaceState( history.state, '', url );
	}

	const list = ( key, value ) => {
		try {
			const old = JSON.parse( localStorage.getItem( key ) || '[]' ), known = Array.isArray( old ) ? old : [];
			if ( known.includes( value ) ) return false;
			localStorage.setItem( key, JSON.stringify( [ ...known, value ].slice( -30 ) ) );
		} catch { /* A browser that keeps nothing is told once per page. */ }
		return true;
	};

	const running = [];
	const tell = ( event, names = running ) => names.forEach( name => { try { firm[ name ].tell( event ); } catch { /* One firm's trouble is not the next one's. */ } } );

	/** What the server has just put into the basket, whichever way it got there. */
	function added() {
		const text = read( 'codela_eklenen' );
		if ( ! running.length || ! text ) return;
		write( 'codela_eklenen', '', 0 );
		try {
			const bytes = Uint8Array.from( atob( text.replace( /-/g, '+' ).replace( /_/g, '/' ) ), c => c.charCodeAt( 0 ) );
			JSON.parse( new TextDecoder().decode( bytes ) ).forEach( item => tell( { kind: 'add', items: [ item ], value: lira( item.price * item.count ) } ) );
		} catch { /* Cut off on the way: not worth more than one missed count. */ }
	}

	/** Whether what this page is about has been counted before; asked once, so that a firm allowed later on this page still hears of it. */
	let isNew = null;
	function fresh() {
		if ( isNew !== null || ! page ) return isNew;
		if ( page.kind === 'sale' ) return isNew = list( 'codela_sayilan', page.order );
		if ( page.kind !== 'checkout' ) return isNew = true;
		let known = '';
		try { known = sessionStorage.getItem( 'codela_odeme' ); sessionStorage.setItem( 'codela_odeme', page.mark ); } catch { /* Then each look at the page counts. */ }
		return isNew = known !== page.mark;
	}

	function start( yes ) {
		const first = ! running.length, on = ASKED.filter( name => yes[ name ] && firm[ name ] && ! running.includes( name ) );
		if ( data.look ) return;
		if ( ! first && yes.ads ) window.gtag?.( 'consent', 'update', { ad_storage: 'granted', ad_user_data: 'granted', ad_personalization: 'granted' } );
		if ( ! on.length ) return;
		hide();
		const up = on.filter( name => { try { firm[ name ].start( firms[ name ], yes ); return true; } catch { return false; } } );
		running.push( ...up );
		if ( fresh() ) tell( page, up );
		if ( ! first ) return;
		added();
		if ( window.jQuery ) window.jQuery( document.body ).on( 'added_to_cart', () => setTimeout( added, 50 ) );
		document.body.addEventListener( 'wc-blocks_added_to_cart', () => setTimeout( added, 50 ) );
	}

	/* -------------------------------------------------------- The question */

	const style = `
.codela-cerez-card{position:fixed;z-index:998;left:16px;bottom:calc(16px + env(safe-area-inset-bottom,0px));width:min(380px,calc(100vw - 32px));max-height:min(70vh,520px);overflow:auto;box-sizing:border-box;padding:18px;border-radius:24px;background:var(--codela-cerez-bg,#fff);color:var(--codela-cerez-ink,#1d1d1f);box-shadow:0 12px 40px rgba(0,0,0,.18),0 0 0 1px rgba(127,127,127,.16);font:400 15px/1.45 inherit;font-family:inherit;text-align:left}
.codela-cerez-card p{margin:0;font-size:15px;line-height:1.45;color:inherit}
.codela-cerez-card .more{all:unset;cursor:pointer;display:inline-block;margin-top:2px;padding:8px 0;font-size:14px;text-decoration:underline;text-underline-offset:3px;opacity:.72}
.codela-cerez-card .more:focus-visible,.codela-cerez-card .pair button:focus-visible,.codela-cerez-card .some:focus-visible{outline:2px solid currentColor;outline-offset:2px}
.codela-cerez-card .pair{display:grid;grid-template-columns:1fr 1fr;gap:10px;margin-top:10px}
.codela-cerez-card .pair button,.codela-cerez-card .some{all:unset;box-sizing:border-box;cursor:pointer;min-height:46px;padding:10px 14px;border-radius:999px;text-align:center;font-size:15px;font-weight:600;background:var(--codela-cerez-ink,#1d1d1f);color:var(--codela-cerez-bg,#fff)}
.codela-cerez-card .some{display:block;width:100%;margin-top:10px;background:none;color:inherit;box-shadow:inset 0 0 0 1px rgba(127,127,127,.5)}
.codela-cerez-card .some[hidden],.codela-cerez-card .rest[hidden]{display:none}
.codela-cerez-card label{display:flex;gap:12px;align-items:center;min-height:52px;cursor:pointer;font-size:15px;border-top:1px solid rgba(127,127,127,.2)}
.codela-cerez-card label span{flex:1;min-width:0}
.codela-cerez-card small{display:block;font-size:13px;opacity:.7}
.codela-cerez-card input{width:22px;height:22px;margin:0;flex:none;accent-color:var(--codela-cerez-ink,#1d1d1f)}
.codela-cerez-card .far{font-size:13px;opacity:.8;padding-top:10px;border-top:1px solid rgba(127,127,127,.2)}
.codela-cerez-card .far a{color:inherit;text-decoration:underline;text-underline-offset:3px}
.codela-cerez-alt{display:block;margin:24px auto 0;padding:12px;text-align:center;font-size:13px;opacity:.7}
@media (prefers-reduced-motion:no-preference){.codela-cerez-card{animation:codela-cerez .28s ease-out;transition:bottom .25s ease-out}@keyframes codela-cerez{from{opacity:0;transform:translateY(12px)}}}
@media print{.codela-cerez-card,.codela-cerez-alt{display:none}}`;
	const el = ( tag, text, more = {} ) => Object.assign( document.createElement( tag ), text ? { textContent: text } : {}, more );

	/** Dark shops get a dark card. */
	function tones( card ) {
		for ( let at = document.querySelector( 'main' ) || document.body; at; at = at.parentElement ) {
			const [ r, g, b, a = 1 ] = ( getComputedStyle( at ).backgroundColor.match( /[\d.]+/g ) || [] ).map( Number );
			if ( ! a || r === undefined ) continue;
			if ( r * .3 + g * .59 + b * .11 < 110 ) { card.style.setProperty( '--codela-cerez-bg', '#1c1c1e' ); card.style.setProperty( '--codela-cerez-ink', '#f5f5f7' ); }
			return;
		}
	}

	/** Phones have a menu, and a product its price, at the bottom of the screen: the card stays above them. */
	function lift( card ) {
		if ( innerWidth > 800 ) { card.style.bottom = ''; return; }
		const under = [ ...document.querySelectorAll( '.sf-mobile-dock, .sf-product-sheet, .sf-checkout-fixed-footer' ) ].filter( one => one.offsetHeight && getComputedStyle( one ).position === 'fixed' && getComputedStyle( one ).visibility !== 'hidden' ).map( one => one.getBoundingClientRect() ).filter( box => box.bottom > innerHeight - 40 && box.height < innerHeight * .5 );
		card.style.bottom = under.length ? Math.round( innerHeight - Math.min( ...under.map( box => box.top ) ) + 10 ) + 'px' : '';
	}

	let card = null, timer = 0;
	function ask() {
		if ( card ) return;
		const both = shown.length && counted.length, before = said();
		if ( ! document.getElementById( 'codela-cerez-style' ) ) document.head.append( el( 'style', style, { id: 'codela-cerez-style' } ) );
		card = el( 'section', '', { className: 'codela-cerez-card' } );
		card.setAttribute( 'role', 'dialog' );
		card.setAttribute( 'aria-label', words.name );
		const rest = el( 'div', '', { className: 'rest', hidden: true, id: 'codela-cerez-rest' } ), more = el( 'button', words.more, { className: 'more', type: 'button' } );
		more.setAttribute( 'aria-expanded', 'false' );
		more.setAttribute( 'aria-controls', rest.id );
		const some = el( 'button', words.some, { className: 'some', type: 'button', hidden: true } ), picks = [];
		[ [ words.counts, counted ], [ words.shows, shown ] ].forEach( ( [ name, group ] ) => {
			if ( ! group.length ) return;
			const line = el( both ? 'label' : 'p' ), text = el( 'span', name );
			text.append( el( 'small', group.map( one => NAMES[ one ] ).join( ', ' ) ) );
			line.append( text );
			if ( both ) {
				const box = el( 'input', '', { type: 'checkbox', checked: group.every( one => before[ one ] ) } );
				box.addEventListener( 'change', () => { some.hidden = picks.every( p => p.box.checked ) || ! picks.some( p => p.box.checked ); lift( card ); } );
				picks.push( { box, group } );
				line.append( box );
			}
			rest.append( line );
		} );
		const far = el( 'p', words.far + ' ', { className: 'far' } );
		if ( data.policy ) far.append( el( 'a', words.read, { href: data.policy } ) );
		rest.append( far );
		const pair = el( 'div', '', { className: 'pair' } ), no = el( 'button', words.no, { type: 'button' } ), yes = el( 'button', words.yes, { type: 'button' } );
		pair.append( no, yes );
		card.append( el( 'p', words[ both ? 'both' : shown.length ? 'ads' : 'count' ] ), more, rest, pair, some );
		more.addEventListener( 'click', () => {
			rest.hidden = ! rest.hidden;
			more.setAttribute( 'aria-expanded', String( ! rest.hidden ) );
			some.hidden = rest.hidden || ! both || picks.every( p => p.box.checked ) || ! picks.some( p => p.box.checked );
			lift( card );
		} );
		no.addEventListener( 'click', () => answer( [] ) );
		yes.addEventListener( 'click', () => answer( ASKED ) );
		some.addEventListener( 'click', () => answer( picks.filter( p => p.box.checked ).flatMap( p => p.group ) ) );
		tones( card );
		document.body.append( card );
		lift( card );
		// What is at the bottom of the screen comes, goes and grows on its own.
		timer = setInterval( () => lift( card ), 400 );
	}

	function answer( yes ) {
		clearInterval( timer );
		card.remove();
		card = null;
		if ( data.look ) return;
		const before = said();
		keep( yes );
		if ( ASKED.some( name => before[ name ] && ! yes.includes( name ) ) ) {
			// What is already running cannot be called back on this page; the next one starts without it.
			sweep();
			const url = new URL( location.href );
			url.searchParams.delete( 'cerez' );
			location.replace( url );
			return;
		}
		start( said() );
	}

	/** The way back to the question must be there where the footer is hidden too: at the end of the first page. */
	function link() {
		const all = [ ...document.querySelectorAll( '[data-codela-cerez]' ) ];
		if ( all.some( one => one.offsetParent ) || ! document.body.classList.contains( 'home' ) || data.look ) return;
		const alt = el( 'a', words.name, { href: '?cerez=goster', className: 'codela-cerez-alt' } );
		alt.dataset.codelaCerez = '';
		if ( ! document.getElementById( 'codela-cerez-style' ) ) document.head.append( el( 'style', style, { id: 'codela-cerez-style' } ) );
		( document.querySelector( 'main' ) || document.body ).append( alt );
	}

	document.addEventListener( 'click', event => {
		if ( ! event.target.closest?.( '[data-codela-cerez]' ) || event.metaKey || event.ctrlKey ) return;
		event.preventDefault();
		event.stopPropagation();
		ask();
	}, true );

	const known = said();
	start( known );
	if ( data.open || ! data.look && ASKED.some( name => ! ( name in known ) ) ) ask();
	link();
} )();
