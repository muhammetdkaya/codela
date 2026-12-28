/** Ödeme yöntemleri and Kargo ücreti: how customers pay and what delivery costs them. */
import { boot, post, remember, forget } from 'codela-panel/api';
import { esc, icon, tap, val, row, toggle, group, hint, label, title, ghosts, save, field, area, unit, option, typed, toast } from 'codela-panel/ui';

const child = page => ( { tab: 'ayarlar', back: 'ayarlar', ghost: () => ghosts( 4 ), ...page } );
function kept( key, data, message = 'Kaydedildi', next = 'back' ) {
	remember( key, data ); forget( 'settings' );
	toast( message );
	return next;
}

const last = iban => '•••• ' + iban.replace( /\s/g, '' ).slice( -4 );
export const payment = child( { load: () => 'payment',
	view: p => title( 'Ödeme yöntemleri' ) + group( [
		p.wire !== null && toggle( 'turn:wire', 'bank', 'Havale / EFT', p.wire ),
		p.door !== null && toggle( 'turn:door', 'truck', 'Kapıda ödeme', p.door ),
		...p.cards.map( c => row( { to: 'ayarlar/baglantilar/' + c.firm }, 'card', p.cards.length > 1 ? 'Kartla ödeme, ' + c.name : 'Kartla ödeme', val( ! c.on ? 'Kapalı' : c.test ? 'Deneme' : c.name ) ) ),
		! p.cards.length && ! p.others.some( x => x.on ) && row( { to: 'ayarlar/baglantilar' }, 'card', 'Kartla ödeme', val( 'Bağla' ) ),
		...p.others.map( x => row( { href: x.link }, 'card', x.name, val( x.on ? 'Açık' : 'Kapalı' ) ) ),
	] ) + hint( 'Müşterin ödeme sayfasında açık olanlardan seçer.' ) + ( p.wire === null ? '' : label( 'Havale hesapların' ) + group( [
		...p.accounts.map( ( a, n ) => row( { to: 'ayarlar/odeme/hesap/' + n }, 'bank', a.bank || a.name, val( last( a.iban ) ) ) ),
		row( { to: 'ayarlar/odeme/hesap' }, 'plus', 'Hesap ekle' ),
	] ) ),
	act( p, name, method ) {
		if ( name !== 'turn' ) return null;
		// Bank transfer without an account would leave the customer with nowhere to pay.
		if ( method === 'wire' && ! p.wire && ! p.accounts.length ) return 'open:ayarlar/odeme/hesap';
		const words = method === 'wire' ? 'Havale' : 'Kapıda ödeme';
		return post( 'payment/turn', { method, on: ! p[ method ] } ).then( data => kept( 'payment', data, words + ( data[ method ] ? ' açıldı' : ' kapandı' ), 'stay' ) );
	},
} );

export const account = child( { back: 'ayarlar/odeme', load: () => 'payment',
	view( p, { n } ) {
		const a = n === undefined ? { name: '', bank: '', iban: '' } : p.accounts[ +n ];
		if ( ! a ) return title( 'Hesap bulunamadı' );
		return title( n === undefined ? 'Hesap ekle' : a.bank || 'Hesap', 'Havale / EFT' ) + `<form data-form="account">${ group( [ field( 'name', 'Hesap sahibi', a.name, { required: true, maxlength: 100, autocapitalize: 'words' } ), field( 'bank', 'Banka', a.bank, { required: true, maxlength: 60 } ), field( 'iban', 'IBAN', a.iban, { class: 'long', required: true, maxlength: 40, placeholder: 'TR', autocapitalize: 'characters', spellcheck: 'false' } ) ] ) }
			${ hint( 'Havale seçen müşterin bu bilgileri görür.' ) }${ save() }</form>` + ( n === undefined ? '' : group( [ tap( { act: 'remove', cls: 'row danger' }, icon( 'trash', 21 ) + '<span class="grow">Hesabı kaldır</span>' ) ], 'after' ) );
	},
	submit: ( p, data, _, { n } ) => post( 'payment/accounts', { ...data, key: n === undefined ? '' : p.accounts[ +n ].key } ).then( answer => kept( 'payment', answer, answer.wire && ! p.wire ? 'Hesap eklendi, havale açık' : 'Hesap kaydedildi' ) ),
	act: ( p, name, _, __, { n } ) => name === 'remove' ? post( 'payment/accounts', { key: p.accounts[ +n ].key, remove: true } ).then( answer => kept( 'payment', answer, 'Hesap kaldırıldı' ) ) : null,
} );

const modes = [ [ 'threshold', 'Belirli tutardan sonra ücretsiz' ], [ 'fixed', 'Her siparişte aynı ücret' ], [ 'free', 'Hep ücretsiz' ] ];
/** The customer collects the order: on its own page, whatever the fee is. */
const pickupRow = s => group( [ row( { to: 'ayarlar/kargo/teslim' }, 'store', 'Mağazadan teslim', val( s.pickup.on ? 'Açık' : 'Kapalı' ) ) ] );
export const shipping = child( { load: () => 'shipping',
	view: s => s.mode === 'custom' ? title( 'Kargo ücreti' ) + group( [ row( { href: s.link }, 'truck', 'WordPress’te düzenle' ) ] ) + hint( 'Kargon bölgeye, ürüne veya firmaya göre özel kurulmuş. Bozulmasın diye buradan değişmez.' ) + pickupRow( s )
		: title( 'Kargo ücreti', 'Müşterin sepette bunu görür.' ) + `<form data-form="shipping"><div role="radiogroup" aria-label="Kargo ücreti">${ group( modes.map( ( [ key, name ] ) => option( 'mode', key, name, key === ( s.mode === 'none' ? 'threshold' : s.mode ) ) ), 'plain' ) }</div>
			${ group( [ unit( 'fee', 'Kargo ücreti', typed( s.fee ), boot.currency, { placeholder: '79,90' } ), unit( 'limit', 'Ücretsiz sınırı', typed( s.limit ), boot.currency, { placeholder: '1.500' } ) ], 'money' ) }${ save() }</form>` + pickupRow( s ),
	submit: ( _, data ) => post( 'shipping', data ).then( answer => kept( 'shipping', answer ) ),
} );
export const pickup = child( { back: 'ayarlar/kargo', load: () => 'shipping',
	view: ( { pickup: p } ) => title( 'Mağazadan teslim', 'Müşterin ödeme sayfasında bunu seçer, siparişini senden alır.' ) + `<form>${ group( [ area( 'address', 'Nereden alacak?', p.address, { required: true, maxlength: 300, rows: 3 } ), field( 'hours', 'Ne zaman?', p.hours, { maxlength: 120, placeholder: 'Hafta içi 10.00–18.00' } ) ] ) }${ hint( 'Sipariş hazır olunca müşteriye bu adresle haber verirsin.' ) }${ save( p.on ? 'Kaydet' : 'Mağazadan teslimi aç' ) }</form>`
		+ ( p.on ? '<button type="button" class="quiet danger" data-act="off">Mağazadan teslimi kapat</button>' : '' ),
	submit: ( { pickup: p }, data ) => turnPickup( { on: true, ...data }, p.on ? 'Kaydedildi' : 'Mağazadan teslim açıldı' ),
	act: ( _, name ) => name === 'off' ? turnPickup( { on: false }, 'Mağazadan teslim kapandı' ) : null,
} );
const turnPickup = ( data, message ) => post( 'shipping/pickup', data ).then( answer => { boot.pickup = answer.pickup.on; forget( 'modules' ); return kept( 'shipping', answer, message ); } );
