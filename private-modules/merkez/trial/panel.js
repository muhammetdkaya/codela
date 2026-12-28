/**
 * The panel's pages that exist only in a trial store, in place of store-app/assets/own.js:
 * Deneme (how long it runs, who sees the shop) and Mağazamı aç (the domain, the hosting, the price, the way there).
 * Merkez writes this copy to <site>/deneme/rules/panel.js (class-trials.php).
 */
import { boot, post, remember, forget, words } from 'codela-panel/api';
import { row, info, stack, group, hint, title, main, save, ghosts, toast, label, picture, tap, val, esc, icon } from 'codela-panel/ui';

/* ------------------------------------------------------------ Deneme */

const kept = answer => { remember( 'link', answer ); boot.note = answer.note; return answer; };
/** The phone's own share sheet; where there is none, or it no longer counts the tap, the link is copied. */
async function hand( url ) {
	if ( navigator.share ) {
		try { return void await navigator.share( { title: boot.store, url } ); } catch ( error ) { if ( error.name === 'AbortError' ) return; }
	}
	try { await navigator.clipboard.writeText( url ); toast( 'Link kopyalandı' ); } catch { toast( 'Link hazır, yeniden dokun' ); }
}

const want = w => tap( { to: 'urunler/' + w.id, cls: 'row' }, picture( w.image ) + `<span class="grow">${ esc( w.name ) }</span>${ val( w.many + ' kişi' ) }${ icon( 'next', 16 ) }` );
const trial = { tab: '', back: '', load: () => 'link', ghost: () => title( 'Deneme süren' ) + ghosts( 2 ),
	view: d => title( 'Deneme süren', 'Süre bitince ürünlerin 30 gün daha durur.' )
		+ group( [ info( 'clock', 'Kalan süre', d.left + ' gün', d.left > 3 ? '' : 'warn' ), info( d.url ? 'eye' : 'hide', 'Kimler görebilir', d.url ? 'Linki olanlar' : 'Yalnız sen' ), d.url && row( { act: 'close' }, 'lock', 'Linki kapat' ) ] )
		+ ( d.wants.length ? label( '“Ben alırım” diyenler' ) + group( d.wants.map( want ) )
			: hint( 'Linki gönderdiğin kişi mağazanı gezer, beğendiği ürüne “Ben alırım” der. Sipariş veremez.' ) )
		+ main( { act: 'share' }, 'share', 'Görme linkini paylaş' ),
	async act( d, name ) {
		if ( name === 'close' ) { kept( await post( 'link', { open: false } ) ); toast( 'Link kapandı, yalnız sen görürsün' ); return 'stay'; }
		if ( name !== 'share' ) return null;
		await hand( ( d.url ? d : kept( await post( 'link', { open: true } ) ) ).url );
		return 'stay';
	},
};

/* ------------------------------------------------------------ Mağazamı aç */

Object.assign( words, { plan_domain: 'Alan adını magazam.com gibi yaz. Türkçe harf kullanma.', plan_moving: 'Mağazan taşınırken bu değişmez.' } );
const tl = n => n.toLocaleString( 'tr-TR' ) + ' ₺';
const keep = async change => { forget( 'home' ); return remember( 'plan', await post( 'plan', change ) ); };
const page = { tab: '', load: () => 'plan' };
/** What is paid follows from the two choices: a package brings the first year of a new domain with it. */
function price( d ) {
	const pack = d.packs[ d.host ], fresh = d.link === 'new';
	return { pack, fresh, first: pack ? pack.first : fresh ? d.alone : 0, later: ( pack?.next || 0 ) + ( fresh ? d.alone : 0 ) };
}
const example = text => `<p class="go-sample">${ icon( 'eye', 18 ) }<span><b>Örnek görünüm.</b> ${ esc( text ) }</span></p>`;
const cell = ( name, head, sub, end = '', target = null ) => { const inner = `${ icon( name, 22 ) }<span class="grow"><b>${ esc( head ) }</b><small>${ esc( sub ) }</small></span>${ end }`; return target ? tap( { ...target, cls: 'go-row' }, inner ) : `<div class="go-row">${ inner }</div>`; };

