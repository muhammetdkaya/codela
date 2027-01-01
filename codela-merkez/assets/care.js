/** What the owner decides and hears about: news, the e-mail before a renewal, letting Codela in, closing the store, taking the data. */
import { boot, get, post, remember, recall, forget } from 'codela-panel/api';
import { esc, icon, when, tap, row, group, stack, toggle, hint, label, title, blank, ghosts, toast } from 'codela-panel/ui';
import { badge } from 'codela-panel/machine';
import { linkRow, dropView, drop } from 'codela-merkez/link';
import { wished } from 'codela-merkez/shops';

const at = ( s, page = '' ) => `magaza/${ s.id }${ page ? '/' + page : '' }`;
export function keep( s, message ) { forget( 'home' ); forget( 'shops' ); forget( 'notices' ); remember( 'shops/' + s.id, s ); if ( message ) toast( message ); return s; }
const day = date => new Intl.DateTimeFormat( 'tr-TR', { timeZone: 'UTC', day: 'numeric', month: 'long' } ).format( new Date( date + 'T12:00:00Z' ) );
const until = stamp => new Intl.DateTimeFormat( 'tr-TR', { timeZone: boot.timezone, day: 'numeric', month: 'long' } ).format( new Date( stamp * 1000 ) );

/* ---------------------------------------------------------- News */

let fresh = 0;
export const count = n => { fresh = n; badge( n, 'fresh' ); };
export const bell = () => tap( { to: 'bildirimler', cls: 'sf-ui-icon-button bell', extra: { 'aria-label': 'Bildirimler' + ( fresh ? `, ${ fresh } yeni` : '' ) } }, icon( 'bell', 22 ) + `<b data-fresh${ fresh ? '' : ' hidden' }>${ fresh || '' }</b>` );

const what = { hosting: 'Hosting', domain: 'Alan adı' };
const kinds = {
	renew: r => [ 'calendar', `${ what[ r.what ] } ${ r.days < 0 ? 'süresi doldu' : r.days === 0 ? 'bugün yenilenecek' : r.days + ' gün sonra yenilenecek' }`, day( r.date ) + ( r.firm ? ` · ${ r.firm } hesabından` : '' ), at( { id: r.shop }, r.what === 'hosting' ? 'hosting' : 'alanadi' ), r.days < 8 ],
	down: r => [ 'alert', 'Mağaza açılmıyor', 'Bakmamızı istersen bize yaz', at( { id: r.shop }, 'durum' ), true ],
	lock: r => [ 'lock', 'Güvenlik sertifikası bitiyor', until( r.until ) + ' tarihinde', at( { id: r.shop }, 'durum' ), true ],
	trial: r => r.left ? [ 'clock', r.left > 1 ? `Denemenin bitmesine ${ r.left } gün var` : 'Bugün denemenin son günü', 'Bitince ürünlerin durur', at( { id: r.shop } ), r.left < 2 ] : [ 'clock', 'Deneme süresi doldu', r.kept ? `Ürünlerin ${ r.kept } gün daha durur` : 'Ürünlerin silinecek', at( { id: r.shop } ), true ],
	came: r => [ 'store', 'Codela mağazana girdi', 'Verdiğin izinle', at( { id: r.shop }, 'izin' ) ],
	talk: r => [ 'message', boot.team ? `${ r.name || 'Müşteri' } yazdı` : 'Codela sana yazdı', r.photo ? 'Fotoğraf' : r.text, 'destek/' + r.talk ],
};
const span = stamp => { const text = when( stamp ); return /^\d\d:\d\d$/.test( text ) ? 'Bugün' : text.startsWith( 'Dün' ) ? 'Dün' : 'Daha önce'; };
let since = null;
export const notices = { tab: '', back: '', load: 'notices', ghost: () => title( 'Bildirimler' ) + ghosts( 4 ),
	view( { rows, seen } ) {
		since ??= seen;
		// One store needs no name; with several, the name says which one this is about.
		const many = boot.team || new Set( rows.map( r => r.shop ).filter( Boolean ) ).size > 1;
		let last = '';
		return title( 'Bildirimler' ) + ( rows.map( r => {
			const [ name, head, sub, to, hot ] = kinds[ r.kind ]( r ), part = span( r.at ), top = part === last ? '' : label( last = part );
			return top + tap( { to, cls: 'job notice' + ( r.at > since ? ' fresh' : '' ) + ( hot ? ' hot' : '' ) }, `<i>${ icon( name, 21 ) }</i><span class="grow">${ esc( head ) }<small>${ esc( many && r.kind !== 'talk' ? `${ r.name } · ${ sub }` : sub ) }</small></span><time>${ esc( when( r.at ).replace( 'Dün ', '' ) ) }${ r.at > since ? '<i class="new"></i><span class="sr">Yeni</span>' : '' }</time>` );
		} ).join( '' ) || blank( 'bell', boot.team ? 'Yaklaşan yenileme, açılmayan mağaza ve yeni mesaj burada görünür.' : 'Yenileme zamanı ve cevaplarımız burada görünür.' ) );
	},
	ready( screen, data ) {
		const newest = data.rows[ 0 ]?.at || 0;
		if ( newest <= data.seen ) return;
		return post( 'notices', { at: newest } ).then( ( { fresh: n } ) => { remember( 'notices', { ...data, seen: newest } ); const home = recall( 'home' ); if ( home ) home.fresh = n; count( n ); } );
	},
	left() { since = null; },
};

