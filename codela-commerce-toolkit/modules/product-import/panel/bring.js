/**
 * Ürünlerini getir (class-bring.php): from Shopier with the owner's key, or from a file read here (sheet.js). First one
 * sees what is coming; then it comes a little at a time, also when the page is closed.
 */
import { get, post, remember, forget } from 'codela-panel/api';
import { esc, icon, money, picture, tap, val, row, info, toggle, group, hint, label, title, ghosts, main, save, field, select, toast } from 'codela-panel/ui';

const here = 'urunler/getir', out = { target: '_blank', rel: 'noopener' };
const alarm = text => `<p class="error" role="alert">${ esc( text ) }</p>`;
const base = { tab: 'urunler', back: here };
const wait = ms => new Promise( done => setTimeout( done, ms ) );
/** What is about to come: { from, name, items, rows, plan } of a file, or { from, job, first } of Shopier. */
let found = null, live = true;

const kept = answer => { remember( 'bring', { job: answer.job } ); return answer; };
const fresh = () => { forget( 'products?' ); forget( 'home' ); forget( 'categories' ); };

/* ------------------------------------------------------------ Where from */

const meter = job => `<div class="meter" role="progressbar" aria-valuemin="0" aria-valuemax="${ job.all }" aria-valuenow="${ job.done }"><i style="width:${ job.all ? Math.max( 3, Math.round( job.done / job.all * 100 ) ) : 3 }%"></i></div>`;
const reasons = { broke: 'Yarıda kaldı', failed: 'Kaydedilemedi' };

const going = job => title( 'Ürünler geliyor', 'Sayfayı kapatabilirsin, gelmeye devam eder.' ) + meter( job )
	+ group( [ info( 'box', 'Gelen', `${ job.done } / ${ job.all }` ) ] ) + ( job.why === 'down' ? hint( 'Shopier biraz bekletiyor, kendiliğinden devam edecek.' ) : '' ) + '<button type="button" class="quiet danger" data-act="stop">Durdur</button>';

const over = job => title( job.made ? `${ job.made } ürün geldi` : 'Yeni ürün gelmedi', job.name ) + ( job.why === 'key' ? alarm( 'Shopier anahtarı kabul etmeyi bıraktı, kalan ürünler gelmedi.' ) : '' )
	+ group( [
		job.had && info( 'check', 'Zaten vardı', String( job.had ) ),
		job.draft && tap( { act: 'open:urunler:draft', cls: 'row' }, icon( 'eye', 21 ) + '<span class="grow">Taslakta bekleyen</span>' + val( String( job.draft ), 'warn' ) + icon( 'next', 16 ) ),
		job.bare && info( 'image', 'Fotoğrafı gelmeyen', String( job.bare ) ),
	] ) + ( job.draft && job.live ? hint( 'Fiyatı olmayan ürün taslakta bekler.' ) : '' )
	+ ( job.missed ? label( `Gelmeyen ${ job.missed } ürün` ) + group( job.bad.map( one => info( '', one.name, reasons[ one.why ] || 'Gelmedi' ) ) ) : '' )
	+ group( [ row( { act: 'anew' }, 'download', 'Başka ürün getir' ), job.made && tap( { act: 'undo', cls: 'row danger' }, icon( 'undo', 21 ) + '<span class="grow">Gelenleri geri al</span>' ) ] )
	+ main( { to: 'urunler' }, 'box', 'Ürünlere bak' );

const undone = job => title( job.state === 'undo' ? 'Geri alınıyor' : 'Geri alındı', job.state === 'undo' ? '' : `${ job.made } ürün çöpe taşındı. Satılmış olanlar kaldı.` ) + ( job.state === 'undo' ? meter( { all: job.all, done: job.made } ) : group( [ row( { act: 'anew' }, 'download', 'Yeniden getir' ) ] ) + main( { to: 'urunler' }, 'box', 'Ürünlere bak' ) );

