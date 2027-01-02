/** Ayarlar. Only the order and wording live here. The existing payment, connection and feature routes own all writes. */
import { boot, get, post, forget, remember } from 'codela-panel/api';
import { esc, icon, tap, val, row, toggle, group, title, label, ghosts, cover, hint, toast, select, save } from 'codela-panel/ui';
import { say, turn } from 'codela-panel/modules';
import { parts } from 'codela-panel/parts';
import { tune, bank } from 'codela-panel/tune';
import { previews } from 'codela-panel/soon';
import { payment } from 'codela-panel/money';
import { phoneRow } from 'codela-panel/phone';

const anlat = {
	'accounting-export': [ 'Siparişleri Excel’e aktar', 'Muhasebecine göndereceğin siparişleri seç.' ],
	'checkout-pro': [ 'Ödeme sırasında istenen bilgiler', 'Sipariş verirken müşteriden ne istensin?' ], 'gift-wrap': [ '', 'Müşterin öderken hediye paketi isteyebilir.' ], fraud: [ 'Şüpheli siparişi beklet', 'Sen bakana kadar kargoya verilmez.' ], taksit: [ '', 'Ürün ve ödeme sayfasında taksitler görünür.' ],
	'eft-notify': [ 'Müşteri ödediğini bildirsin', 'Havaleyi yapınca sana haber verir, sen onaylarsın.' ], 'payment-reminder': [ 'Ödemeyi hatırlat', 'Havalesini yapmayan müşteriye mesaj gider.' ],
	'cargo-tracking': [ '', 'Takip numarasını yazınca müşterin kargosunu izler.' ], 'delay-monitor': [ 'Gecikeni haber ver', 'Kargo uzun süre varmazsa müşterine haber gider.' ], 'delivery-eta': [ 'Teslim günü yazısı', 'Ürün sayfasında “Cuma günü kapında” gibi yazar.' ], 'free-shipping-bar': [ 'Ücretsiz kargo çubuğu', 'Ücretsiz kargoya ne kadar kaldığını gösterir.' ],
	kvkk: [ 'Yasal metinler', 'Ödeme sayfasında sözleşme onayı ister.' ], 'invoice-pdf': [ '', 'Müşterin faturasını kendisi indirir.' ], 'urgency-badge': [ 'Son kalan ürün yazısı', 'Stok azalınca ürünün üstünde yazar.' ], 'trust-badges': [ 'Güven yazıları', 'Müşterinin içini rahatlatan kısa yazılar.' ], 'live-visitor': [ 'Kaç kişi bakıyor', 'Ürüne o an kaç kişinin baktığı yazar.' ],
	'whatsapp-button': [ '', 'Müşterin tek dokunuşla sana yazar.' ], 'quote-pdf': [ 'Teklif isteme', 'Müşterine teklif kâğıdı hazırlarsın.' ], 'stock-alert': [ 'Stok azalınca haber ver', 'Azalan ya da biten ürün için sana haber gelir.' ], 'marketplace-sync': [ 'Tedarikçi dosyası', 'Stok ve fiyat bir dosyadan kendiliğinden yenilenir.' ],
	helpdesk: [ 'Mesajlar', 'Müşterin siteden sana yazar, iade ister.' ], 'cart-recovery': [ 'Sepeti hatırlat', 'Sepetini yarım bırakana mesaj gider.' ], 'review-request': [ 'Yorum iste', 'Siparişten sonra müşterinden yorum ister.' ], 'basket-rules': [ '', '3 al 2 öde gibi indirimler, kod istemez.' ], profit: [ '', 'Giderler düşünce ne kaldığını gösterir.' ],
};
const flows = { 'cart-recovery': 'sepet', 'review-request': 'yorum', 'payment-reminder': 'odeme', 'delay-monitor': 'gecikme' };
export const nameOf = slug => anlat[ slug ]?.[ 0 ] || say( { slug } ).name;
const yazi = [ 'Yazılar', 'E-posta metni', 'WhatsApp metni', 'SMS metni', 'Ürün sayfasında yazan', 'Müşterinin gördüğü yazı', 'Sana gelen mesaj', 'Onay yazısı' ];
const seyrek = [ 'Seçenekler', 'Kupon', 'Simgeler', 'Sipariş veremesin', 'Hiç incelenmesin', 'Teklif kâğıdında' ];
export function topla( html, slug ) {
	const box = document.createElement( 'template' ); box.innerHTML = html;
	const form = box.content.querySelector( 'form' ) || box.content;

	const simge = [ ...form.querySelectorAll( 'select[name^=icon]' ) ].map( x => x.closest( '.group>*' ) );
	if ( simge.length ) { const eski = [ ...form.querySelectorAll( ':scope>.group' ) ], tek = eski[ 0 ], kutu = document.createElement( 'div' ), bas2 = document.createElement( 'h2' ); kutu.className = 'group'; bas2.className = 'list-label'; bas2.textContent = 'Simgeler'; kutu.append( ...simge ); eski.slice( 1 ).forEach( g => { tek.append( ...g.children ); g.remove(); } ); form.querySelector( ':scope>.cta' ).before( bas2, kutu ); [ ...tek.children ].forEach( ( x, i ) => { x.querySelector( 'span' ).textContent = i + 1 + '. yazı'; } ); [ ...kutu.children ].forEach( ( x, i ) => { x.querySelector( 'span' ).textContent = i + 1 + '. yazı'; } ); }
	if ( [ 'delivery-eta', 'fraud', 'free-shipping-bar', ...Object.keys( flows ) ].includes( slug ) ) {
		const items = [ ...form.children ];
		const index = items.findIndex( ( item, i ) => item.matches( 'h2' ) && items.slice( 0, i ).reduce( ( n, x ) => n + x.querySelectorAll( '[name]' ).length, 0 ) >= 3 );
		if ( index >= 0 ) {
			const details = document.createElement( 'details' );
			details.className = 'gizli';
			details.innerHTML = '<summary class="group"><span class="row">' + icon( 'more', 21 ) + '<span class="grow">Gelişmiş ayarlar</span>' + icon( 'next', 16 ) + '</span></summary>';
			items[ index ].before( details );
			details.append( ...items.slice( index ).filter( x => ! x.matches( '.cta' ) ) );
		}
		return box.innerHTML;
	}
	for ( const [ names, text, glyph ] of [ [ seyrek, 'Diğer ayarlar', 'more' ], [ yazi, 'Yazıyı değiştir', 'edit' ] ] ) {
		const list = [ ...form.children ], out = [];
		list.forEach( ( el, i ) => { const has = x => x.matches?.( 'h2' ) && names.includes( x.textContent ); const inner = el.matches( '[data-when]' ) && [ ...el.children ].some( has );
			if ( ! has( el ) && ! inner ) return; out.push( el ); if ( inner ) return;
			for ( let j = i + 1; list[ j ] && ! list[ j ].matches( 'h2,.cta,[data-when]:has(h2)' ); j++ ) out.push( list[ j ] ); } );
		if ( ! out.length ) continue;
		const d = document.createElement( 'details' ); d.className = 'gizli'; d.innerHTML = `<summary class="group"><span class="row">${ icon( glyph, 21 ) }<span class="grow">${ text }</span>${ icon( 'next', 16 ) }</span></summary>`;
		const cta = form.querySelector( ':scope>.cta' ); d.append( ...out ); cta ? cta.before( d ) : form.append( d );
	}
	return box.innerHTML;
}
const yeri = { 'basket-rules': [ 'kampanyalar/kurallar', 'cart', 'Kuralların' ], profit: [ 'raporlar/karlilik', 'bank', 'Kârlılık raporu' ] };
const ornek = { 'urgency-badge': v => `<em class="ates">${ esc( v.stock_msg.replace( '{qty}', '3' ) ) }</em>`, 'live-visitor': v => `<em>${ icon( 'eye', 15 ) }${ esc( v.counter_text.replace( '{n}', '6' ) ) }</em>`, 'trust-badges': v => `<span class="guven">${ v.badges.filter( b => b.label ).map( b => `<em>${ icon( 'check', 13 ) }${ esc( b.label ) }</em>` ).join( '' ) }</span>`, 'whatsapp-button': v => `<em class="wa">${ icon( 'message', 15 ) }${ esc( v.label ) }</em>` };
const tek = { address: [ 'İl ve ilçe listeden seçilsin' ], 'back-in-stock': [ 'Stok gelince müşteriye haber' ], 'visitor-count': [], email: [ 'E-posta gitsin', 'mail' ] };

