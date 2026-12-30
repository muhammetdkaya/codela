/**
 * Invoice firms: the connection of each, and "Faturayı kes" on an order (class-invoices.php). The invoice is made
 * on the server step by step, also when this page is closed; here one only looks how far it has come.
 */
import { boot, post, remember, recall, forget, words } from 'codela-panel/api';
import { esc, money, when, tap, icon, val, row, info, stack, group, hint, label, title, blank, ghosts, main, save, field, select, option, toast } from 'codela-panel/ui';

export const firms = {
	kolaybi: { name: 'KolayBi', at: 'KolayBi’de', to: 'KolayBi’ye', from: 'KolayBi’den', url: 'https://app.kolaybi.com/' },
	bizimhesap: { name: 'Bizim Hesap', at: 'Bizim Hesap’ta', to: 'Bizim Hesap’a', from: 'Bizim Hesap’tan', url: 'https://uygulama.bizimhesap.com/' },
	parasut: { name: 'Paraşüt', at: 'Paraşüt’te', to: 'Paraşüt’e', from: 'Paraşüt’ten', url: 'https://uygulama.parasut.com/' },
};
const out = { target: '_blank', rel: 'noopener' };
const alarm = text => `<p class="error" role="alert">${ esc( text ) }</p>`;

/* ------------------------------------------------------- Connection */

const kept = ( answer, message ) => { remember( 'links', { ...recall( 'links' ), ...answer } ); boot.biller = !! answer.biller?.firm; forget( 'modules' ); forget( 'orders/' ); toast( message ); return 'stay'; };
const secret = { required: true, autocapitalize: 'off', spellcheck: 'false' };

const page = ( slug, promise, form, hintOn, submit, more = {} ) => ( { tab: 'ayarlar', back: 'ayarlar/fatura/program', load: 'links', ghost: () => title( firms[ slug ].name ) + ghosts( 3 ),
	view( { biller: b } ) {
		const f = firms[ slug ];
		if ( b.firm === slug && ! more.asks?.( b ) ) return title( f.name, b.broken ? '' : more.unproved ? 'Kaydedildi' : 'Bağlı' ) + ( b.broken ? alarm( `${ f.name } bağlantıyı artık kabul etmiyor. Bağlantıyı kesip yeniden bağla.` ) : '' )
			+ group( [ b.name && info( 'store', 'Firma', b.name ), b.test && info( 'flow', 'Deneme hesabı', 'Açık' ), row( { href: f.url, extra: out }, 'receipt', f.name + '’' + ( slug === 'kolaybi' ? 'yi' : slug === 'parasut' ? 'ü' : 'ı' ) + ' aç' ) ] )
			+ hint( hintOn ) + '<button type="button" class="quiet danger" data-act="remove">Bağlantıyı kes</button>';
		return title( more.asks?.( b ) ? 'Hangi firma?' : f.name, more.asks?.( b ) ? f.name : promise ) + `<form>${ form( b ) }${ b.firm && b.firm !== slug ? hint( `Bağlayınca faturalar ${ firms[ b.firm ].name } yerine buradan kesilir.` ) : '' }`
			+ ( b.can ? save( ! more.asks?.( b ) && more.button || 'Bağla', 'link' ) : '<div class="cta fixed"><button type="button" class="primary" disabled>Satışa açılınca bağlanır</button></div>' ) + '</form>';
	},
	ready: more.ready, submit,
	async act( data, name, _, screen ) {
		if ( name !== 'remove' ) return null;
		const button = screen.querySelector( '[data-act=remove]' );
		if ( ! button.dataset.sure ) { button.dataset.sure = 1; button.textContent = 'Kesmek için bir daha dokun'; return 'none'; }
		return kept( await post( 'links/biller/remove', {} ), 'Bağlantı kesildi' );
	},
} );
const goes = f => hint( `Alıcının adı, adresi ve vergi ya da kimlik numarası ${ firms[ f ].to } gider.` );

