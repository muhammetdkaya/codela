/** Store app: the pages of the owner's panel and what the menus show beside them. */
import { boot, get, recall } from 'codela-panel/api';
import { icon, tap } from 'codela-panel/ui';
import { start, badge, looks, chooseLook } from 'codela-panel/machine';
import { home } from 'codela-panel/home';
import * as O from 'codela-panel/orders';
import { refund } from 'codela-panel/refund';
import { edit } from 'codela-panel/edit';
import { bill } from 'codela-panel/bill';
import * as W from 'codela-panel/reviews';
import { notices } from 'codela-panel/notices';
import { payLink } from 'codela-panel/link';
import { newOrder, newBuyer } from 'codela-panel/new';
import * as B from 'codela-panel/carts';
import * as Y from 'codela-panel/soon';
import * as T from 'codela-panel/team';
import { brain } from 'codela-panel/brain';
import { phone, keepUp, leave } from 'codela-panel/phone';
import * as P from 'codela-panel/products';
import * as D from 'codela-panel/goods';
import * as S from 'codela-panel/settings';
import * as V from 'codela-panel/storefront';
import * as M from 'codela-panel/modules';
import { tune, templates, template } from 'codela-panel/tune';
import * as C from 'codela-panel/money';
import * as K from 'codela-panel/people';
import * as R from 'codela-panel/reports';
import * as F from 'codela-panel/figures';
import * as Rules from 'codela-panel/rules';
import * as Write from 'codela-panel/contents';
import * as Past from 'codela-panel/history';
import * as Idea from 'codela-panel/ideas';
import * as G from 'codela-panel/campaigns';
import * as own from 'codela-panel/own';
import { parts, brought } from 'codela-panel/parts';

parts.push( ...await Promise.all( boot.parts.map( name => import( 'codela-panel/' + name ) ) ) );

