/** The customer's request and the delivery log. Both stay reachable when the drawer is empty. */
import { post, get, forget } from 'codela-panel/api';
import { esc, money, when, picture, tap, icon, info, stack, group, hint, title, blank, ghosts, unit, save, toast } from 'codela-panel/ui';

const list = ( data, row, none ) => '<div data-list>' + ( data.rows.map( row ).join( '' ) || none ) + '</div>' +
	( data.more ? '<button type="button" class="quiet" data-act="more">Daha fazla</button>' : '' );
const state = t => ( { new: 'Fiyat bekliyor', rejected: 'Vermedin', approved: 'Onaylandı' } )[ t.status ] || money( t.total ) + ' verdin';
const caption = i => i.qty + ' adet · ' + i.name;
const quoteRow = t => tap( { to: 'siparisler/teklif/' + t.id, cls: 'item' },
	picture( t.image ) + '<span class="grow"><b>' + esc( t.name ) + '</b><small>' + esc( t.items.map( caption ).join( ', ' ) ) +
	'</small></span><span class="end"><small class="' + ( t.status === 'new' ? 'amber' : '' ) + '">' + esc( state( t ) ) + '</small></span>' );

const quotes = {
	root: true, tab: 'siparisler', load: () => 'quotes?filter=all', ghost: () => ghosts(), rows: quoteRow,
	view: data => title( 'Teklif isteyenler' ) + list( data, quoteRow, blank( 'doc', 'Teklif isteyen yok.' ) ),
};

async function answer( id, body ) {
	await post( 'quotes/' + id, body );
	forget( 'quotes' );
	toast( body.reject ? 'Teklif kapandı' : 'Teklif gitti' );
	return 'back';
}
const detail = {
	tab: 'siparisler', back: 'siparisler/teklifler', load: p => 'quotes/' + p.id, ghost: () => ghosts(),
	view( t ) {
		const waiting = t.status === 'new';
		return title( t.name, when( t.at, true ) ) +
			group( [ ...t.items.map( i => info( 'box', i.name, i.qty + ' adet' ) ), info( 'call', 'Telefon', t.phone || '—' ), ! waiting && info( 'tag', 'Durumu', state( t ) ) ] ) +
			group( [ t.note && stack( 'message', 'Notu', [ t.note ] ) ] ) +
			( waiting ? '<form data-form="teklif">' + group( [ unit( 'fiyat', 'Toplam fiyatın', '', '₺', { required: true, maxlength: 9 } ) ] ) +
				hint( 'Müşteriye teklif dosyası e-postayla gider.' ) + save( 'Teklifi gönder', 'send' ) +
				'</form><button type="button" class="quiet danger" data-act="ret">Teklif verme</button>' : '' );
	},
	submit: ( t, d ) => answer( t.id, { price: d.fiyat } ),
	act: ( t, name ) => name === 'ret' && answer( t.id, { reject: true } ),
};

const sentRow = t => tap( { cls: 'item', act: t.retry ? 'yine:' + t.id : 'read', extra: { disabled: ! t.retry } },
	'<span class="face">' + icon( t.channel === 'email' ? 'mail' : t.channel, 20 ) + '</span><span class="grow"><b>' + esc( t.name ) +
	'</b><small>' + esc( t.text ) + '</small></span><span class="end"><small class="' + ( t.ok ? '' : 'red' ) + '">' +
	( t.ok ? esc( when( t.at ) ) : 'Gitmedi' ) + '</small></span>' );
const sent = {
	root: true, tab: 'mesajlar', load: ( _, filter ) => 'outbox?filter=' + filter, ghost: () => ghosts(), rows: sentRow,
	view( data, _, filter ) {
		const failed = filter === 'kalan';
		return title( failed ? 'Gitmeyen mesajlar' : 'Gönderilenler', failed ? 'Mesajlar' : '' ) +
			list( data, sentRow, blank( 'check', failed ? 'Gitmeyen mesaj yok.' : 'Gönderilen mesaj yok.' ) );
	},
	menu: filter => [ [ 'all', 'Hepsi' ], [ 'kalan', 'Gitmeyenler' ] ].map( ( [ key, name ] ) => ( { act: 'filter:' + key, name, on: key === filter } ) ),
	async act( data, name, id ) {
		if ( name !== 'yine' ) return;
		const result = await post( 'outbox/' + id, {} );
		forget( 'outbox' );
		Object.assign( data, await get( sent.load( null, data.filter ) ), { page: 1 } );
		toast( result.queued ? 'Gönderim sırasına alındı' : 'Yeniden gönderildi' );
		return 'stay';
	},
};
export const outbox = [ [ 'siparisler/teklifler', quotes ], [ 'siparisler/teklif/:id', detail ], [ 'mesajlar/giden', sent ] ];
