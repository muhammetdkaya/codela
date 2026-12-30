/** A module's own settings: what the shop owner changes from time to time. The rest of them is in WordPress. */
import { boot, post, remember, forget } from 'codela-panel/api';
import { blank, val, esc, icon, tap, row, group, hint, label, title, ghosts, save, field, unit, area, select, stepper, toast, typed } from 'codela-panel/ui';
import { muteRow, openMail } from 'codela-panel/modules';

const address = slug => `modules/${ slug }/settings`;

/* ------------------------------------------------------------ Pieces of a form */

const sw = ( name, text, on, sub = '' ) => `<label class="row option tick"><input type="checkbox" role="switch" name="${ name }" value="1"${ on ? ' checked' : '' }><span class="grow">${ esc( text ) }${ sub ? `<small>${ esc( sub ) }</small>` : '' }</span><span class="switch"></span></label>`;
const num = ( name, text, value, sign, long = 3 ) => unit( name, text, value, sign, { inputmode: 'numeric', pattern: '[0-9]*', maxlength: long, required: true } );
/** The usual answers; one that was set in WordPress stays in the list as well. */
const pick = ( name, text, value, answers, read ) => select( name, text, value, ( answers.some( a => String( a ) === String( value ) ) ? answers : [ ...answers, value ].sort( ( a, b ) => a - b ) ).map( a => [ a, read( a ) ] ) );
const span = minutes => minutes >= 1440 && minutes % 1440 === 0 ? minutes / 1440 + ' gün' : minutes >= 60 && minutes % 60 === 0 ? minutes / 60 + ' saat' : minutes + ' dakika';
/** Shown only while the switch of that name is on. */
const when = ( name, inner ) => `<div data-when="${ name }">${ inner }</div>`;

/** What a message fills in by itself: {code} as it is kept, and what the owner reads instead. */
const tags = {
	site_name: 'mağaza adı', order_items: 'ürünler', tracking_no: 'takip no', carrier_name: 'kargo firması',
	first_name: 'müşterinin adı', billing_first_name: 'müşterinin adı', customer_name: 'müşterinin adı', last_name: 'soyadı', shop_name: 'mağaza adı', order_id: 'sipariş no', order_total: 'tutar', order_date: 'sipariş tarihi', product_list: 'ürünler',
	recovery_link: 'sepet linki', coupon_code: 'kupon kodu', unsubscribe_url: 'listeden çıkma linki', review_url: 'yorum linki', days_since_order: 'geçen gün', payment_url: 'ödeme linki', reminder_label: 'geçen süre',
	tracking_url: 'takip linki', tracking_code: 'takip no', carrier: 'kargo firması', delay_days: 'geçen gün',
	cutoff: 'son saat', ship: 'kargo günü', eta: 'teslim günü', remaining: 'kalan tutar', qty: 'kalan adet', n: 'kişi sayısı', product: 'ürün adı', url: 'ürün linki',
};
const read = ( text, codes ) => codes.reduce( ( all, code ) => all.replaceAll( `{${ code }}`, `[${ tags[ code ] }]` ), String( text ?? '' ) );
const write = ( text, codes ) => codes.reduce( ( all, code ) => all.replaceAll( `[${ tags[ code ] }]`, `{${ code }}` ), text );
const line = ( name, text, value, codes, extra = {} ) => field( name, text, read( value, codes ), { maxlength: 200, ...( codes.length ? { 'data-tags': codes.join( ' ' ) } : {} ), ...extra } );
const block = ( name, text, value, codes, need ) => area( name, text, read( value, codes ), { maxlength: 2000, 'data-tags': codes.join( ' ' ), ...( need ? { 'data-need': need } : {} ) } );
const chips = codes => codes.length ? `<div class="tags" role="group" aria-label="Metne ekle">${ codes.map( code => `<button type="button" data-tag="${ esc( tags[ code ] ) }">${ icon( 'plus', 14 ) }${ esc( tags[ code ] ) }</button>` ).join( '' ) }</div>` : '';
/** A sentence in the shop, with its tags beside it. */
const seen = ( name, text, value, codes ) => `<div class="group">${ block( name, text, value, codes ) }${ chips( codes ) }</div>`;

const messageLink = id => group( [ row( { to: 'ayarlar/sablonlar/' + id }, 'message', 'Mesaj şablonu' ) ] );
const channel = { email: 'E-posta', whatsapp: 'WhatsApp', sms: 'SMS' };
/** Which ways a message goes. With nothing but e-mail there is nothing to choose, unless it is off. */
const ways = ( v, open ) => ( open.length || ! v.email_enabled ? label( 'Nasıl gitsin?' ) + group( [ 'email', ...open ].map( way => sw( way + '_enabled', channel[ way ], v[ way + '_enabled' ] ) ), 'plain' ) : '' );
function letters( v, open, codes, need ) {
	// A letter that was designed in WordPress is left to it.
	const drawn = /<\w+[^>]*>/.test( v.email_body );
	return label( 'E-posta metni' ) + ( drawn ? group( [ line( 'email_subject', 'Konu', v.email_subject, codes ) ] ) + hint( 'Metin WordPress’te tasarlanmış, orada değişir.' )
		: `<div class="group">${ line( 'email_subject', 'Konu', v.email_subject, codes ) }${ block( 'email_body', 'Metin', v.email_body, codes, need ) }${ chips( codes ) }</div>` ) +
		open.map( way => when( way + '_enabled', label( channel[ way ] + ' metni' ) + `<div class="group">${ block( ( way === 'sms' ? 'sms' : 'whatsapp' ) + '_msg', 'Metin', v[ way + '_msg' ], codes, need ) }${ chips( codes ) }</div>` ) ).join( '' );
}

