( function () {
	'use strict';

	var accountContent = document.querySelector( '.woocommerce-MyAccount-content' );
	var accountConfig = window.codelaMyAccount || {};
	var actionsModal = null;
	var activeActionsMenu = null;
	var previousActionsFocus = null;
	var modalHideTimer = null;
	var mobileActionsQuery = window.matchMedia( '(max-width: 767px)' );
	var rows = [];
	var startNavigationFeedback = function () {};
	var waitForNavigationFeedback = function () { return Promise.resolve(); };
	var prepareNavigationFeedbackSwap = function () { return false; };
	var finishNavigationFeedback = function () {};

	function clearFullscreenPending() {
		if ( window.codelaAccountFsPendingTimer ) {
			window.clearTimeout( window.codelaAccountFsPendingTimer );
			window.codelaAccountFsPendingTimer = 0;
		}
		document.documentElement.classList.remove( 'cdl-account-fs-pending' );
	}

	if ( ! accountContent ) {
		clearFullscreenPending();
		return;
	}

	/**
	 * Mobile fullscreen (progressive enhancement). A fixed fullscreen overlay is
	 * neutralized when a theme wrapper establishes a containing block (transform,
	 * filter, backdrop-filter, contain), which sizes/positions the shell against
	 * that ancestor — so it collapses or the page scrolls behind it. Moving the
	 * shell to be a direct child of <body> escapes any such wrapper, so
	 * position:fixed resolves against the viewport on every theme. It is put back
	 * in its original place above the mobile breakpoint. If this never runs, CSS
	 * keeps the account in normal, scrollable flow — the feature degrades, it
	 * never breaks scrolling.
	 *
	 * @return {void}
	 */
	( function accountMobileFullscreen() {
		var nav = document.querySelector( '.cdl-account-navigation' );
		var shell = null;
		var candidate = nav;

		/*
		 * Themes may wrap navigation and content in separate WooCommerce nodes.
		 * Walk upwards until we find the exact shell that owns both surfaces; moving
		 * a navigation-only wrapper would leave the endpoint content behind.
		 */
		while ( candidate && candidate !== document.body ) {
			if (
				candidate.matches &&
				candidate.matches( '.woocommerce' ) &&
				candidate.contains( accountContent )
			) {
				shell = candidate;
				break;
			}
			candidate = candidate.parentElement;
		}

		if ( ! shell ) {
			candidate = accountContent.closest( '.woocommerce' );
			if ( candidate && ( ! nav || candidate.contains( nav ) ) ) {
				shell = candidate;
			}
		}

		if ( ! shell || ! shell.contains( accountContent ) ) {
			document.body.classList.add( 'cdl-account-shell-flow-fallback' );
			clearFullscreenPending();
			return;
		}

		var query       = window.matchMedia( '(max-width: 767px)' );
		var placeholder = null;
		var verificationFrame = 0;
		var verificationTimer = 0;
		var fullscreenActive = false;
		var fullscreenRejected = false;
		var backgroundState = [];

		function isolateBackground() {
			backgroundState = [];
			Array.prototype.forEach.call( document.body.children, function ( element ) {
				var tagName = String( element.tagName || '' ).toLowerCase();

				if (
					element === shell ||
					element.id === 'wpadminbar' ||
					/^(script|style|link|noscript)$/.test( tagName ) ||
					element.classList.contains( 'cdl-account-actions-modal' )
				) {
					return;
				}

				backgroundState.push( {
					element: element,
					inert: element.hasAttribute( 'inert' ),
					ariaHidden: element.getAttribute( 'aria-hidden' )
				} );
				element.setAttribute( 'inert', '' );
				element.setAttribute( 'aria-hidden', 'true' );
			} );
		}

		function restoreBackground() {
			backgroundState.forEach( function ( state ) {
				if ( ! state.element || ! state.element.isConnected ) {
					return;
				}
				if ( ! state.inert ) {
					state.element.removeAttribute( 'inert' );
				}
				if ( state.ariaHidden === null ) {
					state.element.removeAttribute( 'aria-hidden' );
				} else {
					state.element.setAttribute( 'aria-hidden', state.ariaHidden );
				}
			} );
			backgroundState = [];
		}

		function clearVerification() {
			if ( verificationFrame ) {
				window.cancelAnimationFrame( verificationFrame );
				verificationFrame = 0;
			}
			if ( verificationTimer ) {
				window.clearTimeout( verificationTimer );
				verificationTimer = 0;
			}
		}

		function shellCanOwnScroll() {
			var style = window.getComputedStyle( shell );
			var rect = shell.getBoundingClientRect();
			var overflowReady = /^(auto|scroll|overlay)$/.test( style.overflowY );
			var contentFits = shell.scrollHeight <= shell.clientHeight + 1;

			return style.position === 'fixed' &&
				rect.width > 0 &&
				rect.height > 0 &&
				( overflowReady || contentFits );
		}

		function rejectFullscreen() {
			fullscreenRejected = true;
			disable();
			document.body.classList.add( 'cdl-account-shell-flow-fallback' );
			clearFullscreenPending();
		}

		function verifyFullscreen() {
			if ( ! fullscreenActive || ! query.matches ) {
				return;
			}

			if ( ! shellCanOwnScroll() ) {
				rejectFullscreen();
				return;
			}

			clearFullscreenPending();
		}

		function scheduleVerification() {
			clearVerification();
			verificationFrame = window.requestAnimationFrame( function () {
				verificationFrame = window.requestAnimationFrame( function () {
					verificationFrame = 0;
					verifyFullscreen();
				} );
			} );
			verificationTimer = window.setTimeout( function () {
				verificationTimer = 0;
				verifyFullscreen();
			}, 600 );
		}

		function enable() {
			if ( fullscreenActive || fullscreenRejected ) {
				return;
			}

			/* A shell that is already a body child still needs the activation classes. */
			if ( shell.parentElement !== document.body ) {
				placeholder = document.createComment( 'cdl-account-shell' );
				shell.parentNode.insertBefore( placeholder, shell );
				document.body.appendChild( shell );
			}

			shell.classList.add( 'cdl-account-shell' );
			document.body.classList.remove( 'cdl-account-shell-flow-fallback' );
			document.documentElement.classList.add( 'cdl-account-fs' );
			document.body.classList.add( 'cdl-account-shell-fs' );
			isolateBackground();
			fullscreenActive = true;
			scheduleVerification();
		}

		function disable() {
			clearVerification();
			fullscreenActive = false;
			restoreBackground();
			if ( placeholder && placeholder.parentNode ) {
				placeholder.parentNode.insertBefore( shell, placeholder );
				placeholder.parentNode.removeChild( placeholder );
				placeholder = null;
			}
			shell.classList.remove( 'cdl-account-shell' );
			document.documentElement.classList.remove( 'cdl-account-fs' );
			document.body.classList.remove( 'cdl-account-shell-fs' );
		}

		function sync() {
			if ( query.matches ) {
				enable();
			} else {
				fullscreenRejected = false;
				document.body.classList.remove( 'cdl-account-shell-flow-fallback' );
				disable();
				clearFullscreenPending();
			}
		}

		sync();
		if ( query.addEventListener ) {
			query.addEventListener( 'change', sync );
		} else if ( query.addListener ) {
			query.addListener( sync );
		}

		window.addEventListener( 'resize', function () {
			if ( fullscreenActive ) {
				scheduleVerification();
			}
		} );
		/* Preserve the active portal in bfcache so history restores cannot flash. */
		window.addEventListener( 'pageshow', sync );
	}() );

	/**
	 * View-shaped navigation feedback, adapted from the settings SPA.
	 *
	 * Fast responses swap immediately. A request that takes longer than 140ms
	 * replaces the outgoing view with a restrained account skeleton, and once
	 * visible the skeleton remains briefly so it never flashes.
	 */
	( function accountNavFeedback() {
		var activeKey = '';
		var overlay = null;
		var overlayShell = null;
		var statusRegion = null;
		var suppressedElements = [];
		var showTimer = 0;
		var unlockTimer = 0;
		var shownAt = 0;
		var skeletonDelay = 140;
		var skeletonMinimumVisible = 220;

		function accountShell() {
			var nav = document.querySelector( '.cdl-account-navigation' );
			var candidate = nav;

			while ( candidate && candidate !== document.body ) {
				if (
					candidate.matches
					&& candidate.matches( '.woocommerce' )
					&& candidate.contains( accountContent )
				) {
					return candidate;
				}
				candidate = candidate.parentElement;
			}

			candidate = accountContent ? accountContent.closest( '.woocommerce' ) : null;
			return candidate && ( ! nav || candidate.contains( nav ) ) ? candidate : null;
		}

		function endpointForLink( link ) {
			var item = link ? link.closest( 'li[class*="woocommerce-MyAccount-navigation-link--"]' ) : null;
			var endpoint = '';
			if ( ! item ) {
				return endpoint;
			}

			Array.prototype.some.call( item.classList, function ( className ) {
				var prefix = 'woocommerce-MyAccount-navigation-link--';
				if ( 0 === className.indexOf( prefix ) ) {
					endpoint = className.slice( prefix.length );
					return true;
				}
				return false;
			} );
			return endpoint;
		}

		function feedbackKey( descriptor ) {
			if ( descriptor && descriptor.href ) {
				return String( descriptor.href );
			}
			return String( descriptor || window.location.href );
		}

		function feedbackEndpoint( descriptor ) {
			var endpoint = descriptor && descriptor.endpoint ? String( descriptor.endpoint ) : '';
			return endpoint.replace( /[^a-z0-9_-]/gi, '' ) || 'generic';
		}

		function buildSkeleton( endpoint ) {
			var element = document.createElement( 'div' );
			var menuRows = '';
			var contentRows = '';
			var index;

			for ( index = 0; index < 6; index += 1 ) {
				menuRows += '<div class="cdl-account-skeleton__menu-row"><span class="cdl-account-skeleton__icon"></span><span class="cdl-account-skeleton__line cdl-account-skeleton__line--menu"></span></div>';
			}
			for ( index = 0; index < 4; index += 1 ) {
				contentRows += '<div class="cdl-account-skeleton__content-row"><span class="cdl-account-skeleton__row-copy"><span class="cdl-account-skeleton__line cdl-account-skeleton__line--label"></span><span class="cdl-account-skeleton__line cdl-account-skeleton__line--copy"></span></span><span class="cdl-account-skeleton__line cdl-account-skeleton__line--value"></span></div>';
			}

			element.className = 'cdl-account-route-skeleton cdl-account-route-skeleton--' + endpoint;
			element.setAttribute( 'aria-hidden', 'true' );
			element.setAttribute( 'role', 'presentation' );
			element.innerHTML = '<div class="cdl-account-skeleton__layout">'
				+ '<aside class="cdl-account-skeleton__sidebar">'
				+ '<div class="cdl-account-skeleton__profile"><span class="cdl-account-skeleton__avatar"></span><span class="cdl-account-skeleton__profile-copy"><span class="cdl-account-skeleton__line cdl-account-skeleton__line--name"></span><span class="cdl-account-skeleton__line cdl-account-skeleton__line--email"></span></span></div>'
				+ '<div class="cdl-account-skeleton__menu">' + menuRows + '</div>'
				+ '</aside>'
				+ '<section class="cdl-account-skeleton__main">'
				+ '<div class="cdl-account-skeleton__heading"><span class="cdl-account-skeleton__line cdl-account-skeleton__line--title"></span><span class="cdl-account-skeleton__line cdl-account-skeleton__line--intro"></span></div>'
				+ '<div class="cdl-account-skeleton__content">' + contentRows + '</div>'
				+ '</section>'
				+ '</div>';
			return element;
		}

		function clearTimers() {
			if ( showTimer ) {
				window.clearTimeout( showTimer );
				showTimer = 0;
			}
			if ( unlockTimer ) {
				window.clearTimeout( unlockTimer );
				unlockTimer = 0;
			}
		}

		function restoreSuppressedElements() {
			suppressedElements.forEach( function ( state ) {
				if ( ! state.element ) {
					return;
				}
				if ( state.hadInert ) {
					state.element.setAttribute( 'inert', state.inertValue );
				} else {
					state.element.removeAttribute( 'inert' );
				}
				if ( state.hadAriaHidden ) {
					state.element.setAttribute( 'aria-hidden', state.ariaHiddenValue );
				} else {
					state.element.removeAttribute( 'aria-hidden' );
				}
			} );
			suppressedElements = [];
		}

		function suppressElement( element ) {
			if ( ! element || element === overlay ) {
				return;
			}
			suppressedElements.push( {
				element: element,
				hadInert: element.hasAttribute( 'inert' ),
				inertValue: element.getAttribute( 'inert' ) || '',
				hadAriaHidden: element.hasAttribute( 'aria-hidden' ),
				ariaHiddenValue: element.getAttribute( 'aria-hidden' ) || ''
			} );
			element.setAttribute( 'inert', '' );
			element.setAttribute( 'aria-hidden', 'true' );
		}

		function suppressCoveredContent( shell ) {
			var covered;

			restoreSuppressedElements();
			covered = mobileActionsQuery.matches
				? Array.prototype.filter.call( shell.children, function ( child ) {
					return child !== overlay;
				} )
				: [ shell.querySelector( '.woocommerce-MyAccount-content' ) ];
			covered.forEach( suppressElement );

			if (
				document.activeElement
				&& covered.some( function ( element ) {
					return element && element.contains( document.activeElement );
				} )
				&& 'function' === typeof document.activeElement.blur
			) {
				document.activeElement.blur();
			}
		}

		function announceLoading() {
			statusRegion = document.createElement( 'div' );
			statusRegion.className = 'screen-reader-text cdl-account-loading-status';
			statusRegion.setAttribute( 'role', 'status' );
			statusRegion.setAttribute( 'aria-live', 'polite' );
			statusRegion.setAttribute( 'aria-atomic', 'true' );
			statusRegion.textContent = accountConfig.loadingLabel || 'Loading\u2026';
			document.body.appendChild( statusRegion );
		}

		function removeSkeleton() {
			var hadOverlay = !! overlay;
			restoreSuppressedElements();
			if ( overlay && overlay.parentNode ) {
				overlay.parentNode.removeChild( overlay );
			}
			if ( overlayShell ) {
				overlayShell.classList.remove( 'cdl-account-feedback-shell' );
			}
			if ( statusRegion && statusRegion.parentNode ) {
				statusRegion.parentNode.removeChild( statusRegion );
			}
			overlay = null;
			overlayShell = null;
			statusRegion = null;
			shownAt = 0;
			return hadOverlay;
		}

		function show( descriptor, key ) {
			var shell;
			if ( key !== activeKey || overlay ) {
				return;
			}
			shell = accountShell();
			if ( ! shell ) {
				return;
			}

			overlay = buildSkeleton( feedbackEndpoint( descriptor ) );
			overlayShell = shell;
			shownAt = Date.now();
			shell.classList.add( 'cdl-account-feedback-shell' );
			shell.appendChild( overlay );
			suppressCoveredContent( shell );
			announceLoading();
		}

		function start( descriptor ) {
			var key = feedbackKey( descriptor );
			if ( activeKey === key && ( showTimer || overlay ) ) {
				return;
			}

			clearTimers();
			removeSkeleton();
			activeKey = key;
			document.body.classList.add( 'cdl-account-navigating' );
			showTimer = window.setTimeout( function () {
				showTimer = 0;
				show( descriptor, key );
			}, skeletonDelay );
			unlockTimer = window.setTimeout( function () {
				if ( key === activeKey ) {
					finish();
				}
			}, 15000 );
		}

		function wait( descriptor ) {
			var key = feedbackKey( descriptor );
			var remaining;

			if ( key !== activeKey ) {
				return Promise.resolve();
			}
			if ( showTimer ) {
				window.clearTimeout( showTimer );
				showTimer = 0;
			}
			if ( ! overlay || ! shownAt ) {
				return Promise.resolve();
			}

			remaining = skeletonMinimumVisible - ( Date.now() - shownAt );
			return remaining > 0
				? new Promise( function ( resolve ) { window.setTimeout( resolve, remaining ); } )
				: Promise.resolve();
		}

		function finish() {
			clearTimers();
			removeSkeleton();
			activeKey = '';
			document.body.classList.remove( 'cdl-account-navigating', 'cdl-account-route-loading' );
			var shell = accountShell();
			if ( shell ) {
				shell.removeAttribute( 'aria-busy' );
			}
		}

		startNavigationFeedback = start;
		waitForNavigationFeedback = wait;
		/* Remove the temporary skeleton in the same task as the route swap. When
		   View Transitions are supported this happens before the old snapshot, so
		   the animation captures the real outgoing surface instead of the loader. */
		prepareNavigationFeedbackSwap = removeSkeleton;
		finishNavigationFeedback = finish;

		function isPlainLeftClick( event ) {
			return ! (
				event.defaultPrevented
				|| 0 !== event.button
				|| event.metaKey
				|| event.ctrlKey
				|| event.shiftKey
				|| event.altKey
			);
		}

		function isNavigable( link ) {
			if ( ! link || ! link.getAttribute( 'href' ) || link.hasAttribute( 'download' ) ) {
				return false;
			}
			if ( link.target && '_self' !== link.target ) {
				return false;
			}

			var url;
			try {
				url = new URL( link.href, window.location.href );
			} catch ( error ) {
				return false;
			}

			if ( url.origin !== window.location.origin || 0 === url.protocol.indexOf( 'javascript' ) ) {
				return false;
			}

			// Ignore in-page anchors that do not leave the current document.
			if (
				url.pathname === window.location.pathname
				&& url.search === window.location.search
				&& '' !== url.hash
			) {
				return false;
			}

			return url.href !== window.location.href;
		}

		document.addEventListener( 'click', function ( event ) {
			if ( ! isPlainLeftClick( event ) ) {
				return;
			}
			var target = event.target;
			if ( ! target || 'function' !== typeof target.closest ) {
				return;
			}
			var link = target.closest( 'a[href]' );
			var endpoint = endpointForLink( link );
			if ( endpoint && isNavigable( link ) ) {
				var descriptor = {
					endpoint: endpoint,
					href: link.href
				};
				/* Let the AJAX router and third-party click handlers run first. Safe
				   routes start feedback themselves; cancelled/download actions do not
				   leave a skeleton behind. */
				window.setTimeout( function () {
					if ( ! event.defaultPrevented ) {
						start( descriptor );
					}
				}, 0 );
			}
		} );

		// Restoring from the back/forward cache re-runs no navigation, so clear.
		window.addEventListener( 'pageshow', function ( event ) {
			if ( event.persisted ) {
				finish();
			}
		} );
	}() );

	/**
	 * Return the existing primary link for an order or quote row.
	 *
	 * @param {Element} row Account table row.
	 * @return {HTMLAnchorElement|null}
	 */
	function getPrimaryLink( row ) {
		return row.querySelector( '.woocommerce-orders-table__cell-order-number a[href]' )
			|| row.querySelector( '.woocommerce-orders-table__cell-order-actions .button.view[href]' );
	}

	/**
	 * Return the localized WooCommerce actions heading for a table row.
	 *
	 * @param {Element} actionCell Actions cell.
	 * @return {string}
	 */
	function getActionsLabel( actionCell ) {
		var table = actionCell.closest( 'table.woocommerce-orders-table' );
		var heading = table
			? table.querySelector( '.woocommerce-orders-table__header-order-actions' )
			: null;
		var label = heading ? heading.textContent.replace( /\s+/g, ' ' ).trim() : '';

		return accountConfig.actionsLabel || label || actionCell.getAttribute( 'data-title' ) || '';
	}

	/**
	 * Build one action group so mobile can open it in a full-screen modal.
	 *
	 * @param {Element} row Account table row.
	 * @return {HTMLDivElement|null}
	 */
	function createActionsMenu( row ) {
		var actionCell = row.querySelector( '.woocommerce-orders-table__cell-order-actions' );
		var buttons;
		var menu;
		var toggle;
		var items;
		var label;

		if (
			! document.body.classList.contains( 'codela-account-orders-list' )
			|| ! actionCell
		) {
			return null;
		}

		menu = actionCell.querySelector( '.cdl-account-actions-menu' );
		if ( menu ) {
			return menu;
		}

		buttons = actionCell.querySelectorAll( ':scope > .button' );
		if ( ! buttons.length ) {
			return null;
		}

		label = getActionsLabel( actionCell );
		if ( ! label ) {
			return null;
		}

		menu = document.createElement( 'div' );
		menu.className = 'cdl-account-actions-menu';
		menu.setAttribute( 'data-actions-label', label );

		toggle = document.createElement( 'button' );
		toggle.type = 'button';
		toggle.className = 'cdl-account-actions-menu__toggle';
		toggle.textContent = label;
		toggle.setAttribute( 'aria-haspopup', 'dialog' );
		toggle.setAttribute( 'aria-expanded', 'false' );

		items = document.createElement( 'div' );
		items.className = 'cdl-account-actions-menu__items';

		Array.prototype.forEach.call( buttons, function ( button ) {
			items.appendChild( button );
		} );

		menu.appendChild( toggle );
		menu.appendChild( items );
		actionCell.appendChild( menu );

		toggle.addEventListener( 'click', function () {
			openActionsModal( menu );
		} );

		return menu;
	}

	/**
	 * Build the shared account actions modal once.
	 *
	 * @return {HTMLElement}
	 */
	function ensureActionsModal() {
		var card;
		var header;
		var titleGroup;
		var title;
		var description;
		var close;
		var body;

		if ( actionsModal ) {
			return actionsModal;
		}

		actionsModal = document.createElement( 'div' );
		actionsModal.className = 'cdl-account-actions-modal';
		actionsModal.hidden = true;
		actionsModal.setAttribute( 'aria-hidden', 'true' );

		card = document.createElement( 'div' );
		card.className = 'cdl-account-actions-modal__card';
		card.setAttribute( 'role', 'dialog' );
		card.setAttribute( 'aria-modal', 'true' );
		card.setAttribute( 'aria-labelledby', 'cdl-account-actions-modal-title' );

		header = document.createElement( 'div' );
		header.className = 'cdl-account-actions-modal__header';

		titleGroup = document.createElement( 'div' );
		titleGroup.className = 'cdl-account-actions-modal__title-group';

		title = document.createElement( 'h2' );
		title.id = 'cdl-account-actions-modal-title';
		title.className = 'cdl-account-actions-modal__title';

		description = document.createElement( 'span' );
		description.className = 'cdl-account-actions-modal__description';

		close = document.createElement( 'button' );
		close.type = 'button';
		close.className = 'cdl-account-actions-modal__close';
		close.setAttribute( 'aria-label', accountConfig.closeLabel || 'Close' );
		close.textContent = '\u00d7';

		body = document.createElement( 'div' );
		body.className = 'cdl-account-actions-modal__body';

		titleGroup.appendChild( title );
		titleGroup.appendChild( description );
		header.appendChild( titleGroup );
		header.appendChild( close );
		card.appendChild( header );
		card.appendChild( body );
		actionsModal.appendChild( card );
		document.body.appendChild( actionsModal );

		close.addEventListener( 'click', function () {
			closeActionsModal( true );
		} );

		actionsModal.addEventListener( 'click', function ( event ) {
			if ( event.target === actionsModal ) {
				closeActionsModal( true );
			}
		} );

		return actionsModal;
	}

	/**
	 * Open one row's actions inside the shared modal.
	 *
	 * @param {Element} menu Row action group.
	 * @return {void}
	 */
	function openActionsModal( menu ) {
		var modal;
		var items;
		var toggle;
		var row;
		var orderLink;
		var title;
		var description;
		var modalBody;
		var close;

		if ( activeActionsMenu ) {
			closeActionsModal( false );
		}

		modal = ensureActionsModal();
		items = menu.querySelector( '.cdl-account-actions-menu__items' );
		toggle = menu.querySelector( '.cdl-account-actions-menu__toggle' );
		row = menu.closest( 'tr' );
		orderLink = row
			? row.querySelector( '.woocommerce-orders-table__cell-order-number a' )
			: null;
		title = modal.querySelector( '.cdl-account-actions-modal__title' );
		description = modal.querySelector( '.cdl-account-actions-modal__description' );
		modalBody = modal.querySelector( '.cdl-account-actions-modal__body' );
		close = modal.querySelector( '.cdl-account-actions-modal__close' );

		if ( ! items || ! toggle || ! title || ! description || ! modalBody ) {
			return;
		}

		if ( modalHideTimer ) {
			window.clearTimeout( modalHideTimer );
			modalHideTimer = null;
		}

		activeActionsMenu = menu;
		previousActionsFocus = document.activeElement;
		title.textContent = menu.getAttribute( 'data-actions-label' ) || accountConfig.actionsLabel || '';
		description.textContent = orderLink
			? orderLink.textContent.replace( /\s+/g, ' ' ).trim()
			: '';
		modalBody.appendChild( items );
		toggle.setAttribute( 'aria-expanded', 'true' );
		modal.hidden = false;
		modal.setAttribute( 'aria-hidden', 'false' );
		document.body.classList.add( 'codela-account-actions-modal-open' );

		window.requestAnimationFrame( function () {
			modal.classList.add( 'is-open' );
		} );

		if ( close ) {
			close.focus();
		}
	}

	/**
	 * Close the shared actions modal and return buttons to their table cell.
	 *
	 * @param {boolean} restoreFocus Return focus to the opener.
	 * @return {void}
	 */
	function closeActionsModal( restoreFocus ) {
		var menu = activeActionsMenu;
		var modal = actionsModal;
		var items;
		var toggle;
		var focusTarget = previousActionsFocus;

		if ( ! menu || ! modal ) {
			return;
		}

		items = modal.querySelector( '.cdl-account-actions-menu__items' );
		toggle = menu.querySelector( '.cdl-account-actions-menu__toggle' );

		modal.classList.remove( 'is-open' );
		modal.setAttribute( 'aria-hidden', 'true' );
		document.body.classList.remove( 'codela-account-actions-modal-open' );

		if ( items ) {
			menu.appendChild( items );
		}

		if ( toggle ) {
			toggle.setAttribute( 'aria-expanded', 'false' );
		}

		activeActionsMenu = null;
		previousActionsFocus = null;
		modalHideTimer = window.setTimeout( function () {
			modal.hidden = true;
			modalHideTimer = null;
		}, 200 );

		if ( restoreFocus && focusTarget && 'function' === typeof focusTarget.focus ) {
			focusTarget.focus();
		}
	}

	/**
	 * Close an open modal when leaving the mobile breakpoint.
	 *
	 * @param {MediaQueryListEvent|MediaQueryList} query Viewport query.
	 * @return {void}
	 */
	function syncActionsMenus( query ) {
		if ( ! query.matches && activeActionsMenu ) {
			closeActionsModal( false );
		}
	}

	/**
	 * Ensure compact actions retain a localized accessible name and tooltip.
	 *
	 * @param {Element} row Account table row.
	 * @return {void}
	 */
	function enhanceRow( row ) {
		var primaryLink = getPrimaryLink( row );
		var iconActions = row.querySelectorAll(
			'.woocommerce-orders-table__cell-order-actions .button.view,'
			+ '.woocommerce-orders-table__cell-order-actions .button.eft_notify,'
			+ '.woocommerce-orders-table__cell-order-actions .button.eft-notify'
		);

		if ( primaryLink ) {
			row.classList.add( 'cdl-account-order-row--linked' );
		}

		Array.prototype.forEach.call( iconActions, function ( action ) {
			var visibleLabel = action.textContent.replace( /\s+/g, ' ' ).trim();
			var accessibleLabel = action.getAttribute( 'aria-label' ) || visibleLabel;

			if ( accessibleLabel && ! action.hasAttribute( 'aria-label' ) ) {
				action.setAttribute( 'aria-label', accessibleLabel );
			}

			if ( visibleLabel && ! action.hasAttribute( 'title' ) ) {
				action.setAttribute( 'title', visibleLabel );
			}
		} );

		createActionsMenu( row );
	}

	/**
	 * Hydrate the account behaviors that belong to the current endpoint fragment.
	 * The AJAX router calls this after replacing the navigation/content pair.
	 *
	 * @return {void}
	 */
	function hydrateAccountFragment() {
		accountContent = document.querySelector( '.woocommerce-MyAccount-content' );
		rows = accountContent
			? accountContent.querySelectorAll( 'table.woocommerce-orders-table tbody tr' )
			: [];

		Array.prototype.forEach.call( rows, enhanceRow );
		syncActionsMenus( mobileActionsQuery );
		initCloseButtons();

		document.dispatchEvent( new CustomEvent( 'codela:account:load', {
			detail: {
				content: accountContent
			}
		} ) );
	}

	if ( 'function' === typeof mobileActionsQuery.addEventListener ) {
		mobileActionsQuery.addEventListener( 'change', syncActionsMenus );
	} else if ( 'function' === typeof mobileActionsQuery.addListener ) {
		mobileActionsQuery.addListener( syncActionsMenus );
	}

	document.addEventListener( 'keydown', function ( event ) {
		var focusable;
		var firstFocusable;
		var lastFocusable;

		if ( 'Tab' === event.key && activeActionsMenu && actionsModal ) {
			focusable = actionsModal.querySelectorAll(
				'a[href], button:not([disabled]), [tabindex]:not([tabindex="-1"])'
			);

			if ( focusable.length ) {
				firstFocusable = focusable[0];
				lastFocusable = focusable[ focusable.length - 1 ];

				if ( event.shiftKey && document.activeElement === firstFocusable ) {
					event.preventDefault();
					lastFocusable.focus();
				} else if ( ! event.shiftKey && document.activeElement === lastFocusable ) {
					event.preventDefault();
					firstFocusable.focus();
				}
			}
		}

		if ( 'Escape' !== event.key ) {
			return;
		}

		if ( activeActionsMenu ) {
			event.preventDefault();
			closeActionsModal( true );
		}
	} );

	function initCloseButtons() {
		var buttons = document.querySelectorAll( '[data-cdl-close-account]' );
		if ( ! buttons.length ) {
			return;
		}

		var referrer   = document.referrer;
		var homeUrl    = accountConfig.homeUrl || '/';
		var accountUrl = accountConfig.accountUrl || '';
		var closeUrl   = homeUrl;

		if ( referrer && accountUrl ) {
			try {
				var refUrl      = new URL( referrer );
				var accountPath = new URL( accountUrl, window.location.origin ).pathname;
				if (
					refUrl.origin === window.location.origin &&
					refUrl.pathname.indexOf( accountPath ) !== 0
				) {
					closeUrl = referrer;
				}
			} catch ( e ) {}
		}

		Array.prototype.forEach.call( buttons, function ( button ) {
			button.setAttribute( 'href', closeUrl );
		} );
	}

	document.addEventListener( 'click', function ( event ) {
		var target;
		var row;
		var primaryLink;
		var selection;
		var liveContent = accountContent;

		if ( event.defaultPrevented || 0 !== event.button || event.altKey ) {
			return;
		}

		target = event.target;
		if ( ! target || 'function' !== typeof target.closest ) {
			return;
		}

		if ( target.closest( 'a, button, input, select, textarea, label, summary, details, [role="button"], [role="link"], [contenteditable="true"]' ) ) {
			return;
		}

		row = target.closest( 'table.woocommerce-orders-table tbody tr' );
		if ( ! row || ! liveContent || ! liveContent.contains( row ) ) {
			return;
		}

		selection = window.getSelection ? window.getSelection() : null;
		if ( selection && ! selection.isCollapsed ) {
			return;
		}

		primaryLink = getPrimaryLink( row );
		if ( ! primaryLink ) {
			return;
		}

		if ( event.ctrlKey || event.metaKey || event.shiftKey ) {
			window.open( primaryLink.href, '_blank', 'noopener' );
			return;
		}

		primaryLink.click();
	} );

	/**
	 * Progressive account router.
	 *
	 * Safe GET-only endpoints are fetched as normal WordPress documents so
	 * WooCommerce and third-party PHP hooks still render the source of truth.
	 * The exact account shell children are then swapped atomically, keeping the
	 * fullscreen portal, theme isolation and scroll owner alive. Endpoints with
	 * their own script lifecycle deliberately retain native navigation.
	 */
	( function accountFragmentRouter() {
		var configuredSafeEndpoints = Array.isArray( accountConfig.ajaxSafeEndpoints )
			? accountConfig.ajaxSafeEndpoints
			: [ 'dashboard', 'orders', 'downloads', 'quotes', 'communication-preferences' ];
		var safeEndpoints = {};
		var routeBodyClasses = [
			'codela-account-dashboard-home',
			'codela-account-orders-list',
			'codela-account-quotes-list',
			'codela-account-view-order'
		];
		var cacheLifetime = 45000;
		var cacheLimit = 6;
		var documentCache = new Map();
		var pendingRequests = new Map();
		var routeBases = [];
		var activeController = null;
		var activeRouteTarget = '';
		var navigationSequence = 0;
		var currentRouteUrl = canonicalUrl( window.location.href );
		var initialRouteState = window.history.state && window.history.state.cdlAccountRoute
			? window.history.state.cdlAccountRoute
			: {};
		var historyPosition = isFinite( Number( initialRouteState.position ) )
			? Number( initialRouteState.position )
			: 0;
		var routeScrollMemory = {};
		var scrollStateTimer = 0;
		var liveRegion = null;
		var initialShell = findAccountShell( document );
		var activeViewTransition = null;
		var activeMotionSequence = 0;

		configuredSafeEndpoints.forEach( function ( endpoint ) {
			endpoint = String( endpoint || '' ).trim();
			if ( endpoint ) {
				safeEndpoints[ endpoint ] = true;
			}
		} );

		if (
			! initialShell
			|| false === accountConfig.ajaxEnabled
			|| ! accountConfig.accountUrl
			|| ! window.fetch
			|| ! window.DOMParser
			|| ! window.history
			|| 'function' !== typeof window.history.pushState
		) {
			return;
		}

		try {
			if ( new URL( accountConfig.accountUrl, window.location.origin ).search ) {
				return;
			}
		} catch ( error ) {
			return;
		}

		function canonicalUrl( value ) {
			try {
				var url = new URL( value, window.location.href );
				url.hash = '';
				return url.href;
			} catch ( error ) {
				return '';
			}
		}

		function normalizedPath( value ) {
			var path = String( value || '/' ).replace( /\/{2,}/g, '/' );
			if ( path.length > 1 ) {
				path = path.replace( /\/+$/, '' );
			}
			return path || '/';
		}

		function findAccountShell( sourceDocument ) {
			var content = sourceDocument.querySelector( '.woocommerce-MyAccount-content' );
			var navigation = sourceDocument.querySelector( '.cdl-account-navigation' );
			var candidate = navigation;

			if ( ! content || ! navigation ) {
				return null;
			}

			while ( candidate && candidate !== sourceDocument.body ) {
				if (
					candidate.matches
					&& candidate.matches( '.woocommerce' )
					&& candidate.contains( content )
				) {
					return candidate;
				}
				candidate = candidate.parentElement;
			}

			candidate = content.closest( '.woocommerce' );
			return candidate && candidate.contains( navigation ) ? candidate : null;
		}

		function endpointFromItem( item ) {
			var endpoint = '';
			Array.prototype.some.call( item.classList || [], function ( className ) {
				var prefix = 'woocommerce-MyAccount-navigation-link--';
				if ( 0 === className.indexOf( prefix ) ) {
					endpoint = className.slice( prefix.length );
					return true;
				}
				return false;
			} );
			return endpoint;
		}

		function rebuildRouteBases() {
			var bases = [];
			var accountUrl;

			try {
				accountUrl = new URL( accountConfig.accountUrl, window.location.origin );
			} catch ( error ) {
				return;
			}

			if ( safeEndpoints.dashboard ) {
				bases.push( {
					endpoint: 'dashboard',
					path: normalizedPath( accountUrl.pathname )
				} );
			}

			Array.prototype.forEach.call(
				document.querySelectorAll( '.woocommerce-MyAccount-navigation li[class*="woocommerce-MyAccount-navigation-link--"]' ),
				function ( item ) {
					var endpoint = endpointFromItem( item );
					var link = item.querySelector( 'a[href]' );
					var url;

					if ( ! safeEndpoints[ endpoint ] || 'dashboard' === endpoint || ! link ) {
						return;
					}

					try {
						url = new URL( link.href, window.location.href );
					} catch ( error ) {
						return;
					}

					if ( url.origin !== window.location.origin ) {
						return;
					}

					if ( ! bases.some( function ( base ) { return base.endpoint === endpoint; } ) ) {
						bases.push( {
							endpoint: endpoint,
							path: normalizedPath( url.pathname )
						} );
					}
				}
			);

			bases.sort( function ( first, second ) {
				return second.path.length - first.path.length;
			} );
			routeBases = bases;
		}

		function routeForUrl( value ) {
			var url;
			var path;
			var match = null;

			try {
				url = new URL( value, window.location.href );
			} catch ( error ) {
				return null;
			}

			if (
				url.origin !== window.location.origin
				|| ! /^https?:$/.test( url.protocol )
				/* Query strings may contain GET mutations/nonces. Native navigation is
				   the safe default; list pagination uses WooCommerce path segments. */
				|| '' !== url.search
			) {
				return null;
			}

			path = normalizedPath( url.pathname );
			routeBases.some( function ( base ) {
				if ( 'dashboard' === base.endpoint ) {
					if ( path === base.path ) {
						match = base;
						return true;
					}
					return false;
				}

				if (
					path === base.path
					|| new RegExp( '^' + base.path.replace( /[.*+?^${}()|[\]\\]/g, '\\$&' ) + '/[0-9]+$' ).test( path )
				) {
					match = base;
					return true;
				}
				return false;
			} );

			if ( ! match ) {
				return null;
			}

			url.hash = '';
			return {
				endpoint: match.endpoint,
				href: url.href
			};
		}

		function routeForLink( link ) {
			var shell = findAccountShell( document );
			var linkUrl;

			if (
				! link
				|| ! shell
				|| ! shell.contains( link )
				|| ! link.getAttribute( 'href' )
				|| link.hasAttribute( 'download' )
				|| link.hasAttribute( 'data-cdl-no-ajax' )
				|| ( link.target && '_self' !== link.target )
				|| /(?:^|\s)external(?:\s|$)/i.test( link.rel || '' )
			) {
				return null;
			}

			try {
				linkUrl = new URL( link.href, window.location.href );
				if ( linkUrl.hash ) {
					return null;
				}
			} catch ( error ) {
				return null;
			}

			return routeForUrl( link.href );
		}

		function pruneCache() {
			var now = Date.now();
			documentCache.forEach( function ( entry, key ) {
				if ( ! entry || entry.expires <= now ) {
					documentCache.delete( key );
				}
			} );

			while ( documentCache.size > cacheLimit ) {
				documentCache.delete( documentCache.keys().next().value );
			}
		}

		function cachedDocument( key ) {
			var entry = documentCache.get( key );
			if ( ! entry || entry.expires <= Date.now() ) {
				documentCache.delete( key );
				return null;
			}
			documentCache.delete( key );
			documentCache.set( key, entry );
			return entry.document;
		}

		function parseAccountDocument( markup, responseUrl ) {
			var parsed = new DOMParser().parseFromString( markup, 'text/html' );
			var parsedShell = findAccountShell( parsed );

			if ( ! parsedShell || ! parsed.title ) {
				throw new Error( 'invalid-account-fragment' );
			}

			return {
				document: parsed,
				shell: parsedShell,
				title: parsed.title,
				url: canonicalUrl( responseUrl )
			};
		}

		function cacheInitialDocumentSnapshot() {
			var route = routeForUrl( currentRouteUrl );
			var snapshot;
			var snapshotShell;

			if ( ! route || documentCache.has( currentRouteUrl ) ) {
				return;
			}

			snapshot = new DOMParser().parseFromString(
				'<!doctype html>' + document.documentElement.outerHTML,
				'text/html'
			);
			snapshotShell = findAccountShell( snapshot );
			if ( ! snapshotShell ) {
				return;
			}

			documentCache.set( currentRouteUrl, {
				document: {
					document: snapshot,
					shell: snapshotShell,
					title: document.title,
					url: currentRouteUrl
				},
				expires: Date.now() + cacheLifetime
			} );
			pruneCache();
		}

		/**
		 * Preserve the rendered shell as live nodes before leaving a route.
		 *
		 * Serializing the first dashboard would discard direct event listeners added
		 * by WooCommerce hooks or third-party widgets. Detaching the actual children
		 * keeps those listeners and their local state intact for a short Back/Forward
		 * restore, while the cache still remains memory-only and bounded.
		 *
		 * @param {string}      key          Canonical route URL.
		 * @param {HTMLElement} currentShell Rendered account shell.
		 * @return {void}
		 */
		function cacheCurrentLiveShell( key, currentShell ) {
			var cacheEntry = documentCache.get( key );
			var parsed = cacheEntry && cacheEntry.document ? cacheEntry.document : null;
			var snapshot;
			var snapshotShell;
			var liveFragment;
			var child;
			var nextChild;

			if ( ! parsed || ! parsed.document || ! parsed.shell ) {
				snapshot = new DOMParser().parseFromString(
					'<!doctype html>' + document.documentElement.outerHTML,
					'text/html'
				);
				snapshotShell = findAccountShell( snapshot );
				if ( ! snapshotShell ) {
					return;
				}
				Array.prototype.forEach.call(
					snapshotShell.querySelectorAll( '.cdl-account-route-skeleton' ),
					function ( skeleton ) { skeleton.remove(); }
				);
				parsed = {
					document: snapshot,
					shell: snapshotShell,
					title: document.title,
					url: key
				};
			}

			liveFragment = document.createDocumentFragment();
			child = currentShell.firstChild;
			while ( child ) {
				nextChild = child.nextSibling;
				/* Loading UI belongs to the transition, never to route history. */
				if (
					1 === child.nodeType
					&& child.classList.contains( 'cdl-account-route-skeleton' )
				) {
					child = nextChild;
					continue;
				}
				liveFragment.appendChild( child );
				child = nextChild;
			}
			parsed.liveFragment = liveFragment;
			parsed.title = document.title;
			parsed.url = key;

			documentCache.delete( key );
			documentCache.set( key, {
				document: parsed,
				expires: Date.now() + cacheLifetime
			} );
			pruneCache();
		}

		function hasUnsupportedAssets( parsed ) {
			var currentScripts = {};
			var currentStyles = {};
			var currentInlineScripts = new Map();
			var currentInlineStyles = new Map();
			var unsupported = false;

			if ( parsed.shell.querySelector( 'script:not([type]), script[type="text/javascript"], script[type="application/javascript"], script[type="module"]' ) ) {
				return true;
			}

			function isExecutableScript( script ) {
				var type = String( script.getAttribute( 'type' ) || '' ).trim().toLowerCase();
				return ! type
					|| 'text/javascript' === type
					|| 'application/javascript' === type
					|| 'module' === type;
			}

			function inlineAssetSignature( element ) {
				return [
					element.id || '',
					String( element.getAttribute( 'type' ) || '' ).trim().toLowerCase(),
					String( element.getAttribute( 'media' ) || '' ).trim().toLowerCase(),
					String( element.textContent || '' ).replace( /\r\n?/g, '\n' ).trim()
				].join( '\n' );
			}

			Array.prototype.forEach.call( document.querySelectorAll( 'script[src]' ), function ( script ) {
				currentScripts[ canonicalUrl( script.src ) ] = true;
			} );
			Array.prototype.forEach.call( document.querySelectorAll( 'link[rel="stylesheet"][href]' ), function ( style ) {
				currentStyles[ canonicalUrl( style.href ) ] = true;
			} );
			Array.prototype.forEach.call( document.querySelectorAll( 'script:not([src])' ), function ( script ) {
				if ( isExecutableScript( script ) ) {
					currentInlineScripts.set( inlineAssetSignature( script ), true );
				}
			} );
			Array.prototype.forEach.call( document.querySelectorAll( 'style' ), function ( style ) {
				currentInlineStyles.set( inlineAssetSignature( style ), true );
			} );

			Array.prototype.forEach.call( parsed.document.querySelectorAll( 'script[src]' ), function ( script ) {
				if ( ! currentScripts[ canonicalUrl( script.src ) ] ) {
					unsupported = true;
				}
			} );
			Array.prototype.forEach.call( parsed.document.querySelectorAll( 'link[rel="stylesheet"][href]' ), function ( style ) {
				if ( ! currentStyles[ canonicalUrl( style.href ) ] ) {
					unsupported = true;
				}
			} );
			Array.prototype.forEach.call( parsed.document.querySelectorAll( 'script:not([src])' ), function ( script ) {
				if ( isExecutableScript( script ) && ! currentInlineScripts.has( inlineAssetSignature( script ) ) ) {
					unsupported = true;
				}
			} );
			Array.prototype.forEach.call( parsed.document.querySelectorAll( 'style' ), function ( style ) {
				/* Styles imported with the account shell remain live after the swap.
				   New global inline CSS cannot be hydrated safely, so use a native load. */
				if ( ! parsed.shell.contains( style ) && ! currentInlineStyles.has( inlineAssetSignature( style ) ) ) {
					unsupported = true;
				}
			} );

			return unsupported;
		}

		function fetchAccountDocument( route, signal ) {
			var key = canonicalUrl( route.href );
			var cached = cachedDocument( key );
			var request;
			var pendingEntry;

			if ( cached ) {
				return Promise.resolve( cached );
			}
			if ( pendingRequests.has( key ) ) {
				pendingEntry = pendingRequests.get( key );
				if ( ! pendingEntry.signal || ! pendingEntry.signal.aborted ) {
					return pendingEntry.promise;
				}
				pendingRequests.delete( key );
			}

			request = window.fetch( key, {
				method: 'GET',
				credentials: 'same-origin',
				cache: 'no-store',
				redirect: 'follow',
				headers: {
					Accept: 'text/html',
					'X-Codela-Account-Navigation': '1'
				},
				signal: signal
			} ).then( function ( response ) {
				var contentType = response.headers.get( 'content-type' ) || '';
				var requestedUrl = new URL( key );
				var responseUrl = new URL( response.url );
				var responseRoute = routeForUrl( response.url );
				if (
					! response.ok
					|| -1 === contentType.toLowerCase().indexOf( 'text/html' )
					|| ! responseRoute
					|| responseRoute.endpoint !== route.endpoint
					|| normalizedPath( responseUrl.pathname ) !== normalizedPath( requestedUrl.pathname )
				) {
					throw new Error( 'invalid-account-response' );
				}
				return response.text().then( function ( markup ) {
					return parseAccountDocument( markup, response.url );
				} );
			} ).then( function ( parsed ) {
				if ( hasUnsupportedAssets( parsed ) ) {
					throw new Error( 'unsupported-account-assets' );
				}
				documentCache.set( key, {
					document: parsed,
					expires: Date.now() + cacheLifetime
				} );
				pruneCache();
				return parsed;
			} ).finally( function () {
				if ( pendingRequests.get( key ) === pendingEntry ) {
					pendingRequests.delete( key );
				}
			} );

			pendingEntry = {
				promise: request,
				signal: signal || null
			};
			pendingRequests.set( key, pendingEntry );
			return request;
		}

		function syncRouteBodyClasses( incomingDocument ) {
			routeBodyClasses.forEach( function ( className ) {
				document.body.classList.toggle(
					className,
					incomingDocument.body.classList.contains( className )
				);
			} );
		}

		function syncCodelaStyles( incomingDocument ) {
			Array.prototype.forEach.call(
				incomingDocument.head.querySelectorAll( 'style[id^="codela-"], link[id^="codela-"][rel="stylesheet"]' ),
				function ( asset ) {
					if ( ! asset.id || document.getElementById( asset.id ) ) {
						return;
					}
					document.head.appendChild( document.importNode( asset, true ) );
				}
			);
		}

		function replaceShellChildren( currentShell, parsed ) {
			var fragment = document.createDocumentFragment();

			if ( parsed.liveFragment && parsed.liveFragment.childNodes.length ) {
				fragment = parsed.liveFragment;
				parsed.liveFragment = null;
			} else {
				Array.prototype.forEach.call( parsed.shell.childNodes, function ( child ) {
					fragment.appendChild( document.importNode( child, true ) );
				} );
			}

			while ( currentShell.firstChild ) {
				currentShell.removeChild( currentShell.firstChild );
			}
			currentShell.appendChild( fragment );
		}

		function ensureLiveRegion() {
			if ( liveRegion && liveRegion.isConnected ) {
				return liveRegion;
			}
			liveRegion = document.createElement( 'div' );
			liveRegion.className = 'screen-reader-text';
			liveRegion.setAttribute( 'role', 'status' );
			liveRegion.setAttribute( 'aria-live', 'polite' );
			liveRegion.setAttribute( 'aria-atomic', 'true' );
			document.body.appendChild( liveRegion );
			return liveRegion;
		}

		function focusCurrentRoute( title ) {
			var candidates = document.querySelectorAll(
				'.cdl-account-mobile-header__title,'
				+ '.cdl-account-shell-header__title,'
				+ '.woocommerce-MyAccount-content h1,'
				+ '.woocommerce-MyAccount-content h2'
			);
			var target = null;

			Array.prototype.some.call( candidates, function ( candidate ) {
				if ( candidate.getClientRects().length ) {
					target = candidate;
					return true;
				}
				return false;
			} );

			ensureLiveRegion().textContent = title || document.title;
			if ( ! target ) {
				return;
			}

			target.setAttribute( 'tabindex', '-1' );
			try {
				target.focus( { preventScroll: true } );
			} catch ( error ) {
				target.focus();
			}
			target.addEventListener( 'blur', function removeRouteTabIndex() {
				target.removeAttribute( 'tabindex' );
			}, { once: true } );
		}

		function readRouteScroll() {
			var shell = findAccountShell( document );
			if ( shell && 'fixed' === window.getComputedStyle( shell ).position ) {
				return shell.scrollTop;
			}
			return window.pageYOffset || document.documentElement.scrollTop || 0;
		}

		function restoreRouteScroll( value ) {
			var shell = findAccountShell( document );
			var top = Math.max( 0, Number( value ) || 0 );
			if ( shell && 'fixed' === window.getComputedStyle( shell ).position ) {
				shell.scrollTop = top;
				return;
			}
			window.scrollTo( 0, top );
		}

		function routeHistoryState( url, scrollTop, position ) {
			var state = window.history.state && 'object' === typeof window.history.state
				? Object.assign( {}, window.history.state )
				: {};
			var normalizedPosition = isFinite( Number( position ) )
				? Number( position )
				: historyPosition;
			delete state.cdlOrderPanel;
			delete state.cdlOrderPanelSlug;
			state.cdlAccountRoute = {
				url: url,
				scrollTop: Math.max( 0, Number( scrollTop ) || 0 ),
				position: normalizedPosition
			};
			return state;
		}

		function saveCurrentScrollState() {
			var scrollTop;
			if ( ! routeForUrl( currentRouteUrl ) ) {
				return;
			}
			scrollTop = readRouteScroll();
			routeScrollMemory[ currentRouteUrl ] = scrollTop;
			window.history.replaceState(
				routeHistoryState( currentRouteUrl, scrollTop, historyPosition ),
				'',
				window.location.href
			);
		}

		function clearRouteMotion( sequence ) {
			if ( sequence && activeMotionSequence && sequence !== activeMotionSequence ) {
				return;
			}
			document.documentElement.classList.remove(
				'cdl-account-transition--forward',
				'cdl-account-transition--back'
			);
			activeMotionSequence = 0;
		}

		function setRouteMotion( direction, sequence ) {
			clearRouteMotion();
			activeMotionSequence = sequence;
			document.documentElement.classList.add(
				'back' === direction
					? 'cdl-account-transition--back'
					: 'cdl-account-transition--forward'
			);
		}

		function stopActiveViewTransition() {
			var transition = activeViewTransition;
			activeViewTransition = null;
			if ( transition && 'function' === typeof transition.skipTransition ) {
				try {
					transition.skipTransition();
				} catch ( error ) {}
			}
			clearRouteMotion();
		}

		function scheduleScrollStateSave() {
			routeScrollMemory[ currentRouteUrl ] = readRouteScroll();
			if ( scrollStateTimer ) {
				return;
			}
			scrollStateTimer = window.setTimeout( function () {
				scrollStateTimer = 0;
				saveCurrentScrollState();
			}, 120 );
		}

		function swapAccountDocument( parsed, route, options ) {
			var currentShell = findAccountShell( document );
			var resolvedUrl = parsed.url || route.href;
			var navigationIsCurrent;
			var performSwap;
			var transition;
			var feedbackWasVisible;

			if ( ! currentShell || ! parsed.shell ) {
				return Promise.reject( new Error( 'missing-account-shell' ) );
			}

			navigationIsCurrent = function () {
				return options.sequence === navigationSequence;
			};

			performSwap = function () {
				/* startViewTransition may defer this callback until a newer route has
				   already started. A stale transition must never mutate DOM or history. */
				if ( ! navigationIsCurrent() ) {
					return false;
				}
				if ( activeActionsMenu ) {
					closeActionsModal( false );
				}
				cacheCurrentLiveShell( currentRouteUrl, currentShell );
				syncCodelaStyles( parsed.document );
				syncRouteBodyClasses( parsed.document );
				replaceShellChildren( currentShell, parsed );
				document.title = parsed.title;
				currentRouteUrl = canonicalUrl( resolvedUrl );
				routeScrollMemory[ currentRouteUrl ] = Math.max( 0, Number( options.scrollTop ) || 0 );
				if ( 'pop' !== options.historyMode ) {
					historyPosition += 1;
					window.history.pushState(
						routeHistoryState( currentRouteUrl, 0, historyPosition ),
						'',
						resolvedUrl
					);
				} else if ( isFinite( Number( options.historyPosition ) ) ) {
					historyPosition = Number( options.historyPosition );
				}
				accountContent = document.querySelector( '.woocommerce-MyAccount-content' );
				hydrateAccountFragment();
				rebuildRouteBases();
				/* Set the target scroll before the new transition snapshot is taken;
				   restoring it after the animation causes a visible vertical jump. */
				restoreRouteScroll( options.scrollTop );
				return true;
			};

			/* The loader has already satisfied its minimum visible duration. Remove
			   it without a paint between this task and the outgoing snapshot. */
			feedbackWasVisible = prepareNavigationFeedbackSwap();

			if (
				'function' === typeof document.startViewTransition
				&& ! window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches
				/* Never reveal the outgoing page again after a slow route already
				   replaced it with a skeleton; that path swaps directly. */
				&& ! feedbackWasVisible
			) {
				setRouteMotion( options.motionDirection, options.sequence );
				transition = document.startViewTransition( performSwap );
				activeViewTransition = transition;
				/* An update callback failure must reach the outer navigation catch so
				   the browser can fall back to a full WooCommerce document load. Once
				   the update itself succeeds, an animation/skip rejection is harmless. */
				// A skipped animation rejects ready independently of the DOM update.
				// Observe it immediately; updateCallbackDone still propagates actual swap failures.
				if ( transition.ready ) {
					transition.ready.catch( function () {} );
				}
				var animationFinished = transition.finished.catch( function () {} );
				var transitionUpdate = transition.updateCallbackDone
					&& 'function' === typeof transition.updateCallbackDone.then
					? transition.updateCallbackDone.then( function () {
						return animationFinished;
					} )
					: transition.finished;
				return transitionUpdate
					.then( function () {
						if ( ! navigationIsCurrent() ) {
							return;
						}
						focusCurrentRoute( parsed.title );
					} )
					.finally( function () {
						if ( activeViewTransition === transition ) {
							activeViewTransition = null;
							clearRouteMotion( options.sequence );
						}
					} );
			}

			clearRouteMotion();
			if ( false === performSwap() ) {
				return Promise.resolve();
			}
			focusCurrentRoute( parsed.title );
			return Promise.resolve();
		}

		function navigateToRoute( route, options ) {
			var targetKey = canonicalUrl( route.href );
			var sequence;
			var controller;
			var nativeFallback = false;
			options = options || {};

			if ( ! targetKey ) {
				finishNavigationFeedback();
				return;
			}
			if ( targetKey === currentRouteUrl && 'pop' !== options.historyMode ) {
				if ( activeRouteTarget && activeRouteTarget !== targetKey ) {
					cancelActiveNavigation();
				} else {
					finishNavigationFeedback();
				}
				return;
			}
			if ( activeRouteTarget === targetKey ) {
				return;
			}

			if ( 'pop' !== options.historyMode ) {
				saveCurrentScrollState();
			}
			stopActiveViewTransition();
			navigationSequence += 1;
			sequence = navigationSequence;
			if ( activeController ) {
				activeController.abort();
			}
			controller = 'function' === typeof window.AbortController
				? new AbortController()
				: null;
			activeController = controller;
			activeRouteTarget = targetKey;

			startNavigationFeedback( route );
			document.body.classList.add( 'cdl-account-route-loading' );
			initialShell = findAccountShell( document );
			if ( initialShell ) {
				initialShell.setAttribute( 'aria-busy', 'true' );
			}

			fetchAccountDocument( route, controller ? controller.signal : undefined )
				.then( function ( parsed ) {
					if ( sequence !== navigationSequence ) {
						return null;
					}

					return waitForNavigationFeedback( route ).then( function () {
						if ( sequence !== navigationSequence ) {
							return null;
						}
						return swapAccountDocument( parsed, route, {
							historyMode: options.historyMode,
							sequence: sequence,
							historyPosition: options.historyPosition,
							motionDirection: options.motionDirection,
							scrollTop: 'pop' === options.historyMode
								? Number( options.scrollTop ) || 0
								: 0
						} );
					} );
				} )
				.catch( function ( error ) {
					if (
						sequence !== navigationSequence
						|| ( error && 'AbortError' === error.name )
					) {
						return;
					}
					nativeFallback = true;
					window.location.assign( route.href );
				} )
				.finally( function () {
					if ( sequence !== navigationSequence ) {
						return;
					}
					activeController = null;
					activeRouteTarget = '';
					if ( ! nativeFallback ) {
						document.body.classList.remove( 'cdl-account-route-loading' );
						initialShell = findAccountShell( document );
						if ( initialShell ) {
							initialShell.removeAttribute( 'aria-busy' );
						}
						finishNavigationFeedback();
					}
				} );
		}

		function cancelActiveNavigation() {
			var shell;
			if ( ! activeRouteTarget && ! activeController && ! activeViewTransition ) {
				clearRouteMotion();
				return;
			}
			navigationSequence += 1;
			stopActiveViewTransition();
			if ( activeController ) {
				activeController.abort();
			}
			activeController = null;
			activeRouteTarget = '';
			document.body.classList.remove( 'cdl-account-route-loading' );
			shell = findAccountShell( document );
			if ( shell ) {
				shell.removeAttribute( 'aria-busy' );
			}
			finishNavigationFeedback();
		}

		function isPlainNavigationClick( event ) {
			return ! (
				event.defaultPrevented
				|| 0 !== event.button
				|| event.metaKey
				|| event.ctrlKey
				|| event.shiftKey
				|| event.altKey
			);
		}

		function prefetchLink( link ) {
			var route = routeForLink( link );
			if ( ! route || canonicalUrl( route.href ) === currentRouteUrl ) {
				return Promise.resolve();
			}
			return fetchAccountDocument( route ).catch( function () {} );
		}

		function prefetchFromEvent( event ) {
			var target = event.target;
			if ( ! target || 'function' !== typeof target.closest ) {
				return;
			}
			prefetchLink( target.closest( 'a[href]' ) );
		}

		function connectionAllowsIdlePrefetch() {
			var connection = navigator.connection || navigator.mozConnection || navigator.webkitConnection;
			return ! connection || ( ! connection.saveData && ! /(^|-)2g$/.test( connection.effectiveType || '' ) );
		}

		function prefetchVisibleMenuRoutes() {
			var links;
			var index = 0;
			var seen = {};

			if ( document.hidden || ! connectionAllowsIdlePrefetch() ) {
				return;
			}

			links = Array.prototype.filter.call(
				document.querySelectorAll( '.woocommerce-MyAccount-navigation a[href]' ),
				function ( link ) {
					var route = routeForLink( link );
					var key = route ? canonicalUrl( route.href ) : '';
					if ( ! key || key === currentRouteUrl || seen[ key ] ) {
						return false;
					}
					seen[ key ] = true;
					return true;
				}
			);

			function next() {
				if ( index >= links.length || document.hidden ) {
					return;
				}
				prefetchLink( links[ index ] ).finally( function () {
					index += 1;
					window.setTimeout( next, 120 );
				} );
			}

			next();
		}

		rebuildRouteBases();
		/* Never create a mixed history stack starting from a route whose scripts,
		   forms or query actions require a full WooCommerce page lifecycle. */
		if ( ! routeForUrl( currentRouteUrl ) ) {
			return;
		}
		cacheInitialDocumentSnapshot();
		initialShell.classList.add( 'cdl-account-route-shell' );
		if ( routeForUrl( currentRouteUrl ) ) {
			window.history.replaceState(
				routeHistoryState( currentRouteUrl, readRouteScroll(), historyPosition ),
				'',
				window.location.href
			);
		}

		document.addEventListener( 'click', function ( event ) {
			var target;
			var link;
			var route;

			if ( ! isPlainNavigationClick( event ) ) {
				return;
			}
			target = event.target;
			if ( ! target || 'function' !== typeof target.closest ) {
				return;
			}
			link = target.closest( 'a[href]' );
			if ( link && link.closest( '.woocommerce-MyAccount-navigation-link--customer-logout' ) ) {
				documentCache.clear();
				return;
			}
			route = routeForLink( link );
			if ( ! route ) {
				return;
			}
			/* A third-party component may have changed history without replacing the
			   shell (for example an order drawer). Do not append an AJAX route to
			   that unknown history entry. */
			if (
				canonicalUrl( window.location.href ) !== currentRouteUrl
				|| ! routeForUrl( window.location.href )
			) {
				return;
			}

			event.preventDefault();
			navigateToRoute( route, {
				historyMode: 'push',
				motionDirection: link.closest( '.cdl-account-mobile-header__back' )
					? 'back'
					: 'forward'
			} );
		} );

		document.addEventListener( 'pointerover', prefetchFromEvent, { passive: true } );
		document.addEventListener( 'focusin', prefetchFromEvent );
		document.addEventListener( 'touchstart', prefetchFromEvent, { passive: true } );

		window.addEventListener( 'popstate', function ( event ) {
			var locationKey = canonicalUrl( window.location.href );
			var route;
			var routeState;
			var targetScroll;
			var targetPosition;
			var motionDirection = 'back';

			if ( scrollStateTimer ) {
				window.clearTimeout( scrollStateTimer );
				scrollStateTimer = 0;
			}
			routeScrollMemory[ currentRouteUrl ] = readRouteScroll();

			routeState = event.state && event.state.cdlAccountRoute
				? event.state.cdlAccountRoute
				: {};
			targetPosition = Number( routeState.position );
			if ( isFinite( targetPosition ) ) {
				motionDirection = targetPosition > historyPosition ? 'forward' : 'back';
				historyPosition = targetPosition;
			}

			if ( ! locationKey ) {
				return;
			}
			if ( locationKey === currentRouteUrl ) {
				if ( activeRouteTarget && activeRouteTarget !== locationKey ) {
					cancelActiveNavigation();
				}
				return;
			}
			route = routeForUrl( locationKey );
			if ( ! route ) {
				cancelActiveNavigation();
				window.location.reload();
				return;
			}
			targetScroll = Object.prototype.hasOwnProperty.call( routeScrollMemory, locationKey )
				? routeScrollMemory[ locationKey ]
				: routeState.scrollTop || 0;
			navigateToRoute( route, {
				historyMode: 'pop',
				scrollTop: targetScroll,
				historyPosition: isFinite( targetPosition ) ? targetPosition : historyPosition,
				motionDirection: motionDirection
			} );
		} );

		window.addEventListener( 'scroll', scheduleScrollStateSave, { passive: true } );
		initialShell.addEventListener( 'scroll', scheduleScrollStateSave, { passive: true } );
		window.addEventListener( 'pagehide', function ( event ) {
			if ( event.persisted ) {
				if ( activeRouteTarget || activeController ) {
					cancelActiveNavigation();
				} else {
					finishNavigationFeedback();
				}
				return;
			}
			documentCache.clear();
			pendingRequests.clear();
			if ( activeController ) {
				activeController.abort();
			}
			stopActiveViewTransition();
		} );
		window.addEventListener( 'pageshow', function ( event ) {
			if ( event.persisted ) {
				stopActiveViewTransition();
			}
		} );

		if ( 'function' === typeof window.requestIdleCallback ) {
			window.requestIdleCallback( prefetchVisibleMenuRoutes, { timeout: 1800 } );
		} else {
			window.setTimeout( prefetchVisibleMenuRoutes, 900 );
		}
	}() );

	hydrateAccountFragment();
}() );
