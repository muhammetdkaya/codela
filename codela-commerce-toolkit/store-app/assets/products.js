/** Ürünler: the list, one product, the page behind each of its rows, and adding a new one. */
import { boot, post, get, remember, forget, PanelError } from 'codela-panel/api';
import { linkTo } from 'codela-panel/link';
import { brought } from 'codela-panel/parts';
import { pickers, send, types } from 'codela-panel/photo';
import { esc, icon, money, typed, picture, tap, val, row, info, toggle, choice, group, hint, title, blank, ghosts, main, save, field, unit, area, stepper, share, toast, label } from 'codela-panel/ui';

export const filters = [ [ 'all', 'Hepsi' ], [ 'low', 'Stoğu azalanlar' ], [ 'out', 'Tükenen' ], [ 'draft', 'Taslak' ] ];
const path = id => 'products/' + id;
export const at = p => `urunler/${ p.id }`;

function stockText( p ) {
	if ( ! p.visible ) return [ 'Taslak', '' ];
	if ( p.stock === null ) return p.inStock ? [ 'Satışta', '' ] : [ 'Tükendi', 'red' ];
	return p.stock <= 0 ? [ 'Tükendi', 'red' ] : [ p.stock + ' adet', p.low ? 'amber' : '' ];
}
const priceText = p => p.price === null ? 'Fiyat yok' : ( p.upto > p.price ? money( p.price ) + ' – ' + money( p.upto ) : money( p.price ) );
export const productRow = p => { const [ text, tone ] = stockText( p ); return tap( { to: at( p ), cls: 'item' }, `${ picture( p.image ) }<span class="grow"><b>${ esc( p.name || 'Adsız ürün' ) }</b><small>${ p.sample ? '<span class="tag">Örnek</span>' : '' }${ esc( priceText( p ) ) }</small></span><span class="end"><small class="${ tone }">${ esc( text ) }</small></span>` ); };

/** Under "Ürün ekle" while there is nothing yet: products may already live somewhere else, or there is no idea yet. */
export const others = () => brought( 'adds' ).map( one => tap( { to: one.to, cls: 'quiet' }, esc( one.long ) ) ).join( '' ) + tap( { to: 'urunler/fikir', cls: 'quiet' }, 'Ne satacağımı bulalım' );

export const products = {
	tab: 'urunler',
	load: ( _, filter ) => `products?filter=${ filter }`,
	ghost: () => title( 'Ürünler' ) + ghosts(),
	view( data, _, filter ) {
		const none = filter === 'all' ? blank( 'box', 'Henüz ürünün yok.' ) + ( boot.can.publish ? `<div class="cta">${ tap( { to: 'urunler/yeni', cls: 'primary' }, icon( 'plus', 19 ) + 'Ürün ekle' ) }</div>${ others() }` : '' ) : blank( 'box', 'Bu filtrede ürün yok.' );
		return ( filter === 'low' ? title( 'Stoğu azalanlar', 'Ürünler' ) : title( 'Ürünler', filter === 'all' ? '' : filters.find( f => f[ 0 ] === filter )?.[ 1 ] ) ) + `<div data-list>${ data.rows.map( productRow ).join( '' ) || none }</div>` + ( data.more ? '<button type="button" class="quiet" data-act="more">Daha fazla</button>' : '' );
	},
	rows: productRow,
	menu: filter => [ ...( boot.can.publish ? [ { to: 'urunler/yeni', name: 'Ürün ekle', icon: 'plus' }, ...brought( 'adds' ), null ] : [] ), ...( boot.can.reviews ? [ { to: 'urunler/yorumlar', name: 'Yorumlar', icon: 'star' }, null ] : [] ), ...filters.map( ( [ key, name ] ) => ( { act: `filter:${ key }`, name, on: key === filter } ) ) ],
};

export function store( data, message = 'Kaydedildi' ) {
	forget( 'products?' ); forget( 'home' );
	remember( path( data.id ), data );
	if ( message ) toast( message );
	return 'back';
}
const change = ( p, body, message ) => post( path( p.id ), body ).then( data => store( data, message ) );

const base = { tab: 'urunler', load: p => path( p.id ), ghost: () => ghosts( 5 ) };
export const child = ( name, view, more = {} ) => ( { ...base, back: p => 'urunler/' + p.id, view: p => title( typeof name === 'string' ? name : name( p ), p.name ) + view( p ), ...more } );

