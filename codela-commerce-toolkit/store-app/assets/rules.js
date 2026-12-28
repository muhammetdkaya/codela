/** Kampanyalar › Sepet kuralları: "3 al 2 öde", "2. ürüne %50", "1.500 ₺ üstüne %15". They apply without a code. */
import { boot, post, remember, forget } from 'codela-panel/api';
import { esc, icon, money, tap, val, row, toggle, group, field, unit, select, option, stepper, label, title, blank, ghosts, hint, save, toast } from 'codela-panel/ui';
import { flip } from 'codela-panel/campaigns';

const states = { on: 'Açık', off: 'Kapalı', ended: 'Süresi bitti' };
const day = date => new Intl.DateTimeFormat( 'tr-TR', { timeZone: 'UTC', day: 'numeric', month: 'short' } ).format( new Date( date + 'T12:00:00Z' ) );
const line = ( r, on ) => tap( { to: 'kampanyalar/kurallar/' + r.id, cls: 'item' }, `<span class="grow"><b>${ esc( r.name ) }</b><small>${ esc( [ r.used ? r.used + ' siparişte' : 'Henüz kullanılmadı', r.state === 'on' && r.last && 'Son gün ' + day( r.last ) ].filter( Boolean ).join( ' · ' ) ) }</small></span><span class="end"><small>${ on ? states[ r.state ] : 'Kapalı' }</small></span>` );

export const rules = { tab: 'kampanyalar', back: 'kampanyalar', load: 'rules', ghost: () => title( 'Sepet kuralları' ) + ghosts( 3 ),
	view: d => title( 'Sepet kuralları', 'Müşteri kod yazmaz, sepette kendiliğinden uygulanır.' )
		+ ( ! d.on && d.rows.length && d.offered ? group( [ row( { act: 'begin' }, 'alert', 'Kurallar şimdi kapalı', val( 'Başlat', 'warn' ) ) ] ) : '' )
		+ tap( { to: 'kampanyalar/kurallar/yeni', cls: 'add-line' }, icon( 'plus', 20 ) + '<span>Yeni kural</span>' )
		+ ( d.rows.map( r => line( r, d.on ) ).join( '' ) || blank( 'cart', 'Henüz kuralın yok.' ) )
		+ ( d.rows.length > 1 ? hint( 'Kurallar üst üste binmez. Sepete en çok kazandıran uygulanır.' ) : '' ),
	act: async ( _, name ) => { if ( name !== 'begin' ) return null; remember( 'rules', await post( 'rules/open', {} ) ); forget( 'modules' ); forget( 'coupons' ); toast( 'Kurallar açıldı' ); return 'stay'; },
};

const read = text => parseFloat( String( text ).replace( /\./g, '' ).replace( ',', '.' ) ) || 0;
/** What the customer will read, as it is being written. */
function named( f ) {
	const off = read( f.off.value ), every = +f.every.value || 0, min = read( f.min.value ), value = read( f.value.value );
	if ( f.kind.value === 'items' ) return every > 1 && off ? ( off >= 100 ? `${ every } al ${ every - 1 } öde` : `${ every }. ürüne %${ f.off.value.trim() }` ) : '';
	return min && value ? `${ money( min ) } üstüne ${ f.by.value === 'percent' ? '%' + f.value.value.trim() : money( value ) + ' indirim' }` : '';
}
/** An example in numbers says more than the rule. */
function worth( f ) {
	const off = read( f.off.value ), every = +f.every.value || 0, min = read( f.min.value ), value = read( f.value.value );
	if ( f.kind.value === 'items' ) return every > 1 && off ? `Her ${ every } üründe en ucuzu ${ off >= 100 ? 'bedava' : '%' + f.off.value.trim() + ' indirimli' }. Tanesi ${ money( 100 ) } olan ${ every } ürün ${ money( 100 * every - Math.min( 100, off ) ) } olur.` : '';
	return min && value ? `${ money( min ) } tutan sepet ${ money( f.by.value === 'percent' ? min - min * Math.min( 100, value ) / 100 : min - value ) } olur.` : '';
}
const limits = r => [ r.categories.find( c => c.id === r.category )?.name, r.last && day( r.last ), ! r.sale && 'İndirimliler hariç' ].filter( Boolean ).join( ' · ' );
const form = r => `<form><div class="group say" aria-live="polite"><b data-name></b><small data-worth></small></div>
	<div role="radiogroup" aria-label="Nasıl bir kural?">${ group( [ option( 'kind', 'items', 'Adet kampanyası', r.kind === 'items' ), option( 'kind', 'over', 'Sepet indirimi', r.kind === 'over' ) ], 'plain' ) }</div>
	<div data-part="items">${ group( [ stepper( 'every', 'Kaç üründe bir', r.input.every, { min: 2, max: 12 } ), unit( 'off', 'En ucuzuna indirim', r.input.off, '%' ) ] ) }</div>
	<div data-part="over">${ group( [ unit( 'min', 'Sepet tutarı', r.input.min, boot.currency, { placeholder: '1.500' } ), select( 'by', 'İndirim türü', r.by, [ [ 'percent', 'Yüzde' ], [ 'amount', 'Tutar' ] ] ), unit( 'value', 'İndirim', r.input.value, '%', { placeholder: '15' } ) ] ) }</div>
	<details class="fold"><summary class="row"><span class="grow">Sınırlar</span>${ val( limits( r ) || 'Yok' ) }${ icon( 'down', 16 ) }</summary>
		${ select( 'category', 'Nerede', r.category, [ [ 0, 'Bütün mağaza' ], ...r.categories.map( c => [ c.id, c.name ] ) ] ) }${ field( 'last', 'Son gün', r.last, { type: 'date', min: r.today } ) }${ flip( 'sale', 'İndirimli ürünlerde de geçer', r.sale ) }</details>
	${ save( r.id ? 'Kaydet' : 'Kuralı aç' ) }</form>`;
