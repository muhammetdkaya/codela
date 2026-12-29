/**
 * Brain: speak or type, and the answer changes with every word. What should change is shown first,
 * old and new, and happens only when it is approved. StoreAppBrain understands the sentence and
 * sends data; the words are here. The phone's browser turns the voice into text, not Codela.
 */
import { boot, get, post, forget } from 'codela-panel/api';
import { esc, icon, money, picture, tap, val, row, group, label, blank, share, toast, complain } from 'codela-panel/ui';
import { orderRow, stateName } from 'codela-panel/orders';
import { customerRow, messageRow } from 'codela-panel/people';
import { productRow } from 'codela-panel/products';
import { soldRow } from 'codela-panel/reports';
import { change, hours, daily, readable } from 'codela-panel/chart';
import { linkTo } from 'codela-panel/link';

const Speech = window.SpeechRecognition || window.webkitSpeechRecognition;
/** mode: listen (the microphone is on), idle, type. busy: the sentence is still being said. */
const talk = { mode: Speech ? 'idle' : 'type', text: '', pick: 0, out: null, busy: false, miss: false, back: null };
let ear = null, timer = 0, turn = 0, hints = null, open = false;

/* ------------------------------------------------------------ Sentences */

/** "Ela" => "Ela’nın": the ending follows the last vowel. */
function whose( name ) {
	const last = [ ...name.toLocaleLowerCase( 'tr' ) ].reverse().find( c => 'aeıioöuü'.includes( c ) ) || 'e';
	return `${ name }’${ /[aeıioöuü]$/i.test( name ) ? 'n' : '' }${ { a: 'ı', ı: 'ı', e: 'i', i: 'i', o: 'u', u: 'u', ö: 'ü', ü: 'ü' }[ last ] }n`;
}
function samples() {
	const h = hints || {}, near = h.price ? Math.max( 10, Math.round( h.price * 1.1 / 10 ) * 10 ) : 0;
	return [
		[ 'Sor', [ 'Bugün ne kadar sattım?', h.person && `${ whose( h.person ) } siparişi nerede?`, 'Hangi ürünlerin stoğu azaldı?' ] ],
		[ 'Yaptır', [ h.product && near && `${ h.product } fiyatını ${ near.toLocaleString( 'tr-TR' ) } yap`, h.product && `${ h.product } stoğuna 10 ekle`, h.coupons && 'Yüzde 15 indirim kuponu oluştur' ] ],
	].map( ( [ name, list ] ) => [ name, list.filter( Boolean ) ] ).filter( ( [ , list ] ) => list.length );
}

/* -------------------------------------------------------------- Answers */

const say = ( text, extra = '' ) => `<h1 class="bl-say" tabindex="-1"${ extra }>${ esc( text ) }</h1>`;
const note = text => `<p class="bl-hint">${ esc( text ) }</p>`;
const rows = ( list, line ) => list?.length ? `<div>${ list.map( x => line( x ) ).join( '' ) }</div>` : '';
const step = ( to, name, text, value = '' ) => group( [ row( { to }, name, text, value ) ], 'next' );
const lira = value => value === null ? '–' : money( value );
const pieces = n => n === null ? 'Sayılmıyor' : n + ' adet';
const shelf = p => p.stock === null ? ( p.inStock ? 'Satışta' : 'Tükendi' ) : p.stock > 0 ? p.stock + ' adet kaldı' : 'Tükendi';
/** "Siparişi kargoda", "Son siparişi havale bekliyor". */
const whereabouts = list => list.length ? `${ list.length > 1 ? 'Son siparişi' : 'Siparişi' } ${ stateName( list[ 0 ] ).toLocaleLowerCase( 'tr' ) }` : 'Siparişi yok';