export const kolaybi = page( 'kolaybi', 'Resmi fatura tek dokunuşla, PDF’i siparişte.',
	() => group( [ field( 'key', 'API anahtarı', '', { ...secret, type: 'password', maxlength: 500 } ), field( 'channel', 'API kanalı', '', { ...secret, maxlength: 200 } ),
		boot.preview && tap( { act: 'flip:test', cls: 'row', extra: { role: 'switch', 'aria-checked': 'false' } }, icon( 'flow', 21 ) + '<span class="grow">Deneme hesabı</span><span class="switch"></span>' ) ] )
		+ '<input type="hidden" name="test" value="">' + hint( 'İkisi de KolayBi’de Ayarlar › Profil Hesabı bölümünde.' ) + group( [ row( { href: firms.kolaybi.url, extra: out }, 'lock', 'KolayBi’den al' ) ] ) + goes( 'kolaybi' ),
	'Faturayı siparişin Fatura sayfasından kesersin.',
	async ( _, data ) => kept( await post( 'links/kolaybi', { ...data, test: !! data.test } ), 'KolayBi bağlandı' ) );

export const bizimhesap = page( 'bizimhesap', 'Sipariş Bizim Hesap’a yazılır, resmi faturayı orada kesersin.',
	() => group( [ field( 'key', 'Firma ID', '', { ...secret, maxlength: 64 } ) ] ) + group( [ row( { href: firms.bizimhesap.url, extra: out }, 'lock', 'Bizim Hesap’tan al' ) ] ) + hint( 'Bizim Hesap’ta “API Key” adıyla da geçer. Bulamazsan destek ekipleri verir.' ) + goes( 'bizimhesap' ),
	'Fatura Bizim Hesap’a yazılır, resmi faturayı orada kesersin. Firma ID yanlışsa ilk faturada belli olur.',
	async ( _, data ) => kept( await post( 'links/bizimhesap', data ), 'Bizim Hesap kaydedildi' ), { unproved: true } );

/** Paraşüt sends the owner back here with its answer in the address: read once, then out of sight. */
let answer = null;
if ( location.pathname.replace( /\/+$/, '' ).endsWith( '/ayarlar/baglantilar/parasut' ) ) {
	const got = new URLSearchParams( location.search );
	if ( got.has( 'state' ) || got.has( 'error' ) ) {
		answer = Object.fromEntries( got );
		history.replaceState( history.state, '', location.pathname );
	}
}
export const parasut = page( 'parasut', 'Resmi fatura tek dokunuşla, PDF’i siparişte.',
	b => b.companies.length ? group( b.companies.map( ( c, i ) => option( 'company', c.id, c.name, ! i ) ), 'plain' )
		: group( [ row( { href: 'https://devhub.parasut.com/', extra: out }, 'lock', 'DevHub’da uygulama aç' ), tap( { act: 'copy', cls: 'row', extra: { 'data-text': b.back } }, icon( 'copy', 21 ) + '<span class="grow">Dönüş adresini kopyala</span>' ) ] )
			+ hint( 'Dönüş adresini oradaki uygulamana yaz. Sana verdiği iki bilgiyi buraya yapıştır.' )
			+ group( [ field( 'key', 'Client ID', '', { ...secret, maxlength: 300 } ), field( 'secret', 'Client Secret', '', { ...secret, type: 'password', maxlength: 500 } ) ] ) + goes( 'parasut' ),
	'Faturayı siparişin Fatura sayfasından kesersin.',
	async ( data, given ) => {
		if ( given.company ) return kept( await post( 'links/parasut/company', given ), 'Paraşüt bağlandı' );
		const { go } = await post( 'links/parasut', given );
		if ( go.startsWith( 'https://id.parasut.com/' ) ) location.assign( go );
		return new Promise( () => {} );
	},
	{
		button: 'Devam et', asks: b => b.companies.length > 0,
		async ready() {
			const given = answer;
			answer = null;
			if ( ! given ) return;
			if ( ! given.code ) return void toast( 'Paraşüt’te onay verilmedi', 'alert' );
			const data = await post( 'links/parasut/return', { code: given.code, state: given.state } );
			remember( 'links', { ...recall( 'links' ), ...data } );
			boot.biller = !! data.biller.firm; forget( 'modules' );
			if ( data.biller.firm === 'parasut' && ! data.biller.companies.length ) toast( 'Paraşüt bağlandı' );
			return 'stay';
		},
	} );