function follow( screen ) {
	const el = screen.querySelector( 'form' );
	if ( ! el ) return;
	const f = el.elements, look = () => {
		for ( const part of el.querySelectorAll( '[data-part]' ) ) part.hidden = part.dataset.part !== f.kind.value;
		f.value.nextSibling.textContent = f.by.value === 'percent' ? '%' : boot.currency;
		el.querySelector( '[data-name]' ).textContent = named( f ) || 'Rakamları yaz';
		el.querySelector( '[data-worth]' ).textContent = worth( f );
	};
	el.addEventListener( 'input', look );
	el.addEventListener( 'change', look );
	// The stepper's buttons change the number without an event of their own.
	el.addEventListener( 'click', () => setTimeout( look ) );
	look();
}
const path = id => 'rules/' + id, body = data => ( { ...data, category: +data.category, sale: !! data.sale } );
function keep( r, message ) { for ( const key of [ 'rules', 'coupons', 'modules' ] ) forget( key ); remember( path( r.id ), r ); toast( message ); }
const page = { tab: 'kampanyalar', back: 'kampanyalar/kurallar', ghost: () => ghosts( 5 ), ready: follow };

export const newRule = { ...page, load: 'rules/new', view: r => title( 'Yeni kural' ) + form( r ),
	async submit( _, data ) { const made = await post( 'rules', body( data ) ); keep( made, 'Kural açıldı' ); return 'replace:kampanyalar/kurallar'; } };
export const rule = { ...page, load: p => path( p.id ),
	view: r => title( r.name, [ r.used ? r.used + ' siparişte kullanıldı' : 'Henüz kullanılmadı', r.state === 'ended' && 'Süresi bitti' ].filter( Boolean ).join( ' · ' ) )
		+ group( [ toggle( 'on', '', 'Kural açık', r.state !== 'off' ) ], 'plain' ) + '<div class="gap"></div>' + form( r ) + '<button type="button" class="quiet danger" data-act="remove">Kuralı sil</button>',
	async act( r, name, _, screen ) {
		if ( name === 'on' ) { const on = r.state === 'off'; keep( await post( path( r.id ), { on } ), on ? 'Kural açıldı' : 'Kural kapandı' ); return 'stay'; }
		if ( name === 'remove' ) {
			const button = screen.querySelector( '[data-act=remove]' );
			if ( ! button.dataset.sure ) { button.dataset.sure = 1; button.textContent = 'Silmek için bir daha dokun'; return 'none'; }
			await post( path( r.id ) + '/remove', {} );
			for ( const key of [ 'rules', 'coupons' ] ) forget( key );
			toast( 'Kural silindi' );
			return 'back';
		}
	},
	async submit( r, data ) { keep( await post( path( r.id ), body( data ) ), 'Kaydedildi' ); return 'back'; },
};
