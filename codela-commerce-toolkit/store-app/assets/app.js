/** Store app: the pages of the owner's panel and what the menus show beside them. */
import { boot, get } from 'codela-panel/api';
import { esc, icon, tap } from 'codela-panel/ui';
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
import * as Topics from 'codela-panel/topics';
import { outbox } from 'codela-panel/outbox';
import { automations } from 'codela-panel/automations';
import * as C from 'codela-panel/money';
import * as K from 'codela-panel/people';
import * as R from 'codela-panel/reports';
import * as F from 'codela-panel/figures';
import * as Rules from 'codela-panel/rules';
import * as Write from 'codela-panel/contents';
import * as Ask from 'codela-panel/requests';
import * as Past from 'codela-panel/history';
import * as Idea from 'codela-panel/ideas';
import * as G from 'codela-panel/campaigns';
import * as own from 'codela-panel/own';
import { parts, brought } from 'codela-panel/parts';

parts.push( ...await Promise.all( boot.parts.map( name => import( 'codela-panel/' + name ) ) ) );

const routes = [
	...( boot.team ? outbox : [] ),
	[ '', boot.service ? Ask.desk : home ], [ 'talepler', Ask.requests ], [ 'talepler/:id', Ask.request ], [ 'bildirimler', notices ], [ 'brain', brain ], ...( own.routes || [] ),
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
	...Topics.routes, [ 'ayarlar/magaza', S.store ], [ 'ayarlar/durum', S.status ], [ 'ayarlar/iletisim', { view: () => '', ready: () => 'replace:ayarlar/magaza' } ],
	[ 'ayarlar/bildirimler', S.notices ], [ 'ayarlar/bildirimler/adres', S.mailbox ], [ 'ayarlar/telefon', phone ], [ 'ayarlar/profil', S.profile( looks, chooseLook ) ], ...( boot.technical ? S.technical : [] ),
	[ 'ayarlar/odeme/hesap', C.account ], [ 'ayarlar/odeme/hesap/:n', C.account ], [ 'ayarlar/kargo', C.shipping ], [ 'ayarlar/kargo/teslim', C.pickup ], [ 'ayarlar/satici', S.seller ], [ 'ayarlar/etbis', S.etbis ],
	...( boot.technical ? [ [ 'ayarlar/baglantilar', { ...Y.links, load: 'technical/links', back: 'ayarlar/teknik' } ] ] : [] ), ...brought( 'routes' ), ...( boot.preview ? [ [ 'ayarlar/baglantilar/:slug', Y.link ] ] : [] ),
	...( boot.team ? [ [ 'ayarlar/ekip', { ...T.team, back: 'ayarlar/magazam' } ], [ 'ayarlar/ekip/yeni', T.invite ], [ 'ayarlar/ekip/:id', T.member ] ] : [] ),
	...( boot.duty ? [ [ 'hesabim', T.me ] ] : [] ),
	[ 'ayarlar/brain', { ...Past.ways, back: 'ayarlar/ozellikler' } ], [ 'ayarlar/brain/isler', Past.done ], ...( boot.team ? [ [ 'ayarlar/gecmis', Past.history ] ] : [] ),
	...( boot.team ? automations : [] ),
];

/** A helper has the pages of the duty, the modules' own among them; the server refuses the rest whatever this list says. */
const seen = '(\\/:id(\\/(durum|musteri|teslimat|odeme|gecmis|not';
const own_pages = { cargo: `siparisler${ seen }|kargo|teslim))?)?`, products: 'urunler(\\/(yeni|fikir(\\/[a-z-]+)?|:id(\\/(?!yorumlar).*)?))?', support: `mesajlar.*|musteriler.*|urunler\\/yorum.*|siparisler${ seen }))?)?` }[ boot.duty ];
const narrow = own_pages && new RegExp( `^(${ own_pages }|hesabim)$` ), shut = /^(ayarlar\/(baglantilar|odeme|fatura|satici|bildirimler|telefon|ekip)|hesabim)/;
const front = boot.service ? 'Görünüm' : 'Vitrin';
const theirs = parts.flatMap( part => part.duty?.[ boot.duty ] || [] );
const delegated = path => boot.technical && ( path.startsWith( 'ayarlar/teknik' ) || path === 'ayarlar/baglantilar' );
/** A site that offers a service has no shop pages; a shop has no Talepler. The server closes their doors too. */
const service = /^(|bildirimler|hesabim|talepler.*|vitrin(\/.*)?|ayarlar|ayarlar\/(magazam|magaza|durum|iletisim|telefon|profil|gecmis|sablon.*|ekip.*|teknik.*))$/;
const kept = ( [ path ] ) => boot.service ? service.test( path ) : ! path.startsWith( 'talepler' );
const open_to = ( narrow ? routes.filter( ( [ path ] ) => delegated( path ) || narrow.test( path ) || theirs.includes( path ) ) : boot.duty ? routes.filter( ( [ path ] ) => delegated( path ) || ! shut.test( path ) ) : routes ).filter( kept );

