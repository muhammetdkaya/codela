/**
 * Checkout Pro — WooCommerce Blocks Checkout (Layer 1)
 *
 * The invoice/tax fields (customer type, personal ID, business ID, tax office,
 * company name) are registered server-side as native WooCommerce additional
 * checkout fields, so they already render and save in the block checkout.
 *
 * This script only restores the conditional visibility that the classic
 * checkout JS provides:
 *   - individual  → show personal ID, hide company fields
 *   - company     → hide personal ID, show company fields
 *
 * Design goals:
 *   - No build step, no jQuery, no @woocommerce/blocks-* dependency.
 *   - Fail-safe: if our fields cannot be positively identified, do nothing and
 *     leave every field visible (the pre-existing behaviour). Never hide a
 *     field we are not sure about.
 *   - Survive React re-renders via a MutationObserver + delegated change event.
 */
(function () {
	'use strict';

	var cfg = window.codelaCheckoutProBlocks || {};
	if ( ! cfg.invoiceFieldsEnabled ) {
		return;
	}

	// ── Place Order guard: simple flag set INSTANTLY on click (no DOM queries) ──
	var submitting = false;

	// Is WooCommerce currently submitting the order? The instant `submitting`
	// flag covers the synchronous click→render gap; the DOM checks cover the
	// longer in-flight period (the button stays in its loading state). While this
	// returns true we never run apply(), so our DOM work can't race React's
	// submission flow (the root cause of the frozen Place Order button).
	function isCheckoutSubmitting() {
		if ( submitting ) { return true; }
		var form = document.querySelector( '.wc-block-checkout__form, .wp-block-woocommerce-checkout' );
		if ( form && ( form.classList.contains( 'is-loading' ) || form.classList.contains( 'is-disabled' ) ) ) { return true; }
		var btn = document.querySelector( '.wc-block-components-checkout-place-order-button' );
		if ( btn && ( btn.disabled || btn.getAttribute( 'aria-disabled' ) === 'true' || btn.classList.contains( 'is-loading' ) ) ) { return true; }
		var main = document.querySelector( '.wc-block-checkout__main' );
		if ( main && main.classList.contains( 'wc-block-checkout__main--disabled' ) ) { return true; }
		return false;
	}

	// Short id fragments Woo embeds in the rendered field ids (e.g. an input
	// id like "codela/cp_business_id" or a prefixed variant). We match by
	// substring so we don't depend on the exact, version-specific id shape.
	var keys = cfg.fieldKeys || {
		customer_type: 'cp_customer_type',
		personal_id : 'cp_personal_id',
		business_id : 'cp_business_id',
		tax_office  : 'cp_tax_office',
		company_name: 'cp_company_name',
		billing_address_id: 'cp_billing_address_id',
		shipping_address_id: 'cp_shipping_address_id'
	};


	var COMPANY_ONLY    = [ keys.business_id, keys.tax_office, keys.company_name ];
	var INTERNAL_FIELDS = [ keys.billing_address_id, keys.shipping_address_id ];

	var saved       = cfg.saved || {};      // logged-in user's saved invoice values
	var addresses   = cfg.addresses || [];  // saved-address book (Layer 3 picker)
	var pi18n       = cfg.i18n || {};
	var ajaxUrl     = cfg.ajaxUrl || '';
	var nonce       = cfg.nonce || '';
	var addrNonce   = cfg.addressNonce || '';
	var useSelects  = !! cfg.addressSelects;
	var maxAddr     = parseInt( cfg.maxAddresses || 5, 10 );
	var savedDeliveryAvailable = addresses.some( function ( addr ) {
		return addressSupports( addr, 'shipping' );
	} );
	var allowDifferentShipping = cfg.allowDifferentShipping !== false || savedDeliveryAvailable;
	var schema      = cfg.checkoutSchema || {};
	var fieldLabels = cfg.fieldLabels || {};
	var prefilled    = false;
	var pickerFilled = false;
	var scheduled    = false;
	var selectedAddressId = '';
	var selectedShippingId = '';
	var shippingSelectionExplicit = false;
	var activePickerContext = 'billing';
	var drawerUsage = null;
	var enhancedReady = false;
	var customerUpdateQueue = Promise.resolve();
	var editingAddressId = null;
	var drawerBuilt = false;
	var districtRequestToken = 0;
	var neighborhoodRequestToken = 0;

	// React-controlled inputs ignore `el.value = x`; use the native setter then
	// dispatch events so WooCommerce's field components pick up the value.
	function nativeSet( el, value ) {
		value = value == null ? '' : String( value );
		if ( String( el.value == null ? '' : el.value ) === value ) { return; }
		try {
			var proto = el.tagName === 'SELECT'
				? window.HTMLSelectElement.prototype
				: ( el.tagName === 'TEXTAREA' ? window.HTMLTextAreaElement.prototype : window.HTMLInputElement.prototype );
			var desc  = Object.getOwnPropertyDescriptor( proto, 'value' );
			if ( desc && desc.set ) { desc.set.call( el, value ); }
			else { el.value = value; }
		} catch ( e ) { try { el.value = value; } catch ( e2 ) {} }
		try {
			el.dispatchEvent( new Event( 'input',  { bubbles: true } ) );
			el.dispatchEvent( new Event( 'change', { bubbles: true } ) );
		} catch ( e ) {}
	}

	function escHtml( value ) {
		return String( value == null ? '' : value ).replace( /[&<>"']/g, function ( m ) {
			return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' }[ m ];
		} );
	}

	function isSet( value ) {
		return value !== false && value !== '0' && value !== '' && value !== 0 && value !== undefined && value !== null;
	}

	function schemaEnabled( key, fallback ) {
		return schema[ key ] !== undefined ? isSet( schema[ key ] ) : fallback;
	}

	function formValue( id ) {
		var el = document.getElementById( id );
		return el ? ( el.value || '' ) : '';
	}

	function setFormValue( id, value ) {
		var el = document.getElementById( id );
		if ( el ) { el.value = value == null ? '' : value; }
	}

	function ajaxPost( action, data, addressNonce ) {
		if ( ! ajaxUrl ) {
			return Promise.reject( new Error( 'missing_ajax_url' ) );
		}
		var body = new URLSearchParams();
		body.append( 'action', action );
		body.append( 'nonce', addressNonce ? addrNonce : nonce );
		data = data || {};
		for ( var key in data ) {
			if ( data.hasOwnProperty( key ) ) {
				body.append( key, data[ key ] == null ? '' : data[ key ] );
			}
		}
		return window.fetch( ajaxUrl, {
			method: 'POST',
			credentials: 'same-origin',
			headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
			body: body.toString()
		} ).then( function ( response ) {
			return response.json().catch( function () {
				return { success: false, data: { message: response.statusText || 'request_failed' } };
			} );
		} );
	}

	function findAddress( id ) {
		for ( var i = 0; i < addresses.length; i++ ) {
			if ( String( addresses[ i ].id ) === String( id ) ) { return addresses[ i ]; }
		}
		return null;
	}

	function addressSupports( addr, context ) {
		var usage = addr && Array.isArray( addr.usage ) ? addr.usage : [ 'billing', 'shipping' ];
		return usage.indexOf( context ) !== -1;
	}

	function validationState( addr, context ) {
		var validation = addr && addr.validation && addr.validation[ context ];
		if ( ! validation || validation.applicable === false ) {
			return { applicable: !! addr && addressSupports( addr, context ), valid: true, errors: [] };
		}
		return {
			applicable: validation.applicable !== false,
			valid: validation.valid !== false,
			errors: Array.isArray( validation.errors ) ? validation.errors : []
		};
	}

	function addressIncomplete( addr, context ) {
		var state = validationState( addr, context );
		return state.applicable && ! state.valid;
	}

	function validationStatusText( addr, context ) {
		var labels = [];
		validationState( addr, context ).errors.forEach( function ( error ) {
			var label = error && error.label ? String( error.label ) : '';
			if ( label && labels.indexOf( label ) === -1 ) { labels.push( label ); }
		} );
		return labels.length
			? String( pi18n.missingFields || 'Missing or invalid: %s' ).replace( '%s', labels.join( ', ' ) )
			: ( pi18n.incomplete || 'Incomplete information' );
	}

	function checkoutStoreActions() {
		if ( ! window.wp || ! window.wp.data || typeof window.wp.data.dispatch !== 'function' ) {
			return null;
		}
		try {
			return window.wp.data.dispatch( 'wc/store/checkout' );
		} catch ( e ) {
			return null;
		}
	}

	function cartStoreActions() {
		if ( ! window.wp || ! window.wp.data || typeof window.wp.data.dispatch !== 'function' ) {
			return null;
		}
		try {
			return window.wp.data.dispatch( 'wc/store/cart' );
		} catch ( e ) {
			return null;
		}
	}

	function cartStoreSelectors() {
		if ( ! window.wp || ! window.wp.data || typeof window.wp.data.select !== 'function' ) {
			return null;
		}
		try {
			return window.wp.data.select( 'wc/store/cart' );
		} catch ( e ) {
			return null;
		}
	}

	function checkoutStoreSelectors() {
		if ( ! window.wp || ! window.wp.data || typeof window.wp.data.select !== 'function' ) {
			return null;
		}
		try {
			return window.wp.data.select( 'wc/store/checkout' );
		} catch ( e ) {
			return null;
		}
	}

	function setAdditionalFieldValue( fieldId, fragment, value ) {
		setBySuffix( fragment, value );
		var actions = checkoutStoreActions();
		var selectors = checkoutStoreSelectors();
		if ( ! actions || typeof actions.setAdditionalFields !== 'function' ) { return; }
		var current = selectors && typeof selectors.getAdditionalFields === 'function'
			? selectors.getAdditionalFields()
			: {};
		value = value == null ? '' : String( value );
		if ( current && String( current[ fieldId ] == null ? '' : current[ fieldId ] ) === value ) { return; }
		var next = Object.assign( {}, current || {} );
		next[ fieldId ] = value;
		try { actions.setAdditionalFields( next ); } catch ( e ) {}
	}

	function storeAddress( addr, context ) {
		var d = addr && addr.data ? addr.data : {};
		var inv = addr && addr.invoice ? addr.invoice : {};
		var district = d.district || d.city || '';
		var company = context === 'billing' && ( inv.customer_type || ( addr && addr.type ) ) === 'company'
			? ( inv.company_name || d.company || '' )
			: ( context === 'billing' ? ( d.company || '' ) : '' );
		var out = {
			first_name: d.first_name || '',
			last_name: d.last_name || '',
			company: company,
			address_1: d.address_1 || '',
			address_2: d.address_2 || '',
			city: district,
			state: d.state || '',
			postcode: d.postcode || '',
			country: d.country || cfg.regionCountry || '',
			phone: d.phone || ''
		};
		if ( context === 'billing' ) {
			out.email = d.email || '';
		}
		return out;
	}

	function persistStoreAddress( context, addr ) {
		var actions = cartStoreActions();
		if ( ! actions ) { return Promise.resolve( false ); }
		var value = storeAddress( addr, context );
		var setter = context === 'shipping' ? actions.setShippingAddress : actions.setBillingAddress;
		if ( typeof setter !== 'function' ) { return Promise.resolve( false ); }

		try { setter( value ); } catch ( e ) { return Promise.resolve( false ); }
		if ( typeof actions.updateCustomerData !== 'function' ) {
			return Promise.resolve( true );
		}

		var request = context === 'shipping'
			? { shipping_address: value }
			: { billing_address: value };
		customerUpdateQueue = customerUpdateQueue
			.catch( function () { return false; } )
			.then( function () {
				try {
					return actions.updateCustomerData( request, true, context === 'shipping' );
				} catch ( e ) {
					return Promise.reject( e );
				}
			} )
			.then( function () { return true; } )
			.catch( function () { return false; } );
		return customerUpdateQueue;
	}

	function deliveryAddressRequired() {
		var cart = cartStoreSelectors();
		var checkout = checkoutStoreSelectors();
		var needsShipping = isSet( cfg.needsShipping );
		if ( cart && typeof cart.getNeedsShipping === 'function' ) {
			needsShipping = needsShipping || !! cart.getNeedsShipping();
		}
		var collection = checkout && typeof checkout.prefersCollection === 'function'
			? !! checkout.prefersCollection()
			: false;
		return allowDifferentShipping && ( savedDeliveryAvailable || needsShipping ) && ! collection;
	}

	function guardIncompleteCheckoutAddresses() {
		if ( ! addresses.length ) { return true; }
		var contexts = [ 'billing' ];
		if ( deliveryAddressRequired() ) { contexts.unshift( 'shipping' ); }

		for ( var i = 0; i < contexts.length; i++ ) {
			var context = contexts[ i ];
			var id = context === 'shipping' ? selectedShippingId : selectedAddressId;
			var addr = id ? findAddress( id ) : null;
			if ( addr && ! addressIncomplete( addr, context ) ) { continue; }

			updateAddressSummary( context );
			var section = document.getElementById( context === 'shipping' ? 'codela-checkout-delivery-summary' : 'codela-checkout-billing-summary' );
			if ( section ) {
				section.classList.add( 'codela-address-needs-attention' );
				if ( typeof section.scrollIntoView === 'function' ) {
					section.scrollIntoView( { behavior: 'smooth', block: 'center' } );
				}
				window.setTimeout( function () {
					var marked = document.querySelectorAll( '.codela-address-needs-attention' );
					for ( var j = 0; j < marked.length; j++ ) {
						marked[ j ].classList.remove( 'codela-address-needs-attention' );
					}
				}, 900 );
			}
			return false;
		}
		return true;
	}

	function keepBillingAndShippingSeparate() {
		var actions = checkoutStoreActions();
		if ( actions && typeof actions.__internalSetUseShippingAsBilling === 'function' ) {
			try { actions.__internalSetUseShippingAsBilling( false ); } catch ( e ) {}
		}
	}

	function defaultAddressId() {
		if ( ! addresses.length ) { return ''; }
		var curType = cfg.currentCustomerType || 'individual';
		var defaults = cfg.defaultAddresses || {};
		var target = defaults[ curType ] || '';
		if ( target && findAddress( target ) && addressSupports( findAddress( target ), 'billing' ) ) { return target; }
		for ( var i = 0; i < addresses.length; i++ ) {
			if ( ( addresses[ i ].type || 'individual' ) === curType && addressSupports( addresses[ i ], 'billing' ) ) { return addresses[ i ].id; }
		}
		for ( var j = 0; j < addresses.length; j++ ) {
			if ( addressSupports( addresses[ j ], 'billing' ) ) { return addresses[ j ].id || ''; }
		}
		return '';
	}

	function defaultShippingAddressId() {
		var target = cfg.defaultShippingAddress || '';
		if ( target && findAddress( target ) && addressSupports( findAddress( target ), 'shipping' ) ) {
			return target;
		}
		for ( var i = 0; i < addresses.length; i++ ) {
			if ( addressSupports( addresses[ i ], 'shipping' ) ) { return addresses[ i ].id || ''; }
		}
		return '';
	}

	function stateLabel( stateValue ) {
		var select = document.getElementById( 'billing-state' );
		if ( select && stateValue ) {
			for ( var i = 0; i < select.options.length; i++ ) {
				if ( select.options[ i ].value === stateValue ) {
					return ( select.options[ i ].textContent || select.options[ i ].innerText || stateValue ).trim();
				}
			}
		}
		if ( select && select.selectedIndex >= 0 && select.options[ select.selectedIndex ] ) {
			return ( select.options[ select.selectedIndex ].textContent || select.options[ select.selectedIndex ].innerText || stateValue || '' ).trim();
		}
		return stateValue || '';
	}

	function patchNativeAddressCard( addr ) {
		if ( ! addr || ! addr.data ) { return; }
		var d = addr.data;
		var neighborhood = d.neighborhood || '';
		if ( ! neighborhood ) { return; }

		var scope = document.getElementById( 'billing-fields' ) || document;
		var line = scope.querySelector( '.wc-block-components-address-card__address-section--secondary' );
		if ( ! line ) { return; }
		var current = line.textContent || '';
		if ( current.indexOf( neighborhood ) !== -1 ) { return; }

		var district = d.district || d.city || '';
		var parts = [
			stateLabel( d.state || '' ),
			district,
			neighborhood,
			d.address_1 || '',
			d.address_2 || '',
			d.postcode || ''
		].filter( Boolean );
		if ( parts.length ) {
			line.textContent = parts.join( ', ' );
		}
	}

	function syncNativeBillingFormVisibility() {
		var hasAddressBook = !! ( enhancedReady && selectedAddressId );
		var scope = document.getElementById( 'billing-fields' ) || document;
		var formWrap = scope.querySelector( '.wc-block-components-address-form-wrapper' );
		var editLink = scope.querySelector( '.wc-block-components-address-card__edit' );

		if ( formWrap ) {
			formWrap.style.display = hasAddressBook ? 'none' : '';
			if ( hasAddressBook ) {
				formWrap.setAttribute( 'data-codela-cp-hidden', '1' );
			} else {
				formWrap.removeAttribute( 'data-codela-cp-hidden' );
			}
		}

		if ( editLink ) {
			editLink.style.display = hasAddressBook ? 'none' : '';
			if ( hasAddressBook ) {
				editLink.setAttribute( 'aria-hidden', 'true' );
				editLink.setAttribute( 'tabindex', '-1' );
			} else {
				editLink.removeAttribute( 'aria-hidden' );
				editLink.setAttribute( 'tabindex', '0' );
			}
		}
	}

	function invoiceFieldConfiguredVisible( frag ) {
		if ( frag === keys.personal_id ) {
			return schemaEnabled( 'show_personal_id', true );
		}
		if ( frag === keys.business_id ) {
			return schemaEnabled( 'show_business_id', true );
		}
		if ( frag === keys.tax_office ) {
			return schemaEnabled( 'show_tax_office', true );
		}
		if ( frag === keys.company_name ) {
			return schemaEnabled( 'show_company_name', true );
		}
		return true;
	}

	function syncOrderInvoiceFieldsVisibility( type ) {
		var hasAddressBook = !! selectedAddressId;
		var fragments = [
			keys.customer_type,
			keys.personal_id,
			keys.business_id,
			keys.tax_office,
			keys.company_name
		];

		fragments.forEach( function ( frag ) {
			var wrap = wrapperFor( frag );
			if ( ! wrap ) { return; }
			var profileHidden = false;
			if ( type === 'company' && frag === keys.personal_id ) {
				profileHidden = true;
			} else if ( type === 'individual' && COMPANY_ONLY.indexOf( frag ) !== -1 ) {
				profileHidden = true;
			}
			var hidden = hasAddressBook || profileHidden || ! invoiceFieldConfiguredVisible( frag );
			wrap.setAttribute( 'data-codela-cp-addressbook-hidden', hasAddressBook ? '1' : '0' );
			wrap.style.display = hidden ? 'none' : '';
		} );
		INTERNAL_FIELDS.forEach( function ( frag ) {
			var wrap = wrapperFor( frag );
			if ( ! wrap ) { return; }
			wrap.setAttribute( 'data-codela-cp-internal', '1' );
			wrap.style.display = 'none';
		} );
	}

	// Prefill the invoice fields from the user's saved values. These fields use the
	// 'order' location, which WooCommerce never prefills on its own. Runs once,
	// only fills empty fields, and never clobbers user input.
	function prefill() {
		// When the user has a saved-address book, the picker fills everything
		// (richer, per-address), so skip the flat-meta prefill.
		if ( prefilled || ( addresses && addresses.length ) ) { return; }
		var map = {
			customer_type: keys.customer_type,
			personal_id:   keys.personal_id,
			business_id:   keys.business_id,
			tax_office:    keys.tax_office,
			company_name:  keys.company_name
		};
		var anyFound = false;
		for ( var k in map ) {
			if ( ! map.hasOwnProperty( k ) ) { continue; }
			var frag = map[ k ];
			var el   = fieldControl( frag );
			if ( ! el ) { continue; }
			anyFound = true;
			if ( saved[ k ] && ! el.value ) { nativeSet( el, saved[ k ] ); }
		}
		if ( anyFound ) { prefilled = true; }
	}

	/* ── Layer 3: saved-address picker (mirrors classic checkout) ─────────── */

	function setById( id, value ) {
		var el = document.getElementById( id );
		if ( el ) { nativeSet( el, value == null ? '' : value ); }
	}
	function fieldControl( frag ) {
		if ( ! frag ) { return null; }
		var selectors = [ 'input', 'select', 'textarea' ];
		for ( var i = 0; i < selectors.length; i++ ) {
			var el = document.querySelector( selectors[ i ] + '[id*="' + frag + '"]' );
			if ( el ) { return el; }
		}
		return null;
	}
	function setBySuffix( frag, value ) {
		var el = fieldControl( frag );
		if ( el ) { nativeSet( el, value == null ? '' : value ); }
	}

	function svgEdit() {
		return '<svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M12 20h9"/><path d="M16.5 3.5a2.121 2.121 0 1 1 3 3L7 19l-4 1 1-4 12.5-12.5z"/></svg>';
	}

	function svgPlus() {
		return '<svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.25" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M12 5v14"/><path d="M5 12h14"/></svg>';
	}

	function svgTrash() {
		return '<svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><polyline points="3 6 5 6 21 6"/><path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"/><path d="M10 11v6"/><path d="M14 11v6"/><path d="M9 6V4a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v2"/></svg>';
	}

	function stateOptionsHtml() {
		var source = document.getElementById( 'billing-state' );
		if ( ! useSelects || ! source || source.tagName !== 'SELECT' ) { return ''; }
		var html = '';
		for ( var i = 0; i < source.options.length; i++ ) {
			var option = source.options[ i ];
			html += '<option value="' + escHtml( option.value ) + '">' + escHtml( option.textContent || option.innerText || '' ) + '</option>';
		}
		return html;
	}

	function inputGroup( id, label, attrs ) {
		return '<div class="codela-maa-form-group">' +
			'<label for="' + escHtml( id ) + '">' + escHtml( label ) + '</label>' +
			'<input type="text" id="' + escHtml( id ) + '"' + ( attrs || '' ) + '>' +
			'</div>';
	}

	function applyDrawerType( type ) {
		type = type === 'company' ? 'company' : 'individual';
		var buttons = document.querySelectorAll( '.codela-maa-type-btn' );
		for ( var i = 0; i < buttons.length; i++ ) {
			buttons[ i ].classList.toggle( 'is-active', buttons[ i ].getAttribute( 'data-type' ) === type );
		}
		var individual = document.getElementById( 'codela-maa-inv-individual' );
		var company = document.getElementById( 'codela-maa-inv-company' );
		if ( individual ) { individual.style.display = type === 'company' ? 'none' : ''; }
		if ( company ) { company.style.display = type === 'company' ? '' : 'none'; }
	}

	function clearDrawerErrors() {
		var error = document.getElementById( 'codela-maa-form-error' );
		if ( error ) {
			error.hidden = true;
			error.textContent = '';
		}
		var groups = document.querySelectorAll( '#codela-maa-overlay .codela-maa-form-group.has-error' );
		for ( var i = 0; i < groups.length; i++ ) {
			groups[ i ].classList.remove( 'has-error' );
			var control = groups[ i ].querySelector( 'input, select, textarea' );
			if ( control ) { control.removeAttribute( 'aria-invalid' ); }
		}
	}

	function showDrawerError( message, fieldErrors ) {
		var error = document.getElementById( 'codela-maa-form-error' );
		if ( error ) {
			error.textContent = message || pi18n.checkFields || 'Please check the highlighted fields.';
			error.hidden = false;
		}
		var fieldMap = {
			first_name: 'codela-maa-form-fname',
			last_name: 'codela-maa-form-lname',
			address_1: 'codela-maa-form-addr1',
			address_2: 'codela-maa-form-addr2',
			state: 'codela-maa-form-state',
			city: 'codela-maa-form-city',
			district: 'codela-maa-form-city',
			neighborhood: 'codela-maa-form-neighborhood',
			postcode: 'codela-maa-form-postcode',
			phone: 'codela-maa-form-phone',
			email: 'codela-maa-form-email',
			personal_id: 'codela-maa-form-personal-id',
			business_id: 'codela-maa-form-business-id',
			tax_office: 'codela-maa-form-tax-office',
			company_name: 'codela-maa-form-company-name'
		};
		var first = null;
		( Array.isArray( fieldErrors ) ? fieldErrors : [] ).forEach( function ( fieldError ) {
			var id = fieldError && fieldMap[ fieldError.field ] ? fieldMap[ fieldError.field ] : '';
			var control = id ? document.getElementById( id ) : null;
			if ( ! control ) { return; }
			control.setAttribute( 'aria-invalid', 'true' );
			var group = control.closest ? control.closest( '.codela-maa-form-group' ) : null;
			if ( group ) { group.classList.add( 'has-error' ); }
			if ( ! first ) { first = control; }
		} );
		if ( first && typeof first.focus === 'function' ) { first.focus(); }
	}

	function ensureDrawer() {
		if ( drawerBuilt || document.getElementById( 'codela-maa-overlay' ) ) {
			if ( document.body ) { document.body.classList.add( 'codela-cp-blocks-checkout' ); }
			drawerBuilt = true;
			return;
		}
		if ( document.body ) { document.body.classList.add( 'codela-cp-blocks-checkout' ); }

		var stateOptions = stateOptionsHtml();
		var stateControl = stateOptions
			? '<select id="codela-maa-form-state" autocomplete="address-level1">' + stateOptions + '</select>'
			: '<input type="text" id="codela-maa-form-state" autocomplete="address-level1">';
		var cityControl = useSelects
			? '<select id="codela-maa-form-city"><option value="">' + escHtml( pi18n.selectDistrict || 'Select district' ) + '</option></select>'
			: '<input type="text" id="codela-maa-form-city" autocomplete="address-level2">';
		var neighborhoodControl = useSelects
			? '<select id="codela-maa-form-neighborhood"><option value="">' + escHtml( pi18n.selectNeighborhood || 'Select neighborhood' ) + '</option></select>'
			: '<input type="text" id="codela-maa-form-neighborhood" autocomplete="off">';

		var showPersonalId = schemaEnabled( 'show_personal_id', true );
		var showBusinessId = schemaEnabled( 'show_business_id', true );
		var showTaxOffice = schemaEnabled( 'show_tax_office', true );
		var showCompanyName = schemaEnabled( 'show_company_name', true );

		var personalHtml = showPersonalId ? (
			'<div id="codela-maa-inv-individual" class="codela-maa-inv-section">' +
				'<div class="codela-maa-inv-divider">' + escHtml( pi18n.personalDetails || 'Personal Billing Details' ) + '</div>' +
				inputGroup( 'codela-maa-form-personal-id', fieldLabels.personal_id || '', ' maxlength="64" autocomplete="off"' ) +
			'</div>'
		) : '<div id="codela-maa-inv-individual" class="codela-maa-inv-section"></div>';

		var companyFields = '';
		if ( showCompanyName ) {
			companyFields += '<div style="grid-column:1/-1;">' + inputGroup( 'codela-maa-form-company-name', fieldLabels.company || '', ' autocomplete="organization"' ) + '</div>';
		}
		if ( showTaxOffice ) {
			companyFields += inputGroup( 'codela-maa-form-tax-office', fieldLabels.tax_office || 'Tax Office', ' autocomplete="off"' );
		}
		if ( showBusinessId ) {
			companyFields += inputGroup( 'codela-maa-form-business-id', fieldLabels.business_id || '', ' maxlength="64" autocomplete="off"' );
		}

		var html =
			'<div id="codela-maa-overlay" class="codela-maa-overlay" style="display:none;" role="dialog" aria-modal="true">' +
				'<div class="codela-maa-drawer">' +
					'<div class="codela-maa-drawer__handle"></div>' +
					'<div class="codela-maa-drawer__head">' +
						'<h3 id="codela-maa-drawer-title" class="codela-maa-drawer__title">' + escHtml( pi18n.drawerAdd || 'Add New Address' ) + '</h3>' +
						'<button type="button" id="codela-maa-close-btn" class="codela-maa-close-btn" aria-label="' + escHtml( pi18n.close || 'Close' ) + '"><svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg></button>' +
					'</div>' +
					'<div id="codela-maa-form-error" class="codela-maa-form-error" role="alert" hidden></div>' +
					inputGroup( 'codela-maa-form-label', pi18n.addressLabel || 'Address Label', ' placeholder="' + escHtml( pi18n.labelPlaceholder || 'e.g. Home, Work, Company...' ) + '" autocomplete="off"' ) +
					'<div class="codela-maa-form-group codela-maa-billing-only"><label>' + escHtml( pi18n.customerType || 'Customer Type' ) + '</label><div class="codela-maa-type-toggle">' +
						'<button type="button" class="codela-maa-type-btn is-active" data-type="individual">' + escHtml( pi18n.individual || 'Individual' ) + '</button>' +
						'<button type="button" class="codela-maa-type-btn" data-type="company">' + escHtml( pi18n.company || 'Company' ) + '</button>' +
					'</div></div>' +
					'<div class="codela-maa-form-grid">' +
						inputGroup( 'codela-maa-form-fname', pi18n.firstName || 'First Name', ' autocomplete="given-name"' ) +
						inputGroup( 'codela-maa-form-lname', pi18n.lastName || 'Last Name', ' autocomplete="family-name"' ) +
					'</div>' +
					'<div class="codela-maa-form-grid">' +
						'<div class="codela-maa-form-group"><label for="codela-maa-form-state">' + escHtml( pi18n.province || 'Province' ) + '</label>' + stateControl + '</div>' +
						'<div class="codela-maa-form-group"><label for="codela-maa-form-city">' + escHtml( pi18n.district || 'District' ) + '</label>' + cityControl + '</div>' +
						'<div class="codela-maa-form-group"><label for="codela-maa-form-neighborhood">' + escHtml( pi18n.neighborhood || 'Neighborhood' ) + '</label>' + neighborhoodControl + '</div>' +
					'</div>' +
					inputGroup( 'codela-maa-form-addr1', pi18n.street || 'Street / Road', ' placeholder="' + escHtml( pi18n.streetPlaceholder || 'Street / Road / No' ) + '" autocomplete="address-line1"' ) +
					inputGroup( 'codela-maa-form-addr2', ( pi18n.address2 || 'Apartment / Unit / Floor' ) + ' (' + ( pi18n.optional || 'optional' ) + ')', ' autocomplete="address-line2"' ) +
					'<div class="codela-maa-form-grid">' +
						inputGroup( 'codela-maa-form-postcode', pi18n.postcode || 'Postal Code', ' autocomplete="postal-code" inputmode="numeric"' ) +
						inputGroup( 'codela-maa-form-phone', pi18n.phone || 'Phone', ' autocomplete="tel"' ) +
					'</div>' +
					'<div class="codela-maa-form-group codela-maa-billing-only"><label for="codela-maa-form-email">' + escHtml( pi18n.email || 'Email' ) + '</label><input type="email" id="codela-maa-form-email" autocomplete="email"></div>' +
					personalHtml +
					'<div id="codela-maa-inv-company" class="codela-maa-inv-section" style="display:none;">' +
						'<div class="codela-maa-inv-divider">' + escHtml( pi18n.businessDetails || 'Business Billing Details' ) + '</div>' +
						'<div class="codela-maa-form-grid">' + companyFields + '</div>' +
					'</div>' +
					'<div class="codela-maa-drawer__footer">' +
						'<button type="button" id="codela-maa-save-btn" class="codela-maa-btn codela-maa-btn--primary">' + escHtml( pi18n.save || 'Save' ) + '</button>' +
						'<button type="button" id="codela-maa-cancel-btn" class="codela-maa-btn codela-maa-btn--ghost">' + escHtml( pi18n.cancel || 'Cancel' ) + '</button>' +
					'</div>' +
				'</div>' +
			'</div>';

		document.body.insertAdjacentHTML( 'beforeend', html );
		drawerBuilt = true;
		bindDrawerEvents();
	}

	function normTr( value ) {
		if ( ! value ) { return ''; }
		try { return String( value ).trim().toLocaleUpperCase( 'tr-TR' ); }
		catch ( e ) { return String( value ).trim().toUpperCase(); }
	}

	function fillDrawerSelect( id, placeholder, items, selected ) {
		var el = document.getElementById( id );
		if ( ! el || el.tagName !== 'SELECT' ) { return; }
		var selectedNorm = normTr( selected );
		var resolved = selected || '';
		items = items || [];
		for ( var i = 0; i < items.length; i++ ) {
			if ( normTr( items[ i ] ) === selectedNorm ) { resolved = items[ i ]; break; }
		}
		var html = '<option value="">' + escHtml( placeholder ) + '</option>';
		for ( var j = 0; j < items.length; j++ ) {
			html += '<option value="' + escHtml( items[ j ] ) + '">' + escHtml( items[ j ] ) + '</option>';
		}
		el.innerHTML = html;
		if ( resolved ) { el.value = resolved; }
	}

	function loadDrawerDistricts( state, selectedDistrict, selectedNeighborhood ) {
		if ( ! useSelects || ! addrNonce || ! state ) { return; }
		fillDrawerSelect( 'codela-maa-form-city', pi18n.loading || 'Loading...', [], '' );
		fillDrawerSelect( 'codela-maa-form-neighborhood', pi18n.selectNeighborhood || 'Select neighborhood', [], '' );
		var token = ++districtRequestToken;
		ajaxPost( 'codela_address_get_districts', { state: state }, true ).then( function ( res ) {
			if ( token !== districtRequestToken ) { return; }
			var items = ( res && res.success && res.data && res.data.items ) ? res.data.items : [];
			fillDrawerSelect( 'codela-maa-form-city', pi18n.selectDistrict || 'Select district', items, selectedDistrict || '' );
			var district = formValue( 'codela-maa-form-city' );
			if ( district ) { loadDrawerNeighborhoods( state, district, selectedNeighborhood || '' ); }
		} ).catch( function () {
			if ( token === districtRequestToken ) {
				fillDrawerSelect( 'codela-maa-form-city', pi18n.selectDistrict || 'Select district', [], '' );
			}
		} );
	}

	function loadDrawerNeighborhoods( state, district, selectedNeighborhood ) {
		if ( ! useSelects || ! addrNonce || ! state || ! district ) { return; }
		fillDrawerSelect( 'codela-maa-form-neighborhood', pi18n.loading || 'Loading...', [], '' );
		var token = ++neighborhoodRequestToken;
		ajaxPost( 'codela_address_get_neighborhoods', { state: state, district: district }, true ).then( function ( res ) {
			if ( token !== neighborhoodRequestToken ) { return; }
			var items = ( res && res.success && res.data && res.data.items ) ? res.data.items : [];
			fillDrawerSelect( 'codela-maa-form-neighborhood', pi18n.selectNeighborhood || 'Select neighborhood', items, selectedNeighborhood || '' );
		} ).catch( function () {
			if ( token === neighborhoodRequestToken ) {
				fillDrawerSelect( 'codela-maa-form-neighborhood', pi18n.selectNeighborhood || 'Select neighborhood', [], '' );
			}
		} );
	}

	function openDrawer( addrId, context ) {
		ensureDrawer();
		editingAddressId = addrId || null;
		var addr = editingAddressId ? findAddress( editingAddressId ) : null;
		var normalizedContext = context === 'shipping' ? 'shipping' : ( context === 'billing' ? 'billing' : '' );
		drawerUsage = addr && Array.isArray( addr.usage )
			? addr.usage.slice()
			: ( normalizedContext ? [ normalizedContext ] : [ 'billing', 'shipping' ] );
		var data = addr ? ( addr.data || {} ) : {};
		var inv = addr ? ( addr.invoice || {} ) : {};
		var type = inv.customer_type || ( addr && addr.type ) || 'individual';
		clearDrawerErrors();

		setFormValue( 'codela-maa-form-label', addr ? ( addr.label || '' ) : '' );
		setFormValue( 'codela-maa-form-fname', data.first_name || '' );
		setFormValue( 'codela-maa-form-lname', data.last_name || '' );
		setFormValue( 'codela-maa-form-addr1', data.address_1 || '' );
		setFormValue( 'codela-maa-form-addr2', data.address_2 || '' );
		setFormValue( 'codela-maa-form-postcode', data.postcode || '' );
		setFormValue( 'codela-maa-form-phone', data.phone || '' );
		setFormValue( 'codela-maa-form-email', data.email || '' );
		setFormValue( 'codela-maa-form-personal-id', inv.personal_id || '' );
		setFormValue( 'codela-maa-form-business-id', inv.business_id || '' );
		setFormValue( 'codela-maa-form-tax-office', inv.tax_office || '' );
		setFormValue( 'codela-maa-form-company-name', inv.company_name || '' );
		setFormValue( 'codela-maa-form-state', data.state || '' );

		var district = data.district || data.city || '';
		if ( useSelects && data.state ) {
			loadDrawerDistricts( data.state, district, data.neighborhood || '' );
		} else {
			setFormValue( 'codela-maa-form-city', district );
			setFormValue( 'codela-maa-form-neighborhood', data.neighborhood || '' );
		}

		applyDrawerType( type );
		var title = document.getElementById( 'codela-maa-drawer-title' );
		if ( title ) {
			title.textContent = editingAddressId
				? ( pi18n.drawerEdit || 'Edit Address' )
				: ( normalizedContext === 'shipping' ? ( pi18n.addDelivery || 'Add delivery address' ) : ( pi18n.addBilling || pi18n.drawerAdd || 'Add New Address' ) );
		}
		var save = document.getElementById( 'codela-maa-save-btn' );
		if ( save ) { save.textContent = pi18n.save || 'Save'; save.disabled = false; }

		var overlay = document.getElementById( 'codela-maa-overlay' );
		if ( overlay ) {
			overlay.classList.toggle( 'is-shipping-context', normalizedContext === 'shipping' && drawerUsage.indexOf( 'billing' ) === -1 );
			if ( document.body ) { document.body.classList.add( 'codela-cp-blocks-drawer-open' ); }
			overlay.style.display = 'flex';
			window.requestAnimationFrame( function () { overlay.classList.add( 'is-open' ); } );
		}
		document.body.style.overflow = 'hidden';
		window.setTimeout( function () {
			var first = document.getElementById( 'codela-maa-form-label' );
			if ( first ) { first.focus(); }
		}, 260 );
	}

	function closeDrawer() {
		var overlay = document.getElementById( 'codela-maa-overlay' );
		if ( overlay ) {
			overlay.classList.remove( 'is-open' );
			window.setTimeout( function () {
				if ( ! overlay.classList.contains( 'is-open' ) ) { overlay.style.display = 'none'; }
			}, 280 );
		}
		if ( document.body ) { document.body.classList.remove( 'codela-cp-blocks-drawer-open' ); }
		document.body.style.overflow = '';
		editingAddressId = null;
		drawerUsage = null;
	}

	function buildDrawerPayload() {
		var active = document.querySelector( '.codela-maa-type-btn.is-active' );
		var type = active ? active.getAttribute( 'data-type' ) : 'individual';
		type = type === 'company' ? 'company' : 'individual';
		var existing = editingAddressId ? findAddress( editingAddressId ) : null;
		var existingData = existing && existing.data ? existing.data : {};
		var countryEl = document.getElementById( 'billing-country' );
		var country = existingData.country || ( countryEl ? countryEl.value : '' ) || cfg.regionCountry || '';
		var district = formValue( 'codela-maa-form-city' );

		return {
			id: editingAddressId || '',
			label: formValue( 'codela-maa-form-label' ),
			type: type,
			usage: drawerUsage || [ 'billing', 'shipping' ],
			data: {
				first_name: formValue( 'codela-maa-form-fname' ),
				last_name: formValue( 'codela-maa-form-lname' ),
				address_1: formValue( 'codela-maa-form-addr1' ),
				address_2: formValue( 'codela-maa-form-addr2' ),
				neighborhood: formValue( 'codela-maa-form-neighborhood' ),
				city: district,
				district: district,
				state: formValue( 'codela-maa-form-state' ),
				postcode: formValue( 'codela-maa-form-postcode' ),
				phone: formValue( 'codela-maa-form-phone' ),
				email: formValue( 'codela-maa-form-email' ),
				country: country
			},
			invoice: {
				customer_type: type,
				personal_id: formValue( 'codela-maa-form-personal-id' ),
				business_id: formValue( 'codela-maa-form-business-id' ),
				tax_office: formValue( 'codela-maa-form-tax-office' ),
				company_name: formValue( 'codela-maa-form-company-name' )
			}
		};
	}

	function rebuildPicker( targetId, context ) {
		var old = document.getElementById( 'codela-cp-blocks-picker' );
		if ( old && old.parentNode ) { old.parentNode.removeChild( old ); }
		buildPicker();
		if ( targetId ) {
			if ( context === 'shipping' ) { selectShippingCard( targetId, true ); }
			else { selectCard( targetId ); }
		}
		renderPickerOverlay();
	}

	function saveAddress() {
		var button = document.getElementById( 'codela-maa-save-btn' );
		clearDrawerErrors();
		if ( button ) { button.textContent = pi18n.saving || 'Saving...'; button.disabled = true; }
		var payload = buildDrawerPayload();
		ajaxPost( 'codela_cui_save_address', { address: JSON.stringify( payload ) } ).then( function ( res ) {
			if ( res && res.success ) {
				addresses = ( res.data && res.data.list ) ? res.data.list : addresses;
				var targetId = payload.id;
				if ( ! targetId && addresses.length ) { targetId = addresses[ addresses.length - 1 ].id; }
				if ( button ) { button.textContent = pi18n.saved || 'Saved'; }
				window.setTimeout( function () {
					closeDrawer();
					rebuildPicker( targetId, activePickerContext );
				}, 300 );
				return;
			}
			var msg = ( res && res.data && ( res.data.message || res.data ) ) ? ( res.data.message || res.data ) : ( pi18n.connectionError || 'Connection error. Please try again.' );
			showDrawerError( msg, res && res.data ? res.data.field_errors : [] );
			if ( button ) { button.textContent = pi18n.save || 'Save'; button.disabled = false; }
		} ).catch( function () {
			showDrawerError( pi18n.connectionError || 'Connection error. Please try again.', [] );
			if ( button ) { button.textContent = pi18n.save || 'Save'; button.disabled = false; }
		} );
	}

	function deleteAddress( id ) {
		if ( ! id || ! window.confirm( pi18n.deleteConfirm || 'Are you sure you want to delete this address?' ) ) { return; }
		ajaxPost( 'codela_cui_delete_address', { address_id: id } ).then( function ( res ) {
			if ( res && res.success ) {
				addresses = ( res.data && res.data.list ) ? res.data.list : addresses;
				if ( selectedAddressId === String( id ) ) {
					selectedAddressId = '';
					enhancedReady = false;
				}
				if ( selectedShippingId === String( id ) ) {
					selectedShippingId = '';
					shippingSelectionExplicit = false;
				}
				rebuildPicker( selectedAddressId || defaultAddressId(), 'billing' );
				if ( ! selectedShippingId && deliveryAddressRequired() ) {
					var shippingDefault = defaultShippingAddressId();
					if ( shippingDefault ) { selectShippingCard( shippingDefault, false ); }
				}
				renderPickerOverlay();
				syncNativeBillingFormVisibility();
				return;
			}
			var msg = ( res && res.data && ( res.data.message || res.data ) ) ? ( res.data.message || res.data ) : ( pi18n.connectionError || 'Connection error. Please try again.' );
			window.alert( msg );
		} ).catch( function () {
			window.alert( pi18n.connectionError || 'Connection error. Please try again.' );
		} );
	}

	function bindDrawerEvents() {
		var overlay = document.getElementById( 'codela-maa-overlay' );
		document.addEventListener( 'click', function ( e ) {
			var target = e.target;
			if ( target.closest && target.closest( '#codela-maa-close-btn, #codela-maa-cancel-btn' ) ) {
				closeDrawer();
			} else if ( target.closest && target.closest( '.codela-maa-type-btn' ) ) {
				applyDrawerType( target.closest( '.codela-maa-type-btn' ).getAttribute( 'data-type' ) );
			} else if ( target.closest && target.closest( '#codela-maa-save-btn' ) ) {
				saveAddress();
			}
		}, true );
		if ( overlay ) {
			overlay.addEventListener( 'click', function ( e ) {
				if ( e.target === overlay ) { closeDrawer(); }
			} );
		}
		document.addEventListener( 'keydown', function ( e ) {
			if ( e.key === 'Escape' ) { closeDrawer(); }
		} );
		document.addEventListener( 'input', function ( e ) {
			var target = e.target;
			if ( ! target || ! target.closest || ! target.closest( '#codela-maa-overlay' ) ) { return; }
			target.removeAttribute( 'aria-invalid' );
			var group = target.closest( '.codela-maa-form-group' );
			if ( group ) { group.classList.remove( 'has-error' ); }
		}, true );
		document.addEventListener( 'change', function ( e ) {
			var target = e.target;
			if ( target && target.closest && target.closest( '#codela-maa-overlay' ) ) {
				target.removeAttribute( 'aria-invalid' );
				var group = target.closest( '.codela-maa-form-group' );
				if ( group ) { group.classList.remove( 'has-error' ); }
			}
			if ( ! target || ! target.id || ! useSelects ) { return; }
			if ( target.id === 'codela-maa-form-state' ) {
				loadDrawerDistricts( target.value || '', '', '' );
			} else if ( target.id === 'codela-maa-form-city' ) {
				loadDrawerNeighborhoods( formValue( 'codela-maa-form-state' ), target.value || '', '' );
			}
		}, true );
	}

	// Fill the whole checkout from one saved address: native billing fields and
	// invoice fields here; district/neighborhood are delegated to the address
	// script via a custom event (separate module owns those selects).
	function fillInvoiceFromAddress( addr ) {
		if ( ! addr ) { return; }
		var d = addr.data || {}, inv = addr.invoice || {};
		var type = inv.customer_type || addr.type || 'individual';
		type = type === 'company' ? 'company' : 'individual';

		setAdditionalFieldValue( 'codela/cp_customer_type', keys.customer_type, type );
		setAdditionalFieldValue( 'codela/cp_personal_id', keys.personal_id, type === 'individual' ? inv.personal_id : '' );
		setAdditionalFieldValue( 'codela/cp_business_id', keys.business_id, type === 'company' ? inv.business_id : '' );
		setAdditionalFieldValue( 'codela/cp_tax_office', keys.tax_office, type === 'company' ? inv.tax_office : '' );
		setAdditionalFieldValue( 'codela/cp_company_name', keys.company_name, type === 'company' ? inv.company_name : '' );
		setById( 'billing-company', type === 'company' ? ( inv.company_name || d.company || '' ) : '' );
	}

	function fillFromAddress( addr ) {
		if ( ! addr || ! addressSupports( addr, 'billing' ) ) { return; }
		var d = addr.data || {};
		setAdditionalFieldValue( 'codela/cp_billing_address_id', keys.billing_address_id, String( addr.id || '' ) );
		persistStoreAddress( 'billing', addr ).then( function ( applied ) {
			enhancedReady = enhancedReady || applied;
			syncNativeBillingFormVisibility();
		} );

		if ( d.email ) { setById( 'email', d.email ); }
		setById( 'billing-first_name', d.first_name );
		setById( 'billing-last_name',  d.last_name );
		setById( 'billing-address_1',  d.address_1 );
		if ( d.address_2 ) { setById( 'billing-address_2', d.address_2 ); }
		setById( 'billing-postcode',   d.postcode );
		setById( 'billing-phone',      d.phone );

		fillInvoiceFromAddress( addr );

		// Province / district / neighborhood — handled by address-blocks.js.
		var district = d.district || d.city || '';
		try {
			document.dispatchEvent( new CustomEvent( 'codela:fill-address', { detail: {
				type: 'billing', state: d.state || '', district: district, neighborhood: d.neighborhood || ''
			} } ) );
		} catch ( e ) {}
		// Fallback for non-TR sites where the address script is not loaded.
		if ( d.state ) { setById( 'billing-state', d.state ); }
		if ( district ) { setById( 'billing-city', district ); }
		if ( document.getElementById( 'billing-first_name' ) || cartStoreActions() ) {
			enhancedReady = true;
		}

		patchNativeAddressCard( addr );
		window.setTimeout( function () { fillInvoiceFromAddress( addr ); patchNativeAddressCard( addr ); }, 120 );
		window.setTimeout( function () { fillInvoiceFromAddress( addr ); patchNativeAddressCard( addr ); }, 450 );
		schedule(); // re-apply conditional visibility for the new customer type
	}

	function fillShippingFromAddress( addr ) {
		if ( ! addr || ! allowDifferentShipping || ! addressSupports( addr, 'shipping' ) ) { return; }
		var d = addr.data || {};
		persistStoreAddress( 'shipping', addr );
		setById( 'shipping-first_name', d.first_name );
		setById( 'shipping-last_name',  d.last_name );
		setById( 'shipping-company',    '' );
		setById( 'shipping-address_1',  d.address_1 );
		setById( 'shipping-address_2',  d.address_2 );
		setById( 'shipping-postcode',   d.postcode );
		setById( 'shipping-phone',      d.phone );
		if ( d.country ) { setById( 'shipping-country', d.country ); }

		var district = d.district || d.city || '';
		try {
			document.dispatchEvent( new CustomEvent( 'codela:fill-address', { detail: {
				type: 'shipping', state: d.state || '', district: district, neighborhood: d.neighborhood || ''
			} } ) );
		} catch ( e ) {}
		if ( d.state ) { setById( 'shipping-state', d.state ); }
		if ( district ) { setById( 'shipping-city', district ); }
	}

	function selectShippingCard( id, explicit, resolvedAddress ) {
		var selectedAddress = resolvedAddress || findAddress( id );
		if ( ! selectedAddress || ! addressSupports( selectedAddress, 'shipping' ) ) { return; }
		selectedShippingId = String( id || '' );
		keepBillingAndShippingSeparate();
		setAdditionalFieldValue( 'codela/cp_shipping_address_id', keys.shipping_address_id, selectedShippingId );
		if ( explicit ) { shippingSelectionExplicit = true; }
		var section = document.getElementById( 'codela-cp-blocks-picker' );
		if ( section ) {
			var cards = section.querySelectorAll( '.codela-cp-addr-card' );
			for ( var i = 0; i < cards.length; i++ ) {
				var selected = cards[ i ].getAttribute( 'data-addr-id' ) === selectedShippingId;
				cards[ i ].classList.toggle( 'is-shipping', selected );
				var radio = cards[ i ].querySelector( 'input[name="codela_shipping_address_id"]' );
				if ( radio ) { radio.checked = selected; }
			}
		}

		var addr = selectedAddress;
		if ( ! addr ) { return; }
		fillShippingFromAddress( addr );
		updateAddressSummary( 'shipping' );
		closePickerOverlay();
		window.setTimeout( function () { fillShippingFromAddress( addr ); }, 120 );
		window.setTimeout( function () { fillShippingFromAddress( addr ); }, 450 );
	}

	function selectCard( id ) {
		var selected = id === 'new' ? null : findAddress( id );
		if ( id !== 'new' && ( ! selected || ! addressSupports( selected, 'billing' ) ) ) { return; }
		selectedAddressId = id === 'new' ? '' : String( id || '' );
		keepBillingAndShippingSeparate();
		setAdditionalFieldValue( 'codela/cp_billing_address_id', keys.billing_address_id, selectedAddressId );
		var section = document.getElementById( 'codela-cp-blocks-picker' );
		if ( section ) {
			var cards = section.querySelectorAll( '.codela-cp-addr-card' );
			for ( var i = 0; i < cards.length; i++ ) {
				cards[ i ].classList.toggle( 'is-selected', cards[ i ].getAttribute( 'data-addr-id' ) === id );
			}
		}
		if ( id === 'new' ) { return; } // leave the form empty for manual entry
		updateAddressSummary( 'billing' );
		closePickerOverlay();
		for ( var j = 0; j < addresses.length; j++ ) {
			if ( String( addresses[ j ].id ) === String( id ) ) {
				fillFromAddress( addresses[ j ] );
				if ( ! shippingSelectionExplicit && deliveryAddressRequired() ) {
					var shippingDefault = defaultShippingAddressId();
					if ( shippingDefault ) {
						selectShippingCard( shippingDefault, false );
					} else if ( addressSupports( addresses[ j ], 'shipping' ) ) {
						selectShippingCard( id, false, addresses[ j ] );
					}
				}
				break;
			}
		}
	}

	function titleCaseFirst( value ) {
		value = String( value || '' ).trim();
		if ( ! value ) { return ''; }
		return value.charAt( 0 ).toLocaleUpperCase( 'tr-TR' ) + value.slice( 1 );
	}

	function makeCard( addr, isSelected, isShipping ) {
		var d = addr.data || {};
		var name = ( ( d.first_name || '' ) + ' ' + ( d.last_name || '' ) ).trim();
		var line = [ d.address_1, d.neighborhood, ( d.district || d.city ), d.state ].filter( Boolean ).join( ', ' );
		var typeLabel = ( addr.type === 'company' ) ? ( pi18n.company || 'Company' ) : ( pi18n.individual || 'Individual' );
		var canAdd = ! maxAddr || addresses.length < maxAddr;
		var billingIncomplete = addressIncomplete( addr, 'billing' );
		var shippingIncomplete = addressIncomplete( addr, 'shipping' );
		var incomplete = billingIncomplete || shippingIncomplete;
		var shippingChoiceHtml = allowDifferentShipping
			? '<label class="codela-shipping-choice"><input type="radio" name="codela_shipping_address_id" value="' + escHtml( addr.id ) + '"' + ( isShipping ? ' checked' : '' ) + '><span>' + escHtml( pi18n.shippingAddress || 'Shipping address' ) + '</span></label>'
			: '';

		var card = document.createElement( 'div' );
		card.className = 'codela-cp-addr-card' + ( isSelected ? ' is-selected' : '' ) + ( isShipping ? ' is-shipping' : '' ) + ( incomplete ? ' is-incomplete' : '' );
		card.setAttribute( 'data-addr-id', addr.id );
		card.setAttribute( 'data-addr-type', addr.type );
		card.innerHTML =
			'<div class="codela-radio-indicator"><svg viewBox="0 0 24 24" fill="none" stroke="white" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"></polyline></svg></div>' +
			'<div class="codela-cp-addr-card__body"><div class="codela-cp-addr-card__info">' +
			'<div class="codela-cp-addr-card__top"><strong class="codela-cp-addr-card__name"></strong>' +
			'<span class="codela-cp-addr-card__badge codela-cp-badge--' + ( addr.type === 'company' ? 'company' : 'individual' ) + '"></span>' +
			shippingChoiceHtml + '</div>' +
			'<div class="codela-cp-addr-card__line"></div>' +
			( incomplete ? '<div class="codela-cp-addr-card__error">' + escHtml( pi18n.incomplete || 'Incomplete information' ) + '</div>' : '' ) +
			'</div>' +
			'<div class="codela-maa-card__actions">' +
			'<button type="button" class="codela-maa-icon-btn codela-cp-blocks-edit" title="' + escHtml( pi18n.editAddress || 'Edit' ) + '" aria-label="' + escHtml( pi18n.editAddress || 'Edit' ) + '">' + svgEdit() + '</button>' +
			( canAdd ? '<button type="button" class="codela-maa-icon-btn codela-cp-blocks-add" title="' + escHtml( pi18n.newAddress || 'Add New Address' ) + '" aria-label="' + escHtml( pi18n.newAddress || 'Add New Address' ) + '">' + svgPlus() + '</button>' : '' ) +
			( addresses.length > 1 ? '<button type="button" class="codela-maa-icon-btn codela-maa-icon-btn--danger codela-cp-blocks-delete" title="' + escHtml( pi18n.deleteAddress || 'Delete' ) + '" aria-label="' + escHtml( pi18n.deleteAddress || 'Delete' ) + '">' + svgTrash() + '</button>' : '' ) +
			'</div></div>';
		card.querySelector( '.codela-cp-addr-card__name' ).textContent = titleCaseFirst( addr.label || name || 'Address' );
		card.querySelector( '.codela-cp-addr-card__badge' ).textContent = typeLabel;
		card.querySelector( '.codela-cp-addr-card__line' ).textContent = ( name ? name + ' — ' : '' ) + line;
		card.addEventListener( 'click', function () {
			if ( billingIncomplete ) {
				openDrawer( addr.id, 'billing' );
				return;
			}
			selectCard( addr.id );
		} );
		var shippingChoice = card.querySelector( '.codela-shipping-choice' );
		if ( shippingChoice ) {
			shippingChoice.addEventListener( 'click', function ( e ) {
				e.stopPropagation();
				if ( shippingIncomplete ) {
					e.preventDefault();
					openDrawer( addr.id, 'shipping' );
				}
			} );
			var shippingRadio = shippingChoice.querySelector( 'input' );
			if ( shippingRadio ) {
				shippingRadio.addEventListener( 'change', function ( e ) {
					e.stopPropagation();
					if ( shippingIncomplete ) {
						shippingRadio.checked = false;
						openDrawer( addr.id, 'shipping' );
						return;
					}
					if ( shippingRadio.checked ) { selectShippingCard( addr.id, true, addr ); }
				} );
			}
		}
		var edit = card.querySelector( '.codela-cp-blocks-edit' );
		if ( edit ) {
			edit.addEventListener( 'click', function ( e ) {
				e.preventDefault();
				e.stopPropagation();
				openDrawer( addr.id );
			} );
		}
		var add = card.querySelector( '.codela-cp-blocks-add' );
		if ( add ) {
			add.addEventListener( 'click', function ( e ) {
				e.preventDefault();
				e.stopPropagation();
				openDrawer();
			} );
		}
		var del = card.querySelector( '.codela-cp-blocks-delete' );
		if ( del ) {
			del.addEventListener( 'click', function ( e ) {
				e.preventDefault();
				e.stopPropagation();
				deleteAddress( addr.id );
			} );
		}
		return card;
	}

	function addressSummary( addr, context ) {
		if ( ! addr ) { return pi18n.noAddress || 'No address selected'; }
		var d = addr.data || {};
		var name = [ d.first_name, d.last_name ].filter( Boolean ).join( ' ' );
		var place = [ d.address_1, d.neighborhood, ( d.district || d.city ), d.state ].filter( Boolean ).join( ', ' );
		var type = addr.type === 'company' ? ( pi18n.company || 'Company' ) : ( pi18n.individual || 'Individual' );
		return ( context === 'billing' ? type + ' · ' : '' ) + [ name, place ].filter( Boolean ).join( ' — ' );
	}

	function updateAddressSummary( context ) {
		var id = context === 'shipping' ? selectedShippingId : selectedAddressId;
		var addr = id ? findAddress( id ) : null;
		var target = document.getElementById( context === 'shipping' ? 'codela-checkout-delivery-content' : 'codela-checkout-billing-content' );
		var section = document.getElementById( context === 'shipping' ? 'codela-checkout-delivery-summary' : 'codela-checkout-billing-summary' );
		var status = document.getElementById( context === 'shipping' ? 'codela-checkout-delivery-status' : 'codela-checkout-billing-status' );
		var incomplete = ! addr || addressIncomplete( addr, context );
		if ( target ) { target.textContent = addressSummary( addr, context ); }
		if ( section ) {
			section.classList.toggle( 'is-incomplete', incomplete );
			if ( incomplete ) { section.setAttribute( 'aria-invalid', 'true' ); }
			else { section.removeAttribute( 'aria-invalid' ); }
			var button = section.querySelector( '.codela-checkout-address-summary__change' );
			if ( button ) { button.textContent = incomplete ? ( pi18n.fix || 'Fix' ) : ( pi18n.change || 'Change' ); }
		}
		if ( status ) {
			status.hidden = ! incomplete;
			status.textContent = addr ? validationStatusText( addr, context ) : ( pi18n.noAddress || 'No address selected' );
		}
	}

	function pickerCardHtml( addr, context ) {
		var selectedId = context === 'shipping' ? selectedShippingId : selectedAddressId;
		var selected = String( selectedId || '' ) === String( addr.id );
		var type = addr.type === 'company' ? ( pi18n.company || 'Company' ) : ( pi18n.individual || 'Individual' );
		var incomplete = addressIncomplete( addr, context );
		return '<div class="codela-maa-picker-card' + ( selected ? ' is-selected' : '' ) + ( incomplete ? ' is-incomplete' : '' ) + '" data-id="' + escHtml( addr.id ) + '">' +
			'<span class="codela-maa-picker-card__check" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"><polyline points="20 6 9 17 4 12"></polyline></svg></span>' +
			'<span class="codela-maa-picker-card__body"><strong>' + escHtml( titleCaseFirst( addr.label ) || pi18n.address || 'Address' ) + '</strong><span>' + escHtml( addressSummary( addr, context ) ) + '</span>' +
			( incomplete ? '<span class="codela-maa-picker-card__error">' + escHtml( validationStatusText( addr, context ) ) + '</span>' : '' ) + '</span>' +
			( context === 'billing' ? '<span class="codela-maa-card__badge">' + escHtml( type ) + '</span>' : '' ) +
			'<span class="codela-maa-picker-card__actions">' +
				'<button type="button" class="codela-maa-icon-btn codela-cp-picker-edit" data-id="' + escHtml( addr.id ) + '" title="' + escHtml( pi18n.editAddress || 'Edit' ) + '" aria-label="' + escHtml( pi18n.editAddress || 'Edit' ) + '">' + svgEdit() + '</button>' +
				( addresses.length > 1 ? '<button type="button" class="codela-maa-icon-btn codela-maa-icon-btn--danger codela-cp-picker-delete" data-id="' + escHtml( addr.id ) + '" title="' + escHtml( pi18n.deleteAddress || 'Delete' ) + '" aria-label="' + escHtml( pi18n.deleteAddress || 'Delete' ) + '">' + svgTrash() + '</button>' : '' ) +
			'</span></div>';
	}

	function ensurePickerOverlay() {
		if ( document.getElementById( 'codela-maa-picker-overlay' ) ) { return; }
		var html = '<div id="codela-maa-picker-overlay" class="codela-maa-overlay codela-maa-picker-overlay" style="display:none;" role="dialog" aria-modal="true" aria-labelledby="codela-maa-picker-title">' +
			'<div class="codela-maa-drawer codela-maa-picker-drawer"><div class="codela-maa-drawer__handle"></div>' +
			'<div class="codela-maa-drawer__head"><h3 id="codela-maa-picker-title" class="codela-maa-drawer__title"></h3>' +
			'<button type="button" id="codela-maa-picker-close" class="codela-maa-close-btn" aria-label="' + escHtml( pi18n.close || 'Close' ) + '"><svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg></button></div>' +
			'<div id="codela-maa-picker-list" class="codela-maa-picker-list"></div>' +
			'<div class="codela-maa-drawer__footer"><button type="button" id="codela-maa-picker-add" class="codela-maa-btn codela-maa-btn--primary"></button></div>' +
			'</div></div>';
		document.body.insertAdjacentHTML( 'beforeend', html );

		var overlay = document.getElementById( 'codela-maa-picker-overlay' );
		overlay.addEventListener( 'click', function ( e ) {
			var card = e.target.closest ? e.target.closest( '.codela-maa-picker-card' ) : null;
			var edit = e.target.closest ? e.target.closest( '.codela-cp-picker-edit' ) : null;
			var del = e.target.closest ? e.target.closest( '.codela-cp-picker-delete' ) : null;
			if ( e.target === overlay || ( e.target.closest && e.target.closest( '#codela-maa-picker-close' ) ) ) {
				closePickerOverlay();
			} else if ( edit ) {
				e.preventDefault();
				e.stopPropagation();
				closePickerOverlay();
				openDrawer( edit.getAttribute( 'data-id' ), activePickerContext );
			} else if ( del ) {
				e.preventDefault();
				e.stopPropagation();
				deleteAddress( del.getAttribute( 'data-id' ) );
			} else if ( card ) {
				var id = card.getAttribute( 'data-id' );
				var address = findAddress( id );
				if ( addressIncomplete( address, activePickerContext ) ) {
					closePickerOverlay();
					openDrawer( id, activePickerContext );
				} else if ( activePickerContext === 'shipping' ) {
					selectShippingCard( id, true );
				} else {
					selectCard( id );
				}
			}
		} );
		document.getElementById( 'codela-maa-picker-add' ).addEventListener( 'click', function () {
			closePickerOverlay();
			openDrawer( null, activePickerContext );
		} );
	}

	function renderPickerOverlay() {
		var list = document.getElementById( 'codela-maa-picker-list' );
		if ( ! list ) { return; }
		var usable = addresses.filter( function ( addr ) { return addressSupports( addr, activePickerContext ); } );
		if ( usable.length ) {
			list.innerHTML = usable.map( function ( addr ) { return pickerCardHtml( addr, activePickerContext ); } ).join( '' );
		} else {
			list.innerHTML = '<div class="codela-maa-empty"><div class="codela-maa-empty__title">' + escHtml( pi18n.emptyTitle || 'No saved addresses yet' ) + '</div><div class="codela-maa-empty__sub">' + escHtml( pi18n.emptySubtitle || 'Add a new address to continue.' ) + '</div></div>';
		}
		var add = document.getElementById( 'codela-maa-picker-add' );
		if ( add ) {
			add.style.display = ! maxAddr || addresses.length < maxAddr ? '' : 'none';
			add.textContent = activePickerContext === 'shipping'
				? ( pi18n.addDelivery || 'Add delivery address' )
				: ( pi18n.addBilling || 'Add billing details' );
		}
	}

	function openPickerOverlay( context ) {
		activePickerContext = context === 'shipping' ? 'shipping' : 'billing';
		ensurePickerOverlay();
		var title = document.getElementById( 'codela-maa-picker-title' );
		if ( title ) {
			title.textContent = activePickerContext === 'shipping'
				? ( pi18n.chooseDelivery || 'Choose a delivery address' )
				: ( pi18n.chooseBilling || 'Choose billing details' );
		}
		renderPickerOverlay();
		var overlay = document.getElementById( 'codela-maa-picker-overlay' );
		if ( overlay ) {
			overlay.style.display = 'flex';
			window.requestAnimationFrame( function () { overlay.classList.add( 'is-open' ); } );
		}
		document.body.style.overflow = 'hidden';
	}

	function closePickerOverlay() {
		var overlay = document.getElementById( 'codela-maa-picker-overlay' );
		if ( ! overlay ) { return; }
		overlay.classList.remove( 'is-open' );
		window.setTimeout( function () {
			if ( ! overlay.classList.contains( 'is-open' ) ) { overlay.style.display = 'none'; }
		}, 280 );
		if ( ! document.body.classList.contains( 'codela-cp-blocks-drawer-open' ) ) {
			document.body.style.overflow = '';
		}
	}

	function buildPicker() {
		if ( ! addresses.length ) { return; }
		if ( document.getElementById( 'codela-cp-blocks-picker' ) ) { return; }
		var billing = document.getElementById( 'billing' ); // .wc-block-components-address-form
		if ( ! billing ) { return; }
		var anchor = billing.closest( '.wc-block-components-address-form-wrapper' ) || billing;
		if ( ! anchor || ! anchor.parentNode ) { return; }

		var section = document.createElement( 'div' );
		section.id = 'codela-cp-blocks-picker';
		section.className = 'codela-checkout-address-overview codela-cp-blocks-address-overview';
		section.innerHTML =
			'<section id="codela-checkout-delivery-summary" class="codela-checkout-address-summary" data-context="shipping">' +
				'<span class="codela-checkout-address-summary__icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9"><path d="M3 6h11v10H3z"/><path d="M14 9h4l3 3v4h-7z"/><circle cx="7" cy="18" r="2"/><circle cx="18" cy="18" r="2"/></svg></span>' +
				'<span class="codela-checkout-address-summary__body"><strong>' + escHtml( pi18n.deliveryAddress || 'Delivery address' ) + '</strong><span id="codela-checkout-delivery-content"></span><span id="codela-checkout-delivery-status" class="codela-checkout-address-summary__status" hidden></span></span>' +
				'<button type="button" class="codela-checkout-address-summary__change" data-context="shipping">' + escHtml( pi18n.change || 'Change' ) + '</button>' +
			'</section>' +
			'<section id="codela-checkout-billing-summary" class="codela-checkout-address-summary" data-context="billing">' +
				'<span class="codela-checkout-address-summary__icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9"><path d="M5 3h14v18l-3-2-3 2-3-2-3 2-2-1.4z"/><path d="M8 8h8M8 12h8M8 16h5"/></svg></span>' +
				'<span class="codela-checkout-address-summary__body"><strong>' + escHtml( pi18n.billingDetails || 'Billing details' ) + '</strong><span id="codela-checkout-billing-content"></span><span id="codela-checkout-billing-status" class="codela-checkout-address-summary__status" hidden></span></span>' +
				'<button type="button" class="codela-checkout-address-summary__change" data-context="billing">' + escHtml( pi18n.change || 'Change' ) + '</button>' +
			'</section>';

		var def = selectedAddressId || defaultAddressId();
		var shippingDef = selectedShippingId || defaultShippingAddressId() || ( findAddress( def ) && addressSupports( findAddress( def ), 'shipping' ) ? def : '' );
		if ( ! selectedShippingId ) { selectedShippingId = shippingDef; }
		setAdditionalFieldValue( 'codela/cp_shipping_address_id', keys.shipping_address_id, selectedShippingId );
		anchor.parentNode.insertBefore( section, anchor );
		var buttons = section.querySelectorAll( '.codela-checkout-address-summary__change' );
		for ( var i = 0; i < buttons.length; i++ ) {
			buttons[ i ].addEventListener( 'click', function () {
				openPickerOverlay( this.getAttribute( 'data-context' ) );
			} );
		}
		var delivery = document.getElementById( 'codela-checkout-delivery-summary' );
		if ( delivery ) { delivery.style.display = deliveryAddressRequired() ? '' : 'none'; }
		updateAddressSummary( 'billing' );
		updateAddressSummary( 'shipping' );

		if ( def && ! pickerFilled ) { pickerFilled = true; selectCard( def ); }
	}

	/**
	 * Find our customer-type <select>. It is uniquely identifiable by its option
	 * values ('individual' + 'company'), so we never rely on a DOM id.
	 */
	function findTypeSelect() {
		var selects = document.querySelectorAll( '.wc-block-checkout select, .wp-block-woocommerce-checkout select' );
		if ( ! selects.length ) {
			selects = document.querySelectorAll( 'select' );
		}
		for ( var i = 0; i < selects.length; i++ ) {
			var opts = selects[ i ].options || [];
			var hasIndividual = false;
			var hasCompany = false;
			for ( var j = 0; j < opts.length; j++ ) {
				if ( opts[ j ].value === 'individual' ) { hasIndividual = true; }
				if ( opts[ j ].value === 'company' )    { hasCompany = true; }
			}
			if ( hasIndividual && hasCompany ) {
				return selects[ i ];
			}
		}
		return null;
	}

	/** Resolve the visible wrapper for a field id fragment, or null. */
	function wrapperFor( fragment ) {
		if ( ! fragment ) { return null; }
		var el = fieldControl( fragment ) || document.querySelector( '[id*="' + fragment + '"]' );
		if ( ! el ) { return null; }
		return el.closest(
			'.wc-block-components-text-input, .wc-block-components-select-input, ' +
			'.wc-block-components-combobox, .wc-block-checkout__add-field'
		) || el.parentElement;
	}

	function apply() {
		scheduled = false;
		prefill();
		buildPicker();
		syncNativeBillingFormVisibility();
		if ( selectedAddressId ) {
			var selectedAddress = findAddress( selectedAddressId );
			fillInvoiceFromAddress( selectedAddress );
			patchNativeAddressCard( selectedAddress );
		}
		if ( selectedShippingId ) {
			setAdditionalFieldValue( 'codela/cp_shipping_address_id', keys.shipping_address_id, selectedShippingId );
		}
		if ( selectedAddressId ) {
			setAdditionalFieldValue( 'codela/cp_billing_address_id', keys.billing_address_id, selectedAddressId );
		}
		var deliverySummary = document.getElementById( 'codela-checkout-delivery-summary' );
		if ( deliverySummary ) {
			deliverySummary.style.display = deliveryAddressRequired() ? '' : 'none';
		}
		updateAddressSummary( 'billing' );
		updateAddressSummary( 'shipping' );

		var select = findTypeSelect();
		var type = select ? select.value : '';
		syncOrderInvoiceFieldsVisibility( type );
	}

	/** Coalesce bursts of mutations / events into one apply() per frame. */
	function schedule() {
		if ( scheduled ) { return; }
		if ( isCheckoutSubmitting() ) { return; } // never touch DOM during Place Order
		scheduled = true;
		( window.requestAnimationFrame || window.setTimeout )( apply, 16 );
	}

	function start() {
		schedule();

		// Re-apply when the user switches customer type. Delegated + capturing so
		// it keeps working even after React replaces the <select> node.
		document.addEventListener( 'change', function ( e ) {
			var t = e.target;
			if ( t && t.tagName === 'SELECT' && ! isCheckoutSubmitting() ) { schedule(); }
		}, true );

		// Re-apply after block re-renders (childList only → our style writes don't
		// retrigger the observer, so there is no feedback loop).
		var host = document.querySelector( '.wp-block-woocommerce-checkout' ) || document.body;
		var obs = null;
		if ( host && window.MutationObserver ) {
			obs = new MutationObserver( schedule );
			obs.observe( host, { childList: true, subtree: true } );
		}

		// CRITICAL: Disconnect ALL observers when Place Order is clicked so our
		// DOM modifications never interfere with React's checkout submission flow.
		document.addEventListener( 'click', function ( e ) {
			var btn = e.target && e.target.closest
				? e.target.closest( '.wc-block-components-checkout-place-order-button, .wc-block-checkout__actions button[type="submit"]' )
				: null;
			if ( ! btn ) { return; }
			// Extra check: only if this is inside the checkout form
			if ( ! btn.closest( '.wp-block-woocommerce-checkout, .wc-block-checkout' ) ) { return; }
			if ( ! guardIncompleteCheckoutAddresses() ) {
				e.preventDefault();
				e.stopImmediatePropagation();
				submitting = false;
				schedule();
				return;
			}
			// Set the flag synchronously (capture phase runs before React's onClick)
			// and stop the observer so no DOM work races the submission.
			submitting = true;
			if ( obs ) { obs.disconnect(); }
			// Reconnect once the synchronous danger window has passed. After this,
			// isCheckoutSubmitting()'s DOM checks still bail apply() for as long as
			// the request is in flight (button stays in its loading state), so a
			// slow network is covered too; a failed validation lets the picker
			// re-apply promptly instead of waiting a fixed long delay.
			window.setTimeout( function () {
				submitting = false;
				if ( obs && host ) {
					try { obs.observe( host, { childList: true, subtree: true } ); } catch ( ex ) {}
				}
				schedule();
			}, 3000 );
		}, true );
	}

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', start );
	} else {
		start();
	}
})();
