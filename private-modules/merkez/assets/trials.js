/** Trial stores: opening one, going into it, and what the team decides about them. */
import { boot, get, post, remember, forget } from 'codela-panel/api';
import { icon, tap, info, group, field, choice, label, hint, title, blank, ghosts, save, toast } from 'codela-panel/ui';

/** Leaves for the store; the page stays busy until the browser has gone. */
const leave = ( { go } ) => { location.assign( go ); return new Promise( () => {} ); };

/* ---------------------------------------------------------- A member's store */

export const openView = () => title( 'Mağazanı aç', 'Adını yaz, mağazan hemen açılsın.' ) + `<form>${ group( [ field( 'name', 'Mağaza adı', '', { required: true, maxlength: 60, autocapitalize: 'words', placeholder: 'Ela Butik', enterkeyhint: 'go' } ) ] ) }${ hint( '14 gün ücretsiz denersin. Kart bilgisi istenmez.' ) }${ save( 'Mağazamı aç' ) }</form>`;
export async function openStore( _, data, form ) {
	const button = form.querySelector( '[type=submit]' ), before = button.innerHTML;
	button.innerHTML = '<span class="spin" aria-hidden="true"></span>Mağazan hazırlanıyor';
	try {
		const made = await post( 'open', data );
		forget( 'home' );
		return leave( made );
	} catch ( error ) { button.innerHTML = before; throw error; }
}
export const opening = { tab: '', back: '', view: openView, submit: openStore };

export const enter = s => post( `shops/${ s.id }/enter`, {} ).then( leave );
/** The store sends its owner here when the sign-in there has ended. */
export const entering = { tab: '', back: '',
	view: () => title( 'Mağazan açılıyor' ) + ghosts( 3 ),
	ready: ( screen, _, params ) => post( `shops/${ params.id }/enter`, {} ).then( ( { go } ) => { location.replace( go ); return new Promise( () => {} ); }, () => {
		screen.innerHTML = title( 'Bu mağaza hesabında yok' ) + blank( 'store', 'Başka bir e-postayla açtıysan çıkıp onunla gir.' ) + `<div class="cta">${ tap( { href: boot.logout, cls: 'outline' }, icon( 'logout', 19 ) + 'Çıkış yap' ) }</div>`;
	} ),
};

const left = t => t.left > 1 ? `Deneme · ${ t.left } gün kaldı` : t.left ? 'Denemenin son günü' : 'Deneme süresi doldu';
/** How the trial stands and, for its owner, the way in. */
export function trialCard( s ) {
	const t = s.trial, sub = t.left ? ( t.mine ? 'Mağazayı şimdilik yalnız sen görürsün' : 'Mağazayı yalnız sahibi görür' ) : t.kept ? `Ürünler ${ t.kept } gün daha durur` : 'Ürünler silinecek';
	return `<div class="group health"><i class="ring ${ t.left ? 'good' : 'bad' }">${ icon( t.left ? 'store' : 'clock', 22 ) }</i><span class="grow"><b>${ left( t ) }</b><small>${ sub }</small></span></div>`
		+ ( t.mine ? `<div class="cta">${ tap( { act: 'enter', cls: 'primary' }, 'Mağaza paneline gir' ) }</div>` : '' );
}

/* ---------------------------------------------------------- The team's side */

const steps = { install: 'Kuruluyor', shop: 'Mağaza ayarları yapılıyor', content: 'Ürünler ekleniyor', finish: 'Son kontrol' };
/** The sample is built step by step, inside itself; this page only asks for the next one. */
async function build( screen ) {
	const button = screen.querySelector( '[data-act=build]' );
	const say = text => { button.innerHTML = `<span class="spin" aria-hidden="true"></span>${ text }`; };
	say( steps.install );
	const { door, key, step } = await post( 'trials/sample', {} );
	for ( let next = step, tries = 0; next; ) {
		const answer = await fetch( door + '?step=' + next, { headers: { 'X-Codela-Build': key }, credentials: 'omit' } ).then( r => r.json() ).catch( () => ( {} ) );
		if ( typeof answer.next !== 'string' ) {
			// The ready pictures come from outside: a slow minute there does not end the work here.
			if ( ++tries < 6 ) { await new Promise( done => setTimeout( done, 2000 * tries ) ); continue; }
			console.error( answer.error || 'Örnek mağaza hazırlanamadı' );
			throw new Error( 'Örnek mağaza hazırlanamadı. Yeniden dene.' );
		}
		tries = 0;
		next = answer.next;
		if ( next ) say( steps[ next ] + ( answer.at ? ` · ${ answer.at } / ${ answer.of }` : '' ) );
	}
	remember( 'trials', await post( 'trials/sample', { done: true } ) );
	forget( 'home' );
	toast( 'Deneme mağazaları hazır' );
	return 'stay';
}
export const manage = { tab: 'ayarlar', back: 'ayarlar', load: 'trials', ghost: () => ghosts( 4 ),
	view( d ) {
		const head = title( 'Deneme mağazaları', 'Üyeler codela.dev içinde 14 gün ücretsiz mağaza açar.' );
		if ( d.wrong ) return head + blank( 'alert', d.wrong );
		if ( d.sample !== 'ready' ) return head + hint( 'Önce bütün mağazaların kopyalanacağı örnek mağaza hazırlanır. Bir dakika kadar sürer, sayfayı kapatma.' ) + `<div class="cta">${ tap( { act: 'build', cls: 'primary' }, 'Hazırla' ) }</div>`;
		return head + label( 'Kim açabilir?' ) + `<div role="radiogroup" aria-label="Kim açabilir?">${ group( [ choice( 'who:team', 'Yalnız Codela ekibi', d.who === 'team' ), choice( 'who:members', 'Üye olan herkes', d.who === 'members' ) ] ) }</div>`
			+ group( [ info( 'store', 'Açık deneme', `${ d.open } / ${ d.limit }` ) ] )
			+ `<div class="cta">${ tap( { act: 'build', cls: 'outline' }, icon( 'refresh', 19 ) + 'Örneği yeniden hazırla' ) }</div>` + hint( 'Açılmış mağazalar değişmez, yeni açılanlar son örnekle gelir.' );
	},
	act: ( _, name, value, screen ) => name === 'build' ? build( screen ) : name === 'who' ? post( 'trials', { who: value } ).then( d => { remember( 'trials', d ); forget( 'home' ); return 'stay'; } ) : null,
};