const open = { ...page, back: '', ghost: () => title( 'Mağazanı aç' ) + ghosts( 3 ),
	view( d ) {
		if ( d.since ) return title( 'Mağazan yolda', d.domain ) + group( [ row( { to: '' }, 'store', 'Panele dön' ) ] );
		const { pack, fresh, first, later } = price( d ), change = '<span class="go-change">Değiştir</span>';
		const cost = ! pack ? cell( 'card', fresh ? 'Alan adı, ilk yıl' : 'Ek ücret', 'Hostingine bakınca belli olur', fresh ? `<b class="go-sum">${ tl( first ) }</b>` : '' )
			: cell( 'card', 'İlk yıl', `Yaklaşık. Sonraki yıl ${ tl( later ) }`, `<b class="go-sum">${ tl( first ) }</b>` );
		return title( 'Mağazanı aç', fresh ? 'Mağazan kendi alan adına taşınır.' : 'Alan adın hazır, mağazan oraya taşınır.' )
			+ `<section class="group go-card"><div class="go-view">${ d.cover ? `<img src="${ esc( d.cover ) }" alt="">` : '' }${ tap( { to: 'magaza-ac/alan-adi', cls: 'go-bar', extra: { 'aria-label': `Alan adı: ${ d.domain }. Değiştir` } }, icon( 'lock', 18 ) + `<b><i style="--n:${ d.domain.length }">${ esc( d.domain ) }</i></b>${ change }` ) }<strong>${ esc( boot.store ) }</strong></div>`
			+ cell( 'link', 'Alan adı', ! fresh ? 'Zaten senin, firman değişmez' : pack ? 'İlk yıl pakete dahil' : 'Ayrı alınır' )
			+ cell( 'cloud', 'Hosting', pack ? `${ pack.name } paketi${ d.host === 'start' ? ', Codela seçti' : '' }` : 'Kendi hostingin, önce bakılacak', change, { to: 'magaza-ac/hosting' } )
			+ cost + '</section>'
			+ `<ul class="go-notes">${ [ first && [ 'check', `Ödemeyi hosting firması ${ d.firm } alır` ], [ 'check', 'Codela senden para almaz' ], [ 'card', 'Kartla satış için şirket gerekir' ] ].filter( Boolean ).map( ( [ name, text ] ) => `<li>${ icon( name, 18 ) }${ esc( text ) }</li>` ).join( '' ) }</ul>`
			+ main( { to: 'magaza-ac/odeme' }, '', pack ? d.firm + '’da öde' : 'Hostingime bak' );
	},
};

const says = { new: 'Boşta mı, alırken bakılır.', own: 'Zaten senin, firman değişmez.' };
const domain = { ...page, back: 'magaza-ac', ghost: () => title( 'Alan adı' ) + ghosts( 2 ),
	view: d => title( 'Alan adı', 'Müşterilerin mağazana buradan girer.' )
		+ `<form><div class="segs go-segs" role="group" aria-label="Alan adı">${ [ [ 'new', 'Yeni alayım' ], [ 'own', 'Zaten var' ] ].map( ( [ key, name ] ) => tap( { act: 'link:' + key, cls: 'seg', extra: { 'aria-pressed': String( d.link === key ) } }, name ) ).join( '' ) }</div>
			<input type="hidden" name="link" value="${ d.link }"><label class="go-bar">${ icon( 'lock', 18 ) }<input name="domain" value="${ esc( d.domain ) }" placeholder="magazam.com" aria-label="Alan adı" aria-describedby="go-say" required maxlength="100" inputmode="url" autocapitalize="none" autocomplete="off" spellcheck="false" enterkeyhint="done"></label>
			<p class="hint" id="go-say" role="status">${ says[ d.link ] }</p>${ save( 'Tamam' ) }</form>`,
	/** The other answer is only shown here; nothing changes until "Tamam". */
	act( d, name, value, screen ) {
		if ( name !== 'link' ) return null;
		const form = screen.querySelector( 'form' ), box = form.elements.domain, was = form.elements.link.value;
		if ( was === value ) return null;
		form.elements.link.value = value;
		form.querySelectorAll( '.seg' ).forEach( el => el.setAttribute( 'aria-pressed', String( el.dataset.act === 'link:' + value ) ) );
		form.querySelector( '#go-say' ).textContent = says[ value ];
		// A name suggested to buy is not one they have, and the other way round.
		box.value = value === d.link ? d.domain : '';
		if ( ! box.value ) box.focus();
	},
	async submit( _, data ) { await keep( data ); return 'back'; },
};

