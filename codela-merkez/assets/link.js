/** "WordPress sitem var": the member's own site is looked at, what is missing is added there, and the site's yes brings it here. */
import { boot, post, remember, recall, forget } from 'codela-panel/api';
import { icon, tap, val, row, info, group, field, hint, title, ghosts, save, toast } from 'codela-panel/ui';
import { terms, prove, resend, codeInput, wrongMail } from 'codela-merkez/open';

export const linkPage = 'magaza/bagla';
const again = `<div class="cta">${ tap( { act: 'look', cls: 'outline' }, icon( 'refresh', 19 ) + 'Yeniden bak' ) }</div>`;
const other = '<button type="button" class="quiet" data-act="other">Başka adres yaz</button>';

/** Why nothing could be seen there: head, what to do. */
const shut = {
	closed: [ 'Siten açılmıyor', 'Adresi kontrol et ya da siten açılınca yeniden bak.' ],
	guard: [ 'Siten Codela’yı içeri almıyor', 'Güvenlik eklentinde REST API kapalı olabilir. Açıp yeniden bak.' ],
	other: [ 'Bu adreste WordPress yok', 'Siten başka bir yerdeyse yeni mağaza açıp ürünlerini getirebilirsin.' ],
};
const wizard = slug => `plugin-install.php?s=${ slug }&tab=search&type=term`;
/** What the plugin there says is in its way: row, what to do, the page of that site's own admin. */
const lacks = {
	shop: [ 'WooCommerce', 'Ekle', wizard( 'woocommerce' ) ],
	shop_off: [ 'WooCommerce', 'Aç', 'plugins.php' ],
	shop_old: [ 'WooCommerce', 'Güncelle', 'update-core.php' ],
	links: [ 'Kalıcı bağlantılar', 'Yazı adını seç', 'options-permalink.php' ],
	page: [ '“panel” adresli sayfan', 'Adresini değiştir', 'edit.php?post_type=page&s=panel' ],
};
const there = ( site, page ) => ( { href: site.admin + page, extra: { target: '_blank', rel: 'noopener' } } );
const has = name => info( 'check', name, 'Var' );
const add = ( site, name, slug ) => row( there( site, wizard( slug ) ), 'plus', name, val( 'Ekle', 'warn' ) );

function report( site ) {
	const name = site.name || site.address, sub = site.name ? site.address : '';
	if ( site.why === 'moved' ) return title( 'Adresin değişmiş', `${ site.address } artık ${ site.name } adresine gidiyor.` ) + `<div class="cta">${ tap( { act: 'look:' + site.name, cls: 'primary' }, `${ icon( 'search', 19 ) }Oraya bak` ) }</div>` + other;
	if ( site.why ) return title( ...shut[ site.why ] ) + ( site.why === 'other' && recall( 'home' )?.open ? `<div class="cta">${ tap( { to: 'magaza/ac', cls: 'primary' }, 'Yeni mağaza aç' ) }</div>` : again ) + other;
	const fix = lacks[ site.lacks ], shop = site.lacks.startsWith( 'shop' );
	const missing = ! site.shop || site.codela !== 'here' || site.lacks;
	return title( name, sub ) + group( [
		has( 'WordPress' ),
		site.shop && ! shop ? has( 'WooCommerce' ) : ! shop && add( site, 'WooCommerce', 'woocommerce' ),
		fix && row( there( site, fix[ 2 ] ), 'alert', fix[ 0 ], val( fix[ 1 ], 'warn' ) ),
		site.codela === 'here' ? has( 'Codela' ) : site.codela === 'old' ? row( there( site, 'update-core.php' ), 'alert', 'Codela', val( 'Güncelle', 'warn' ) ) : add( site, 'Codela', 'codela-commerce-toolkit' ),
	] ) + ( missing ? hint( 'Eklemeden önce sitenin yedeğini al. Ürünlerin ve tasarımın olduğu gibi kalır.' ) + again
		: hint( 'Sitende bir kez onay verirsin, sonra buraya dönersin.' ) + `<div class="cta">${ tap( { act: 'go', cls: 'primary' }, 'Hesabıma ekle' ) }</div>` + terms( 'hint' ) ) + other;
}