/* ------------------------------------------------------------ The modules */

const week = [ 'Pzt', 'Sal', 'Çar', 'Per', 'Cum', 'Cmt', 'Paz' ];
const two = n => String( n ).padStart( 2, '0' );
const today = () => { const d = new Date(); return `${ d.getFullYear() }-${ two( d.getMonth() + 1 ) }-${ two( d.getDate() ) }`; };
const oops = message => { throw Object.assign( new Error( message ), { code: 'form' } ); };
function day( text ) {
	const [ , d, m, y ] = text.match( /^(\d{1,2})[./-](\d{1,2})[./-](\d{4})$/ ) || [], iso = d && `${ y }-${ two( m ) }-${ two( d ) }`;
	return iso && ! isNaN( new Date( iso ) ) && new Date( iso ).getUTCDate() === +d ? iso : oops( `“${ text }” tarihi okunamadı. 23.04.2027 gibi yaz.` );
}
const badge = { lock: 'Kilit', wallet: 'Cüzdan', return: 'İade', truck: 'Kargo', shield: 'Kalkan', check: 'Onay' };
const asked = [ [ 'no', 'Sorma' ], [ 'ask', 'İsteğe bağlı' ], [ 'must', 'Zorunlu' ] ];
const cartTags = [ 'first_name', 'recovery_link', 'coupon_code', 'shop_name', 'unsubscribe_url', 'last_name' ], reviewTags = [ 'billing_first_name', 'review_url', 'product_list', 'order_id', 'days_since_order', 'shop_name', 'order_total', 'order_date' ];
const payTags = [ 'billing_first_name', 'payment_url', 'order_id', 'order_total', 'reminder_label', 'shop_name' ], lateTags = [ 'customer_name', 'tracking_url', 'tracking_code', 'carrier', 'order_id', 'delay_days', 'shop_name' ];
const couponTerms = v => v.coupon_segments.length ? v.coupon_segments : [ { coupon_enabled: 0, coupon_type: 'percent', coupon_value: 10, expiry_hours: 48, min_amount: 0, max_amount: 0 } ];
function coupons( v ) {
	return label( 'Kupon' ) + couponTerms( v ).map( ( item, i ) => {
		const k = 'coupon_' + i + '_';
		return group( [
			sw( k + 'coupon_enabled', 'Kupon ekle', item.coupon_enabled ),
			unit( k + 'min_amount', 'En az', item.min_amount, '₺' ), unit( k + 'max_amount', 'En çok', item.max_amount, '₺' ),
			select( k + 'coupon_type', 'İndirim türü', item.coupon_type, [ [ 'percent', 'Yüzde' ], [ 'fixed_cart', 'Tutar' ] ] ),
			field( k + 'coupon_value', 'İndirim', item.coupon_value, { inputmode: 'decimal' } ),
			num( k + 'expiry_hours', 'Geçerlilik süresi', item.expiry_hours, 'saat', 5 ),
		] );
	} ).join( '' );
}
function couponAnswers( answers, v ) {
	const coupon_segments = couponTerms( v ).map( ( item, i ) => {
		const out = { ...item };
		for ( const key of Object.keys( item ) ) {
			const name = 'coupon_' + i + '_' + key;
			if ( name in answers ) out[ key ] = String( answers[ name ] ).replace( ',', '.' );
			delete answers[ name ];
		}
		return out;
	} );
	return { ...answers, coupon_segments };
}
const extra = {
	'urgency-badge': [ 'disable_mobile|Telefonda gizle|switch', 'stock_enable|Stok yazısı|switch', 'timer_enable|Geri sayım|switch', 'timer_mode|Ne zamana kadar?', 'timer_end|Bitiş tarihi ve saati', 'timer_hours|Süre|saat', 'timer_msg|Geri sayım yazısı' ],
	'live-visitor': [ 'disable_mobile|Telefonda gizle|switch' ],
	'whatsapp-button': [ 'msg_general|Genel mesaj' ],
	'quote-pdf': [ 'catalog_type|Hangi ürünlerde?', 'catalog_ids|Ürün numaraları' ],
	'eft-notify': [ 'auto_status|Onaylanınca', 'auto_order_note|Siparişe not ekle|switch' ],
	'review-request': [ 'all_products|Tüm ürünlerde|switch', 'target_categories|Kategori numaraları' ],
	'cargo-tracking': [ 'auto_status|Numara yazılınca', 'preparing_alert_hours|Hazırlık uyarısı|saat' ],
	'delay-monitor': [ 'auto_note|Siparişe not ekle|switch' ],
	'stock-alert': [ 'cooldown_hours|Aynı ürün için bekle|saat' ],
	'gift-wrap': [ 'fee_label|Ücretin adı', 'note_label|Notun adı', 'note_placeholder|Not örneği' ],
	'payment-reminder': [ 'max_reminders|En çok|mesaj' ],
	fraud: [
		'address_repeat_enabled|Adres tekrarını incele|switch', 'address_repeat_days|Adres için süre|gün', 'address_repeat_count|Adres tekrarı|kez',
		'ip_repeat_enabled|IP tekrarını incele|switch', 'ip_repeat_days|IP için süre|gün', 'ip_repeat_count|IP tekrarı|kez',
		'min_amount_enabled|Düşük tutarı incele|switch', 'min_amount|En az|₺', 'blocked_countries_enabled|Ülkeye göre engelle|switch',
		'blocked_countries|Engelli ülke kodları', 'blacklist_ips|Engelli IP adresleri', 'excluded_user_ids|Güvenilen üye numaraları', 'min_account_age_days|Yeni üyelik süresi|gün',
	],
};
function additional( slug, v ) {
	if ( ! extra[ slug ] ) return '';
	const options = {
		timer_mode: [ [ 'evergreen', 'Her ziyaretçi için' ], [ 'fixed', 'Belli bir tarihe kadar' ] ],
		auto_status: [ [ '', 'Durum değişmesin' ], [ 'processing', 'Hazırlanacak' ], ...( slug === 'cargo-tracking' ? [ [ 'shipped', 'Kargoda' ] ] : [] ), [ 'completed', 'Teslim edildi' ] ],
		catalog_type: [ [ 'all', 'Tümü' ], [ 'outofstock', 'Stokta olmayanlar' ], [ 'selected', 'Seçtiklerim' ] ],
	};
	const fields = extra[ slug ].map( spec => {
		const [ key, name, kind ] = spec.split( '|' ), value = v[ key ];
		if ( kind === 'switch' ) return sw( key, name, value );
		if ( kind === '₺' ) return unit( key, name, typed( value ), kind );
		if ( kind ) return num( key, name, value, kind, 5 );
		if ( options[ key ] ) {
			if ( ! options[ key ].some( ( [ k ] ) => k === value ) ) options[ key ].push( [ value, value ] );
			return select( key, name, value, options[ key ] );
		}
		if ( [ 'blacklist_ips', 'msg_general' ].includes( key ) ) return area( key, name, value );
		return field( key, name, Array.isArray( value ) ? value.join( ', ' ) : value );
	} );
	if ( slug === 'cargo-tracking' ) {
		[ ...Object.values( v.custom_track_urls ), {} ].forEach( ( item, i ) => {
			fields.push( field( 'carrier' + i, 'Kargo firması', item.label || '' ), field( 'url' + i, 'Takip linki', item.track_url || '', { placeholder: 'https://…/{tracking_no}' } ) );
		} );
	}
	if ( v.reminders ) v.reminders.slice( 0, 3 ).forEach( ( r, i ) => fields.push( field( 'reminder' + i, ( i + 1 ) + '. hatırlatmanın adı', r.label ) ) );
	return label( [ 'whatsapp-button', 'gift-wrap' ].includes( slug ) ? 'Yazılar' : 'Seçenekler' ) + group( fields );
}

