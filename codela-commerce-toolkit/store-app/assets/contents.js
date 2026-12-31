/** Vitrin › Sayfa ve yazılar: ordinary pages and blog posts, written as plain text. */
import { boot, post, remember, forget } from 'codela-panel/api';
import { send, types } from 'codela-panel/photo';
import { esc, icon, tap, val, when, row, toggle, group, hint, label, title, blank, ghosts, save, field, area, option, filer, toast } from 'codela-panel/ui';

const tab = boot.service ? 'vitrin/icerik' : 'vitrin';
const path = id => 'contents/' + id;
const line = c => row( { to: 'vitrin/icerik/' + c.id }, c.kind === 'post' ? 'edit' : 'doc', c.title || 'Başlıksız', val( c.visible ? '' : 'Taslak' ) );
export const contents = { tab, back: 'vitrin', load: 'contents', ghost: () => title( 'Sayfa ve yazılar' ) + ghosts( 4 ),
	view( { rows } ) {
		rows = rows.filter( c => ! [ 'Sample Page', 'Hello world!', 'Refund and Returns Policy', 'Privacy Policy' ].includes( c.title ) );
		const pages = rows.filter( c => c.kind === 'page' ), posts = rows.filter( c => c.kind === 'post' );
		return title( 'Sayfa ve yazılar' ) + tap( { to: 'vitrin/icerik/yeni', cls: 'add-line' }, icon( 'plus', 20 ) + '<span>Yeni ekle</span>' ) +
			( pages.length ? label( 'Sayfalar' ) + group( pages.map( line ) ) : '' ) + ( posts.length ? label( 'Blog' ) + group( posts.map( line ) ) : '' ) + ( rows.length ? '' : blank( 'doc', 'Hakkımızda, sık sorulanlar ya da bir blog yazısı ekle.' ) );
	},
};

const how = 'Başlık için satırın başına “# ”, madde için “- ” koy. Boş satır yeni paragraf açar.';
const words = c => [ field( 'title', 'Başlık', c.title, { required: true, maxlength: 200, placeholder: 'Sık sorulanlar' } ), area( 'text', 'Yazı', c.text, { maxlength: 60000, rows: 12 } ) ];
function kept( c, message ) { forget( 'contents' ); forget( 'storefront' ); remember( path( c.id ), c ); toast( message ); return 'stay'; }

export const newContent = { tab, back: 'vitrin/icerik',
	view: () => title( 'Yeni ekle' ) + `<form><div role="radiogroup" aria-label="Ne ekleyeceksin?">${ group( [ option( 'kind', 'page', 'Sayfa', true ), option( 'kind', 'post', 'Blog yazısı', false ) ], 'plain' ) }</div>${ group( words( { title: '', text: '' } ), 'long' ) }${ hint( how ) }${ save( 'Yayınla' ) }</form>`,
	async submit( _, data ) { const made = await post( 'contents', data ); kept( made, 'Yayınlandı' ); return 'replace:vitrin/icerik/' + made.id; } };

export const content = { tab, back: 'vitrin/icerik', load: p => path( p.id ), ghost: () => ghosts( 5 ),
	view( c ) {
		const see = row( { href: c.url, extra: { target: '_blank', rel: 'noopener' } }, 'eye', c.visible ? 'Sitede gör' : 'Önizle' );
		const switches = group( [ toggle( 'visible', 'monitor', 'Yayında', c.visible ), c.menu !== null && c.visible && toggle( 'line', 'list', c.kind === 'post' ? 'Blog menüde görünsün' : 'Menüde görünsün', c.menu ), see ] );
		// Only a post shows its picture on the site.
		const photo = c.kind !== 'post' ? '' : group( [ c.photo && `<div class="shot-box"><img src="${ esc( c.photo ) }" alt=""></div>`, boot.can.upload && filer( 'image', c.photo ? 'Fotoğrafı değiştir' : 'Fotoğraf ekle', types ), c.photo && tap( { act: 'clear', cls: 'row danger' }, icon( 'trash', 21 ) + '<span class="grow">Fotoğrafı kaldır</span>' ) ] );
		const head = title( c.title || 'Başlıksız', c.kind === 'post' ? 'Blog · ' + when( c.at ) : 'Sayfa' ) + switches + photo;
		if ( ! c.editable ) return head + group( [ row( { href: c.edit }, 'edit', 'Yazıyı WordPress’te düzenle' ) ] ) + hint( 'Bu yazıda tablo, kalın yazı ya da özel bir bölüm var. Bozulmaması için orada düzenlenir.' );
		return head + `<form>${ group( words( c ), 'long' ) }${ hint( how ) }<details class="fold"><summary class="row"><span class="grow">Adres</span>${ val( '/' + c.address ) }${ icon( 'down', 16 ) }</summary>${ field( 'address', 'Adres', c.address, { maxlength: 200, autocapitalize: 'off', spellcheck: 'false' } ) }</details>${ c.kind === 'page' ? hint( 'Adresi değiştirirsen sayfanın eski linki çalışmaz.' ) : '' }${ save() }</form>`;
	},
	menu: () => [ { act: 'remove', name: 'Sil', icon: 'trash' } ],
	async act( c, name ) {
		if ( name === 'visible' ) return kept( await post( path( c.id ), { visible: ! c.visible } ), c.visible ? 'Yayından kalktı' : 'Yayında' );
		if ( name === 'line' ) return kept( await post( path( c.id ), { menu: ! c.menu } ), c.menu ? 'Menüden kalktı' : 'Menüye eklendi' );
		if ( name === 'clear' ) return kept( await post( path( c.id ), { photo: 0 } ), 'Fotoğraf kaldırıldı' );
		if ( name === 'remove' ) return 'open:vitrin/icerik/' + c.id + '/sil';
	},
	async files( c, [ file ] ) { const { id } = await send( file ); return kept( await post( path( c.id ), { photo: id } ), 'Fotoğraf eklendi' ); },
	async submit( c, data ) { kept( await post( path( c.id ), data ), 'Kaydedildi' ); return 'stay'; },
};
export const removal = { tab, back: p => 'vitrin/icerik/' + p.id, load: p => path( p.id ), ghost: () => ghosts( 2 ),
	view: c => title( 'Silinsin mi?', c.title ) + hint( 'Siteden ve menüden kalkar. 30 gün WordPress çöp kutusunda durur, istersen geri alırsın.' ) + `<div class="cta open">${ tap( { act: 'yes', cls: 'primary' }, icon( 'trash', 19 ) + 'Sil' ) }</div>`,
	async act( c, name ) { if ( name !== 'yes' ) return null; await post( path( c.id ) + '/remove', {} ); forget( 'contents' ); forget( 'storefront' ); toast( 'Silindi' ); return 'replace:vitrin/icerik'; },
};
