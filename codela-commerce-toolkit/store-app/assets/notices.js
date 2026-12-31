/** Bildirimler: what happened in the shop. What to do about it is Brain's list on the first page. */
import { boot, post, remember, forget } from 'codela-panel/api';
import { esc, icon, money, when, tap, label, title, blank, ghosts } from 'codela-panel/ui';
import { badge } from 'codela-panel/machine';
import { invite } from 'codela-panel/phone';

const order = r => `#${ r.number } · ${ money( r.total ) }`, talk = r => r.number ? 'Sipariş #' + r.number : 'Mesajlarda';
const kinds = {
	order: r => [ 'bag', `${ r.name || 'Bir müşteri' } sipariş verdi`, order( r ), 'siparisler/' + r.id ],
	transfer: r => [ 'bank', `${ r.name || 'Bir müşteri' } havale bildirdi`, order( r ), 'siparisler/' + r.id ],
	return: r => [ 'undo', `${ r.name || 'Bir müşteri' } iade istiyor`, talk( r ), 'mesajlar/' + r.id ],
	exchange: r => [ 'undo', `${ r.name || 'Bir müşteri' } değişim istiyor`, talk( r ), 'mesajlar/' + r.id ],
	cancellation: r => [ 'x', `${ r.name || 'Bir müşteri' } iptal istiyor`, talk( r ), 'mesajlar/' + r.id ],
	message: r => [ 'message', `${ r.name || 'Bir müşteri' } yazdı`, talk( r ), 'mesajlar/' + r.id ],
	request: r => [ 'inbox', `${ r.name || 'Bir müşteri' } teklif istiyor`, r.text, 'talepler/' + r.id ],
	review: r => [ 'star', `${ r.name || 'Bir müşteri' } ${ r.stars ? r.stars + ' yıldız verdi' : 'yorum yazdı' }`, r.text, 'urunler/yorum/' + r.review ],
};
const day = stamp => { const text = when( stamp ); return /^\d\d:\d\d$/.test( text ) ? 'Bugün' : text.startsWith( 'Dün' ) ? 'Dün' : 'Daha önce'; };

/** Lines new at the first look stay marked while the page is open, also when it is drawn again. */
let since = null;
export const notices = { tab: '', back: '', load: 'notices', ghost: () => title( 'Bildirimler' ) + ghosts( 6 ),
	view( { rows, seen } ) {
		since ??= seen;
		let last = '';
		return title( 'Bildirimler' ) + invite() + ( rows.map( r => {
			const [ name, head, sub, to ] = kinds[ r.kind ]( r ), group = day( r.at ), top = group === last ? '' : label( last = group );
			return top + tap( { to, cls: 'job notice' + ( r.at > since ? ' fresh' : '' ) }, `<i>${ icon( name, 21 ) }</i><span class="grow">${ esc( head ) }<small>${ esc( sub ) }</small></span><time>${ esc( when( r.at ).replace( 'Dün ', '' ) ) }${ r.at > since ? '<i class="new"></i><span class="sr">Yeni</span>' : '' }</time>` );
		} ).join( '' ) || blank( 'bell', boot.service ? 'Teklif isteği gelince burada görünür.' : 'Sipariş, mesaj ve yorum gelince burada görünür.' ) );
	},
	ready( screen, data ) {
		const newest = data.rows[ 0 ]?.at || 0;
		if ( newest <= data.seen ) return;
		return post( 'notices', { at: newest } ).then( ( { fresh } ) => { remember( 'notices', { ...data, seen: newest } ); forget( 'home' ); badge( fresh, 'fresh' ); } );
	},
	/** The page was left: next time only what came after it is new. */
	left() { since = null; },
};