const routes = [
	[ '', home ], [ 'bildirimler', notices ], [ 'brain', brain ], ...( own.routes || [] ),
	[ 'siparisler', O.orders ], [ 'siparisler/link', payLink ], [ 'siparisler/sepetler', B.carts ], [ 'siparisler/sepet/:id', B.cart ], [ 'siparisler/yeni', newOrder ], [ 'siparisler/yeni/musteri', newBuyer ], [ 'siparisler/:id', O.order ], [ 'siparisler/:id/durum', O.status ], [ 'siparisler/:id/musteri', O.customer ],
	[ 'siparisler/:id/teslimat', O.delivery ], [ 'siparisler/:id/odeme', O.payment ], [ 'siparisler/:id/gecmis', O.history ], [ 'siparisler/:id/not', O.note ],
	[ 'siparisler/:id/onay', O.confirm ], [ 'siparisler/:id/inceleme', O.guard ], [ 'siparisler/:id/kargo', O.ship ], [ 'siparisler/:id/hazir', O.call ], [ 'siparisler/:id/parca', O.part ], [ 'siparisler/:id/teslim', O.finish ], [ 'siparisler/:id/iptal', O.cancel ], [ 'siparisler/:id/iade', refund ], [ 'siparisler/:id/duzenle', edit ], [ 'siparisler/:id/fatura', bill ],
	[ 'urunler', P.products ], [ 'urunler/yeni', P.newProduct ], [ 'urunler/fikir', Idea.skills ], [ 'urunler/fikir/:slug', Idea.ideas ], [ 'urunler/yorumlar', W.reviews ], [ 'urunler/yorum/:id', W.review ], [ 'urunler/:id/yorumlar', W.productReviews ], [ 'urunler/:id', P.product ], [ 'urunler/:id/fiyat', P.price ], [ 'urunler/:id/stok', P.stock ], [ 'urunler/:id/secenek', P.options ],
	[ 'urunler/:id/bilgi', P.about ], [ 'urunler/:id/kategori', P.category ], [ 'urunler/:id/kod', P.code ], [ 'urunler/:id/agirlik', P.weight ], [ 'urunler/:id/foto', P.photos ], [ 'urunler/:id/tur', D.kind ], [ 'urunler/:id/dosya', D.file ], [ 'urunler/:id/google', D.google ],
	[ 'raporlar', R.reports ], [ 'raporlar/urunler', R.best ], [ 'raporlar/kaynak', R.origin ], [ 'raporlar/huni', F.steps ], [ 'raporlar/karlilik', F.profit ], [ 'raporlar/karlilik/gider', F.spend ], [ 'raporlar/karlilik/maliyet', F.goods ], [ 'raporlar/karlilik/urunler', F.earned ], [ 'raporlar/excel', F.excel ],
	[ 'kampanyalar', G.campaigns ], [ 'kampanyalar/yeni', G.newCoupon ], [ 'kampanyalar/kurallar', Rules.rules ], [ 'kampanyalar/kurallar/yeni', Rules.newRule ], [ 'kampanyalar/kurallar/:id', Rules.rule ], [ 'kampanyalar/:id', G.coupon ],
	[ 'vitrin', V.storefront ], [ 'vitrin/logo', V.logo ], [ 'vitrin/renk', V.colour ], [ 'vitrin/icerik', Write.contents ], [ 'vitrin/icerik/yeni', Write.newContent ], [ 'vitrin/icerik/:id', Write.content ], [ 'vitrin/icerik/:id/sil', Write.removal ], [ 'vitrin/menu', V.look ],
	[ 'vitrin/sayfa/:id', V.sections ], [ 'vitrin/sayfa/:id/:n', V.section ], [ 'vitrin/sayfa/:id/:n/:m', V.item ],
	[ 'mesajlar', K.messages ], [ 'mesajlar/:id/kargo', K.returnCargo ], [ 'mesajlar/:id', K.message ], [ 'musteriler', K.customers ], [ 'musteriler/:id', K.customer ],
	[ 'ayarlar', S.settings ], [ 'ayarlar/magaza', S.store ], [ 'ayarlar/durum', S.status ], [ 'ayarlar/iletisim', S.contact ],
	[ 'ayarlar/bildirimler', S.notices ], [ 'ayarlar/bildirimler/adres', S.mailbox ], [ 'ayarlar/telefon', phone ], [ 'ayarlar/profil', S.profile( looks, chooseLook ) ], [ 'ayarlar/teknik', S.technical ],
	[ 'ayarlar/odeme', C.payment ], [ 'ayarlar/odeme/hesap', C.account ], [ 'ayarlar/odeme/hesap/:n', C.account ], [ 'ayarlar/kargo', C.shipping ], [ 'ayarlar/kargo/teslim', C.pickup ], [ 'ayarlar/satici', S.seller ], [ 'ayarlar/etbis', S.etbis ],
	[ 'ayarlar/baglantilar', Y.links ], ...brought( 'routes' ), ...( boot.preview ? [ [ 'ayarlar/baglantilar/:slug', Y.link ] ] : [] ),
	...( boot.team ? [ [ 'ayarlar/ekip', T.team ], [ 'ayarlar/ekip/yeni', T.invite ], [ 'ayarlar/ekip/:id', T.member ] ] : [] ),
	...( boot.duty ? [ [ 'hesabim', T.me ] ] : [] ),
	[ 'ayarlar/brain', Past.ways ], [ 'ayarlar/brain/isler', Past.done ], ...( boot.team ? [ [ 'ayarlar/gecmis', Past.history ] ] : [] ),
	...( boot.team ? [ [ 'ayarlar/sablonlar', templates ], [ 'ayarlar/sablonlar/:slug', template ] ] : [] ),
	[ 'ayarlar/moduller', M.modules ], [ 'ayarlar/moduller/:slug', M.module ], [ 'ayarlar/moduller/:slug/ayar', tune ],
];