const hosting = { ...page, back: 'magaza-ac', ghost: () => title( 'Hosting' ) + ghosts( 4 ),
	view( d ) {
		const pick = ( key, name, sub, end = '' ) => `<label class="row option go-pack"><input type="radio" name="host" value="${ key }"${ d.host === key ? ' checked' : '' }><span class="pick"></span><span class="grow"><b>${ esc( name ) }${ key === 'start' ? '<em>Codela’nın seçimi</em>' : '' }</b><small>${ sub }</small></span>${ end }</label>`;
		return title( 'Hosting', 'Mağazanın durduğu yer. Fiyatlar 1 yıllık.' )
			+ `<form><div role="radiogroup" aria-label="Hosting">${ group( Object.entries( d.packs ).map( ( [ key, p ] ) => pick( key, p.name, `${ esc( p.text ) }<br>${ esc( p.gets ) }`, `<b class="go-price">${ tl( p.first ) }</b>` ) ) ) }${ group( [ pick( 'own', 'Kendi hostingim var', 'Yeterli mi diye önce bakılır.' ) ] ) }</div>`
			+ hint( 'Mağazan büyüyünce paketini yükseltebilirsin. Fiyatlar yaklaşık, kura göre değişir.' ) + save( 'Tamam' ) + '</form>';
	},
	async submit( _, data ) { await keep( data ); return 'back'; },
};

/** Where the owner will leave for the hosting company's own page. Until that is connected, this stands in its place. */
const pay = { ...page, back: 'magaza-ac', ghost: () => title( 'Ödeme' ) + ghosts( 3 ),
	view( d ) {
		const { pack, fresh, first } = price( d );
		return pack
			? title( d.firm, 'Ödeme sayfası burada açılacak.' ) + example( 'Ödeme alınmaz, kart bilgisi istenmez.' )
				+ group( [ info( 'cloud', pack.name + ' paketi', tl( pack.first ) ), info( 'link', d.domain, fresh ? 'İlk yıl dahil' : 'Senin' ), info( 'card', 'Toplam', tl( first ) ) ] ) + main( { act: 'go' }, '', 'Ödenmiş gibi devam et' )
			: title( 'Hostingine bakalım', 'Yeterliyse ek ücret çıkmaz, yetmezse uygun paketi gösteririz.' ) + example( 'Hostingine henüz bağlanılmaz.' )
				+ group( [ stack( 'zap', 'Hız', [ 'Mağazan hızlı açılır mı?' ] ), stack( 'box', 'Alan', [ 'Ürünlerin ve fotoğrafların sığar mı?' ] ), stack( 'shield', 'Sürüm', [ 'Güncel ve güvenli mi?' ] ) ] ) + main( { act: 'go' }, '', 'Yeterliymiş gibi devam et' );
	},
	async act( _, name ) {
		if ( name !== 'go' ) return null;
		await keep( { stage: 'go' } );
		return 'replace:';
	},
};

export const routes = [ [ 'deneme', trial ], [ 'magaza-ac', open ], [ 'magaza-ac/alan-adi', domain ], [ 'magaza-ac/hosting', hosting ], [ 'magaza-ac/odeme', pay ] ];

/* ------------------------------------------------------------ The first page while the store is on its way */