export const product = { ...base, back: 'urunler',
	view( p ) {
		const head = title( p.name, p.visible ? '' : 'Taslak · mağazada görünmüyor' );
		if ( ! p.editable ) return head + group( [ row( { href: p.edit }, 'edit', 'WordPress’te düzenle' ), row( { href: p.view }, 'eye', 'Mağazada gör' ) ] ) + hint( 'Bu ürün türü şimdilik WordPress’te düzenlenir.' );
		const sale = p.saleInput !== '' && p.price < p.regular;
		const price = p.price === null ? val( 'Yaz', 'warn' ) : sale && ! p.variants.length ? `<span class="val green"><s>${ esc( money( p.regular ) ) }</s>${ esc( money( p.price ) ) }</span>` : val( priceText( p ) );
		const [ stock, tone ] = p.stock === null ? [ p.inStock ? 'Sayılmıyor' : 'Tükendi', p.inStock ? '' : 'red' ] : p.stock <= 0 ? [ 'Tükendi', 'red' ] : [ p.stock + ' adet', p.low ? 'warn' : '' ];
		return head + `<div class="photos">${ p.photos.map( ( f, i ) => tap( { to: at( p ) + '/foto', cls: 'shot', extra: { 'aria-label': i ? 'Fotoğraf ' + ( i + 1 ) : 'Kapak fotoğrafı' } }, `<img src="${ esc( f.url ) }" alt="">` ) ).join( '' ) }${ tap( { to: at( p ) + '/foto', cls: 'shot add', extra: { 'aria-label': 'Fotoğraf ekle' } }, icon( 'plus', 24 ) ) }</div>` +
			group( [
				row( { to: at( p ) + '/fiyat' }, 'tag', 'Fiyat', price ),
				p.kind === 'file' && row( { to: at( p ) + '/dosya' }, 'doc', 'Dosya', p.files.length ? val( p.files.length > 1 ? p.files.length + ' dosya' : p.files[ 0 ].name ) : val( 'Ekle', 'warn' ) ),
				// A file never runs out unless somebody counts it; a service counts places, not pieces.
				( p.kind !== 'file' || p.stock !== null || p.variants.length ) && row( { to: at( p ) + '/stok' }, p.kind === 'service' ? 'people' : 'box', p.kind === 'service' ? 'Boş yer' : 'Stok', val( p.kind === 'service' && p.stock === null && p.inStock ? 'Sınırsız' : stock, tone ) ),
				p.waiting && info( 'people', 'Stok bekleyen', p.waiting + ' kişi' ),
				( p.kind === 'goods' || p.variants.length ) && row( { to: at( p ) + '/secenek' }, 'layers', 'Beden ve renk', val( p.variants.length ? p.variants.length + ' seçenek' : 'Ekle' ) ),
			] ) + group( [
				row( { to: at( p ) + '/bilgi' }, 'edit', 'Ad ve açıklama', p.description ? '' : val( 'Açıklama yok' ) ),
				row( { to: at( p ) + '/kategori' }, 'grid', 'Kategori', val( p.categories.length > 1 ? p.categories.length + ' kategori' : p.categories[ 0 ]?.name || 'Seç' ) ),
				p.reviews?.count && row( { to: at( p ) + '/yorumlar' }, 'star', 'Yorumlar', p.reviews.waiting ? val( p.reviews.waiting + ' bekliyor', 'warn' ) : val( String( p.reviews.count ) ) ),
				row( { to: at( p ) + '/tur' }, 'bag', 'Tür', val( { goods: 'Ürün', service: 'Hizmet', file: 'Dosya' }[ p.kind ] ) ),
				toggle( 'visible', 'eye', 'Yayında', p.visible ),
			] ) + group( [
				row( { to: at( p ) + '/kod' }, 'barcode', 'Stok kodu', val( p.sku || 'Ekle' ) ),
				p.shipped && row( { to: at( p ) + '/agirlik' }, 'truck', 'Kargo ağırlığı', val( p.weight ? typed( p.weight ) + ' ' + p.weightUnit : 'Ekle' ) ),
				p.google && row( { to: at( p ) + '/google' }, 'monitor', 'Google görünümü', val( p.google.title || p.google.description ? '' : 'Otomatik' ) ),
			] ) + group( [ p.visible && row( { href: p.view }, 'store', 'Mağazada gör' ), boot.links && p.visible && p.inStock && p.price !== null && ! p.variants.length && row( { act: 'send' }, 'share', 'Ödeme linkini gönder' ) ] );
	},
	async act( p, name ) {
		if ( name === 'send' ) return void await share( linkTo( [ [ p.id, 1 ] ] ), p.name );
		if ( name !== 'visible' ) return;
		try { store( await post( path( p.id ), { visible: ! p.visible } ), p.visible ? 'Taslağa alındı' : 'Yayında' ); return 'stay'; } catch ( error ) {
			if ( error.code === 'noprice' ) { toast( error.message, 'alert' ); return 'open:' + at( p ) + '/fiyat'; }
			if ( error.code === 'nofile' ) { toast( error.message, 'alert' ); return 'open:' + at( p ) + '/dosya'; }
			throw error;
		}
	},
};

