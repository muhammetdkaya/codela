/**
 * P1-54: a product list from a file, as other shop programs write it (modules/product-import/panel/sheet.js).
 *   node tools/test-product-sheet.mjs
 */
import { readFile, writeFile, mkdtemp } from 'node:fs/promises';
import { tmpdir } from 'node:os';
import { join } from 'node:path';

const source = new URL( '../codela-commerce-toolkit/modules/product-import/panel/sheet.js', import.meta.url );
const copy = join( await mkdtemp( join( tmpdir(), 'sheet-' ) ), 'sheet.mjs' );
await writeFile( copy, await readFile( source ) );
const { csv, guess, gather, price } = await import( copy );

let checked = 0;
const same = ( seen, want, what ) => { checked++; if ( JSON.stringify( seen ) !== JSON.stringify( want ) ) { console.error( `Dosya kabulü: ${ what }\n  beklenen ${ JSON.stringify( want ) }\n  görülen  ${ JSON.stringify( seen ) }` ); process.exit( 1 ); } };
const list = text => { const rows = csv( text ); return gather( rows, guess( rows ) ); };
const option = ( price = '', more = {} ) => ( { size: '', color: '', price, sale: '', stock: '', sku: '', code: '', photo: '', ...more } );

/* Prices as people write them. */
for ( const [ text, want ] of [ [ '1.299,90 TL', '1299.9' ], [ '₺1.299,90', '1299.9' ], [ '1299.90', '1299.9' ], [ '1,299.90', '1299.9' ], [ '1.299', '1299' ], [ '1.299.000', '1299000' ], [ '1299,9', '1299.9' ], [ '12,5', '12.5' ], [ '0,99', '0.99' ], [ '89', '89' ], [ '1.299,00 TL', '1299' ], [ '', '' ], [ 'sorunuz', '' ], [ '0', '' ], [ '-', '' ], [ '249.90 ₺', '249.9' ] ] ) same( price( text ), want, `Fiyat "${ text }"` );

/* A list made by hand: a title above, semicolons, Turkish headings. */
same( list( 'Ürün listem;;;\n;;;\nÜrün Adı;Fiyat;Stok;Açıklama\nKeten Gömlek;1.299,90 TL;12;"Rahat kesim; yazlık"\nSeramik Kupa;249,5;;\n;;;\n' ),
	[ { ref: '', name: 'Keten Gömlek', about: 'Rahat kesim; yazlık', photos: [], sorts: [], row: 4, options: [ option( '1299.9', { stock: '12' } ) ] }, { ref: '', name: 'Seramik Kupa', about: '', photos: [], sorts: [], row: 5, options: [ option( '249.5' ) ] } ], 'Elle yazılmış liste' );

/* Trendyol: one row for each option, the crossed-out price beside the selling one, pictures in columns. */
const trendyol = list( [ 'Barkod;Model Kodu;Marka;Kategori İsmi;Para Birimi;Ürün Adı;Ürün Açıklaması;Piyasa Satış Fiyatı (KDV Dahil);Trendyol\'da Satılacak Fiyat (KDV Dahil);Ürün Stok Adedi;Stok Kodu;KDV Oranı;Görsel 1;Görsel 2;Ürün Rengi;Beden',
	'8690000000011;GML-1;Codela;Gömlek;TRY;Keten Gömlek;<p>Rahat</p>;999,90;799,90;5;GML-1-S;10;https://cdn.example.com/1.jpg;https://cdn.example.com/2.jpg;Beyaz;S',
	'8690000000028;GML-1;Codela;Gömlek;TRY;Keten Gömlek;<p>Rahat</p>;999,90;799,90;0;GML-1-M;10;https://cdn.example.com/1.jpg;https://cdn.example.com/2.jpg;Beyaz;M',
	'8690000000035;KPA-1;Codela;Kupa;TRY;Seramik Kupa;;250;250;40;KPA-1;20;https://cdn.example.com/3.jpg;;;' ].join( '\n' ) );
same( trendyol.map( one => [ one.ref, one.name, one.about, one.sorts, one.photos.length, one.options ] ), [
	[ 'GML-1', 'Keten Gömlek', '<p>Rahat</p>', [ 'Gömlek' ], 2, [ option( '999.9', { size: 'S', color: 'Beyaz', sale: '799.9', stock: '5', sku: 'GML-1-S', code: '8690000000011', photo: 'https://cdn.example.com/1.jpg' } ), option( '999.9', { size: 'M', color: 'Beyaz', sale: '799.9', stock: '0', sku: 'GML-1-M', code: '8690000000028', photo: 'https://cdn.example.com/1.jpg' } ) ] ],
	[ 'KPA-1', 'Seramik Kupa', '', [ 'Kupa' ], 1, [ option( '250', { stock: '40', sku: 'KPA-1', code: '8690000000035', photo: 'https://cdn.example.com/3.jpg' } ) ] ],
], 'Trendyol dosyası' );

