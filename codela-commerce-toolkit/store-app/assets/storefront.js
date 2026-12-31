/** Vitrin: what customers see. The logo, the colour and the sections of the pages, edited where they are kept. */
import { turn } from 'codela-panel/modules';
import { boot, post, remember } from 'codela-panel/api';
import { send, types } from 'codela-panel/photo';
import { esc, icon, tap, val, row, picture, toggle, group, hint, label, title, blank, ghosts, save, field, area, select, option, filer, toast } from 'codela-panel/ui';

const load = () => 'storefront', name = boot.service ? 'Görünüm' : 'Vitrin';
const kept = ( data, message = 'Kaydedildi', next = 'back' ) => { remember( 'storefront', data ); toast( message ); return next; };
const pageOf = ( data, id ) => data.pages.find( p => p.id === +id );
const home = data => data.pages.find( p => p.home );

/** What a section is called when it has no title of its own. */
const names = { hero: 'Ana görsel', categories: 'Kategoriler', products: 'Ürünler', promo: 'Tanıtım', story: 'Hikâyen', info: 'Bilgi kartları', contact: 'İletişim' };
const kind = s => names[ s.type ] || s.variant_name || 'Bölüm';
const isHero = s => s.type === 'hero';
const shown = p => p.sections.filter( s => s.enabled ).length + ' bölüm';

export const storefront = { tab: 'ayarlar', back: 'ayarlar',
	act: ( data, name ) => name === 'simple' ? turn( 'store-appearance', ! data.simple, 'Sade hesap sayfası' ).then( () => {
		remember( 'storefront', { ...data, simple: ! data.simple } ); return 'stay';
	} ) : null, load, ghost: () => title( name ) + ghosts( 4 ),
	view( data ) {
		const front = home( data ), others = data.pages.filter( p => ! p.home );
		const toPage = p => p.sections.length ? row( { to: 'vitrin/sayfa/' + p.id + ( p.sections.length === 1 && p.sections[ 0 ].type === 'contact' ? '/0' : '' ) }, p.home ? 'template' : 'list', p.home ? 'Ana sayfa' : p.title, val( shown( p ) ) ) : row( { href: p.edit }, p.home ? 'template' : 'list', p.home ? 'Ana sayfa' : p.title );
		return title( name ) + group( [
			row( { to: 'vitrin/logo' }, 'image', 'Logo', val( data.logo.id ? '' : 'Yazı logo' ) ),
			data.accent && row( { to: 'vitrin/renk' }, 'brush', data.look?.style ? 'Stil ve renk' : 'Vurgu rengi', `<span class="val">${ esc( styles.find( x => x[ 0 ] === data.look?.style )?.[ 1 ] || '' ) } <span class="dot" style="background:${ esc( data.accent ) }"></span></span>` ),
			front && toPage( front ),
			data.look && ! data.look.style && row( { to: 'vitrin/menu' }, 'phone', boot.service ? 'Menü' : 'Menü ve ürünler' ),
			! boot.service && row( { to: 'vitrin/icerik' }, 'doc', 'Sayfa ve yazılar' ),
		] ) + ( others.length ? label( 'Sayfalar' ) + group( others.map( toPage ) ) : '' ) + group( [ data.simple != null && ! boot.service && toggle( 'simple', 'people', 'Hesabım sayfası sade olsun', data.simple ) ] );
	},
};
const child = page => ( { tab: 'vitrin', back: 'vitrin', load, ghost: () => ghosts( 4 ), ...page } );

export const logo = child( {
	view: data => title( 'Logo' ) + group( [ `<div class="logo-box">${ data.logo.url ? `<img src="${ esc( data.logo.url ) }" alt="Logo">` : `<b>${ esc( boot.store ) }</b><small>Yazı logo</small>` }</div>`,
		boot.can.upload && filer( 'image', data.logo.id ? 'Başka logo seç' : 'Logo seç', types ), data.logo.id && tap( { act: 'clear', cls: 'row danger' }, icon( 'trash', 21 ) + '<span class="grow">Logoyu kaldır</span>' ) ] ) + hint( 'Arka planı saydam bir PNG en iyi sonucu verir.' ),
	act: ( _, name ) => name === 'clear' ? post( 'storefront/logo', { id: 0 } ).then( data => kept( data, 'Logo kaldırıldı', 'stay' ) ) : null,
	files: async ( _, [ file ] ) => { const { id } = await send( file, true ); return kept( await post( 'storefront/logo', { id } ), 'Logo değişti', 'stay' ); },
} );

