/** Trial stores: opening one, going into it, and what the team decides about them. */
import { boot, get, post, recall, remember, forget } from 'codela-panel/api';
import { icon, tap, val, row, info, group, select, save, choice, label, hint, title, blank, ghosts, toast } from 'codela-panel/ui';
import { view, ready, submit, prepare } from 'codela-merkez/open';

/** Leaves for the store; the page stays busy until the browser has gone. */
const leave = ( { go } ) => { location.assign( go ); return new Promise( () => {} ); };

/* ---------------------------------------------------------- A member's store */

export const opening = { tab: '', back: '', view: () => view(), ready, submit };
/** From the opening of the site, with the design that was chosen there. Who has a store already goes to it. */
export const begin = { tab: '', root: true, submit, view: ( _, { slug } ) => view( slug ),
	ready() { ready(); return Promise.resolve( recall( 'home' ) || get( 'home' ) ).then( d => { if ( d.open ) return; if ( d.shops.length ) toast( 'Hesabında zaten bir site var' ); return 'replace:'; } ); },
};

export const enter = s => post( `shops/${ s.id }/enter`, {} ).then( leave );
/** The store sends its owner here when the sign-in there has ended. */
export const entering = { tab: '', back: '',
	view: () => title( 'Mağazan açılıyor' ) + ghosts( 3 ),
	ready: ( screen, _, params ) => post( `shops/${ params.id }/enter`, {} ).then( ( { go } ) => { location.replace( go ); return new Promise( () => {} ); }, () => {
		screen.innerHTML = title( 'Bu mağaza hesabında yok' ) + blank( 'store', 'Başka bir e-postayla açtıysan çıkıp onunla gir.' ) + `<div class="cta">${ tap( { href: boot.logout, cls: 'outline' }, icon( 'logout', 19 ) + 'Çıkış yap' ) }</div>`;
	} ),
};

const left = t => t.closed ? 'Mağazan kapalı' : t.left > 1 ? `Deneme · ${ t.left } gün kaldı` : t.left ? 'Denemenin son günü' : 'Deneme süresi doldu';
/** How the trial stands and, for its owner, the way in. */
export function trialCard( s ) {
	const t = s.trial, sub = t.closed ? `Ürünler ${ t.kept } gün daha durur` : t.left ? t.shown ? 'Görme linki açık, linki olanlar görür' : t.mine ? 'Mağazayı şimdilik yalnız sen görürsün' : 'Mağazayı yalnız sahibi görür' : t.kept ? `Ürünler ${ t.kept } gün daha durur` : 'Ürünler silinecek';
	return `<div class="group health"><i class="ring ${ t.left ? 'good' : t.closed ? '' : 'bad' }">${ icon( t.left || t.closed ? 'store' : 'clock', 22 ) }</i><span class="grow"><b>${ left( t ) }</b><small>${ sub }</small></span></div>`
		+ ( t.mine && t.again ? `<div class="cta">${ tap( { act: 'reopen', cls: 'primary' }, 'Yeniden aç' ) }</div>` : t.mine || s.access ? `<div class="cta">${ tap( { act: 'enter', cls: 'primary' }, 'Mağaza paneline gir' ) }</div>` : '' );
}

/* ---------------------------------------------------------- The team's side */

const names = { giyim: 'Giyim', ev: 'Ev', kozmetik: 'Kozmetik', genel: 'Diğer' };
const build = async screen => {
	const button = screen.querySelector( '[data-act=build]' );
	let status;
	for ( const kind of Object.keys( names ) ) status = await prepare( kind, text => { button.innerHTML = `<span class="spin" aria-hidden="true"></span>${ names[ kind ] } · ${ text }`; } );
	remember( 'trials', status ); forget( 'home' ); toast( 'Hazır mağazalar yenilendi' );
	return 'stay';
};
export const manage = { tab: 'ayarlar', back: 'ayarlar', load: 'trials', ghost: () => ghosts( 4 ),
	view( d ) {
		const head = title( 'Deneme mağazaları', 'Üyeler codela.dev içinde 14 gün ücretsiz mağaza açar.' );
		if ( d.wrong ) return head + blank( 'alert', d.wrong );
		return head + label( 'Kim açabilir?' ) + `<div role="radiogroup" aria-label="Kim açabilir?">${ group( [ choice( 'who:team', 'Yalnız Codela ekibi', d.who === 'team' ), choice( 'who:members', 'Üye olan herkes', d.who === 'members' ) ] ) }</div>`
			+ group( [ row( { to: 'ayarlar/deneme/metinler' }, 'doc', 'Üyelik metinleri', val( d.texts ? 'Hazır' : 'Eksik', d.texts ? '' : 'warn' ) ) ] )
			+ group( [ info( 'store', 'Açık deneme', `${ d.open } / ${ d.limit }` ) ] )
			+ label( 'Hazır mağazalar' ) + group( Object.entries( names ).map( ( [ kind, name ] ) => info( 'box', name, d.samples[ kind ] === 'ready' ? 'Hazır' : 'Hazır değil' ) ) )
			+ `<div class="cta">${ tap( { act: 'build', cls: 'outline' }, icon( 'refresh', 19 ) + 'Hepsini yeniden hazırla' ) }</div>` + hint( 'Hazır olmayan, ekipten biri onu ilk seçtiğinde hazırlanır. Üyeler yalnız hazır olanları görür. Açılmış mağazalar değişmez.' );
	},
	act: ( _, name, value, screen ) => name === 'build' ? build( screen ) : name === 'who' ? post( 'trials', { who: value } ).then( d => { remember( 'trials', d ); forget( 'home' ); return 'stay'; } ) : null,
};