/** The product whose options are being priced one by one, though they still cost the same. */
let apart = 0;
export const price = child( 'Fiyat', p => {
	const same = p.variants.length && apart !== p.id && p.variants.every( v => v.price === p.variants[ 0 ].price && v.sale === p.variants[ 0 ].sale );
	const pair = ( regular, sale, prefix = '' ) => unit( prefix + 'price', 'Satış fiyatı', typed( regular ), boot.currency, { required: true } ) + unit( prefix + 'sale', 'İndirimli fiyat', typed( sale ), boot.currency, { placeholder: 'İsteğe bağlı' } );
	const body = ! p.variants.length ? group( [ pair( p.priceInput, p.saleInput ) ] )
		: same ? group( [ pair( p.variants[ 0 ].price, p.variants[ 0 ].sale ) ] ) + hint( `Bütün seçeneklerde aynı (${ p.variants.length } seçenek).` ) + ( p.variants.length > 1 ? group( [ row( { act: 'apart' }, 'layers', 'Her seçeneğe ayrı fiyat' ) ] ) : '' )
			: p.variants.map( v => `<h3 class="label">${ esc( v.name ) }</h3>` + group( [ pair( v.price, v.sale, v.id + '.' ) ] ) ).join( '' );
	const cost = p.cost ? group( [ unit( 'cost', 'Maliyeti', typed( p.cost.value ), boot.currency, { placeholder: 'Yalnız sen görürsün' } ) ] ) : '';
	return `<form data-form="price" data-same="${ same ? 1 : '' }">${ body }${ cost }${ save() }</form>`;
}, {
	act( p, name ) { if ( name === 'apart' ) { apart = p.id; return 'stay'; } },
	submit( p, data, form ) {
		const cost = p.cost ? { cost: data.cost } : {};
		if ( ! p.variants.length ) return change( p, { price: data.price, sale: data.sale, ...cost } );
		return change( p, { ...cost, variants: Object.fromEntries( p.variants.map( v => [ v.id, form.dataset.same ? { price: data.price, sale: data.sale } : { price: data[ v.id + '.price' ], sale: data[ v.id + '.sale' ] } ] ) ) } );
	},
} );

export const stock = child( p => p.kind === 'service' ? 'Boş yer' : 'Stok', p => `<form data-form="stock">${ p.variants.length ? group( p.variants.map( v => stepper( 's' + v.id, v.name, v.stock, { placeholder: '–' } ) ) ) : group( [ stepper( 'stock', p.kind === 'service' ? 'Kaç kişi alabilir?' : 'Elindeki adet', p.stock, { placeholder: '–' } ) ] ) }${ hint( p.kind === 'service' ? 'Boş bırakırsan sınır olmaz, hep satışta kalır.' : 'Boş bırakırsan stok sayılmaz, ürün hep satışta kalır.' ) }${ save() }</form>`, {
	submit: ( p, data ) => change( p, p.variants.length ? { variants: Object.fromEntries( p.variants.map( v => [ v.id, { stock: data[ 's' + v.id ] } ] ) ) } : { stock: data.stock } ),
} );

/* ---------------------------------------------------- Sizes and colours */