/** Old → new, with the picture of what changes. */
const card = ( pic, name, what, from, to, warn = '' ) => `<section class="group bl-plan"><div class="bl-change">${ pic }<span class="grow"><b>${ esc( name ) }</b><small>${ esc( what ) }</small></span><span class="bl-diff">${ from ? `<s>${ esc( from ) }</s>${ icon( 'next', 15 ) }` : '' }<strong>${ esc( to ) }</strong></span></div></section>${ warn ? `<p class="bl-note">${ icon( 'alert', 17 ) }<span>${ esc( warn ) }</span></p>` : '' }`;
const badge = name => `<span class="pic soft">${ icon( name, 22 ) }</span>`;
const choice = ( id, pic, name, sub, end ) => tap( { act: 'pick:' + id, cls: 'item' }, `${ pic }<span class="grow"><b>${ esc( name ) }</b>${ sub ? `<small>${ esc( sub ) }</small>` : '' }</span>${ val( end ) }${ icon( 'next', 16 ) }` );

const pages = {
	'urunler/yeni': [ 'plus', 'Ürün ekle' ], 'kampanyalar/yeni': [ 'plus', 'Yeni kupon' ], 'siparisler/link': [ 'link', 'Ödeme linki' ], 'ayarlar/kargo': [ 'truck', 'Kargo ücreti' ],
	'ayarlar/odeme': [ 'card', 'Ödeme yöntemleri' ], 'ayarlar/satici': [ 'receipt', 'Satıcı bilgileri' ], 'ayarlar/magaza': [ 'store', 'Mağaza bilgileri' ], 'ayarlar/iletisim': [ 'phone', 'İletişim bilgileri' ],
	'ayarlar/profil': [ 'sun', 'Profil ve görünüm' ], 'ayarlar/moduller': [ 'grid', 'Özellikler' ], raporlar: [ 'monitor', 'Raporlar' ], kampanyalar: [ 'tag', 'Kampanyalar' ], musteriler: [ 'people', 'Müşteriler' ], 'vitrin/logo': [ 'image', 'Logo' ],
	vitrin: [ 'brush', 'Vitrin' ], bildirimler: [ 'bell', 'Bildirimler' ], ayarlar: [ 'sliders', 'Ayarlar' ],
};
const many = ( n, some, none ) => n ? `${ n } ${ some }` : none;
const spans = { day: [ 'Bugünkü satış', 'dünün bu saatine göre', 'gun' ], week: [ 'Son 7 gün', 'önceki 7 güne göre', 'all' ], month: [ 'Son 30 gün', 'önceki 30 güne göre', 'ay' ] };

