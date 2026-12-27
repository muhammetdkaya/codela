/** Ürünler: the list, one product, the page behind each of its rows, and adding a new one. */
import { boot, post, upload, get, remember, forget, PanelError } from 'codela-panel/api';
import { esc, icon, money, typed, picture, tap, val, row, info, toggle, choice, group, hint, title, blank, ghosts, main, save, field, unit, area, stepper, toast } from 'codela-panel/ui';

export const filters = [ [ 'all', 'Hepsi' ], [ 'low', 'Stoğu azalan' ], [ 'out', 'Tükenen' ], [ 'draft', 'Taslak' ] ];
const path = id => 'products/' + id;
const at = p => `urunler/${ p.id }`;

function stockText( p ) {
	if ( ! p.visible ) return [ 'Taslak', '' ];
	if ( p.stock === null ) return p.inStock ? [ 'Satışta', '' ] : [ 'Tükendi', 'red' ];
	return p.stock <= 0 ? [ 'Tükendi', 'red' ] : [ p.stock + ' adet', p.low ? 'amber' : '' ];
}
const priceText = p => p.price === null ? 'Fiyat yok' : ( p.upto > p.price ? money( p.price ) + ' – ' + money( p.upto ) : money( p.price ) );
export const productRow = p => { const [ text, tone ] = stockText( p ); return tap( { to: at( p ), cls: 'item' }, `${ picture( p.image ) }<span class="grow"><b>${ esc( p.name || 'Adsız ürün' ) }</b><small>${ p.sample ? '<span class="tag">Örnek</span>' : '' }${ esc( priceText( p ) ) }</small></span><span class="end"><small class="${ tone }">${ esc( text ) }</small></span>` ); };

export const products = {
	tab: 'urunler',
	load: ( _, filter ) => `products?filter=${ filter }`,
	ghost: () => title( 'Ürünler' ) + ghosts(),
	view( data, _, filter ) {
		const none = filter === 'all' ? blank( 'box', 'Henüz ürünün yok.' ) + ( boot.can.publish ? `<div class="cta">${ tap( { to: 'urunler/yeni', cls: 'primary' }, icon( 'plus', 19 ) + 'Ürün ekle' ) }</div>` : '' ) : blank( 'box', 'Bu filtrede ürün yok.' );
		return title( 'Ürünler', filter === 'all' ? '' : filters.find( f => f[ 0 ] === filter )?.[ 1 ] ) + `<div data-list>${ data.rows.map( productRow ).join( '' ) || none }</div>` + ( data.more ? '<button type="button" class="quiet" data-act="more">Daha fazla</button>' : '' );
	},
	rows: productRow,
	menu: filter => [ ...( boot.can.publish ? [ { to: 'urunler/yeni', name: 'Ürün ekle', icon: 'plus' }, null ] : [] ), ...filters.map( ( [ key, name ] ) => ( { act: `filter:${ key }`, name, on: key === filter } ) ) ],
};

function store( data, message = 'Kaydedildi' ) {
	forget( 'products?' ); forget( 'home' );
	remember( path( data.id ), data );
	if ( message ) toast( message );
	return 'back';
}
const change = ( p, body, message ) => post( path( p.id ), body ).then( data => store( data, message ) );

const base = { tab: 'urunler', load: p => path( p.id ), ghost: () => ghosts( 5 ) };
const child = ( name, view, more = {} ) => ( { ...base, back: p => 'urunler/' + p.id, view: p => title( name, p.name ) + view( p ), ...more } );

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
				row( { to: at( p ) + '/stok' }, 'box', 'Stok', val( stock, tone ) ),
			] ) + group( [
				row( { to: at( p ) + '/bilgi' }, 'edit', 'Ad ve açıklama', p.description ? '' : val( 'Açıklama yok' ) ),
				row( { to: at( p ) + '/kategori' }, 'grid', 'Kategori', val( p.categories.length > 1 ? p.categories.length + ' kategori' : p.categories[ 0 ]?.name || 'Seç' ) ),
				toggle( 'visible', 'eye', 'Yayında', p.visible ),
			] ) + group( [
				row( { to: at( p ) + '/kod' }, 'barcode', 'Stok kodu', val( p.sku || 'Ekle' ) ),
				p.shipped && row( { to: at( p ) + '/agirlik' }, 'truck', 'Kargo ağırlığı', val( p.weight ? typed( p.weight ) + ' ' + p.weightUnit : 'Ekle' ) ),
			] ) + group( [ p.visible && row( { href: p.view }, 'store', 'Mağazada gör' ) ] );
	},
	async act( p, name ) {
		if ( name !== 'visible' ) return;
		try { store( await post( path( p.id ), { visible: ! p.visible } ), p.visible ? 'Taslağa alındı' : 'Yayında' ); return 'stay'; } catch ( error ) {
			if ( error.code === 'noprice' ) { toast( error.message, 'alert' ); return 'open:' + at( p ) + '/fiyat'; }
			throw error;
		}
	},
};

