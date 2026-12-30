/**
 * Reklam ve ölçüm: Google Analytics, Meta and TikTok by one number each, and the goods for Google Merchant
 * by one address (class-visits.php). The shop itself asks its visitors for leave.
 */
import { post, remember, recall, forget } from 'codela-panel/api';
import { esc, icon, tap, val, row, info, stack, toggle, group, hint, title, blank, ghosts, main, save, field, label, toast } from 'codela-panel/ui';

const out = { target: '_blank', rel: 'noopener' };
const firms = {
	google: {
		name: 'Google Analytics', gives: 'Mağazana kim geliyor, satış nereden geliyor, görürsün.', number: 'Ölçüm kimliği', like: 'G-…',
		url: 'https://analytics.google.com/', open: 'Google Analytics’i aç', where: 'Google Analytics’te: Yönetici › Veri akışları › mağazan.',
	},
	meta: {
		name: 'Meta', gives: 'Instagram ve Facebook reklamından gelen satışları görürsün.', number: 'Pixel numarası',
		url: 'https://business.facebook.com/events_manager2', open: 'Meta’yı aç', where: 'Meta’da: Etkinlik Yöneticisi › Veri kaynakları.',
	},
	tiktok: {
		name: 'TikTok', gives: 'TikTok reklamından gelen satışları görürsün.', number: 'Pixel numarası',
		url: 'https://ads.tiktok.com/i18n/events_manager', open: 'TikTok’u aç', where: 'TikTok reklam hesabında: Araçlar › Etkinlikler.',
	},
};
const base = { tab: 'ayarlar', back: 'ayarlar/ozellik/pazar', load: 'links', ghost: () => ghosts( 4 ) };
const kept = ( answer, message ) => { remember( 'links', { ...recall( 'links' ), ...answer } ); forget( 'modules' ); toast( message ); return 'stay'; };
const soon = '<div class="cta fixed"><button type="button" class="primary" disabled>Satışa açılınca bağlanır</button></div>';
const cutOff = text => `<button type="button" class="quiet danger" data-act="remove">${ text }</button>`;
/** The first tap asks, the second one does it. */
const sure = ( screen, text ) => {
	const button = screen.querySelector( '[data-act=remove]' );
	if ( button.dataset.sure ) return true;
	button.dataset.sure = 1;
	button.textContent = text;
	return false;
};

const connection = slug => ( { ...base,
	view( { visit } ) {
		const f = firms[ slug ], id = visit[ slug ];
		if ( ! id ) return title( f.name, f.gives ) + `<form>${ group( [ field( 'id', f.number, '', { required: true, maxlength: 6000, placeholder: f.like || false, autocapitalize: 'characters', spellcheck: 'false' } ) ] ) }${ hint( f.where ) }${ group( [ row( { href: f.url, extra: out }, 'monitor', f.open ) ] ) }`
			+ ( visit.can ? save( 'Bağla', 'link' ) : soon ) + '</form>';
		return title( f.name, 'Bağlı' )
			+ group( [
				stack( 'code', f.number, [ id ] ),
				slug === 'google' && toggle( 'ads', 'tag', 'Google reklamım var', visit.ads ),
				row( { href: f.url, extra: out }, 'monitor', f.open ),
				row( { href: visit.look, extra: out }, 'eye', 'Çerez sorusunu gör' ),
			] )
			+ hint( 'Mağazan her ziyaretçiye bir kez çerez izni sorar. İzin vermeyen, sen ve ekibin sayılmaz.' ) + cutOff( 'Bağlantıyı kes' );
	},
	submit: async ( _, data ) => kept( await post( `links/visit/${ slug }`, data ), firms[ slug ].name + ' bağlandı' ),
	async act( data, name, _, screen ) {
		if ( name === 'ads' ) return kept( await post( 'links/ads', { on: ! data.visit.ads } ), data.visit.ads ? 'Kapandı' : 'Reklam izni de sorulacak' );
		if ( name !== 'remove' ) return null;
		return sure( screen, 'Kesmek için bir daha dokun' ) ? kept( await post( `links/visit/${ slug }/remove`, {} ), 'Bağlantı kesildi' ) : 'none';
	},
} );
export const google = connection( 'google' ), meta = connection( 'meta' ), tiktok = connection( 'tiktok' );

const step = ( n, text ) => `<div class="row step"><i>${ n }</i><span class="grow">${ esc( text ) }</span></div>`;
export const merchant = { ...base,
	view( { visit } ) {
		const g = visit.goods;
		if ( ! g ) return title( 'Google Merchant', 'Ürünlerin Google’da fotoğrafı ve fiyatıyla çıkar.' ) + group( [
			step( 1, 'Codela ürün listenin adresini verir' ), step( 2, 'Adresi Google Merchant’a yapıştırırsın' ), step( 3, 'Google listeyi her gün kendisi yeniler' ),
		] ) + ( visit.can ? main( { act: 'list' }, 'link', 'Ürün listemi hazırla' ) : soon );
		return title( 'Google Merchant', 'Ürün listen hazır' )
			+ group( [
				info( 'bag', 'Listedeki ürün', g.count ),
				tap( { act: 'copy', cls: 'row stack', extra: { 'data-text': g.url, 'aria-label': 'Listenin adresini kopyala' } }, `${ icon( 'copy', 21 ) }<span class="grow long"><small>Listenin adresi</small>${ esc( g.url ) }</span>` ),
			] )
			+ label( 'Google Merchant’ta' ) + group( [
				step( 1, 'Ürünler › Ürün ekle › Başka bir ürün kaynağı ekle' ), step( 2, 'Bir dosyadan ürün ekle’yi seç, adresi yapıştır' ),
				row( { href: 'https://merchants.google.com/mc/items', extra: out }, 'monitor', 'Google Merchant’ı aç' ),
			] )
			+ hint( 'Fotoğrafı ya da fiyatı olmayan ürün listeye girmez.' ) + cutOff( 'Listeyi kapat' );
	},
	async act( _, name, __, screen ) {
		if ( name === 'list' ) return kept( await post( 'links/goods', { on: true } ), 'Listen hazır' );
		if ( name !== 'remove' ) return null;
		return sure( screen, 'Adres bir daha çalışmaz. Kapatmak için dokun' ) ? kept( await post( 'links/goods', { on: false } ), 'Liste kapandı' ) : 'none';
	},
};

/** The rows on the page Bağlantılar. */
const rows = ( { visit } ) => [
	...Object.entries( firms ).map( ( [ slug, f ] ) => row( { to: 'ayarlar/baglantilar/' + slug }, 'monitor', f.name, visit[ slug ] ? val( 'Bağlı' ) : '' ) ),
	row( { to: 'ayarlar/baglantilar/merchant' }, 'monitor', 'Google Merchant', visit.goods ? val( 'Açık' ) : '' ),
];
export const routes = [ [ 'ayarlar/baglantilar/google', google ], [ 'ayarlar/baglantilar/meta', meta ], [ 'ayarlar/baglantilar/tiktok', tiktok ], [ 'ayarlar/baglantilar/merchant', merchant ] ];
export const joins = { reklam: rows };
