/* Cart block only. React renders the rule name as text, including category names. */
( function ( wp, wc ) {
	'use strict';
	const Slot = wc?.blocksCheckout?.ExperimentalOrderMeta;
	if ( ! Slot || ! wp?.plugins || ! wp.element || ! wp.data ) return;
	const el = wp.element.createElement;
	function Reminder() {
		const rule = wp.data.useSelect( select => select( 'wc/store/cart' )?.getCartData()?.extensions?.[ 'codela-basket-rules' ], [] );
		if ( ! rule?.name || ! rule.message || ! document.querySelector( '.wp-block-woocommerce-cart' ) ) return null;
		return el( 'p', { className: 'codela-basket-rule', role: 'status' }, el( 'strong', null, rule.name ), el( 'br' ), rule.message );
	}
	wp.plugins.registerPlugin( 'codela-basket-rules', {
		scope: 'woocommerce-checkout',
		render: () => el( Slot, null, el( Reminder ) ),
	} );
} )( window.wp, window.wc );