const chooser = ( markets = {} ) => title( 'Ürünlerini getir', 'Fotoğrafı, fiyatı ve stoğuyla gelir.' ) + group( [
	row( { to: here + '/shopier' }, 'store', 'Shopier' ),
	...Object.entries( markets ).map( ( [ key, name ] ) => row( { act: 'market:' + key }, 'store', name ) ),
	row( { act: 'pick' }, 'receipt', 'Excel ya da CSV dosyası' ),
] ) + hint( 'Trendyol, Hepsiburada, N11, Shopify ya da başka bir panelden indirdiğin ürün listesi de olur.' ) + '<p class="error" role="alert" data-said hidden></p><input type="file" accept=".xlsx,.xls,.csv,.txt" data-photos hidden>';

const trouble = { xls: 'Bu eski bir Excel dosyası. Excel’de “.xlsx” olarak kaydedip yeniden seç.', old: 'Tarayıcın bu dosyayı açamıyor. Dosyayı CSV olarak kaydedip yeniden seç.', big: 'Dosya çok büyük. İkiye bölüp yeniden seç.', empty: 'Dosyada ürün bulunamadı.', kind: 'Bu bir Excel ya da CSV dosyası değil.' };

/** Reads the chosen file and goes on to what is in it; a file that cannot be read is said so under the button. */
async function open( file ) {
	const said = document.querySelector( '[data-said]' ), input = document.querySelector( '[data-photos]' );
	said.hidden = true;
	try {
		const sheet = await import( 'codela-panel/sheet' ), rows = await sheet.read( file ), { head, plan } = sheet.guess( rows );
		found = { from: 'file', name: file.name, rows, head, plan, items: plan.name === undefined ? [] : sheet.gather( rows, { head, plan } ).slice( 0, 2000 ), sheet };
		live = true;
		return 'open:' + here + ( found.items.length && ( plan.price ?? plan.sale ?? plan.old ) !== undefined ? '/bak' : '/sutunlar' );
	} catch ( error ) {
		if ( input ) input.value = '';
		said.textContent = trouble[ error.message ] || 'Dosya açılamadı. Bozuk ya da parolalı olabilir.';
		said.hidden = false;
		return 'none';
	}
}

let asked = false;
export const bring = { tab: 'urunler', back: 'urunler', load: 'bring', ghost: () => ghosts( 3 ),
	view: ( { job, markets } ) => ! job || asked || [ 'fill', 'ready' ].includes( job.state ) ? chooser( markets ) : job.state === 'run' ? going( job ) : job.state === 'done' ? over( job ) : undone( job ),
	files: ( _, [ file ] ) => open( file ),
	async ready( _, { job } ) {
		if ( asked || ! job || ! [ 'run', 'undo' ].includes( job.state ) ) return;
		// While somebody looks, the page does the work itself; otherwise the shop does it by the clock.
		const before = job.done + job.made;
		const now = await post( 'bring/step', { job: job.id } ).catch( () => null );
		if ( ! now ) { await wait( 5000 ); return 'stay'; }
		kept( now );
		if ( ! now.job || ! [ 'run', 'undo' ].includes( now.job.state ) ) fresh();
		else if ( now.job.done + now.job.made === before ) await wait( now.job.why ? 6000 : 1500 );
		return 'stay';
	},
	async act( data, name, value, screen ) {
		const { job, markets } = data;
		if ( name === 'market' && markets?.[ value ] ) {
			const items = [], seen = new Set();
			let more = false, skipped = 0;
			for ( let page = 0; page < 20; page++ ) {
				if ( page && value === 'n11' ) await wait( 1050 );
				const part = await post( 'bring/market', { firm: value, page } );
				for ( const item of part.items ) {
					if ( ! seen.has( item.ref ) ) { items.push( item ); seen.add( item.ref ); }
				}
				skipped += part.skipped || 0;
				more = part.more;
				if ( ! more || items.length >= 2000 ) break;
			}
			if ( ! items.length ) { toast( 'Aktarılabilecek ürün bulunamadı.', 'alert' ); return 'none'; }
			found = { from: value, name: markets[ value ], items: items.slice( 0, 2000 ), limited: more || items.length > 2000, skipped };
			live = false;
			return 'open:' + here + '/bak';
		}
		if ( name === 'pick' ) { screen.querySelector( '[data-photos]' ).click(); return 'none'; }
		if ( name === 'anew' ) { data.markets = ( await get( 'bring' ) ).markets; asked = true; return 'stay'; }
		if ( name === 'stop' ) { kept( await post( 'bring/stop', { job: job.id } ) ); fresh(); toast( 'Durduruldu, gelenler kaldı' ); return 'stay'; }
		if ( name !== 'undo' ) return null;
		const button = screen.querySelector( '[data-act=undo]' );
		if ( ! button.dataset.sure ) { button.dataset.sure = 1; button.querySelector( '.grow' ).textContent = 'Emin misin? Bir daha dokun'; return 'none'; }
		kept( await post( 'bring/undo', { job: job.id } ) );
		return 'stay';
	},
};

