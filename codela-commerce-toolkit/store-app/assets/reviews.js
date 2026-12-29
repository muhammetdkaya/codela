/** Yorumlar: what buyers wrote, and the shop's answer under it. */
import { boot, post, remember, forget } from 'codela-panel/api';
import { esc, icon, when, picture, tap, row, group, title, blank, ghosts, toast } from 'codela-panel/ui';

const stars = n => n ? `<span class="stars" role="img" aria-label="${ n } yıldız">${ '★'.repeat( n ) }<i>${ '★'.repeat( 5 - n ) }</i></span>` : '';
const path = id => 'reviews/' + id;
const line = named => r => tap( { to: 'urunler/yorum/' + r.id, cls: 'item' + ( r.waiting ? '' : ' read' ) }, `${ named ? picture( r.product?.image ) : '' }<span class="grow"><b>${ esc( r.name || 'Bir müşteri' ) }</b><small>${ stars( r.stars ) }${ named && r.product ? ' ' + esc( r.product.name ) : '' }</small></span><span class="end"><small>${ esc( when( r.at ) ) }${ r.waiting ? '<i class="new"></i><span class="sr">Onay bekliyor</span>' : '' }</small></span>` );
const list = ( data, text ) => `<div data-list>${ data.rows.map( line( ! data.rows.every( r => r.product?.id === data.rows[ 0 ].product?.id ) ) ).join( '' ) || blank( 'star', text ) }</div>` + ( data.more ? '<button type="button" class="quiet" data-act="more">Daha fazla</button>' : '' );

export const reviews = { root: true, tab: 'urunler', back: 'urunler', load: ( _, filter ) => `reviews?filter=${ filter }`, ghost: () => title( 'Yorumlar' ) + ghosts( 5 ), rows: line( true ),
	view: ( data, _, filter ) => ( filter === 'hold' ? title( 'Yeni yorumlar', 'Ürünler' ) : title( 'Yorumlar' ) ) + list( data, filter === 'hold' ? 'Onay bekleyen yorum yok.' : 'Müşterilerin yorum yazınca burada görünür.' ),
	menu: filter => [ [ 'all', 'Hepsi' ], [ 'hold', 'Onay bekleyen' ] ].map( ( [ key, name ] ) => ( { act: `filter:${ key }`, name, on: key === filter } ) ),
};
export const productReviews = { tab: 'urunler', back: p => 'urunler/' + p.id, load: p => `reviews?product=${ p.id }`, ghost: () => title( 'Yorumlar' ) + ghosts( 4 ), rows: line( false ),
	view: data => title( 'Yorumlar', data.rows[ 0 ]?.product?.name || '' ) + list( data, 'Bu ürüne henüz yorum yazılmadı.' ),
};

function kept( r, message ) {
	for ( const key of [ 'reviews?', 'home', 'notices', 'products/' ] ) forget( key );
	remember( path( r.id ), r );
	toast( message );
	return 'stay';
}
const act = ( r, what, message, more ) => post( path( r.id ), { do: what, ...more } ).then( fresh => kept( fresh, message ) );

export const review = { tab: 'urunler', back: 'urunler/yorumlar', live: true, end: true, load: p => path( p.id ), ghost: () => ghosts( 4 ),
	view( r ) {
		const say = ( text, at, mine ) => `<div class="bubble${ mine ? ' mine' : '' }"><span class="sr">${ mine ? 'Sen' : esc( r.name ) }: </span>${ esc( text ) || '<i>Yazı yok, yalnız yıldız.</i>' }<small>${ esc( when( at, true ) ) }</small></div>`;
		return title( r.name || 'Bir müşteri', r.bought ? 'Bu ürünü satın aldı' : 'Satın aldığı görünmüyor' ) + group( [ r.product && ( boot.can.products ? row( { to: 'urunler/' + r.product.id }, 'box', r.product.name, stars( r.stars ) ) : `<div class="row">${ icon( 'box', 21 ) }<span class="grow">${ esc( r.product.name ) }</span>${ stars( r.stars ) }</div>` ) ] ) +
			`<div class="talk" role="log">${ say( r.text, r.at ) }${ r.answers.map( a => say( a.text, a.at, true ) ).join( '' ) }</div>` +
			( r.waiting ? `<section class="group decide"><div>${ icon( 'star', 21 ) }<span><b>Yayınlansın mı?</b><small>${ r.bought ? 'Olumsuz yorum da yayınlanır. Hakaret ve reklam yayınlanmaz.' : 'Ürünü almayanın yorumu yayınlanmamalı.' }</small></span></div><footer class="one">${ tap( { act: 'show', cls: 'primary' }, 'Yayınla' ) }</footer></section>` : '' ) +
			`<form class="compose" data-form="reply"><textarea name="text" rows="1" maxlength="2000" required aria-label="Cevabın" placeholder="${ r.waiting ? 'Cevapla ve yayınla' : 'Cevabın yorumun altında görünür' }"></textarea><button type="submit" aria-label="Gönder">${ icon( 'send', 22 ) }</button></form>`;
	},
	menu: ( _, r ) => [ ! r.waiting && { href: r.view, name: 'Mağazada gör', icon: 'store' }, r.answers.length && { act: 'unreply', name: 'Cevabımı sil', icon: 'trash' }, ! r.waiting && { act: 'hide', name: 'Yayından kaldır', icon: 'hide' } ].filter( Boolean ),
	act: ( r, name ) => ( { show: () => act( r, 'show', 'Yorum yayında' ), hide: () => act( r, 'hide', 'Yayından kalktı' ), unreply: () => act( r, 'unreply', 'Cevabın silindi' ) }[ name ]?.() ?? null ),
	submit: ( r, data ) => act( r, 'reply', 'Cevabın yayında', data ),
};