/* Shopify: names and options only in the first row of a product, rows that only bring a picture. */
const shopify = list( [ 'Handle,Title,Body (HTML),Vendor,Type,Option1 Name,Option1 Value,Option2 Name,Option2 Value,Variant SKU,Variant Inventory Qty,Variant Price,Variant Compare At Price,Image Src',
	'elbise,Çiçekli Elbise,"<p>Yazlık, hafif</p>",Codela,Elbise,Beden,S,Renk,Mavi,E-S-M,3,899.00,1099.00,https://cdn.shopify.com/a.jpg?v=1',
	'elbise,,,,,,M,,Mavi,E-M-M,2,899.00,1099.00,https://cdn.shopify.com/b.jpg?v=1',
	'elbise,,,,,,,,,,,,,https://cdn.shopify.com/c.jpg?v=1',
	'sapka,Hasır Şapka,,Codela,Şapka,Title,Default Title,,,SPK,7,349.00,,https://cdn.shopify.com/d.jpg?v=1' ].join( '\r\n' ) );
same( shopify.map( one => [ one.ref, one.name, one.photos.length, one.options.map( o => [ o.size, o.color, o.price, o.sale, o.stock, o.sku ].join( ' ' ) ) ] ), [ [ 'elbise', 'Çiçekli Elbise', 3, [ 'S Mavi 1099 899 3 E-S-M', 'M Mavi 1099 899 2 E-M-M' ] ], [ 'sapka', 'Hasır Şapka', 1, [ '  349  7 SPK' ] ] ], 'Shopify dosyası' );

/* WooCommerce, in Turkish and in English: options point at their parent. */
for ( const head of [ 'Kimlik,Tür,Stok kodu (SKU),İsim,Kısa açıklama,Stok,İndirimli satış fiyatı,Normal fiyat,Kategoriler,Görseller,Ebeveyn,Özellik 1 isim,Özellik 1 değer(ler)', 'ID,Type,SKU,Name,Short description,Stock,Sale price,Regular price,Categories,Images,Parent,Attribute 1 name,Attribute 1 value(s)' ] ) {
	const woo = list( [ head,
		'10,variable,TSH,Tişört,Pamuk,,,,"Giyim > Tişört, Yaz","https://magaza.example/t1.jpg, https://magaza.example/t2.jpg",,Beden,"S, M"',
		'11,variation,TSH-S,Tişört - S,,4,,299,,,TSH,Beden,S',
		'12,variation,TSH-M,Tişört - M,,6,249,299,,https://magaza.example/m.jpg,id:10,Beden,M',
		'13,simple,KEM,Kemer,,2,,199,Aksesuar,,,,' ].join( '\n' ) );
	same( woo.map( one => [ one.name, one.about, one.sorts, one.photos.length, one.options.map( o => [ o.size, o.price, o.sale, o.stock, o.sku ].join( ' ' ) ) ] ), [ [ 'Tişört', 'Pamuk', [ 'Giyim > Tişört', 'Yaz' ], 3, [ 'S 299  4 TSH-S', 'M 299 249 6 TSH-M' ] ], [ 'Kemer', '', [ 'Aksesuar' ], 0, [ ' 199  2 KEM' ] ] ], 'WooCommerce dosyası: ' + head.slice( 0, 6 ) );
}

/* One group code over different things: none of them may disappear. */
same( list( 'Ürün Adı,Grup Kodu,Stok Kodu,Fiyat\nMavi Vazo,V1,A,100\nBüyük Vazo,V1,B,200\n' ).map( one => [ one.ref, one.name, one.options[ 0 ].price ] ), [ [ 'A', 'Mavi Vazo', '100' ], [ 'B', 'Büyük Vazo', '200' ] ], 'Aynı grup kodlu ayrı ürünler' );

/* Quotes, line breaks inside a cell, several pictures in one cell, a "sep=" line, tabs. */
same( list( 'sep=;\nAd;Fiyat;Resimler;Açıklama\n"12"" Tabak";90;"https://a.example/1.jpg;https://a.example/2.png";"iki\nsatır"\n' ).map( one => [ one.name, one.photos, one.about ] ), [ [ '12" Tabak', [ 'https://a.example/1.jpg', 'https://a.example/2.png' ], 'iki\nsatır' ] ], 'Tırnak ve satır sonu' );
same( list( 'Ürün\tFiyatı\tAdet\nMum\t45\t3,00\n' ).map( one => [ one.name, one.options[ 0 ].price, one.options[ 0 ].stock ] ), [ [ 'Mum', '45', '3' ] ], 'Sekmeli dosya' );

/* Nothing to go by. */
same( guess( csv( 'x,y\n1,2\n' ) ).plan, {}, 'Başlıksız dosya' );
console.log( `Dosya kabulü geçti (${ checked } kontrol).` );
