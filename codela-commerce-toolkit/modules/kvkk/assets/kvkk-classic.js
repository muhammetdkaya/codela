/**
 * KVKK / Legal agreements — CLASSIC checkout.
 *
 * The agreement name inside each consent label becomes a link that opens / closes
 * the agreement text below the row. Only the matched name is the link (never the
 * whole label — that previously swallowed clicks on the switch); if the name is
 * not found, a small "(show)" link is appended instead. The rest of the label
 * still toggles the switch natively.
 *
 * The switch look itself is pure CSS (kvkk-classic.css).
 */
( function ( $ ) {
	'use strict';

	if ( ! $ ) { return; }
	var i18n = ( window.codelaKvkkClassic || {} ).i18n || {};

	function lower( s ) {
		try { return s.toLocaleLowerCase( 'tr' ); } catch ( e ) { return s.toLowerCase(); }
	}

	function boxNear( row ) {
		var n = row ? row.nextElementSibling : null;
		while ( n ) {
			if ( n.classList && n.classList.contains( 'codela-contract-box' ) ) { return n; }
			n = n.nextElementSibling;
		}
		return null;
	}

	function setBoxOpen( box, open ) {
		if ( ! box ) { return; }
		open = !! open;
		box.classList.toggle( 'codela-kvkk-open', open );
		if ( box.tagName && box.tagName.toLowerCase() === 'details' ) {
			box.open = open;
		}
		box.setAttribute( 'aria-hidden', open ? 'false' : 'true' );
	}

	// Turn ONLY the agreement name (or an appended "(show)") into a link. Never the
	// whole label, so clicking the label text still toggles the switch.
	function linkifyName( span, title, box ) {
		if ( ! span || span.querySelector( '.codela-kvkk-link' ) ) { return; }

		var abbr = span.querySelector( 'abbr' ); // drop the required "*" mark
		if ( abbr && abbr.parentNode ) { abbr.parentNode.removeChild( abbr ); }

		var text = span.textContent || '';
		var idx  = title ? lower( text ).indexOf( lower( title ) ) : -1;
		var link = document.createElement( 'span' );
		link.className = 'codela-kvkk-link';

		if ( idx > -1 ) {
			var before = text.slice( 0, idx );
			var match  = text.slice( idx, idx + title.length );
			var after  = text.slice( idx + title.length );
			span.textContent = '';
			if ( before ) { span.appendChild( document.createTextNode( before ) ); }
			link.textContent = match;
			span.appendChild( link );
			if ( after ) { span.appendChild( document.createTextNode( after ) ); }
		} else {
			link.textContent = ' (' + ( i18n.show || 'show' ) + ')';
			span.appendChild( link );
		}

		link.addEventListener( 'click', function ( e ) {
			e.preventDefault();
			e.stopPropagation();
			setBoxOpen( box, ! box.classList.contains( 'codela-kvkk-open' ) );
		} );
	}

	function enhance() {
		var wrap     = document.querySelector( '.codela-kvkk-wrap' );
		var consents = document.querySelector( '.codela-legal-consents' );
		if ( ! consents ) { return; }

		var boxes = wrap ? Array.prototype.slice.call( wrap.querySelectorAll( '.codela-contract-box' ) ) : [];
		var rows  = [];
		var ms    = consents.querySelector( '.codela-ms-accept-row' );
		var ob    = consents.querySelector( '.codela-ob-accept-row' );
		if ( ms ) { rows.push( ms ); }
		if ( ob ) { rows.push( ob ); }

		rows.forEach( function ( row, i ) {
			if ( row.getAttribute( 'data-codela-kvkk' ) === '1' ) { return; }
			row.setAttribute( 'data-codela-kvkk', '1' );

			var box = boxes[ i ] || null;
			if ( ! box || ! row.parentNode ) { return; }

			box.classList.add( 'codela-kvkk-box' );                  // collapsed by default
			row.parentNode.insertBefore( box, row.nextSibling );     // box right under the row

			var span  = row.querySelector( 'label > span' );
			var lbl   = box.querySelector( '.codela-contract-label' );
			var title = lbl ? ( lbl.textContent || '' ).trim() : '';
			linkifyName( span, title, box );

			var input = row.querySelector( 'input[type="checkbox"]' );
			setBoxOpen( box, !! ( input && input.checked ) );
		} );
	}

	// Switch on → open the agreement, off → close it (delegated; survives re-render).
	$( document.body ).on(
		'change',
		'.codela-ms-accept-row input[type="checkbox"], .codela-ob-accept-row input[type="checkbox"]',
		function () {
			var row = $( this ).closest( '.codela-ms-accept-row, .codela-ob-accept-row' )[ 0 ];
			var box = boxNear( row );
			if ( box ) { setBoxOpen( box, !! this.checked ); }
		}
	);

	function run() { try { enhance(); } catch ( e ) {} }

	$( function () { run(); } );
	[ 200, 600, 1500 ].forEach( function ( d ) { window.setTimeout( run, d ); } );
	$( document.body ).on( 'updated_checkout', run );
} )( window.jQuery );
