/**
 * The storefront's bottom menu, for the store app.
 *
 * Same behaviour as the theme's dock-controller.js (Codela Storefront 0.1.467):
 * it slides away while reading down, returns on the way up or from its handle,
 * and a held finger can glide between the tabs. The theme's dialog relocation is
 * not needed here; choosing a tab calls `go` instead of loading a document.
 */
export function createDock( dock, { go, current } ) {
	const REST_MS = 650, HIDE_PX = 44, SHOW_PX = 28, HOLD_MS = 240;
	const tabs = () => [ ...dock.querySelectorAll( '.sf-dock-item' ) ];
	const handle = dock.querySelector( '.sf-dock-handle' );
	let changedAt = 0, pending = null, frame = 0, press = null, blockUntil = 0;
	let last = { y: window.scrollY, distance: 0 };

	function cancelPending() {
		if ( pending ) clearTimeout( pending.timer );
		pending = null;
	}
	function setCollapsed( collapsed ) {
		cancelPending();
		if ( dock.hidden || dock.classList.contains( 'is-collapsed' ) === collapsed ) return;
		if ( collapsed && dock.contains( document.activeElement ) && document.activeElement.matches( ':focus-visible' ) ) return;
		dock.classList.toggle( 'is-collapsed', collapsed );
		changedAt = Date.now();
		handle.tabIndex = collapsed ? 0 : -1;
		handle.setAttribute( 'aria-hidden', String( ! collapsed ) );
		tabs().forEach( item => { item.inert = collapsed; } );
	}
	function requestCollapsed( collapsed ) {
		if ( dock.hidden || dock.classList.contains( 'is-collapsed' ) === collapsed || pending?.collapsed === collapsed ) return;
		const wait = REST_MS - ( Date.now() - changedAt );
		if ( wait <= 0 ) return setCollapsed( collapsed );
		cancelPending();
		pending = { collapsed, direction: collapsed ? 1 : -1, reverse: 0, timer: setTimeout( () => {
			pending = null;
			if ( ! dock.classList.contains( 'is-pressing' ) && ! dock.classList.contains( 'is-scrubbing' ) ) setCollapsed( collapsed );
		}, wait ) };
	}
	function onScroll() {
		frame = 0;
		if ( dock.hidden || window.innerWidth > 800 ) return;
		const max = Math.max( 0, document.scrollingElement.scrollHeight - innerHeight );
		const y = Math.max( 0, Math.min( max, window.scrollY ) ), delta = y - last.y;
		let distance = Math.sign( delta ) === Math.sign( last.distance ) ? last.distance + delta : delta;
		if ( pending ) {
			const along = delta * pending.direction;
			pending.reverse = along >= 0 ? 0 : pending.reverse - along;
			if ( pending.reverse >= 12 ) cancelPending();
		}
		if ( press ) {
			cancelPending(); distance = 0;
		} else if ( y < 24 ) {
			setCollapsed( false ); distance = 0;
		} else if ( ! pending && ( distance >= HIDE_PX || distance <= -SHOW_PX ) ) {
			requestCollapsed( distance > 0 ); distance = 0;
		}
		last = { y, distance };
	}

	/** Mark the open page's tab; none when the page is not in the menu. */
	function mark() {
		const view = current();
		let index = -1;
		tabs().forEach( ( item, i ) => {
			const active = item.dataset.dockView === view;
			if ( active ) index = i;
			item.classList.toggle( 'is-active', active );
			active ? item.setAttribute( 'aria-current', 'page' ) : item.removeAttribute( 'aria-current' );
		} );
		if ( index >= 0 ) dock.style.setProperty( '--sf-dock-index', index );
		dock.classList.toggle( 'has-selection', index >= 0 );
	}
	function candidate( x, y ) {
		const r = dock.getBoundingClientRect(), list = tabs();
		if ( x < r.left - 16 || x > r.right + 16 || y < r.top - 26 || y > r.bottom + 26 ) return null;
		return list[ Math.max( 0, Math.min( list.length - 1, Math.floor( ( x - r.left ) / r.width * list.length ) ) ) ];
	}
	function stop( restore = true ) {
		if ( press?.timer ) clearTimeout( press.timer );
		press = null;
		dock.classList.remove( 'is-scrubbing', 'is-pressing' );
		tabs().forEach( item => item.classList.remove( 'is-pressed', 'is-preview' ) );
		if ( restore ) mark();
	}
	function preview( item, x ) {
		const list = tabs();
		list.forEach( el => el.classList.toggle( 'is-preview', el === item ) );
		press.choice = item;
		if ( item ) {
			const r = dock.getBoundingClientRect();
			dock.style.setProperty( '--sf-dock-index', x === undefined ? list.indexOf( item ) : Math.max( 0, Math.min( list.length - 1, ( x - r.left ) / r.width * list.length - .5 ) ) );
		}
		dock.classList.toggle( 'has-selection', !! item );
	}
	function scrub() {
		if ( ! press || press.dragging ) return;
		press.dragging = true;
		if ( press.pointer ) dock.setPointerCapture( press.id );
		dock.classList.add( 'is-scrubbing' );
		press.item.classList.remove( 'is-pressed' );
		preview( press.choice, press.lastX );
	}
	function begin( item, x, y, id, pointer = false ) {
		blockUntil = 0;
		if ( ! item || dock.classList.contains( 'is-collapsed' ) ) return;
		stop();
		dock.classList.add( 'is-pressing' );
		press = { id, item, choice: item, x, y, lastX: x, dragging: false, pointer, timer: setTimeout( () => { if ( press?.id === id ) scrub(); }, HOLD_MS ) };
		item.classList.add( 'is-pressed' );
		preview( item );
	}
	function move( event, x, y, id ) {
		if ( ! press || press.id !== id ) return;
		press.lastX = x;
		const dx = Math.abs( x - press.x ), dy = Math.abs( y - press.y );
		if ( ! press.dragging && dy > 18 && dy > dx ) return stop();
		if ( ! press.dragging && dx > 9 ) scrub();
		if ( press.dragging ) {
			if ( event.cancelable ) event.preventDefault();
			preview( candidate( x, y ), x );
		}
	}
	function finish( event, x, y, id ) {
		if ( ! press || press.id !== id ) return;
		// A plain tap is left to the browser's own click.
		if ( ! press.dragging ) return stop( candidate( x, y ) !== press.item );
		if ( event.cancelable ) event.preventDefault();
		const item = candidate( x, y );
		stop( ! item );
		blockUntil = Date.now() + 700;
		if ( item ) {
			dock.style.setProperty( '--sf-dock-index', tabs().indexOf( item ) );
			go( item.dataset.dockView );
		}
	}
	const touch = ( event, fn ) => {
		const t = [ ...event.changedTouches ].find( x => x.identifier === press?.id );
		if ( t ) fn( event, t.clientX, t.clientY, t.identifier );
	};
	dock.addEventListener( 'touchstart', event => {
		if ( event.touches.length !== 1 ) return stop();
		const t = event.changedTouches[ 0 ];
		begin( event.target.closest( '.sf-dock-item' ), t.clientX, t.clientY, t.identifier );
	}, { passive: true } );
	dock.addEventListener( 'touchmove', event => touch( event, move ), { passive: false } );
	dock.addEventListener( 'touchend', event => touch( event, finish ), { passive: false } );
	dock.addEventListener( 'touchcancel', () => stop() );
	dock.addEventListener( 'pointerdown', event => {
		if ( event.pointerType === 'touch' || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey ) return;
		begin( event.target.closest( '.sf-dock-item' ), event.clientX, event.clientY, event.pointerId, true );
	} );
	dock.addEventListener( 'pointermove', event => { if ( event.pointerType !== 'touch' ) move( event, event.clientX, event.clientY, event.pointerId ); } );
	dock.addEventListener( 'pointerup', event => { if ( event.pointerType !== 'touch' ) finish( event, event.clientX, event.clientY, event.pointerId ); } );
	for ( const name of [ 'pointercancel', 'lostpointercapture' ] ) {
		dock.addEventListener( name, event => { if ( event.pointerType !== 'touch' && press?.pointer && event.pointerId === press.id ) stop(); } );
	}
	dock.addEventListener( 'contextmenu', event => { if ( press ) event.preventDefault(); } );
	dock.addEventListener( 'click', event => {
		if ( event.detail !== 0 && Date.now() < blockUntil ) {
			event.preventDefault(); event.stopImmediatePropagation(); blockUntil = 0;
		}
	}, true );
	handle.addEventListener( 'click', () => setCollapsed( false ) );
	window.addEventListener( 'blur', () => stop() );
	window.addEventListener( 'scroll', () => { frame ||= requestAnimationFrame( onScroll ); }, { passive: true } );

	return {
		mark,
		/** The page was put back where it was: that jump is not reading. */
		settle() { last = { y: window.scrollY, distance: 0 }; },
		/** A new page starts with the menu in view and its own scroll position. */
		reset( hidden ) {
			dock.hidden = hidden;
			setCollapsed( false );
			last = { y: window.scrollY, distance: 0 };
			mark();
		},
	};
}