// The inventory is also checked against ModuleRegistry on a real store.
export const inventory = {
	urun: [ [ 'delivery-eta', 'urgency-badge', 'trust-badges', 'live-visitor' ], [ 'whatsapp-button', 'quote-pdf' ] ],
	odeme: [ [ 'free-shipping-bar', 'basket-rules', 'gift-wrap' ] ],
	tahsilat: [ [ 'taksit', 'checkout-pro', 'address' ] ],
	havale: [ [ 'eft-notify' ] ],
	siparis: [ [ 'e-invoice', 'invoice-pdf', 'accounting-export' ], [ 'fraud', 'profit' ] ],
	kargo: [ [ 'cargo-tracking', 'store-pickup' ], [ 'stock-alert', 'back-in-stock', 'marketplace-sync' ] ],
	mesaj: [ [ 'helpdesk', 'webhooks', 'review-request', 'delay-monitor', 'cart-recovery', 'payment-reminder' ], [ 'email', 'sms', 'whatsapp' ] ],
	pazar: [ [ 'marketplaces' ], [ 'measurement', 'visitor-count' ] ],
};
const topics = {
	urun: [ 'box', 'Ürün sayfası', 'Teslim günü, WhatsApp' ],
	odeme: [ 'cart', 'Sepet', 'Kargo çubuğu, hediye paketi' ],
	siparis: [ 'receipt', 'Sipariş ve fatura', 'Fatura, Excel, şüpheli sipariş' ],
	kargo: [ 'truck', 'Kargo takibi ve stok', 'Gecikme, stok uyarısı' ],
	mesaj: [ 'message', 'Otomasyonlar', 'E-posta, SMS, WhatsApp' ],
	pazar: [ 'store', 'Pazaryeri ve reklam', 'Trendyol, N11, Google, Meta' ],
};
const section = slug => Object.keys( inventory ).find( k => inventory[ k ].flat().includes( slug ) );
const home = { tahsilat: 'ayarlar/odeme', havale: 'ayarlar/odeme/havale', mesaj: 'ayarlar/otomasyon' };
const parent = slug => ( boot.duty && section( slug ) === 'mesaj' ? 'ayarlar/ozellik/mesaj' : home[ section( slug ) ] ) || ( section( slug ) ? 'ayarlar/ozellik/' + section( slug ) : 'ayarlar' );
const find = ( data, slug ) => data.modules.rows.flatMap( m => [ m, ...m.kids ] ).find( m => m.slug === slug );
const isOn = ( data, slug ) => !! find( data, slug )?.on;
const status = on => on ? 'Açık' : 'Kapalı';
const firms = ( data, key ) => ! data.links ? [] : parts.flatMap( part => part.joins?.[ key ]?.( data.links ) || [] )
	.map( html => html.includes( 'class="val' ) ? html : html.replace( /(<span class="grow">[^<]*<\/span>)/, '$1' + val( 'Bağla' ) ) );