/* --------------------------------------------------- Faturayı kes */

const path = id => `orders/${ id }/bill`;
/** The page Fatura as it stands now; the order itself is asked again. */
export function renew( id, now ) { forget( 'orders/' + id ); forget( 'orders?' ); remember( path( id ), now ); return 'stay'; }
const rates = [ [ '', 'Seç' ], [ 20, '%20' ], [ 10, '%10' ], [ 1, '%1' ] ];

export const cut = { tab: 'siparisler', back: p => `siparisler/${ p.id }/fatura`, load: p => path( p.id ) + '/make', ghost: () => title( 'Faturayı kes' ) + ghosts( 4 ),
	view( d ) {
		const sub = `#${ d.number } · ${ d.name }`, f = firms[ d.firm ];
		if ( ! f ) return title( 'Faturayı kes', sub ) + blank( 'link', 'Fatura firması bağlı değil.' );
		if ( ! d.open ) return title( 'Faturayı kes', sub ) + blank( 'check', 'Bu siparişe şu an fatura kesilmez.' );
		if ( d.why ) return title( 'Faturayı kes', sub ) + blank( 'receipt', words[ d.why ] || words.failed );
		const ask = d.lines.filter( l => l.goods && ! l.rate ), sends = d.firm === 'bizimhesap';
		return title( 'Faturayı kes', sub ) + '<form>' + group( [ info( d.to.company ? 'store' : 'people', d.to.name, d.to.number ) ] )
			+ ( d.to.company || d.to.number ? '' : hint( 'TC kimlik numarası yok. Fatura 11111111111 ile kesilir, bu normaldir.' ) )
			+ ( ask.length ? label( 'KDV oranı' ) + group( ask.map( l => select( 'vat' + l.item, l.name, l.guess || '', rates, { required: true, 'data-vat': l.item } ) ), 'plain' ) : '' )
			+ ( d.ship ? group( [ select( 'carrier', 'Kargo firması', d.carrier, [ [ '', 'Seç' ], ...d.carriers, [ 'none', 'Kargoyla gitmiyor' ] ], { required: true } ) ], 'plain' ) : '' )
			+ `<dl class="sums bill-sums"><dt>İçindeki KDV</dt><dd data-tax></dd><dt class="total">Toplam</dt><dd class="total">${ money( d.total ) }</dd></dl>`
			+ hint( d.test ? `${ f.name } deneme hesabı: bu fatura resmi olmaz.` : sends ? 'Resmi faturayı Bizim Hesap’ta kesersin.' : `Resmi fatura olur. İptali ${ f.at } yapılır.` )
			+ save( ( sends ? 'Bizim Hesap’a gönder' : 'Faturayı kes' ) + ' · ' + money( d.total ), 'receipt' ) + '</form>';
	},
	ready( screen, d ) {
		const box = screen.querySelector( '[data-tax]' ), asked = [ ...screen.querySelectorAll( '[data-vat]' ) ];
		if ( ! box ) return;
		const count = () => {
			const said = Object.fromEntries( asked.map( el => [ el.dataset.vat, +el.value ] ) );
			const goods = d.lines.filter( l => l.goods ).map( l => l.rate || said[ l.item ] || 0 ), most = Math.max( ...goods );
			box.textContent = goods.includes( 0 ) ? '–' : money( Math.round( d.lines.reduce( ( sum, l ) => { const r = l.rate || said[ l.item ] || most; return sum + l.total * r / ( 100 + r ); }, 0 ) * 100 ) / 100 );
		};
		// Most baskets have one rate: the first answer fills the lines that have none yet.
		asked.forEach( el => el.addEventListener( 'change', () => { asked.forEach( other => { other.value ||= el.value; } ); count(); } ) );
		count();
	},
	async submit( d, data, form ) {
		const vat = Object.fromEntries( [ ...form.querySelectorAll( '[data-vat]' ) ].map( el => [ el.dataset.vat, +el.value ] ) );
		renew( d.id, await post( path( d.id ) + '/make', { mark: d.mark, vat, carrier: data.carrier || '' } ) );
		return 'back';
	},
};

