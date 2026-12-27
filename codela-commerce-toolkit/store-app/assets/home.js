/** Panel: today's sales, drawn order by order, and what is waiting for the owner. */
import { boot } from 'codela-panel/api';
import { esc, icon, money, tap, title, blank, ghosts } from 'codela-panel/ui';

const clock = hour => { const m = Math.round( hour * 60 ); return String( Math.floor( m / 60 ) ).padStart( 2, '0' ) + ':' + String( m % 60 ).padStart( 2, '0' ); };
const sum = list => list.reduce( ( total, [ , value ] ) => total + value, 0 );

function change( now, before ) {
	if ( ! before ) return '<span class="delta">&nbsp;</span>';
	const p = Math.round( ( now - before ) / before * 100 ), up = p >= 0;
	return `<span class="delta ${ up ? 'up' : 'down' }">${ icon( up ? 'arrowup' : 'arrowdown', 15 ) }%${ Math.abs( p ) } · dünün bu saatine göre</span>`;
}

/** Monotone curve through the points: it never dips below a sale that happened. */
function smooth( p ) {
	if ( p.length < 3 ) return p;
	const n = p.length, d = [], m = [], out = [];
	for ( let i = 0; i < n - 1; i++ ) d.push( ( p[ i + 1 ][ 1 ] - p[ i ][ 1 ] ) / ( ( p[ i + 1 ][ 0 ] - p[ i ][ 0 ] ) || 1e-6 ) );
	m[ 0 ] = d[ 0 ]; m[ n - 1 ] = d[ n - 2 ];
	for ( let i = 1; i < n - 1; i++ ) m[ i ] = d[ i - 1 ] * d[ i ] <= 0 ? 0 : 2 * d[ i - 1 ] * d[ i ] / ( d[ i - 1 ] + d[ i ] );
	for ( let i = 0; i < n - 1; i++ ) {
		const [ x0, y0 ] = p[ i ], [ x1, y1 ] = p[ i + 1 ], h = x1 - x0;
		for ( let k = 0; k < 12; k++ ) {
			const t = k / 12, a = t * t, b = a * t;
			out.push( [ x0 + h * t, ( 2 * b - 3 * a + 1 ) * y0 + ( b - 2 * a + t ) * h * m[ i ] + ( 3 * a - 2 * b ) * y1 + ( b - a ) * h * m[ i + 1 ] ] );
		}
	}
	out.push( p[ n - 1 ] );
	return out;
}