/** view: the form's inside. send: from what was written to what the module keeps, where the two differ. */
const twilio = ( v, key ) => label( 'Twilio' ) + group( [
	field( 'twilio_sid', 'Hesap kimliği', '', { type: 'password', autocomplete: 'new-password' } ),
	field( 'twilio_token', 'Gizli anahtar', '', { type: 'password', autocomplete: 'new-password' } ),
	field( key, 'Gönderen', v[ key ] ),
] ) + hint( 'Boş bıraktığın anahtar değişmez.' ) + label( 'Sessiz saatler' ) + group( [
	sw( 'quiet_hours_enabled', 'Bu saatlerde gönderme', v.quiet_hours_enabled ),
	num( 'quiet_hours_start', 'Başlangıç', v.quiet_hours_start, 'saat', 2 ), num( 'quiet_hours_end', 'Bitiş', v.quiet_hours_end, 'saat', 2 ),
] );
const pdfWays = { customer_processing_order: 'Hazırlanırken', customer_on_hold_order: 'Ödeme beklerken', customer_completed_order: 'Tamamlanınca', customer_invoice: 'Fatura ile' };
const bankRoot = 'ayarlar/moduller/taksit/ayar/';
export const bank = { tab: 'ayarlar', back: 'ayarlar/a/taksit', load: address( 'taksit' ),
	view( { values }, { slug } ) {
		const b = values.banks[ slug ];
		if ( ! b && slug !== 'yeni' ) return title( 'Banka bulunamadı' );
		return title( b?.label || 'Banka ekle', 'Taksit farkını yaz.' ) + '<form>' + group( [
			field( 'name', 'Banka adı', b?.label || '', { required: true, maxlength: 60 } ),
			...Array.from( { length: 23 }, ( _, i ) => unit( 't' + ( i + 2 ), ( i + 2 ) + ' taksit', b?.rates?.[ i + 2 ] ?? '', '%', { maxlength: 5 } ) ),
		] ) + hint( 'Boş bıraktığın taksit görünmez.' ) + save() + '</form>';
	},
	async submit( { values }, input, form, { slug } ) {
		const rates = {};
		for ( let i = 2; i <= 24; i++ ) {
			const value = input[ 't' + i ].trim().replace( ',', '.' );
			if ( ! value ) continue;
			if ( ! /^\d+(?:\.\d+)?$/.test( value ) || +value > 100 ) oops( 'Oranı kontrol et.' );
			rates[ i ] = value;
		}
		const key = slug === 'yeni' ? 'bank-' + Date.now() : slug;
		await post( address( 'taksit' ), { answers: { banks: { [ key ]: { label: input.name, enabled: +!!Object.keys( rates ).length, rates } } } } );
		forget( 'modules' ); toast( 'Kaydedildi' ); return 'back';
	},
};

