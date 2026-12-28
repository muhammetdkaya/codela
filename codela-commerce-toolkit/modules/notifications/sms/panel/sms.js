/** SMS through the shop's own Netgsm account (class-netgsm.php): the connection, what a customer is told, and one to try. */
import { post, remember, recall, forget } from 'codela-panel/api';
import { esc, tap, val, row, info, toggle, group, hint, label, title, blank, ghosts, save, field, area, option, toast } from 'codela-panel/ui';

const here = 'ayarlar/baglantilar/netgsm', out = { target: '_blank', rel: 'noopener' }, web = 'https://portal.netgsm.com.tr/';
export const news = { waiting: [ 'Ödeme bekleniyor', 'clock' ], taken: [ 'Sipariş alındı', 'bag' ], shipped: [ 'Kargoya verildi', 'truck' ], ready: [ 'Mağazada hazır', 'store' ], done: [ 'Teslim edildi', 'check' ], cancelled: [ 'İptal edildi', 'x' ], refunded: [ 'İade edildi', 'undo' ] };
const base = { tab: 'ayarlar', load: 'links/sms', ghost: () => ghosts( 5 ) };
const alarm = text => `<p class="error" role="alert">${ esc( text ) }</p>`;
const kept = ( answer, message ) => {
	remember( 'links/sms', answer );
	const links = recall( 'links' );
	forget( 'modules' );
	links && remember( 'links', { ...links, sms: { can: answer.can, on: answer.on, broken: answer.broken } } );
	message && toast( message );
	return 'stay';
};
const form = s => `<form>${ group( [
	field( 'user', 'Abone numarası', s.user || '', { required: true, maxlength: 20, inputmode: 'tel', placeholder: '850…' } ),
	field( 'key', 'API şifresi', '', { required: true, maxlength: 200, type: 'password', autocapitalize: 'off', spellcheck: 'false' } ),
] ) }${ hint( 'Şifreyi Netgsm’de açarsın: Abonelik İşlemleri › Alt Kullanıcı Hesapları. Kullanıcı türü “API” olsun, SMS izni açık olsun.' ) }${ group( [ row( { href: web, extra: out }, 'monitor', 'Netgsm’i aç' ) ] ) }`
	+ ( s.can ? save( s.on ? 'Yeniden bağla' : 'Bağla', 'link' ) : '<div class="cta fixed"><button type="button" class="primary" disabled>Satışa açılınca bağlanır</button></div>' ) + '</form>';
const cutOff = '<button type="button" class="quiet danger" data-act="remove">Bağlantıyı kes</button>';

export const netgsm = { ...base, back: 'ayarlar/baglantilar',
	view( s ) {
		if ( ! s.on ) return title( 'Netgsm', 'Sipariş haberleri müşteriye SMS ile de gider.' ) + form( s );
		if ( s.broken ) return title( 'Netgsm' ) + alarm( 'Netgsm şifreni artık kabul etmiyor. Yenisini yazıp yeniden bağla.' ) + form( s ) + cutOff;
		return title( 'Netgsm', 'Bağlı' ) + ( s.why ? alarm( 'Son mesaj gitmedi: ' + s.why ) : '' )
			+ group( [
				s.left && info( 'sms', 'Kalan', s.left ),
				s.headers.length > 1 ? row( { to: here + '/ad' }, 'tag', 'Gönderici adı', val( s.header ) ) : info( 'tag', 'Gönderici adı', s.header ),
			] )
			+ label( 'Müşteriye giden SMS' ) + group( Object.entries( news ).filter( ( [ id ] ) => s.news[ id ] ).map( ( [ id, [ name, glyph ] ] ) => row( { to: here + '/' + id }, glyph, name, val( s.news[ id ].on ? 'Açık' : 'Kapalı', s.news[ id ].on ? '' : 'off' ) ) ) )
			+ group( [ toggle( 'night', 'moon', 'Gece gitmesin', s.night ), row( { to: here + '/deneme' }, 'send', 'Deneme mesajı gönder' ), row( { href: web, extra: out }, 'monitor', 'Netgsm’i aç' ) ] )
			+ ( s.night ? hint( 'Akşam 22.00’den sonraki haber sabah 09.00’da gider.' ) : '' ) + cutOff;
	},
	submit: async ( _, data ) => kept( await post( 'links/sms', data ), 'Netgsm bağlandı' ),
	async act( s, name, _, screen ) {
		if ( name === 'night' ) return kept( await post( 'links/sms/night', { on: ! s.night } ), s.night ? 'Gece de gider' : 'Gece bekletilir' );
		if ( name !== 'remove' ) return null;
		const button = screen.querySelector( '[data-act=remove]' );
		if ( ! button.dataset.sure ) { button.dataset.sure = 1; button.textContent = 'Kesmek için bir daha dokun'; return 'none'; }
		return kept( await post( 'links/sms/remove', {} ), 'Bağlantı kesildi' );
	},
};

