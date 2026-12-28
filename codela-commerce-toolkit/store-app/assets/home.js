/** Panel: today's sales, drawn order by order, and what is waiting for the owner. */
import { boot, get, post, forget } from 'codela-panel/api';
import * as own from 'codela-panel/own';
import { welcome } from 'codela-panel/phone';
import { esc, icon, money, tap, title, blank, cover, ghosts, toast } from 'codela-panel/ui';
import { sum, change, hours, readable } from 'codela-panel/chart';
import { others } from 'codela-panel/products';
import { today } from 'codela-panel/history';

function job( item ) {
	const text = {
		guard: () => [ 'shield', 'red', item.count > 1 ? `${ item.count } sipariş incelemende` : 'Şüpheli sipariş incelemende', `#${ item.number } · ${ item.name }`, 'İncele', `siparisler/${ item.id }/inceleme` ],
		ready: () => [ 'truck', '', `${ item.count } sipariş hazırlanacak`, item.orders.map( n => '#' + n ).join( ', ' ), item.count === 1 ? 'Aç' : 'Hazırla', 'siparisler?ready' ],
		reply: () => [ 'inbox', '', `${ item.count } müşteri cevap bekliyor`, item.names.join( ', ' ), 'Cevapla', item.count === 1 ? 'mesajlar/' + item.id : 'mesajlar' ],
		wait: () => [ 'bank', '', `${ item.count } sipariş ödeme bekliyor`, item.orders.map( n => '#' + n ).join( ', ' ), 'Kontrol et', 'siparisler?wait' ],
		review: () => [ 'star', '', `${ item.count } yorum onay bekliyor`, 'Yayınlanınca ürün sayfasında görünür', 'Bak', 'urunler/yorumlar?hold' ],
		etbis: () => [ 'shield', '', 'ETBİS kaydını ekle', 'Satış yapan sitelerin devlet kaydı', 'Bak', 'ayarlar/etbis' ],
		stock: () => [ 'box', item.left > 0 ? '' : 'red', item.left > 0 ? `${ item.name } azaldı` : `${ item.name } tükendi`, item.options.length ? item.options.map( o => o.name + ': ' + ( o.left > 0 ? o.left + ' adet' : 'yok' ) ).join( ', ' ) : item.left > 0 ? item.left + ' adet kaldı' : 'Mağazada satılmıyor', 'Stok yaz', `urunler/${ item.product }/stok` ],
	}[ item.kind ]?.();
	if ( ! text ) return '';
	const [ name, tone, head, sub, label, to ] = text, [ path, filter ] = to.split( '?' );
	return tap( filter ? { act: `open:${ path }:${ filter }`, cls: 'job ' + tone } : { to: path, cls: 'job ' + tone }, `<i>${ icon( name, 22 ) }</i><span class="grow">${ esc( head ) }<small>${ esc( sub ) }</small></span><span>${ label }</span>` );
}

/** What only the owner can decide, with the answer on the card. */
function ask( a, i ) {
	const [ name, head, sub, yes, to ] = {
		return: [ 'undo', a.name + ' iade istiyor', `${ a.goods }, ${ money( a.total ) }`, 'Onayla', 'mesajlar/' + a.id ],
		exchange: [ 'refresh', a.name + ' değişim istiyor', `${ a.goods }, ${ money( a.total ) }`, 'Onayla', 'mesajlar/' + a.id ],
		transfer: [ 'bank', a.name + ' parayı gönderdi', `#${ a.number } · ${ money( a.total ) } hesabına geçti mi?`, 'Evet, geçti', `siparisler/${ a.id }/odeme` ],
	}[ a.kind ];
	return `<section class="group decide"><div>${ icon( name, 21 ) }<span><b>${ esc( head ) }</b><small>${ esc( sub ) }</small></span></div><footer>${ tap( { act: 'yes:' + i, cls: 'primary' }, yes ) }${ tap( { to, cls: 'outline' }, 'İncele' ) }</footer></section>`;
}
async function agree( a ) {
	if ( a.kind === 'transfer' ) await post( 'orders/' + a.id, { do: 'confirm', from: a.from } );
	else await post( 'messages/' + a.id, { to: 'approved', from: a.from, count: a.count } );
	for ( const key of [ 'orders', 'messages', 'home', 'notices', 'reports' ] ) forget( key );
	toast( a.kind === 'transfer' ? 'Ödeme onaylandı, sipariş hazırlanacak' : 'Onayladın' );
	// An approved return goes on in its conversation: the cargo code, then the money.
	if ( a.kind !== 'transfer' ) return 'open:mesajlar/' + a.id;
	await get( 'home' );
	return 'stay';
}