function allFirms( data, key ) {
	const rows = firms( data, key );
	rows.splice( key === 'kargo' ? rows.length : 1, 0, ...previews( key ) );
	return rows;
}
const connected = ( data, key ) => {
	const n = firms( data, key ).filter( html => html.includes( '>Bağlı<' ) ).length;
	return val( n ? n + ' bağlı' : 'Bağla' );
};
const source = [ 'modules', ...( boot.duty ? [] : [ 'links' ] ) ];
const child = { tab: 'ayarlar', back: 'ayarlar', ghost: () => ghosts( 4 ) };
const line = ( data, slug ) => {
	if ( slug === 'marketplaces' ) return allFirms( data, 'pazar' ).join( '' );
	if ( slug === 'measurement' ) return firms( data, 'reklam' ).join( '' );
	if ( slug === 'sms' ) return ! boot.duty && row( { to: 'ayarlar/a/sms' }, 'sms', 'SMS', val( status( isOn( data, 'sms' ) ) ) );
	if ( slug === 'webhooks' ) return ! boot.duty && row( { to: 'ayarlar/otomasyon' }, 'flow', 'Otomasyonlar' );
	if ( slug === 'e-invoice' ) return ! boot.duty && row( { to: 'ayarlar/fatura/program' }, 'receipt', 'Fatura programı', connected( data, 'fatura' ) );
	const m = find( data, slug );
	if ( ! m ) return '';
	if ( Object.hasOwn( tek, slug ) ) return toggle( 'turn:' + slug, tek[ slug ][ 1 ] || say( m ).icon, tek[ slug ][ 0 ] || nameOf( slug ), m.on );
	const to = ! boot.duty && flows[ slug ] ? 'ayarlar/otomasyon/' + flows[ slug ] : slug === 'store-pickup' ? 'ayarlar/kargo/teslim' : 'ayarlar/a/' + slug;
	return row( { to }, say( m ).icon, nameOf( slug ), val( slug === 'whatsapp' && ! m.on ? 'Bağla' : status( m.on ) ) );
};
export const channelAction = ( ...args ) => topic.act( ...args );
export const channels = data => group( inventory.mesaj.flat().filter( k => k !== 'webhooks' && ! flows[ k ] ).map( k => line( data, k ) ) );
const topic = { ...child, load: source, back: 'ayarlar/ozellikler',
	view: ( data, { slug } ) => Object.hasOwn( topics, slug ) ? title( topics[ slug ][ 1 ] ) + inventory[ slug ].map( ( list, i ) => {
		const rows = group( list.map( x => line( data, x ) ) );
		return rows && slug === 'pazar' ? label( i ? 'Reklam ve ölçüm' : 'Pazaryerleri' ) + rows : rows;
	} ).join( '' ) +
		( slug === 'urun' && isOn( data, 'growth' ) ? group( [ row( { to: 'ayarlar/yer' }, 'list', 'Ürün sayfasında yeri' ) ] ) : '' ) : title( 'Bulunamadı' ),
	act: ( data, n, slug ) => n === 'turn' ? turn( slug, ! isOn( data, slug ), nameOf( slug ) ).then( async () => { if ( ! boot.duty ) await get( 'links' ); return 'stay'; } ) : null,
};
const preview = m => ornek[ m.slug ] && m.values ? '<div class="group onizle" aria-label="Müşterin böyle görür"><img src="' + esc( m.image ) + '" alt=""><div><b>Terra Seramik Vazo</b><span>1.250 ₺</span>' + ornek[ m.slug ]( m.values ) + '</div></div>' : '';
const feature = { ...child, files: tune.files, back: ( { slug } ) => parent( slug ), load: ( { slug } ) => 'modules/' + slug,
	view( m, p ) {
		const { slug } = m, link = yeri[ slug ];
		const body = ! boot.duty && slug === 'helpdesk' ? '' : m.tune ? topla( tune.view( m, p ), slug ) : link ? group( [ row( { to: link[ 0 ] }, link[ 1 ], link[ 2 ] ) ] ) : '';
		return title( nameOf( slug ), anlat[ slug ]?.[ 1 ] || say( m ).sub ) + preview( m ) +
			( flows[ slug ] && ! boot.duty ? '' : group( [ toggle( 'power', say( m ).icon, status( m.on ), m.on ) ] ) ) + ( m.on ? body : '' ) + ( slug === 'sms' ? group( [ row( { to: 'ayarlar/baglantilar/netgsm' }, 'sms', 'Netgsm' ) ] ) : '' );
	},
	async act( m, name, value, screen, params ) {
		if ( name !== 'power' ) return tune.act( m, name, value, screen, params );
		if ( m.slug === 'helpdesk' && m.on && ! confirm( 'Kapatırsan müşterin siteden yazamaz ve iade isteği gönderemez.' ) ) return;
		await turn( m.slug, ! m.on, nameOf( m.slug ) );
		await get( 'modules/' + m.slug );
		return 'stay';
	},
	ready( screen ) {
		tune.ready( screen );
		const form = screen.querySelector( 'form' );
		if ( ! form ) return;
		form.addEventListener( 'invalid', e => { const d = e.target.closest( 'details' ); if ( d ) d.open = true; }, true );
		if ( [ ...form.elements ].every( el => el.matches( '[type=checkbox],[type=submit],button,fieldset' ) ) ) {
			form.querySelector( '.cta' )?.remove();
			document.body.classList.remove( 'has-cta' );
			form.dataset.auto = '1';
			form.addEventListener( 'change', () => form.requestSubmit() );
		}
	},
	async submit( m, values, form, p ) {
		if ( ! form.dataset.auto ) return tune.submit( m, values, form, p );
		const inputs = [ ...form.querySelectorAll( 'input' ) ];
		inputs.forEach( el => { el.disabled = true; } );
		try { await tune.submit( m, values, form, p ); return 'stay'; }
		catch ( error ) { inputs.forEach( el => { el.checked = el.defaultChecked; } ); throw error; }
		finally { inputs.forEach( el => { el.disabled = false; } ); }
	},
};

