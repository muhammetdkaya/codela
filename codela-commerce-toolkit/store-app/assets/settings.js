/** Ayarlar: the shop's own details, whether it is open, and what the owner is told about. */
import { boot, post, remember, forget } from 'codela-panel/api';
import { esc, icon, tap, val, row, toggle, group, hint, title, ghosts, save, field, area, select, option, toast, label } from 'codela-panel/ui';
import { phoneRow } from 'codela-panel/phone';

const load = () => 'settings';
function kept( data, message = 'Kaydedildi', next = 'back' ) {
	remember( 'settings', data );
	toast( message );
	if ( data.store.name !== boot.store ) {
		boot.store = data.store.name;
		const head = document.querySelector( '.menu-head' );
		head.querySelector( 'b' ).textContent = boot.store;
		head.querySelector( 'i' ).textContent = letter( boot.store );
	}
	return next;
}
const letter = name => ( [ ...String( name ).trim() ][ 0 ] || 'M' ).toLocaleUpperCase( 'tr' );
const state = s => s.open ? 'Mağaza açık' : 'Çok yakında';

export const settings = { root: true, load, ghost: () => title( 'Ayarlar' ) + ghosts( 5 ),
	view: s => title( 'Ayarlar' ) + tap( { to: 'ayarlar/magaza', cls: 'group who' }, `<i>${ esc( letter( s.store.name ) ) }</i><span class="grow"><b>${ esc( s.store.name ) }</b><small>${ esc( s.domain ) } · ${ state( s ) }</small></span>${ s.complete ? '' : val( 'Eksik', 'warn' ) }${ icon( 'next', 16 ) }` ) +
		group( [
			s.closable && row( { to: 'ayarlar/durum' }, 'store', 'Mağaza durumu' ),
			s.contact && row( { to: 'ayarlar/iletisim' }, 'call', 'İletişim bilgileri', s.contact.phone || s.contact.email ? '' : val( 'Ekle' ) ),
			row( { to: 'ayarlar/odeme' }, 'card', 'Ödeme yöntemleri', s.payment.length ? '' : val( 'Yok', 'warn' ) ),
			row( { to: 'ayarlar/kargo' }, 'truck', 'Kargo ücreti', s.shipping.length ? '' : val( 'Yok', 'warn' ) ),
			s.seller && row( { to: 'ayarlar/satici' }, 'receipt', 'Satıcı bilgileri', s.seller.legal_name && s.seller.address ? '' : val( 'Eksik', 'warn' ) ),
		] ) +
		group( [ row( { to: 'ayarlar/baglantilar' }, 'link', 'Bağlantılar' ), row( { to: 'ayarlar/moduller' }, 'grid', 'Modüller' ) ] ) +
		group( [ s.templates && row( { to: 'ayarlar/sablonlar' }, 'message', 'Mesaj şablonları' ), row( { to: 'ayarlar/bildirimler' }, 'bell', 'Bana gelen bildirimler' ), row( { to: 'ayarlar/brain' }, 'spark', 'Brain' ), row( { to: 'ayarlar/profil' }, 'sun', 'Profil ve görünüm' ) ] ) +
		group( [ boot.team && row( { to: 'ayarlar/ekip' }, 'people', 'Ekip ve yetkiler' ), boot.team && row( { to: 'ayarlar/gecmis' }, 'clock', 'Değişiklik geçmişi' ), s.user.admin && row( { to: 'ayarlar/teknik' }, 'code', 'Teknik ayarlar' ) ] ),
};
const child = page => ( { tab: 'ayarlar', back: 'ayarlar', load, ghost: () => ghosts( 4 ), ...page } );

export const store = child( {
	view: ( { store: s, states } ) => title( 'Mağaza bilgileri' ) + `<form data-form="store">${ group( [ field( 'name', 'Mağaza adı', s.name, { required: true, maxlength: 100 } ), field( 'email', 'E-posta', s.email, { type: 'email', required: true, inputmode: 'email', autocapitalize: 'off' } ) ] ) }
		${ group( [ field( 'address', 'Adres', s.address, { required: true, maxlength: 200 } ), field( 'city', 'İlçe', s.city, { maxlength: 60 } ), select( 'state', 'İl', s.state, [ [ '', 'Seç' ], ...states.map( x => [ x.code, x.name ] ) ], { required: true } ), field( 'postcode', 'Posta kodu', s.postcode, { inputmode: 'numeric', maxlength: 10 } ) ] ) }
		${ hint( 'Sipariş e-postaları bu adresten gider.' ) }${ save() }</form>`,
	submit: ( _, data ) => post( 'settings/store', data ).then( answer => kept( answer ) ),
} );

