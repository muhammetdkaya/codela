/** Codela Merkez: its pages, and the number beside Destek. */
import { boot, get, recall, words } from 'codela-panel/api';
import { esc, icon, tap, title, group } from 'codela-panel/ui';
import { start, badge, looks, chooseLook } from 'codela-panel/machine';
import * as M from 'codela-merkez/shops';
import * as D from 'codela-merkez/support';

Object.assign( words, {
	store: 'Mağazanın adını yaz.',
	address: 'Adresi aysebutik.com gibi yaz.',
	day: 'Tarihi kontrol et.',
	price: 'Ücreti 3.090 gibi yaz.',
	link: 'Hesap adresini kontrol et.',
	nomember: 'Bu e-postayla üyelik yok. Adını yazarsan üyelik açılır.',
	person: 'Müşterinin adını yaz.',
	member: 'Üyelik açılamadı. E-postayı kontrol et.',
	message: 'Bir iki cümle yaz.',
	slow: 'Az önce yazdın. Yarım dakika sonra yeniden dene.',
} );

const letter = boot.name.trim().charAt( 0 ).toLocaleUpperCase( 'tr' );
const settings = { root: true,
	view: () => title( 'Ayarlar' ) + `<div class="group who"><i>${ esc( letter ) }</i><span class="grow"><b>${ esc( boot.name ) }</b><small>${ esc( boot.email ) }</small></span></div><h2 class="list-label">Görünüm</h2>` + looks()
		+ group( [ tap( { href: boot.logout, cls: 'row' }, icon( 'logout', 21 ) + '<span class="grow">Çıkış yap</span>' ) ] ),
	act: ( _, name, value ) => { if ( name === 'theme' ) { chooseLook( value ); return 'stay'; } },
};

const count = home => badge( home.talks, 'talks' );
start( {
	routes: [
		[ '', M.home ], [ 'magaza/yeni', M.fresh ], [ 'magaza/:id', M.shop ], [ 'magaza/:id/durum', M.status ],
		[ 'magaza/:id/hosting', M.hosting ], [ 'magaza/:id/alanadi', M.domain ],
		[ 'magaza/:id/bilgi', M.editShop ], [ 'magaza/:id/hosting/bilgi', M.editHosting ], [ 'magaza/:id/alanadi/bilgi', M.editDomain ],
		[ 'destek', D.talks ], [ 'destek/yeni', D.ask ], [ 'destek/yeni/:id', D.ask ], [ 'destek/:id', D.talk ],
		[ 'ayarlar', settings ],
	],
	corner: ( here, data ) => here.path === '' && data ? M.corner( data ) : '',
	drawn: ( here, data ) => { if ( here.path === '' && data ) count( data ); },
	changed: () => { if ( ! recall( 'home' ) ) get( 'home' ).then( count ).catch( () => {} ); },
} );
if ( ! recall( 'home' ) ) get( 'home' ).then( count ).catch( () => {} );
