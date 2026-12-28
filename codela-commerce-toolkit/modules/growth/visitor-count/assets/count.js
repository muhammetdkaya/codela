/**
 * Tells the shop that somebody entered, or looked at a product. Nothing is written on the device;
 * the server counts a person once a day. Whoever asks not to be tracked is not counted.
 */
( () => {
	const shop = window.codelaCount;
	if ( ! shop || navigator.webdriver || navigator.globalPrivacyControl || navigator.doNotTrack === '1' ) return;
	let last = '';
	const tell = () => {
		const product = document.body.classList.contains( 'single-product' );
		// Inside the shop only a product is news: the first page has already said "entered".
		const step = product ? 'product' : last || document.referrer.startsWith( location.origin + '/' ) ? '' : 'visit';
		if ( ! step || last === location.pathname ) return;
		last = location.pathname;
		const body = new URLSearchParams( { step } );
		if ( ! navigator.sendBeacon?.( shop.url, body ) ) fetch( shop.url, { method: 'POST', body, keepalive: true } ).catch( () => {} );
	};
	const later = () => setTimeout( tell, 400 );
	// A page that was only prepared by the browser has not been seen.
	if ( document.prerendering ) document.addEventListener( 'prerenderingchange', later, { once: true } );
	else later();
	// Codela's theme changes pages without loading them anew.
	window.addEventListener( 'codela:route-committed', later );
} )();
