/** Sepette kalanlar: who left without paying, and a reminder with one tap. */
import { post, remember, forget } from 'codela-panel/api';
import { esc, money, when, picture, tap, val, row, info, group, hint, title, blank, ghosts, main, toast } from 'codela-panel/ui';
import { muteRow, openMail } from 'codela-panel/modules';

const path = id => 'carts/' + id;
const state = c => c.won ? [ 'Siparişe döndü', 'green' ] : c.sent ? [ 'Hatırlatıldı', '' ] : [ 'Bekliyor', 'amber' ];
const line = c => { const [ text, tone ] = state( c ); return tap( { to: 'siparisler/sepet/' + c.id, cls: 'item' }, `${ picture( c.items[ 0 ]?.image ) }<span class="grow"><b>${ esc( c.name || c.email ) }</b><small>${ esc( when( c.at ) ) }</small></span><span class="end">${ money( c.total ) }<small class="${ tone }">${ text }</small></span>` ); };

export const carts = { root: true, tab: 'siparisler', back: 'siparisler', load: ( _, filter ) => 'carts?filter=' + filter, ghost: () => title( 'Sepette kalanlar' ) + ghosts( 5 ), rows: line,
	view: data => title( 'Sepette kalanlar', 'Siparişler' ) + ( data.mute && data.rows.length ? muteRow() : '' ) + `<div data-list>${ data.rows.map( line ).join( '' ) || blank( 'cart', 'Sepetini bırakan olunca burada görünür.' ) }</div>` + ( data.more ? '<button type="button" class="quiet" data-act="more">Daha fazla</button>' : '' ) + ( data.rows.length ? hint( 'Yalnız hatırlatılmasına izin verenler görünür.' ) : '' ),
	act: ( data, name ) => name === 'mail' ? openMail().then( next => { forget( 'carts' ); return next; } ) : null,
};
export const cart = { tab: 'siparisler', back: 'siparisler/sepetler', load: p => path( p.id ), ghost: () => ghosts( 5 ),
	view: c => title( c.name || c.email, when( c.at, true ) ) +
		`<div class="lines">${ c.items.map( i => `<div class="line">${ picture( i.image, 26 ) }<span class="grow"><b>${ esc( i.name || 'Kaldırılan ürün' ) }</b><small>${ i.qty } adet</small></span><span>${ money( i.total ) }</span></div>` ).join( '' ) }</div><dl class="sums"><dt class="total">Toplam</dt><dd class="total">${ money( c.total ) }</dd></dl>` +
		group( [
			c.name && info( 'mail', 'E-posta', c.email ),
			info( 'bell', 'Hatırlatma', c.sent ? ( c.sentAt ? when( c.sentAt, true ) : 'Gönderildi' ) + ( c.sent > 1 ? ` · ${ c.sent } kez` : '' ) : 'Gönderilmedi' ),
			c.coupon && info( 'tag', 'Kuponu', c.coupon ),
			c.order && row( { to: 'siparisler/' + c.order.id }, 'bag', 'Siparişi', val( '#' + c.order.number ) ),
		] ) + ( c.ask ? main( { act: 'remind' }, 'mail', c.sent ? 'Yeniden hatırlat' : 'Hatırlat' ) : '' ) + `<button type="button" class="quiet danger" data-act="remove">Sepeti sil</button>`,
	async act( c, name, _, screen ) {
		if ( name === 'remind' ) { const fresh = await post( path( c.id ) + '/remind', {} ); forget( 'carts' ); remember( path( c.id ), fresh ); toast( 'Hatırlatma gitti' ); return 'stay'; }
		if ( name !== 'remove' ) return null;
		const button = screen.querySelector( '[data-act=remove]' );
		if ( ! button.dataset.sure ) { button.dataset.sure = 1; button.textContent = 'Silmek için bir daha dokun'; return 'none'; }
		await post( path( c.id ) + '/remove', {} ); forget( 'carts' ); toast( 'Sepet silindi' ); return 'back';
	},
};