let knots = [];
function chart( data ) {
	const today = data.today, now = Math.max( data.now, ...today.map( o => o[ 0 ] ) );
	const from = Math.max( 0, Math.min( Math.floor( today[ 0 ]?.[ 0 ] ?? now ) - 1, now - 4 ) ), end = Math.min( 24, now + ( now - from ) * .17 );
	const X = h => ( h - from ) / ( end - from || 1 ) * 100;
	const before = h => sum( data.yesterday.filter( o => o[ 0 ] <= h ) );
	let total = 0;
	const points = [ [ from, 0 ] ];
	knots = [ { x: 0, total: 0, sub: clock( from ) + ' · henüz satış yok', old: before( from ) } ];
	for ( const [ hour, value, name ] of today ) {
		total += value;
		points.push( [ Math.max( hour, points.at( -1 )[ 0 ] + .02 ), total ] );
		knots.push( { x: X( hour ), total, sub: `${ clock( hour ) } · ${ name } +${ money( value ) }`, old: before( hour ) } );
	}
	if ( now - points.at( -1 )[ 0 ] > .05 ) { points.push( [ now, total ] ); knots.push( { x: X( now ), total, sub: '', old: before( now ) } ); }
	// Yesterday as steps at each order, softened by the same curve.
	const ghost = data.yesterday.length ? [ [ from, before( from ) ], ...data.yesterday.filter( o => o[ 0 ] > from && o[ 0 ] < end ).map( o => [ o[ 0 ], before( o[ 0 ] ) ] ), [ end, before( end ) ] ] : null;
	const max = Math.max( total, before( end ), 1 ) * 1.05;
	const at = ( [ x, y ] ) => X( x ).toFixed( 2 ) + ',' + ( 100 - y / max * 100 ).toFixed( 2 );
	const line = smooth( points ).map( at ), last = points.at( -1 ), nowX = X( now );
	knots.forEach( k => { k.top = 100 - k.total / max * 100; } );
	const noon = X( 12 ) > 18 && X( 12 ) < nowX - 16 ? `<span style="left:${ X( 12 ) }%">12:00</span>` : '';
	return `<div class="chart" tabindex="0" role="slider" aria-label="Bugünün satışı" aria-valuemin="1" aria-valuemax="${ knots.length }" aria-valuenow="${ knots.length }" aria-valuetext="${ esc( money( total ) ) }"><div class="plot">
		${ ghost ? `<svg class="old" viewBox="0 0 100 100" preserveAspectRatio="none" aria-hidden="true"><polyline points="${ smooth( ghost ).map( at ).join( ' ' ) }"/></svg><small class="yest" style="top:${ 100 - before( end ) / max * 100 }%">Dün</small>` : '' }
		<div class="fill" style="clip-path:polygon(${ line.map( p => p.split( ',' ).join( '% ' ) + '%' ).join( ',' ) },${ nowX.toFixed( 2 ) }% 100%,0% 100%)"></div>
		<svg viewBox="0 0 100 100" preserveAspectRatio="none" aria-hidden="true"><defs><linearGradient id="ink" gradientUnits="userSpaceOnUse" x1="0" y1="0" x2="${ nowX.toFixed( 1 ) }" y2="0"><stop offset="0" stop-color="var(--amber)" stop-opacity=".15"/><stop offset=".45" stop-color="var(--amber)"/><stop offset="1" stop-color="var(--gold)"/></linearGradient></defs><polyline stroke="url(#ink)" points="${ line.join( ' ' ) }"/></svg>
		<i class="cursor"></i><i class="dot" style="left:${ nowX.toFixed( 2 ) }%;top:${ ( 100 - last[ 1 ] / max * 100 ).toFixed( 2 ) }%"></i>
	</div><div class="axis"><span style="left:0">${ clock( from ) }</span>${ noon }<span class="now" style="left:${ nowX }%">Şimdi</span></div></div>`;
}

/** Reading the chart with a finger or the arrow keys puts that moment into the big number. */
function readable( screen, data ) {
	const el = screen.querySelector( '.chart' );
	if ( ! el ) return;
	const plot = el.querySelector( '.plot' ), dot = el.querySelector( '.dot' ), cursor = el.querySelector( '.cursor' );
	const sub = screen.querySelector( '[data-sub]' ), total = screen.querySelector( '[data-total]' ), delta = screen.querySelector( '[data-delta]' );
	const rest = [ sub.innerHTML, total.innerHTML, delta.innerHTML, dot.style.cssText ];
	let index = knots.length - 1, start = null;
	const show = i => {
		index = Math.max( 0, Math.min( knots.length - 1, i ) );
		const k = knots[ index ];
		el.classList.add( 'reading' );
		cursor.style.left = dot.style.left = k.x + '%'; dot.style.top = k.top + '%';
		if ( k.sub ) sub.textContent = k.sub; else sub.innerHTML = rest[ 0 ];
		total.textContent = money( k.total ); delta.innerHTML = change( k.total, k.old );
		el.setAttribute( 'aria-valuenow', index + 1 ); el.setAttribute( 'aria-valuetext', money( k.total ) + ( k.sub ? ', ' + k.sub : '' ) );
	};
	const end = () => { el.classList.remove( 'reading' ); [ sub.innerHTML, total.innerHTML, delta.innerHTML, dot.style.cssText ] = rest; index = knots.length - 1; start = null; };
	const near = x => { const r = plot.getBoundingClientRect(), at = ( x - r.left ) / r.width * 100; show( knots.reduce( ( best, k, i ) => Math.abs( k.x - at ) < Math.abs( knots[ best ].x - at ) ? i : best, 0 ) ); };
	el.addEventListener( 'pointerdown', e => { start = { x: e.clientX, y: e.clientY }; } );
	el.addEventListener( 'pointermove', e => {
		if ( e.pointerType === 'mouse' ) return near( e.clientX );
		if ( start && ( el.classList.contains( 'reading' ) || Math.abs( e.clientX - start.x ) > 5 && Math.abs( e.clientX - start.x ) > Math.abs( e.clientY - start.y ) ) ) near( e.clientX );
	} );
	for ( const name of [ 'pointerup', 'pointercancel', 'pointerleave', 'blur' ] ) el.addEventListener( name, end );
	el.addEventListener( 'keydown', e => {
		const step = { ArrowLeft: -1, ArrowRight: 1 }[ e.key ];
		if ( step ) { e.preventDefault(); show( index + step ); }
	} );
}

