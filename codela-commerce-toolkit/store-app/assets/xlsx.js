/** A table written as an Excel file, without a library: sheets of [ cells ], where a number stays a number. */

const TABLE = Uint32Array.from( { length: 256 }, ( _, n ) => { for ( let i = 0; i < 8; i++ ) n = n & 1 ? 0xEDB88320 ^ n >>> 1 : n >>> 1; return n; } );
const crc = bytes => { let sum = -1; for ( const b of bytes ) sum = TABLE[ ( sum ^ b ) & 255 ] ^ sum >>> 8; return ~sum >>> 0; };

/** Files kept as they are, one after another, and the list of them: all a zip needs. */
function zip( files ) {
	const parts = [], list = [];
	let at = 0, size = 0;
	const now = new Date(), time = now.getHours() << 11 | now.getMinutes() << 5, date = now.getFullYear() - 1980 << 9 | now.getMonth() + 1 << 5 | now.getDate();
	const head = ( mark, more, [ name, body ], tail ) => {
		const view = new DataView( new ArrayBuffer( more ) );
		view.setUint32( 0, mark, true );
		const o = tail ? 6 : 4;
		if ( tail ) view.setUint16( 4, 20, true );
		view.setUint16( o, 20, true ); view.setUint16( o + 2, 0x800, true ); view.setUint16( o + 6, time, true ); view.setUint16( o + 8, date, true );
		view.setUint32( o + 10, crc( body ), true ); view.setUint32( o + 14, body.length, true ); view.setUint32( o + 18, body.length, true ); view.setUint16( o + 22, name.length, true );
		if ( tail ) view.setUint32( 42, at, true );
		return new Uint8Array( view.buffer );
	};
	for ( const file of files ) {
		const local = head( 0x04034b50, 30, file ), entry = head( 0x02014b50, 46, file, true );
		parts.push( local, file[ 0 ], file[ 1 ] );
		list.push( entry, file[ 0 ] );
		at += local.length + file[ 0 ].length + file[ 1 ].length;
		size += entry.length + file[ 0 ].length;
	}
	const end = new DataView( new ArrayBuffer( 22 ) );
	end.setUint32( 0, 0x06054b50, true ); end.setUint16( 8, files.length, true ); end.setUint16( 10, files.length, true ); end.setUint32( 12, size, true ); end.setUint32( 16, at, true );
	return [ ...parts, ...list, new Uint8Array( end.buffer ) ];
}

// What a sheet may not hold: the control letters XML has no word for.
const safe = text => String( text ).replace( /[\u0000-\u0008\u000B\u000C\u000E-\u001F\uFFFE\uFFFF]/g, '' ).replace( /&/g, '&amp;' ).replace( /</g, '&lt;' ).replace( />/g, '&gt;' ).replace( /"/g, '&quot;' );
const letter = n => ( n > 25 ? letter( Math.floor( n / 26 ) - 1 ) : '' ) + String.fromCharCode( 65 + n % 26 );
const xml = body => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' + body;
const main = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main', rel = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships', pack = 'http://schemas.openxmlformats.org/package/2006/';

/** A number is written as a number; money gets two decimals. Text stays text, so a name like "=1+1" is never worked out. */
function cell( value, r, c, first, money ) {
	const ref = letter( c ) + ( r + 1 );
	if ( value === '' || value == null ) return '';
	if ( typeof value === 'number' && Number.isFinite( value ) ) return `<c r="${ ref }"${ money.has( c ) ? ' s="2"' : '' }><v>${ value }</v></c>`;
	return `<c r="${ ref }" t="inlineStr"${ first ? ' s="1"' : '' }><is><t xml:space="preserve">${ safe( value ).slice( 0, 32000 ) }</t></is></c>`;
}
const sheet = ( { rows, widths, money = [] } ) => xml( `<worksheet xmlns="${ main }"><sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews><cols>${ widths.map( ( w, i ) => `<col min="${ i + 1 }" max="${ i + 1 }" width="${ w }" customWidth="1"/>` ).join( '' ) }</cols><sheetData>${ rows.map( ( row, r ) => `<row r="${ r + 1 }">${ row.map( ( value, c ) => cell( value, r, c, r === 0, new Set( money ) ) ).join( '' ) }</row>` ).join( '' ) }</sheetData>${ rows.length > 1 ? `<autoFilter ref="A1:${ letter( widths.length - 1 ) }${ rows.length }"/>` : '' }</worksheet>` );

/** @param {{name:string,rows:Array<Array>,widths:number[],money?:number[]}[]} sheets The first row of each is its head. */
export function workbook( sheets ) {
	const each = make => sheets.map( ( s, i ) => make( s, i + 1 ) ).join( '' ), text = new TextEncoder();
	const files = {
		'[Content_Types].xml': xml( `<Types xmlns="${ pack }content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>${ each( ( _, n ) => `<Override PartName="/xl/worksheets/sheet${ n }.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>` ) }</Types>` ),
		'_rels/.rels': xml( `<Relationships xmlns="${ pack }relationships"><Relationship Id="rId1" Type="${ rel }/officeDocument" Target="xl/workbook.xml"/></Relationships>` ),
		'xl/workbook.xml': xml( `<workbook xmlns="${ main }" xmlns:r="${ rel }"><sheets>${ each( ( s, n ) => `<sheet name="${ safe( s.name ) }" sheetId="${ n }" r:id="rId${ n }"/>` ) }</sheets></workbook>` ),
		'xl/_rels/workbook.xml.rels': xml( `<Relationships xmlns="${ pack }relationships">${ each( ( _, n ) => `<Relationship Id="rId${ n }" Type="${ rel }/worksheet" Target="worksheets/sheet${ n }.xml"/>` ) }<Relationship Id="rId${ sheets.length + 1 }" Type="${ rel }/styles" Target="styles.xml"/></Relationships>` ),
		'xl/styles.xml': xml( `<styleSheet xmlns="${ main }"><fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts><fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills><borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders><cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs><cellXfs count="3"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/><xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1"/><xf numFmtId="4" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/></cellXfs><cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>` ),
	};
	sheets.forEach( ( s, i ) => { files[ `xl/worksheets/sheet${ i + 1 }.xml` ] = sheet( s ); } );
	return new Blob( zip( Object.entries( files ).map( ( [ name, body ] ) => [ text.encode( name ), text.encode( body ) ] ) ), { type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' } );
}

/** Into the phone's share sheet where a file can be shared, so it goes straight to the accountant; otherwise a download. */
export async function hand( blob, name ) {
	const file = new File( [ blob ], name, { type: blob.type } );
	if ( matchMedia( '(pointer:coarse)' ).matches && navigator.canShare?.( { files: [ file ] } ) ) {
		try { await navigator.share( { files: [ file ] } ); return true; } catch ( error ) { if ( error.name === 'AbortError' ) return false; }
	}
	const link = Object.assign( document.createElement( 'a' ), { href: URL.createObjectURL( blob ), download: name } );
	document.body.append( link );
	link.click();
	link.remove();
	setTimeout( () => URL.revokeObjectURL( link.href ), 60000 );
	return true;
}