const list = text => { const seen = new Set(); return text.split( /[,;\n]/ ).map( x => x.replaceAll( '|', ' ' ).trim() ).filter( x => { const low = x.toLocaleLowerCase( 'tr' ); return x && ! seen.has( low ) && seen.add( low ); } ); };
const pairs = ( sizes, colors ) => ( sizes.length ? sizes : [ '' ] ).flatMap( s => ( colors.length ? colors : [ '' ] ).map( c => [ s, c ] ) ).filter( ( [ s, c ] ) => s || c );
export const options = child( 'Beden ve renk', p => ! p.options
	? hint( 'Bu ürünün seçenekleri WordPress’te kurulmuş. Bozulmasın diye buradan değişmez; fiyat ve stokları kendi sayfalarında duruyor.' ) + group( [ row( { href: p.edit }, 'edit', 'WordPress’te düzenle' ) ] )
	: `<form data-form="options">${ group( [ field( 'sizes', 'Bedenler', p.options.sizes.join( ', ' ), { maxlength: 300, placeholder: 'S, M, L', autocapitalize: 'characters', enterkeyhint: 'done' } ), field( 'colors', 'Renkler', p.options.colors.join( ', ' ), { maxlength: 300, placeholder: 'Ekru, Siyah', autocapitalize: 'words', enterkeyhint: 'done' } ) ] ) }${ hint( 'Virgülle ayır. En fazla 8 beden ve 8 renk.' ) }<div data-pairs></div>${ save() }</form>`, {
	/** The list follows what is typed; a number already written stays with its option. */
	ready( screen, p ) {
		const form = screen.querySelector( 'form' );
		if ( ! form ) return;
		const box = form.querySelector( '[data-pairs]' ), had = pairs( p.options.sizes, p.options.colors ), kept = { ...p.options.stock };
		const draw = () => {
			for ( const input of box.querySelectorAll( 'input' ) ) kept[ input.dataset.key ] = input.value;
			const sizes = list( form.elements.sizes.value ), colors = list( form.elements.colors.value ), now = pairs( sizes, colors );
			// S that becomes "S, Ekru" keeps its pieces. Where pieces are counted, a new option starts at none: it may not be sold without end.
			const pieces = ( [ s, c ] ) => kept[ s + '|' + c ] ?? ( had.length && had.every( x => ! x[ 1 ] ) && c === now[ 0 ][ 1 ] ? kept[ s + '|' ] : had.length && had.every( x => ! x[ 0 ] ) && s === now[ 0 ][ 0 ] ? kept[ '|' + c ] : p.stock === null ? '' : 0 ) ?? '';
			const gone = now.length ? [ ...p.options.sizes.filter( x => sizes.length && ! sizes.includes( x ) ), ...p.options.colors.filter( x => colors.length && ! colors.includes( x ) ) ] : [];
			box.innerHTML = ( now.length ? label( 'Stok' ) + group( now.map( x => stepper( '', x.filter( Boolean ).join( ' · ' ), pieces( x ), { placeholder: '–', 'data-key': x.join( '|' ) } ) ) ) + hint( ! had.length && p.stock > 0 ? `Şu an ${ p.stock } adet var. Seçeneklere dağıt.` : 'Boş bırakırsan o seçenek sayılmaz, hep satışta kalır.' )
				: had.length ? hint( 'Seçenekler kalkar, ürün tek parça olur. Stokları toplanır.' ) : '' ) + ( gone.length ? hint( `Kaldırılacak: ${ gone.join( ', ' ) }. Eski siparişlerde adı durur.` ) : '' );
		};
		form.addEventListener( 'input', event => { if ( [ 'sizes', 'colors' ].includes( event.target.name ) ) draw(); } );
		draw();
	},
	submit( p, data, form ) {
		const stock = Object.fromEntries( [ ...form.querySelectorAll( '[data-key]' ) ].map( input => [ input.dataset.key, input.value ] ) );
		return post( path( p.id ) + '/options', { sizes: list( data.sizes ), colors: list( data.colors ), stock } ).then( data => store( data ) );
	},
} );

export const about = child( 'Ad ve açıklama', p => `<form data-form="about">${ group( [ field( 'name', 'Ürün adı', p.name, { required: true, maxlength: 200 } ), p.formatted ? '' : area( 'description', 'Açıklama', p.description, { maxlength: 5000, placeholder: 'Malzeme, ölçü, bakım' } ) ] ) }${ p.formatted ? hint( 'Açıklama WordPress’te biçimlendirilmiş. Bozulmasın diye buradan değişmez.' ) + group( [ row( { href: p.edit }, 'edit', 'Açıklamayı WordPress’te düzenle' ) ] ) : '' }${ save() }</form>`, {
	submit: ( p, data ) => change( p, p.formatted ? { name: data.name } : { name: data.name, description: data.description } ),
} );