/** A helper has the pages of the duty, the modules' own among them; the server refuses the rest whatever this list says. */
const seen = '(\\/:id(\\/(durum|musteri|teslimat|odeme|gecmis|not';
const own_pages = { cargo: `siparisler${ seen }|kargo|teslim))?)?`, products: 'urunler(\\/(yeni|fikir(\\/[a-z-]+)?|:id(\\/(?!yorumlar).*)?))?', support: `mesajlar.*|musteriler.*|urunler\\/yorum.*|siparisler${ seen }))?)?` }[ boot.duty ];
const narrow = own_pages && new RegExp( `^(${ own_pages }|hesabim)$` ), shut = /^(ayarlar\/(baglantilar|odeme|satici|bildirimler|telefon|ekip)|hesabim)/;
const theirs = parts.flatMap( part => part.duty?.[ boot.duty ] || [] );
const open_to = narrow ? routes.filter( ( [ path ] ) => narrow.test( path ) || theirs.includes( path ) ) : boot.duty ? routes.filter( ( [ path ] ) => ! shut.test( path ) ) : routes;

const counts = day => { badge( day.ready, 'ready' ); badge( day.waiting, 'waiting' ); fresh = day.fresh; badge( fresh, 'fresh' ); };
let fresh = 0;
counts( boot );
/** A page that has just joined the menu says so for three days, or until this person has opened it. */
function joined( path ) {
	let opened = [];
	try { opened = JSON.parse( localStorage.getItem( 'codela.panel.opened' ) ) || []; } catch {}
	if ( boot.joined.includes( path ) && ! opened.includes( path ) ) {
		opened.push( path );
		try { localStorage.setItem( 'codela.panel.opened', JSON.stringify( opened ) ); } catch {}
	}
	for ( const name of boot.joined ) {
		const line = document.querySelector( `#drawer [data-to=${ name }]` ), mark = line?.querySelector( '.new-line' );
		if ( opened.includes( name ) ) mark?.remove(); else if ( line && ! mark ) line.insertAdjacentHTML( 'beforeend', '<span class="new-line">Yeni</span>' );
	}
}
start( {
	routes: open_to,
	tabs: { cargo: [ 'siparisler', 'hesabim' ], products: [ 'urunler', 'hesabim' ], support: [ 'mesajlar', 'siparisler', 'musteriler' ] }[ boot.duty ] || [ '', boot.stage > 1 ? 'siparisler' : 'vitrin', 'urunler' ],
	/** Two icons on every main page: Brain, then the page's own filter or the bell. */
	corner: ( here, _, inner ) => inner || narrow ? '' : [
		tap( { to: 'brain', cls: 'sf-ui-icon-button ask', extra: { 'aria-label': 'Brain ile konuş' } }, icon( 'mic', 22 ) ),
		! here.page.menu && tap( { to: 'bildirimler', cls: 'sf-ui-icon-button bell', extra: { 'aria-label': 'Bildirimler' + ( fresh ? `, ${ fresh } yeni` : '' ) } }, icon( 'bell', 22 ) + `<b data-fresh${ fresh ? '' : ' hidden' }>${ fresh || '' }</b>` ),
	],
	drawn( here, data ) {
		for ( const page of [ notices, payLink, brain ] ) if ( here.page !== page ) page.left();
		if ( here.page !== newOrder && here.page !== newBuyer ) newOrder.left();
		joined( here.path );
		if ( here.path !== '' || ! data ) return;
		counts( data );
		// The first order came while the app was open: the menu of a selling shop is another one.
		if ( data.orders && boot.stage < 2 && navigator.onLine ) location.reload();
	},
	// Lists and counts were set aside by the change: the badge on Siparişler follows at once.
	changed: () => { if ( boot.duty !== 'products' && ! recall( 'home' ) ) get( narrow ? 'counts' : 'home' ).then( counts ).catch( () => {} ); },
} );
keepUp().catch( () => {} );
// A phone that is signed out is not told any more; the way out never waits long for it.
document.addEventListener( 'click', event => {
	const link = event.target.closest( 'a' );
	if ( ! link || link.href !== new URL( boot.logout, location.href ).href ) return;
	event.preventDefault();
	Promise.race( [ leave().catch( () => {} ), new Promise( done => setTimeout( done, 2500 ) ) ] ).then( () => { location.href = link.href; } );
} );
