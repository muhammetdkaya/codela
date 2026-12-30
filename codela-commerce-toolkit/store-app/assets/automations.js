/** The same events, channels and steps as the WordPress canvas. */
import { boot, get, recall, post, remember, forget } from 'codela-panel/api';
import { esc, icon, tap, val, row, toggle, group, hint, title, label, area, field, select, save, main, toast, ghosts } from 'codela-panel/ui';
import { channels, channelAction, topla } from 'codela-panel/topics';
import { template, tune } from 'codela-panel/tune';

const root = 'ayarlar/otomasyon', load = 'settings/automations';
const base = { tab: 'ayarlar', back: root, load, ghost: () => ghosts( 5 ) };
const events = {
	sepet: [ 'Siparişten önce', 'Sepeti hatırlat', 'cart' ],
	'sepet-dondu': [ 'Siparişten önce', 'Kalan sepet satışa dönünce', 'cart' ],
	yeni: [ 'Sipariş', 'Yeni sipariş gelince', 'bag' ],
	bekliyor: [ 'Sipariş', 'Ödeme beklenirken', 'clock' ],
	hazirlaniyor: [ 'Sipariş', 'Sipariş hazırlanırken', 'box' ],
	kargoda: [ 'Sipariş', 'Kargoya verilince', 'truck' ],
	teslim: [ 'Sipariş', 'Teslim edilince', 'check' ],
	iptal: [ 'Sipariş', 'İptal edilince', 'x' ],
	iade: [ 'Sipariş', 'İade edilince', 'undo' ],
	supheli: [ 'Sipariş', 'Şüpheli sipariş gelince', 'shield' ],
	takip: [ 'Kargo ve sonrası', 'Takip numarası yazılınca', 'barcode' ],
	gecikme: [ 'Kargo ve sonrası', 'Gecikeni haber ver', 'alert' ],
	yorum: [ 'Kargo ve sonrası', 'Yorum iste', 'star' ],
	odeme: [ 'Ödeme', 'Ödemeyi hatırlat', 'card' ],
	havale: [ 'Ödeme', 'Havale bildirilince', 'bank' ],
	onay: [ 'Ödeme', 'Havale onaylanınca', 'bank' ],
	teklif: [ 'Ödeme', 'Teklif istenince', 'tag' ],
	mesaj: [ 'Mesajlar', 'Müşteri sana yazınca', 'inbox' ],
	cevap: [ 'Mesajlar', 'Sen cevap yazınca', 'message' ],
	azaldi: [ 'Stok', 'Stok azalınca', 'box' ],
	bitti: [ 'Stok', 'Stok bitince', 'alert' ],
};
const ways = { email: [ 'E-posta', 'mail' ], sms: [ 'SMS', 'sms' ], whatsapp: [ 'WhatsApp', 'message' ] };
const kinds = {
	bekle: [ 'Bekle', 'clock', 'Sonraki adım biraz sonra olsun' ], musteri: [ 'Müşteriye yaz', 'people', 'E-posta, SMS ya da WhatsApp' ], sana: [ 'Bana haber ver', 'bell', 'E-posta, SMS ya da WhatsApp' ],
	durum: [ 'Siparişin durumunu değiştir', 'refresh', 'Örneğin “Hazırlanıyor” yap' ], not: [ 'Siparişe not ekle', 'edit', 'Yalnız sen görürsün' ], servis: [ 'Başka programa gönder', 'send', 'Muhasebe, depo ya da kendi yazılımın' ],
};
const detail = key => root + '/' + ( key === 'yeni' ? 'yeni-siparis' : key );
const keyOf = p => p.slug === 'yeni-siparis' ? 'yeni' : p.slug;
const copy = ( sign, name, sub = '' ) => '<i>' + icon( sign, 22 ) + '</i><span class="grow"><b>' + esc( name ) + '</b>' + ( sub ? '<small>' + esc( sub ) + '</small>' : '' ) + '</span>';
const tile = ( ...words ) => '<div class="mod on">' + copy( ...words ) + '</div>';
const arrow = '<div class="akis-ok" aria-hidden="true"></div>';
const expanded = new Set();
const fold = ( name, glyph, content, count = '' ) => '<details class="v7fold" data-fold="' + esc( name ) + '"' + ( expanded.has( name ) ? ' open' : '' ) + '><summary>' + icon( glyph, 21 ) + '<span class="grow">' + esc( name ) + '</span><span class="cnt7">' + count + '</span>' + icon( 'next', 16 ) + '</summary>' + content + '</details>';
const grouped = ( data, existing, line ) => {
	const keys = Object.keys( events ).filter( k => data.flows[ k ]?.exists === existing );
	return [ ...new Set( keys.map( k => events[ k ][ 0 ] ) ) ].map( g => {
		const members = keys.filter( k => events[ k ][ 0 ] === g );
		const body = group( members.map( k => line( k, data.flows[ k ] ) ) );
		return existing ? fold( g, events[ members[ 0 ] ][ 2 ], body, members.length ) : label( g ) + body;
	} ).join( '' );
};
const update = async ( data, key, op, fields, message, next = 'stay' ) => {
	const fresh = await post( load, { key, op, revision: data.revision, ...fields } );
	for ( const path of [ 'modules', 'settings', 'history', 'home', 'links' ] ) forget( path );
	remember( load, fresh );
	forget( 'settings/templates' );
	if ( fresh.flows[ key ].module ) forget( 'modules/' + fresh.flows[ key ].module );
	if ( op === 'power' && fresh.flows[ key ].module === 'helpdesk' ) {
		const line = document.querySelector( '#drawer [data-to=mesajlar]' );
		if ( line ) line.hidden = ! fresh.flows[ key ].active;
	}
	if ( message ) toast( message );
	return next;
};
const list = { ...base, back: 'ayarlar/ozellikler', load: [ load, 'modules' ],
	ready( screen ) {
		screen.querySelectorAll( '[data-fold]' ).forEach( box => box.addEventListener( 'toggle', () => {
			if ( box.isConnected ) expanded[ box.open ? 'add' : 'delete' ]( box.dataset.fold );
		} ) );
	},
	async act( ...args ) {
		const answer = await channelAction( ...args );
		if ( answer ) await get( load );
		return answer;
	},
	view: data => title( 'Otomasyonlar' ) + fold( 'Mesajlar ve gönderim yolları', 'message', channels( data ) ) + grouped( data[ load ], true, ( k, f ) => {
		const types = f.steps.map( s => s.kind );
		const sub = [ types.includes( 'musteri' ) && 'Müşteriye', types.includes( 'sana' ) && 'Sana' ].filter( Boolean ).join( ' ve ' ) || ( types.length ? types.length + ' adım' : 'Adım yok' );
		const signs = f.steps.flatMap( s => s.ways ? Object.keys( ways ).filter( w => s.ways[ w ] ).map( w => ways[ w ][ 1 ] ) : [ kinds[ s.kind ]?.[ 1 ] || 'flow' ] );
		const badges = signs.length ? '<span class="yollar" aria-hidden="true">' + signs.slice( 0, 4 ).map( n => '<u>' + icon( n, 15 ) + '</u>' ).join( '' ) + '</span>' : val( 'Sessiz' );
		return tap( { to: detail( k ), cls: 'mod' + ( f.on ? ' on' : '' ) }, copy( events[ k ][ 2 ], events[ k ][ 1 ], sub ) + ( f.on ? badges : val( 'Kapalı' ) ) + icon( 'next', 16 ) );
	} ) + main( { to: root + '/yeni' }, 'plus', 'Yeni otomasyon' ),
};
const create = { ...base,
	view: data => title( 'Ne olunca?', 'Birini seç, sonra ne yapılacağını söyle.' ) + grouped( data, false, k => tap( { act: 'choose:' + k, cls: 'mod on' }, copy( events[ k ][ 2 ], events[ k ][ 1 ] ) + icon( 'next', 16 ) ) ) + hint( 'Diğerleri zaten listende.' ),
	act: ( data, name, key ) => name === 'choose' && update( data, key, 'new', {}, '', 'replace:' + detail( key ) ),
};
const duration = n => n % 60 ? n + ' dakika' : n % 1440 ? n / 60 + ' saat' : n / 1440 + ' gün';
function card( data, key, s, i ) {
	const flow = data.flows[ key ], [ name, sign ] = kinds[ s.kind ] || [ 'Akış adımı', 'flow' ];
	const remove = s.native || flow.locked || s.kind === 'bekle' && flow.tail !== s.id ? '' : tap( { act: 'remove:' + i, cls: 'akis-sil', extra: { 'aria-label': name + ' adımını kaldır' } }, icon( 'x', 18 ) );
	const settings = 'ayarlar/a/' + flow.module;
	if ( flow.locked ) return group( [ tile( sign, name ) ], 'akis-kutu' );
	if ( s.kind === 'bekle' ) return group( [ tap( { ...( s.native ? { to: settings } : { act: 'delay:' + i } ), cls: 'mod on' }, copy( sign, duration( s.minutes ) + ' bekle', 'Değiştirmek için dokun' ) ) + remove ], 'akis-kutu' );
	if ( ! s.ways ) return group( [ tile( sign, name, { durum: 'Hazırlanıyor', not: 'Otomasyon yazdı', servis: 'Adresini yaz' }[ s.kind ] ) + remove ], 'akis-kutu' );
	if ( s.native && s.template ) return group( [ tile( sign, name ) ], 'akis-kutu' ) + editor( 'template', s.template );
	const to = s.native && ! flow.own && ! Object.keys( flow.messages || {} ).length && flow.module && ! [ 'helpdesk', 'fraud' ].includes( flow.module ) ? settings : '';
	return group( [ tile( sign, name ) + remove, ...Object.entries( ways ).map( ( [ way, [ text, glyph ] ] ) => {
		if ( ! data.connected.includes( way ) && ( way === 'whatsapp' || ! s.native && way === 'sms' ) ) return row( { to: way === 'sms' ? 'ayarlar/baglantilar/netgsm' : 'ayarlar/a/whatsapp' }, glyph, text, val( 'Bağla' ) );
		return Object.hasOwn( s.ways, way ) && toggle( 'channel:' + i + ':' + way, glyph, text, s.ways[ way ] );
	} ), to && row( { to }, 'edit', 'Ayarları düzenle' ) ], 'akis-kutu' ) +
		( ! s.native && s.id ? '<form data-form="step-' + esc( s.id ) + '" data-step-id="' + esc( s.id ) + '">' + group( [ area( 'text', 'Mesaj', s.text, { maxlength: 500, required: true } ) ] ) + inlineSave( 'Mesajı kaydet' ) + '</form>' : '' );
}
const inlineSave = text => save( text ).replace( 'cta fixed', 'cta' );
const editor = ( kind, slug ) => '<div data-editor="' + kind + '" data-slug="' + esc( slug ) + '">' + ghosts( 2 ) + '</div>';
const endpoint = box => box.dataset.editor === 'template' ? 'settings/templates' : 'modules/' + box.dataset.slug;
const editors = { tune, template };
function mount( box, payload ) {
	const { editor: kind, slug } = box.dataset, page = editors[ kind ];
	box.innerHTML = kind === 'template' ? page.view( payload, { slug } ) : topla( page.view( payload, { slug } ), slug );
	box.querySelector( '.title' )?.remove();
	box.querySelector( '[data-to^="ayarlar/sablonlar/"]' )?.closest( '.group' )?.remove();
	const form = box.querySelector( 'form' );
	if ( form ) {
		form.querySelector( '.cta' ).classList.remove( 'fixed' );
		form.querySelector( '[type=submit]' ).textContent = kind === 'template' ? 'Mesajı kaydet' : 'Ayarları kaydet';
		page.ready( box );
	}
}
const flow = { ...base,
	view( data, p ) {
		const key = keyOf( p ), f = data.flows[ key ], e = events[ key ];
		if ( ! e || ! f?.exists ) return title( 'Otomasyon bulunamadı' );
		const heading = e[ 1 ];
		if ( ! f.on && ! f.locked ) return title( heading ) + '<div class="cta open">' + tap( { act: 'power', cls: 'primary' }, icon( 'plus', 19 ) + 'Aç' ) + '</div>';
		const both = data.both && [ 'kargoda', 'takip' ].includes( key );
		return title( heading ) + ( both ? hint( 'Kargoya verildi ve kargo takip mesajları birlikte açık. Müşteriye iki mesaj gidebilir.' ) : '' ) + '<div class="akis">' +
			( f.own && ! f.locked ? editor( 'tune', f.module ) : '' ) +
			f.steps.map( ( s, i ) => s.native && f.own && ! f.locked && s.kind === 'bekle' ? '' : arrow + card( data, key, s, i ) ).join( '' ) +
			( ! f.locked && Object.keys( f.messages || {} ).length ? ( key === 'gecikme' ? label( 'Bana da haber ver' ) : '' ) + messageForm( Object.entries( f.messages ), true ) : '' ) +
			( f.locked ? hint( 'Bu akış yalnızca kanvasta düzenlenebilir.' ) : fold( 'Adım ekle', 'plus', choices( p ) ) + '<button type="button" class="quiet danger" data-act="power">Otomasyonu kapat</button>' ) + '</div>';
	},
	async ready( screen ) {
		await Promise.all( [ ...screen.querySelectorAll( '[data-editor]' ) ].map( async box => {
			const path = endpoint( box ), payload = recall( path ) || await get( path );
			if ( box.isConnected ) mount( box, payload );
		} ) );
	},
	async submit( data, answers, form, p ) {
		const box = form.closest( '[data-editor]' ), key = keyOf( p );
		if ( box ) {
			const { editor: kind, slug } = box.dataset;
			await editors[ kind ].submit( recall( endpoint( box ) ), answers, form, { slug } );
			if ( kind === 'template' && data.flows[ key ].own ) forget( 'modules/' + data.flows[ key ].module );
			await get( load );
		} else if ( form.dataset.stepId ) {
			await update( data, key, 'text', { step: form.dataset.stepId, text: answers.text }, 'Kaydedildi' );
		} else {
			await update( data, key, 'messages', { fields: answers }, 'Kaydedildi' );
		}
		// Mount synchronously on redraw so drafts in the other forms can be restored.
		const sources = [ ...form.closest( '.akis' ).querySelectorAll( '[data-editor]' ) ].map( endpoint );
		await Promise.all( sources.filter( path => ! recall( path ) ).map( path => get( path ) ) );
		return 'stay';
	},
	act( data, op, value, screen, p ) {
		const key = keyOf( p ), f = data.flows[ key ];
		if ( [ 'add', 'remove', 'power', 'channel', 'delay' ].includes( op ) && screen.querySelector( 'form[data-dirty]' ) ) {
			toast( 'Önce değişikliklerini kaydet.' );
			return;
		}
		if ( op === 'add' ) return update( data, key, op, { kind: value }, 'Adım eklendi' );
		if ( op === 'mail' || op === 'test' ) return tune.act( recall( 'modules/' + f.module ), op );
		if ( op === 'power' ) return update( data, key, op, { on: ! f.on }, f.on ? 'Otomasyon kapalı' : 'Otomasyon açık' );
		const [ i, way ] = value.split( ':' ), s = f.steps[ i ];
		if ( ! s ) return;
		if ( op === 'channel' ) {
			if ( ! s.native && ! s.text ) {
				screen.querySelector( '[data-step-id="' + CSS.escape( s.id ) + '"] textarea' )?.focus();
				return toast( 'Önce mesajı yazıp kaydet.' );
			}
			const on = ! s.ways[ way ];
			return update( data, key, op, { way, step: s.id, on }, ways[ way ][ 0 ] + ( on ? ' gidecek' : ' gitmeyecek' ) );
		}
		return update( data, key, op, { step: s.id }, op === 'remove' ? 'Adım kaldırıldı' : '' );
	},
};
const child = { ...base, back: p => detail( keyOf( p ) ) };
const choices = p => group( Object.entries( kinds ).filter( ( [ k ] ) =>
		( k !== 'servis' || boot.admin ) && ( ! [ 'durum', 'not' ].includes( k ) || [ 'yeni', 'bekliyor', 'hazirlaniyor', 'kargoda', 'teslim', 'iptal', 'iade' ].includes( keyOf( p ) ) )
	).map( ( [ k, [ n, i, sub ] ] ) => tap( { act: 'add:' + k, cls: 'mod on' }, copy( i, n, sub ) + icon( 'plus', 18 ) ) ) );