export const status = child( {
	view: s => title( 'Mağaza durumu' ) + `<form data-form="status"><div role="radiogroup" aria-label="Mağaza durumu">${ group( [ option( 'open', '1', 'Açık', s.open ), option( 'open', '', 'Çok yakında', ! s.open ) ], 'plain' ) }</div>
		${ hint( 'Açıkken herkes mağazanı gezer ve sipariş verir. “Çok yakında”da ziyaretçi yalnız bekleme sayfasını görür.' ) }${ save() }</form>`,
	submit: ( _, data ) => post( 'settings/status', { open: data.open === '1' } ).then( answer => kept( answer, answer.open ? 'Mağazan açık' : 'Mağazan “Çok yakında”da' ) ),
} );

/** "+905320000000" as it is read here: "0532 000 00 00". */
const spoken = phone => /^\+90\d{10}$/.test( phone ) ? phone.replace( /^\+90(\d{3})(\d{3})(\d{2})(\d{2})$/, '0$1 $2 $3 $4' ) : phone;
export const contact = child( {
	view: ( { contact: c } ) => title( 'İletişim bilgileri', 'Müşterin sitede bunu görür.' ) + `<form data-form="contact">${ group( [ field( 'phone', 'Telefon', spoken( c.phone ), { type: 'tel', maxlength: 24 } ), field( 'whatsapp', 'WhatsApp', spoken( c.whatsapp ), { type: 'tel', maxlength: 24 } ), field( 'email', 'E-posta', c.email, { type: 'email', inputmode: 'email', autocapitalize: 'off' } ) ] ) }
		${ group( [ field( 'district', 'İlçe', c.district, { maxlength: 80 } ), field( 'region', 'Şehir', c.region, { maxlength: 80 } ), 'address' in c && area( 'address', 'Açık adres', c.address, { maxlength: 500 } ), 'hours' in c && area( 'hours', 'Çalışma saatleri', c.hours, { maxlength: 300 } ) ] ) }${ hint( 'Boş bıraktığın sitede görünmez.' ) }${ save() }</form>`,
	submit: ( _, data ) => post( 'settings/contact', data ).then( answer => { forget( 'storefront' ); return kept( answer ); } ),
} );

const told = [ [ 'order', 'bag', 'Yeni sipariş' ], [ 'cancelled', 'x', 'İptal edilen sipariş' ], [ 'failed', 'card', 'Alınamayan ödeme' ], [ 'low', 'box', 'Stok azalınca' ], [ 'out', 'alert', 'Stok bitince' ] ];
export const notices = child( {
	view: ( { notices: n } ) => title( 'Bana gelen bildirimler' ) + group( [ phoneRow(), row( { to: 'ayarlar/bildirimler/adres' }, 'mail', 'E-postan', val( n.to ) ) ] ) + label( 'E-postana gelenler' ) + group( told.filter( ( [ key ] ) => key in n ).map( ( [ key, name, text ] ) => toggle( 'tell:' + key, name, text, n[ key ] ) ) ),
	act: ( { notices: n }, name, key ) => name === 'tell' ? post( 'settings/notices', { [ key ]: ! n[ key ] } ).then( answer => kept( answer, answer.notices[ key ] ? 'E-posta gelecek' : 'E-posta gelmeyecek', 'stay' ) ) : null,
} );
export const mailbox = child( { back: 'ayarlar/bildirimler',
	view: ( { notices: n } ) => title( 'E-postan', 'Bana gelen bildirimler' ) + `<form data-form="mailbox">${ group( [ field( 'to', 'E-posta', n.to, { required: true, inputmode: 'email', autocapitalize: 'off', maxlength: 254 } ) ] ) }${ hint( 'Birden çok adresi virgülle ayır.' ) }${ save() }</form>`,
	submit: ( _, data ) => post( 'settings/notices', data ).then( answer => kept( answer ) ),
} );

/** The look of the app is kept in this phone, so app.js hands it over. */
export const profile = ( looks, choose ) => child( {
	view: ( { user } ) => title( 'Profil ve görünüm' ) + `<div class="group who"><i>${ esc( letter( user.name ) ) }</i><span class="grow"><b>${ esc( user.name ) }</b><small>${ esc( user.email ) }</small></span></div>` + looks() + group( [ boot.account && row( { href: boot.account }, 'brand', 'Codela hesabım' ), tap( { href: boot.logout, cls: 'row' }, icon( 'logout', 21 ) + '<span class="grow">Oturumdan çık</span>' ) ] ),
	act: ( _, name, value ) => { if ( name === 'theme' ) { choose( value ); return 'stay'; } },
} );