/** Before the first order the page asks for one thing: whatever still keeps the shop from selling. */
function firstDay( { all, live }, shop ) {
	const go = ( target, name, label ) => `<div class="cta">${ tap( { ...target, cls: 'primary' }, icon( name, 19 ) + label ) }</div>`;
	if ( shop && boot.can.publish ) return title( 'Mağazan hazır', 'Örnek ürünlerle dolu. Şimdi kendi ürününü ekle.' ) + cover( shop ) + go( { to: 'urunler/yeni' }, 'plus', 'Ürün ekle' ) + others();
	if ( ! all && boot.can.publish ) return title( 'İlk ürününü ekle', 'Fotoğrafını çek, adını ve fiyatını yaz.' ) + go( { to: 'urunler/yeni' }, 'plus', 'Ürün ekle' ) + others();
	if ( ! all ) return title( 'Henüz ürün yok', 'Ürün eklenince satış başlayabilir.' );
	if ( ! live ) return title( 'Ürünün satışa kapalı', 'Yayına alınca müşterilerin görür.' ) + go( { act: 'open:urunler:draft' }, 'box', 'Ürünlere git' );
	return title( 'Mağazan hazır', 'İlk siparişin gelince satışların burada görünür.' ) + `<div class="cta">${ tap( { href: boot.home, cls: 'outline' }, icon( 'eye', 19 ) + 'Mağazamı gör' ) }</div>`;
}

/** A line from whoever runs the store, leading to its page here or to the owner's account there. */
const note = ( { text, sub, warn, to } ) => tap( { ...( to ? { to } : { href: boot.account } ), cls: 'job note' + ( warn ? ' red' : '' ) }, `<i>${ icon( 'clock', 22 ) }</i><span class="grow">${ esc( text ) }<small>${ esc( sub ) }</small></span>${ icon( 'next', 16 ) }` );

export const home = {
	load: 'home',
	ghost: () => '<div class="ghost-big" aria-hidden="true"></div>' + ghosts( 3 ),
	view( data ) {
		const total = sum( data.today ), before = sum( data.yesterday.filter( o => o[ 0 ] <= data.now ) ), jobs = data.jobs.map( job ).filter( Boolean );
		// What the store's host puts first (a store on its way to its own address) stands in place of its note and the first day.
		const first = own.first?.( data ) || '';
		const top = ( first || ( boot.note ? note( boot.note ) : '' ) ) + ( data.orders
			? tap( { act: 'open:raporlar:gun', cls: 'sales', extra: { 'aria-label': `Bugün ${ data.count } sipariş, ${ money( total ) }. Raporları aç` } }, `<small data-sub>Bugün · ${ data.count } sipariş${ icon( 'next', 14 ) }</small><strong data-total>${ money( total ) }</strong><span data-delta>${ change( total, before ) }</span>` ) + hours( data )
			: first ? '' : firstDay( data.products, data.cover ) ) + ( own.last?.( data ) || '' );
		const asks = ( data.asks || [] ).map( ask ).join( '' );
		if ( ! data.orders && ! jobs.length && ! asks ) return top + welcome();
		return top + ( asks && '<h2>Karar senin</h2>' + asks ) + ( jobs.length || ! asks ? `<h2>Brain önerileri</h2>` + ( jobs.slice( 0, 4 ).join( '' ) || blank( 'check', 'Bekleyen iş yok.' ) ) : '' ) + today( data.did ) + welcome();
	},
	act: ( data, name, value ) => name === 'yes' ? agree( data.asks[ value ] ) : own.act?.( data, name ),
	ready( screen, data ) { readable( screen ); return own.ready?.( screen, data ); },
};