/* ------------------------------------------------------------ What is coming */

const cheapest = one => one.options.map( option => +( option.sale || option.price ) ).filter( Boolean ).sort( ( a, b ) => a - b )[ 0 ];
const line = ( { name, photo, price, many } ) => `<div class="item">${ picture( photo ) }<span class="grow"><b>${ esc( name ) }</b><small>${ esc( ( price ? money( +price ) : 'Fiyat yok' ) + ( many > 1 ? ` · ${ many } seçenek` : '' ) ) }</small></span></div>`;

export const look = { ...base,
	view() {
		if ( ! found || found.from === 'file' && ! found.items.length ) return title( 'Ürün bulunamadı', 'Dosyayı yeniden seç.' );
		const file = !! found.items, many = file ? found.items.length : found.job.all;
		const first = file ? found.items.slice( 0, 20 ).map( one => ( { name: one.name, photo: one.photos[ 0 ], price: cheapest( one ), many: one.options.length } ) ) : found.first;
		const unpriced = file ? found.items.filter( one => ! one.options.every( option => option.price ) ).length : 0;
		return title( `${ many } ürün bulundu`, file ? found.name : 'Shopier' ) + group( [
			toggle( 'live', 'eye', 'Hemen yayınla', live ),
			found.from === 'file' && row( { to: here + '/sutunlar' }, 'list', 'Sütunları düzelt' ),
		] ) + hint( ( live ? '' : 'Ürünler taslakta bekler, hazır olunca yayınlarsın. ' ) + ( unpriced ? `${ unpriced } ürünün fiyatı yok, taslakta bekler. ` : '' ) + 'Mağazanda zaten olan ürün ikinci kez gelmez.' )
			+ ( found.limited ? hint( 'İlk 2.000 kayıt incelendi. Kalanları Excel ile getirebilirsin.' ) : '' )
			+ ( found.skipped ? hint( `${ found.skipped } kayıt kapalı ya da eksik olduğu için alınmadı.` ) : '' )
			+ `<div data-list>${ first.map( line ).join( '' ) }</div>` + ( many > first.length ? hint( `ve ${ many - first.length } ürün daha` ) : '' ) + main( { act: 'bring' }, 'download', many > 1 ? `${ many } ürünü getir` : 'Ürünü getir' );
	},
	/** A picture that is not there any more leaves its place empty. */
	ready: screen => screen.querySelectorAll( '.pic img' ).forEach( image => { const drop = () => { image.parentNode.innerHTML = icon( 'image', 22 ); }; image.complete && ! image.naturalWidth && image.src ? drop() : image.addEventListener( 'error', drop ); } ),
	async act( _, name ) {
		if ( name === 'live' ) { live = ! live; return 'stay'; }
		if ( name !== 'bring' ) return null;
		let job = found.job;
		if ( found.items ) {
			( { job } = await post( 'bring/file', { name: found.name, count: found.items.length, live } ) );
			for ( let n = 0; n < found.items.length; n += 25 ) await post( 'bring/items', { job: job.id, items: found.items.slice( n, n + 25 ) } );
		}
		kept( await post( 'bring/go', { job: job.id, live } ) );
		found = null; asked = false;
		return 'replace:' + here;
	},
};

