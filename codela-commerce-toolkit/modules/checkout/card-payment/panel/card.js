/** Card payment through the shop's own iyzico or PayTR account (class-cards.php): the connection of each, and how it stands on the payment page. */
import { post, remember, recall, forget } from 'codela-panel/api';
import { esc, tap, icon, val, row, info, toggle, group, hint, label, title, ghosts, save, field, toast } from 'codela-panel/ui';

const out = { target: '_blank', rel: 'noopener' };
const alarm = text => `<p class="error" role="alert">${ esc( text ) }</p>`;
const secret = { required: true, maxlength: 200, autocapitalize: 'off', spellcheck: 'false', type: 'password' };
const firms = {
	iyzico: { name: 'iyzico', of: 'iyzico', open: 'iyzico’yu aç', web: 'https://merchant.iyzipay.com/', join: [ 'https://www.iyzico.com/', 'iyzico hesabın yok mu?' ],
		fields: () => field( 'key', 'API anahtarı', '', secret ) + field( 'secret', 'Güvenlik anahtarı', '', secret ),
		where: 'İkisi de iyzico panelinde: Ayarlar › Firma Ayarları.' },
	paytr: { name: 'PayTR', of: 'PayTR', open: 'PayTR’yi aç', web: 'https://www.paytr.com/magaza/bilgi', join: [ 'https://www.paytr.com/', 'PayTR hesabın yok mu?' ],
		fields: () => field( 'shop', 'Mağaza no', '', { required: true, maxlength: 20, inputmode: 'numeric' } ) + field( 'key', 'Mağaza parola', '', secret ) + field( 'secret', 'Mağaza gizli anahtar', '', secret ),
		where: 'Üçü de PayTR panelinde: Bilgi sayfası.' },
};
const kept = ( answer, message ) => { remember( 'links', { ...recall( 'links' ), ...answer } ); [ 'payment', 'settings', 'modules', 'orders/' ].forEach( forget ); toast( message ); return 'stay'; };

/** PayTR tells about a payment only at an address that is written in its own panel. */
const tell = url => label( 'Bir adım kaldı' ) + group( [
	tap( { act: 'copy', cls: 'row stack', extra: { 'data-text': url, 'aria-label': 'Bildirim adresini kopyala' } }, `${ icon( 'copy', 21 ) }<span class="grow long"><small>Bildirim adresi</small>${ esc( url ) }</span>` ),
	row( { href: 'https://www.paytr.com/magaza/ayarlar', extra: out }, 'card', 'PayTR ayarlarını aç' ),
] ) + hint( 'Adresi kopyala, PayTR’de Ayarlar › Bildirim URL alanına yapıştır. İlk ödeme gelince bu yazı kalkar.' );

const page = slug => ( { tab: 'ayarlar', back: 'ayarlar/baglantilar', load: 'links', ghost: () => title( firms[ slug ].name ) + ghosts( 3 ),
	view( { cards } ) {
		const f = firms[ slug ], c = cards[ slug ];
		if ( ! c.on ) return title( f.name, `Müşterin kartla öder, para ${ f.of } hesabına geçer.` ) + `<form>${ group( [ f.fields() ] ) }${ hint( f.where ) }${ group( [ row( { href: f.web, extra: out }, 'card', f.open ), row( { href: f.join[ 0 ], extra: out }, 'plus', f.join[ 1 ] ) ] ) }`
			+ ( c.can ? save( 'Bağla', 'link' ) : '<div class="cta fixed"><button type="button" class="primary" disabled>Satışa açılınca bağlanır</button></div>' ) + '</form>';
		return title( f.name, 'Bağlı' ) + ( c.why ? alarm( 'Son ödeme sayfası açılmadı: ' + c.why ) : '' ) + ( c.tell ? tell( c.tell ) : '' )
			+ group( [
				toggle( 'show', 'card', 'Müşteriye göster', c.shown ),
				toggle( 'split', 'layers', 'Taksit', c.split ),
				slug === 'paytr' ? toggle( 'practise', 'flow', 'Deneme ödemesi', c.test ) : c.test && info( 'flow', 'Deneme hesabı', 'Açık' ),
			] )
			+ hint( c.test ? 'Denemede gerçek para çekilmez, kartla ödemeyi yalnız sen görürsün.' : c.split ? `Taksit sayısını ve vade farkını ${ f.of } belirler.` : 'Müşterin yalnız tek çekimle öder.' )
			+ group( [ row( { href: f.web, extra: out }, 'monitor', f.open ) ] ) + '<button type="button" class="quiet danger" data-act="remove">Bağlantıyı kes</button>';
	},
	submit: async ( _, data ) => kept( await post( 'links/card/' + slug, data ), firms[ slug ].name + ' bağlandı' ),
	async act( { cards }, name, _, screen ) {
		const c = cards[ slug ], says = { show: [ 'shown', 'Kartla ödeme açık', 'Kartla ödeme kapalı' ], split: [ 'split', 'Taksit açık', 'Yalnız tek çekim' ], practise: [ 'test', 'Deneme açık, yalnız sen görürsün', 'Gerçek ödeme açık' ] }[ name ];
		if ( says ) return kept( await post( `links/card/${ slug }/${ name }`, { on: ! c[ says[ 0 ] ] } ), says[ c[ says[ 0 ] ] ? 2 : 1 ] );
		if ( name !== 'remove' ) return null;
		const button = screen.querySelector( '[data-act=remove]' );
		if ( ! button.dataset.sure ) { button.dataset.sure = 1; button.textContent = 'Kesmek için bir daha dokun'; return 'none'; }
		return kept( await post( `links/card/${ slug }/remove`, {} ), 'Bağlantı kesildi' );
	},
} );

export const routes = Object.keys( firms ).map( slug => [ 'ayarlar/baglantilar/' + slug, page( slug ) ] );
const how = c => ! c.on ? '' : c.why ? val( 'Kontrol et', 'warn' ) : c.tell ? val( 'Bir adım kaldı', 'warn' ) : val( ! c.shown ? 'Kapalı' : c.test ? 'Deneme' : 'Bağlı' );
/** The rows on the page Bağlantılar. */
export const joins = { odeme: ( { cards } ) => Object.entries( firms ).map( ( [ slug, f ] ) => row( { to: 'ayarlar/baglantilar/' + slug }, 'card', f.name, how( cards[ slug ] ) ) ) };
