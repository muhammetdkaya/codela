/** Ayarlar: the shop's own details, whether it is open, and what the owner is told about. */
import { boot, post, remember, forget } from 'codela-panel/api';
import { esc, icon, tap, val, row, toggle, group, hint, title, ghosts, save, field, area, select, option, toast, label, stack } from 'codela-panel/ui';
import { phoneRow } from 'codela-panel/phone';

const load = () => 'settings';
const place = boot.service ? 'Site' : 'Mağaza';
function kept( data, message = 'Kaydedildi', next = 'back' ) {
	remember( 'settings', data );
	toast( message );
	if ( data.store.name !== boot.store ) {
		boot.store = data.store.name;
		const head = document.querySelector( '.menu-head' );
		head.querySelector( 'b' ).textContent = boot.store;
		head.querySelector( 'i' ).textContent = letter( boot.store );
	}
	return next;
}
const letter = name => ( [ ...String( name ).trim() ][ 0 ] || 'M' ).toLocaleUpperCase( 'tr' );
const child = page => ( { tab: 'ayarlar', back: 'ayarlar', load, ghost: () => ghosts( 4 ), ...page } );

export const status = child( { back: 'ayarlar/magazam',
	view: s => title( place + ' durumu' ) + `<form data-form="status"><div role="radiogroup" aria-label="${ place } durumu">${ group( [ option( 'open', '1', 'Açık', s.open ), option( 'open', '', 'Çok yakında', ! s.open ) ], 'plain' ) }</div>
		${ hint( ( boot.service ? 'Açıkken herkes siteni gezer.' : 'Açıkken herkes mağazanı gezer ve sipariş verir.' ) + ' “Çok yakında”da ziyaretçi yalnız bekleme sayfasını görür.' ) }${ save() }</form>`,
	submit: ( _, data ) => post( 'settings/status', { open: data.open === '1' } ).then( answer => kept( answer, ( boot.service ? 'Siten' : 'Mağazan' ) + ( answer.open ? ' açık' : ' “Çok yakında”da' ) ) ),
} );

/** "+905320000000" as it is read here: "0532 000 00 00". */
const spoken = phone => /^\+90\d{10}$/.test( phone ) ? phone.replace( /^\+90(\d{3})(\d{3})(\d{2})(\d{2})$/, '0$1 $2 $3 $4' ) : phone;
function publicFields( c ) {
	if ( ! c ) return '';
	return group( [
		field( 'phone', 'Telefon', spoken( c.phone ), { type: 'tel', maxlength: 24 } ),
		field( 'whatsapp', 'WhatsApp', spoken( c.whatsapp ), { type: 'tel', maxlength: 24 } ),
		'hours' in c && area( 'hours', 'Çalışma saatleri', c.hours, { maxlength: 300 } ),
	] ) + '<details class="gizli"><summary class="group"><span class="row">' + icon( 'eye', 21 ) + '<span class="grow">Sitedeki e-posta ve adres</span>' + icon( 'next', 16 ) + '</span></summary>' +
		group( [
			field( 'publicEmail', 'E-posta', c.email, { type: 'email', inputmode: 'email', autocapitalize: 'off' } ),
			field( 'district', 'İlçe', c.district, { maxlength: 80 } ), field( 'region', 'Şehir', c.region, { maxlength: 80 } ),
			'address' in c && area( 'publicAddress', 'Açık adres', c.address, { maxlength: 500 } ),
		] ) + hint( 'Boş bıraktığın sitede görünmez.' ) + '</details>';
}
export const store = child( { back: 'ayarlar/magazam',
	view: ( { store: s, states, contact } ) => title( place + ' ve iletişim bilgileri' ) + `<form data-form="store">${ group( [ field( 'name', place + ' adı', s.name, { required: true, maxlength: 100 } ), field( 'email', 'E-posta', s.email, { type: 'email', required: true, inputmode: 'email', autocapitalize: 'off' } ) ] ) }
		${ group( [ field( 'address', 'Adres', s.address, { required: true, maxlength: 200 } ), field( 'city', 'İlçe', s.city, { maxlength: 60 } ), select( 'state', 'İl', s.state, [ [ '', 'Seç' ], ...states.map( x => [ x.code, x.name ] ) ], { required: true } ), field( 'postcode', 'Posta kodu', s.postcode, { inputmode: 'numeric', maxlength: 10 } ) ] ) }
		${ publicFields( contact ) }${ save() }</form>`,
	async submit( data, values, form ) {
		// Never publish private store details or rewrite the other record for a single change.
		const { phone, whatsapp, hours, publicEmail, district, region, publicAddress, ...store } = values;
		const changed = key => {
			const el = form.elements.namedItem( key );
			return el && ( el.type === 'select-one' ? el.value !== data.store.state : el.value !== el.defaultValue );
		};
		let fresh = data;
		const updateStore = Object.keys( store ).some( changed );
		if ( updateStore ) fresh = await post( 'settings/store', store );
		if ( data.contact && [ 'phone', 'whatsapp', 'hours', 'publicEmail', 'district', 'region', 'publicAddress' ].some( changed ) ) {
			try {
				fresh = await post( 'settings/contact', { phone, whatsapp, hours, email: publicEmail, district, region, address: publicAddress } );
				forget( 'storefront' );
			} catch ( error ) {
				if ( updateStore ) {
					remember( 'settings', fresh );
					error.message = place + ' kaydedildi. İletişim bilgileri kaydedilemedi. ' + error.message;
				}
				throw error;
			}
		}
		return kept( fresh );
	},
} );

