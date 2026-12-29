/** A module's own settings: what the shop owner changes from time to time. The rest of them is in WordPress. */
import { boot, post, remember, forget } from 'codela-panel/api';
import { blank, val, esc, icon, tap, row, group, hint, label, title, ghosts, save, field, unit, area, select, stepper, toast, typed } from 'codela-panel/ui';
import { say, muteRow, openMail } from 'codela-panel/modules';

/** Module => the ones under it, to find the way back. */
const kids = {
	growth: [ 'live-visitor', 'delivery-eta', 'urgency-badge', 'trust-badges', 'free-shipping-bar', 'whatsapp-button' ],
	'bank-transfer': [ 'eft-notify', 'payment-reminder' ], checkout: [ 'checkout-pro', 'gift-wrap' ],
	finance: [ 'invoice-pdf', 'quote-pdf' ], shipping: [ 'cargo-tracking', 'delay-monitor', 'stock-alert' ],
};
const above = slug => Object.keys( kids ).find( top => kids[ top ].includes( slug ) ) || slug;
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
/** One coupon for everybody is set here; different ones by the cart's total stay in WordPress. */
const coupon = v => v.coupon_segments.length === 1 && ! v.coupon_segments[ 0 ].min_amount && ! v.coupon_segments[ 0 ].max_amount && v.coupon_segments[ 0 ].coupon_type === 'percent' ? v.coupon_segments[ 0 ] : null;

/** view: the form's inside. send: from what was written to what the module keeps, where the two differ. */
const pages = {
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
			const gift = coupon( v );
			return group( [ pick( 'delay_minutes', 'İlk hatırlatma', v.delay_minutes, [ 30, 60, 180, 360, 1440 ], m => span( m ) + ' sonra' ), pick( 'max_sends', 'En çok', v.max_sends, [ 1, 2, 3 ], n => n + ' mesaj' ), pick( 'cooldown_hours', 'İki mesaj arası', v.cooldown_hours, [ 6, 12, 24, 48, 72 ], h => span( h * 60 ) ) ] ) +
				( gift ? group( [ sw( 'gift', 'Kupon ekle', gift.coupon_enabled ), when( 'gift', num( 'percent', 'İndirim', gift.coupon_value, '%', 2 ) ) ] ) : '' ) + ( boot.duty ? ways( v, d.ways ) + letters( v, d.ways, cartTags, 'recovery_link' ) : messageLink( 'cart' ) );
		},
		send: ( { gift, percent, ...a }, v ) => coupon( v ) ? { ...a, coupon_segments: [ { ...coupon( v ), coupon_enabled: gift, coupon_value: +percent || coupon( v ).coupon_value } ] } : a,
	},
	'review-request': {
		view: ( v, d ) => group( [ pick( 'delay_days', 'Tamamlanınca', v.delay_days, [ 3, 5, 7, 10, 14, 21, 30 ], n => n + ' gün sonra' ), pick( 'max_requests', 'En çok', v.max_requests, [ 1, 2, 3 ], n => n + ' istek' ), pick( 'request_interval_days', 'İki istek arası', v.request_interval_days, [ 3, 5, 7, 10, 14 ], n => n + ' gün' ) ] ) + ( boot.duty ? ways( v, d.ways ) + letters( v, d.ways, reviewTags, 'review_url' ) : messageLink( 'review' ) ),
	},
	'eft-notify': {
		view: v => group( [ sw( 'allow_upload', 'Dekont yükleyebilsin', v.allow_upload ), sw( 'allow_resubmit', 'Yeniden bildirebilsin', v.allow_resubmit, 'Yanlış yazdıysa düzeltir' ), sw( 'notify_admin_email', 'Bana e-posta gelsin', v.notify_admin_email ) ], 'plain' ),
	},
	'payment-reminder': {
		view: ( v, d ) => group( [ 0, 1, 2 ].map( i => { const at = v.reminders[ i ]?.hours || 0; return select( 'at' + i, i + 1 + '. hatırlatma', at, [ ...( i ? [ [ 0, 'Yok' ] ] : [] ), ...[ ...new Set( [ 2, 6, 12, 24, 48, 72, 120, 168, ...( at ? [ at ] : [] ) ] ) ].sort( ( a, b ) => a - b ).map( h => [ h, span( h * 60 ) + ' sonra' ] ) ] ); } ) ) + ( boot.duty ? ways( v, d.ways ) + letters( v, d.ways, payTags, 'payment_url' ) : messageLink( 'reminder' ) ),
		send: ( { at0, at1, at2, ...a }, v ) => ( { ...a, reminders: [ ...new Set( [ at0, at1, at2 ].map( Number ).filter( Boolean ) ) ].map( hours => ( { hours, label: span( hours * 60 ) + ' sonra' } ) ).concat( v.reminders.slice( 3 ) ) } ),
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
		view: ( v, d ) => group( [ pick( 'delay_days', 'Kargoya verileli', v.delay_days, [ 3, 5, 7, 10, 14 ], n => n + ' gün geçince' ), sw( 'notify_admin_email', 'Bana da e-posta gelsin', v.notify_admin_email ) ] ) + ( boot.duty ? ways( v, d.ways ) + letters( v, d.ways, lateTags ) : messageLink( 'delay' ) ),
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
			label( 'Hiç incelenmesin' ) + group( [ area( 'whitelisted_emails', 'E-postalar', v.whitelisted_emails, { autocapitalize: 'off' } ) ] ) + hint( 'Her satıra bir tane yaz.' ) + group( [ sw( 'notify_admin_email', 'Şüpheli siparişte bana e-posta', v.notify_admin_email ) ], 'plain' ),
	},
};
const money = [ 'fee_amount', 'max_amount' ];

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