/** What each kind of answer says. A plan also says what it will have done. */
const answers = {
	order: d => say( `#${ d.orders[ 0 ].number } · ${ stateName( d.orders[ 0 ] ) }` ) + rows( d.orders, orderRow ),
	people: d => say( d.customers.length > 1 ? d.customers.length + ' müşteri buldum' : whereabouts( d.orders ) ) + rows( d.orders, orderRow )
		+ ( d.customers.length ? ( d.orders.length ? label( 'Müşteri' ) : '' ) + rows( d.customers, customerRow ) : '' ) + ( d.products.length ? label( 'Ürünler' ) + rows( d.products, productRow ) : '' ),
	products: d => say( d.products.length === 1 ? shelf( d.products[ 0 ] ) : ( d.count || d.products.length ) + ' ürün buldum' ) + rows( d.products, productRow ),
	low: d => say( many( d.count, 'ürünün stoğu azaldı', 'Stoklar iyi durumda' ) ) + rows( d.products, productRow ),
	best: d => say( d.report.products.length ? 'En çok satanlar' : 'Bu ay satış yok' ) + ( d.report.products.length ? note( spans.month[ 0 ] ) + rows( d.report.products, soldRow ) : '' ),
	sales( d ) {
		const [ name, versus, filter ] = spans[ d.period ], r = d.report;
		return say( money( r.total ), ' data-total' ) + `<div class="sales"><small data-sub>${ name }</small><span data-delta>${ change( r.total, r.before, versus ) }</span></div>` + ( ! r.started ? '' : d.period === 'day' ? hours( r ) : daily( r.days ) ) + group( [ row( { act: 'open:raporlar:' + filter }, 'monitor', 'Raporları aç' ) ], 'next' );
	},
	yesterday: d => say( money( d.total ) ) + note( `Dün · ${ d.count } sipariş` ),
	pages: d => d.pages[ 0 ] === 'siparisler/link' && ! boot.links ? answers.link( d ) : say( pages[ d.pages[ 0 ] ][ 1 ] ) + group( d.pages.map( to => row( { to }, ...pages[ to ] ) ) ),
	refunds: d => say( many( d.tickets.length, 'iade isteği var', 'Bekleyen iade isteği yok' ) ) + rows( d.tickets, messageRow ) + ( d.orders.length ? label( 'İade edilenler' ) + rows( d.orders, orderRow ) : '' ),
	ready: d => say( many( d.count, 'sipariş hazırlanacak', 'Hazırlanacak sipariş yok' ) ) + rows( d.orders, orderRow ),
	unpaid: d => say( many( d.count, 'sipariş ödeme bekliyor', 'Ödeme bekleyen sipariş yok' ) ) + rows( d.orders, orderRow ),
	talks: d => say( ! d.on ? 'Mesajlar kapalı' : many( d.count, 'müşteri cevap bekliyor', 'Cevap bekleyen mesaj yok' ) ) + ( d.on ? rows( d.tickets, messageRow ) : step( 'ayarlar/a/helpdesk', 'grid', 'Mesajları aç' ) ),
	visit: () => say( boot.store ) + `<div class="bl-ok one">${ tap( { href: boot.home, cls: 'primary' }, icon( 'eye', 19 ) + 'Mağazamı gör' ) }</div>`,
	latest: d => say( d.orders.length ? 'Son siparişler' : 'Henüz sipariş yok' ) + rows( d.orders, orderRow ),

	hands: d => say( 'Bunu ben yapmıyorum' ) + note( 'İade, iptal ve silme kendi sayfasında yapılır.' ) + rows( d.orders, orderRow ) + ( d.refund && d.open ? step( `siparisler/${ d.orders[ 0 ].id }/iade`, 'undo', 'İade sayfasını aç' ) : '' ),
	approve: d => say( d.orders.length ? 'Havaleyi sen onayla' : 'Onay bekleyen havale yok' ) + ( d.orders.length ? note( 'Parayı banka hesabında gör, siparişin sayfasında onayla.' ) + group( d.orders.map( o => row( { to: `siparisler/${ o.id }/onay` }, 'bank', o.name || '#' + o.number, val( money( o.total ) ) ) ) ) : '' ),
	every: () => say( 'Tek tek yapabiliyorum' ) + note( 'Bütün ürünlerin fiyatını birden değiştirme henüz yok. Ürünün adını söyle, onu değiştireyim.' ),
	closed: () => say( 'Buradan açıp kapatamıyorum' ) + ( boot.note?.to ? group( [ row( { to: boot.note.to }, 'clock', boot.note.text ) ] ) : note( 'Mağaza durumu Ayarlar’da.' ) ),
	toomuch: d => say( 'Bu oran çok yüksek' ) + note( `İndirim en fazla %${ d.most } olabilir.` ),
	toolow: d => say( 'Fiyat sıfırın altına iniyor' ) + note( 'Rakamı yeniden söyle.' ) + rows( [ d.product ], productRow ),
	noprice: d => say( 'Bu ürünün fiyatı yok' ) + step( `urunler/${ d.product.id }/fiyat`, 'tag', 'Fiyatını yaz' ),
	apart: d => say( 'Seçeneklerin fiyatı ayrı' ) + note( 'Her birini fiyat sayfasında değiştirebilirsin.' ) + step( `urunler/${ d.product.id }/fiyat`, 'tag', d.product.name ),
	short: d => say( d.was === null ? 'Bu ürünün stoğu sayılmıyor' : 'Stokta o kadar yok' ) + note( d.was === null ? 'Kaç adet olduğunu söylersen saymaya başlarım.' : `${ d.product.name } için ${ d.was } adet var.` ) + rows( [ d.product ], productRow ),
	which: d => d.options
		? say( 'Hangi seçenek?' ) + rows( d.options, o => choice( o.id, '', o.name, d.name, 'stock' in o ? pieces( o.stock ) : money( o.price ) ) )
		: say( 'Hangi ürün?' ) + rows( d.products, p => choice( p.id, picture( p.image ), p.name, p.price === null ? '' : money( p.price ), pieces( p.stock ) ) ),
	link( d ) {
		if ( ! boot.links ) return say( 'Mağazan açılınca' ) + note( 'Ödeme linki mağazan satışa açılınca çalışır.' ) + ( boot.note?.to ? group( [ row( { to: boot.note.to }, 'clock', boot.note.text ) ] ) : '' );
		const total = d.lines.reduce( ( sum, l ) => sum + l.price, 0 );
		return say( 'Link hazır' ) + ( d.open ? '' : note( 'Mağazan kapalı, link mağaza açılınca çalışır.' ) ) + rows( d.lines, l => `<div class="item">${ picture( l.image ) }<span class="grow"><b>${ esc( l.name ) }</b><small>${ money( l.price ) }</small></span></div>` )
			+ `<div class="bl-ok one">${ tap( { act: 'send', cls: 'primary' }, icon( 'share', 19 ) + 'Linki gönder · ' + esc( money( total ) ) ) }</div>`;
	},

	price: d => d.same ? say( `Fiyat zaten ${ money( d.to ) }` ) + rows( [ d.product ], productRow )
		: say( `${ money( d.to ) } yapayım mı?` ) + card( picture( d.product.image ), d.product.name, d.off ? 'İndirimli fiyat' : 'Fiyat', lira( d.from ), money( d.to ), Math.abs( d.jump ) >= 50 ? `Fiyat %${ Math.abs( d.jump ) } ${ d.jump > 0 ? 'artıyor' : 'düşüyor' }. Rakamı kontrol et.` : d.lost ? 'İndirim kalkar, ürün bu fiyattan satılır.' : '' ),
	stock: d => d.same ? say( `Stok zaten ${ pieces( d.to ) }` ) + rows( [ d.product ], productRow )
		: say( `Stoğu ${ d.to } yapayım mı?` ) + card( picture( d.product.image ), d.product.name, d.option ? d.option + ' · Stok' : 'Stok', d.from === null ? 'Sayılmıyor' : String( d.from ), pieces( d.to ) ),
	visible: d => d.same ? say( d.to ? 'Ürün zaten yayında' : 'Ürün zaten taslakta' ) + rows( [ d.product ], productRow )
		: say( d.to ? 'Yayına alayım mı?' : 'Taslağa alayım mı?' ) + card( picture( d.product.image ), d.product.name, 'Görünürlük', d.to ? 'Taslak' : 'Yayında', d.to ? 'Yayında' : 'Taslak', d.to ? '' : 'Mağazada görünmez, silinmez.' ),
	coupon: d => say( `${ worth( d ) } kupon açayım mı?` ) + card( badge( 'tag' ), d.plan.set.code, 'Bütün mağaza · Alt sınır yok', '', worth( d ), d.plan.set.kind === 'percent' && d.value >= 40 ? 'Yüksek bir indirim. Oranı kontrol et.' : '' ),
	shop: d => d.same ? say( d.open ? 'Mağaza zaten açık' : 'Mağaza zaten kapalı' )
		: say( d.open ? 'Mağazayı açayım mı?' : 'Mağazayı kapatayım mı?' ) + card( badge( 'store' ), boot.store, 'Mağaza', d.open ? 'Kapalı' : 'Açık', d.open ? 'Açık' : 'Kapalı', d.open ? '' : 'Kapalıyken müşteriler sipariş veremez.' ),
};
const worth = d => d.plan.set.kind === 'percent' ? '%' + Number( d.value ).toLocaleString( 'tr-TR' ) : money( d.value );
const did = {
	price: d => `${ d.off ? 'İndirimli fiyat' : 'Fiyat' } ${ money( d.to ) } oldu`, stock: d => `Stok ${ pieces( d.to ) } oldu`, visible: d => d.to ? 'Ürün yayında' : 'Ürün taslakta',
	coupon: d => d.plan.set.code + ' hazır', shop: d => d.open ? 'Mağaza açıldı' : 'Mağaza kapandı',
};
const planned = () => talk.out?.plan && ! talk.out.same && ! talk.done;

