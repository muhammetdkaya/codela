/** Codela Nokta: its pages, and the number beside Destek. */
import { boot, get, recall, words } from 'codela-panel/api';
import { esc, icon, tap, row, title, group } from 'codela-panel/ui';
import { start, badge, looks, chooseLook } from 'codela-panel/machine';
import * as M from 'codela-merkez/shops';
import * as D from 'codela-merkez/support';
import * as T from 'codela-merkez/trials';
import * as C from 'codela-merkez/care';
import { linking, proving } from 'codela-merkez/link';
import { bar } from 'codela-merkez/open';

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
	full: 'Şu anda bütün deneme yerleri dolu. Yarın yeniden dene ya da bize yaz.',
	closed: 'Hesabından şu anda yeni mağaza açılamıyor.',
	busy: 'Mağazan hazırlanıyor. Birkaç saniye sonra yeniden dene.',
	place: 'Deneme mağazaları bu sitede kurulamıyor. Nedeni Ayarlar › Deneme mağazaları sayfasında yazar.',
	start: 'Site klasörüne yazılamadı. Hosting alanın dolmuş olabilir.',
	late: 'Deneme günlerin bitti. Devam etmek için bize yaz.',
	photos: 'Bu konuşmaya daha fazla fotoğraf sığmıyor.',
	texts: 'Önce üyelik sözleşmesini ve aydınlatma metnini ekle.',
	front: 'Önce üyelerin mağaza açabilmesi gerekiyor: Ayarlar › Deneme mağazaları.',
	same: 'İki metin için ayrı sayfalar seç.',
	looks: 'Çok sık baktın. On dakika sonra yeniden dene.',
	most: 'Hesabında yeterince site var. Daha fazlası için bize yaz.',
	mail: 'Önce e-postanı doğrula.',
	mail_code: 'Kod doğru değil.',
	mail_old: 'Bu kod artık geçmiyor. Yenisini iste.',
	mail_wait: 'Bir saniye sonra yeniden dene.',
	mail_most: 'Bugün yeterince kod gönderdik. Yarın yeniden dene ya da bize yaz.',
	mail_send: 'E-posta gönderilemedi. Biraz sonra yeniden dene.',
	silent: 'Siten cevap vermedi. Yeniden dene.',
	slow: 'Az önce yazdın. Yarım dakika sonra yeniden dene.',
} );

const letter = boot.name.trim().charAt( 0 ).toLocaleUpperCase( 'tr' );
const settings = { root: true, ready: C.known,
	view: () => title( 'Ayarlar' ) + `<div class="group who"><i>${ esc( letter ) }</i><span class="grow"><b>${ esc( boot.name ) }</b><small>${ esc( boot.email ) }</small></span></div><h2 class="list-label">Görünüm</h2>` + looks()
		+ ( boot.team ? '' : C.ownSettings().join( '' ) ) + ( boot.team ? group( [ row( { to: 'ayarlar/acilis' }, 'template', 'Açılış sayfası' ), row( { to: 'ayarlar/deneme' }, 'store', 'Deneme mağazaları' ) ] ) : '' )
		+ group( [ tap( { href: boot.logout, cls: 'row' }, icon( 'logout', 21 ) + '<span class="grow">Çıkış yap</span>' ) ] ),
	act: ( _, name, value ) => { if ( name === 'theme' ) { chooseLook( value ); return 'stay'; } if ( name === 'letters' ) return C.letters(); },
};

const count = home => { badge( home.talks, 'talks' ); C.count( home.fresh ); };
start( {
	routes: [
		[ '', M.home ], [ 'magaza/ac', T.opening ], [ 'ac/:slug', T.begin ], [ 'magaza/yeni', M.fresh ], [ 'magaza/bagla', linking ], [ 'magaza/bagla/eposta', proving ], [ 'gir/:id', T.entering ], [ 'magaza/:id', M.shop ], [ 'magaza/:id/durum', M.status ], [ 'magaza/:id/izin', C.access ], [ 'magaza/:id/kapat', C.closing ], [ 'bildirimler', C.notices ], [ 'magaza/:id/sil', T.removing ],
		[ 'magaza/:id/hosting', M.hosting ], [ 'magaza/:id/alanadi', M.domain ], [ 'magaza/:id/hosting/tasi', C.moving ], [ 'magaza/:id/alanadi/tasi', C.leaving ],
		[ 'magaza/:id/bilgi', M.editShop ], [ 'magaza/:id/hosting/bilgi', M.editHosting ], [ 'magaza/:id/alanadi/bilgi', M.editDomain ],
		[ 'destek', D.talks ], [ 'destek/yeni', D.ask ], [ 'destek/yeni/:id', D.ask ], [ 'destek/:id', D.talk ],
		[ 'ayarlar', settings ], [ 'ayarlar/deneme', T.manage ], [ 'ayarlar/deneme/metinler', T.texts ], [ 'ayarlar/acilis', T.front ],
	],
	corner: ( here, data, inner ) => inner ? '' : M.corner( here.path === '' ? data : null ),
	drawn: ( here, data ) => { bar(); if ( here.path === '' && data ) count( data ); },
	changed: () => { if ( ! recall( 'home' ) ) get( 'home' ).then( count ).catch( () => {} ); },
} );
if ( ! recall( 'home' ) ) get( 'home' ).then( count ).catch( () => {} );
