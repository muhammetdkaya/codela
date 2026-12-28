/** Kampanyalar: coupon codes, one form for a new one and for one that is there. */
import { boot, post, remember, forget } from 'codela-panel/api';
import { esc, icon, money, tap, val, row, toggle, group, field, unit, select, option, label, title, blank, ghosts, hint, save, toast } from 'codela-panel/ui';

const percent = n => '%' + Number( n ).toLocaleString( 'tr-TR', { maximumFractionDigits: 2 } );
const gives = c => ( { percent: () => percent( c.value ) + ' indirim', amount: () => money( c.value ) + ' indirim', ship: () => 'Ücretsiz kargo' }[ c.kind ] || ( () => 'Özel kupon' ) )();
const states = { on: [ 'Açık', '' ], off: [ 'Kapalı', '' ], ended: [ 'Süresi bitti', '' ], spent: [ 'Tükendi', '' ], stuck: [ 'Çalışmıyor', 'red' ] };
const day = date => new Intl.DateTimeFormat( 'tr-TR', { timeZone: 'UTC', day: 'numeric', month: 'short' } ).format( new Date( date + 'T12:00:00Z' ) );
const code = c => c.code.toLocaleUpperCase( 'en' );

const line = c => {
	const [ text, tone ] = states[ c.state ], more = [ c.min && money( c.min ) + ' üstü', c.state === 'on' && c.last && 'Son gün ' + day( c.last ) ].filter( Boolean );
	return tap( { to: 'kampanyalar/' + c.id, cls: 'item' }, `<span class="grow"><b>${ esc( code( c ) ) }</b><small>${ esc( [ gives( c ), ...more ].join( ' · ' ) ) }</small></span><span class="end"><small class="${ tone }">${ text }${ c.used ? ` · ${ c.used } kez` : '' }</small></span>` );
};

export const campaigns = {
	root: true, load: 'coupons',
	ghost: () => title( 'Kampanyalar' ) + ghosts( 4 ),
	view: d => title( 'Kampanyalar' ) + ( d.rules == null ? '' : group( [ row( { to: 'kampanyalar/kurallar' }, 'cart', 'Sepet kuralları', val( d.rules ? d.rules + ' açık' : '3 al 2 öde' ) ) ] ) + label( 'Kuponlar' ) ) + tap( { to: 'kampanyalar/yeni', cls: 'add-line' }, icon( 'plus', 20 ) + '<span>Yeni kupon</span>' )
		+ `<div data-list>${ d.rows.map( line ).join( '' ) || blank( 'tag', 'Henüz kuponun yok.' ) }</div>` + ( d.more ? '<button type="button" class="quiet" data-act="more">Daha fazla</button>' : '' ),
	rows: line,
};

export const flip = ( name, text, on ) => `<button type="button" class="row" role="switch" aria-checked="${ on }" data-act="flip:${ name }"><span class="grow">${ text }</span><span class="switch"></span></button><input type="hidden" name="${ name }" value="${ on ? 1 : '' }">`;
const limits = c => [ c.special ? 'Özel seçim' : c.categories.find( x => x.id === c.category )?.name, c.min && money( c.min ) + ' üstü', c.last && day( c.last ), c.input.limit && c.input.limit + ' kez' ].filter( Boolean ).join( ' · ' );

function form( c ) {
	const kinds = [ [ 'percent', 'Yüzde' ], [ 'amount', 'Tutar' ], ...( c.delivers || c.kind === 'ship' ? [ [ 'ship', 'Ücretsiz kargo' ] ] : [] ) ];
	const places = [ ...( c.special ? [ [ -1, 'Özel seçim' ] ] : [] ), [ 0, 'Bütün mağaza' ], ...c.categories.map( x => [ x.id, x.name ] ) ];
	return `<form>${ group( [ field( 'code', 'Kod', code( c ), { required: true, minlength: 3, maxlength: 30, placeholder: 'BAHAR20', spellcheck: 'false', autocapitalize: 'characters' } ) ] ) }
		${ label( 'Ne kazandırsın?' ) }<div role="radiogroup" aria-label="Ne kazandırsın?">${ group( [ ...kinds.map( ( [ key, name ] ) => option( 'kind', key, name, c.kind === key ) ), unit( 'value', 'İndirim', c.input.value, '%' ) ], 'plain' ) }</div><p class="hint" data-free hidden></p>
		<details class="fold"><summary class="row"><span class="grow">Sınırlar</span>${ val( limits( c ) || 'Yok' ) }${ icon( 'down', 16 ) }</summary>
			${ unit( 'min', 'En az sepet', c.input.min, boot.currency, { placeholder: 'Yok' } ) }${ select( 'category', 'Nerede', c.category, places ) }
			${ field( 'last', 'Son gün', c.last, { type: 'date', min: c.today } ) }${ field( 'limit', 'En çok kullanım', c.input.limit, { inputmode: 'numeric', placeholder: 'Sınırsız' } ) }
			${ flip( 'once', 'Her müşteri bir kez', c.once ) }${ flip( 'alone', 'Başka kuponla birleşmez', c.alone ) }</details>
		${ save( c.id ? 'Kaydet' : 'Kuponu aç' ) }</form>`;
}