const pages = {
	'accounting-export': {
		view: ( v, d ) => group( [ sw( 'include_shipping', 'Kargo ücretini ekle', v.include_shipping ) ] ) + label( 'Dosyaya girecek siparişler' ) +
			group( Object.entries( d.statuses ).map( ( [ code, text ] ) => sw( code, text, v.statuses.includes( code ) ) ) ),
		send: a => ( { include_shipping: a.include_shipping, statuses: Object.keys( a ).filter( k => k.startsWith( 'wc-' ) && a[ k ] ) } ),
	},
	sms: { view: v => twilio( v, 'twilio_sender' ) },
	whatsapp: { view: v => twilio( v, 'twilio_number' ) },
	taksit: { view: v => label( 'Nerede görünsün?' ) + group( [ sw( 'show_product', 'Ürün sayfası', v.show_product ), sw( 'show_checkout', 'Ödeme sayfası', v.show_checkout ) ] ) +
		label( 'Bankalar' ) + group( [ ...Object.entries( v.banks ).map( ( [ k, b ] ) => row( { to: bankRoot + k }, 'bank', b.label, val( b.enabled && Object.keys( b.rates ).length ? Object.keys( b.rates ).join( ', ' ) : 'Kapalı' ) ) ), row( { to: bankRoot + 'yeni' }, 'plus', 'Banka ekle' ) ] ) },
	kvkk: {
		view: v => label( 'Ödeme sayfasında sorulsun' ) + group( [ sw( 'ms_enabled', 'Satış sözleşmesi', v.ms_enabled ), sw( 'ob_enabled', 'Ön bilgilendirme formu', v.ob_enabled ), sw( 'comm_enabled', 'Kampanya mesajı izni', v.comm_enabled ) ], 'plain' ) +
			label( 'Onay yazısı' ) + group( [ area( 'checkbox_label', 'Müşteri bunu işaretler', v.checkbox_label ), area( 'ms_accept_label', 'Satış sözleşmesi onayı', v.ms_accept_label ), area( 'ob_accept_label', 'Ön bilgilendirme onayı', v.ob_accept_label ),
				area( 'mesafeli_satis', 'Satış sözleşmesi', v.mesafeli_satis ), area( 'on_bilgilendirme', 'Ön bilgilendirme formu', v.on_bilgilendirme ), field( 'privacy_page_url', 'Gizlilik sayfası', v.privacy_page_url ),
				field( 'comm_label_title', 'İzin başlığı', v.comm_label_title ), area( 'comm_consent_template', 'İzin metni', v.comm_consent_template ), field( 'comm_sms_label', 'SMS onayı', v.comm_sms_label ), field( 'comm_wa_label', 'WhatsApp onayı', v.comm_wa_label ) ] ) +
			label( 'Seçenekler' ) + group( [ sw( 'ms_required', 'Satış sözleşmesi zorunlu', v.ms_required ), sw( 'ob_required', 'Ön bilgilendirme zorunlu', v.ob_required ),
				sw( 'comm_sms', 'SMS', v.comm_sms ), sw( 'comm_email', 'E-posta', v.comm_email ), sw( 'comm_whatsapp', 'WhatsApp', v.comm_whatsapp ) ] ) +
			group( [ sw( 'pdf', 'Sözleşme e-postayla gitsin', !! v.pdf_email_ids.length ) ] ) + when( 'pdf', group( Object.entries( pdfWays ).map( ( [ key, name ] ) => sw( key, name, v.pdf_email_ids.includes( key ) ) ) ) ),
		send: a => {
			const ids = Object.keys( pdfWays ).filter( k => a[ k ] );
			return { ...a, pdf_email_ids: ! a.pdf ? [] : ids.length ? ids : [ 'customer_processing_order' ] };
		},
	},
	'marketplace-sync': {
		view: ( v, d ) => ( d.upload ? group( [ '<label class="row">' + icon( 'download', 21 ) + '<span class="grow">Dosya seç</span>' + icon( 'next', 16 ) + '<input type="file" hidden data-photos accept=".csv"></label>' ] ) + hint( 'Stok ve fiyatlar hemen güncellenir.' ) : '' ) +
			label( 'Kendiliğinden' ) + group( [ sw( 'enabled', 'Her saat yenile', v.enabled ) ] ) + group( [
				field( 'csv_url', 'Dosyanın linki', v.csv_url, { type: 'url', placeholder: 'https://…' } ), field( 'sku_col', 'Ürün kodu sütunu', v.sku_col ), field( 'stock_col', 'Stok sütunu', v.stock_col ), field( 'price_col', 'Fiyat sütunu', v.price_col ),
			] ) + label( 'Seçenekler' ) + group( [
				select( 'delimiter', 'Ayırıcı', v.delimiter, [ [ ',', 'Virgül' ], [ ';', 'Noktalı virgül' ], [ '|', 'Dikey çizgi' ], [ '\t', 'Sekme' ] ] ), sw( 'update_stock', 'Stokları yenile', v.update_stock ), sw( 'update_price', 'Fiyatları yenile', v.update_price ),
			] ),
	},
	'delivery-eta': {
		view: v => group( [ field( 'cutoff', 'Son sipariş saati', two( v.cutoff_hour ) + ':' + two( v.cutoff_minute ), { type: 'time', required: true } ) ] ) + hint( 'Bu saate kadar gelen sipariş aynı gün kargoya verilir.' ) +
			label( 'Kargo kaç günde varır?' ) + group( [ num( 'transit_min', 'En erken', v.transit_min, 'gün', 2 ), num( 'transit_max', 'En geç', v.transit_max, 'gün', 2 ) ] ) +
			label( 'Kargo verdiğin günler' ) + `<div class="group week">${ week.map( ( name, i ) => `<label><input type="checkbox" name="day" value="${ i + 1 }"${ v.working_days.includes( i + 1 ) ? ' checked' : '' }><span>${ name }</span></label>` ).join( '' ) }</div>` +
			group( [ area( 'holidays', 'Tatil günlerin', v.holidays.split( '\n' ).filter( d => d >= today() ).map( d => d.split( '-' ).reverse().join( '.' ) ).join( '\n' ), { placeholder: '23.04.2027', inputmode: 'text' } ) ] ) + hint( 'Her satıra bir gün yaz.' ) +
			group( [ sw( 'show_timer', 'Geri sayım göster', v.show_timer ) ], 'plain' ) +
			label( 'Ürün sayfasında yazan' ) + seen( 'msg_before', 'Saatten önce', v.msg_before, [ 'cutoff', 'ship' ] ) + seen( 'msg_after', 'Saatten sonra', v.msg_after, [ 'ship' ] ) + seen( 'msg_eta', 'Teslim günü', v.msg_eta, [ 'eta' ] ),
		send( a, v, form ) {
			const days = [ ...form.querySelectorAll( '[name=day]:checked' ) ].map( el => +el.value );
			if ( ! days.length ) oops( 'En az bir gün seç.' );
			const [ hour, minute ] = a.cutoff.split( ':' );
			return { ...a, cutoff_hour: +hour, cutoff_minute: +minute, working_days: days, holidays: a.holidays.split( /\s*[\n,]\s*/ ).map( x => x.trim() ).filter( Boolean ).map( day ).join( '\n' ) };
		},
	},
	'free-shipping-bar': {
		view: v => label( 'Nerede görünsün?' ) + group( [ sw( 'show_product', 'Ürün sayfasında', v.show_product ), sw( 'show_cart', 'Sepette', v.show_cart ), sw( 'show_checkout', 'Ödeme sayfasında', v.show_checkout ) ], 'plain' ) +
			group( [ sw( 'warn_paid', 'Ücretli kargo seçeni uyar', v.warn_paid, 'Sepeti ücretsiz kargoya yettiği hâlde' ) ], 'plain' ) +
			label( 'Müşterinin gördüğü yazı' ) + seen( 'msg_progress', 'Sınıra varmadan', v.msg_progress, [ 'remaining' ] ) + seen( 'msg_done', 'Sınırı geçince', v.msg_done, [] ) + when( 'warn_paid', seen( 'msg_warn', 'Uyarı', v.msg_warn, [] ) ),
	},
	'trust-badges': {
		view: v => v.badges.map( ( b, i ) => group( [ field( 'text' + i, 'Yazı', b.label, { maxlength: 40 } ), b.type === 'image' ? '' : select( 'icon' + i, 'Simge', b.icon, [ ...( b.icon ? [] : [ [ '', 'Seç' ] ] ), ...Object.entries( badge ) ] ) ] ) ).join( '' ) + hint( 'Yazısı boş olan görünmez.' ),
		send: ( a, v ) => ( { badges: v.badges.map( ( b, i ) => ( { ...b, label: a[ 'text' + i ], ...( b.type === 'image' ? ( a[ 'text' + i ] ? {} : { type: 'icon', icon: '', image_id: 0, image_url: '' } ) : { icon: a[ 'text' + i ] ? a[ 'icon' + i ] || 'check' : '' } ) } ) ) } ),
	},
	'urgency-badge': {
		view: v => group( [ num( 'stock_threshold', 'Stok azalınca', v.stock_threshold, 'adet' ), sw( 'hide_exact', 'Kalan sayıyı yazma', v.hide_exact, '“Birkaç” yazar' ) ] ) + label( 'Müşterinin gördüğü yazı' ) + seen( 'stock_msg', 'Rozet', v.stock_msg, [ 'qty' ] ),
	},
	'live-visitor': {
		view: v => group( [ num( 'min_display', 'En az', v.min_display, 'kişi' ) ] ) + hint( 'Ürüne daha az kişi bakıyorsa yazı görünmez.' ) + label( 'Müşterinin gördüğü yazı' ) + seen( 'counter_text', 'Yazı', v.counter_text, [ 'n' ] ),
	},
	'whatsapp-button': {
		view: v => ( v.number ? '' : group( [ row( { to: 'ayarlar/iletisim' }, 'message', 'WhatsApp numaranı yaz' ) ], 'mute' ) ) + label( 'Nerede görünsün?' ) + group( [ sw( 'show_product', 'Ürün sayfasında', v.show_product ), sw( 'show_floating', 'Her sayfada, köşede', v.show_floating ) ], 'plain' ) +
			group( [ field( 'label', 'Düğme yazısı', v.label, { required: true, maxlength: 40 } ) ] ) + label( 'Sana gelen mesaj' ) + seen( 'msg_product', 'Üründen yazınca', v.msg_product, [ 'product', 'url' ] ),
	},
	'cart-recovery': {
		view( v, d ) {
			return group( [ pick( 'delay_minutes', 'İlk hatırlatma', v.delay_minutes, [ 30, 60, 180, 360, 1440 ], m => span( m ) + ' sonra' ), pick( 'max_sends', 'En çok', v.max_sends, [ 1, 2, 3 ], n => n + ' mesaj' ), pick( 'cooldown_hours', 'İki mesaj arası', v.cooldown_hours, [ 6, 12, 24, 48, 72 ], h => span( h * 60 ) ) ] ) +
				coupons( v ) + ( boot.duty ? ways( v, d.ways ) + letters( v, d.ways, cartTags, 'recovery_link' ) : messageLink( 'cart' ) );
		},
		send: couponAnswers,
	},
	'review-request': {
		view: ( v, d ) => group( [ pick( 'delay_days', 'Tamamlanınca', v.delay_days, [ 3, 5, 7, 10, 14, 21, 30 ], n => n + ' gün sonra' ), pick( 'max_requests', 'En çok', v.max_requests, [ 1, 2, 3 ], n => n + ' istek' ), pick( 'request_interval_days', 'İki istek arası', v.request_interval_days, [ 3, 5, 7, 10, 14 ], n => n + ' gün' ) ] ) + ( boot.duty ? ways( v, d.ways ) + letters( v, d.ways, reviewTags, 'review_url' ) : messageLink( 'review' ) ),
	},
	'eft-notify': {
		view: v => group( [ sw( 'allow_upload', 'Dekont yükleyebilsin', v.allow_upload ), sw( 'allow_resubmit', 'Yeniden bildirebilsin', v.allow_resubmit, 'Yanlış yazdıysa düzeltir' ), boot.duty ? sw( 'notify_admin_email', 'Bana e-posta gelsin', v.notify_admin_email ) : row( { to: 'ayarlar/otomasyon/havale' }, 'bell', 'Havale bildirilince' ) ], 'plain' ),
	},
	'payment-reminder': {
		view: ( v, d ) => group( [ 0, 1, 2 ].map( i => { const at = v.reminders[ i ]?.hours || 0; return select( 'at' + i, i + 1 + '. hatırlatma', at, [ ...( i ? [ [ 0, 'Yok' ] ] : [] ), ...[ ...new Set( [ 2, 6, 12, 24, 48, 72, 120, 168, ...( at ? [ at ] : [] ) ] ) ].sort( ( a, b ) => a - b ).map( h => [ h, span( h * 60 ) + ' sonra' ] ) ] ); } ) ) + ( boot.duty ? ways( v, d.ways ) + letters( v, d.ways, payTags, 'payment_url' ) : messageLink( 'reminder' ) ),
		send: ( { at0, at1, at2, ...a }, v ) => ( { ...a, reminders: [ ...new Set( [ at0, at1, at2 ].map( Number ).filter( Boolean ) ) ].map( hours => ( { hours, label: a[ 'reminder' + [ at0, at1, at2 ].map( Number ).indexOf( hours ) ] || span( hours * 60 ) + ' sonra' } ) ).concat( v.reminders.slice( 3 ) ) } ),
	},
	'checkout-pro': {
		view: v => label( 'Şirkete fatura isteyene' ) + group( [ select( 'company_name', 'Firma adı', v.company_name, asked ), select( 'business_id', 'Vergi no', v.business_id, asked ), select( 'tax_office', 'Vergi dairesi', v.tax_office, asked ) ] ) + group( [ stepper( 'max_saved_addresses', 'Kayıtlı adres', v.max_saved_addresses, { max: 10, min: 1 } ) ] ) + hint( 'Bir müşteri hesabında en çok bu kadar adres saklar.' ),
	},
	'gift-wrap': {
		view: v => group( [ field( 'label', 'Yazısı', v.label, { required: true, maxlength: 80 } ) ] ) + group( [ sw( 'fee_enabled', 'Ücretli olsun', v.fee_enabled ), when( 'fee_enabled', unit( 'fee_amount', 'Ücret', typed( v.fee_amount ), '₺', { maxlength: 10 } ) ) ] ) + group( [ sw( 'note_enabled', 'Not yazabilsin', v.note_enabled ) ], 'plain' ),
	},
	'invoice-pdf': {
		view: v => label( 'Faturayı nereden alsın?' ) + group( [ sw( 'show_in_myaccount', 'Hesabım sayfasından', v.show_in_myaccount ), sw( 'show_in_email', 'Sipariş e-postasından', v.show_in_email ) ], 'plain' ),
	},
	'quote-pdf': {
		view: v => group( [ sw( 'catalog_mode', 'Sepet yerine teklif iste', v.catalog_mode, 'Müşteri fiyat sorar, sen teklif gönderirsin' ), when( 'catalog_mode', group( [ sw( 'hide_price', 'Fiyatı gizle', v.hide_price ), field( 'catalog_btn_txt', 'Düğme yazısı', v.catalog_btn_txt, { maxlength: 40 } ) ], 'bare' ) ) ], 'plain' ) + label( 'Teklif kâğıdında' ) + group( [ num( 'valid_days', 'Geçerlilik', v.valid_days, 'gün' ), area( 'note', 'Alt not', v.note, { maxlength: 500 } ) ] ),
	},
	'cargo-tracking': {
		view: ( v, d ) => group( [ sw( 'show_in_email', 'Takip numarası e-postada yazsın', v.show_in_email ) ], 'plain' ) + ( ! boot.duty && d.ways.length ? messageLink( 'cargo' ) : '' ),
	},
	'delay-monitor': {
		view: ( v, d ) => group( [ pick( 'delay_days', 'Kargoya verileli', v.delay_days, [ 3, 5, 7, 10, 14 ], n => n + ' gün geçince' ), boot.duty && sw( 'notify_admin_email', 'Bana da e-posta gelsin', v.notify_admin_email ) ] ) + ( boot.duty ? ways( v, d.ways ) + letters( v, d.ways, lateTags ) : messageLink( 'delay' ) ),
	},
	'stock-alert': {
		view: v => group( [ sw( 'notify_no_stock', 'Tükenince haber ver', v.notify_no_stock ), sw( 'notify_low_stock', 'Azalınca haber ver', v.notify_low_stock ), when( 'notify_low_stock', num( 'low_stock_threshold', 'Azalma sınırı', v.low_stock_threshold, 'adet', 4 ) ) ], 'plain' ),
	},
	helpdesk: {
		view: v => group( [ sw( 'notify_admin_email', 'Müşteri yazınca bana e-posta', v.notify_admin_email ), sw( 'notify_customer_email', 'Cevaplayınca müşteriye e-posta', v.notify_customer_email ) ], 'plain' ),
	},
	fraud: {
		view: v => group( [ select( 'action_on_block', 'Riskli siparişi', v.action_on_block, [ [ 'on-hold', 'Beklet, ben bakayım' ], [ 'cancelled', 'İptal et' ], ...( v.action_on_block === 'failed' ? [ [ 'failed', 'Başarısız say' ] ] : [] ) ] ) ] ) +
			group( [ sw( 'max_amount_enabled', 'Yüksek tutarı incele', v.max_amount_enabled ), when( 'max_amount_enabled', unit( 'max_amount', 'Şundan fazlası', typed( v.max_amount ), '₺', { maxlength: 10 } ) ) ] ) +
			label( 'Sipariş veremesin' ) + group( [ area( 'blacklist_emails', 'E-postalar', v.blacklist_emails, { autocapitalize: 'off' } ), area( 'blacklist_phones', 'Telefonlar', v.blacklist_phones, { inputmode: 'tel' } ) ] ) +
			label( 'Hiç incelenmesin' ) + group( [ area( 'whitelisted_emails', 'E-postalar', v.whitelisted_emails, { autocapitalize: 'off' } ) ] ) + hint( 'Her satıra bir tane yaz.' ) + group( [ boot.duty ? sw( 'notify_admin_email', 'Şüpheli siparişte bana e-posta', v.notify_admin_email ) : row( { to: 'ayarlar/otomasyon/supheli' }, 'bell', 'Şüpheli siparişte haber ver' ) ], 'plain' ),
	},
};
const money = [ 'fee_amount', 'max_amount', 'min_amount' ];