function job( item ) {
	const text = {
		ready: () => [ 'truck', '', `${ item.count } sipariş hazırlanacak`, item.orders.map( n => '#' + n ).join( ', ' ), item.count === 1 ? 'Aç' : 'Hazırla', 'siparisler?ready' ],
		reply: () => [ 'inbox', '', `${ item.count } müşteri cevap bekliyor`, item.names.join( ', ' ), 'Cevapla', item.count === 1 ? 'mesajlar/' + item.id : 'mesajlar' ],
		wait: () => [ 'bank', '', `${ item.count } sipariş ödeme bekliyor`, item.orders.map( n => '#' + n ).join( ', ' ), 'Kontrol et', 'siparisler?wait' ],
		stock: () => [ 'box', item.left > 0 ? '' : 'red', item.left > 0 ? `${ item.name } azaldı` : `${ item.name } tükendi`, item.options.length ? item.options.map( o => o.name + ': ' + ( o.left > 0 ? o.left + ' adet' : 'yok' ) ).join( ', ' ) : item.left > 0 ? item.left + ' adet kaldı' : 'Mağazada satılmıyor', 'Stok yaz', `urunler/${ item.product }/stok` ],
	}[ item.kind ]?.();
	if ( ! text ) return '';
	const [ name, tone, head, sub, label, to ] = text, [ path, filter ] = to.split( '?' );
	return tap( filter ? { act: `open:${ path }:${ filter }`, cls: 'job ' + tone } : { to: path, cls: 'job ' + tone }, `<i>${ icon( name, 22 ) }</i><span class="grow">${ esc( head ) }<small>${ esc( sub ) }</small></span><span>${ label }</span>` );
}

/** Before the first order the page asks for one thing: whatever still keeps the shop from selling. */
function firstDay( { all, live } ) {
	const go = ( target, name, label ) => `<div class="cta">${ tap( { ...target, cls: 'primary' }, icon( name, 19 ) + label ) }</div>`;
	if ( ! all && boot.can.publish ) return title( 'İlk ürününü ekle', 'Fotoğrafını çek, adını ve fiyatını yaz.' ) + go( { to: 'urunler/yeni' }, 'plus', 'Ürün ekle' );
	if ( ! all ) return title( 'Henüz ürün yok', 'Ürün eklenince satış başlayabilir.' );
	if ( ! live ) return title( 'Ürünün satışa kapalı', 'Yayına alınca müşterilerin görür.' ) + go( { act: 'open:urunler:draft' }, 'box', 'Ürünlere git' );
	return title( 'Mağazan hazır', 'İlk siparişin gelince satışların burada görünür.' ) + `<div class="cta">${ tap( { href: boot.home, cls: 'outline' }, icon( 'eye', 19 ) + 'Mağazamı gör' ) }</div>`;
}

export const home = {
	load: 'home',
	ghost: () => '<div class="ghost-big" aria-hidden="true"></div>' + ghosts( 3 ),
	view( data ) {
		const total = sum( data.today ), before = sum( data.yesterday.filter( o => o[ 0 ] <= data.now ) ), jobs = data.jobs.map( job ).filter( Boolean );
		const top = data.orders
			? `<div class="sales" aria-live="off"><small data-sub>Bugün · ${ data.count } sipariş</small><strong data-total>${ money( total ) }</strong><span data-delta>${ change( total, before ) }</span></div>${ chart( data ) }`
			: firstDay( data.products );
		if ( ! data.orders && ! jobs.length ) return top;
		return top + `<h2>Brain önerileri</h2>` + ( jobs.slice( 0, 4 ).join( '' ) || blank( 'check', 'Bekleyen iş yok.' ) );
	},
	ready: readable,
};