function body() {
	const { out, mode } = talk;
	if ( talk.done ) return say( talk.done.say ) + talk.done.html + ( talk.back ? tap( { act: 'undo', cls: 'outline bl-undo' }, icon( 'undo', 18 ) + 'Geri al' ) : '' ) + chips();
	if ( out ) return answers[ out.kind ]( out ) + ( planned() && ! talk.busy ? `<div class="bl-ok">${ tap( { act: 'no', cls: 'outline' }, 'Vazgeç' ) }${ tap( { act: 'yes', cls: 'primary' }, icon( 'check', 19 ) + 'Onayla' ) }</div>` : '' ) + ( talk.busy || planned() || out.kind === 'which' ? '' : chips() );
	if ( talk.miss ) return say( 'Bunu bulamadım' ) + note( 'Satış, sipariş, müşteri, ürün ve stok sorabilir; fiyat, stok, indirim ve kupon işini yaptırabilirsin.' ) + chips();
	return say( mode === 'type' ? 'Ne arıyorsun?' : mode === 'listen' ? 'Seni dinliyorum' : 'Ne yapalım?' ) + samples().map( ( [ name, list ] ) => label( name ) + group( list.map( text => tap( { act: 'say:' + text, cls: 'row' }, `<span class="grow">${ esc( text ) }</span>${ icon( 'next', 16 ) }` ) ), 'plain' ) ).join( '' )
		+ ( Speech ? `<p class="hint">Sesini telefonunun tarayıcısı yazıya çevirir. Codela ses kaydı tutmaz.</p>` : '' );
}
const chips = () => `<div class="bl-next" aria-label="Şunları da sorabilirsin">${ samples().flatMap( ( [ , list ] ) => list ).filter( text => text !== talk.text ).map( text => tap( { act: 'say:' + text, cls: 'chip' }, esc( text ) ) ).join( '' ) }</div>`;