const tones = [ [ '#d6a676', 'Bal' ], [ '#98b2a2', 'Adaçayı' ], [ '#838dad', 'Gece' ] ];
const swatch = color => `<span class="dot" style="background:${ esc( color ) }"></span>`;
const styles = [ [ 'plain', 'Sade', 'Bugünkü görünüm' ], [ 'classic', 'Klasik', 'İnce başlık, sıcak zemin' ], [ 'modern', 'Modern', 'Kalın başlık, beyaz zemin' ] ];
/** A small shop window: what is chosen below is seen here before it is saved. */
const sample = ( data, style, color ) => `<div class="style-shot ${ style }" style="--tone:${ esc( color ) }" aria-hidden="true"><b>${ esc( boot.store ) }</b><div>${ ( boot.service ? [] : data.shots || [] ).map( p => `<span><img src="${ esc( p.image ) }" alt=""><small>${ esc( p.name ) }</small></span>` ).join( '' ) }</div><i>${ boot.service ? 'Teklif al' : 'Sepete ekle' }</i></div>`;
const designs = [ [ 'standard', 'Codela Standart' ], [ 'editorial', 'Editoryal Cam' ] ];
/** The settings of a look that only a shop shows. */
const selling = [ 'account', 'profile', 'gallery', 'downloads', 'thumbs', 'hideout' ];
const fit = l => boot.service ? Object.fromEntries( Object.entries( l ).filter( ( [ key ] ) => ! selling.includes( key ) ) ) : l;
const looks = l => group( [
	'font' in l && select( 'font', 'Yazı tipi', l.font, [ [ 'system', 'Sistem' ], [ 'arial', 'Arial / Helvetica' ] ] ),
	'menu' in l && select( 'menu', 'Menü tasarımı', l.menu, designs ),
	'account' in l && select( 'account', 'Hesabım tasarımı', l.account, designs ),
	'profile' in l && select( 'profile', 'Hesabım sayfası', l.profile, [ [ 'theme', 'Tema' ], [ 'codela', 'Codela' ] ] ),
	'gallery' in l && select( 'gallery', 'Ürün galerisi', l.gallery, [ [ 'theme', 'Tema' ], [ 'swipe', 'Kaydırmalı' ] ] ),
	'footer' in l && area( 'footer', 'Alt bilgi notu', l.footer, { maxlength: 300 } ),
] ) + group( switches.filter( ( [ key ] ) => key in l ).map( ( [ key, name, text ] ) => toggle( 'flick:' + key, name, text, !! l[ key ] ) ) );
export const colour = child( {
	view( data ) {
		const now = data.accent.toLowerCase(), own = ! tones.some( t => t[ 0 ] === now ), style = data.look?.style;
		return title( style ? 'Stil ve renk' : 'Vurgu rengi', style ? '' : 'Düğme ve rozetlerde görünür.' ) + `<form data-form="colour">${ style ? `<div data-sample>${ sample( data, style, now ) }</div>` + label( 'Stil' ) + `<div role="radiogroup" aria-label="Stil">${ group( styles.map( ( [ key, name, sub ] ) => `<label class="row option"><input type="radio" name="style" value="${ key }"${ key === style ? ' checked' : '' }><span class="grow">${ name }<small>${ sub }</small></span><span class="pick"></span></label>` ), 'plain' ) }</div>` + label( 'Vurgu rengi' ) : '' }<div role="radiogroup" aria-label="Vurgu rengi">${ group( [ ...tones.map( ( [ key, name ] ) => option( 'color', key, name, key === now, swatch( key ) ) ),
			`<label class="row option own"><input type="radio" name="color" value="own"${ own ? ' checked' : '' }><input type="color" name="own" value="${ esc( own ? now : '#c8553d' ) }" aria-label="Kendi rengin"><span class="grow">Kendi rengin</span><span class="pick"></span></label>` ] ) }</div>${ style ? looks( fit( data.look ) ) : '' }${ save() }</form>`;
	},
	ready( screen, data ) {
		const form = screen.querySelector( 'form' ), box = form?.querySelector( '[data-sample]' );
		form?.addEventListener( 'input', event => {
			if ( event.target.type === 'color' ) event.target.previousElementSibling.checked = true;
			if ( box ) box.innerHTML = sample( data, form.elements.style.value, form.elements.color.value === 'own' ? form.elements.own.value : form.elements.color.value );
		} );
	},
	async act( d, n, key, screen ) {
		if ( n !== 'flick' ) return;
		const fresh = await post( 'storefront/look', { [ key ]: ! d.look[ key ] } );
		remember( 'storefront', fresh ); d.look = fresh.look;
		screen.querySelector( '[data-act="flick:' + key + '"]' ).setAttribute( 'aria-checked', String( !! d.look[ key ] ) );
		toast( 'Kaydedildi' );
	},
	submit( _, data ) {
		const color = data.color === 'own' ? data.own : data.color;
		return ( data.style ? post( 'storefront/look', { ...data, color } ) : post( 'storefront/accent', { color } ) ).then( answer => kept( answer, data.style ? 'Kaydedildi' : 'Renk değişti' ) );
	},
} );

