/**
 * Reads a product list out of an Excel or CSV file, in the owner's own browser (bring.js). The file itself never
 * leaves it: the server only gets the products.
 *
 *   read( file )            the first sheet that has something in it, as rows of text
 *   guess( rows )           where the headings are and which column holds what
 *   gather( rows, plan )    the products, options of the same one together
 */

/* ------------------------------------------------------------ The file */

const two = ( view, at ) => view.getUint16( at, true ), four = ( view, at ) => view.getUint32( at, true );

/** An .xlsx is a zip of XML files. @return name => () => text */
function unzip( buffer ) {
	const view = new DataView( buffer ), files = {};
	let end = buffer.byteLength - 22;
	while ( end >= 0 && four( view, end ) !== 0x06054b50 ) end--;
	if ( end < 0 ) throw new Error( 'broken' );
	for ( let n = two( view, end + 10 ), at = four( view, end + 16 ); n--; ) {
		if ( four( view, at ) !== 0x02014b50 ) throw new Error( 'broken' );
		const how = two( view, at + 10 ), size = four( view, at + 20 ), full = four( view, at + 24 ), long = two( view, at + 28 ), start = four( view, at + 42 );
		const name = new TextDecoder().decode( new Uint8Array( buffer, at + 46, long ) );
		files[ name.replace( /^\//, '' ) ] = async () => {
			if ( full > 150e6 ) throw new Error( 'big' );
			const from = start + 30 + two( view, start + 26 ) + two( view, start + 28 ), part = new Blob( [ new Uint8Array( buffer, from, size ) ] );
			if ( ! how ) return part.text();
			if ( typeof DecompressionStream === 'undefined' ) throw new Error( 'old' );
			return new Response( part.stream().pipeThrough( new DecompressionStream( 'deflate-raw' ) ) ).text();
		};
		at += 46 + long + two( view, at + 30 ) + two( view, at + 32 );
	}
	return files;
}
const xml = text => { const doc = new DOMParser().parseFromString( text, 'application/xml' ); if ( doc.querySelector( 'parsererror' ) ) throw new Error( 'broken' ); return doc; };
const tags = ( node, name ) => [ ...node.getElementsByTagNameNS( '*', name ) ];
/** Text of a cell; the small reading aids over Japanese letters are not part of it. */
const words = node => tags( node, 't' ).filter( t => t.parentNode.localName !== 'rPh' ).map( t => t.textContent ).join( '' );
const place = ref => [ ...ref.replace( /\d/g, '' ) ].reduce( ( n, letter ) => n * 26 + letter.charCodeAt( 0 ) - 64, 0 ) - 1;
/** A cell that is a number: 8.69E+12 is a barcode, and 129.875 is 129.88, never 129,875. */
const plain = value => { const n = Number( value ); return value.trim() === '' || Number.isNaN( n ) ? value : Number.isInteger( n ) && Math.abs( n ) < 1e16 ? n.toFixed( 0 ) : String( Math.round( n * 100 ) / 100 ); };

async function excel( buffer ) {
	const files = unzip( buffer );
	if ( ! files[ 'xl/workbook.xml' ] ) throw new Error( 'kind' );
	const shared = files[ 'xl/sharedStrings.xml' ] ? tags( xml( await files[ 'xl/sharedStrings.xml' ]() ), 'si' ).map( words ) : [];
	const links = Object.fromEntries( tags( xml( await files[ 'xl/_rels/workbook.xml.rels' ]() ), 'Relationship' ).map( r => [ r.getAttribute( 'Id' ), r.getAttribute( 'Target' ).replace( /^\/xl\/|^\.\//, '' ) ] ) );
	for ( const sheet of tags( xml( await files[ 'xl/workbook.xml' ]() ), 'sheet' ) ) {
		const file = files[ 'xl/' + links[ sheet.getAttributeNS( 'http://schemas.openxmlformats.org/officeDocument/2006/relationships', 'id' ) || sheet.getAttribute( 'r:id' ) ] ];
		if ( ! file || /hidden/i.test( sheet.getAttribute( 'state' ) || '' ) ) continue;
		const rows = tags( xml( await file() ), 'row' ).map( row => {
			const cells = [];
			tags( row, 'c' ).forEach( ( c, n ) => {
				const kind = c.getAttribute( 't' ), v = tags( c, 'v' )[ 0 ]?.textContent ?? '';
				cells[ c.getAttribute( 'r' ) ? place( c.getAttribute( 'r' ) ) : n ] = kind === 's' ? shared[ +v ] ?? '' : kind === 'inlineStr' ? words( c ) : kind === 'str' || kind === 'e' || kind === 'b' ? ( kind === 'e' ? '' : v ) : plain( v );
			} );
			return Array.from( cells, cell => ( cell ?? '' ).trim() );
		} );
		if ( rows.filter( row => row.some( Boolean ) ).length > 1 ) return rows;
	}
	throw new Error( 'empty' );
}

/** Turkish programs still save Windows-1254; whatever is not sound UTF-8 is that. */
function letters( buffer ) {
	const bytes = new Uint8Array( buffer );
	if ( bytes[ 0 ] === 0xff && bytes[ 1 ] === 0xfe ) return new TextDecoder( 'utf-16le' ).decode( bytes );
	try { return new TextDecoder( 'utf-8', { fatal: true } ).decode( bytes ); } catch { return new TextDecoder( 'windows-1254' ).decode( bytes ); }
}

export function csv( text ) {
	const told = text.match( /^\ufeff?sep=(.)\r?\n/i );
	if ( told ) text = text.slice( told[ 0 ].length );
	// The sign that stands between the headings, outside quotes.
	const first = text.replace( /"(?:[^"]|"")*"/g, '' ).split( /\r?\n/ ).find( line => line.trim() ) || '';
	const mark = told?.[ 1 ] || [ ';', '\t', ',', '|' ].map( sign => [ sign, first.split( sign ).length ] ).sort( ( a, b ) => b[ 1 ] - a[ 1 ] )[ 0 ][ 0 ];
	const rows = [];
	let row = [], cell = '', open = false;
	for ( let n = 0; n < text.length; n++ ) {
		const sign = text[ n ];
		if ( open ) { if ( sign !== '"' ) cell += sign; else if ( text[ n + 1 ] === '"' ) { cell += '"'; n++; } else open = false; }
		else if ( sign === '"' && ! cell.trim() ) { open = true; cell = ''; }
		else if ( sign === mark ) { row.push( cell.trim() ); cell = ''; }
		else if ( sign === '\n' || sign === '\r' ) { if ( sign === '\r' && text[ n + 1 ] === '\n' ) n++; rows.push( [ ...row, cell.trim() ] ); row = []; cell = ''; }
		else cell += sign;
	}
	if ( cell || row.length ) rows.push( [ ...row, cell.trim() ] );
	return rows;
}

/** Many shop programs call a web page with a table in it "xls". */
const table = text => [ ...new DOMParser().parseFromString( text, 'text/html' ).querySelectorAll( 'tr' ) ].map( row => [ ...row.cells ].map( cell => cell.textContent.trim() ) );

export async function read( file ) {
	if ( file.size > 30e6 ) throw new Error( 'big' );
	const buffer = await file.arrayBuffer(), sign = buffer.byteLength > 4 ? new DataView( buffer ).getUint32( 0 ) : 0;
	if ( sign === 0x504b0304 ) return excel( buffer );
	if ( sign === 0xd0cf11e0 ) throw new Error( 'xls' );
	if ( sign === 0x25504446 || sign === 0xffd8ffe0 || sign === 0x89504e47 ) throw new Error( 'kind' );
	const text = letters( buffer ).replace( /^\ufeff/, '' );
	const rows = /^\s*<(?:!doctype|html|table|meta|head|\?xml)/i.test( text ) ? table( text ) : csv( text );
	if ( rows.filter( row => row.some( Boolean ) ).length < 2 ) throw new Error( 'empty' );
	return rows;
}

/* ------------------------------------------------------------ The columns */

const flat = text => String( text ).toLocaleLowerCase( 'tr' ).replace( /ı/g, 'i' ).normalize( 'NFD' ).replace( /[\u0300-\u036f]/g, '' ).replace( /[^a-z0-9]+/g, ' ' ).trim();

/** What a column can hold => how it is called: in Trendyol, Hepsiburada, N11, Shopify, WooCommerce, ikas, Ticimax, IdeaSoft and by people. */
const NAMES = {
	name: [ 'urun adi', 'urun ismi', 'urun basligi', 'urun', 'ad', 'adi', 'isim', 'baslik', 'title', 'name', 'product name', 'product title', 'stok adi', 'model adi', 'urun adi tr' ],
	about: [ 'urun aciklamasi', 'aciklama', 'urun aciklama', 'detay', 'urun detayi', 'body html', 'body', 'description', 'uzun aciklama', 'detayli aciklama', 'kisa aciklama', 'short description', 'icerik' ],
	price: [ 'trendyol da satilacak fiyat kdv dahil', 'trendyolda satilacak fiyat', 'satis fiyati', 'satis fiyati kdv dahil', 'fiyat', 'fiyat kdv dahil', 'fiyati', 'birim fiyat', 'urun fiyati', 'price', 'variant price', 'kdv dahil fiyat', 'kdv dahil satis fiyati', 'normal fiyat', 'regular price', 'perakende satis fiyati', 'tutar' ],
	old: [ 'piyasa satis fiyati kdv dahil', 'piyasa satis fiyati', 'piyasa fiyati', 'liste fiyati', 'eski fiyat', 'ustu cizili fiyat', 'variant compare at price', 'compare at price', 'indirimsiz fiyat', 'psf' ],
	sale: [ 'indirimli fiyat', 'indirimli satis fiyati', 'kampanyali fiyat', 'sale price', 'indirim fiyati', 'indirimli fiyati' ],
	stock: [ 'urun stok adedi', 'stok adedi', 'stok', 'stok miktari', 'miktar', 'adet', 'stock', 'quantity', 'qty', 'variant inventory qty', 'inventory quantity', 'stok sayisi', 'toplam stok' ],
	sku: [ 'stok kodu', 'satici stok kodu', 'sku', 'variant sku', 'stok kodu sku', 'urun kodu', 'merchant sku', 'stokkodu', 'varyant stok kodu' ],
	code: [ 'barkod', 'barcode', 'ean', 'gtin', 'variant barcode', 'urun barkodu', 'gtin upc ean veya isbn', 'gtin upc ean or isbn', 'barkod no' ],
	group: [ 'model kodu', 'modelkodu', 'handle', 'ana urun kodu', 'urun grup id', 'varyant grup id', 'varyant grup kodu', 'grup kodu', 'urun grup kodu', 'product main id', 'productmainid', 'grup id', 'varyant kodu', 'ana stok kodu', 'urun grubu id' ],
	sort: [ 'kategori ismi', 'kategori', 'kategoriler', 'kategori adi', 'category', 'categories', 'product category', 'product type', 'urun kategorisi', 'type', 'ana kategori', 'kategori yolu' ],
	size: [ 'beden', 'size', 'numara', 'beden numara', 'ayakkabi numarasi', 'olcu', 'ebat', 'boyut', 'boyut ebat' ],
	color: [ 'renk', 'color', 'colour', 'urun rengi', 'web color', 'renk adi' ],
	photo: [ 'gorsel', 'gorseller', 'resim', 'resimler', 'foto', 'fotograf', 'image', 'images', 'image src', 'gorsel linki', 'gorsel url', 'resim url', 'resim linki', 'ana gorsel', 'variant image', 'image url', 'picture', 'urun gorseli' ],
};
export const fields = Object.keys( NAMES );
const SEVERAL = [ 'photo' ];

/** Which row holds the headings, and which column holds what. Options may also stand as pairs: "Option1 Name" beside "Option1 Value". */
export function guess( rows ) {
	let best = { head: 0, plan: {}, sure: 0 };
	rows.slice( 0, 15 ).forEach( ( row, head ) => {
		const plan = {}, taken = new Set(), names = row.map( flat );
		// The words that say it best are looked for in the whole row first.
		const most = Math.max( ...Object.values( NAMES ).map( list => list.length ) );
		for ( let rank = 0; rank < most; rank++ ) for ( const field of fields ) {
			if ( plan[ field ] !== undefined && ! SEVERAL.includes( field ) ) continue;
			const word = NAMES[ field ][ rank ];
			if ( ! word ) continue;
			names.forEach( ( name, at ) => {
				if ( taken.has( at ) ) return;
				if ( SEVERAL.includes( field ) ? name === word || name.replace( / ?\d+$/, '' ) === word : name === word && plan[ field ] === undefined ) { taken.add( at ); SEVERAL.includes( field ) ? ( plan[ field ] ??= [] ).push( at ) : plan[ field ] = at; }
			} );
		}
		const pairs = [];
		names.forEach( ( name, at ) => {
			const found = name.match( /^(?:option|attribute|ozellik|oznitelik|nitelik|varyant|secenek) ?(\d) ?(?:name|ad|adi|isim|ismi|baslik)$/ );
			const value = found && names.findIndex( other => new RegExp( `^(?:option|attribute|ozellik|oznitelik|nitelik|varyant|secenek) ?${ found[ 1 ] } ?(?:value|value s|values|deger|degeri|degerleri|deger ler)$` ).test( other ) );
			if ( found && value >= 0 ) pairs.push( [ at, value ] );
		} );
		if ( pairs.length ) plan.pairs = pairs;
		[ 'id', 'kimlik' ].forEach( word => { if ( plan.id === undefined && names.includes( word ) ) plan.id = names.indexOf( word ); } );
		[ 'parent', 'ebeveyn', 'ust' ].forEach( word => { if ( plan.parent === undefined && names.includes( word ) ) plan.parent = names.indexOf( word ); } );
		// A heading is not a number, and a name and a price are worth more than the rest.
		const sure = Object.keys( plan ).length + ( plan.name !== undefined ? 3 : 0 ) + ( plan.price !== undefined || plan.sale !== undefined ? 3 : 0 );
		if ( sure > best.sure ) best = { head, plan, sure };
	} );
	return best;
}

/* ------------------------------------------------------------ The products */

/** "1.299,90 TL", "1299.9" and "1.299" are 1299.90, 1299.90 and 1299. '' when there is no number in it. */
export function price( text ) {
	let clean = String( text ?? '' ).replace( /[^\d.,]/g, '' ).replace( /^[.,]+|[.,]+$/g, '' );
	if ( ! /\d/.test( clean ) ) return '';
	const dot = clean.lastIndexOf( '.' ), comma = clean.lastIndexOf( ',' );
	if ( dot >= 0 && comma >= 0 ) clean = dot > comma ? clean.replace( /,/g, '' ) : clean.replace( /\./g, '' ).replace( ',', '.' );
	else if ( comma >= 0 ) clean = ( clean.match( /,/g ).length > 1 || /^\d{1,3},\d{3}$/.test( clean ) ) ? clean.replace( /,/g, '' ) : clean.replace( ',', '.' );
	else if ( dot >= 0 && ( clean.match( /\./g ).length > 1 || /^\d{1,3}\.\d{3}$/.test( clean ) ) ) clean = clean.replace( /\./g, '' );
	const n = Number( clean );
	return n > 0 && n < 1e9 ? String( Math.round( n * 100 ) / 100 ) : '';
}
const count = text => { const n = String( text ?? '' ).replace( /[.,]0+$/, '' ).replace( /[^\d-]/g, '' ); return /^-?\d{1,8}$/.test( n ) ? String( Math.max( 0, +n ) ) : ''; };
const links = text => String( text ?? '' ).split( /[\s,;|]+(?=https?:)|[\s;|]+/i ).map( one => one.trim().replace( /[,;]+$/, '' ) ).filter( one => /^https?:\/\/\S+\.\S+/i.test( one ) );
const kind = name => { const word = flat( name ); return NAMES.color.includes( word ) || /renk|colou?r/.test( word ) ? 'color' : word === 'title' ? '' : 'size'; };

export function gather( rows, { head, plan } ) {
	const seen = new Map();
	rows.slice( head + 1 ).forEach( ( row, n ) => {
		const at = field => plan[ field ] === undefined ? '' : ( row[ plan[ field ] ] ?? '' ).trim();
		if ( ! row.some( Boolean ) ) return;
		const photos = ( plan.photo || [] ).flatMap( column => links( row[ column ] ) );
		const parent = at( 'parent' ), group = parent || at( 'group' ) || ( plan.parent !== undefined ? at( 'sku' ) : '' );
		// WooCommerce points at a parent by its code or as "id:12".
		const names = [ group, plan.id !== undefined && ! parent ? 'id:' + at( 'id' ) : '' ].filter( Boolean );
		let one = names.map( name => seen.get( name ) ).find( Boolean );
		const name = at( 'name' );
		if ( ! one ) {
			// A row without a name belongs to nothing.
			if ( ! name && ! names.length ) return;
			one = { ref: names[ 0 ] || at( 'sku' ) || at( 'code' ) || '', name, about: at( 'about' ), photos: [], sorts: [], options: [], row: head + n + 2 };
			( names.length ? names : [ Symbol( 'row' ) ] ).forEach( key => seen.set( key, one ) );
		}
		// The parent of WooCommerce's options is no option itself; it may also stand below them.
		const whole = plan.parent !== undefined && ! parent && at( 'group' ) === '';
		if ( name && ( ! one.name || whole && one.child ) ) one.name = name;
		if ( parent ) one.child = true;
		one.about ||= at( 'about' );
		if ( ! one.sorts.length && at( 'sort' ) ) one.sorts = at( 'sort' ).split( ',' ).map( part => part.replace( /\s*(?:>|\/|»|›)\s*/g, ' > ' ).trim() ).filter( Boolean ).slice( 0, 3 );
		photos.forEach( url => one.photos.includes( url ) || one.photos.push( url ) );
		const option = { size: at( 'size' ), color: at( 'color' ) };
		( plan.pairs || [] ).forEach( ( [ label, value ] ) => {
			const what = ( row[ label ] || one.labels?.[ label ] || '' ).trim(), text = ( row[ value ] ?? '' ).trim();
			// Shopify names its options in the first row of a product only.
			if ( row[ label ] ) ( one.labels ??= {} )[ label ] = row[ label ];
			const part = what && kind( what );
			if ( part && text && ! text.includes( ',' ) && text !== 'Default Title' ) option[ part ] = [ option[ part ], text ].filter( Boolean ).join( ' ' );
		} );
		let sum = price( at( 'price' ) ), sale = price( at( 'sale' ) );
		const old = price( at( 'old' ) );
		// "Piyasa fiyatı" beside a lower selling price is what is crossed out.
		if ( old && sum && ! sale && +old > +sum ) { sale = sum; sum = old; }
		if ( ! sum ) { sum = old || sale; }
		if ( sale && +sale >= +sum ) sale = '';
		const own = { price: sum, sale, stock: count( at( 'stock' ) ), sku: at( 'sku' ), code: at( 'code' ).replace( /\D/g, '' ), photo: photos[ 0 ] || '' };
		// Shopify's rows that only bring another picture say nothing about an option.
		const empty = ! sum && ! own.stock && ! own.sku && ! option.size && ! option.color;
		if ( ! empty || ! one.options.length && ! group ) one.options.push( { ...option, ...own, whole, name, photos } );
	} );
	const clean = ( { size, color, price, sale, stock, sku, code, photo } ) => ( { size, color, price, sale, stock, sku, code, photo } );
	return [ ...new Set( seen.values() ) ].filter( one => one.name ).flatMap( ( { labels, child, options, ...one } ) => {
		const apart = options.filter( option => option.size || option.color ), named = new Set( options.map( option => option.name ).filter( Boolean ) );
		const pairs = new Set( apart.map( option => flat( option.size ) + '|' + flat( option.color ) ) );
		// One code over several names with nothing to tell them apart by: they are products of their own.
		if ( ! child && options.length > 1 && named.size === options.length && pairs.size < options.length ) return options.map( option => ( { ...one, ref: option.sku || option.code || '', name: option.name, photos: option.photos, options: [ clean( option ) ] } ) );
		const list = apart.length ? apart : options.slice( 0, 1 );
		return [ { ...one, options: list.length ? list.map( clean ) : [ clean( { size: '', color: '', price: '', sale: '', stock: '', sku: '', code: '', photo: '' } ) ] } ];
	} );
}
