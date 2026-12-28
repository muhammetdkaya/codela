/**
 * P1-66: the Excel file the store app writes (store-app/assets/xlsx.js), read back as a zip of XML.
 *   node tools/test-xlsx.mjs [file to keep]
 */
import { readFile, writeFile, mkdtemp } from 'node:fs/promises';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { execFileSync } from 'node:child_process';

const folder = await mkdtemp( join( tmpdir(), 'xlsx-' ) );
await writeFile( join( folder, 'xlsx.mjs' ), await readFile( new URL( '../codela-commerce-toolkit/store-app/assets/xlsx.js', import.meta.url ) ) );
const { workbook } = await import( join( folder, 'xlsx.mjs' ) );

let checked = 0;
const ok = ( right, what, seen = '' ) => { checked++; if ( ! right ) { console.error( `Excel kabulü: ${ what } ${ seen }` ); process.exit( 1 ); } };
const file = process.argv[ 2 ] || join( folder, 'deneme.xlsx' );
const wide = Array.from( { length: 28 }, ( _, i ) => 'S' + i );
await writeFile( file, Buffer.from( await workbook( [
	{ name: 'Siparişler', widths: [ 10, 20, 12 ], money: [ 2 ], rows: [ [ 'No', 'Müşteri', 'Toplam' ], [ '00012', 'Ela & "Deniz" <Kaya>\u0001', 1249.9 ], [ '13', '=HYPERLINK("http://x")', -5 ] ] },
	{ name: 'Ürünler', widths: wide.map( () => 8 ), rows: [ wide ] },
] ).arrayBuffer() ) );
const say = `import zipfile,sys,xml.dom.minidom as m,json
z=zipfile.ZipFile(sys.argv[1]);assert z.testzip() is None
for n in z.namelist(): m.parseString(z.read(n))
print(json.dumps({n:z.read(n).decode() for n in z.namelist()}))`;
const inside = JSON.parse( execFileSync( 'python3', [ '-I', '-c', say, file ], { encoding: 'utf8', maxBuffer: 1e7 } ) );
const one = inside[ 'xl/worksheets/sheet1.xml' ], two = inside[ 'xl/worksheets/sheet2.xml' ];
ok( Object.keys( inside ).length === 7, 'Dosyanın parçaları eksik.', Object.keys( inside ) );
ok( inside[ 'xl/workbook.xml' ].includes( 'name="Siparişler"' ) && inside[ 'xl/workbook.xml' ].includes( 'name="Ürünler"' ), 'Sayfa adları yanlış.' );
ok( one.includes( '<c r="A2" t="inlineStr"><is><t xml:space="preserve">00012</t>' ), 'Baştaki sıfırlar gitti.' );
ok( one.includes( 'Ela &amp; &quot;Deniz&quot; &lt;Kaya&gt;</t>' ), 'Özel harfler bozuk.' );
ok( one.includes( '<c r="C2" s="2"><v>1249.9</v></c>' ) && one.includes( '<c r="C3" s="2"><v>-5</v></c>' ), 'Tutar sayı değil.' );
ok( one.includes( '>=HYPERLINK(' ) && ! one.includes( '<f>' ), 'Yazı formül oldu.' );
ok( two.includes( 'r="AB1"' ) && ! two.includes( 'autoFilter' ), 'Yirmi altıdan sonraki sütunun adı yanlış.' );
console.log( `Excel kabulü geçti: ${ checked } denetim.` );
