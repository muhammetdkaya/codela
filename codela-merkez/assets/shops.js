/** The store: its first page, whether it is open, hosting and domain; and for the team the list and the forms behind it. */
import { boot, post, remember, recall, forget } from 'codela-panel/api';
import { esc, icon, money, typed, when, tap, val, row, info, group, field, unit, select, label, hint, title, blank, ghosts, save, toast } from 'codela-panel/ui';
import { talkRow } from 'codela-merkez/support';
import { trialCard, enter } from 'codela-merkez/trials';
import { bell, reopen } from 'codela-merkez/care';
import { panelOf } from 'codela-merkez/link';
import { view as openView, ready as openReady, submit as openStore } from 'codela-merkez/open';

const path = id => 'shops/' + id, at = ( s, page = '' ) => `magaza/${ s.id }${ page ? '/' + page : '' }`;
const longDay = date => new Intl.DateTimeFormat( 'tr-TR', { timeZone: 'UTC', day: 'numeric', month: 'long', year: 'numeric' } ).format( new Date( date + 'T12:00:00Z' ) );
const until = stamp => new Intl.DateTimeFormat( 'tr-TR', { timeZone: boot.timezone, day: 'numeric', month: 'long' } ).format( new Date( stamp * 1000 ) );
function kept( s, message ) { forget( 'home' ); forget( 'shops' ); remember( path( s.id ), s ); if ( message ) toast( message ); return 'back'; }

const what = { hosting: 'Hosting', domain: 'Alan adı' };
const due = r => r.days < 0 ? `${ what[ r.what ] } süresi doldu` : r.days === 0 ? `${ what[ r.what ] } bugün yenilenecek` : `${ what[ r.what ] } ${ r.days } gün sonra yenilenecek`;

/* ---------------------------------------------------------- How it is */

const say = ( mine, team ) => boot.team ? team : mine;

/** Asked for and not begun: what the server calls wished (class-shops.php). */
export const wished = s => ( s.service || s.asked ) && s.stage === 'building' && ! s.trial && ! s.address && ! s.hosting?.firm && ! s.domain?.firm;

/** One card says whether the store is open; it leads to what was measured. */
function health( s ) {
	const c = s.check;
	const site = say( s.service ? 'Siten' : 'Mağazan', s.service ? 'Site' : 'Mağaza' );
	const card = wished( s ) ? [ '', 'clock', s.service ? say( 'Teklifin hazırlanıyor', 'Teklif bekliyor' ) : say( 'İsteğin bize ulaştı', 'Mağaza istiyor' ), say( 'Cevabımızı Destek’te görürsün', 'Cevabı Destek’ten yaz' ) ] : s.stage === 'building' ? [ '', 'clock', site + ' hazırlanıyor', say( 'Bitince burada görürsün', 'Bitince durumunu Açık yap' ) ]
		: s.stage === 'resting' ? [ '', 'store', site + ' kapalı', s.service ? 'İçindekiler duruyor' : 'Ürünler ve siparişler duruyor' ]
		: ! s.address ? null : ! c ? [ '', 'refresh', s.service ? 'Siteye bakılıyor' : say( 'Mağazana bakılıyor', 'Mağazaya bakılıyor' ), 'Birkaç saniye sürer' ]
		: c.ok ? [ 'good', 'check', site + ' açık', 'Son kontrol ' + when( c.at ) ] : [ 'bad', 'alert', site + ' açılmıyor', 'Son kontrol ' + when( c.at ) ];
	if ( ! card ) return '';
	const [ tone, name, head, sub ] = card, inside = `<i class="ring ${ tone }">${ icon( name, 22 ) }</i><span class="grow"><b>${ head }</b><small>${ sub }</small></span>`;
	return tone ? tap( { to: at( s, 'durum' ), cls: 'group health' }, inside + icon( 'next', 16 ) ) : `<div class="group health">${ inside }</div>`;
}