export const code = child( 'Stok kodu', p => `<form data-form="code">${ group( [ field( 'sku', 'Stok kodu', p.sku, { maxlength: 60, spellcheck: 'false', autocapitalize: 'characters' } ), field( 'barcode', 'Barkod', p.barcode, { maxlength: 20, inputmode: 'numeric', placeholder: 'İsteğe bağlı' } ) ] ) }${ save() }</form>`, {
	submit: ( p, data ) => change( p, { sku: data.sku, barcode: data.barcode } ),
} );
export const weight = child( 'Kargo ağırlığı', p => `<form data-form="weight">${ group( [ unit( 'weight', 'Ağırlık', typed( p.weight ), p.weightUnit ) ] ) }${ save() }</form>`, { submit: ( p, data ) => change( p, { weight: data.weight } ) } );

export const category = child( 'Kategori', p => `<div data-cats>${ ghosts( 4 ) }</div>`, {
	async ready( screen, p ) {
		const box = screen.querySelector( '[data-cats]' ), now = p.categories.length === 1 ? p.categories[ 0 ].id : 0;
		const { rows } = await get( 'categories' );
		box.innerHTML = ( p.categories.length > 1 ? hint( `Bu ürün ${ p.categories.length } kategoride: ${ p.categories.map( c => c.name ).join( ', ' ) }. Birini seçersen yalnız o kalır.` ) : '' ) +
			`<div role="radiogroup" aria-label="Kategori">${ group( rows.map( c => choice( 'pick:' + c.id, c.name, c.id === now ) ) ) }</div>` +
			( boot.can.terms ? `<form data-form="newcat" style="margin-top:16px">${ group( [ field( 'newCategory', 'Yeni kategori', '', { required: true, maxlength: 80, placeholder: 'Adını yaz' } ) ] ) }<div class="cta"><button class="outline" type="submit">Ekle ve seç</button></div></form>` : '' );
	},
	act: ( p, name, id ) => name === 'pick' ? change( p, { category: +id } ) : null,
	submit: ( p, data ) => change( p, { newCategory: data.newCategory } ),
} );

/* ------------------------------------------------------------- Photos */

const photoList = p => group( p.photos.map( ( f, i ) => `<div class="photo-row">${ picture( f.url ) }<span class="grow">${ i ? `<button type="button" data-act="cover:${ f.id }" style="width:auto;display:inline;color:var(--sub);font-weight:500">Kapak yap</button>` : 'Kapak' }</span><button type="button" data-act="drop:${ f.id }" aria-label="Fotoğrafı kaldır">${ icon( 'x', 20 ) }</button></div>` ) );
export const photos = child( 'Fotoğraflar', p => ( boot.can.upload ? pickers : '' ) + ( photoList( p ) || blank( 'image', 'Henüz fotoğraf yok.' ) ), {
	async act( p, name, id ) {
		const ids = p.photos.map( f => f.id );
		const next = name === 'cover' ? [ +id, ...ids.filter( x => x !== +id ) ] : name === 'drop' ? ids.filter( x => x !== +id ) : null;
		if ( ! next ) return;
		await change( p, { photos: next }, name === 'cover' ? 'Kapak değişti' : 'Fotoğraf kaldırıldı' );
		return 'stay';
	},
	async files( p, list ) {
		const added = [];
		for ( const file of list ) added.push( ( await send( file ) ).id );
		await change( p, { photos: [ ...p.photos.map( f => f.id ), ...added ].slice( 0, 12 ) }, added.length > 1 ? added.length + ' fotoğraf eklendi' : 'Fotoğraf eklendi' );
		return 'stay';
	},
} );

/* -------------------------------------------------------- New product */

/** Kept while the app is open: leaving the page halfway loses nothing. */
let draft = null;
const fresh = () => ( { step: 1, photos: [], form: {}, kind: 'goods' } );
/** An idea (ideas.js) becomes the new product: its name is written, what it is goes with it. */
export const plan = ( name, kind ) => { draft = { ...fresh(), step: 2, form: { name }, kind }; };
const planned = { service: [ 'people', 'Hizmet ya da ders', 'Kargo ve açık adres sorulmaz.' ], file: [ 'doc', 'Dosya', 'Sıradaki sayfada dosyayı seçersin.' ] };