/** The opening of codela.dev: who sees it, and the link to try it as a visitor would. */
export const front = { tab: 'ayarlar', back: 'ayarlar', load: 'front', ghost: () => ghosts( 3 ),
	view: d => title( 'Açılış sayfası', 'codela.dev ana sayfasında ajans sayfasının yerine gelir. Ajans sayfası silinmez.' ) + label( 'Kim görsün?' ) + `<div role="radiogroup" aria-label="Kim görsün?">${ group( [ choice( 'who:team', 'Yalnız Codela ekibi', d.who === 'team' ), choice( 'who:all', 'Herkes', d.who === 'all' ) ] ) }</div>`
		+ ( d.ready ? '' : hint( d.who === 'all' ? 'Üyeler şu anda mağaza açamadığı için ziyaretçiler ajans sayfasını görüyor.' : 'Herkese açmak için önce Deneme mağazaları sayfasında üyelik metinlerini ekle ve “Üye olan herkes”i seç.' ) )
		+ group( [ row( { href: boot.home, extra: { target: '_blank' } }, 'eye', 'Açılışa bak' ), row( { href: d.below, extra: { target: '_blank' } }, 'template', 'Ajans sayfasına bak' ), row( { act: 'copy', extra: { 'data-text': d.link } }, 'copy', 'Deneme linkini kopyala' ) ] )
		+ hint( 'Deneme linkini gizli sekmede aç: açılışı ve üye olmayı bir ziyaretçi gibi görürsün.' ),
	act: ( _, name, value ) => name === 'who' ? post( 'front', { who: value } ).then( d => { remember( 'front', d ); toast( 'Kaydedildi' ); return 'stay'; } ) : null,
};

/** The two texts a member agrees to; they are pages of this site, written by a lawyer. */
export const texts = { tab: 'ayarlar', back: 'ayarlar/deneme', load: 'terms', ghost: () => ghosts( 3 ),
	view( d ) {
		const pages = [ [ 0, 'Seç' ], ...d.pages.map( p => [ p.id, p.name ] ) ];
		return title( 'Üyelik metinleri', 'Üye mağaza açarken bunları görür. İkisi de hazır olmadan mağazayı yalnız Codela ekibi açar.' )
			+ `<form>${ group( [ select( 'member', 'Üyelik sözleşmesi', d.member, pages ), select( 'notice', 'Aydınlatma metni', d.notice, pages ) ] ) }${ hint( 'Metinleri hukukçu yazmalı. Sitede sayfa olarak yayınla, sonra buradan seç.' ) }${ save() }</form>`;
	},
	submit: ( _, data ) => post( 'terms', { member: +data.member, notice: +data.notice } ).then( d => { remember( 'terms', d ); forget( 'trials' ); forget( 'home' ); toast( d.ready ? 'Metinler hazır' : 'Kaydedildi' ); return 'back'; } ),
};

/** Removing a trial takes its products, orders and pictures with it, so it is asked on a page of its own. */
export const removing = { tab: '', back: p => 'magaza/' + p.id, load: p => 'shops/' + p.id, ghost: () => ghosts( 2 ),
	view: s => title( `${ s.name } silinsin mi?`, 'Ürünleri, siparişleri ve fotoğrafları da silinir. Geri alınmaz.' ) + `<div class="cta">${ tap( { act: 'remove', cls: 'primary danger' }, 'Mağazayı sil' ) }</div>`,
	act: ( s, name ) => name === 'remove' ? post( `shops/${ s.id }/remove`, {} ).then( () => { forget( 'home' ); forget( 'shops' ); toast( 'Mağaza silindi' ); return 'replace:'; } ) : null,
};