function overview( s ) {
	const place = s.trial ? s.trial.address : s.address;
	return ( place ? `<p class="over">${ esc( place ) }</p>` : '' ) + title( s.name )
		+ ( s.trial ? trialCard( s ) : health( s ) )
		+ ( s.renew ? tap( { to: at( s, s.renew.what === 'hosting' ? 'hosting' : 'alanadi' ), cls: 'job' }, `<i>${ icon( 'calendar', 22 ) }</i><span class="grow">${ due( s.renew ) }<small>${ s[ s.renew.what ].firm ? `Ödeme ${ esc( s[ s.renew.what ].firm ) } hesabında` : 'Ödeme firmanın kendi sayfasında' }</small></span><span>Bak</span>` ) : '' )
		+ ( s.linked && s.owner?.email === boot.email ? `<div class="cta">${ tap( { href: panelOf( s ), cls: 'primary' }, s.service ? 'Panele gir' : 'Mağaza paneline gir' ) }</div>` : '' )
		+ ( s.trial || s.linked || ! boot.team && wished( s ) ? '' : group( [ row( { to: at( s, 'hosting' ) }, 'cloud', 'Hosting', val( s.hosting.plan || s.hosting.firm ) ), row( { to: at( s, 'alanadi' ) }, 'link', 'Alan adı', val( s.address && s.domain.firm ? s.domain.firm : '' ) ) ] ) )
		+ ( ! boot.team && wished( s ) ? tap( { to: at( s, 'kapat' ), cls: 'quiet' }, 'İsteğimi geri al' ) : '' )
		+ ( s.talks.length ? `<div class="group">${ s.talks.map( talkRow ).join( '' ) }</div>` : '' )
		+ ( boot.team && ! s.trial?.mine ? group( [ s.owner && `<div class="row stack">${ icon( 'people', 21 ) }<span class="grow"><small>Müşteri</small>${ esc( s.owner.name ) }<br>${ esc( s.owner.email ) }</span></div>`, s.access > 0 && info( 'lock', 'Giriş izni', until( s.access ) + ' gününe kadar' ), row( { to: 'destek/yeni/' + s.id }, 'message', 'Müşteriye yaz' ) ] ) : '' );
}
/** The first look happens on its own; later ones when the last is ten minutes old. */
function look( _, s ) {
	const shop = s?.shop || ( s?.id ? s : null );
	if ( ! shop || shop.stage !== 'open' || ! shop.address || shop.check && Date.now() / 1000 - shop.check.at < 600 || look.busy ) return;
	look.busy = true;
	return check( shop ).then( () => 'stay' ).finally( () => { look.busy = false; } );
}
const check = s => post( path( s.id ) + '/check', {} ).then( fresh => { const home = recall( 'home' ); if ( home?.shop ) home.shop = fresh; if ( home ) home.shops = home.shops.map( x => x.id === fresh.id ? { ...x, check: fresh.check } : x ); remember( path( s.id ), fresh ); return fresh; } );

/* ---------------------------------------------------------- First page */

const state = s => s.trial ? [ s.trial.left ? `Deneme, ${ s.trial.left } gün` : 'Deneme bitti', s.trial.left ? '' : 'amber' ] : s.stage === 'building' ? [ s.service && ! s.address ? 'Teklif' : wished( s ) ? 'İstek' : 'Hazırlanıyor', 'amber' ] : s.stage === 'resting' ? [ 'Kapalı', '' ] : s.renew ? [ s.renew.days < 0 ? 'Süresi doldu' : s.renew.days + ' gün', s.renew.days < 8 ? 'red' : 'amber' ] : s.check && ! s.check.ok ? [ 'Açılmıyor', 'red' ] : [ 'Açık', '' ];
// What needs the team stands on top; the rest keeps its order.
const rank = s => [ 'red', 'amber', '' ].indexOf( state( s )[ 1 ] ) + ( s.stage === 'resting' ? 1 : 0 );
const letters = name => ( name.trim().split( /\s+/ ).map( w => [ ...w ][ 0 ] ).slice( 0, 2 ).join( '' ) || '?' ).toLocaleUpperCase( 'tr' );
const line = s => { const [ text, tone ] = state( s ); return tap( { to: at( s ), cls: 'item' }, `<span class="face" aria-hidden="true">${ esc( letters( s.name ) ) }</span><span class="grow"><b>${ esc( s.name ) }</b><small>${ esc( s.trial?.address || s.address || ( s.service ? 'Hizmet veren site' : 'Adresi yok' ) ) }</small></span><span class="end"><small class="${ tone }">${ text }</small></span>` ); };