const switches = [ [ 'glass', 'brush', 'Cam görünüm' ], [ 'downloads', 'download', 'İndirmeler' ], [ 'dock', 'phone', 'Telefonda alt menü' ], [ 'thumbs', 'image', 'Üründe küçük görseller' ], [ 'hideout', 'hide', 'Tükenenleri gizle' ], [ 'nofooter', 'hide', 'Telefonda alt bilgiyi gizle' ] ];
export const look = child( {
	view: ( { look: l } ) => l.style ? '' : title( boot.service ? 'Menü' : 'Menü ve ürünler' ) + '<form>' + looks( fit( l ) ) + save() + '</form>',
	ready: ( _, d ) => d.look.style ? 'replace:vitrin/renk' : null,
	act: colour.act,
	submit: ( _, data ) => post( 'storefront/look', data ).then( answer => kept( answer ) ),
} );

/* ----------------------------------------------- Sections of a page */

let sorting = null;
const gone = title( 'Sayfa bulunamadı' ) + blank( 'question', 'Bu bölüm artık yok.' );
export const sections = child( {
	view( data, { id } ) {
		const p = pageOf( data, id );
		if ( ! p ) return gone;
		if ( sorting && sorting.page !== p.id ) sorting = null;
		const list = sorting ? sorting.ids.map( x => p.sections.find( s => s.id === x ) ) : p.sections;
		// The main picture always opens the page, so nothing moves above it.
		const first = isHero( list[ 0 ] ?? {} ) ? 1 : 0;
		const lines = list.map( ( s, i ) => {
			const name = s.title || kind( s ), text = `<b>${ esc( name ) }</b>${ s.title && ! s.title.includes( kind( s ) ) ? `<small>${ esc( kind( s ) ) }</small>` : '' }`;
			if ( sorting ) return `<div class="duo"><span class="grow">${ text }</span>${ [ [ 'up', 'arrowup', i <= first, 'yukarı' ], [ 'low', 'arrowdown', i < first || i === list.length - 1, 'aşağı' ] ].map( ( [ act, ic, off, way ] ) => `<button type="button" class="move" data-act="${ act }:${ esc( s.id ) }" aria-label="${ esc( name ) }: ${ way } taşı"${ off ? ' disabled' : '' }>${ icon( ic, 20 ) }</button>` ).join( '' ) }</div>`;
			return `<div class="duo${ s.enabled ? '' : ' dim' }">${ tap( { to: `vitrin/sayfa/${ p.id }/${ i }`, cls: 'grow' }, text ) }${ tap( { act: 'show:' + s.id, extra: { role: 'switch', 'aria-checked': String( s.enabled ), 'aria-label': name + ' görünsün' } }, '<span class="switch"></span>' ) }</div>`;
		} );
		return title( p.home ? 'Ana sayfa' : p.title ) + group( lines, 'duos' ) + `<div class="cta pair">${ sorting ? tap( { act: 'sorted', cls: 'primary' }, 'Sırayı kaydet' ) : ( list.length > first + 1 ? tap( { act: 'sort', cls: 'outline' }, 'Sırala' ) : '' ) + tap( { href: p.url, cls: 'outline' }, icon( 'eye', 19 ) + 'Sayfayı gör' ) }</div>`;
	},
	act( data, name, key, _, { id } ) {
		const p = pageOf( data, id );
		if ( name === 'show' ) { const on = ! p.sections.find( s => s.id === key ).enabled; return post( 'storefront/pages/' + id, { section: key, set: { enabled: on } } ).then( answer => kept( answer, on ? 'Sayfada görünüyor' : 'Sayfadan gizlendi', 'stay' ) ); }
		if ( name === 'sort' ) { sorting = { page: p.id, ids: p.sections.map( s => s.id ) }; return 'stay'; }
		if ( name === 'up' || name === 'low' ) { const at = sorting.ids.indexOf( key ), to = at + ( name === 'up' ? -1 : 1 ); [ sorting.ids[ at ], sorting.ids[ to ] ] = [ sorting.ids[ to ], sorting.ids[ at ] ]; return 'stay'; }
		if ( name === 'sorted' ) return post( `storefront/pages/${ id }/order`, { sections: sorting.ids } ).then( answer => { sorting = null; return kept( answer, 'Sıra kaydedildi', 'stay' ); } );
	},
} );

