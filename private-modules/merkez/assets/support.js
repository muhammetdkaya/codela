/** Destek: the talks between a customer and the Codela team. */
import { boot, post, remember, forget, recall } from 'codela-panel/api';
import { send, types } from 'codela-panel/photo';
import { accessRows, known } from 'codela-merkez/care';
import { esc, icon, when, tap, row, group, area, option, hint, title, blank, ghosts, save, toast } from 'codela-panel/ui';

const topics = { down: 'Mağazam açılmıyor', payment: 'Ödeme alamıyorum', domain: 'Alan adı ya da hosting', other: 'Başka bir şey' };
const about = { down: 'Mağaza açılmıyor', payment: 'Ödeme alınamıyor', domain: 'Alan adı ya da hosting' };
const topic = t => about[ t.topic ] || t.title || 'Destek';
const last = t => t.closed ? 'Çözüldü' : ( t.mine ? 'Sen: ' : '' ) + ( t.photo ? 'Fotoğraf' : t.text );

export const talkRow = t => tap( { to: 'destek/' + t.id, cls: 'item talk-line' + ( t.fresh ? '' : ' read' ) }, `<span class="grow"><b>${ esc( boot.team ? t.shop?.name || t.name : topic( t ) ) }</b><small>${ esc( boot.team ? topic( t ) + ' · ' + last( t ) : last( t ) ) }</small></span><span class="end"><small>${ esc( when( t.at ) ) }${ t.fresh ? `<i class="new"></i><span class="sr">${ boot.team ? 'Cevap bekliyor' : 'Yeni cevap' }</span>` : '' }</small></span>` );

export const talks = { root: true, tab: 'destek', ready: known, load: ( _, filter ) => 'talks?filter=' + filter, ghost: () => title( 'Destek' ) + ghosts( 4 ),
	view( d, _, filter ) {
		const closed = filter === 'closed';
		return title( 'Destek', closed ? 'Çözülenler' : '' ) + ( boot.team || closed ? '' : tap( { to: 'destek/yeni', cls: 'add-line' }, icon( 'plus', 20 ) + '<span>Destek iste</span>' ) )
			+ ( d.rows.map( talkRow ).join( '' ) || blank( 'message', closed ? 'Çözülen bir konuşma yok.' : boot.team ? 'Bekleyen mesaj yok.' : 'Bir şey takılırsa buradan yaz.' ) ) + ( closed ? '' : accessRows() );
	},
	menu: filter => [ [ 'all', 'Açık olanlar' ], [ 'closed', 'Çözülenler' ] ].map( ( [ key, name ] ) => ( { act: 'filter:' + key, name, on: key === filter } ) ),
};

function kept( t, message ) { forget( 'talks?' ); forget( 'home' ); forget( 'shops' ); remember( 'talks/' + t.id, t ); if ( message ) toast( message ); return 'stay'; }

const shot = ( t, name ) => { const url = `${ boot.base }foto/${ t.id }/${ name }/`; return `<a href="${ url }" target="_blank" rel="noopener"><img src="${ url }" alt="Fotoğraf"></a>`; };
export const talk = { tab: 'destek', back: 'destek', live: true, end: true, load: p => 'talks/' + p.id, ghost: () => ghosts( 4 ),
	view( t ) {
		const said = t.messages.map( m => `<div class="bubble${ m.mine ? ' mine' : '' }${ m.photo ? ' shown' : '' }"><span class="sr">${ m.mine ? 'Sen' : boot.team ? esc( t.name ) : 'Codela' }: </span>${ m.photo ? shot( t, m.photo ) : esc( m.text ) }<small>${ esc( when( m.at, true ) ) }</small></div>` ).join( '' );
		return title( topic( t ), boot.team ? t.name : t.closed ? 'Çözüldü' : t.mine ? 'Cevap gelince e-posta alırsın' : '' ) + ( boot.team && t.shop ? group( [ row( { to: 'magaza/' + t.shop.id }, 'store', t.shop.name ) ] ) : '' )
			+ `<div class="talk" role="log">${ said }</div>` + ( ! boot.team && ! t.closed && ! t.mine ? `<div class="solved">${ tap( { act: 'close', cls: 'outline' }, 'Sorun çözüldü' ) }</div>` : '' ) + ( t.closed ? hint( 'Bu konu kapandı. Yazarsan yeniden açılır.' ) : '' )
			+ `<form class="compose"><label class="attach"><span class="sr">Fotoğraf gönder</span>${ icon( 'image', 22 ) }<input type="file" accept="${ types }" multiple data-photos></label><textarea name="text" rows="1" maxlength="3000" required aria-label="Mesajın" placeholder="Mesaj yaz"></textarea><button type="submit" aria-label="Gönder">${ icon( 'send', 22 ) }</button></form>`;
	},
	menu: ( _, t ) => [ t.closed ? { act: 'reopen', name: 'Yeniden aç', icon: 'undo' } : { act: 'close', name: 'Çözüldü', icon: 'check' } ],
	act: ( t, name ) => [ 'close', 'reopen' ].includes( name ) ? post( `talks/${ t.id }/close`, { closed: name === 'close' } ).then( fresh => kept( fresh, name === 'close' ? 'Konu kapandı' : 'Yeniden açıldı' ) ) : null,
	submit: ( t, data ) => post( 'talks/' + t.id, data ).then( fresh => kept( fresh ) ),
	/** The page stands at the last message; photos that open later must not push it away. */
	ready( screen ) {
		const low = () => window.scrollY + innerHeight > document.documentElement.scrollHeight - 420;
		for ( const img of screen.querySelectorAll( '.shown img' ) ) if ( ! img.complete ) img.addEventListener( 'load', () => { if ( low() ) window.scrollTo( 0, 1e6 ); }, { once: true } );
	},
	/** Each photo is a message of its own, five at a time. */
	async files( t, files ) {
		let last = null;
		for ( const file of files.slice( 0, 5 ) ) last = await send( file, false, `talks/${ t.id }/photo` );
		return last && kept( last, files.length > 5 ? 'İlk 5 fotoğraf gönderildi' : '' );
	},
};

/** The customer picks what it is about; the team writes to the store it came from. */
export const ask = { tab: 'destek', back: p => p.id ? 'magaza/' + p.id : 'destek',
	view: () => title( boot.team ? 'Müşteriye yaz' : 'Destek iste' ) + `<form>${ boot.team ? '' : `<div role="radiogroup" aria-label="Konu">${ group( Object.entries( topics ).map( ( [ key, name ], i ) => option( 'topic', key, name, ! i ) ), 'plain' ) }</div>` }
		${ group( [ area( 'text', boot.team ? 'Mesajın' : 'Ne oldu?', '', { required: true, maxlength: 3000, rows: 5, placeholder: 'Bir iki cümle yeter' } ) ] ) }${ save( 'Gönder' ) }</form>`,
	async submit( _, data, __, params ) {
		const mine = recall( 'home' )?.shops || [];
		const made = await post( 'talks', { ...data, shop: Number( params.id ) || ( ! boot.team && mine.length === 1 ? mine[ 0 ].id : 0 ) } );
		kept( made, 'Gönderildi' );
		return 'replace:destek/' + made.id;
	},
};