const into = ( s, name ) => name === 'enter' ? enter( s.shop || s ) : name === 'reopen' ? reopen( s.shop || s ) : null;
export const home = { root: true, load: 'home', act: into, submit: openStore, ghost: () => '<div class="ghost-big" aria-hidden="true"></div>' + ghosts( 3 ), ready: ( screen, d ) => look( screen, d ) || openReady(),
	view( d ) {
		if ( d.shop ) return overview( d.shop );
		const list = [ ...d.shops ].sort( ( a, b ) => rank( a ) - rank( b ) ).map( line ).join( '' );
		if ( ! list && ( d.open || d.wish ) && ! boot.team ) return openView();
		if ( boot.team ) return title( 'Mağazalar' ) + tap( { to: 'magaza/yeni', cls: 'add-line' }, icon( 'plus', 20 ) + '<span>Yeni mağaza</span>' ) + ( d.open ? tap( { to: 'magaza/ac', cls: 'add-line' }, icon( 'store', 20 ) + '<span>Deneme mağazası aç</span>' ) : '' ) + ( list || blank( 'store', 'Henüz mağaza yok.' ) );
		return list ? title( 'Mağazaların' ) + list : title( `Hoş geldin, ${ boot.name.split( ' ' )[ 0 ] }` ) + blank( 'store', 'Hesabında henüz mağaza yok.' ) + `<div class="cta">${ tap( { to: 'destek/yeni', cls: 'outline' }, icon( 'message', 19 ) + 'Bize yaz' ) }</div>`;
	},
};
/** From the first page the owner goes straight into the store's own panel. */
export const corner = d => [ d?.shop?.address && d.shop.stage === 'open' && tap( { href: panelOf( d.shop ), cls: 'sf-ui-icon-button', extra: { 'aria-label': 'Mağaza paneline git' } }, icon( 'store', 22 ) ), bell() ];

const base = { tab: '', load: p => path( p.id ), ghost: () => ghosts( 4 ) };
export const shop = { ...base, back: '', view: overview, ready: look, act: into,
	menu: boot.team ? ( _, s ) => [ { to: at( s, 'bilgi' ), name: 'Bilgileri düzenle', icon: 'edit' }, s.address && { href: 'https://' + s.address + '/', name: 'Mağazayı gör', icon: 'eye' }, s.trial && { to: at( s, 'sil' ), name: 'Mağazayı sil', icon: 'trash' } ].filter( Boolean ) : undefined };
const inner = more => ( { ...base, back: p => 'magaza/' + p.id, ...more } );

export const status = inner( {
	view( s ) {
		const c = s.check;
		return title( c?.ok ? 'Mağaza açık' : c ? 'Mağaza açılmıyor' : 'Mağaza durumu', s.address ) + ( c ? group( [ s.uptime && info( 'monitor', 'Çalışma süresi', '%' + s.uptime.share.toLocaleString( 'tr-TR' ), s.uptime.share < 99 ? 'warn' : '' ), c.ok && info( 'zap', 'Açılış süresi', ( c.ms / 1000 ).toLocaleString( 'tr-TR', { maximumFractionDigits: 1 } ) + ' sn' ), c.until && info( 'lock', 'Sertifika', longDay( new Date( c.until * 1000 ).toISOString().slice( 0, 10 ) ), c.until * 1000 - Date.now() < 6048e5 ? 'warn' : '' ), info( 'clock', 'Son kontrol', when( c.at, true ) ) ] ) + ( s.uptime ? hint( `Çalışma süresi son ${ s.uptime.days } günün saatlik ölçümüdür.` ) : '' ) : '' )
			+ ( c && ! c.ok ? hint( 'Codela ekibi bakabilir; istersen Destek’ten yaz.' ) : '' ) + `<div class="cta">${ tap( { act: 'check', cls: 'outline' }, icon( 'refresh', 19 ) + 'Yeniden kontrol et' ) }</div>`;
	},
	act: ( s, name ) => name === 'check' ? check( s ).then( fresh => { toast( fresh.check?.ok ? 'Mağaza açık' : 'Mağaza açılmıyor', fresh.check?.ok ? 'check' : 'alert' ); return 'stay'; } ) : null,
} );