/* ---------------------------------------------------------- The owner's word */

const base = { tab: '', load: p => 'shops/' + p.id, back: p => 'magaza/' + p.id, ghost: () => ghosts( 3 ) };
const steps = list => group( list.map( ( [ name, text ], i ) => `<div class="row step"><i>${ i + 1 }</i><span class="grow">${ esc( name ) }<small>${ esc( text ) }</small></span></div>` ) );
const firm = ( s, part ) => s[ part ].firm || 'firmanın';

export const access = { ...base,
	view: s => title( 'Codela girebilsin', 'Sorunu yerinde görmemiz gerekirse açarsın.' ) + group( [ toggle( 'let', 'lock', 'Giriş izni', s.access > 0 ) ] )
		+ hint( s.access ? `${ until( s.access ) } günü kendiliğinden kapanır.` : 'Açarsan 7 gün sonra kendiliğinden kapanır.' ) + ( s.came ? hint( 'Son girişimiz: ' + when( s.came, true ) ) : '' ),
	act: ( s, name ) => name === 'let' ? post( `shops/${ s.id }/access`, { on: ! s.access } ).then( x => { keep( x, x.access ? 'İzin verdin' : 'İzin kapandı' ); return 'stay'; } ) : null,
};
/** Destek and Ayarlar name the member's stores; opened by their address, they wait for the list once. */
export const known = () => recall( 'home' ) || boot.team ? null : get( 'home' ).then( () => 'stay' );

/** On Destek: straight to the switch when there is one store, a line for each when there are more. */
export const accessRows = () => { const list = boot.team ? [] : recall( 'home' )?.shops || []; return group( list.map( s => row( { to: at( s, 'izin' ) }, 'lock', list.length > 1 ? `Codela girebilsin · ${ s.name }` : 'Codela girebilsin' ) ) ); };

export const moving = { ...base, back: p => `magaza/${ p.id }/hosting`,
	view: () => title( 'Başka hostinge geç', 'Mağazan senin, istediğin yere götürürsün.' ) + steps( [ [ 'Yeni hostingini al', 'Hesap yine senin adına olur' ], [ 'Mağazanı taşıt', 'Ürünlerin, siparişlerin ve sayfaların birlikte gider' ], [ 'Codela’yı yeniden bağla', 'Panelin kaldığı yerden sürer' ] ] )
		+ `<div class="cta">${ tap( { to: 'destek/yeni', cls: 'outline' }, icon( 'message', 19 ) + 'Bize yaz' ) }</div>`,
};
export const leaving = { ...base, back: p => `magaza/${ p.id }/alanadi`,
	view: s => title( 'Başka firmaya geç', 'Alan adın senin, istediğin firmaya götürürsün.' ) + steps( [ [ 'Transfer kodunu al', s.domain.firm ? `${ s.domain.firm } hesabında, alan adının ayarlarında` : 'Şimdiki firmanın hesabında' ], [ 'Kodu yeni firmana ver', 'Geçiş birkaç gün sürebilir' ], [ 'Mağazan açık kalsın', 'Geçiş bitmeden eski hesabını kapatma' ] ] )
		+ ( s.domain.account ? `<div class="cta">${ tap( { href: s.domain.account, cls: 'outline', extra: { target: '_blank', rel: 'noopener' } }, esc( firm( s, 'domain' ) ) + ' hesabını aç' + icon( 'out', 17 ) ) }</div>` : '' ),
};