const told = [ [ 'order', 'bag', 'Yeni sipariş' ], [ 'cancelled', 'x', 'İptal edilen sipariş' ], [ 'failed', 'card', 'Alınamayan ödeme' ], [ 'low', 'box', 'Stok azalınca' ], [ 'out', 'alert', 'Stok bitince' ] ];
export const notices = child( {
	view: ( { notices: n } ) => title( 'Bildirimler' ) + group( [ phoneRow(), row( { to: 'ayarlar/bildirimler/adres' }, 'mail', 'E-postan', val( n.to ) ) ] ) + label( 'E-postana gelenler' ) + group( told.filter( ( [ key ] ) => key in n ).map( ( [ key, name, text ] ) => toggle( 'tell:' + key, name, text, n[ key ] ) ) ),
	act: ( { notices: n }, name, key ) => name === 'tell' ? post( 'settings/notices', { [ key ]: ! n[ key ] } ).then( answer => kept( answer, answer.notices[ key ] ? 'E-posta gelecek' : 'E-posta gelmeyecek', 'stay' ) ) : null,
} );
export const mailbox = child( { back: 'ayarlar/bildirimler',
	view: ( { notices: n } ) => title( 'E-postan', 'Bildirimler' ) + `<form data-form="mailbox">${ group( [ field( 'to', 'E-posta', n.to, { required: true, inputmode: 'email', autocapitalize: 'off', maxlength: 254 } ) ] ) }${ hint( 'Birden çok adresi virgülle ayır.' ) }${ save() }</form>`,
	submit: ( _, data ) => post( 'settings/notices', data ).then( answer => kept( answer ) ),
} );

/** The look of the app is kept in this phone, so app.js hands it over. */
export const profile = ( looks, choose ) => child( {
	view: ( { user } ) => title( 'Profil ve görünüm' ) + `<div class="group who"><i>${ esc( letter( user.name ) ) }</i><span class="grow"><b>${ esc( user.name ) }</b><small>${ esc( user.email ) }</small></span></div>` + looks() + group( [ boot.account && row( { href: boot.account }, 'brand', 'Codela hesabım' ), tap( { href: boot.logout, cls: 'row' }, icon( 'logout', 21 ) + '<span class="grow">Oturumdan çık</span>' ) ] ),
	act: ( _, name, value ) => { if ( name === 'theme' ) { choose( value ); return 'stay'; } },
} );