/** The company, and what is paid there. What is not known yet is not shown. */
function service( s, part, rows, go ) {
	const x = s[ part ];
	const list = [ ...rows, x.renew && info( 'calendar', 'Yenileme', longDay( x.renew ), s.renew?.what === part ? 'warn' : '' ), x.cost && info( 'receipt', 'Yıllık ücret', 'Yaklaşık ' + money( x.cost ) ) ].filter( Boolean );
	const face = `<span class="firm" aria-hidden="true">${ esc( x.firm.charAt( 0 ).toLocaleUpperCase( 'tr' ) ) }</span><span class="grow"><b>${ esc( x.firm ) }</b><small>${ boot.team ? 'Hesap müşterinin adına, ödeme orada' : 'Hesap senin adına, ödeme orada' }</small></span>`;
	const firm = ! x.firm ? '' : x.account ? tap( { href: x.account, cls: 'group firm-row', extra: { target: '_blank', rel: 'noopener' } }, face + icon( 'out', 17 ) ) : `<div class="group firm-row">${ face }</div>`;
	return title( what[ part ] ) + group( list ) + firm + ( list.length || x.firm ? '' : blank( part === 'hosting' ? 'cloud' : 'link', boot.team ? 'Bilgisi henüz yazılmadı.' : 'Hazırlanınca burada görünür.' ) ) + ( boot.team || ! x.firm ? '' : go );
}
const edit = page => boot.team ? ( _, s ) => [ { to: at( s, page ), name: 'Düzenle', icon: 'edit' } ] : undefined;
export const hosting = inner( { view: s => service( s, 'hosting', [ s.hosting.plan && info( 'grid', 'Paket', s.hosting.plan ), s.hosting.backup && info( 'cloud', 'Yedek', { day: 'Her gün', week: 'Her hafta' }[ s.hosting.backup ] ) ], group( [ row( { to: at( s, 'hosting/tasi' ) }, 'flow', 'Başka hostinge geç' ) ] ) ), menu: edit( 'hosting/bilgi' ) } );
export const domain = inner( { view: s => service( s, 'domain', [ s.address && info( 'link', 'Alan adı', s.address ), s.domain.holder && info( 'people', 'Sahibi', s.domain.holder ) ], group( [ row( { to: at( s, 'alanadi/tasi' ) }, 'flow', 'Başka firmaya geç' ) ] ) ), menu: edit( 'alanadi/bilgi' ) } );

/* ---------------------------------------------------------- Forms of the team */

