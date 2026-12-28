/** Store app: the pages of the owner's panel and what the menus show beside them. */
import { boot, get, recall } from 'codela-panel/api';
import { icon, tap } from 'codela-panel/ui';
import { start, badge, looks, chooseLook } from 'codela-panel/machine';
import { home } from 'codela-panel/home';
import * as O from 'codela-panel/orders';
import { refund } from 'codela-panel/refund';
import { notices } from 'codela-panel/notices';
import { payLink } from 'codela-panel/link';
import { search, searchFrom } from 'codela-panel/search';
import * as P from 'codela-panel/products';
import * as S from 'codela-panel/settings';
import * as V from 'codela-panel/storefront';
import * as M from 'codela-panel/modules';
import * as C from 'codela-panel/money';
import * as K from 'codela-panel/people';
import * as R from 'codela-panel/reports';
import * as G from 'codela-panel/campaigns';
import * as own from 'codela-panel/own';

const routes = [
	[ '', home ], [ 'bildirimler', notices ], [ 'ara', search ], ...( own.routes || [] ),
	[ 'siparisler', O.orders ], [ 'siparisler/link', payLink ], [ 'siparisler/:id', O.order ], [ 'siparisler/:id/durum', O.status ], [ 'siparisler/:id/musteri', O.customer ],
	[ 'siparisler/:id/teslimat', O.delivery ], [ 'siparisler/:id/odeme', O.payment ], [ 'siparisler/:id/gecmis', O.history ], [ 'siparisler/:id/not', O.note ],
	[ 'siparisler/:id/onay', O.confirm ], [ 'siparisler/:id/kargo', O.ship ], [ 'siparisler/:id/teslim', O.finish ], [ 'siparisler/:id/iptal', O.cancel ], [ 'siparisler/:id/iade', refund ],
	[ 'urunler', P.products ], [ 'urunler/yeni', P.newProduct ], [ 'urunler/:id', P.product ], [ 'urunler/:id/fiyat', P.price ], [ 'urunler/:id/stok', P.stock ],
	[ 'urunler/:id/bilgi', P.about ], [ 'urunler/:id/kategori', P.category ], [ 'urunler/:id/kod', P.code ], [ 'urunler/:id/agirlik', P.weight ], [ 'urunler/:id/foto', P.photos ],
	[ 'raporlar', R.reports ], [ 'raporlar/urunler', R.best ], [ 'raporlar/kaynak', R.origin ],
	[ 'kampanyalar', G.campaigns ], [ 'kampanyalar/yeni', G.newCoupon ], [ 'kampanyalar/:id', G.coupon ],
	[ 'vitrin', V.storefront ], [ 'vitrin/logo', V.logo ], [ 'vitrin/renk', V.colour ], [ 'vitrin/menu', V.look ],
	[ 'vitrin/sayfa/:id', V.sections ], [ 'vitrin/sayfa/:id/:n', V.section ], [ 'vitrin/sayfa/:id/:n/:m', V.item ],
	[ 'mesajlar', K.messages ], [ 'mesajlar/:id', K.message ], [ 'musteriler', K.customers ], [ 'musteriler/:id', K.customer ],
	[ 'ayarlar', S.settings ], [ 'ayarlar/magaza', S.store ], [ 'ayarlar/durum', S.status ], [ 'ayarlar/iletisim', S.contact ],
	[ 'ayarlar/bildirimler', S.notices ], [ 'ayarlar/bildirimler/adres', S.mailbox ], [ 'ayarlar/profil', S.profile( looks, chooseLook ) ], [ 'ayarlar/teknik', S.technical ],
	[ 'ayarlar/odeme', C.payment ], [ 'ayarlar/odeme/hesap', C.account ], [ 'ayarlar/odeme/hesap/:n', C.account ], [ 'ayarlar/kargo', C.shipping ], [ 'ayarlar/satici', S.seller ],
	[ 'ayarlar/moduller', M.modules ], [ 'ayarlar/moduller/:slug', M.module ],
];

const counts = day => { badge( day.ready, 'ready' ); badge( day.waiting, 'waiting' ); fresh = day.fresh; badge( fresh, 'fresh' ); };
let fresh = 0;
counts( boot );
start( {
	routes,
	tabs: [ '', 'siparisler', 'urunler' ],
	corner: here => here.path === '' ? tap( { to: 'bildirimler', cls: 'sf-ui-icon-button sf-ui-icon-button--soft bell', extra: { 'aria-label': 'Bildirimler' + ( fresh ? `, ${ fresh } yeni` : '' ) } }, icon( 'bell', 22 ) + `<b data-fresh${ fresh ? '' : ' hidden' }>${ fresh || '' }</b>` ) + tap( { href: boot.home, cls: 'sf-ui-icon-button sf-ui-icon-button--soft', extra: { 'aria-label': 'Mağazamı gör' } }, icon( 'store', 22 ) ) : '',
	/** The lists that grow have a way to look something up. */
	beside: here => [ 'siparisler', 'urunler', 'musteriler' ].includes( here.path ) ? tap( { to: 'ara', cls: 'sf-ui-icon-button sf-ui-icon-button--soft', extra: { 'aria-label': 'Ara' } }, icon( 'search', 22 ) ) : '',
	drawn( here, data ) {
		if ( [ '', 'siparisler', 'urunler', 'musteriler' ].includes( here.path ) ) searchFrom( here.path );
		for ( const page of [ notices, payLink ] ) if ( here.page !== page ) page.left();
		if ( here.path !== '' || ! data ) return;
		counts( data );
		// The first order came while the app was open.
		if ( data.orders ) for ( const name of [ 'raporlar', 'musteriler' ] ) document.querySelector( `#drawer [data-to=${ name }]` ).hidden = false;
	},
	// Lists and counts were set aside by the change: the badge on Siparişler follows at once.
	changed: () => { if ( ! recall( 'home' ) ) get( 'home' ).then( counts ).catch( () => {} ); },
} );