/* ----------------------------------------------------- The bar on top */

const said = () => talk.text ? esc( talk.text ) : `<span class="wait">${ talk.mode === 'listen' ? 'Dinliyorum…' : 'Mikrofona dokun' }</span>`;
function bar() {
	const on = talk.mode === 'listen', mic = Speech ? tap( { act: 'mic', cls: 'bl-mic' + ( on ? ' on' : '' ), extra: { 'aria-label': on ? 'Dinlemeyi durdur' : 'Konuş', 'aria-pressed': String( on ) } }, '<span class="bl-wave" aria-hidden="true"><i></i><i></i><i></i><i></i></span>' + icon( 'mic', 22 ) ) : `<span class="bl-mic">${ icon( 'spark', 22 ) }</span>`;
	const inside = talk.mode === 'type' ? `<input type="text" name="q" value="${ esc( talk.text ) }" placeholder="Brain’e yaz" aria-label="Brain’e yaz" autocomplete="off" autocapitalize="none" spellcheck="false" enterkeyhint="done" maxlength="300">`
		: `<p class="bl-said">${ said() }</p>${ tap( { act: 'type', cls: 'bl-key', extra: { 'aria-label': 'Yazarak sor' } }, icon( 'keyboard', 22 ) ) }`;
	return `<form class="bl-bar" data-mode="${ talk.mode }"><div class="bl-field sf-ui-surface">${ mic }${ inside }</div><button type="button" class="sf-ui-icon-button sf-ui-icon-button--soft" data-act="back" aria-label="Kapat">${ icon( 'x', 22 ) }</button></form>`;
}
const header = () => document.querySelector( '.sf-header' ), place = () => document.querySelector( '[data-brain]' );
/** The words that are heard change by themselves; the bar is drawn again only when its buttons do. */
function paintBar( whole = false ) {
	if ( ! open ) return;
	const now = header().querySelector( '.bl-bar' ), text = now?.querySelector( '.bl-said' );
	if ( whole || ! now || now.dataset.mode !== talk.mode ) header().innerHTML = bar();
	else if ( text ) text.innerHTML = said();
}
function paint() {
	const box = place();
	if ( ! open || ! box ) return;
	box.innerHTML = body();
	readable( box );
	window.scrollTo( 0, 0 );
}