export const header = { ...base, back: here,
	view: s => title( 'Gönderici adı', 'Müşteri mesajı bu adla görür.' ) + ( s.on ? `<form>${ group( s.headers.map( name => option( 'header', name, name, name === s.header ) ), 'plain' ) }${ save() }</form>` : blank( 'link', 'Önce Netgsm’i bağla.' ) ),
	async submit( _, data ) { kept( await post( 'links/sms/header', data ), 'Kaydedildi' ); return 'back'; },
};

/** How many SMS a text becomes: 155 signs in one, 150 with Turkish letters, which count double (netgsm.com.tr/dokuman). */
export function parts( text, words ) {
	const whole = Object.entries( words ).reduce( ( all, [ word, value ] ) => all.replaceAll( word, value ), text );
	const turkish = ( whole.match( /[çğışĞİŞ]/g ) || [] ).length, size = whole.length + turkish;
	const one = turkish ? 150 : 155;
	return { size, count: size <= one ? 1 : Math.ceil( size / ( one - 5 ) ) };
}
const size = ( text, words ) => { const { count } = parts( text, words ); return `Bu yazı yaklaşık ${ count } SMS tutar. Köşeli parantezdekileri biz doldururuz.`; };

export const text = { ...base, back: here,
	view( s, { slug: id } ) {
		const [ name ] = news[ id ] || [], one = s.on && s.news[ id ];
		if ( ! one ) return title( 'SMS' ) + blank( 'link', 'Önce Netgsm’i bağla.' );
		return title( name, 'Müşteriye giden SMS' ) + `<form>${ group( [ toggle( 'flip:on', 'sms', 'SMS gönder', one.on ), area( 'text', 'Yazısı', one.text, { maxlength: 600, rows: 5, required: true } ) ] ) }<input type="hidden" name="on" value="${ one.on ? 1 : '' }"><p class="hint" data-size>${ esc( size( one.text, s.words ) ) }</p>`
			+ label( 'Yazıya ekle' ) + `<div class="words">${ Object.keys( s.words ).map( word => tap( { act: 'word:' + word, cls: 'chip' }, esc( word.slice( 1, -1 ) ) ) ).join( '' ) }</div>${ save() }</form>`;
	},
	ready( screen, s ) {
		const box = screen.querySelector( '[name=text]' );
		box?.addEventListener( 'input', () => { screen.querySelector( '[data-size]' ).textContent = size( box.value, s.words ); } );
	},
	async submit( _, { on, text }, __, { slug: id } ) { kept( await post( 'links/sms/news', { news: id, on: !! on, text } ), 'Kaydedildi' ); return 'back'; },
	act( _, name, word, screen ) {
		if ( name !== 'word' ) return null;
		const box = screen.querySelector( '[name=text]' );
		box.setRangeText( word, box.selectionStart, box.selectionEnd, 'end' );
		box.dispatchEvent( new Event( 'input', { bubbles: true } ) );
		return 'none';
	},
};

export const attempt = { ...base, back: here,
	view: s => title( 'Deneme mesajı', 'Telefonuna bir SMS gider.' ) + ( s.on ? `<form>${ group( [ field( 'phone', 'Telefonun', '', { required: true, maxlength: 30, inputmode: 'tel', type: 'tel', placeholder: '05…' } ) ] ) }${ hint( 'Netgsm bakiyenden 1 SMS düşer.' ) }${ save( 'Gönder', 'send' ) }</form>` : blank( 'link', 'Önce Netgsm’i bağla.' ) ),
	async submit( _, data ) { kept( await post( 'links/sms/try', data ), 'Gönderildi, birazdan gelir' ); return 'back'; },
};

export const routes = [ [ here, netgsm ], [ here + '/ad', header ], [ here + '/deneme', attempt ], [ here + '/:slug', text ] ];
/** The row on the page Bağlantılar. */
export const joins = { mesaj: ( { sms } ) => [ row( { to: here }, 'sms', 'Netgsm', sms.on ? val( sms.broken ? 'Kontrol et' : 'Bağlı', sms.broken ? 'warn' : '' ) : '' ) ] };