/** Everything on the page, whether it was touched or not. */
function written( form ) {
	const out = {};
	for ( const el of form.elements ) {
		if ( ! el.name || el.name === 'day' ) continue;
		out[ el.name ] = el.type === 'checkbox' ? +el.checked : el.dataset.tags ? write( el.value, el.dataset.tags.split( ' ' ) ) : money.includes( el.name ) ? el.value.replace( /\.(?=\d{3})/g, '' ).replace( ',', '.' ) : el.value;
		if ( el.dataset.need && ! el.closest( '[hidden]' ) && ! out[ el.name ].includes( `{${ el.dataset.need }}` ) ) oops( `Metinde [${ tags[ el.dataset.need ] }] olmalı, yoksa müşteri devam edemez.` );
	}
	return out;
}

export const tune = {
	async files( data, files ) {
		if ( ! data.upload || ! confirm( 'Dosyadaki stok ve fiyatlar uygulansın mı?' ) ) return;
		const body = new FormData();
		body.append( 'action', 'codela_marketplace_manual_sync' ); body.append( 'nonce', data.upload.nonce ); body.append( 'csv_file', files[ 0 ] );
		const response = await fetch( data.upload.url, { method: 'POST', body } );
		if ( ! ( await response.json() ).success ) oops( 'Dosya işlenemedi.' );
		forget( 'products' ); toast( 'Dosya işlendi' ); return 'stay';
	},
	view( data, { slug } ) {
		const page = pages[ slug ];
		return ( data.mute ? muteRow() : '' ) + ( page ? `<form data-form="tune">${ page.view( data.values, data ) + additional( slug, data.values ) }${ save() }</form>` : '' ) + ( data.test ? group( [ tap( { act: 'test', cls: 'row' }, icon( 'message', 21 ) + '<span class="grow">Deneme mesajı gönder</span>' ) ] ) : '' );
	},
	async act( data, name ) {
		if ( name === 'mail' ) { await openMail(); data.mute = false; return 'stay'; }
		if ( name !== 'test' || ! data.test ) return;
		const phone = prompt( 'Kendi telefon numaranı ülke koduyla yaz.' )?.trim();
		if ( ! phone || ! confirm( phone + ' numarasına bir deneme mesajı gönderilsin mi?' ) ) return;
		const body = new URLSearchParams( { action: 'codela_' + data.slug + '_test_message', nonce: data.test.nonce, phone } );
		const response = await fetch( data.test.url, { method: 'POST', body } );
		toast( ( await response.json() ).success ? 'Deneme mesajı gönderildi' : 'Gönderilemedi. Bağlantıyı kontrol et.' );
	},
	submit( data, _, form, { slug } ) {
		const answers = written( form ), page = pages[ slug ];
		if ( slug === 'cargo-tracking' ) {
			const urls = { ...data.values.custom_track_urls };
			const keys = [ ...Object.keys( urls ), 'carrier-' + Date.now() ];
			keys.forEach( ( k, i ) => {
				const label = answers[ 'carrier' + i ].trim(), track_url = answers[ 'url' + i ].trim();
				if ( ! label && ! track_url && ! urls[ k ] || label === urls[ k ]?.label && track_url === urls[ k ]?.track_url ) return;
				if ( ! label || ! /^https?:\/\//i.test( track_url ) || ! track_url.includes( '{tracking_no}' ) ) oops( 'Firma adını ve {tracking_no} içeren takip linkini yaz.' );
				urls[ k ] = { ...urls[ k ], label, track_url };
			} );
			answers.custom_track_urls = urls;
		}
		if ( 'target_categories' in answers ) answers.target_categories = answers.target_categories.split( /[\s,]+/ ).filter( Boolean );
		return post( address( slug ), { answers: page.send ? page.send( answers, data.values, form ) : answers } ).then( fresh => {
			remember( address( slug ), fresh );
			forget( 'modules' );
			remember( 'modules/' + slug, { ...data, ...fresh } );
			forget( 'settings/automations' );
			toast( 'Kaydedildi' );
			return 'back';
		} );
	},
	ready( screen ) {
		const form = screen.querySelector( '[data-form=tune]' );
		if ( ! form ) return;
		const follow = () => form.querySelectorAll( '[data-when]' ).forEach( el => { el.hidden = ! form.elements[ el.dataset.when ].checked; } );
		follow();
		form.addEventListener( 'change', follow );
		let last = null;
		form.addEventListener( 'focusin', event => { if ( event.target.dataset.tags ) last = event.target; } );
		form.addEventListener( 'click', event => {
			const tag = event.target.closest( '[data-tag]' );
			if ( ! tag ) return;
			const group = tag.closest( '.group' ), into = last && group.contains( last ) ? last : group.querySelector( 'textarea' );
			into.setRangeText( ( /[\p{L}\d]$/u.test( into.value.slice( 0, into.selectionStart ) ) ? ' ' : '' ) + `[${ tag.dataset.tag }]`, into.selectionStart, into.selectionEnd, 'end' );
			into.dispatchEvent( new Event( 'input', { bubbles: true } ) );
			into.focus();
		} );
	},
};

/** Customer messages share each module's settings. Other channels stay in the form when switching tabs. */
const texts = 'settings/templates', list = 'ayarlar/sablonlar';
const events = {
	processing: [ 'Hazırlanıyor', 'box' ], 'on-hold': [ 'Beklemede', 'clock' ], shipped: [ 'Kargoya verildi', 'truck' ],
	completed: [ 'Tamamlandı', 'check' ], cancelled: [ 'İptal edildi', 'x' ], refunded: [ 'İade edildi', 'undo' ],
	reminder: [ 'Ödeme hatırlatma', 'card', payTags, 'payment_url' ],
	cart: [ 'Sepet hatırlatma', 'cart', cartTags, 'recovery_link' ],
	review: [ 'Yorum isteği', 'star', reviewTags, 'review_url' ],
	cargo: [ 'Kargo takip bilgisi', 'truck', [ 'customer_name', 'order_id', 'carrier_name', 'tracking_no', 'tracking_url', 'site_name' ] ],
	delay: [ 'Kargo gecikmesi', 'clock', lateTags ],
};
const orderTags = [ 'customer_name', 'order_id', 'order_total', 'order_items', 'site_name' ];
const empty = () => blank( 'message', 'Açık bir müşteri mesajı yok. Ayarlar’da Özellikler’den ekleyebilirsin.' );
const shared = { tab: 'ayarlar', back: 'ayarlar', load: () => texts, ghost: () => ghosts( 5 ) };
function chooseChannel( form, key ) {
	form.querySelectorAll( '[data-way]' ).forEach( button => button.setAttribute( 'aria-pressed', String( button.dataset.way === key ) ) );
	form.querySelectorAll( '[data-part]' ).forEach( part => { part.hidden = part.dataset.part !== key; } );
}
export const template = { ...shared, back: list,
	view( { items }, { slug } ) {
		const item = items[ slug ];
		if ( ! item || ! Object.hasOwn( events, slug ) ) return title( 'Mesaj şablonları' ) + empty();
		const [ name, , codes = orderTags ] = events[ slug ];
		const ways = Object.keys( item ), now = ways.find( c => item[ c ].on && ! item[ c ].muted ) || ways[ 0 ];
		const tabs = ways.length > 1 ? `<div class="segs" role="group" aria-label="Gönderim yolu">${ ways.map( c => `<button type="button" class="seg" data-way="${ c }" aria-pressed="${ c === now }">${ channel[ c ] }</button>` ).join( '' ) }</div>` : '';
		return title( name, 'Mesaj şablonları' ) + '<form data-form="tune">' + tabs + ways.map( c => {
			const msg = item[ c ], p = c + '_';
			return `<section data-part="${ c }"${ c === now ? '' : ' hidden' }>` +
				group( [ sw( p + 'on', channel[ c ] + ' ile gönder', msg.on ) ], 'plain' ) +
				( msg.muted ? hint( 'E-posta kapalı. Açılana kadar bu mesaj gitmez.' ) : '' ) +
				'<div class="group">' + ( c === 'email' ? line( p + 'subject', 'Konu', msg.subject, codes ) : '' ) +
				( msg.drawn ? '' : block( p + 'text', 'Metin', msg.text, codes ) + chips( codes ) ) + '</div>' +
				( msg.drawn ? hint( 'Bu e-posta WordPress’te tasarlanmış. Metni orada düzenleyebilirsin.' ) : '' ) + '</section>';
		} ).join( '' ) + save() + '</form>';
	},
	ready( screen ) {
		tune.ready( screen );
		const form = screen.querySelector( 'form' );
		form?.querySelectorAll( '[data-way]' ).forEach( button => button.addEventListener( 'click', () => chooseChannel( form, button.dataset.way ) ) );
	},
	submit( { items }, _, form, { slug } ) {
		const out = written( form ), channels = {}, need = events[ slug ][ 3 ];
		for ( const [ c, prior ] of Object.entries( items[ slug ] ) ) {
			const on = !! out[ c + '_on' ], text = ( out[ c + '_text' ] || '' ).trim(), subject = out[ c + '_subject' ]?.trim();
			if ( on === prior.on && text === prior.text.trim().replaceAll( '\r\n', '\n' ) && subject === prior.subject?.trim() ) continue;
			if ( on && ( ( c === 'email' && ! subject ) || ( ! prior.drawn && ! text ) ) ) {
				chooseChannel( form, c ); oops( 'Göndermek için mesajı tamamla.' );
			}
			if ( on && need && ! prior.drawn && ! text.includes( '{' + need + '}' ) ) {
				chooseChannel( form, c ); oops( 'Metne [' + tags[ need ] + '] ekle.' );
			}
			channels[ c ] = { on, text, subject };
		}
		if ( ! Object.keys( channels ).length ) return 'back';
		return post( texts, { item: slug, channels } ).then( fresh => {
			remember( texts, fresh );
			forget( 'history' ); forget( 'modules' );
			forget( 'settings/automations' );
			toast( 'Şablon kaydedildi' );
			return 'back';
		} );
	},
};
