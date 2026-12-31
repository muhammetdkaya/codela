/** Ekip ve yetkiler: who helps, with which duty. What a duty may do is decided by the server (StoreAppTeam). */
import { boot, post, remember, forget } from 'codela-panel/api';
import { esc, icon, tap, val, row, toggle, group, option, hint, label, title, blank, ghosts, field, save, toast } from 'codela-panel/ui';
import { looks, chooseLook } from 'codela-panel/machine';

const duties = [
	[ 'cargo', 'Kargo sorumlusu', 'Siparişleri görür, hazırlar, kargoya verir. Ciroyu ve ayarları görmez.' ],
	[ 'products', 'Ürün sorumlusu', 'Ürün ekler, fiyat ve stok değiştirir. Siparişleri görmez.' ],
	[ 'support', 'Müşteri sorumlusu', 'Mesajları ve yorumları cevaplar. İade onaylamaz, para iade etmez.' ],
	[ 'manager', 'Mağaza yöneticisi', 'Ekip, ödeme yöntemleri ve satıcı bilgileri dışında her şeyi yapar.' ],
];
const offered = boot.service ? [ [ 'manager', 'Site yöneticisi', 'Ekip dışında her şeyi yapar.' ] ] : duties;
const dutyName = key => [ ...offered, ...duties ].find( d => d[ 0 ] === key )?.[ 1 ] || ( boot.service ? 'Site sahibi' : 'Mağaza sahibi' );
const first = name => ( [ ...String( name ).trim() ][ 0 ] || '?' ).toLocaleUpperCase( 'tr' );
const line = p => { const inner = `<i>${ esc( first( p.name ) ) }</i><span class="grow"><b>${ esc( p.name ) }</b><small>${ esc( dutyName( p.duty ) ) }</small></span>${ p.you ? val( 'Sen' ) : p.waiting ? val( 'Davet bekliyor', 'warn' ) : '' }`;
	return p.duty || p.access ? tap( { to: 'ayarlar/ekip/' + p.id, cls: 'who' }, inner + icon( 'next', 16 ) ) : `<div class="who">${ inner }</div>`; };
/** The duties, and what the chosen one means. */
const choose = ( now, pick = offered.some( d => d[ 0 ] === now ) ? now : offered[ 0 ][ 0 ] ) => label( 'Görevi' ) + `<div role="radiogroup" aria-label="Görevi">${ group( offered.map( ( [ key, name ] ) => option( 'duty', key, name, key === pick ) ), 'plain' ) }</div><p class="hint" data-duty>${ esc( offered.find( d => d[ 0 ] === pick )[ 2 ] ) }</p>`;
function explain( screen ) {
	screen.querySelector( 'form' )?.addEventListener( 'change', event => { const duty = offered.find( d => d[ 0 ] === event.target.value ); if ( event.target.name === 'duty' && duty ) screen.querySelector( '[data-duty]' ).textContent = duty[ 2 ]; } );
}
const kept = ( data, message, then = 'back' ) => { forget( 'team' ); remember( 'team', data ); toast( message ); return then; };

const base = { tab: 'ayarlar', load: () => 'team', ghost: () => title( 'Ekip ve yetkiler' ) + ghosts( 3 ) };
export const team = { ...base, back: 'ayarlar',
	view: data => title( 'Ekip ve yetkiler' ) + group( data.rows.map( line ), 'people' ) + hint( 'Herkes kendi hesabıyla girer, yalnız görevini görür.' ) + group( [ row( { to: 'ayarlar/gecmis' }, 'clock', 'Değişiklik geçmişi' ) ] )
		+ ( data.full ? '' : `<div class="cta">${ tap( { to: 'ayarlar/ekip/yeni', cls: 'outline' }, icon( 'plus', 19 ) + 'Kişi ekle' ) }</div>` ),
};
export const invite = { ...base, back: 'ayarlar/ekip',
	view: data => title( 'Kişi ekle', 'E-postasına davet gider, şifresini kendi koyar.' ) + `<form>${ group( [ field( 'name', 'Ad soyad', '', { required: true, maxlength: 60 } ), field( 'email', 'E-posta', '', { type: 'email', required: true, inputmode: 'email', autocapitalize: 'off', maxlength: 100 } ) ] ) }${ choose( 'cargo' ) }`
		+ ( data.on ? save( 'Davet et', 'send' ) : `<div class="cta fixed"><button type="button" class="primary" disabled>Satışa açılınca davet edersin</button></div>` ) + '</form>',
	ready: explain,
	submit: ( _, data ) => post( 'team', data ).then( answer => kept( answer, 'Davet gitti' ) ),
};
export const member = { ...base, back: 'ayarlar/ekip',
	view( data, { id } ) {
		const p = data.rows.find( x => x.id === +id && ( x.duty || x.access ) );
		if ( ! p ) return title( 'Ekip' ) + blank( 'people', 'Bu kişi ekipte değil.' );
		const access = p.access && group( [
			toggle( 'access:panel', 'people', 'Panele girebilsin', p.access.panel ),
			toggle( 'access:technical', 'code', 'Teknik ayarları görsün', p.access.technical ),
		] );
		if ( ! p.duty ) return title( p.name, p.email ) + access;
		return title( p.name, p.email ) + ( access || '' ) + ( p.waiting ? group( [ tap( { act: 'again', cls: 'row' }, icon( 'mail', 21 ) + '<span class="grow">Daveti yeniden gönder</span>' ) ] ) + hint( 'Henüz girmedi. Davetteki adres bir gün geçerlidir.' ) : '' )
			+ `<form>${ choose( p.duty ) }${ save() }</form><button type="button" class="quiet danger" data-act="remove">Ekipten çıkar</button>`;
	},
	ready: explain,
	async act( data, name, value, screen, { id } ) {
		if ( name === 'access' ) {
			const a = data.rows.find( p => p.id === +id ).access;
			if ( value === 'technical' && ! a.panel ) return toast( 'Önce paneli aç.' );
			const next = await post( 'team/' + id + '/access', { ...a, [ value ]: ! a[ value ] } );
			Object.assign( data, next );
			return kept( next, 'Kaydedildi', 'stay' );
		}
		if ( name === 'again' ) return kept( await post( `team/${ id }/again`, {} ), 'Davet yeniden gitti', 'stay' );
		if ( name !== 'remove' ) return null;
		const button = screen.querySelector( '[data-act=remove]' );
		if ( ! button.dataset.sure ) { button.dataset.sure = 1; button.textContent = 'Çıkarmak için bir daha dokun'; return 'none'; }
		return kept( await post( `team/${ id }/remove`, {} ), 'Ekipten çıktı, oturumu kapandı' );
	},
	submit: ( _, { duty }, form, { id } ) => post( 'team/' + id, { duty } ).then( data => kept( data, 'Görevi değişti' ) ),
};

/** What a helper has in place of the settings: the look of the panel and the way out. */
export const me = { root: true, tab: 'hesabim',
	view: () => title( 'Profil ve görünüm' ) + `<div class="group who"><i>${ esc( first( boot.user ) ) }</i><span class="grow"><b>${ esc( boot.user ) }</b><small>${ esc( boot.store ) } · ${ esc( dutyName( boot.duty ) ) }</small></span></div>` + looks()
		+ group( [ boot.technical && row( { to: 'ayarlar/teknik' }, 'code', 'Teknik ayarlar' ), tap( { href: boot.logout, cls: 'row danger' }, icon( 'logout', 21 ) + '<span class="grow">Çıkış yap</span>' ) ] ),
	act: ( _, name, value ) => name === 'theme' ? ( chooseLook( value ), 'stay' ) : null,
};