const problems = {
	payment: [ 'ayarlar/odeme', 'card', 'Ödeme yöntemi seç', 'Seçmezsen müşterin ödeyemez' ],
	iban: [ 'ayarlar/odeme/hesap', 'bank', 'IBAN’ını yaz', 'Müşterin parayı nereye atacağını görmez' ],
	shipping: [ 'ayarlar/kargo', 'truck', 'Kargo ücretini yaz', 'Yazmazsan sipariş tamamlanmaz' ],
	seller: [ 'ayarlar/satici', 'receipt', 'Satıcı bilgilerini yaz', 'Satış sözleşmende adın boş kalır' ],
};
const tile = ( to, i, n, sub, extra = '', cls = '' ) => tap( { to, cls: 'mod on ' + cls }, '<i>' + icon( i, 22 ) + '</i><span class="grow"><b>' + esc( n ) + '</b><small>' + esc( sub ) + '</small></span>' + extra + icon( 'next', 16 ) );
const warning = list => '<div class="sade-head">' + title( 'Ayarlar' ) + ( list.length ?
	'<button class="sade-warn" aria-controls="needs" aria-expanded="false">' + icon( 'alert', 17 ) + 'Satış için ' + list.length + ' eksik' + icon( 'down', 14 ) + '</button></div>' +
	'<div id="needs" class="group eksik" hidden>' + list.map( k => tile( ...problems[ k ] ) ).join( '' ) + '</div>' : '</div>' );