// The move itself is only shown: each part takes a few seconds and nothing happens behind it.
const PART = 6, parts = [ 'Hosting hesabın açılıyor', 'Alan adın bağlanıyor', 'Mağazan yerleşiyor', 'Son kontrol yapılıyor' ];
const far = plan => Math.max( 0, Math.min( parts.length, ( Date.now() / 1000 - plan.since ) / PART ) );
const steps = [
	[ 'product', 'İlk ürününü ekle', 'Fotoğrafını çek, adını ve fiyatını yaz.', 'Ürün ekle', 'urunler/yeni', 'Ürün', 'urunler' ],
	[ 'seller', 'Satıcı bilgileri', 'Ad, adres, telefon. Müşterin bunu görür.', 'Bilgilerimi yaz', 'ayarlar/satici' ],
	[ 'shipping', 'Kargo ücreti', 'Kargoyu kim ödeyecek, ne kadar?', 'Ücreti belirle', 'ayarlar/kargo' ],
	[ 'payment', 'Ödeme yöntemi', 'Müşterin nasıl ödesin? Bir tanesi yeter.', 'Ödeme seç', 'ayarlar/odeme' ],
];
function road( needs, done ) {
	// A product that was begun is finished, not added once more.
	const list = needs.draft ? [ [ 'product', 'Ürününü tamamla', 'Taslakta duruyor, mağazanda görünmüyor.', 'Tamamla', 'urunler/' + needs.draft, 'Ürün', 'urunler' ], ...steps.slice( 1 ) ] : steps;
	const next = list.find( ( [ key ] ) => ! needs[ key ] )?.[ 0 ];
	return list.map( ( [ key, head, sub, button, to, name = head, there = to ], n ) => needs[ key ]
		? tap( { to: there, cls: 'go-step done' }, `<i>${ icon( 'check', 16 ) }</i><span class="grow">${ esc( name ) }</span><small>Tamam</small>` )
		: key === next ? `<div class="go-step now"><i>${ n + 1 }</i><span class="grow"><b>${ esc( head ) }</b><small>${ esc( sub ) }</small></span>${ tap( { to, cls: 'primary' }, esc( button ) ) }</div>`
		: tap( { to, cls: 'go-step' }, `<i>${ n + 1 }</i><span class="grow">${ esc( head ) }</span>${ icon( 'next', 16 ) }` ) ).join( '' ) + ( next ? '' : `<p class="go-end">Hepsi tamam. ${ done ? 'Satışa açman kaldı.' : 'Mağazan kurulunca satışa açarsın.' }</p>` );
}

export function first( { plan } ) {
	if ( ! plan?.since ) return '';
	const at = far( plan ), done = at >= parts.length;
	return title( done ? 'Mağazan kuruldu' : 'Mağazan kuruluyor', done ? 'Satışa hazırlan, sonra herkese aç.' : 'Bitince haber veririz. İstersen beklerken hazırlan.' )
		+ `<section class="group go-card"><div class="go-view low">${ plan.cover ? `<img src="${ esc( plan.cover ) }" alt="">` : '' }<strong>${ esc( boot.store ) }<small data-part>${ esc( parts[ Math.floor( at ) ] || plan.domain ) }</small></strong></div>`
		+ ( done ? '' : `<div class="go-line" role="progressbar" aria-label="Kurulum" aria-valuemin="0" aria-valuemax="100"><span></span></div>` ) + road( plan.needs, done ) + '</section>'
		+ example( 'Mağazan henüz taşınmıyor, ödeme alınmadı. Yazdığın bilgiler ise gerçek.' ) + '<button type="button" class="quiet" data-act="choose">Baştan al</button>';
}
export const last = ( { plan } ) => plan && ! plan.since ? '<div class="go-last">' + group( [ row( { to: 'magaza-ac' }, 'store', 'Mağazamı aç', val( 'Ücreti gör' ) ) ] ) + '</div>' : '';

export async function act( home, name ) {
	if ( name !== 'choose' ) return null;
	await keep( { stage: 'choose' } );
	return 'open:magaza-ac';
}
/** The line moves on by itself; the page is drawn again only at the end, when its words change. */
export function ready( screen, { plan } ) {
	const line = screen.querySelector( '.go-line' );
	if ( ! line ) return;
	return new Promise( done => {
		const step = () => {
			if ( ! line.isConnected ) return done();
			const at = far( plan ), part = Math.round( at / parts.length * 100 );
			line.firstChild.style.width = part + '%'; line.setAttribute( 'aria-valuenow', part );
			if ( at >= parts.length ) return done( 'stay' );
			screen.querySelector( '[data-part]' ).textContent = parts[ Math.floor( at ) ];
			setTimeout( step, 500 );
		};
		step();
	} );
}