export const closing = { ...base, back: 'ayarlar', tab: 'ayarlar',
	view( s ) {
		if ( s.linked ) return dropView( s );
		if ( wished( s ) ) return title( 'Teklif isteğini geri al', `${ s.name } için hazırlık durur. Sonra yeniden isteyebilirsin.` ) + `<div class="cta">${ tap( { act: 'drop', cls: 'primary danger' }, 'İsteğimi geri al' ) }</div>`;
		if ( s.trial ) return title( 'Mağazamı kapat', s.trial.left ? `${ s.name } kapanır. Deneme günlerin bitene kadar yeniden açabilirsin.` : 'Deneme süren zaten doldu.' )
			+ group( [ stack( 'box', 'Ürünlerin', [ '30 gün durur, sonra silinir' ] ), stack( 'image', 'Fotoğrafların', [ 'Onlar da silinir, sende yoksa önce kaydet' ] ) ] )
			+ ( s.trial.left ? `<div class="cta">${ tap( { act: 'rest', cls: 'primary danger' }, 'Mağazamı kapat' ) }</div>` : '' );
		return title( 'Mağazamı kapat', 'İsteğini alırız, kapatmadan önce sana yazarız.' ) + group( [ stack( 'link', 'Alan adın', [ 'Senin kalır' ] ), stack( 'cloud', 'Hosting', [ `Ücretini ${ s.hosting.firm ? s.hosting.firm + ' hesabından' : 'firmanın hesabından' } sen durdurursun` ] ) ] )
			+ `<div class="cta">${ tap( { act: 'rest', cls: 'primary danger' }, 'Kapatma isteği gönder' ) }</div>`;
	},
	act( s, name ) {
		if ( name === 'drop' ) return drop( s );
		if ( name !== 'rest' ) return null;
		if ( s.trial ) return post( `shops/${ s.id }/rest`, { on: true } ).then( x => { keep( x, 'Mağazan kapandı' ); return 'replace:'; } );
		return post( 'talks', { topic: 'other', shop: s.id, text: `${ s.name } mağazamı kapatmak istiyorum.` } ).then( t => { forget( 'talks?' ); forget( 'home' ); forget( 'shops' ); remember( 'talks/' + t.id, t ); toast( 'İsteğin bize ulaştı' ); return 'replace:destek/' + t.id; } );
	},
};
export const reopen = s => post( `shops/${ s.id }/rest`, { on: false } ).then( x => { const home = recall( 'home' ); keep( x, 'Mağazan yeniden açıldı' ); if ( home?.shop ) remember( 'home', { ...home, shop: x } ); return 'stay'; } );

/* ---------------------------------------------------------- Ayarlar */

export const ownSettings = () => {
	const list = recall( 'home' )?.shops || [];
	return [
		group( [ toggle( 'letters', 'mail', 'E-posta hatırlatmaları', boot.letters ) ] ) + hint( 'Hosting ve alan adı yenilemesinden 30 ve 7 gün önce yazarız.' ),
		group( [ tap( { href: boot.base + 'verilerim/', cls: 'row', extra: { download: '' } }, icon( 'doc', 21 ) + '<span class="grow">Bilgilerimi indir</span>' ), ...list.filter( s => ! s.trial?.closed && s.stage !== 'resting' && ! wished( s ) ).map( s => row( { to: at( s, 'kapat' ) }, 'store', ( s.linked ? 'Hesabımdan çıkar' : 'Mağazamı kapat' ) + ( list.length > 1 ? ' · ' + s.name : '' ) ) ), linkRow() ] ),
	];
};
export const letters = () => post( 'me', { letters: ! boot.letters } ).then( d => { boot.letters = d.letters; toast( d.letters ? 'Hatırlatmalar açık' : 'Hatırlatmalar kapalı' ); return 'stay'; } );
