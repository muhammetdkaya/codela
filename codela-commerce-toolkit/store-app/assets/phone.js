/** Telefona bildirim: this phone says yes once, and is told of orders, transfers and messages also when the panel is closed. */
import { boot, post, remember } from 'codela-panel/api';
import { open } from 'codela-panel/machine';
import { esc, icon, money, val, row, group, toggle, hint, label, title, main, toast, ghosts } from 'codela-panel/ui';

const store = { get: key => { try { return localStorage.getItem( 'codela.panel.' + key ); } catch { return null; } }, set: ( key, value ) => { try { value === null ? localStorage.removeItem( 'codela.panel.' + key ) : localStorage.setItem( 'codela.panel.' + key, value ); } catch {} } };
const agent = navigator.userAgent, apple = /iPhone|iPad|iPod/.test( agent ) || /Macintosh/.test( agent ) && navigator.maxTouchPoints > 1;
const kind = /iPhone|iPod/.test( agent ) ? 'iphone' : apple ? 'ipad' : /Android/.test( agent ) ? 'android' : 'computer';
const names = { iphone: 'iPhone', ipad: 'iPad', android: 'Android telefon', computer: 'Bilgisayar' };
const here = kind === 'computer' ? 'Bu bilgisayar' : 'Bu telefon';
const installed = navigator.standalone === true || matchMedia( '(display-mode:standalone)' ).matches;
const able = 'serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window;

/** none: not offered here, home: an iPhone shows notices only for an app on its home screen, no: refused, off, on. */
const state = () => ! boot.phone || ! window.isSecureContext ? 'none' : apple && ! installed ? 'home' : ! able ? 'none' : Notification.permission === 'denied' ? 'no' : Notification.permission === 'granted' && boot.phone.ids.includes( store.get( 'phone' ) ) ? 'on' : 'off';
const what = kind === 'computer' ? 'Tarayıcıda bildirim' : 'Telefona bildirim';
const line = end => row( { to: 'ayarlar/telefon' }, kind === 'computer' ? 'monitor' : 'phone', what, val( end ) );
/** On Bildirimler until this phone has looked at it once. */
export const invite = () => [ 'home', 'off' ].includes( state() ) && ! store.get( 'phone.seen' ) ? group( [ line( 'Aç' ) ], 'before' ) : '';
/** On the first page of an app that has just been put on the home screen. */
export const welcome = () => installed ? invite().replace( 'before', 'next' ) : '';
/** On Ayarlar. */
export const phoneRow = () => state() !== 'none' && line( state() === 'on' ? 'Açık' : 'Kapalı' );

const bytes = text => Uint8Array.from( atob( text.replaceAll( '-', '+' ).replaceAll( '_', '/' ) ), c => c.charCodeAt( 0 ) );
const worker = () => navigator.serviceWorker.register( boot.base + 'sw/', { scope: boot.base } ).then( () => navigator.serviceWorker.ready );
const sameKey = sub => { const own = new Uint8Array( sub.options?.applicationServerKey || [] ), key = bytes( boot.phone.key ); return own.length === key.length && own.every( ( b, n ) => b === key[ n ] ); };

/** Asks the browser for an address and hands it to the store. */
async function join() {
	const reg = await worker();
	let sub = await reg.pushManager.getSubscription();
	if ( sub && ! sameKey( sub ) ) { await sub.unsubscribe(); sub = null; }
	sub ||= await reg.pushManager.subscribe( { userVisibleOnly: true, applicationServerKey: bytes( boot.phone.key ) } );
	const { endpoint, keys } = sub.toJSON(), answer = await post( 'phones', { endpoint, key: keys.p256dh, auth: keys.auth, name: kind, old: store.get( 'phone' ) || '' } );
	store.set( 'phone', answer.id );
	learn( answer.phones );
}
function learn( phones ) { remember( 'phones', { phones } ); boot.phone.ids = phones.map( x => x.id ); }

/** The store and the browser both forget this phone; the way out of the panel waits for it a moment. */
export async function leave() {
	const id = store.get( 'phone' );
	if ( ! id ) return;
	store.set( 'phone', null );
	const mine = navigator.serviceWorker?.getRegistration( boot.base ).then( reg => reg?.pushManager.getSubscription() ).then( sub => sub?.unsubscribe() ).catch( () => {} );
	await Promise.all( [ mine, post( `phones/${ id }/remove`, {} ).then( d => learn( d.phones ) ) ] );
}
/** The browser may change the address, or the store its key, while nobody looks. The person said yes already, so it is put right in silence. */
export async function keepUp() {
	if ( ! boot.phone || ! able || ! store.get( 'phone' ) || Notification.permission !== 'granted' ) return;
	const sub = await ( await worker() ).pushManager.getSubscription();
	if ( ! sub || ! sameKey( sub ) || ! boot.phone.ids.includes( store.get( 'phone' ) ) ) await join();
}