/* ------------------------------------------------------------ A file's columns */

const asks = [ [ 'name', 'Ürün adı' ], [ 'price', 'Satış fiyatı' ], [ 'sale', 'İndirimli fiyat' ], [ 'old', 'Eski fiyat' ], [ 'stock', 'Stok' ], [ 'photo', 'Fotoğraf' ], [ 'sort', 'Kategori' ], [ 'about', 'Açıklama' ], [ 'size', 'Beden' ], [ 'color', 'Renk' ], [ 'group', 'Aynı ürünün kodu' ], [ 'sku', 'Stok kodu' ], [ 'code', 'Barkod' ] ];
export const columns = { ...base, back: () => here + ( found?.items?.length ? '/bak' : '' ),
	view() {
		if ( ! found?.rows ) return title( 'Dosya kapandı', 'Dosyayı yeniden seç.' );
		const { rows, head, plan } = found, sample = rows.slice( head + 1 ).find( row => row.filter( Boolean ).length > 1 ) || [];
		const names = ( rows[ head ] || [] ).map( ( name, at ) => [ at, ( name || `${ at + 1 }. sütun` ) + ( sample[ at ] ? ` (${ String( sample[ at ] ).slice( 0, 24 ) })` : '' ) ] ).filter( ( [ at ] ) => rows[ head ][ at ] || sample[ at ] );
		return title( 'Hangi sütunda ne var?', found.name ) + `<form>${ group( asks.map( ( [ key, name ] ) => {
			const now = plan[ key ], several = Array.isArray( now ) && now.length > 1;
			return select( key, name, several ? 'several' : Array.isArray( now ) ? now[ 0 ] : now ?? '', [ [ '', 'Yok' ], ...( several ? [ [ 'several', `${ now.length } sütun birden` ] ] : [] ), ...names ] );
		} ) ) }${ save( 'Tamam', 'check' ) }</form>`;
	},
	submit( _, data ) {
		const plan = { ...found.plan };
		for ( const [ key ] of asks ) if ( data[ key ] !== 'several' ) { if ( data[ key ] === '' ) delete plan[ key ]; else plan[ key ] = key === 'photo' ? [ +data[ key ] ] : +data[ key ]; }
		if ( plan.name === undefined ) { toast( 'Ürün adının sütununu seç', 'alert' ); return 'none'; }
		found.plan = plan;
		found.items = found.sheet.gather( found.rows, { head: found.head, plan } ).slice( 0, 2000 );
		if ( ! found.items.length ) { toast( 'Bu sütunlarla ürün bulunamadı', 'alert' ); return 'none'; }
		return 'replace:' + here + '/bak';
	},
};

/* ------------------------------------------------------------ Shopier */

export const shopier = { ...base,
	view: () => title( 'Shopier', 'Ürünlerin fotoğraflarıyla gelir. Shopier’deki mağazan aynı kalır.' ) + `<form>${ group( [ field( 'key', 'Kişisel erişim anahtarı', '', { required: true, maxlength: 4000, type: 'password', autocapitalize: 'off', spellcheck: 'false' } ) ] ) }`
		+ hint( 'Anahtarı Shopier panelinde oluşturursun, önce iki adımlı doğrulamayı açman istenir. Ürünler gelince anahtarı sileriz.' ) + group( [ row( { href: 'https://www.shopier.com/', extra: out }, 'monitor', 'Shopier’i aç' ) ] ) + save( 'Ürünlere bak', 'next' ) + '</form>',
	async submit( _, data ) {
		const answer = await post( 'bring/shopier', data );
		found = { from: 'shopier', job: answer.job, first: answer.first }; live = true;
		return 'open:' + here + '/bak';
	},
};

export const routes = [ [ here, bring ], [ here + '/bak', look ], [ here + '/sutunlar', columns ], [ here + '/shopier', shopier ] ];
/** Beside "Ürün ekle". */
export const adds = () => [ { to: here, name: 'Ürünlerini getir', icon: 'download', long: 'Shopier ya da Excel’den getir' } ];