const stages = [ [ 'building', 'Hazırlanıyor' ], [ 'open', 'Açık' ], [ 'resting', 'Kapalı' ] ];
const kinds = [ [ 'false', 'Ürün satıyor' ], [ 'true', 'Hizmet veriyor' ] ];
const mail = { type: 'email', inputmode: 'email', autocapitalize: 'off', required: true, maxlength: 200, placeholder: 'ayse@ornek.com' };
const place = { inputmode: 'url', autocapitalize: 'off', spellcheck: 'false', maxlength: 300, placeholder: 'aysebutik.com' };
const person = `<div data-person hidden>${ group( [ field( 'person', 'Müşterinin adı', '', { maxlength: 120, autocapitalize: 'words' } ) ] ) }${ hint( 'Üyelik açılınca müşteriye şifre belirleme e-postası gider.' ) }</div>`;
/** Someone new gets a membership only after their name was asked for: a wrong letter in the e-mail shows itself here. */
async function send( to, data, form ) {
	const box = form.querySelector( '[data-person]' ), asked = box && ! box.hidden;
	try {
		return await post( to, { ...data, ...( asked ? { open: true } : { person: '' } ) } );
	} catch ( error ) {
		if ( error.code === 'nomember' && box ) { box.hidden = false; box.querySelector( 'input' ).required = true; box.querySelector( 'input' ).focus(); }
		throw error;
	}
}
export const fresh = { tab: '', back: '',
	view: () => title( 'Yeni mağaza' ) + `<form>${ group( [ field( 'name', 'Mağaza adı', '', { required: true, maxlength: 120 } ), field( 'address', 'Adresi', '', { ...place, placeholder: 'Sonra da yazılır' } ), select( 'service', 'Ne yapıyor', 'false', kinds ), select( 'stage', 'Durumu', 'building', stages ) ] ) }${ label( 'Müşteri' ) }${ group( [ field( 'email', 'E-posta', '', mail ) ] ) }${ person }${ save( 'Mağazayı ekle' ) }</form>`,
	async submit( _, data, form ) { const made = await send( 'shops', data, form ); kept( made, 'Mağaza eklendi' ); return 'replace:magaza/' + made.id; },
};
export const editShop = inner( {
	view: s => title( 'Bilgiler', s.name ) + `<form>${ group( [ field( 'name', 'Mağaza adı', s.name, { required: true, maxlength: 120 } ), field( 'address', 'Adresi', s.address, place ), select( 'service', 'Ne yapıyor', String( !! s.service ), kinds ), select( 'stage', 'Durumu', s.stage, stages ) ] ) }${ label( 'Müşteri' ) }${ group( [ field( 'email', 'E-posta', s.owner?.email || '', mail ) ] ) }${ person }${ save() }</form>` + ( s.trial ? '' : '<button type="button" class="quiet danger" data-act="remove">Mağazayı listeden sil</button>' ),
	submit: async ( s, data, form ) => kept( await send( path( s.id ), data, form ), 'Kaydedildi' ),
	async act( s, name, _, screen ) {
		if ( name !== 'remove' ) return null;
		const button = screen.querySelector( '[data-act=remove]' );
		if ( ! button.dataset.sure ) { button.dataset.sure = 1; button.textContent = 'Silmek için bir daha dokun'; return 'none'; }
		await post( path( s.id ) + '/remove', {} ); forget( 'home' ); forget( 'shops' ); toast( 'Listeden silindi' );
		return 'replace:';
	},
} );
const part = ( name, own, placeholder ) => inner( { back: p => `magaza/${ p.id }/${ name === 'hosting' ? 'hosting' : 'alanadi' }`,
	view: s => title( what[ name ], s.name ) + `<form>${ group( [ field( 'firm', 'Firma', s[ name ].firm, { maxlength: 120, placeholder: 'WordPress.com' } ), field( own[ 0 ], own[ 1 ], s[ name ][ own[ 0 ] ], { maxlength: 120, placeholder } ), name === 'hosting' ? select( 'backup', 'Yedek', s.hosting.backup, [ [ '', 'Bilinmiyor' ], [ 'day', 'Her gün' ], [ 'week', 'Her hafta' ] ] ) : '', field( 'renew', 'Yenileme', s[ name ].renew, { type: 'date' } ), unit( 'cost', 'Yıllık ücret', typed( Number( s[ name ].cost ) || '' ), boot.currency ), field( 'account', 'Hesap linki', s[ name ].account, { inputmode: 'url', autocapitalize: 'off', spellcheck: 'false', maxlength: 500, placeholder: 'İsteğe bağlı' } ) ] ) }${ save() }</form>`,
	submit: async ( s, data ) => kept( await post( path( s.id ), { [ name ]: data } ), 'Kaydedildi' ),
} );
export const editHosting = part( 'hosting', [ 'plan', 'Paket' ], 'Business' );
export const editDomain = part( 'domain', [ 'holder', 'Sahibi' ], 'Ayşe Yılmaz' );
