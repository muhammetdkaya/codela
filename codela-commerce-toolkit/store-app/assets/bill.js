/** Fatura: what the bill is made out with, and the PDF the buyer finds on the order. */
import { boot, post, upload, remember, forget, PanelError } from 'codela-panel/api';
import { esc, icon, when, val, tap, row, info, stack, group, hint, title, blank, ghosts, main, filer, toast } from 'codela-panel/ui';
import { open } from 'codela-panel/machine';
import * as biller from 'codela-panel/biller';

const path = o => `orders/${ o.id }/bill`;
const number = to => ( { business_id: 'Vergi no', personal_id: 'TC kimlik no' } )[ to.field ];
/** Kept while the page is looked at, so it can be copied; covered again when the phone is put away. */
let seen = {};

function keep( o, page, message ) {
	remember( path( o ), page ); forget( 'orders/' + o.id ); remember( path( o ), page );
	toast( message );
	return 'stay';
}

export const bill = { tab: 'siparisler', back: p => 'siparisler/' + p.id, load: p => `orders/${ p.id }/bill`, ghost: () => title( 'Fatura' ) + ghosts( 4 ),
	view( o ) {
		const to = o.to, firm = to.company || to.firm, whole = seen.id === o.id && seen.value;
		const made = o.biller?.state === 'done', main_one = biller.next( o );
		const copy = [ firm || to.person, to.office && 'Vergi dairesi: ' + to.office, whole && number( to ) + ': ' + whole, ...to.address ].filter( Boolean ).join( '\n' );
		return title( 'Fatura', `#${ o.number } · ${ o.name }` ) + group( [
			firm && info( 'store', 'Firma', firm ),
			! firm && to.person && info( 'people', 'Ad soyad', to.person ),
			to.office && info( 'bank', 'Vergi dairesi', to.office ),
			to.field && ( whole || ! to.key ? info( 'card', number( to ), whole || to.masked ) : row( { act: 'reveal' }, 'card', number( to ), val( to.masked ) ) ),
			to.address.length && stack( 'map', 'Fatura adresi', to.address ),
			copy && tap( { act: 'copy', cls: 'row', extra: { 'data-text': copy } }, icon( 'copy', 21 ) + '<span class="grow">Bilgileri kopyala</span>' ),
		] ) + biller.strip( o ) + ( ! o.on ? group( [ o.offer && row( { to: 'ayarlar/moduller/finance' }, 'receipt', 'Fatura PDF', val( 'Kapalı' ) ) ] )
			: o.file ? group( [
				row( { href: o.file.url }, 'receipt', 'Faturayı indir', val( o.file.at ? when( o.file.at ) : '' ) ),
				// An official invoice is not swapped for another file.
				! made && filer( 'refresh', 'Başka PDF seç', 'application/pdf,.pdf' ),
			] ) + ( made ? '' : `<button type="button" class="quiet danger" data-act="remove">Faturayı sil</button>` ) + ( o.mail ? main( { act: 'send' }, 'mail', 'Müşteriye gönder' ) : '' )
				: made || [ 'making', 'waiting' ].includes( o.biller?.state ) ? '' : group( [ filer( 'receipt', 'Fatura PDF’i ekle', 'application/pdf,.pdf' ), o.join && row( { to: 'ayarlar/baglantilar' }, 'link', 'Fatura programını bağla' ) ] ) + ( o.shown && ! o.biller?.state ? hint( 'Müşterin siparişinde görür ve indirir.' ) : '' ) )
			+ ( o.file ? '' : main_one );
	},
	ready: ( screen, o ) => biller.follow( screen, o ),
	async files( o, list ) {
		if ( ! /\.pdf$/i.test( list[ 0 ].name ) ) throw new PanelError( 'bill_file' );
		return keep( o, await upload( path( o ), 'bill', list[ 0 ], list[ 0 ].name ), 'Fatura eklendi' );
	},
	async act( o, name, _, screen ) {
		if ( name === 'send' ) return keep( o, await post( path( o ) + '/send', {} ), 'Fatura gönderildi' );
		if ( name === 'remove' ) {
			const button = screen.querySelector( '[data-act=remove]' );
			if ( ! button.dataset.sure ) { button.dataset.sure = 1; button.textContent = 'Silmek için bir daha dokun'; return 'none'; }
			return keep( o, await post( path( o ) + '/remove', {} ), 'Fatura silindi' );
		}
		if ( name === 'reveal' ) {
			// The number leaves the server only through the one door that counts and records every look.
			const answer = await fetch( o.reveal, { method: 'POST', credentials: 'same-origin', body: new URLSearchParams( { action: 'codela_reveal_identity', nonce: o.to.key, order_id: o.id, field: o.to.field } ) } ).then( r => r.json() ).catch( () => null );
			if ( ! answer?.success || ! answer.data?.value ) throw new PanelError( 'bill_number' );
			seen = { id: o.id, value: answer.data.value };
			return 'stay';
		}
		return biller.act( o, name );
	},
};
document.addEventListener( 'visibilitychange', () => {
	if ( ! document.hidden || ! seen.id ) return;
	const at = `siparisler/${ seen.id }/fatura`;
	seen = {};
	if ( location.pathname.includes( at ) ) open( at, { replace: true } );
} );