/** What the sales contract prints about the seller. */
export const seller = child( { back: 'ayarlar/magazam',
	view: ( { seller: x, etbis: e } ) => ! x
		? title( 'Satıcı bilgileri', 'Bu ayar şu anda kapalı.' ) + group( [ row( { to: 'ayarlar/a/kvkk' }, 'shield', 'Yasal metinler' ), row( { to: 'ayarlar' }, 'store', 'Ayarlara dön' ) ] )
		: title( 'Satıcı bilgileri', 'Müşterin satış sözleşmesinde bunu görür.' ) + `<form data-form="seller">${ group( [ field( 'legal_name', 'Ad veya unvan', x.legal_name, { required: true, maxlength: 200 } ), area( 'address', 'Adres', x.address, { required: true, maxlength: 500 } ), field( 'phone', 'Telefon', x.phone, { type: 'tel', maxlength: 40 } ), field( 'email', 'E-posta', x.email, { type: 'email', inputmode: 'email', autocapitalize: 'off' } ) ] ) }
		${ group( [ field( 'tax_office', 'Vergi dairesi', x.tax_office, { maxlength: 100 } ), field( 'tax_number', 'Vergi no', x.tax_number, { inputmode: 'numeric', maxlength: 20 } ), field( 'mersis_number', 'MERSİS no', x.mersis_number, { inputmode: 'numeric', maxlength: 24, placeholder: 'Varsa' } ) ] ) }${ save() }</form>` + group( [ row( { to: 'ayarlar/etbis' }, 'shield', 'ETBİS kaydı', val( e?.url ? 'Eklendi' : 'Ekle' ) ) ] ),
	submit: ( _, data ) => post( 'settings/seller', data ).then( answer => kept( answer ) ),
} );

/** The state's register of shopping sites: done there, shown here. */
const step = ( n, name, text ) => `<div class="row step"><i>${ n }</i><span class="grow">${ esc( name ) }<small>${ esc( text ) }</small></span></div>`;
export const etbis = child( { back: 'ayarlar/satici',
	view( { etbis: e, domain } ) {
		if ( ! e ) return title( 'ETBİS kaydı' );
		const out = { target: '_blank', rel: 'noopener' };
		if ( e.url ) return title( 'ETBİS kaydı', 'Mağazanın en altında görünür.' ) + group( [ row( { href: e.url, extra: out }, 'check', 'Kaydını gör' ) ] ) + '<button type="button" class="quiet danger" data-act="unlink">Linki kaldır</button>';
		return title( 'ETBİS kaydı', 'Ticaret Bakanlığı’nın internetten satış yapan siteler için kaydı.' ) + group( [ step( 1, 'ETBİS’e gir', 'e-Devlet şifrenle girersin' ), step( 2, 'Siteni ekle', domain ), step( 3, 'Verdiği linki buraya yapıştır', 'Müşterin sitenin kayıtlı olduğunu görür' ) ] )
			+ group( [ row( { href: e.site, extra: out }, 'monitor', 'ETBİS’i aç' ) ] ) + `<form data-form="etbis">${ group( [ field( 'link', 'Link', '', { required: true, autocapitalize: 'off', spellcheck: 'false', placeholder: 'eticaret.gov.tr/…' } ) ] ) }${ hint( 'Sana gerekli mi, emin değilsen muhasebecine sor.' ) }${ save() }</form>`
			+ ( e.skip ? '' : '<button type="button" class="quiet" data-act="skip">Bana gerekmiyor</button>' );
	},
	submit: ( _, data ) => post( 'settings/etbis', { link: data.link } ).then( answer => { forget( 'home' ); return kept( answer, 'ETBİS linkin eklendi' ); } ),
	act: ( _, name ) => name === 'skip' ? post( 'settings/etbis', { skip: true } ).then( answer => { forget( 'home' ); return kept( answer, 'Bir daha hatırlatmayız' ); } ) : name === 'unlink' ? post( 'settings/etbis', { link: '' } ).then( answer => kept( answer, 'Link kaldırıldı', 'stay' ) ) : null,
} );