const drawer = document.querySelector( '#drawer' ), work = drawer.querySelector( '.isler' );
const urgent = [
	[ 'wire', 'siparisler', 'bank', 'Havale onayı' ],
	[ 'review', 'siparisler', 'shield', 'İncelenecekler' ],
	[ 'late', 'siparisler', 'truck', 'Geciken kargolar' ],
	[ 'quote', 'siparisler/teklifler', 'doc', 'Teklif isteyenler' ],
];
const later = [
	[ 'wait', 'siparisler', '', 'Ödeme bekleyen' ],
	[ 'open', 'siparisler/sepetler', '', 'Sepette kalanlar' ],
	[ 'low', 'urunler', '', 'Stoğu azalanlar' ],
	[ 'hold', 'urunler/yorumlar', '', 'Yeni yorumlar' ],
	[ 'kalan', 'mesajlar/giden', '', 'Gitmeyen mesajlar' ],
];
let expanded, spot, fresh = 0, revision = 0;
function showWork() {
	if ( ! work ) return;
	const active = ( [ key, path ] ) => spot?.path === path && spot.filter === key;
	const present = ( [ key ] ) => boot.queues[ key ] > 0;
	const first = urgent.filter( present ), next = later.filter( present );
	const on = expanded ?? next.some( active );
	const line = ( item, child ) => {
		const [ key, path, glyph, label ] = item, n = boot.queues[ key ];
		return tap( { act: 'open:' + path + ':' + key, cls: 'menu-line' + ( child ? ' alt' : '' ) + ( active( item ) ? ' chosen' : '' ), extra: active( item ) ? { 'aria-current': 'page' } : {} },
			( child ? '' : icon( glyph, 22 ) ) + '<span>' + label + '</span>' + ( child ? '<b>' + n + '</b>' : '<span class="count">' + n + '</span>' ) );
	};
	const total = next.reduce( ( sum, [ key ] ) => sum + boot.queues[ key ], 0 );
	work.innerHTML = first.map( item => line( item, false ) ).join( '' ) + ( total ? tap( { act: 'pending', cls: 'menu-line', extra: { 'aria-expanded': String( on ) } },
		icon( 'clock', 22 ) + '<span>Bekleyen işler</span>' + icon( 'next', 13 ) + '<span class="count">' + total + '</span>' ) : '' ) + ( on ? next.map( item => line( item, true ) ).join( '' ) : '' );
	if ( [ ...first, ...next ].some( active ) ) {
		const other = drawer.querySelector( '[data-to].chosen' );
		other?.classList.remove( 'chosen' );
		other?.removeAttribute( 'aria-current' );
	}
}
work?.addEventListener( 'click', event => {
	const button = event.target.closest( '[data-act=pending]' );
	if ( ! button ) return;
	event.stopPropagation();
	expanded = button.getAttribute( 'aria-expanded' ) !== 'true';
	showWork();
	work.querySelector( '[data-act=pending]' ).focus( { preventScroll: true } );
} );
function counts( day ) {
	badge( day.ready, 'ready' );
	badge( day.waiting, 'waiting' );
	badge( day.asked, 'asked' );
	badge( day.missingCount ? day.missingCount + ' eksik' : '', 'eksik' );
	fresh = day.fresh;
	badge( fresh, 'fresh' );
	boot.queues = day.queues;
	showWork();
}
counts( boot );
start( {
	routes: open_to,
	parentName: path => ( {
		ayarlar: 'Ayarlar', vitrin: front, 'ayarlar/ozellikler': 'Özellikler', 'ayarlar/magazam': boot.service ? 'Sitem' : 'Mağazam',
		'ayarlar/odeme': 'Ödeme yöntemleri', 'ayarlar/odeme/kart': 'Kredi kartı', 'ayarlar/odeme/havale': 'Havale / EFT',
		'ayarlar/otomasyon': 'Otomasyonlar', 'ayarlar/ekip': 'Ekip ve yetkiler', 'ayarlar/sablon': 'Şablon',
		'ayarlar/teslimat': 'Kargo ücreti ve firması', 'ayarlar/teslimat/firma': 'Kargo firması', 'ayarlar/fatura/program': 'Fatura programı',
		'ayarlar/teknik': 'Teknik ayarlar', 'ayarlar/bildirimler': 'Bildirimler', 'ayarlar/satici': 'Satıcı bilgileri',
		'ayarlar/ozellik/urun': 'Ürün sayfası', 'ayarlar/ozellik/odeme': 'Sepet', 'ayarlar/ozellik/siparis': 'Sipariş ve fatura',
		'ayarlar/ozellik/kargo': 'Kargo takibi ve stok', 'ayarlar/ozellik/pazar': 'Pazaryeri ve reklam', 'vitrin/icerik': 'Sayfa ve yazılar',
	} )[ path ] || ( path?.startsWith( 'vitrin/' ) ? front : path?.startsWith( 'ayarlar/otomasyon/' ) ? 'Otomasyonlar' : 'Ayarlar' ),
	tabs: { cargo: [ 'siparisler', 'hesabim' ], products: [ 'urunler', 'hesabim' ], support: [ 'mesajlar', 'siparisler', 'musteriler' ] }[ boot.duty ] || ( boot.service ? [ '', 'talepler', 'vitrin/icerik' ] : [ '', boot.stage > 1 ? 'siparisler' : 'vitrin', 'urunler' ] ),
	/** Two icons on every main page: Brain, then the page's own filter or the bell. */
	corner: ( here, data, inner ) => inner || narrow ? '' : here.path === 'ayarlar' ?
		tap( { to: 'ayarlar/profil', cls: 'sf-ui-icon-button v5profile', extra: { 'aria-label': 'Profil ve görünüm' } }, '<i>' + esc( ( ( data?.settings || data )?.user?.name || boot.store ).slice( 0, 1 ).toLocaleUpperCase( 'tr' ) ) + '</i>' ) : [
		! boot.service && tap( { to: 'brain', cls: 'sf-ui-icon-button ask', extra: { 'aria-label': 'Brain ile konuş' } }, icon( 'mic', 22 ) ),
		! here.page.menu && tap( { to: 'bildirimler', cls: 'sf-ui-icon-button bell', extra: { 'aria-label': 'Bildirimler' + ( fresh ? `, ${ fresh } yeni` : '' ) } }, icon( 'bell', 22 ) + `<b data-fresh${ fresh ? '' : ' hidden' }>${ fresh || '' }</b>` ),
	],
	drawn( here, data ) {
		for ( const page of [ notices, payLink, brain ] ) if ( here.page !== page ) page.left();
		if ( here.page !== newOrder && here.page !== newBuyer ) newOrder.left();
		if ( spot !== here ) expanded = undefined;
		spot = here;
		showWork();
		if ( here.path !== '' || ! data ) return;
		if ( data.queues ) counts( data );
		// The first order came while the app was open: the menu of a selling shop is another one.
		if ( data.orders && boot.stage < 2 && navigator.onLine ) location.reload();
	},
	// Lists and counts were set aside by the change: the badge on Siparişler follows at once.
	changed: () => {
		const mine = ++revision;
		if ( boot.duty !== 'products' ) get( 'counts' ).then( day => { if ( mine === revision ) counts( day ); } ).catch( () => {} );
	 },
} );
keepUp().catch( () => {} );
// A phone that is signed out is not told any more; the way out never waits long for it.
document.addEventListener( 'click', event => {
	const link = event.target.closest( 'a' );
	if ( ! link || link.href !== new URL( boot.logout, location.href ).href ) return;
	event.preventDefault();
	Promise.race( [ leave().catch( () => {} ), new Promise( done => setTimeout( done, 2500 ) ) ] ).then( () => { location.href = link.href; } );
} );