const failure = b => { const f = firms[ b.firm ]; return b.why === 'biller_no' ? b.note ? `${ f.name }: ${ b.note }` : `${ f.name } faturayı kabul etmedi.`
	: b.why === 'biller_total' ? `${ f.at } toplam ${ money( b.total ) } çıktı, siparişle tutmuyor. Faturayı orada düzeltip kes.`
		: b.why === 'biller_key' ? `${ f.name } bağlantısı kopmuş. Bağlantılar’dan yeniden bağla.`
			: b.why === 'changed' ? 'Sipariş bu arada değişti. Yeniden bakıp kes.' : b.why === 'biller_down' ? `${ f.name } cevap vermedi.` : words[ b.why ] || words.failed; };
const working = b => [ 'making', 'waiting' ].includes( b?.state );

/** On the page Fatura: how far the invoice is, and what can be done about it. */
export function strip( o ) {
	const b = o.biller, f = firms[ b?.firm ];
	if ( ! f || ! b.state || o.file && b.state !== 'done' ) return '';
	if ( working( b ) ) return group( [ info( 'clock', f.name, 'Hazırlanıyor' ) ] ) + hint( b.why ? `${ f.name } şu an cevap vermiyor. Gelince kendiliğinden tamamlanır.` : 'Bu sayfayı kapatabilirsin, fatura kendiliğinden tamamlanır.' );
	if ( b.state === 'failed' ) return alarm( failure( b ) ) + ( b.draft ? '<button type="button" class="quiet" data-act="drop">Baştan başla</button>' : '' );
	if ( b.state === 'unsure' ) return alarm( `${ f.from } cevap gelmedi. Fatura orada var mı, bak.` ) + group( [ row( { href: f.url, extra: out }, 'receipt', `${ f.at } bak` ) ] ) + '<button type="button" class="quiet" data-act="there">Orada var</button>';
	return group( [
		b.no ? stack( 'check', ( { archive: 'e-Arşiv fatura', invoice: 'e-Fatura' }[ b.kind ] || 'Fatura' ) + ( b.test ? ' · Deneme' : '' ), [ b.no ] ) : info( 'check', f.name, ( b.state === 'sent' ? 'Gönderildi' : 'Kesildi' ) + ( b.test ? ' · Deneme' : '' ) ),
		b.url && row( { href: b.url, extra: out }, 'receipt', `${ f.at } aç` ),
		b.state === 'done' && ! o.file && row( { act: 'retry' }, 'refresh', 'PDF’i getir' ),
	] ) + ( b.test && b.firm !== 'bizimhesap' ? '<button type="button" class="quiet danger" data-act="drop">Deneme faturasını sil</button>' : '' ) + ( b.void ? alarm( `Sipariş iptal ya da iade edildi. Faturayı ${ f.at } de iptal et.` ) : b.state === 'sent' ? hint( `Resmi faturayı ${ f.at } kesersin.` ) : '' );
}
/** The one main button, while there is no file to send. */
export function next( o ) {
	const b = o.biller;
	return ! b ? '' : b.can ? main( { to: `siparisler/${ o.id }/fatura/kes` }, 'receipt', b.state ? 'Yeniden dene' : b.firm === 'bizimhesap' ? 'Bizim Hesap’a gönder' : 'Faturayı kes' )
		: b.state === 'failed' && b.draft && b.why !== 'biller_total' ? main( { act: 'retry' }, 'refresh', 'Yeniden dene' ) : b.state === 'unsure' ? main( { act: 'drop' }, 'refresh', 'Orada yok, yeniden gönder' ) : '';
}
export async function act( o, name ) {
	if ( name === 'retry' ) return renew( o.id, await post( path( o.id ) + '/next', {} ) );
	if ( name === 'there' || name === 'drop' ) {
		const now = await post( path( o.id ) + '/drop', { made: name === 'there' } );
		if ( o.biller.draft && o.biller.state === 'failed' ) toast( `Eski taslağı ${ firms[ o.biller.firm ].from } sil`, 'alert' );
		return renew( o.id, now );
	}
	return null;
}
let turn = 0;
export async function follow( screen, o ) {
	const mine = ++turn, spot = location.pathname;
	if ( ! working( o.biller ) ) return;
	for ( let left = 24; left; left-- ) {
		await new Promise( done => setTimeout( done, 2500 ) );
		if ( mine !== turn || spot !== location.pathname ) return;
		const now = await post( path( o.id ) + '/next', {} ).catch( () => null );
		if ( mine !== turn || spot !== location.pathname ) return;
		if ( now && ( now.biller?.state !== o.biller.state || now.biller?.why !== o.biller.why ) ) return renew( o.id, now );
	}
}