const look = address => post( 'link', { address } ).then( state => { remember( 'link', state ); return 'stay'; } );
let typing = false;
export const linking = { tab: '', back: '', load: 'link', ghost: () => ghosts( 3 ),
	view: ( { site, waiting } ) => waiting ? title( 'Siten ekleniyor', site.address ) + ghosts( 3 )
		: site && ! typing ? report( site )
		: title( 'WordPress siten', 'Adresini yaz, hazır mı bakalım.' ) + `<form>${ group( [ field( 'address', 'Adresi', site?.address || '', { required: true, inputmode: 'url', autocapitalize: 'off', spellcheck: 'false', maxlength: 300, placeholder: 'aysebutik.com', enterkeyhint: 'go' } ) ] ) }${ save( 'Siteme bak' ) }</form>`,
	submit( _, data ) { return look( data.address ).then( answer => { typing = false; return answer; } ); },
	act( { site }, name, value ) {
		if ( name === 'look' ) return look( value || site.address );
		if ( name === 'other' ) { typing = true; return 'stay'; }
		if ( name === 'go' && ! boot.known ) return 'open:magaza/bagla/eposta';
		if ( name === 'go' ) return post( 'link/start', {} ).then( ( { go } ) => { location.assign( go ); return new Promise( () => {} ); } );
	},
	/** Back from the site: it is asked whether its administrator said yes. Someone who came back without an answer sees the button again. */
	ready( _, state ) {
		if ( ! state.waiting ) return;
		return post( 'link/finish', {} ).then( shop => {
			forget( 'home' ); forget( 'link' ); remember( 'shops/' + shop.id, shop ); toast( 'Mağazan hesabında' );
			return 'replace:magaza/' + shop.id;
		}, error => {
			remember( 'link', { ...state, waiting: false } );
			if ( error.code !== 'noyes' ) toast( error.message, 'alert' );
			return 'stay';
		} );
	},
	left() { typing = false; },
};
// The browser's own back button would show the page as it was left: busy, on its way to the site.
addEventListener( 'pageshow', event => { if ( event.persisted && location.pathname.includes( linkPage ) ) location.reload(); } );

/** Asked once, before the first site is added. */
export const proving = { tab: '', back: linkPage,
	view: () => title( 'E-postanı doğrula', `${ boot.email } adresine gelen kodu yaz.` ) + `<form>${ group( [ `<label class="field"><span>Kod</span>${ codeInput( 'placeholder="6 rakam"' ) }</label>` ] ) }<button type="button" class="quiet" data-act="again" data-again>Kodu yeniden gönder</button><p class="hint">${ wrongMail() }</p>${ save( 'Doğrula' ) }</form>`,
	ready: () => resend().then( answer => boot.known ? 'replace:' + linkPage : answer ),
	act: ( _, name ) => name === 'again' ? resend( true ) : null,
	submit: ( _, data ) => prove( data.code ).then( () => { toast( 'E-postan doğrulandı' ); return 'back'; } ),
};

/** On Ayarlar, for someone who has a store already; a first store starts from "Mağazanı aç". */
export const linkRow = () => recall( 'home' )?.link && row( { to: linkPage }, 'link', 'WordPress sitemi ekle' );

/** The site leaves the account; on the site nothing changes. */
export const dropView = s => title( 'Hesabımdan çıkar', `${ s.name } bu hesapta görünmez olur. Siten ve panelin olduğu gibi kalır.` ) + `<div class="cta">${ tap( { act: 'drop', cls: 'primary danger' }, 'Hesabımdan çıkar' ) }</div>`;
export const drop = s => post( `shops/${ s.id }/drop`, {} ).then( () => { forget( 'home' ); forget( 'shops' ); forget( 'notices' ); toast( s.linked ? 'Hesabından çıktı' : 'İsteğin geri alındı' ); return 'replace:'; } );
export const panelOf = s => `https://${ s.address }/panel/`;
