/** What a product is (goods, a service, a file) and how Google shows it. */
import { post, upload } from 'codela-panel/api';
import { esc, icon, tap, group, hint, save, field, area, filer, blank } from 'codela-panel/ui';
import { child, store, at } from 'codela-panel/products';

const path = p => 'products/' + p.id;
const kinds = [ [ 'goods', 'Ürün', 'Kargoyla gider' ], [ 'service', 'Hizmet ya da ders', 'Kargo ve açık adres sorulmaz' ], [ 'file', 'Dosya', 'Ödeyen indirir: kalıp, e-kitap, tasarım' ] ];

export const kind = child( 'Tür', p => `<form data-form="kind"><div role="radiogroup" aria-label="Tür">${ group( kinds.filter( k => k[ 0 ] !== 'file' || ! p.variants.length ).map( ( [ key, name, sub ] ) => `<label class="row option"><input type="radio" name="kind" value="${ key }"${ p.kind === key ? ' checked' : '' }><span class="grow">${ name }<small>${ sub }</small></span><span class="pick"></span></label>` ), 'plain' ) }</div>${ save() }</form>`, {
	// A file is asked for first; the product becomes one when it is there.
	submit: ( p, data ) => data.kind === 'file' && ! p.files.length ? 'replace:' + at( p ) + '/dosya' : post( path( p ) + '/kind', data ).then( answer => store( answer ) ),
} );

export const file = child( 'Dosya', p => ( p.files.length ? group( p.files.map( f => `<div class="row">${ icon( 'doc', 21 ) }<span class="grow">${ esc( f.name ) }</span>${ tap( { act: 'drop:' + f.id, cls: 'end', extra: { 'aria-label': 'Dosyayı kaldır: ' + f.name } }, icon( 'x', 20 ) ) }</div>` ) ) : blank( 'doc', 'Müşterinin indireceği dosyayı ekle.' ) ) +
	group( [ filer( 'plus', p.files.length ? 'Dosya ekle' : 'Dosya seç', '.pdf,.zip,.epub,.mp3,.m4a,.wav,.mp4,.jpg,.jpeg,.png,.docx,.xlsx,.pptx' ) ] ) + hint( 'PDF, ZIP, ses, video, görsel ya da Office dosyası. Müşteriye ödemesi geçince link gider.' ), {
	async files( p, list ) {
		let answer;
		for ( const one of list ) answer = await upload( path( p ) + '/file', 'file', one, one.name );
		store( answer, list.length > 1 ? list.length + ' dosya eklendi' : 'Dosya eklendi' );
		return 'stay';
	},
	act: ( p, name, id ) => name === 'drop' ? post( path( p ) + '/file/drop', { file: id } ).then( answer => { store( answer, 'Dosya kaldırıldı' ); return 'stay'; } ) : null,
} );

/** The result as people see it, while it is written. */
const shown = ( g, title, text, address ) => `<small>${ esc( g.site ) } › ${ esc( address || g.address ) }</small><b>${ esc( title || g.auto[ 0 ] ) }</b><span>${ esc( text || g.auto[ 1 ] || 'Açıklama yazmazsan Google sayfadan kendi seçer.' ) }</span>`;
export const google = child( 'Google görünümü', ( { google: g } ) => `<form data-form="google"><div class="group found">${ shown( g, g.title, g.description, g.address ) }</div>${ group( [ field( 'title', 'Başlık', g.title, { maxlength: 70, placeholder: g.auto[ 0 ] } ), area( 'description', 'Açıklama', g.description, { maxlength: 160, placeholder: g.auto[ 1 ] || 'Kısaca ne olduğunu yaz' } ), field( 'address', 'Adres', g.address, { required: true, maxlength: 100, autocapitalize: 'off', spellcheck: 'false' } ) ] ) }${ hint( 'Boş bıraktığın yerde ürünün kendi yazısı görünür. Adresi değiştirirsen eski linkler yenisine gider.' ) }${ save() }</form>`, {
	ready( screen, { google: g } ) {
		const form = screen.querySelector( 'form' ), box = form.querySelector( '.found' );
		form.addEventListener( 'input', () => { box.innerHTML = shown( g, form.elements.title.value, form.elements.description.value, form.elements.address.value ); } );
	},
	submit: ( p, data ) => post( path( p ) + '/google', data ).then( answer => store( answer ) ),
} );