const regions = { TR: 'Türkiye', EU: 'Avrupa Birliği', US: 'Amerika', global: 'Diğer ülkeler' };
const technicalPage = page => child( { load: 'technical', back: 'ayarlar/teknik', ...page } );
const action = ( act, glyph, name ) => tap( { act, cls: 'row' }, icon( glyph, 21 ) + '<span class="grow">' + esc( name ) + '</span>' );
const danger = ( act, name ) => tap( { act, cls: 'quiet danger' }, esc( name ) );
async function adminCall( d, action, body = {} ) {
	const response = await fetch( d.ajax, { method: 'POST', credentials: 'same-origin', cache: 'no-store',
		body: new URLSearchParams( { action: 'codela_' + action, nonce: d.identity, ...body } ) } );
	const result = await response.json();
	if ( ! result.success ) throw new Error( result.data?.message || 'İşlem tamamlanamadı.' );
	return result.data;
}
async function changeTechnical( d, key, value = '' ) {
	const next = await post( 'technical', { key, value } );
	Object.assign( d, next );
	remember( 'technical', d );
	toast( key === 'updates' ? ( d.plugin || d.theme ? 'Yeni sürüm var' : 'Yeni sürüm yok' ) : 'Kaydedildi' );
	return key === 'region' ? 'back' : 'stay';
}
const dashboard = technicalPage( {
	back: boot.duty && boot.duty !== 'manager' ? 'hesabim' : 'ayarlar/magazam',
	view: d => title( 'Teknik ayarlar', 'Yalnız site yöneticisi görür.' ) + group( [
		row( { to: 'ayarlar/teknik/bolge' }, 'map', 'Bölge ve hazır metinler', val( regions[ d.region ] ) ),
		row( { to: 'ayarlar/teknik/sifreleme' }, 'lock', 'Müşteri bilgilerini şifrele', d.encrypted ? val( 'Açık' ) : val( 'Kapalı', 'warn' ) ),
		row( { to: 'ayarlar/teknik/hatalar' }, 'alert', 'Hatalar', d.errors.length ? val( String( d.errors.length ) ) : '' ),
		row( { to: 'ayarlar/teknik/guncelleme' }, 'refresh', 'Güncellemeler', val( d.plugin || d.theme ? 'Yeni sürüm' : 'Güncel' ) ),
	] ) + group( [ d.ajax && row( { to: 'ayarlar/teknik/tur' }, 'store', 'Site ne yapıyor', val( kinds[ d.kind ] ) ), ! boot.service && row( { to: 'ayarlar/baglantilar' }, 'link', 'Bütün bağlantılar' ) ] ) + ( d.forms ? group( [
		...Object.keys( d.forms ).map( slug => row( { to: 'ayarlar/teknik/ayar/' + slug }, 'code', technicalNames[ slug ] ) ),
		d.buyer && row( { to: 'ayarlar/teknik/alici' }, 'people', 'Sözleşmedeki alıcı bilgileri' ),
		d.legacy && row( { to: 'ayarlar/teknik/arsiv' }, 'doc', 'Eski sözleşmeleri içe al' ),
		'media' in d && row( { to: 'ayarlar/teknik/gorsel' }, 'image', 'Görsel iyileştirme' ),
	] ) : '' ) + ( ! d.ajax ? '' : d.plan ?
		'<form>' + hint( 'Ana sayfa ve menü atamalarını geri alır. İçerikler korunur.' ) + group( [ field( 'confirmation', 'SIFIRLA yaz', '', { required: true, pattern: 'SIFIRLA' } ) ] ) + save( 'Siteyi başa döndür' ) + '</form>' : danger( 'basa', 'Siteyi başa döndür' ) ),
	async act( d, n ) {
		if ( n !== 'basa' ) return;
		d.plan = await adminCall( d, 'preset_reset', { nonce: d.reset, operation: 'plan', preset: d.preset } );
		return 'stay';
	},
	async submit( d, form ) {
		await adminCall( d, 'preset_reset', { nonce: d.reset, operation: 'execute', mode: 'assignments', signature: d.plan.signature, preset: d.preset, confirmation: form.confirmation } );
		forget( 'settings' ); forget( 'technical' ); toast( 'Atamalar geri alındı' ); return 'back';
	},
} );
const kinds = { shop: 'Ürün satıyor', service: 'Hizmet veriyor' };
/** Which panel the owner has. Nothing is deleted: what a shop has recorded is there again when it is turned back. */
const siteKind = technicalPage( {
	view: d => title( 'Site ne yapıyor' ) + ( d.ajax ? '<form><div role="radiogroup" aria-label="Site ne yapıyor">' + group( Object.entries( kinds ).map( ( [ k, n ] ) => option( 'kind', k, n, d.kind === k ) ), 'plain' ) + '</div>' +
		hint( 'Hizmet veren sitenin panelinde sipariş, ürün ve kargo yerine teklif istekleri görünür. Hiçbir kayıt silinmez.' ) + save() + '</form>' : '' ),
	async submit( d, form ) {
		await post( 'technical', { key: 'store_app_kind', value: form.kind } );
		// The menus are printed with the page.
		location.assign( boot.base );
		return 'none';
	},
} );
const region = technicalPage( {
	view: d => title( 'Bölge ve hazır metinler', 'Mesajlar ve faturalar buna göre yazılır.' ) +
		( d.ajax ? '<form><div role="radiogroup" aria-label="Bölge">' + group( Object.entries( regions ).map( ( [ k, n ] ) => option( 'bolge', k, n, d.region === k ) ), 'plain' ) + '</div>' +
			label( 'Hazır metinler' ) + group( [ action( 'fill', 'plus', 'Boş kalanları doldur' ), action( 'overwrite', 'refresh', 'Hepsini hazır metne çevir' ) ] ) +
			hint( 'İkincisi senin yazdıklarının üstüne yazar.' ) + save() + '</form>' : group( [ stack( 'map', 'Bölge', [ regions[ d.region ] ] ) ] ) ),
	submit: ( d, form ) => changeTechnical( d, 'region', form.bolge ),
	async act( d, mode, value, screen ) {
		if ( screen.querySelector( 'input:checked' )?.value !== d.region ) return toast( 'Önce bölgeyi kaydet.' );
		if ( mode === 'overwrite' && ! confirm( 'Yazdıklarının üstüne yazılsın mı?' ) ) return;
		const result = await adminCall( d, 'apply_presets', { mode, _wpnonce: d.apply } );
		forget( 'settings' ); forget( 'modules' ); toast( result.applied ? 'Metinler yenilendi' : 'Boş metin yoktu' );
	},
} );
const errors = technicalPage( {
	view: d => title( 'Hatalar' ) + group( d.errors.length ? d.errors.map( e => stack( 'alert', e.time + ' · ' + e.source, [ e.event ] ) ) :
		[ '<div class="row">' + icon( 'check', 21 ) + '<span class="grow">Kayıtlı hata yok</span></div>' ] ) +
		( d.ajax ? group( [ toggle( 'mail', 'mail', 'Hata olunca e-posta gelsin', d.mail ), toggle( 'debug', 'code', 'Ayrıntılı kayıt tut', d.debug ) ] ) +
			hint( 'Yalnız bir sorunu ararken aç.' ) + ( d.errors.length ? danger( 'seen', 'Kayıtları temizle' ) : '' ) : '' ),
	act: ( d, name ) => changeTechnical( d, name === 'mail' ? 'error_mail' : name, d[ name ] ? '0' : '1' ),
} );
const updates = technicalPage( {
	view: d => title( 'Güncellemeler' ) + group( [ [ 'brand', 'Codela', d.plugin ], [ 'template', 'Codela teması', d.theme ] ].map( ( [ i, n, newer ] ) =>
		'<div class="row">' + icon( i, 21 ) + '<span class="grow">' + n + '</span>' + val( newer ? 'Yeni sürüm' : 'Güncel' ) + '</div>' ) ) +
		( d.ajax ? group( [ action( 'updates', 'refresh', 'Yeniden bak' ) ] ) : '' ),
	act: d => changeTechnical( d, 'updates' ),
} );
const encryption = technicalPage( {
	view: d => title( 'Müşteri bilgilerini şifrele', 'TC ve vergi numaraları, sözleşme dosyaları.' ) + ( d.encrypted ?
		group( [ stack( 'people', 'Kimlik numaraları', [ 'Şifreli' ] ), stack( 'doc', 'Sözleşme dosyaları', [ d.pdf ? 'Anahtar hazır' : 'Anahtar bekleniyor' ] ) ] ) +
			( d.ajax ? group( [ d.pdf && action( 'yedek', 'download', 'Sözleşme anahtarının yedeğini indir' ) ] ) + hint( 'Yedeği sitenin dışında sakla. Kaybolursa bu bilgiler bir daha açılmaz.' ) + danger( 'kapat', 'Şifrelemeyi kapat' ) : '' ) :
		group( [ step( 1, 'Yedek anahtarı indir', 'Sitenin dışında sakla' ), step( 2, 'Aynı dosyayı geri seç', 'Yedeğin sağlam mı diye bakılır' ), step( 3, 'Şifreleme açılır', 'Yeni siparişler şifreli saklanır' ) ] ) +
			( ! d.ajax ? '' : '<div class="cta open">' + ( d.generation ? '<label class="primary">Aynı dosyayı geri seç<input type="file" hidden data-photos accept=".json"></label>' :
				tap( { act: 'kur', cls: 'primary' }, icon( 'lock', 19 ) + 'Kurmaya başla' ) ) + '</div>' ) + hint( 'Anahtar kaybolursa şifrelenen bilgiler bir daha açılmaz.' ) ),
	async act( d, name ) {
		if ( name === 'kapat' ) {
			if ( ! confirm( 'Şifreleme kapatılsın mı?' ) ) return;
			const state = await adminCall( d, 'identity_deactivate' );
			d.encrypted = state.active;
			return 'stay';
		}
		if ( d.ready && name === 'kur' ) {
			const state = await adminCall( d, 'identity_activate' );
			d.encrypted = state.active;
			return 'stay';
		}
		const file = await adminCall( d, name === 'yedek' ? 'private_pdf_key_export' : 'identity_generate' );
		const a = document.createElement( 'a' );
		a.href = URL.createObjectURL( new Blob( [ file.backup_json || JSON.stringify( file ) ], { type: 'application/json' } ) );
		a.download = name === 'yedek' ? 'codela-pdf-yedek.json' : 'codela-yedek.json'; a.click(); setTimeout( () => URL.revokeObjectURL( a.href ), 5000 );
		d.generation = file.generation_token;
		return 'stay';
	},
	async files( d, files ) {
		if ( ! d.generation || files[ 0 ].size > 65536 ) throw new Error( 'İndirdiğin dosyayı seç.' );
		const backup = await files[ 0 ].text();
		const verified = await adminCall( d, 'identity_verify_backup', { generation_token: d.generation, backup } );
		delete d.generation;
		await adminCall( d, 'identity_write_wpconfig', { write_token: verified.write_token, backup } );
		const state = await adminCall( d, 'identity_activate' );
		d.encrypted = state.active;
		toast( 'Şifreleme açıldı' );
		return 'stay';
	},
} );
const technicalNames = {
	brain: 'Brain yetkisi ve uyarılar', design: 'Tema uyumu', performance: 'Site hızı', seo: 'Google ve IndexNow', 'cart-recovery': 'Sepet saklama süresi', fraud: 'Şüpheli sipariş puanları',
	'eft-notify': 'Dekont boyutu', 'delay-monitor': 'Gecikme kontrolü', 'invoice-pdf': 'Fatura dosyaları',
	'checkout-pro': 'Kimlik numarası', kvkk: 'İzin kaydı bağlantısı',
};
const technicalLabels = {
	brain_autonomy_enabled: 'Brain kendi işlem yapabilsin', brain_email_alerts_enabled: 'E-posta ile uyar', brain_email_min_severity: 'Hangi uyarılar',
	fit: 'Tema uyumu', corner: 'Köşeler', font: 'Yazı tipi',
	woo_lightweight_enabled: 'WooCommerce hafifletme', first_entry_feedback_enabled: 'İlk açılış göstergesi', early_html_streaming_enabled: 'Erken HTML',
	codela_seo_enabled: 'Google için sayfa bilgileri', codela_seo_indexnow: 'IndexNow', retention_days: 'Saklama süresi (gün)',
	unconsented_retention_minutes: 'İzin verilmemiş sepet (dakika)', review_threshold: 'İnceleme eşiği', block_threshold: 'Engelleme eşiği',
	address_repeat_score: 'Aynı adres', ip_repeat_score: 'Aynı IP', min_amount_score: 'Alt tutar', max_amount_score: 'Üst tutar',
	blocked_countries_score: 'Engelli ülke', max_upload_mb: 'En fazla (MB)', allowed_pdf_hosts: 'İzin verilen alan adları',
	check_interval: 'Kontrol sıklığı', personal_id_capture_purpose: 'İsteme amacı', personal_id_validation_mode: 'Doğrulama', personal_id: 'Kimlik numarası',
	consent_sync_enabled: 'Bağlantı', consent_sync_auto_sync: 'Kendiliğinden gönder', consent_sync_strict_gate: 'İzin doğrulanmadan gönderme',
	consent_sync_endpoint: 'Bağlantı adresi', consent_sync_brand_code: 'Marka kodu',
};
const choices = {
	brain_email_min_severity: [ [ 'warning', 'Uyarı ve kritik' ], [ 'critical', 'Yalnızca kritik' ] ],
	fit: [ [ 'auto', 'Kendiliğinden' ], [ 'manual', 'Ben seçeyim' ] ],
	corner: [ [ 'square', 'Düz' ], [ 'soft', 'Hafif yuvarlak' ], [ 'round', 'Yuvarlak' ], [ 'pill', 'Tam yuvarlak' ] ],
	font: [ [ 'theme', 'Tema' ], [ 'system', 'Sistem' ] ],
	check_interval: [ [ 'daily', 'Günde bir kez' ], [ 'twicedaily', 'Günde iki kez' ] ],
	personal_id_capture_purpose: [ [ '', 'Seçilmedi' ], [ 'individual_tax_invoice', 'Gerçek kişi mükellef faturası' ], [ 'legal_obligation', 'Belgelenmiş yasal yükümlülük' ], [ 'contractual_necessity', 'Belgelenmiş sözleşme gereği' ] ],
	personal_id_validation_mode: [ [ 'strict', 'Geçerlilik kontrolü' ], [ 'format_only', 'Yalnızca biçim' ] ],
	personal_id: [ [ 'no', 'Sorma' ], [ 'ask', 'İsteğe bağlı' ], [ 'must', 'Zorunlu' ] ],
};
const technicalForm = technicalPage( {
	view( d, { slug } ) {
		const values = d.forms?.[ slug ];
		if ( ! values ) return title( 'Bulunamadı' );
		return title( technicalNames[ slug ] ) + '<form>' + group( Object.entries( values ).map( ( [ k, v ] ) => {
			const text = technicalLabels[ k ];
			if ( choices[ k ] ) return select( k, text, v, choices[ k ] );
			if ( k === 'allowed_pdf_hosts' ) return area( k, text, v );
			if ( k.endsWith( '_endpoint' ) || k.endsWith( '_code' ) ) return field( k, text, v, { type: k.endsWith( '_endpoint' ) ? 'url' : 'text' } );
			if ( slug === 'brain' || slug === 'performance' || slug === 'seo' || slug === 'kvkk' ) return select( k, text, Number( v ), [ [ 0, 'Kapalı' ], [ 1, 'Açık' ] ] );
			return field( k, text, v, { type: 'number', min: 0, required: true } );
		} ) ) + ( slug === 'kvkk' ? group( [ field( 'consent_sync_api_key', 'Yeni anahtar', '', { type: 'password', autocomplete: 'new-password', placeholder: 'Boş bırakırsan değişmez' } ) ] ) : '' ) + save() + '</form>';
	},
	async submit( d, form, _, { slug } ) {
		await changeTechnical( d, 'form-' + slug, JSON.stringify( form ) );
		forget( 'modules/' + slug ); return 'back';
	},
} );
const media = technicalPage( {
	view: d => title( 'Görsel iyileştirme' ) + ( d.media ? hint( 'Asıl görseller korunur. Bu sayfadan çıkınca işlem durur.' ) +
		group( [ action( 'optimize', 'image', 'Görselleri iyileştir' ), action( 'stop', 'x', 'Durdur' ) ] ) + '<p role="status"></p>' : hint( 'WebP desteği yok.' ) ),
	async act( d, op, _, screen ) {
		const out = screen.querySelector( '[role=status]' );
		if ( op === 'stop' ) { out.dataset.run = ''; return; }
		if ( out.dataset.run ) return;
		out.dataset.run = '1';
		try {
			while ( out.isConnected && out.dataset.run ) {
				const r = await adminCall( d, 'sf_optimize_media', { nonce: d.media, offset: out.dataset.offset || 0 } );
				if ( r.done ) { out.textContent = 'Tamamlandı'; out.dataset.offset = '0'; return; }
				out.dataset.offset = r.offset;
				out.textContent = r.offset + ' görsel tarandı' + ( r.result?.status === 'error' ? ' · İşlenemedi' : '' );
			}
		} finally { out.dataset.run = ''; }
	},
} );
const buyerNames = { customer_type: 'Müşteri türü', personal_tax_id: 'Kimlik numarası', company_tax_number: 'Vergi numarası', company_tax_office: 'Vergi dairesi', company_name: 'Firma adı' };
const buyer = technicalPage( {
	view: d => ! d.buyer ? title( 'Bulunamadı' ) : title( 'Sözleşmedeki alıcı bilgileri' ) +
		hint( 'Her satıra bir alan anahtarı yaz. Örneğin meta:billing_company. Boş bırakırsan kendiliğinden bulunur.' ) + '<form>' +
		group( Object.entries( buyerNames ).map( ( [ k, name ] ) => area( k, name, ( d.buyer.mappings[ k ] || [] ).join( '\n' ) ) ) ) + save() + '</form>',
	async submit( d, form ) {
		const body = { nonce: d.buyer.nonce, operation: 'save', revision: d.buyer.revision };
		for ( const key of Object.keys( buyerNames ) ) {
			const tokens = form[ key ].split( '\n' ).map( v => v.trim() ).filter( Boolean );
			if ( tokens.some( v => ! /^(core:billing_company|meta:[\w.-]{1,191})$/.test( v ) || v.includes( '..' ) ) ) return toast( 'Alan anahtarını kontrol et.' );
			tokens.forEach( ( value, i ) => { body[ 'mappings[' + key + '][' + i + ']' ] = value; } );
		}
		const result = await adminCall( d, 'kvkk_buyer_data', body );
		Object.assign( d.buyer, result ); remember( 'technical', d ); toast( 'Kaydedildi' ); return 'back';
	},
} );
const documents = [ [ 'skip', 'Atla' ], [ 'distance_sales', 'Mesafeli satış sözleşmesi' ], [ 'pre_information', 'Ön bilgilendirme' ] ];
const archive = technicalPage( {
	view( d ) {
		const a = d.legacy;
		if ( ! a ) return title( 'Bulunamadı' );
		return title( 'Eski sözleşmeleri içe al' ) + group( [ action( 'scan', 'refresh', a.state === 'running' ? 'Taramaya devam et' : 'Sözleşmeleri tara' ) ] ) +
			( a.state === 'complete' ? hint( a.count + ' sipariş bulundu.' ) : '' ) +
			( a.state === 'complete' && a.count ? '<form>' + group( [ select( 'first_document_type', 'Birinci belge', 'skip', documents ), select( 'second_document_type', 'İkinci belge', 'skip', documents ) ] ) + save( 'İçe al' ) + '</form>' : '' );
	},
	async act( d ) {
		const a = d.legacy;
		const result = await adminCall( d, 'kvkk_legacy_scan_' + ( a.state === 'running' ? 'step' : 'start' ), { nonce: a.scan } );
		a.state = result.status; a.count = result.candidate_orders; toast( result.progress + '% tarandı' ); return 'stay';
	},
	async submit( d, form ) {
		if ( form.first_document_type === form.second_document_type ) return toast( 'Belge türlerini ayrı seç.' );
		if ( ! confirm( 'Seçilen sözleşmeler arşive alınsın mı?' ) ) return;
		const f = document.createElement( 'form' );
		f.action = d.legacy.url; f.method = 'post';
		for ( const [ name, value ] of Object.entries( { ...form, action: 'codela_kvkk_legacy_import', _wpnonce: d.legacy.import, confirm_archive_import: 'yes' } ) ) {
			const input = document.createElement( 'input' ); input.type = 'hidden'; input.name = name; input.value = value; f.append( input );
		}
		document.body.append( f ); f.submit();
	},
} );

export const technical = [ [ 'ayarlar/teknik/alici', buyer ], [ 'ayarlar/teknik/ayar/:slug', technicalForm ], [ 'ayarlar/teknik/gorsel', media ], [ 'ayarlar/teknik/arsiv', archive ], [ 'ayarlar/teknik', dashboard ], [ 'ayarlar/teknik/bolge', region ], [ 'ayarlar/teknik/tur', siteKind ], [ 'ayarlar/teknik/sifreleme', encryption ],
	[ 'ayarlar/teknik/hatalar', errors ], [ 'ayarlar/teknik/guncelleme', updates ] ];
