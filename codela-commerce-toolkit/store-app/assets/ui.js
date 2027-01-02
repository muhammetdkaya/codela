/** The components every screen is made of. They return markup; text is escaped here. */
import { boot } from 'codela-panel/api';
import { icon } from 'codela-panel/icons';

export { icon };
export const esc = value => String( value ?? '' ).replace( /[&<>"']/g, c => ( { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[ c ] ) );
const attrs = list => Object.entries( list ).map( ( [ k, v ] ) => v === false || v == null ? '' : ` ${ k }="${ esc( v === true ? '' : v ) }"` ).join( '' );

export const money = value => {
	const n = Number( value ) || 0, d = Number.isInteger( n ) ? 0 : boot.decimals;
	return n.toLocaleString( 'tr-TR', { minimumFractionDigits: d, maximumFractionDigits: d } ) + ' ' + boot.currency;
};
/** A stored "1249.9" as it is typed here: "1249,9". */
export const typed = value => String( value ?? '' ).replace( '.', boot.comma );

const zone = /^[A-Za-z]/.test( boot.timezone ) ? boot.timezone : undefined;
const format = options => new Intl.DateTimeFormat( 'tr-TR', { timeZone: zone, ...options } );
const dayOf = date => format( { year: 'numeric', month: '2-digit', day: '2-digit' } ).format( date );
/** "13:25", "Dün 13:25", "24 Ara" */
export function when( stamp, long = false ) {
	if ( ! stamp ) return '';
	const date = new Date( stamp * 1000 ), clock = format( { hour: '2-digit', minute: '2-digit' } ).format( date );
	if ( dayOf( date ) === dayOf( new Date() ) ) return ( long ? 'Bugün ' : '' ) + clock;
	if ( dayOf( date ) === dayOf( new Date( Date.now() - 864e5 ) ) ) return 'Dün ' + clock;
	const old = Date.now() - date > 3e10;
	return format( { day: 'numeric', month: long ? 'long' : 'short', ...( old ? { year: 'numeric' } : {} ) } ).format( date ) + ( long ? ' ' + clock : '' );
}

/** "13:25" */
export const clock = stamp => format( { hour: '2-digit', minute: '2-digit' } ).format( new Date( stamp * 1000 ) );
/** The heading over the lines of a day: "Bugün", "Dün", "24 Aralık". */
export function dayName( stamp ) {
	const date = new Date( stamp * 1000 ), key = dayOf( date );
	return key === dayOf( new Date() ) ? 'Bugün' : key === dayOf( new Date( Date.now() - 864e5 ) ) ? 'Dün' : format( { day: 'numeric', month: 'long' } ).format( date );
}

export const picture = ( url, size = 22 ) => `<span class="pic">${ url ? `<img src="${ esc( url ) }" alt="" loading="lazy" decoding="async">` : icon( 'image', size ) }</span>`;

/** A button that does something, or a link to a page of the app (`to`) or outside it (`href`). */
/** A helper's panel leaves out the lines that lead to pages the duty does not have. */
let has = () => true;
export const keepTo = test => { has = test; };
export function tap( { to, href, act, cls = '', extra = {} }, inner ) {
	if ( act ) return `<button type="button" class="${ cls }" data-act="${ esc( act ) }"${ attrs( extra ) }>${ inner }</button>`;
	if ( href ) return `<a class="${ cls }" href="${ esc( href ) }"${ attrs( extra ) }>${ inner }</a>`;
	return `<a class="${ cls }" href="${ esc( boot.base + ( to ? to + '/' : '' ) ) }" data-to="${ esc( to ) }"${ attrs( extra ) }>${ inner }</a>`;
}

export const val = ( text, tone = '' ) => text === '' || text == null ? '' : `<span class="val ${ tone }">${ esc( text ) }</span>`;
export const row = ( target, name, label, value = '' ) => target.to && ! has( target.to ) ? '' : tap( { ...target, cls: 'row ' + ( target.cls || '' ) }, `${ name ? icon( name, 21 ) : '' }<span class="grow">${ esc( label ) }</span>${ value }${ icon( target.href && ! /^(tel|mailto):/.test( target.href ) ? 'out' : 'next', 16 ) }` );
export const info = ( name, label, value, tone = '' ) => `<div class="row">${ name ? icon( name, 21 ) : '' }<span class="grow">${ esc( label ) }</span>${ val( value, tone ) }</div>`;
export const stack = ( name, label, lines ) => `<div class="row stack">${ icon( name, 21 ) }<span class="grow"><small>${ esc( label ) }</small>${ lines.map( esc ).join( '<br>' ) }</span></div>`;
export const toggle = ( act, name, label, on ) => tap( { act, cls: 'row', extra: { role: 'switch', 'aria-checked': String( on ) } }, `${ name ? icon( name, 21 ) : '' }<span class="grow">${ esc( label ) }</span><span class="switch"></span>` );
export const choice = ( act, label, on ) => tap( { act, cls: 'row', extra: { role: 'radio', 'aria-checked': String( on ) } }, `<span class="pick"></span><span class="grow">${ esc( label ) }</span>` );
export const group = ( list, cls = '' ) => { const inner = list.filter( Boolean ).join( '' ); return inner ? `<div class="group ${ cls }">${ inner }</div>` : ''; };
export const hint = text => `<p class="hint">${ esc( text ) }</p>`;
export const title = ( name, sub = '' ) => `<div class="title"><h1 tabindex="-1">${ esc( name ) }</h1>${ sub ? `<p>${ esc( sub ) }</p>` : '' }</div>`;
/** The shop as a visitor first meets it; a tap goes there. */
export const cover = ( { image, title: name, domain } ) => tap( { href: boot.look || boot.home, cls: 'cover' + ( image ? '' : ' plain' ) }, ( image ? `<img src="${ esc( image ) }" alt="">` : '' ) + `<b>${ esc( name || boot.store ) }${ domain ? `<small>${ esc( domain ) }</small>` : '' }</b><span>${ icon( 'eye', 18 ) }${ boot.service ? 'Sitemi gör' : 'Mağazamı gör' }</span>` );
export const blank = ( name, text ) => `<div class="blank">${ icon( name, 30 ) }<span>${ esc( text ) }</span></div>`;
export const ghosts = ( n = 7 ) => '<div aria-hidden="true">' + '<div class="ghost"></div>'.repeat( n ) + '</div><span class="sr" role="status">Yükleniyor</span>';

/** The one main action of a page, at the bottom of the phone screen. */
export const main = ( target, name, label ) => `<div class="cta fixed">${ tap( { ...target, cls: 'primary' }, ( name ? icon( name, 19 ) : '' ) + esc( label ) ) }</div>`;
export const save = ( label = 'Kaydet', name = '' ) => `<div class="cta fixed"><button class="primary" type="submit">${ name ? icon( name, 19 ) : '' }${ esc( label ) }</button></div>`;

export const field = ( name, label, value = '', extra = {} ) => `<label class="field"><span>${ esc( label ) }</span><input name="${ name }" value="${ esc( value ) }" autocomplete="off"${ attrs( extra ) }></label>`;
export const unit = ( name, label, value, sign, extra = {} ) => `<label class="field unit"><span>${ esc( label ) }</span><span><input name="${ name }" value="${ esc( value ) }" autocomplete="off" inputmode="decimal"${ attrs( extra ) }>${ esc( sign ) }</span></label>`;
export const area = ( name, label, value = '', extra = {} ) => `<label class="field tall"><span>${ esc( label ) }</span><textarea name="${ name }"${ attrs( extra ) }>${ esc( value ) }</textarea></label>`;
export const select = ( name, label, value, options, extra = {} ) => `<label class="field pickable"><span>${ esc( label ) }</span><span><select name="${ name }"${ attrs( extra ) }>${ options.map( ( [ key, text ] ) => `<option value="${ esc( key ) }"${ String( key ) === String( value ) ? ' selected' : '' }>${ esc( text ) }</option>` ).join( '' ) }</select>${ icon( 'down', 16 ) }</span></label>`;
/** One of a few answers inside a form: nothing happens until the form is saved. */
export const option = ( name, value, label, on, mark = '' ) => `<label class="row option"><input type="radio" name="${ name }" value="${ esc( value ) }"${ on ? ' checked' : '' }>${ mark }<span class="grow">${ esc( label ) }</span><span class="pick"></span></label>`;
/** A row that takes a file. `data-photos` hands it to the page. */
export const filer = ( name, label, types ) => `<label class="row filer">${ icon( name, 21 ) }<span class="grow">${ esc( label ) }</span>${ icon( 'next', 16 ) }<input type="file" accept="${ types }" data-photos></label>`;
export const label = text => `<h2 class="list-label">${ esc( text ) }</h2>`;
export const stepper = ( name, label, value, extra = {} ) => `<div class="count-line"><span class="grow">${ esc( label ) }</span><span class="stepper"><button type="button" data-step="-1" aria-label="${ esc( label ) }: azalt">${ icon( 'minus', 20 ) }</button><input name="${ name }" value="${ esc( value ?? '' ) }" inputmode="numeric" pattern="[0-9]*" autocomplete="off" aria-label="${ esc( label ) }: adet"${ attrs( extra ) }><button type="button" data-step="1" aria-label="${ esc( label ) }: artır">${ icon( 'plus', 20 ) }</button></span></div>`;

/** The phone's own share sheet; where there is none, or it no longer counts the tap, the link is copied. */
export async function share( url, text = boot.store ) {
	if ( navigator.share ) {
		try { return void await navigator.share( { title: text, url } ); } catch ( error ) { if ( error.name === 'AbortError' ) return; }
	}
	try { await navigator.clipboard.writeText( url ); toast( 'Link kopyalandı' ); } catch { toast( 'Link hazır, yeniden dokun' ); }
}

let timer = 0;
export function toast( text, name = 'check' ) {
	const el = document.getElementById( 'toast' );
	el.innerHTML = icon( name, 18 ) + `<span>${ esc( text ) }</span>`;
	el.classList.add( 'show' );
	clearTimeout( timer );
	timer = setTimeout( () => el.classList.remove( 'show' ), 3200 );
}
export const complain = error => toast( error.message || 'Olmadı. Biraz sonra yeniden dene.', 'alert' );