/** What the sales contract prints about the seller. */
export const seller = child( {
	view: ( { seller: x, etbis: e } ) => ! x
		? title( 'Satıcı bilgileri', 'Bu ayar şu anda kapalı.' ) + group( [ row( { to: 'ayarlar' }, 'store', 'Ayarlara dön' ) ] )
		: title( 'Satıcı bilgileri', 'Müşterin satış sözleşmesinde bunu görür.' ) + `<form data-form="seller">${ group( [ field( 'legal_name', 'Ad veya unvan', x.legal_name, { required: true, maxlength: 200 } ), area( 'address', 'Adres', x.address, { required: true, maxlength: 500 } ), field( 'phone', 'Telefon', x.phone, { type: 'tel', maxlength: 40 } ), field( 'email', 'E-posta', x.email, { type: 'email', inputmode: 'email', autocapitalize: 'off' } ) ] ) }
		${ group( [ field( 'tax_office', 'Vergi dairesi', x.tax_office, { maxlength: 100 } ), field( 'tax_number', 'Vergi no', x.tax_number, { inputmode: 'numeric', maxlength: 20 } ), field( 'mersis_number', 'MERSİS no', x.mersis_number, { inputmode: 'numeric', maxlength: 24, placeholder: 'Varsa' } ) ] ) }${ save() }</form>` + group( [ row( { to: 'ayarlar/etbis' }, 'shield', 'ETBİS kaydı', val( e?.url ? 'Eklendi' : 'Ekle' ) ) ] ),
	submit: ( _, data ) => post( 'settings/seller', data ).then( answer => kept( answer ) ),
} );

/** The state's register of shopping sites: done there, shown here. */
const step = ( n, name, text ) => `<div class="row step"><i>${ n }</i><span class="grow">${ esc( name ) }<small>${ esc( text ) }</small></span></div>`;
export const etbis = child( { back: 'ayarlar/satici',
	view( { etbis: e, domain } ) {
		if ( ! e ) return title( 'ETBİS kaydı' );
		const out = { target: '_blank', rel: 'noopener' };
		if ( e.url ) return title( 'ETBİS kaydı', 'Mağazanın en altında görünür.' ) + group( [ row( { href: e.url, extra: out }, 'check', 'Kaydını gör' ) ] ) + '<button type="button" class="quiet danger" data-act="unlink">Linki kaldır</button>';
		return title( 'ETBİS kaydı', 'Ticaret Bakanlığı’nın internetten satış yapan siteler için kaydı.' ) + group( [ step( 1, 'ETBİS’e gir', 'e-Devlet şifrenle girersin' ), step( 2, 'Siteni ekle', domain ), step( 3, 'Verdiği linki buraya yapıştır', 'Müşterin sitenin kayıtlı olduğunu görür' ) ] )
			+ group( [ row( { href: e.site, extra: out }, 'monitor', 'ETBİS’i aç' ) ] ) + `<form data-form="etbis">${ group( [ field( 'link', 'Link', '', { required: true, autocapitalize: 'off', spellcheck: 'false', placeholder: 'eticaret.gov.tr/…' } ) ] ) }${ hint( 'Sana gerekli mi, emin değilsen muhasebecine sor.' ) }${ save() }</form>`
			+ ( e.skip ? '' : '<button type="button" class="quiet" data-act="skip">Bana gerekmiyor</button>' );
	},
	submit: ( _, data ) => post( 'settings/etbis', { link: data.link } ).then( answer => { forget( 'home' ); return kept( answer, 'ETBİS linkin eklendi' ); } ),
	act: ( _, name ) => name === 'skip' ? post( 'settings/etbis', { skip: true } ).then( answer => { forget( 'home' ); return kept( answer, 'Bir daha hatırlatmayız' ); } ) : name === 'unlink' ? post( 'settings/etbis', { link: '' } ).then( answer => kept( answer, 'Link kaldırıldı', 'stay' ) ) : null,
} );

export const technical = child( {
	view: ( { links } ) => title( 'Teknik ayarlar' ) + group( [ links.codela && row( { href: links.codela }, 'brand', 'Codela' ), links.woo && row( { href: links.woo }, 'bag', 'WooCommerce' ), links.wp && row( { href: links.wp }, 'code', 'WordPress yönetimi' ) ] ) + hint( 'Yalnız site yöneticisi görür.' ),
} );
