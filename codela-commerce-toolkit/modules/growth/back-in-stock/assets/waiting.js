/* "Tell me when it is back": sends the address, and of a product with options shows itself only for one that is sold out. */
( function () {
	'use strict';
	const boxes = () => document.querySelectorAll( 'form.codela-waiting' );
	const say = ( box, text, good ) => {
		const note = box.querySelector( '.codela-waiting-note' );
		note.textContent = text;
		note.classList.toggle( 'is-wrong', ! good );
	};
	document.addEventListener( 'submit', async event => {
		const box = event.target.closest( 'form.codela-waiting' );
		if ( ! box ) return;
		event.preventDefault();
		const button = box.querySelector( 'button' );
		if ( button.disabled || ! Number( box.dataset.product ) ) return;
		button.disabled = true;
		try {
			const answer = await fetch( box.dataset.to, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify( { product: Number( box.dataset.product ), email: box.elements.email.value.trim(), site: box.elements.site.value } ) } );
			const data = await answer.json().catch( () => ( {} ) );
			if ( answer.ok && data.said ) {
				box.querySelector( '.codela-waiting-line' ).hidden = true;
				say( box, data.said, true );
				return;
			}
			say( box, /^codela_waiting_/.test( data.code || '' ) && data.message || box.dataset.wrong, false );
		} catch {
			say( box, box.dataset.wrong, false );
		}
		button.disabled = false;
	} );
	const jq = window.jQuery;
	if ( ! jq ) return;
	const start = [ ...boxes() ].map( box => [ box, box.hidden, box.dataset.product, box.querySelector( '.codela-waiting-note' ).textContent ] );
	const show = option => start.forEach( ( [ box, hidden, product, note ] ) => {
		const missing = option && option.is_in_stock === false && option.variation_is_visible !== false;
		box.hidden = option ? ! missing : hidden;
		const next = String( missing ? option.variation_id : product );
		if ( next === box.dataset.product ) return;
		box.dataset.product = next;
		box.querySelector( '.codela-waiting-line' ).hidden = false;
		box.querySelector( 'button' ).disabled = false;
		say( box, note, true );
	} );
	jq( document.body ).on( 'found_variation', '.variations_form', ( _, option ) => show( option ) ).on( 'reset_data', '.variations_form', () => show( null ) );
}() );