export const tune = { tab: 'ayarlar', back: ( { slug } ) => 'ayarlar/moduller/' + above( slug ), load: ( { slug } ) => address( slug ), ghost: () => ghosts( 4 ),
	view( data, { slug } ) {
		const page = pages[ slug ];
		return title( say( { slug } ).name || '' ) + ( data.mute ? muteRow() : '' ) + ( page ? `<form data-form="tune">${ page.view( data.values, data ) }${ save() }</form>` : '' ) + ( data.wordpress ? tap( { href: data.wordpress, cls: 'quiet' }, 'Bütün ayarları WordPress’te aç' ) : '' );
	},
	act: ( data, name ) => name === 'mail' ? openMail().then( () => { data.mute = false; return 'stay'; } ) : null,
	submit( data, _, form, { slug } ) {
		const answers = written( form ), page = pages[ slug ];
		return post( address( slug ), { answers: page.send ? page.send( answers, data.values, form ) : answers } ).then( fresh => {
			remember( address( slug ), fresh );
			forget( 'modules' );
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
const sets = { 'Sipariş durumu': Object.keys( events ).slice( 0, 6 ), Hatırlatma: [ 'reminder', 'cart', 'review' ], Kargo: [ 'cargo', 'delay' ] };
const empty = () => blank( 'message', 'Açık bir müşteri mesajı yok. Ayarlar’da Modüller’i açarak ekleyebilirsin.' );
const shared = { tab: 'ayarlar', back: 'ayarlar', load: () => texts, ghost: () => ghosts( 5 ) };
export const templates = { ...shared,
	view( { items } ) {
		const page = title( 'Mesaj şablonları', 'Müşteriye giden mesajlar' );
		if ( ! Object.keys( items ).length ) return page + empty();
		const state = item => {
			const active = Object.keys( item ).filter( key => item[ key ].on && ! item[ key ].muted );
			return active.length > 1 ? active.length + ' kanal' : channel[ active[ 0 ] ] || 'Kapalı';
		};
		const both = Object.keys( items.cargo || {} ).some( key => items.cargo[ key ].on && items.shipped?.[ key ]?.on );
		return page + Object.entries( sets ).map( ( [ name, ids ] ) => {
			const rows = ids.filter( id => items[ id ] ).map( id => row( { to: list + '/' + id }, events[ id ][ 1 ], events[ id ][ 0 ], val( state( items[ id ] ) ) ) );
			return rows.length ? label( name ) + group( rows, 'texts' ) : '';
		} ).join( '' ) + ( both ? hint( 'Kargoya verildi ve kargo takip mesajları birlikte açık. Müşteriye iki mesaj gidebilir.' ) : '' );
	},
};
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
				( msg.muted ? hint( 'E-posta modülü kapalı. Açılana kadar bu mesaj gitmez.' ) : '' ) +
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
			toast( 'Şablon kaydedildi' );
			return 'back';
		} );
	},
};
