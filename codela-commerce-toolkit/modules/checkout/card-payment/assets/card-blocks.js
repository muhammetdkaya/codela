/** The card payments of this shop in WooCommerce's block checkout (class-blocks.php). */
( () => {
	'use strict';
	const { registerPaymentMethod } = window.wc.wcBlocksRegistry, { createElement } = window.wp.element;
	[ 'codela_iyzico', 'codela_paytr' ].forEach( name => {
		const data = window.wc.wcSettings.getSetting( name + '_data', null );
		if ( ! data ) return;
		const about = createElement( 'span', null, data.about );
		registerPaymentMethod( { name, label: createElement( 'span', null, data.title ), ariaLabel: data.title, content: about, edit: about, canMakePayment: () => true, supports: { features: data.supports } } );
	} );
} )();