const sablonlar = { ev: [ 'Ev ve dekorasyon', 'Doğal dokular, sade yaşam', 'Vazo, aydınlatma, sehpa', 10 ], giyim: [ 'Giyim ve aksesuar', 'Yeni sezon burada', 'Üst giyim, elbise, çanta', 6 ], kozmetik: [ 'Kozmetik ve bakım', 'Günlük bakımın burada', 'Cilt bakımı, makyaj, banyo', 6 ], genel: [ 'Genel mağaza', 'Yeni ürünler burada', 'Hediye, kutu, set', 6 ], agency: [ 'Ajans', 'Codela', '', 0 ] };
const presetPath = 'settings/presets';
// Those another plugin of the site brings say their own name.
const presetAbout = ( data, slug ) => sablonlar[ slug ] || [ data.more[ slug ].name, '', '', 0 ];
const presetList = { ...child, load: presetPath,
	view: data => title( 'Şablon', boot.service ? 'Sitenin ana sayfası buna göre açılır.' : 'Mağazanın ana sayfası ve kategorileri buna göre kurulur.' ) +
		'<div class="sablonlar">' + Object.entries( data.choices ).map( ( [ slug, image ] ) =>
			tap( { to: 'ayarlar/sablon/' + slug, cls: data.current === slug ? 'secili' : '' },
				'<img src="' + esc( image ) + '" alt="">' + ( data.current === slug ? '<em>' + icon( 'check', 15 ) + 'Kullanımda</em>' : '' ) +
				'<b>' + esc( presetAbout( data, slug )[ 0 ] ) + '</b>' ) ).join( '' ) + '</div>',
};
const presetDetail = { ...child, back: 'ayarlar/sablon', load: presetPath,
	view( data, { slug } ) {
		if ( ! Object.hasOwn( data.choices, slug ) ) return title( 'Şablon bulunamadı' );
		const [ name, caption, categories, count ] = presetAbout( data, slug ), more = data.more[ slug ];
		return title( name ) + '<div class="cover sablon-ust"><img src="' + esc( data.choices[ slug ] ) + '" alt=""><b>' + esc( caption ) + '</b></div>' +
			( more ? hint( more.text ) + group( [ row( { href: more.preview, extra: { target: '_blank' } }, 'eye', 'Önizle' ) ] ) + ( more.note ? hint( more.note ) : '' ) : group( [ categories && '<div class="row">' + icon( 'grid', 21 ) + '<span class="grow">' + esc( categories ) + '</span></div>',
				count > 0 && toggle( 'cevir:' + slug, 'box', count + ' örnek ürün de gelsin', data.sample === slug ) ] ) +
			hint( 'Kendi ürünlerin, siparişlerin ve yazdığın sayfalar silinmez.' ) ) +
			( data.current === slug ? '' : '<div class="cta fixed">' + tap( { act: 'kullan:' + slug, cls: 'primary' }, 'Bu şablonu kullan' ) + '</div>' );
	},
	async act( data, name, slug ) {
		if ( name === 'cevir' ) {
			data.sample = data.sample === slug ? '' : slug;
			toast( data.sample ? 'Örnek ürünler gelecek' : 'Örnek ürünler gelmeyecek' );
			return 'stay';
		}
		if ( name !== 'kullan' ) return;
		const updated = await post( presetPath, { slug, sample: data.sample === slug } );
		forget( 'settings' ); forget( 'storefront' ); forget( 'products' ); forget( 'home' );
		remember( presetPath, updated );
		toast( 'Şablon değişti' );
		return 'back';
	},
};
const shop = s => '<div class="group magaza">' + cover( { ...s.cover, title: s.store.name, domain: s.domain } ) + [
	row( { to: 'vitrin' }, 'brush', boot.service ? 'Görünüm' : 'Vitrin' ),
	boot.team && ( ! boot.service || Object.keys( s.presets ).length > 0 ) && row( { to: 'ayarlar/sablon' }, 'template', 'Şablon', val( sablonlar[ s.preset ]?.[ 0 ] || s.presets[ s.preset ] || ( boot.service ? '' : 'Genel mağaza' ) ) ),
	row( { to: 'ayarlar/magazam' }, 'store', mine ),
].filter( Boolean ).join( '' ) + '</div>';
const out = () => group( [ tap( { href: boot.logout, cls: 'row' }, icon( 'logout', 21 ) + '<span class="grow">Çıkış yap</span>' ) ] );
const settings = { root: true, load: boot.service ? 'settings' : [ 'settings', 'modules' ], ghost: () => title( 'Ayarlar' ) + ghosts( 5 ),
	view( data ) {
		if ( boot.service ) return title( 'Ayarlar' ) + '<div class="sade-main">' + shop( data ) + group( [ phoneRow() ] ) + out() + '</div>';
		const s = data.settings;
		return warning( s.missing ) + '<div class="sade-main">' + shop( s ) + group( [
			row( { to: 'ayarlar/ozellikler' }, 'grid', 'Özellikler' ),
			row( { to: 'ayarlar/odeme' }, 'card', 'Ödeme yöntemleri' ),
			row( { to: 'ayarlar/teslimat' }, 'truck', 'Kargo ücreti ve firması' ),
			line( data, 'kvkk' ),
			row( { to: 'ayarlar/bildirimler' }, 'bell', 'Bildirimler' ),
		], 'v2actions' ) + out() + '</div>';
	},
	ready( screen ) {
		const button = screen.querySelector( '.sade-warn' );
		button?.addEventListener( 'click', () => {
			const box = screen.querySelector( '#needs' );
			box.hidden = ! box.hidden;
			button.setAttribute( 'aria-expanded', String( ! box.hidden ) );
		} );
	},
};
const features = { ...child, view: () => title( 'Özellikler' ) + group( [
	...Object.entries( topics ).map( ( [ key, [ glyph, name ] ] ) => row( { to: key === 'mesaj' && boot.team ? home.mesaj : 'ayarlar/ozellik/' + key }, glyph, name ) ),
	row( { to: 'ayarlar/brain' }, 'spark', 'Brain' ),
] ) };
const place = boot.service ? 'Site' : 'Mağaza', mine = boot.service ? 'Sitem' : 'Mağazam';
const store = { ...child, load: 'settings', view: s => title( mine ) + group( [
	s.closable && row( { to: 'ayarlar/durum' }, 'eye', place + ' durumu', val( s.open ? 'Açık' : 'Çok yakında' ) ),
	row( { to: 'ayarlar/magaza' }, 'store', place + ' ve iletişim bilgileri' ),
	! boot.service && row( { to: 'ayarlar/satici' }, 'receipt', 'Satıcı bilgileri' ),
	boot.team && row( { to: 'ayarlar/ekip' }, 'people', 'Ekip ve yetkiler' ),
] ) + ( boot.technical ? group( [ row( { to: 'ayarlar/teknik' }, 'code', 'Teknik ayarlar' ) ] ) : '' ) };
const methods = { ...child, load: [ 'payment', ...source ],
	view: data => {
		const p = data.payment;
		return title( 'Ödeme yöntemleri' ) + ( p.wire || p.door || [ ...p.cards, ...p.others ].some( x => x.on ) ? '' : '<p class="not">' + icon( 'alert', 18 ) + 'Müşterin ödeyebilsin diye en az birini aç.</p>' ) +
			group( [ row( { to: 'ayarlar/odeme/kart' }, 'card', 'Kredi kartı', connected( data, 'odeme' ) ),
				p.wire !== null && row( { to: 'ayarlar/odeme/havale' }, 'bank', 'Havale / EFT', val( status( p.wire ) ) ),
				p.door !== null && toggle( 'turn:door', 'truck', 'Kapıda ödeme', p.door ),
				...p.others.map( x => row( { href: x.link }, 'card', x.name, val( status( x.on ) ) ) ),
			] ) + group( inventory.tahsilat.flat().map( k => line( data, k ) ) );
	},
	act: ( data, ...args ) => args[ 1 ] === 'address' ? topic.act( data, ...args ) : payment.act( data.payment, ...args ),
};
const wire = { ...payment, back: 'ayarlar/odeme', load: [ 'payment', 'modules' ],
	act: ( data, ...args ) => payment.act( data.payment, ...args ),
	view: ( { payment: p, modules } ) => title( 'Havale / EFT', 'Müşterin hesabına gönderir.' ) + group( [ toggle( 'turn:wire', 'bank', status( p.wire ), p.wire ) ] ) +
		( ! p.wire ? '' : label( 'Hesapların' ) + group( [
			...p.accounts.map( ( a, n ) => row( { to: 'ayarlar/odeme/hesap/' + n }, 'bank', a.bank || a.name, val( '•••• ' + a.iban.replace( /\s/g, '' ).slice( -4 ) ) ) ),
			row( { to: 'ayarlar/odeme/hesap' }, 'plus', 'Hesap ekle' ),
		] ) ) + group( [ line( { modules }, 'eft-notify' ) ] ),
};
const shipping = { ...child, load: [ 'settings', ...source ],
	view: data => title( 'Kargo ücreti ve firması' ) + group( [
		row( { to: 'ayarlar/kargo' }, 'truck', 'Kargo ücreti', data.settings.shipping.length ? '' : val( 'Eksik', 'warn' ) ),
		! boot.duty && row( { to: 'ayarlar/teslimat/firma' }, 'barcode', 'Kargo firması', connected( data, 'kargo' ) ),
	] ),
};
const list = ( key, back, name, sub ) => ( { ...child, back, load: 'links', view: links => title( name, sub ) + group( allFirms( { links }, key ) ) } );
const old = { growth: 'ozellik/urun', finance: 'ozellik/siparis', shipping: 'ozellik/kargo', checkout: 'ozellik/odeme', 'bank-transfer': 'ozellik/odeme', notifications: 'ozellik/mesaj',
	'store-pickup': 'kargo/teslim', 'e-invoice': 'fatura/program', 'card-payment': 'odeme/kart', 'cargo-label': 'teslimat/firma', webhooks: 'otomasyon', sms: 'baglantilar/netgsm', marketplaces: 'ozellik/pazar', measurement: 'ozellik/pazar' };
