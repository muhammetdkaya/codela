/**
 * Codela Address — WooCommerce Blocks Checkout (Layer 2)
 *
 * Turkish address cascade for the React block checkout. Verified against the real
 * block DOM:
 *   - Province (İl)        → native <select id="billing-state"> (values like "TR34")
 *   - District (İlçe)      → native <input id="billing-city" name="billing_city">
 *                            (label "İlçe / Semt"). We hide it and render a dependent
 *                            <select>, writing the choice back into the native input
 *                            with a React-compatible setter so WooCommerce stores it.
 *   - Neighborhood (Mahalle) → no native field; sent via extensionCartUpdate and
 *                            persisted server-side (class-blocks-integration.php
 *                            update callback + Module::blocks_save_order_meta).
 *
 * Deliberately DOM-driven (no hard wp.data dependency) and fully guarded: if the
 * fields are missing it does nothing and the native inputs stay as-is.
 */
(function () {
	'use strict';

	try {
		var w      = window;
		var blocks = w.wc && w.wc.blocksCheckout; // extensionCartUpdate (optional)
		var $      = w.jQuery;
		var cfg    = w.codelaAddress || {};
		var i18n   = cfg.i18n || {};

		if ( ! $ || ! cfg.ajaxUrl || ! cfg.nonce ) {
			return;
		}

		var TYPES  = [ 'billing', 'shipping' ];
		var els    = {}; // type -> { district: <select>, neigh: <select> }
		var chosen = {}; // type -> { district: '', neigh: '' }
		var saved       = cfg.saved || {}; // logged-in user's saved values for prefill
		var chosenState = {};              // type -> province that chosen[] belongs to
		var updateQueue = Promise.resolve();
		var pendingUpdates = 0;
		var lastUpdateError = null;
		var lastQueuedSnapshot = '';
		var resumePlaceOrder = false;
		var waitingForPlaceOrder = false;

		function byId( id ) { return document.getElementById( id ); }
		function savedFor( type ) { return saved[ type ] || {}; }
		function seedChosen( type ) {
			if ( ! chosen[ type ] ) {
				var s = savedFor( type );
				chosen[ type ] = { district: s.district || '', neigh: s.neighborhood || '' };
				chosenState[ type ] = s.state || '';
			}
			return chosen[ type ];
		}
		// Fall back to the saved province so the district lookup works even before
		// WooCommerce has populated the native #billing-state select.
		function stateVal( type ) {
			var s = byId( type + '-state' );
			var v = s ? s.value : '';
			return v || savedFor( type ).state || '';
		}
		function cityInput( type ) { return byId( type + '-city' ); }

		function sameAddressSource() {
			try {
				if ( w.wp && w.wp.data && typeof w.wp.data.select === 'function' ) {
					var checkout = w.wp.data.select( 'wc/store/checkout' );
					var cart = w.wp.data.select( 'wc/store/cart' );
					if (
						checkout
						&& typeof checkout.getUseShippingAsBilling === 'function'
						&& checkout.getUseShippingAsBilling()
					) {
						return 'shipping';
					}
					if (
						( checkout && typeof checkout.prefersCollection === 'function' && checkout.prefersCollection() )
						|| ( cart && typeof cart.getNeedsShipping === 'function' && ! cart.getNeedsShipping() )
					) {
						return 'billing';
					}
				}
			} catch ( e ) {}

			var visible = TYPES.filter( function ( type ) {
				var box = byId( 'codela-addr-blocks-' + type );
				return box && box.offsetParent !== null;
			} );
			return 1 === visible.length ? visible[0] : '';
		}

		// React-controlled inputs ignore `input.value = x`; use the native setter
		// then dispatch events so WooCommerce's ValidatedTextInput picks it up.
		function setNativeValue( input, value ) {
			try {
				var proto = w.HTMLInputElement && w.HTMLInputElement.prototype;
				var desc  = proto && Object.getOwnPropertyDescriptor( proto, 'value' );
				if ( desc && desc.set ) { desc.set.call( input, value ); }
				else { input.value = value; }
			} catch ( e ) { try { input.value = value; } catch ( e2 ) {} }
			try {
				input.dispatchEvent( new Event( 'input',  { bubbles: true } ) );
				input.dispatchEvent( new Event( 'change', { bubbles: true } ) );
			} catch ( e ) {}
		}

		function setCity( type, val ) {
			var input = cityInput( type );
			if ( input ) { setNativeValue( input, val ); }
		}

		function pushExt( type, force ) {
			TYPES.forEach( seedChosen );
			var p = {};
			p.same_address_source            = sameAddressSource();
			TYPES.forEach( function ( addressType ) {
				p[ addressType + '_state' ]        = stateVal( addressType );
				p[ addressType + '_district' ]     = chosen[ addressType ].district || '';
				p[ addressType + '_neighborhood' ] = chosen[ addressType ].neigh    || '';
			} );
			var snapshot = JSON.stringify( p );
			if ( ! force && snapshot === lastQueuedSnapshot ) {
				return updateQueue;
			}
			lastQueuedSnapshot = snapshot;

			pendingUpdates++;
			var task = updateQueue
				.catch( function () {
					// A failed snapshot must not prevent a newer selection from
					// being attempted.
				} )
				.then( function () {
					if ( ! blocks || typeof blocks.extensionCartUpdate !== 'function' ) {
						return Promise.reject( new Error( 'codela-address-update-unavailable' ) );
					}
					return Promise.resolve( blocks.extensionCartUpdate( {
						namespace: 'codela-address',
						data: p
					} ) );
				} )
				.then(
					function ( result ) {
						pendingUpdates--;
						lastUpdateError = null;
						return result;
					},
					function ( error ) {
						pendingUpdates--;
						lastUpdateError = error || new Error( 'codela-address-update-failed' );
						if ( lastQueuedSnapshot === snapshot ) {
							lastQueuedSnapshot = '';
						}
						return Promise.reject( lastUpdateError );
					}
				);
			updateQueue = task;
			task.catch( function () {} );
			return task;
		}

		function ajax( action, params ) {
			return new Promise( function ( resolve ) {
				$.ajax( {
					url: cfg.ajaxUrl, method: 'POST', dataType: 'json',
					data: $.extend( { action: action, nonce: cfg.nonce }, params ),
					success: function ( r ) { resolve( ( r && r.success && r.data && r.data.items ) ? r.data.items : [] ); },
					error: function () { resolve( [] ); }
				} );
			} );
		}

		function fill( sel, items, placeholder, current ) {
			sel.innerHTML = '';
			var o0 = document.createElement( 'option' );
			o0.value = ''; o0.textContent = placeholder;
			sel.appendChild( o0 );
			( items || [] ).forEach( function ( it ) {
				var o = document.createElement( 'option' );
				o.value = it; o.textContent = it;
				sel.appendChild( o );
			} );
			if ( current ) { sel.value = current; }
		}

		// Replicate WooCommerce's native select markup so our dropdowns inherit the
		// block theme styling (full width, height, floating label, dropdown arrow)
		// and visually match the country/province selects.
		function field( labelText ) {
			var wrap = document.createElement( 'div' );
			wrap.className = 'wc-block-components-address-form__codela-cascade';
			wrap.style.gridColumn = '1 / -1';
			wrap.style.width = '100%';
			wrap.style.marginTop = '16px';

			var sc = document.createElement( 'div' );
			sc.className = 'wc-blocks-components-select';

			var cont = document.createElement( 'div' );
			cont.className = 'wc-blocks-components-select__container';

			var label = document.createElement( 'label' );
			label.className = 'wc-blocks-components-select__label';
			label.textContent = labelText;

			var sel = document.createElement( 'select' );
			sel.className = 'wc-blocks-components-select__select';
			sel.setAttribute( 'size', '1' );
			sel.setAttribute( 'aria-required', 'true' );

			cont.appendChild( label );
			cont.appendChild( sel );
			cont.insertAdjacentHTML(
				'beforeend',
				'<svg viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg" width="24" height="24" class="wc-blocks-components-select__expand" aria-hidden="true" focusable="false"><path d="M17.5 11.6L12 16l-5.5-4.4.9-1.2L12 14l4.5-3.6 1 1.2z"></path></svg>'
			);
			sc.appendChild( cont );
			wrap.appendChild( sc );
			return { wrap: wrap, sel: sel };
		}

		function loadDistricts( type ) {
			var f = els[ type ];
			if ( ! f ) { return; }
			var st = stateVal( type );
			fill( f.district, [], i18n.loading || 'Loading…' );
			fill( f.neigh, [], i18n.selectNeighborhood || 'Select neighborhood' );
			if ( ! st ) {
				fill( f.district, [], i18n.selectDistrict || 'Select district' );
				return;
			}
			ajax( 'codela_address_get_districts', { state: st } ).then( function ( items ) {
				if ( els[ type ] && els[ type ].district !== f.district ) { return; } // re-injected
				var input = cityInput( type );
				var nativeDistrict = input ? input.value : '';
				if ( nativeDistrict && nativeDistrict !== chosen[ type ].district ) {
					// The current Blocks/Woo session is newer than the localized
					// profile fallback. Never restore an older profile district
					// over the native checkout city after a reload.
					chosen[ type ].district = nativeDistrict;
					chosen[ type ].neigh    = '';
					chosenState[ type ]     = st;
				}
				var cur = nativeDistrict || chosen[ type ].district;
				fill( f.district, items, i18n.selectDistrict || 'Select district', cur );
				if ( cur && f.district.value === cur ) {
					chosen[ type ].district = cur;
					setCity( type, cur ); // sync native billing_city so it is saved
					loadNeighborhoods( type );
				} else if ( cur ) {
					chosen[ type ].district = '';
					chosen[ type ].neigh    = '';
					setCity( type, '' );
					pushExt( type );
				}
			} );
		}

		function loadNeighborhoods( type ) {
			var f = els[ type ];
			if ( ! f ) { return; }
			var dv = chosen[ type ].district;
			fill( f.neigh, [], i18n.loading || 'Loading…' );
			if ( ! dv ) {
				fill( f.neigh, [], i18n.selectNeighborhood || 'Select neighborhood' );
				return;
			}
			ajax( 'codela_address_get_neighborhoods', { state: stateVal( type ), district: dv } ).then( function ( items ) {
				if ( els[ type ] && els[ type ].neigh !== f.neigh ) { return; }
				fill( f.neigh, items, i18n.selectNeighborhood || 'Select neighborhood', chosen[ type ].neigh || '' );
				if (
					f.district.value
					&& f.neigh.value
					&& f.district.value === chosen[ type ].district
					&& f.neigh.value === chosen[ type ].neigh
				) {
					// Initial saved values are now confirmed against the loaded
					// options. Queue a snapshot even if the shopper never touches
					// either select before placing the order.
					pushExt( type );
				} else if ( chosen[ type ].neigh && ! f.neigh.value ) {
					chosen[ type ].neigh = '';
					pushExt( type );
				}
			} );
		}

		function bindStateListener( type ) {
			var stateSel = byId( type + '-state' );
			if ( ! stateSel || stateSel.getAttribute( 'data-codela-bound' ) ) { return; }
			stateSel.setAttribute( 'data-codela-bound', '1' );
			stateSel.addEventListener( 'change', function () {
				seedChosen( type );
				var now = stateSel.value;
				// WooCommerce also fires a change event while populating the saved
				// address. Only clear the prefilled district/neighborhood when the
				// province actually differs from the one they belong to — otherwise
				// the initial (programmatic) change would wipe the prefill.
				if ( now !== chosenState[ type ] ) {
					chosenState[ type ]     = now;
					chosen[ type ].district = '';
					chosen[ type ].neigh    = '';
					setCity( type, '' );
					pushExt( type );
				}
				loadDistricts( type );
			} );
		}

		function enhance( type ) {
			var input = cityInput( type );
			if ( ! input ) { return; } // this address type not present
			bindStateListener( type ); // keep province listener bound across re-renders

			var row = input.closest( '.wc-block-components-text-input' ) || input.parentElement;
			if ( ! row ) { return; }

			var id = 'codela-addr-blocks-' + type;
			if ( byId( id ) ) {
				if ( row.style.display !== 'none' ) { row.style.display = 'none'; } // keep native city hidden
				// Safety: re-apply the chosen district if a re-render dropped the
				// select's value (options are already loaded at this point).
				var dsel = els[ type ] && els[ type ].district;
				if ( dsel && chosen[ type ] && chosen[ type ].district && dsel.value !== chosen[ type ].district ) {
					dsel.value = chosen[ type ].district;
				}
				return;
			}
			seedChosen( type );

			var box = document.createElement( 'div' );
			box.id = id;
			box.className = 'codela-addr-blocks';
			box.style.gridColumn = '1 / -1'; // span the full address-form grid width
			box.style.width = '100%';

			var d = field( i18n.district || 'District' );
			var n = field( i18n.neighborhood || 'Neighborhood' );
			box.appendChild( d.wrap );
			box.appendChild( n.wrap );

			row.style.display = 'none';
			row.parentNode.insertBefore( box, row.nextSibling );
			els[ type ] = { district: d.sel, neigh: n.sel };

			d.sel.addEventListener( 'change', function () {
				clearCascadeError( type );
				chosen[ type ].district = d.sel.value;
				chosen[ type ].neigh    = '';
				setCity( type, d.sel.value );
				loadNeighborhoods( type );
				pushExt( type );
			} );
			n.sel.addEventListener( 'change', function () {
				clearCascadeError( type );
				chosen[ type ].neigh = n.sel.value;
				pushExt( type );
			} );

			loadDistricts( type );
		}

		function enhanceAll() {
			TYPES.forEach( function ( t ) { try { enhance( t ); } catch ( e ) {} } );
		}

		function clearCascadeError( type ) {
			var box = byId( 'codela-addr-blocks-' + type );
			if ( ! box ) { return; }
			var error = box.querySelector( '.codela-addr-blocks__error' );
			if ( error ) { error.remove(); }
			if ( els[ type ] ) {
				els[ type ].district.removeAttribute( 'aria-invalid' );
				els[ type ].neigh.removeAttribute( 'aria-invalid' );
			}
		}

		function showCascadeError( type, select, message ) {
			var box = byId( 'codela-addr-blocks-' + type );
			if ( ! box ) { return; }
			clearCascadeError( type );
			select.setAttribute( 'aria-invalid', 'true' );
			var error = document.createElement( 'div' );
			error.className = 'codela-addr-blocks__error wc-block-components-validation-error';
			error.setAttribute( 'role', 'alert' );
			error.textContent = message;
			box.appendChild( error );
			try {
				select.focus();
				select.scrollIntoView( { behavior: 'smooth', block: 'center' } );
			} catch ( e ) {}
		}

		function validateVisibleCascades() {
			for ( var i = 0; i < TYPES.length; i++ ) {
				var type = TYPES[ i ];
				var box  = byId( 'codela-addr-blocks-' + type );
				var pair = els[ type ];
				if ( ! box || ! pair || box.offsetParent === null ) { continue; }
				if ( ! pair.district.value ) {
					showCascadeError( type, pair.district, i18n.selectDistrict || 'Select district' );
					return false;
				}
				if ( ! pair.neigh.value ) {
					showCascadeError( type, pair.neigh, i18n.selectNeighborhood || 'Select neighborhood' );
					return false;
				}
			}
			return true;
		}

		function showAddressSyncNotice( message, isError ) {
			var target = null;
			for ( var i = 0; i < TYPES.length; i++ ) {
				var candidate = byId( 'codela-addr-blocks-' + TYPES[ i ] );
				if ( candidate && candidate.offsetParent !== null ) {
					target = candidate;
					break;
				}
			}
			if ( ! target ) { return; }
			TYPES.forEach( clearCascadeError );
			var notice = document.createElement( 'div' );
			notice.className = 'codela-addr-blocks__error'
				+ ( isError ? ' wc-block-components-validation-error' : '' );
			notice.setAttribute( 'role', isError ? 'alert' : 'status' );
			notice.textContent = message;
			target.appendChild( notice );
		}

		function retryCurrentAddressUpdates() {
			lastUpdateError = null;
			var type = els.billing ? 'billing' : ( els.shipping ? 'shipping' : 'billing' );
			pushExt( type, true );
		}

		function waitForAddressUpdates() {
			var snapshot = updateQueue;
			return snapshot.then(
				function () {
					if ( snapshot !== updateQueue || pendingUpdates > 0 ) {
						return waitForAddressUpdates();
					}
					if ( lastUpdateError ) {
						return Promise.reject( lastUpdateError );
					}
					return true;
				},
				function ( error ) {
					if ( snapshot !== updateQueue || pendingUpdates > 0 ) {
						return waitForAddressUpdates();
					}
					return Promise.reject( error || lastUpdateError );
				}
			);
		}

		function setSelectValue( sel, value ) {
			try {
				var proto = w.HTMLSelectElement && w.HTMLSelectElement.prototype;
				var desc  = proto && Object.getOwnPropertyDescriptor( proto, 'value' );
				if ( desc && desc.set ) { desc.set.call( sel, value ); }
				else { sel.value = value; }
			} catch ( e ) { try { sel.value = value; } catch ( e2 ) {} }
			try { sel.dispatchEvent( new Event( 'change', { bubbles: true } ) ); } catch ( e ) {}
		}

		// The saved-address picker (checkout-pro-blocks.js) hands us the province,
		// district and neighborhood of the selected address. We set the province
		// first (chosenState is preset so the change listener does not clear), then
		// load + preselect the district and neighborhood.
		function onFillAddress( e ) {
			try {
				var det  = ( e && e.detail ) || {};
				var type = det.type || 'billing';
				seedChosen( type );
				if ( det.state ) { chosenState[ type ] = det.state; }
				chosen[ type ].district = det.district || '';
				chosen[ type ].neigh    = det.neighborhood || '';
				var ss = byId( type + '-state' );
				if ( ss && det.state && ss.value !== det.state ) { setSelectValue( ss, det.state ); }
				setCity( type, det.district || '' );
				// Do not send the imported values until the dependent option lists
				// confirm that both district and neighborhood are valid. The
				// visible loading/empty selects keep Place Order blocked meanwhile.
				loadDistricts( type );
			} catch ( err ) {}
		}

		function isCheckoutSubmitting() {
			var form = document.querySelector( '.wc-block-checkout__form, .wp-block-woocommerce-checkout' );
			if ( form && ( form.classList.contains( 'is-loading' ) || form.classList.contains( 'is-disabled' ) ) ) return true;
			var btn = document.querySelector( '.wc-block-components-checkout-place-order-button' );
			if ( btn && ( btn.disabled || btn.getAttribute( 'aria-disabled' ) === 'true' || btn.classList.contains( 'is-loading' ) ) ) return true;
			var main = document.querySelector( '.wc-block-checkout__main' );
			if ( main && main.classList.contains( 'wc-block-checkout__main--disabled' ) ) return true;
			return false;
		}

		function boot() {
			document.addEventListener( 'codela:fill-address', onFillAddress );
			enhanceAll();
			var host = document.querySelector( '.wp-block-woocommerce-checkout' ) || document.body;
			var obs = null;
			if ( host && w.MutationObserver ) {
				var scheduled = false;
				obs = new MutationObserver( function () {
					if ( scheduled ) { return; }
					if ( isCheckoutSubmitting() ) { return; }
					scheduled = true;
					( w.requestAnimationFrame || w.setTimeout )( function () {
						scheduled = false;
						enhanceAll();
					}, 50 );
				} );
				obs.observe( host, { childList: true, subtree: true } );
			}

			// Disconnect observer when Place Order is clicked to prevent DOM fights.
			document.addEventListener( 'click', function ( e ) {
				var btn = e.target && e.target.closest
					? e.target.closest( '.wc-block-components-checkout-place-order-button, .wc-block-checkout__actions button[type="submit"]' )
					: null;
				if ( ! btn ) { return; }
				if ( ! btn.closest( '.wp-block-woocommerce-checkout, .wc-block-checkout' ) ) { return; }
				var resumed = resumePlaceOrder;
				resumePlaceOrder = false;
				if ( ! validateVisibleCascades() ) {
					e.preventDefault();
					e.stopImmediatePropagation();
					return;
				}
				if ( ! resumed ) {
					var source = sameAddressSource();
					// Force one fresh full snapshot for every payment attempt.
					// A declined/failed gateway attempt clears the server-side
					// extension session before the shopper can retry, while the UI
					// still contains the same selections and would otherwise be
					// deduplicated.
					pushExt( source || ( els.billing ? 'billing' : 'shipping' ), true );
				}
				if ( ! resumed && ( pendingUpdates > 0 || lastUpdateError ) ) {
					e.preventDefault();
					e.stopImmediatePropagation();
					if ( waitingForPlaceOrder ) { return; }
					waitingForPlaceOrder = true;
					if ( lastUpdateError && 0 === pendingUpdates ) {
						retryCurrentAddressUpdates();
					}
					showAddressSyncNotice(
						i18n.waitForAddress || 'Address options are still loading. Please wait.',
						false
					);
					waitForAddressUpdates().then(
						function () {
							waitingForPlaceOrder = false;
							TYPES.forEach( clearCascadeError );
							if ( ! validateVisibleCascades() ) { return; }
							resumePlaceOrder = true;
							btn.click();
						},
						function () {
							waitingForPlaceOrder = false;
							showAddressSyncNotice(
								i18n.syncError || 'Address could not be saved. Please try again.',
								true
							);
						}
					);
					return;
				}
				if ( obs ) { obs.disconnect(); }
				w.setTimeout( function () {
					if ( obs && host ) {
						try {
							obs.observe( host, { childList: true, subtree: true } );
							enhanceAll();
						} catch ( ex ) {}
					}
				}, 8000 );
			}, true );
		}

		if ( document.readyState === 'loading' ) {
			document.addEventListener( 'DOMContentLoaded', boot );
		} else {
			boot();
		}
	} catch ( e ) {
		if ( window.console && console.warn ) {
			console.warn( 'codela-address-blocks init failed', e );
		}
	}
})();
