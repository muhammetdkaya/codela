/**
 * KVKK / Legal agreements — WooCommerce Blocks checkout.
 *
 * No MutationObserver is used. Initial staggered checks and a throttled
 * WooCommerce data-store subscription keep the foreign sibling panels in
 * place without observing or rewriting React's subtree.
 *
 *   - Inserts each agreement text panel as a SIBLING of the checkbox wrapper
 *     (not inside it — React ignores foreign siblings).
 *   - A separate button opens/closes the agreement text for review.
 *   - The checkbox records acceptance only; reviewing never implies consent.
 *   - Buyer/address changes revoke stale acceptance and block checkout until
 *     the matching server-rendered preview is ready.
 *
 * The switch look itself is pure CSS (kvkk-blocks.css).
 */
( function () {
	'use strict';

	var cfg = window.codelaKvkkBlocks || {};
	if ( ! cfg.enabled || ! cfg.contracts || ! cfg.contracts.length ) {
		return;
	}

	// The integration may be registered while a classic checkout is rendered.
	// Never match classic fields that happen to use the same agreement key.
	var checkoutRoot = document.querySelector( '.wp-block-woocommerce-checkout' ) ||
		document.querySelector( '.wc-block-checkout' );
	if ( ! checkoutRoot ) {
		return;
	}
	var previewCfg = cfg.preview || {};
	var previewTimer = 0;
	var previewSequence = 0;
	var previewController = null;
	var lastPreviewInput = '';
	var pendingPreviewInput = '';
	var lastObservedPreviewInput = '';
	var previewState = previewCfg.endpoint && previewCfg.action && previewCfg.nonce ? 'idle' : 'ready';
	var previewValidationKey = 'codela_kvkk_contract_preview';
	var allowedSourceTokens = {};
	var allowedSemanticKeys = {};
	( previewCfg.allowedSourceTokens || [] ).forEach( function ( token ) {
		allowedSourceTokens[ String( token ) ] = true;
	} );
	( previewCfg.allowedSemanticKeys || [] ).forEach( function ( key ) {
		allowedSemanticKeys[ String( key ) ] = true;
	} );

	function inputFor( key ) {
		var inputs = checkoutRoot.querySelectorAll( 'input[type="checkbox"][id]' );
		for ( var i = 0; i < inputs.length; i++ ) {
			if ( inputs[ i ].id.indexOf( key ) > -1 ) {
				return inputs[ i ];
			}
		}
		return null;
	}
	function panelId( c )    { return 'codela-kvkk-panel-' + c.fieldKey; }
	function toggleId( c )   { return 'codela-kvkk-toggle-' + c.fieldKey; }

	/**
	 * Returns the STABLE outer wrapper — the div WC creates with a permanent
	 * class like `.wc-block-components-address-form__codela-ms_accept`.
	 */
	function outerWrapFor( key ) {
		var input = inputFor( key );
		if ( ! input ) return null;
		var inner = input.closest( '.wc-block-components-checkbox' );
		if ( inner && inner.parentElement &&
		     inner.parentElement.className &&
		     inner.parentElement.className.indexOf( key ) > -1 ) {
			return inner.parentElement;
		}
		return inner || input.parentElement;
	}

	function storeSelectors( name ) {
		if ( ! window.wp || ! window.wp.data || typeof window.wp.data.select !== 'function' ) {
			return null;
		}
		try { return window.wp.data.select( name ); } catch ( e ) { return null; }
	}

	function storeActions( name ) {
		if ( ! window.wp || ! window.wp.data || typeof window.wp.data.dispatch !== 'function' ) {
			return null;
		}
		try { return window.wp.data.dispatch( name ); } catch ( e ) { return null; }
	}

	function scalar( value ) {
		return typeof value === 'string' || typeof value === 'number' || typeof value === 'boolean';
	}

	function semanticKey( rawKey ) {
		var leaf = String( rawKey || '' ).split( '/' ).pop().replace( /^_+/, '' );
		var key = leaf.toLowerCase().replace( /[^a-z0-9]+/g, '_' ).replace( /^_+|_+$/g, '' );
		var prefixes = [ 'billing_', 'shipping_', 'invoice_', 'order_', 'checkout_', 'customer_', 'buyer_', 'user_' ];
		for ( var depth = 0; depth < 3; depth++ ) {
			var stripped = false;
			for ( var i = 0; i < prefixes.length; i++ ) {
				if ( key.indexOf( prefixes[ i ] ) === 0 && key.length > prefixes[ i ].length ) {
					key = key.slice( prefixes[ i ].length );
					stripped = true;
					break;
				}
			}
			if ( ! stripped ) { break; }
		}
		return key;
	}

	function sourceAllowed( rawKey, group ) {
		var key = String( rawKey || '' );
		var candidates = [
			'meta:' + key,
			'meta:_' + key.replace( /^_+/, '' )
		];
		if ( key.indexOf( '/' ) > 0 && group ) {
			candidates.push( 'additional:' + group + ':' + key );
		}
		for ( var index = 0; index < candidates.length; index++ ) {
			if ( allowedSourceTokens[ candidates[ index ] ] ) {
				return true;
			}
		}
		return !! allowedSemanticKeys[ semanticKey( key ) ];
	}

	function copyAddress( target, prefix, address, includeCore ) {
		if ( ! address || typeof address !== 'object' ) { return; }
		var group = prefix.replace( /_$/, '' );
		var coreKeys = {
			first_name: true,
			last_name: true,
			company: true,
			address_1: true,
			address_2: true,
			city: true,
			state: true,
			postcode: true,
			country: true,
			email: true,
			phone: true
		};
		Object.keys( address ).forEach( function ( key ) {
			if ( ! scalar( address[ key ] ) ) { return; }
			if ( key.indexOf( '/' ) > 0 ) {
				if ( sourceAllowed( key, group ) ) {
					target[ '_wc_' + prefix.replace( /_$/, '' ) + '/' + key ] = String( address[ key ] );
				}
				return;
			}

			var postedKey = prefix + key;
			if ( ( includeCore && coreKeys[ key ] ) || sourceAllowed( postedKey, group ) ) {
				target[ postedKey ] = String( address[ key ] );
			}
		} );
	}

	function checkoutPreviewData() {
		var data = {};
		var cart = storeSelectors( 'wc/store/cart' );
		var checkout = storeSelectors( 'wc/store/checkout' );
		var cartData = cart && typeof cart.getCartData === 'function' ? cart.getCartData() : {};
		var customerData = cart && typeof cart.getCustomerData === 'function' ? cart.getCustomerData() : {};

		copyAddress( data, 'billing_', ( cartData && cartData.billingAddress ) || ( customerData && customerData.billingAddress ) || {}, true );
		// Shipping identity fields are excluded by default. A store owner can
		// still map one explicitly, in which case only that matching field is sent.
		copyAddress( data, 'shipping_', ( cartData && cartData.shippingAddress ) || ( customerData && customerData.shippingAddress ) || {}, false );

		var additional = checkout && typeof checkout.getAdditionalFields === 'function'
			? checkout.getAdditionalFields()
			: {};
		Object.keys( additional || {} ).sort().forEach( function ( key ) {
			var leaf = String( key ).split( '/' ).pop() || '';
			if ( leaf === 'ms_accept' || leaf === 'ob_accept' || leaf.indexOf( 'comm_' ) === 0 ) {
				return;
			}
			if ( ! scalar( additional[ key ] ) ) { return; }

			var matchedGroup = false;
			[ 'billing', 'shipping', 'other' ].forEach( function ( group ) {
				if ( allowedSourceTokens[ 'additional:' + group + ':' + key ] ) {
					data[ '_wc_' + group + '/' + key ] = String( additional[ key ] );
					matchedGroup = true;
				}
			} );
			if ( ! matchedGroup && allowedSemanticKeys[ semanticKey( key ) ] ) {
				data[ '_wc_other/' + key ] = String( additional[ key ] );
			}
		} );

		return data;
	}

	function resetAgreementAcceptances() {
		var selectors = storeSelectors( 'wc/store/checkout' );
		var actions = storeActions( 'wc/store/checkout' );
		if ( ! selectors || ! actions || typeof selectors.getAdditionalFields !== 'function' ||
			typeof actions.setAdditionalFields !== 'function' ) {
			return;
		}
		var current = selectors.getAdditionalFields() || {};
		var next = Object.assign( {}, current );
		var changed = false;
		cfg.contracts.forEach( function ( contract ) {
			Object.keys( next ).forEach( function ( key ) {
				if ( key === contract.fieldKey || key.slice( -( contract.fieldKey.length + 1 ) ) === '/' + contract.fieldKey ) {
					if ( next[ key ] ) {
						next[ key ] = false;
						changed = true;
					}
				}
			} );
		} );
		if ( changed ) {
			try { actions.setAdditionalFields( next ); } catch ( e ) {}
		}
	}

	function previewValidationActions() {
		return storeActions( 'wc/store/validation' );
	}

	function setPreviewValidation( message, hidden ) {
		var actions = previewValidationActions();
		if ( ! actions || typeof actions.setValidationErrors !== 'function' ) {
			return;
		}
		var errors = {};
		errors[ previewValidationKey ] = {
			message: message,
			hidden: !! hidden
		};
		try { actions.setValidationErrors( errors ); } catch ( e ) {}
	}

	function clearPreviewValidation() {
		var actions = previewValidationActions();
		if ( ! actions || typeof actions.clearValidationError !== 'function' ) {
			return;
		}
		try { actions.clearValidationError( previewValidationKey ); } catch ( e ) {}
	}

	function updatePreviewUi() {
		cfg.contracts.forEach( function ( contract ) {
			var toggle = document.getElementById( toggleId( contract ) );
			var panel = document.getElementById( panelId( contract ) );
			var input = inputFor( contract.fieldKey );

			if ( input ) {
				input.disabled = previewState !== 'ready';
				input.setAttribute( 'aria-busy', previewState === 'pending' ? 'true' : 'false' );
			}
			if ( ! toggle ) { return; }

			toggle.dataset.previewState = previewState;
			toggle.disabled = previewState === 'pending';
			toggle.setAttribute( 'aria-busy', previewState === 'pending' ? 'true' : 'false' );

			if ( previewState === 'pending' ) {
				toggle.textContent = ( cfg.i18n && cfg.i18n.preparing ) || 'Preparing agreement…';
				return;
			}
			if ( previewState === 'error' ) {
				toggle.textContent = ( cfg.i18n && cfg.i18n.retry ) || 'Try again';
				return;
			}

			var expanded = !! panel && ! panel.hidden;
			toggle.textContent = expanded
				? ( ( cfg.i18n && cfg.i18n.hide ) || 'Hide' )
				: ( ( cfg.i18n && cfg.i18n.show ) || 'Show agreement' );
			toggle.setAttribute( 'aria-expanded', expanded ? 'true' : 'false' );
		} );
	}

	function markPreviewPending() {
		previewState = 'pending';
		setPreviewValidation(
			( cfg.i18n && cfg.i18n.previewPending ) || 'The agreement is being updated.',
			true
		);
		updatePreviewUi();
	}

	function markPreviewReady() {
		previewState = 'ready';
		clearPreviewValidation();
		updatePreviewUi();
	}

	function markPreviewError() {
		previewState = 'error';
		setPreviewValidation(
			( cfg.i18n && cfg.i18n.previewError ) || 'The agreement could not be updated. Try again.',
			false
		);
		updatePreviewUi();
	}

	function applyPreview( response ) {
		if ( ! response || ! response.success || ! response.data || ! Array.isArray( response.data.contracts ) ) {
			return false;
		}
		var freshByKey = {};
		response.data.contracts.forEach( function ( fresh ) {
			if ( fresh && typeof fresh.fieldKey === 'string' && typeof fresh.html === 'string' ) {
				freshByKey[ fresh.fieldKey ] = fresh;
			}
		} );
		for ( var expectedIndex = 0; expectedIndex < cfg.contracts.length; expectedIndex++ ) {
			if ( ! freshByKey[ cfg.contracts[ expectedIndex ].fieldKey ] ) {
				return false;
			}
		}

		var changed = false;
		Object.keys( freshByKey ).forEach( function ( fieldKey ) {
			var fresh = freshByKey[ fieldKey ];
			for ( var i = 0; i < cfg.contracts.length; i++ ) {
				if ( cfg.contracts[ i ].fieldKey !== fresh.fieldKey ) { continue; }
				var html = fresh.html;
				if ( cfg.contracts[ i ].html !== html ) {
					cfg.contracts[ i ].html = html;
					changed = true;
					var panel = document.getElementById( panelId( cfg.contracts[ i ] ) );
					if ( panel ) { panel.innerHTML = html; }
				}
				break;
			}
		} );
		if ( changed ) {
			resetAgreementAcceptances();
		}
		return true;
	}

	function requestPreview( observedInput, force ) {
		if ( ! previewCfg.endpoint || ! previewCfg.action || ! previewCfg.nonce ) {
			markPreviewReady();
			return;
		}
		var encoded = typeof observedInput === 'string'
			? observedInput
			: JSON.stringify( checkoutPreviewData() );
		if ( ! force && encoded === lastPreviewInput ) {
			markPreviewReady();
			return;
		}
		if ( ! force && encoded === pendingPreviewInput ) { return; }
		markPreviewPending();
		pendingPreviewInput = encoded;
		var sequence = ++previewSequence;
		if ( previewController && typeof previewController.abort === 'function' ) {
			previewController.abort();
		}
		previewController = typeof window.AbortController === 'function'
			? new window.AbortController()
			: null;
		var previewTimeout = Math.max(
			5000,
			Math.min( 30000, Number( previewCfg.timeoutMs ) || 15000 )
		);
		var body = new URLSearchParams();
		body.set( 'action', previewCfg.action );
		body.set( 'nonce', previewCfg.nonce );
		body.set( 'checkout_data', encoded );

		var requestOptions = {
			method: 'POST',
			credentials: 'same-origin',
			headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
			body: body.toString()
		};
		if ( previewController ) {
			requestOptions.signal = previewController.signal;
		}
		var timeoutId = 0;
		var timeoutRequest = new Promise( function ( resolve, reject ) {
			timeoutId = window.setTimeout( function () {
				if ( previewController && sequence === previewSequence ) {
					previewController.abort();
				}
				reject( new Error( 'preview_timeout' ) );
			}, previewTimeout );
		} );

		Promise.race( [
			window.fetch( previewCfg.endpoint, requestOptions ),
			timeoutRequest
		] ).then( function ( result ) {
			if ( ! result.ok ) {
				throw new Error( 'preview_http_' + result.status );
			}
			return result.json();
		} ).then( function ( response ) {
			if ( sequence === previewSequence && encoded === lastObservedPreviewInput ) {
				if ( ! applyPreview( response ) ) {
					throw new Error( 'preview_payload_invalid' );
				}
				lastPreviewInput = encoded;
				markPreviewReady();
			}
		} ).catch( function () {
			// Keep the last safe server-rendered preview visible for review, but
			// never allow it to be accepted for a newer checkout payload.
			if ( sequence === previewSequence && encoded === lastObservedPreviewInput ) {
				markPreviewError();
			}
		} ).finally( function () {
			if ( pendingPreviewInput === encoded ) {
				pendingPreviewInput = '';
			}
			window.clearTimeout( timeoutId );
			if ( sequence === previewSequence ) {
				previewController = null;
			}
		} );
	}

	function schedulePreview() {
		var observedInput = JSON.stringify( checkoutPreviewData() );
		if ( observedInput === lastObservedPreviewInput ) {
			return;
		}
		if ( lastObservedPreviewInput !== '' ) {
			// Buyer or address data changed. Revoke the previous acceptance
			// immediately, before the debounced server preview completes.
			resetAgreementAcceptances();
		}
		lastObservedPreviewInput = observedInput;
		if ( ! previewCfg.endpoint || ! previewCfg.action || ! previewCfg.nonce ) {
			markPreviewReady();
			return;
		}
		markPreviewPending();
		window.clearTimeout( previewTimer );
		previewTimer = window.setTimeout( function () {
			requestPreview( observedInput );
		}, 450 );
	}

	/**
	 * Inject the agreement-text panel as a SIBLING right after the outer
	 * wrapper.  Only runs if the panel doesn't already exist in the DOM.
	 */
	function ensurePanel( c ) {
		var outer = outerWrapFor( c.fieldKey );
		if ( ! outer || ! outer.parentNode ) { return; }

		var toggle = document.getElementById( toggleId( c ) );
		if ( ! toggle ) {
			toggle = document.createElement( 'button' );
			toggle.id = toggleId( c );
			toggle.type = 'button';
			toggle.className = 'codela-kvkk-toggle';
			toggle.dataset.fieldKey = c.fieldKey;
			toggle.setAttribute( 'aria-controls', panelId( c ) );
			toggle.setAttribute( 'aria-expanded', 'false' );
			if ( outer.nextSibling ) {
				outer.parentNode.insertBefore( toggle, outer.nextSibling );
			} else {
				outer.parentNode.appendChild( toggle );
			}
		}

		var panel = document.getElementById( panelId( c ) );
		if ( ! panel ) {
			panel = document.createElement( 'div' );
			panel.id = panelId( c );
			panel.className = 'codela-kvkk-content';
			panel.hidden = true;
			panel.innerHTML = c.html || '';
			if ( toggle.nextSibling ) {
				toggle.parentNode.insertBefore( panel, toggle.nextSibling );
			} else {
				toggle.parentNode.appendChild( panel );
			}
		}

		// WooCommerce can replace or move the field wrapper during React
		// hydration. Reattach existing foreign siblings beside the current
		// wrapper instead of leaving them in a stale checkout subtree.
		var parent = outer.parentNode;
		if ( toggle.parentNode !== parent || outer.nextSibling !== toggle ) {
			parent.insertBefore( toggle, outer.nextSibling );
		}
		if ( panel.parentNode !== parent || toggle.nextSibling !== panel ) {
			parent.insertBefore( panel, toggle.nextSibling );
		}
	}

	/**
	 * Main tick used by the initial staggered setup checks.
	 */
	function tick() {
		cfg.contracts.forEach( function ( c ) {
			try {
				ensurePanel( c );
			} catch ( e ) { /* noop */ }
		} );
		updatePreviewUi();
		schedulePreview();
	}

	// Review and acceptance are deliberately separate actions.
	checkoutRoot.addEventListener( 'click', function ( e ) {
		var toggle = e.target && e.target.closest
			? e.target.closest( '.codela-kvkk-toggle' )
			: null;
		if ( ! toggle || ! checkoutRoot.contains( toggle ) ) { return; }

		e.preventDefault();
		if ( previewState === 'pending' ) { return; }
		if ( previewState === 'error' ) {
			requestPreview( lastObservedPreviewInput || JSON.stringify( checkoutPreviewData() ), true );
			return;
		}

		for ( var i = 0; i < cfg.contracts.length; i++ ) {
			if ( cfg.contracts[ i ].fieldKey !== toggle.dataset.fieldKey ) { continue; }
			var panel = document.getElementById( panelId( cfg.contracts[ i ] ) );
			if ( panel ) {
				panel.hidden = ! panel.hidden;
				updatePreviewUi();
			}
			return;
		}
	}, false );

	// A stale or failed preview can never be accepted, even if React briefly
	// replaces the native disabled attribute while re-rendering.
	checkoutRoot.addEventListener( 'change', function ( e ) {
		var input = e.target;
		if ( ! input || input.type !== 'checkbox' || ! input.id ) { return; }
		for ( var i = 0; i < cfg.contracts.length; i++ ) {
			var c = cfg.contracts[ i ];
			if ( input.id.indexOf( c.fieldKey ) > -1 ) {
				if ( input.checked && previewState !== 'ready' ) {
					input.checked = false;
					resetAgreementAcceptances();
					updatePreviewUi();
				}
				return;
			}
		}
	}, false );

	// Initial setup checks. Later React renders are handled by the throttled
	// data-store subscription below; there is deliberately no MutationObserver.
	tick();
	[ 200, 600, 1500, 3000, 5000 ].forEach( function ( d ) {
		window.setTimeout( tick, d );
	} );
	if ( window.wp && window.wp.data && typeof window.wp.data.subscribe === 'function' ) {
		var domRefreshFrame = 0;
		var unsubscribe = window.wp.data.subscribe( function () {
			schedulePreview();
			if ( domRefreshFrame ) { return; }
			domRefreshFrame = window.requestAnimationFrame( function () {
				domRefreshFrame = 0;
				cfg.contracts.forEach( function ( contract ) {
					try { ensurePanel( contract ); } catch ( e ) {}
				} );
				updatePreviewUi();
			} );
		} );
		window.addEventListener( 'pagehide', function ( event ) {
			if ( event.persisted ) {
				return;
			}
			if ( typeof unsubscribe === 'function' ) {
				unsubscribe();
			}
			if ( domRefreshFrame ) {
				window.cancelAnimationFrame( domRefreshFrame );
			}
			if ( previewController && typeof previewController.abort === 'function' ) {
				previewController.abort();
			}
			window.clearTimeout( previewTimer );
		} );
		window.addEventListener( 'pageshow', function ( event ) {
			if ( ! event.persisted ) {
				return;
			}
			if ( previewController && typeof previewController.abort === 'function' ) {
				previewController.abort();
			}
			previewController = null;
			previewSequence += 1;
			pendingPreviewInput = '';
			lastPreviewInput = '';
			lastObservedPreviewInput = '';
			window.clearTimeout( previewTimer );
			resetAgreementAcceptances();
			tick();
		} );
	}
} )();