const redirect = { view: () => ghosts( 3 ), ready: ( _, d, { slug } ) => {
	if ( ! boot.duty && flows[ slug ] ) return 'replace:ayarlar/otomasyon/' + flows[ slug ];
	if ( slug === 'store-appearance' ) return 'replace:vitrin';
	if ( slug === 'product-import' ) return 'replace:urunler';
	if ( Object.hasOwn( old, slug ) ) return 'replace:ayarlar/' + old[ slug ];
	return 'replace:' + ( Object.hasOwn( tek, slug ) ? parent( slug ) : slug ? 'ayarlar/a/' + slug : 'ayarlar' );
} };
const placement = { ...child, back: 'ayarlar/ozellik/urun', load: 'modules/growth/settings',
	view: d => title( 'Ürün sayfasında yeri' ) + '<form>' + group( Object.entries( d.values ).map( ( [ k, v ] ) =>
		select( k, nameOf( k ), v, [ [ 'afterprice', 'Fiyattan sonra' ], [ 'afterexcerpt', 'Kısa açıklamadan sonra' ],
			[ 'beforecart', 'Sepete ekle düğmesinden önce' ], [ 'aftercart', 'Sepete ekle düğmesinden sonra' ], [ 'aftermeta', 'Ürün bilgilerinden sonra' ] ] ) ) ) + save() + '</form>',
	async submit( _, answers ) {
		remember( placement.load, await post( placement.load, { answers } ) );
		toast( 'Kaydedildi' ); return 'back';
	},
};
export const routes = [
	[ 'ayarlar/yer', placement ],
	[ 'ayarlar/moduller/taksit/ayar/:slug', bank ],
	[ 'ayarlar', settings ], [ 'ayarlar/ozellikler', features ],
	...( boot.team ? [ [ 'ayarlar/ozellik/mesaj', { view: () => ghosts( 3 ), ready: () => 'replace:' + home.mesaj } ] ] : [] ), [ 'ayarlar/ozellik/:slug', topic ], [ 'ayarlar/a/:slug', feature ], [ 'ayarlar/magazam', store ],
	[ 'ayarlar/odeme', methods ], [ 'ayarlar/odeme/kart', list( 'odeme', 'ayarlar/odeme', 'Kredi kartı', 'Para doğrudan senin hesabına gelir.' ) ],
	[ 'ayarlar/odeme/havale', wire ], [ 'ayarlar/teslimat', shipping ],
	[ 'ayarlar/teslimat/firma', list( 'kargo', 'ayarlar/teslimat', 'Kargo firması', 'Bağlayınca barkod panelden çıkar.' ) ],
	[ 'ayarlar/fatura/program', list( 'fatura', 'ayarlar/ozellik/siparis', 'Fatura programı', 'Faturan siparişten tek dokunuşla kesilir.' ) ],
	[ 'ayarlar/moduller', redirect ], [ 'ayarlar/moduller/:slug', redirect ], [ 'ayarlar/moduller/:slug/ayar', redirect ],
	...( boot.team ? [ [ 'ayarlar/sablon', presetList ], [ 'ayarlar/sablon/:slug', presetDetail ] ] : [] ),
];