export const price = child( 'Fiyat', p => {
	const same = p.variants.length && p.variants.every( v => v.price === p.variants[ 0 ].price && v.sale === p.variants[ 0 ].sale );
	const pair = ( regular, sale, prefix = '' ) => unit( prefix + 'price', 'Satış fiyatı', typed( regular ), boot.currency, { required: true } ) + unit( prefix + 'sale', 'İndirimli fiyat', typed( sale ), boot.currency, { placeholder: 'İsteğe bağlı' } );
	const body = ! p.variants.length ? group( [ pair( p.priceInput, p.saleInput ) ] )
		: same ? group( [ pair( p.variants[ 0 ].price, p.variants[ 0 ].sale ) ] ) + hint( `Bütün seçeneklerde aynı (${ p.variants.length } seçenek).` )
			: p.variants.map( v => `<h3 class="label">${ esc( v.name ) }</h3>` + group( [ pair( v.price, v.sale, v.id + '.' ) ] ) ).join( '' );
	return `<form data-form="price" data-same="${ same ? 1 : '' }">${ body }${ save() }</form>`;
}, {
	submit( p, data, form ) {
		if ( ! p.variants.length ) return change( p, { price: data.price, sale: data.sale } );
		return change( p, { variants: Object.fromEntries( p.variants.map( v => [ v.id, form.dataset.same ? { price: data.price, sale: data.sale } : { price: data[ v.id + '.price' ], sale: data[ v.id + '.sale' ] } ] ) ) } );
	},
} );

export const stock = child( 'Stok', p => `<form data-form="stock">${ p.variants.length ? group( p.variants.map( v => stepper( 's' + v.id, v.name, v.stock, { placeholder: '–' } ) ) ) : group( [ stepper( 'stock', 'Elindeki adet', p.stock, { placeholder: '–' } ) ] ) }${ hint( 'Boş bırakırsan stok sayılmaz, ürün hep satışta kalır.' ) }${ save() }</form>`, {
	submit: ( p, data ) => change( p, p.variants.length ? { variants: Object.fromEntries( p.variants.map( v => [ v.id, { stock: data[ 's' + v.id ] } ] ) ) } : { stock: data.stock } ),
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

/** Phone photos are far larger than a shop needs: shrink first, so sending takes seconds. */
async function shrink( file ) {
	try {
		const image = await createImageBitmap( file, { imageOrientation: 'from-image' } ), side = 2000 / Math.max( image.width, image.height );
		if ( side >= 1 && file.size < 1.5e6 && /jpeg|png|webp/.test( file.type ) ) return file;
		const canvas = document.createElement( 'canvas' ), scale = Math.min( 1, side );
		canvas.width = Math.round( image.width * scale ); canvas.height = Math.round( image.height * scale );
		const paint = canvas.getContext( '2d' );
		paint.fillStyle = '#fff'; paint.fillRect( 0, 0, canvas.width, canvas.height );
		paint.drawImage( image, 0, 0, canvas.width, canvas.height );
		return await new Promise( done => canvas.toBlob( blob => done( blob || file ), 'image/jpeg', .87 ) );
	} catch { return file; }
}
async function send( file ) {
	const small = await shrink( file ), name = ( file.name || 'urun' ).replace( /\.[^.]*$/, '' ) || 'urun';
	return upload( 'photos', 'photo', small, name + ( small.type === 'image/png' ? '.png' : small.type === 'image/webp' ? '.webp' : '.jpg' ) );
}
const types = 'image/jpeg,image/png,image/webp,image/heic';
const pickers = `<div class="pickers"><label class="picker">${ icon( 'image', 24 ) }Galeri<input type="file" accept="${ types }" multiple data-photos></label><label class="picker">${ icon( 'camera', 24 ) }Kamera<input type="file" accept="image/*" capture="environment" data-photos></label></div>`;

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
const fresh = () => ( { step: 1, photos: [], form: {} } );

export const newProduct = { tab: 'urunler', back: 'urunler', ghost: () => ghosts( 3 ),
	view() {
		draft ||= fresh();
		if ( draft.step === 1 && boot.can.upload ) return title( 'Fotoğrafını ekle', 'Yeni ürün' ) + pickers + `<div class="cta">${ tap( { act: 'step:2', cls: 'outline' }, 'Fotoğrafsız devam et' ) }</div>`;
		const f = draft.form;
		return title( 'Yeni ürün' ) + `<div class="photos">${ draft.photos.map( x => `<span class="shot${ x.id ? '' : ' busy' }"><img src="${ esc( x.url ) }" alt=""></span>` ).join( '' ) }${ boot.can.upload ? `<label class="shot add picker" aria-label="Fotoğraf ekle">${ icon( 'plus', 24 ) }<input type="file" accept="${ types }" multiple data-photos></label>` : '' }</div>
			<form data-form="new">${ group( [ field( 'name', 'Ürün adı', f.name, { required: true, maxlength: 200 } ), area( 'description', 'Açıklama', f.description, { maxlength: 5000, placeholder: 'İsteğe bağlı' } ), `<label class="field"><span>Kategori</span><input name="newCategory" value="${ esc( f.newCategory ) }" list="cats" maxlength="80" autocomplete="off" placeholder="İsteğe bağlı"></label><datalist id="cats"></datalist>` ] ) }
			${ group( [ unit( 'price', 'Satış fiyatı', f.price, boot.currency, { required: true } ), field( 'stock', 'Stok adedi', f.stock, { inputmode: 'numeric', placeholder: 'Boşsa sayılmaz' } ) ] ) }${ save( 'Ürünü ekle' ) }</form>`;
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
		draft.photos.forEach( x => URL.revokeObjectURL( x.url ) );
		draft = null;
		store( made, ids.length ? 'Ürün eklendi, yayında' : 'Taslak olarak eklendi. Fotoğrafı eksik.' );
		return 'replace:urunler/' + made.id;
	},
};