/** The sign beside the amount follows the choice; a coupon without a lower limit says what it can give away. */
function follow( screen ) {
	const el = screen.querySelector( 'form' );
	if ( ! el ) return;
	const value = el.elements.value, box = value.closest( '.field' ), free = el.querySelector( '[data-free]' ), codeBox = el.elements.code;
	const look = () => {
		const kind = el.elements.kind.value, off = parseFloat( value.value.replace( /\./g, '' ).replace( ',', '.' ) ) || 0, min = parseFloat( el.elements.min.value.replace( /\./g, '' ).replace( ',', '.' ) ) || 0;
		box.hidden = kind === 'ship'; value.required = kind !== 'ship';
		value.nextSibling.textContent = kind === 'percent' ? '%' : boot.currency;
		free.hidden = kind !== 'amount' || ! off || min > off;
		free.textContent = `${ money( off ) } ve altındaki sepet bedava olur. İstemezsen Sınırlar’dan en az sepet yaz.`;
	};
	el.addEventListener( 'input', event => {
		if ( event.target === codeBox ) {
			// The code is printed and typed by others: Turkish letters and spaces only make it harder to enter.
			const plain = codeBox.value.replace( /[ıiİ]/g, 'I' ).normalize( 'NFD' ).replace( /[\u0300-\u036f\s]/g, '' ).toUpperCase(), at = codeBox.selectionStart - ( codeBox.value.length - plain.length );
			if ( plain !== codeBox.value ) { codeBox.value = plain; codeBox.setSelectionRange( at, at ); }
		}
		look();
	} );
	el.addEventListener( 'change', look );
	el.addEventListener( 'invalid', event => { const fold = event.target.closest( 'details' ); if ( fold ) fold.open = true; }, true );
	look();
}

const path = id => 'coupons/' + id;
const body = data => ( { ...data, once: !! data.once, alone: !! data.alone } );
function keep( c, message ) { forget( 'coupons' ); remember( path( c.id ), c ); toast( message ); }
const page = { back: 'kampanyalar', tab: 'kampanyalar', ghost: () => ghosts( 5 ), ready: follow };

export const newCoupon = { ...page, load: 'coupons/new', view: c => title( 'Yeni kupon' ) + form( c ),
	async submit( _, data ) { const made = await post( 'coupons', body( data ) ); keep( made, 'Kupon açıldı' ); return 'replace:kampanyalar/' + made.id; } };

export const coupon = { ...page, load: p => path( p.id ),
	view( c ) {
		const note = { ended: 'Süresi bitti', spent: 'Kullanım sınırı doldu' }[ c.state ] || '';
		const head = title( code( c ), [ c.used ? c.used + ' kez kullanıldı' : 'Henüz kullanılmadı', note ].filter( Boolean ).join( ' · ' ) )
			+ ( c.state === 'stuck' ? hint( 'Kargo ayarlarında ücretsiz kargo kapalı. Bu kupon şimdilik bir şey kazandırmaz.' ) : '' )
			+ group( [ toggle( 'on', '', 'Kupon açık', c.state !== 'off' ), tap( { act: 'copy', cls: 'row', extra: { 'data-text': code( c ) } }, `<span class="grow">Kodu kopyala</span>${ icon( 'copy', 19 ) }` ) ], 'plain' );
		if ( ! c.editable ) return head + group( [ row( { href: c.edit }, 'edit', 'WordPress’te düzenle' ) ] );
		return head + '<div class="gap"></div>' + form( c ) + ( c.used ? '' : `<button type="button" class="quiet danger" data-act="remove">Kuponu sil</button>` );
	},
	async act( c, name, _, screen ) {
		if ( name === 'on' ) { const on = c.state === 'off'; keep( await post( path( c.id ), { on } ), on ? 'Kupon açıldı' : 'Kupon kapandı' ); return 'stay'; }
		if ( name === 'remove' ) {
			const button = screen.querySelector( '[data-act=remove]' );
			if ( ! button.dataset.sure ) { button.dataset.sure = 1; button.textContent = 'Silmek için bir daha dokun'; return 'none'; }
			await post( path( c.id ) + '/remove', {} ); forget( 'coupons' ); toast( 'Kupon silindi' ); return 'back';
		}
	},
	async submit( c, data ) { keep( await post( path( c.id ), body( data ) ), 'Kaydedildi' ); return 'back'; },
};
