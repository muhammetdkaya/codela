/** The part of the panel that is awake when the app is not: it shows what the store sends and opens its page. It keeps no copies. */
self.addEventListener( 'install', () => self.skipWaiting() );
self.addEventListener( 'activate', event => event.waitUntil( self.clients.claim() ) );
self.addEventListener( 'push', event => {
	let news = {};
	try { news = event.data.json(); } catch {}
	event.waitUntil( self.registration.showNotification( news.title || 'Mağazandan haber var', { body: news.body || '', tag: news.tag || 'codela', renotify: true, lang: 'tr', data: { url: news.url || self.registration.scope } } ) );
} );
self.addEventListener( 'notificationclick', event => {
	event.notification.close();
	const url = new URL( event.notification.data?.url || '', self.registration.scope );
	// Only the panel is opened from here, whatever the notice says.
	const to = url.href.startsWith( self.registration.scope ) ? url.href : self.registration.scope;
	event.waitUntil( self.clients.matchAll( { type: 'window', includeUncontrolled: true } ).then( list => {
		const open = list.find( one => one.url.startsWith( self.registration.scope ) );
		return open ? open.focus().then( one => one.postMessage( { open: to } ) ).catch( () => self.clients.openWindow( to ) ) : self.clients.openWindow( to );
	} ) );
} );