/** The fields a kind of section really shows on the page. */
function sectionFields( s, data ) {
	const pictures = isHero( s ) || s.type === 'promo', limits = [ 4, 8, 12 ];
	return [
		! pictures && field( 'title', 'Başlık', s.title, { maxlength: 100, placeholder: 'İsteğe bağlı' } ),
		! pictures && area( 'description', 'Açıklama', s.description, { maxlength: 300, placeholder: 'İsteğe bağlı' } ),
		s.type === 'products' && select( 'source', 'Hangi ürünler', s.source, [ [ 'new', 'En yeniler' ], [ 'best_sellers', 'Çok satanlar' ] ] ),
		s.type === 'products' && select( 'category_id', 'Kategori', s.category_id, [ [ 0, 'Hepsi' ], ...data.categories.map( c => [ c.id, c.name ] ) ] ),
		s.type === 'products' && select( 'limit', 'Kaç ürün', s.limit, limits.map( n => [ n, n + ' ürün' ] ) ),
	].filter( Boolean );
}
const sectionAt = ( data, { id, n } ) => pageOf( data, id )?.sections[ +n ];
export const section = child( { back: p => 'vitrin/sayfa/' + p.id,
	view( data, params ) {
		const s = sectionAt( data, params );
		if ( ! s ) return gone;
		const items = s.items || [], fields = sectionFields( s, data ), at = `vitrin/sayfa/${ params.id }/${ params.n }/`;
		const list = items.map( ( x, m ) => tap( { to: at + m, cls: 'row' + ( 'image_id' in x ? ' pictured' : '' ) + ( x.enabled ? '' : ' off' ) }, ( 'image_id' in x ? picture( x.image ) : '' ) + `<span class="grow">${ esc( x.title || x.term || 'Başlıksız' ) }</span>${ val( x.enabled ? '' : 'Gizli' ) }${ icon( 'next', 16 ) }` ) );
		return title( s.type === 'products' && s.title ? s.title : kind( s ) ) + group( [ toggle( 'show', 'eye', 'Sayfada göster', s.enabled ) ] ) + ( list.length ? group( list, 'plain' ) : '' ) + ( s.type === 'contact' ? group( [ row( { to: 'ayarlar/magaza' }, 'call', 'Telefon, e-posta, adres' ) ] ) : '' ) + ( fields.length ? `<form data-form="section" class="after">${ group( fields ) }${ save() }</form>` : '' );
	},
	act: ( data, name, _, __, params ) => { const s = sectionAt( data, params ); return name === 'show' ? post( 'storefront/pages/' + params.id, { section: s.id, set: { enabled: ! s.enabled } } ).then( answer => kept( answer, s.enabled ? 'Sayfadan gizlendi' : 'Sayfada görünüyor', 'stay' ) ) : null; },
	submit( data, values, _, params ) {
		for ( const key of [ 'limit', 'category_id' ] ) if ( key in values ) values[ key ] = +values[ key ];
		return post( 'storefront/pages/' + params.id, { section: sectionAt( data, params ).id, set: values } ).then( answer => kept( answer ) );
	},
} );