/** A notice that is touched while the panel is open goes to its page without loading everything again. */
if ( able ) navigator.serviceWorker.addEventListener( 'message', event => {
	const url = event.data?.open && new URL( event.data.open, location.origin );
	if ( url && url.origin === location.origin && url.pathname.startsWith( boot.base ) ) open( url.pathname.slice( boot.base.length ).replace( /\/$/, '' ) );
} );

const step = ( n, name, text, pic ) => `<div class="row step"><i>${ n }</i><span class="grow">${ esc( name ) }${ text ? `<small>${ esc( text ) }</small>` : '' }</span>${ pic ? icon( pic, 21 ) : '' }</div>`;
const others = phones => { const rest = phones.filter( x => x.id !== store.get( 'phone' ) ); return rest.length ? label( 'Haber giden diğer cihazlar' ) + group( rest.map( x => row( { act: 'drop:' + x.id, label: names[ x.name ] + ' bildirimini kapat' }, x.name === 'computer' ? 'monitor' : 'phone', names[ x.name ], val( 'Kapat' ) ) ) ) : ''; };
export const phone = { tab: 'ayarlar', back: boot.service ? 'ayarlar' : 'ayarlar/bildirimler', load: 'phones', ghost: () => title( what ) + ghosts( 2 ),
	view( { phones } ) {
		const now = state(), top = title( what, boot.service ? 'Teklif isteği gelince haberin olur.' : 'Sipariş, havale ve mesaj gelince haberin olur.' );
		if ( now === 'home' ) return top + label( 'Önce paneli ana ekranına ekle' ) + group( [ step( 1, 'Paylaş’a dokun', 'Tarayıcının çubuğunda ya da ••• menüsünde', 'share' ), step( 2, '“Ana Ekrana Ekle”yi seç', 'Listeyi biraz aşağı kaydır', 'plus' ), step( 3, 'Yeni simgeden aç', 'Bu sayfaya gelip bildirimi aç', 'store' ) ] ) + others( phones );
		if ( now === 'no' ) return top + group( [ step( 1, apple ? 'Telefonun Ayarlar’ını aç' : 'Tarayıcının site ayarlarını aç', apple ? `Bildirimler › ${ boot.store }` : 'Adresin yanındaki simgeden' ), step( 2, 'Bildirimlere izin ver', 'Sonra bu sayfaya dön' ) ] ) + hint( 'Daha önce izin verilmediği için buradan sorulamıyor.' ) + others( phones );
		if ( now === 'none' ) return top + hint( 'Bu tarayıcı bildirim gösteremiyor. Telefonundan aç.' ) + others( phones );
		if ( now === 'on' ) return top + group( [ toggle( 'off', kind === 'computer' ? 'monitor' : 'phone', here, true ), row( { act: 'test' }, 'bell', 'Deneme bildirimi gönder' ) ] ) + hint( 'Kilit ekranında müşterinin adı görünmez.' ) + others( phones );
		return top + `<div class="push-see" aria-hidden="true"><img src="${ esc( boot.phone.icon ) }" alt=""><span class="grow">${ boot.service ? '<b>Yeni teklif isteği</b><small>Panelden aç ve oku.</small>' : `<b>Yeni sipariş · ${ esc( money( 1290 ) ) }</b><small>Keten gömlek</small>` }</span><time>şimdi</time></div>` + hint( 'Böyle görünür. Müşterinin adı yazmaz.' ) + others( phones ) + main( { act: 'on' }, 'bell', kind === 'computer' ? 'Bu bilgisayarda aç' : 'Bu telefonda aç' );
	},
	ready() { store.set( 'phone.seen', '1' ); },
	/** The browser asks its own question only inside the tap, so it comes before everything else. */
	async act( _, name, id ) {
		if ( name === 'on' ) {
			const said = await Notification.requestPermission();
			if ( said !== 'granted' ) { toast( said === 'denied' ? 'İzin verilmedi' : 'Bildirim açılmadı', 'alert' ); return 'stay'; }
			await join();
			// The first notice shows that it works; when it does not arrive, the page says so instead of guessing.
			await post( 'phones/test', {} ).then( () => toast( 'Bildirimler açık' ), () => toast( 'Açıldı ama deneme bildirimi gitmedi', 'alert' ) );
			return 'stay';
		}
		if ( name === 'off' ) { await leave(); toast( 'Bildirimler kapalı' ); return 'stay'; }
		if ( name === 'test' ) { await post( 'phones/test', {} ); toast( 'Gönderildi' ); return; }
		if ( name === 'drop' ) { learn( ( await post( `phones/${ id }/remove`, {} ) ).phones ); toast( 'O cihaza haber gitmeyecek' ); return 'stay'; }
	},
};