export const newProduct = { tab: 'urunler', back: 'urunler', ghost: () => ghosts( 3 ),
	view() {
		draft ||= fresh();
		if ( draft.step === 1 && boot.can.upload ) return title( 'Fotoğrafını ekle', 'Yeni ürün' ) + pickers + `<div class="cta">${ tap( { act: 'step:2', cls: 'outline' }, 'Fotoğrafsız devam et' ) }</div>`;
		const f = draft.form, kind = planned[ draft.kind ];
		return title( 'Yeni ürün' ) + `<div class="photos">${ draft.photos.map( x => `<span class="shot${ x.id ? '' : ' busy' }"><img src="${ esc( x.url ) }" alt=""></span>` ).join( '' ) }${ boot.can.upload ? `<label class="shot add picker" aria-label="Fotoğraf ekle">${ icon( 'plus', 24 ) }<input type="file" accept="${ types }" multiple data-photos></label>` : '' }</div>
			<form data-form="new">${ group( [ field( 'name', 'Ürün adı', f.name, { required: true, maxlength: 200 } ), area( 'description', 'Açıklama', f.description, { maxlength: 5000, placeholder: 'İsteğe bağlı' } ), `<label class="field"><span>Kategori</span><input name="newCategory" value="${ esc( f.newCategory ) }" list="cats" maxlength="80" autocomplete="off" placeholder="İsteğe bağlı"></label><datalist id="cats"></datalist>` ] ) }
			${ group( [ unit( 'price', 'Satış fiyatı', f.price, boot.currency, { required: true } ), field( 'stock', 'Stok adedi', f.stock, { inputmode: 'numeric', placeholder: 'Boşsa sayılmaz' } ) ] ) }${ kind ? group( [ info( kind[ 0 ], 'Tür', kind[ 1 ] ) ] ) + hint( kind[ 2 ] ) : '' }${ save( 'Ürünü ekle' ) }</form>`;
	},
	ready( screen ) {
		const list = screen.querySelector( '#cats' );
		if ( list ) get( 'categories' ).then( ( { rows } ) => { list.innerHTML = rows.map( c => `<option value="${ esc( c.name ) }">` ).join( '' ); } ).catch( () => {} );
		screen.querySelector( 'form' )?.addEventListener( 'input', e => { draft.form[ e.target.name ] = e.target.value; } );
	},
	act: ( _, name, value ) => { if ( name === 'step' ) { draft.step = +value; return 'stay'; } },
	files( _, list ) {
		draft.step = 2;
		for ( const file of list.slice( 0, 12 - draft.photos.length ) ) {
			const photo = { url: URL.createObjectURL( file ), id: 0 };
			photo.sent = send( file ).then( data => { photo.id = data.id; document.querySelector( `img[src="${ photo.url }"]` )?.parentElement.classList.remove( 'busy' ); } );
			photo.sent.catch( () => { draft.photos = draft.photos.filter( x => x !== photo ); document.querySelector( `img[src="${ photo.url }"]` )?.parentElement.remove(); toast( new PanelError( 'photo' ).message, 'alert' ); } );
			draft.photos.push( photo );
		}
		return 'stay';
	},
	async submit( _, data ) {
		await Promise.allSettled( draft.photos.map( x => x.sent ) );
		const ids = draft.photos.map( x => x.id ).filter( Boolean );
		// Without a picture it waits as a draft: a shop window with an empty frame sells nothing.
		const made = await post( 'products', { ...data, photos: ids, visible: ids.length > 0 } );
		const { kind } = draft;
		draft.photos.forEach( x => URL.revokeObjectURL( x.url ) );
		draft = null;
		if ( kind === 'file' ) { store( made, 'Ürün eklendi. Şimdi dosyayı seç.' ); return 'replace:urunler/' + made.id + '/dosya'; }
		store( kind === 'service' ? await post( 'products/' + made.id + '/kind', { kind } ) : made, ids.length ? 'Ürün eklendi, yayında' : 'Taslak olarak eklendi. Fotoğrafı eksik.' );
		return 'replace:urunler/' + made.id;
	},
};