const plainUrl = url => { try { return new URL( url, boot.home ).pathname.replace( /\/$/, '' ); } catch { return url; } };
function targets( data, now ) {
	const list = boot.service ? data.pages.map( p => [ p.url, p.home ? 'Ana sayfa' : p.title ] ) : [ [ data.shop, 'Tüm ürünler' ], ...data.categories.map( c => [ c.url, c.name ] ) ], same = list.find( x => plainUrl( x[ 0 ] ) === plainUrl( now ) );
	return [ same ? same[ 0 ] : now, [ ...( now && ! same ? [ [ now, 'Şimdiki sayfa' ] ] : now ? [] : [ [ '', 'Seç' ] ] ), ...list ] ];
}
export const item = child( { back: p => `vitrin/sayfa/${ p.id }/${ p.n }`,
	view( data, params ) {
		const s = sectionAt( data, params ), x = s?.items?.[ +params.m ];
		if ( ! x ) return gone;
		const cats = s.type === 'categories', [ now, list ] = 'button_url' in x ? targets( data, x.button_url ) : [];
		return title( x.title || x.term || kind( s ), kind( s ) ) +
			( 'image_id' in x ? group( [ `<div class="shot-box">${ x.image ? `<img src="${ esc( x.image ) }" alt="">` : icon( 'image', 30 ) }</div>`, boot.can.upload && filer( 'image', x.image ? 'Görseli değiştir' : 'Görsel seç', types ) ] ) : '' ) +
			( s.items.length > 1 ? group( [ toggle( 'show', 'eye', 'Göster', x.enabled ) ] ) : '' ) +
			`<form data-form="item" class="after">${ group( [
				cats && select( 'term_id', 'Kategori', x.term_id, [ ...( x.term_id ? [] : [ [ 0, 'Seç' ] ] ), ...data.categories.map( c => [ c.id, c.name ] ) ] ),
				field( 'title', 'Başlık', x.title, { maxlength: 100, placeholder: cats ? 'Kategorinin adı' : '' } ),
				! cats && 'subtitle' in x && s.type !== 'story' && area( 'subtitle', 'Açıklama', x.subtitle, { maxlength: 300, placeholder: 'İsteğe bağlı' } ),
				'body' in x && area( 'body', 'Yazı', x.body, { maxlength: s.type === 'story' ? 2000 : 500 } ),
				! cats && 'button_label' in x && field( 'button_label', 'Düğme yazısı', x.button_label, { maxlength: 40, placeholder: 'Yoksa boş bırak' } ),
				! cats && list && select( 'button_url', 'Düğme nereye', now, list ),
			] ) }${ save() }</form>`;
	},
	act: ( data, name, _, __, params ) => { const s = sectionAt( data, params ), x = s.items[ +params.m ]; return name === 'show' ? post( 'storefront/pages/' + params.id, { section: s.id, item: x.id, set: { enabled: ! x.enabled } } ).then( answer => kept( answer, x.enabled ? 'Gizlendi' : 'Görünüyor', 'stay' ) ) : null; },
	/** The picture is saved at once; what is being typed below stays as it is. */
	async files( data, [ file ], params ) {
		const s = sectionAt( data, params ), { id } = await send( file );
		const answer = await post( 'storefront/pages/' + params.id, { section: s.id, item: s.items[ +params.m ].id, set: { image_id: id } } );
		kept( answer, 'Görsel değişti' );
		const box = document.querySelector( '.shot-box' );
		if ( box ) box.innerHTML = `<img src="${ esc( sectionAt( answer, params ).items[ +params.m ].image ) }" alt="">`;
	},
	submit( data, values, _, params ) {
		const s = sectionAt( data, params );
		if ( 'term_id' in values ) values.term_id = +values.term_id;
		return post( 'storefront/pages/' + params.id, { section: s.id, item: s.items[ +params.m ].id, set: values } ).then( answer => kept( answer ) );
	},
} );