const add = { ...child,
	view: ( data, p ) => title( 'Ne yapılsın?' ) + choices( p ),
	act: ( data, op, kind, screen, p ) => update( data, keyOf( p ), op, { kind }, 'Adım eklendi', 'back' ),
};
const edit = { ...child,
	view( data, p ) {
		const key = keyOf( p ), s = data.flows[ key ]?.steps[ p.id ];
		if ( ! s?.id || ! s.ways ) return title( 'Otomasyon bulunamadı' );
		return title( 'Yazısı', events[ key ][ 1 ] ) + '<form data-form="yazi">' + group( [ area( 'text', 'Mesaj', s.text, { maxlength: 500, required: true } ) ] ) + save() + '</form>';
	},
	submit: ( data, answers, form, p ) => update( data, keyOf( p ), 'text', { step: data.flows[ keyOf( p ) ].steps[ p.id ].id, text: answers.text }, 'Kaydedildi', 'back' ),
};
const messageForm = ( entries, inline = false ) => '<form data-form="messages">' + group( entries.map( ( [ k, v ] ) => {
			if ( k.startsWith( 'notify_admin_' ) ) return select( k, ways[ k.slice( 13 ) ][ 0 ], +v, [ [ 0, 'Kapalı' ], [ 1, 'Açık' ] ] );
			if ( k === 'admin_email' ) return field( k, 'E-posta adresi', v, { type: 'email' } );
			if ( k.includes( 'subject' ) ) return field( k, 'E-posta konusu', v );
			return area( k, k.includes( 'whatsapp' ) ? 'WhatsApp' : k.includes( 'sms' ) ? 'SMS' : 'E-posta', v );
		} ) ) + ( inline ? inlineSave( 'Mesajı kaydet' ) : save() ) + '</form>';
const notification = { ...base, back: p => detail( keyOf( p ) ),
	view( data, p ) {
		const key = keyOf( p ), entries = Object.entries( data.flows[ key ]?.messages || {} );
		if ( ! entries.length ) return title( 'Bulunamadı' );
		return title( key === 'gecikme' ? 'Bana da haber ver' : 'Yazısı', events[ key ][ 1 ] ) + messageForm( entries );
	},
	submit: ( d, fields, _, p ) => update( d, keyOf( p ), 'messages', { fields }, 'Kaydedildi', 'back' ),
};
const redirect = { view: () => ghosts( 3 ), ready: () => 'replace:' + root };
export const automations = [
	[ root + '/:slug/bildirim', notification ], [ root, list ], [ root + '/yeni', create ], [ root + '/:slug', flow ], [ root + '/:slug/ekle', add ], [ root + '/:slug/yazi/:id', edit ],
	[ 'ayarlar/sablonlar', redirect ], [ 'ayarlar/sablonlar/:slug', { ...template, back: root } ],
];