/* ------------------------------------------------------ Hearing, asking */

function quiet() { const old = ear; ear = null; try { old?.abort(); } catch {} }
/** iOS lets the microphone start only inside the tap itself, so the header icon calls this before the page changes. */
function listen( again = false ) {
	quiet();
	if ( ! Speech ) return;
	if ( ! again ) Object.assign( talk, { text: '', pick: 0, out: null, busy: false, miss: false, done: null, back: null } );
	const mine = ear = new Speech();
	let last = '', final = false;
	Object.assign( mine, { lang: 'tr-TR', interimResults: true, continuous: false, maxAlternatives: 1 } );
	mine.onresult = event => {
		if ( ear !== mine ) return;
		const list = [ ...event.results ];
		last = list.map( r => r[ 0 ].transcript.trim() ).join( ' ' ).trim(); final = list.every( r => r.isFinal );
		hear( last, final );
	};
	mine.onerror = ( { error } ) => {
		if ( ear !== mine || [ 'aborted', 'no-speech' ].includes( error ) ) return;
		talk.mode = 'type'; ear = null;
		toast( error === 'not-allowed' || error === 'service-not-allowed' ? 'Mikrofon izni kapalı, yazarak sor' : 'Ses tanıma çalışmadı, yazarak sor', 'alert' );
		paintBar(); if ( ! talk.out ) paint();
	};
	mine.onend = () => {
		if ( ear !== mine ) return;
		ear = null; talk.mode = 'idle';
		if ( last && ! final ) hear( last, true );
		paintBar(); if ( ! talk.text ) paint();
	};
	try { mine.start(); talk.mode = 'listen'; } catch { ear = null; talk.mode = 'idle'; }
}

const yes = /^(onay|evet|tamam|olur)/, no = /^(vazge|hay[ıi]r)/, starts = /^(o|on|ona|e|ev|eve|t|ta|tam|tama|v|va|vaz|vazg|h|ha|hay|hayı|hayi)$/;
function hear( text, done ) {
	const word = text.toLocaleLowerCase( 'tr' ).trim();
	if ( planned() && ! talk.busy && ( yes.test( word ) || no.test( word ) || starts.test( word ) ) ) {
		if ( done && yes.test( word ) ) approve().catch( complain );
		else if ( done && no.test( word ) ) drop();
		return;
	}
	if ( text !== talk.text ) talk.pick = 0;
	Object.assign( talk, { text, busy: ! done && talk.mode !== 'type', done: null, back: null } );
	paintBar();
	clearTimeout( timer );
	timer = setTimeout( ask, done ? 0 : 180 );
}
async function ask() {
	const mine = ++turn, { text } = talk;
	let answer;
	try { answer = text.trim() ? await post( 'brain', { q: text, pick: talk.pick } ) : { kind: 'empty' }; } catch ( error ) { if ( mine === turn ) complain( error ); return; }
	if ( mine !== turn ) return;
	// A word that adds nothing leaves the last answer standing while the sentence goes on.
	if ( answer.kind === 'none' && talk.busy ) return;
	talk.miss = answer.kind === 'none' && text.trim().length > 2;
	talk.out = answers[ answer.kind ] ? answer : null;
	paint();
	// "Onayla" may be said too.
	if ( planned() && ! talk.busy && talk.mode === 'idle' && talk.spoken ) { listen( true ); paintBar(); }
}
function drop() { quiet(); clearTimeout( timer ); ++turn; Object.assign( talk, { mode: talk.mode === 'type' ? 'type' : 'idle', text: '', pick: 0, out: null, busy: false, miss: false, done: null, back: null } ); paintBar( true ); paint(); }

