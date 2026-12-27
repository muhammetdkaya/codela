/** Deneme: how long the trial runs, who sees the shop, and the link that shows it to someone. Only where the store's host offers it (a `note` that leads here). */
import { boot, post, remember } from 'codela-panel/api';
import { row, info, group, hint, title, main, ghosts, toast, label, picture, tap, val, esc, icon } from 'codela-panel/ui';

const kept = answer => { remember( 'link', answer ); boot.note = answer.note; return answer; };
/** The phone's own share sheet; where there is none, or it no longer counts the tap, the link is copied. */
async function hand( url ) {
	if ( navigator.share ) {
		try { return void await navigator.share( { title: boot.store, url } ); } catch ( error ) { if ( error.name === 'AbortError' ) return; }
	}
	try { await navigator.clipboard.writeText( url ); toast( 'Link kopyalandı' ); } catch { toast( 'Link hazır, yeniden dokun' ); }
}

const want = w => tap( { to: 'urunler/' + w.id, cls: 'row' }, picture( w.image ) + `<span class="grow">${ esc( w.name ) }</span>${ val( w.many + ' kişi' ) }${ icon( 'next', 16 ) }` );
export const trial = { tab: '', back: '', load: () => 'link', ghost: () => title( 'Deneme süren' ) + ghosts( 2 ),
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