/* ---------------------------------------------------- Toplu fatura */

/** Goods whose VAT nobody has written yet, here or on an earlier invoice. */
const asks = r => Object.values( r.asks ).includes( 0 );
const said = ( rows, box ) => rows.filter( r => box.querySelector( `[value="${ r.id }"]` )?.checked );
export const bills = { tab: 'siparisler', back: 'siparisler', load: 'bills', ghost: () => title( 'Toplu fatura' ) + ghosts(),
	view( d ) {
		const f = firms[ d.firm ], good = d.rows.filter( r => ! r.why ), odd = d.rows.filter( r => r.why );
		if ( ! f ) return title( 'Toplu fatura' ) + blank( 'link', 'Önce fatura firmanı bağla.' ) + ( boot.duty ? '' : main( { to: 'ayarlar/baglantilar' }, 'link', 'Bağlantılar' ) );
		if ( ! d.rows.length ) return title( 'Toplu fatura', f.name ) + blank( 'check', 'Kesilecek fatura yok.' );
		return title( 'Toplu fatura', d.test ? f.name + ' deneme hesabı' : f.name ) + ( good.length ? '<form>'
			+ group( good.map( r => `<label class="row option" data-row="${ r.id }"><input type="checkbox" value="${ r.id }" checked><span class="grow">${ esc( r.name ) }<small>#${ esc( r.number ) } · ${ esc( when( r.at ) ) }</small></span><span class="val">${ money( r.total ) }</span><span class="pick"></span></label>` ), 'plain' )
			+ group( [
				good.some( asks ) && select( 'vat', 'KDV oranı', d.vat || '', rates, { required: true } ),
				good.some( r => r.ship ) && select( 'carrier', 'Kargo firması', d.carrier, [ [ '', 'Seç' ], ...d.carriers, [ 'none', 'Kargoyla gitmiyor' ] ], { required: true } ),
			] )
			+ ( good.some( asks ) ? hint( 'KDV’si daha önce yazılmamış ürünlere bu oran yazılır.' ) : '' )
			+ hint( d.test ? 'Bu faturalar resmi olmaz.' : d.firm === 'bizimhesap' ? 'Resmi faturayı Bizim Hesap’ta kesersin.' : `Resmi fatura olur. İptali ${ f.at } yapılır.` )
			+ save( '…', 'receipt' ) + '</form>' : '' )
			+ ( odd.length ? label( 'Tek tek bak' ) + group( odd.map( r => row( { to: `siparisler/${ r.id }/fatura/kes` }, 'alert', r.name, val( '#' + r.number, 'warn' ) ) ) ) : '' )
			+ ( d.more ? hint( 'Kalanlar bunlar bitince gelir.' ) : '' );
	},
	ready( screen, d ) {
		const form = screen.querySelector( 'form' ), button = form?.querySelector( '[type=submit]' );
		if ( ! form ) return;
		const count = () => {
			const on = said( d.rows, form );
			button.disabled = ! on.length;
			button.innerHTML = icon( 'receipt', 19 ) + esc( on.length ? `${ on.length } fatura${ d.firm === 'bizimhesap' ? ' gönder' : ' kes' } · ${ money( on.reduce( ( sum, r ) => sum + r.total, 0 ) ) }` : 'Sipariş seç' );
		};
		form.addEventListener( 'change', count );
		count();
	},
	/** One after another, each through its order's own door. Whoever leaves the page stops the walk; what is made stays made. */
	async submit( d, data, form ) {
		const on = said( d.rows, form ), button = form.querySelector( '[type=submit]' );
		let made = 0, later = 0, bad = 0;
		forget( 'bills' );
		form.classList.add( 'going' );
		form.querySelectorAll( 'input, select' ).forEach( el => { el.disabled = true; } );
		for ( const r of on ) {
			if ( ! form.isConnected ) return 'none';
			const line = form.querySelector( `[data-row="${ r.id }"]` ), say = ( text, tone = '' ) => { line.querySelector( '.val' ).outerHTML = val( text, tone ); };
			button.textContent = `${ made + later + bad + 1 } / ${ on.length }`;
			say( 'Kesiliyor' );
			line.scrollIntoView( { block: 'nearest', behavior: 'smooth' } );
			try {
				const now = await post( path( r.id ) + '/make', { mark: r.mark, vat: Object.fromEntries( Object.entries( r.asks ).map( ( [ item, guess ] ) => [ item, guess || +data.vat ] ) ), carrier: r.ship ? data.carrier || '' : '' } );
				renew( r.id, now );
				if ( [ 'failed', 'unsure' ].includes( now.biller?.state ) ) { bad++; say( failure( now.biller ).slice( 0, 60 ), 'red' ); } else if ( working( now.biller ) ) { later++; say( 'Hazırlanıyor' ); } else { made++; say( d.firm === 'bizimhesap' ? 'Gönderildi' : 'Kesildi', 'green' ); }
			} catch ( error ) {
				if ( error.code === 'offline' ) throw error;
				bad++;
				say( error.message.slice( 0, 60 ), 'red' );
			}
		}
		toast( bad ? `${ made + later } tamam, ${ bad } olmadı` : later ? `${ later } fatura sırada, kendiliğinden tamamlanır` : `${ made } fatura tamam`, bad ? 'alert' : later ? 'clock' : 'check' );
		if ( ! form.isConnected ) return 'none';
		if ( ! bad ) return 'back';
		button.closest( '.cta' ).outerHTML = main( { to: 'siparisler' }, 'check', 'Siparişlere dön' );
		return 'none';
	},
};

/* ----------------------------------------------- What the app takes (parts.js) */

export const routes = [ [ 'ayarlar/baglantilar/kolaybi', kolaybi ], [ 'ayarlar/baglantilar/bizimhesap', bizimhesap ], [ 'ayarlar/baglantilar/parasut', parasut ], [ 'siparisler/faturalar', bills ], [ 'siparisler/:id/fatura/kes', cut ] ];
export const joins = { fatura: ( { biller: b } ) => Object.entries( firms ).map( ( [ slug, f ] ) => row( { to: 'ayarlar/baglantilar/' + slug }, 'receipt', f.name, b.firm === slug ? val( b.broken ? 'Kontrol et' : 'Bağlı', b.broken ? 'warn' : '' ) : '' ) ) };
export const tools = () => boot.biller ? [ { to: 'siparisler/faturalar', name: 'Toplu fatura', icon: 'receipt' } ] : [];