async function approve() {
	const d = talk.out;
	let answer;
	try { answer = await post( 'brain/do', d.plan ); } catch ( error ) {
		// The price or the stock moved while the question stood: the same sentence is asked again.
		if ( error.code !== 'changed' ) throw error;
		complain( error );
		return void await ask();
	}
	quiet(); if ( talk.mode === 'listen' ) talk.mode = 'idle';
	forget( '' );
	talk.done = { say: did[ d.kind ]( d ), html: answer.product ? rows( [ answer.product ], productRow ) : answer.coupon ? step( 'kampanyalar/' + answer.coupon, 'tag', 'Kuponu aç', val( worth( d ) ) ) : '' };
	talk.back = answer.back;
	paintBar(); paint();
}
async function undo() {
	let product;
	try { ( { product } = await post( 'brain/do', talk.back ) ); } catch ( error ) {
		if ( error.code !== 'changed' ) throw error;
		talk.back = null; paint();
		return void toast( 'Arada yeniden değişmiş, geri almadım', 'alert' );
	}
	forget( '' );
	Object.assign( talk, { back: null, done: { say: 'Geri aldım', html: product ? rows( [ product ], productRow ) : note( 'Her şey eskisi gibi.' ) } } );
	paint();
}

document.addEventListener( 'click', event => { if ( event.target.closest( '.ask' ) ) { talk.spoken = !! Speech; Speech ? listen() : drop(); } }, true );

export const brain = { tab: '', back: '', bar,
	view: () => `<div class="bl-aura" aria-hidden="true"></div><div data-brain aria-live="polite">${ body() }</div>`,
	ready( screen ) {
		open = true;
		readable( screen );
		if ( ! hints ) get( 'brain' ).then( data => { hints = data; if ( ! talk.out && ! talk.done ) paint(); } ).catch( () => {} );
		if ( talk.mode === 'type' && ! talk.out ) header().querySelector( 'input' )?.focus( { preventScroll: true } );
	},
	act( _, name, value ) {
		if ( name === 'mic' ) { talk.spoken = true; if ( talk.mode === 'listen' ) { quiet(); talk.mode = 'idle'; } else listen(); paintBar(); if ( ! talk.text ) paint(); return; }
		if ( name === 'type' ) { quiet(); talk.mode = 'type'; talk.spoken = false; talk.busy = false; paintBar(); paint(); const box = header().querySelector( 'input' ); box.focus(); box.setSelectionRange( box.value.length, box.value.length ); return; }
		if ( name === 'say' ) { quiet(); if ( talk.mode === 'listen' ) talk.mode = 'idle'; talk.spoken = false; talk.out = null; hear( value, true ); paintBar( true ); return; }
		if ( name === 'pick' ) { talk.pick = +value; talk.busy = false; return ask(); }
		if ( name === 'no' ) return drop();
		if ( name === 'yes' ) return approve();
		if ( name === 'undo' ) return undo();
		if ( name === 'send' ) return void share( linkTo( talk.out.lines.map( l => [ l.id, 1 ] ) ), 'Ödeme linkin' );
	},
	typed( value ) { talk.spoken = false; hear( value, false ); },
	left() { if ( ! open ) return; open = false; quiet(); clearTimeout( timer ); if ( talk.mode === 'listen' ) talk.mode = 'idle'; },
};
document.addEventListener( 'input', event => { if ( event.target.closest( '.bl-bar' ) ) brain.typed( event.target.value ); } );
document.addEventListener( 'submit', event => { if ( event.target.matches( '.bl-bar' ) ) document.activeElement?.blur?.(); } );
