/**
 * Değişiklik geçmişi: what was changed in the panel, by whom and when; and what Brain and the shop finished by
 * themselves. The server sends short words (StoreAppHistory, StoreAppJobs), the sentences are here.
 */
import { boot, get, post, remember, forget } from 'codela-panel/api';
import { esc, icon, money, tap, clock, dayName, row, info, toggle, group, hint, label, title, blank, ghosts, toast } from 'codela-panel/ui';
import { say } from 'codela-panel/modules';

/* ------------------------------------------------------------ Changes */

const range = list => list?.length ? list.map( money ).join( '–' ) : 'yok', count = n => n === null ? 'sayılmıyor' : n;
const firms = { geliver: 'Geliver', netgsm: 'Netgsm', kolaybi: 'KolayBi', bizimhesap: 'Bizim Hesap', parasut: 'Paraşüt', biller: 'Fatura firması', iyzico: 'iyzico', paytr: 'PayTR', trendyol: 'Trendyol', n11: 'N11',
	google: 'Google Analytics', meta: 'Meta', tiktok: 'TikTok', merchant: 'Google Merchant', ads: 'Reklam izni', bacs: 'Havale', cod: 'Kapıda ödeme' };
const named = i => firms[ i.of ] || i.name || i.of || '', module = i => i.of ? say( { slug: i.of, name: i.of } ).name : '';
/** What is new in a product, the numbers first. */
function goods( i ) {
	const list = [ i.price && `Fiyat ${ range( i.price[ 0 ] ) } → ${ range( i.price[ 1 ] ) }`, i.sale && ( i.sale[ 1 ] ? `İndirimli fiyat ${ range( i.sale[ 1 ] ) }` : 'İndirim kalktı' ),
		i.stock && `Stok ${ count( i.stock[ 0 ] ) } → ${ count( i.stock[ 1 ] ) }`, i.visible && ( i.visible[ 1 ] ? 'Yayına alındı' : 'Taslağa alındı' ) ].filter( Boolean );
	return list.join( ', ' ) || 'Ürün düzenlendi';
}
/** Word => [ icon, sentence, what it is about ]. A word without a line of its own is not shown. */
const number = i => i.name ? '#' + i.name : '', name = i => i.name || '';
const lines = {
	setting: [ 'sliders', i => i.changes?.[ 0 ]?.group || 'Ayar değişti' ],
	'order.new': [ 'bag', 'Sipariş eklendi', number ], 'order.edit': [ 'bag', i => i.total ? `Sipariş düzenlendi, ${ money( i.total[ 0 ] ) } → ${ money( i.total[ 1 ] ) }` : 'Sipariş düzenlendi', number ],
	'order.confirm': [ 'bank', 'Ödeme onaylandı', number ], 'order.review': [ 'shield', 'Şüpheli sipariş onaylandı', number ], 'order.ship': [ 'truck', 'Kargoya verildi', number ], 'order.part': [ 'truck', 'Bir kısmı kargoya verildi', number ],
	'order.call': [ 'bell', 'Müşteriye “siparişin hazır” haberi gitti', number ], 'order.finish': [ 'check', 'Sipariş tamamlandı', number ], 'order.cancel': [ 'x', 'Sipariş iptal edildi', number ],
	'order.note': [ 'edit', 'Siparişe not eklendi', number ], 'order.unnote': [ 'edit', 'Siparişin notu silindi', number ], 'order.refund': [ 'undo', i => i.sum ? money( i.sum ) + ' iade edildi' : 'İade kaydedildi', number ],
	'bill.put': [ 'receipt', 'Fatura eklendi', number ], 'bill.make': [ 'receipt', 'Fatura kesildi', number ], 'bill.send': [ 'receipt', 'Fatura müşteriye gönderildi', number ], 'bill.remove': [ 'receipt', 'Fatura kaldırıldı', number ], 'bill.drop': [ 'receipt', 'Kesilemeyen fatura kapatıldı', number ],
	'label.buy': [ 'barcode', 'Kargo barkodu alındı', number ], 'label.cancel': [ 'barcode', 'Kargo barkodu iptal edildi', number ],
	'market.pick': [ 'store', 'Pazaryerine “hazırlanıyor” bildirildi', number ], 'market.bill': [ 'receipt', 'Fatura pazaryerine gönderildi', number ],
	'product.new': [ 'plus', 'Ürün eklendi', name ], product: [ 'box', goods, name ], 'product.options': [ 'list', 'Seçenekler değişti', name ], 'product.kind': [ 'box', 'Ürün türü değişti', name ],
	'product.file': [ 'doc', 'Ürünün dosyası değişti', name ], 'product.google': [ 'search', 'Google görünümü değişti', name ],
	'bring.go': [ 'download', 'Ürünler getirildi' ], 'bring.undo': [ 'undo', 'Getirilen ürünler geri alındı' ],
	'review.show': [ 'star', 'Yorum yayınlandı' ], 'review.hide': [ 'star', 'Yorum gizlendi' ], 'review.reply': [ 'star', 'Yoruma cevap yazıldı' ], 'review.unreply': [ 'star', 'Yorumun cevabı silindi' ],
	'message.reply': [ 'message', 'Mesaja cevap verildi' ], 'message.approved': [ 'undo', 'İade isteği onaylandı' ], 'message.rejected': [ 'undo', 'İade isteği reddedildi' ], 'message.resolved': [ 'check', 'Konuşma kapatıldı' ], 'message.reopen': [ 'message', 'Konuşma yeniden açıldı' ],
	'message.cargo': [ 'truck', 'İade kargo kodu gönderildi' ], 'message.label': [ 'barcode', 'İade barkodu alındı' ], 'message.unlabel': [ 'barcode', 'İade barkodu iptal edildi' ],
	'cart.remind': [ 'cart', 'Müşteriye sepeti hatırlatıldı' ], 'cart.remove': [ 'cart', 'Kalan sepet silindi' ],
	'coupon.new': [ 'tag', 'Kupon açıldı', name ], 'coupon.edit': [ 'tag', 'Kupon değişti', name ], 'coupon.remove': [ 'tag', 'Kupon silindi', name ],
	'rule.new': [ 'cart', 'Sepet kuralı eklendi' ], 'rule.edit': [ 'cart', 'Sepet kuralı değişti' ], 'rule.remove': [ 'cart', 'Sepet kuralı silindi' ],
	'content.new': [ 'doc', 'Yeni sayfa ya da yazı eklendi', name ], 'content.edit': [ 'doc', 'Sayfa değişti', name ], 'content.remove': [ 'doc', 'Sayfa silindi', name ],
	'look.logo': [ 'image', 'Logo değişti' ], 'look.accent': [ 'template', 'Vitrinin rengi değişti' ], 'look.look': [ 'template', 'Vitrinin görünümü değişti' ], 'look.section': [ 'template', 'Vitrinde bir bölüm değişti', name ], 'look.order': [ 'template', 'Vitrinde bölümlerin sırası değişti', name ],
	'shop.on': [ 'store', 'Mağaza satışa açıldı' ], 'shop.off': [ 'store', 'Mağaza “Çok yakında”ya alındı' ],
	'quote.answer': [ 'receipt', 'Teklif talebi yanıtlandı' ],
	'request.open': [ 'inbox', 'Talep yeniden açıldı' ], 'request.review': [ 'inbox', 'Talep görüşülüyor' ], 'request.done': [ 'check', 'Talep bitti' ],
	'outbox.retry': [ 'flow', 'Mesaj yeniden gönderildi' ],
	'set.presets': [ 'store', 'Mağaza şablonu değişti' ],
	'set.technical': [ 'shield', 'Teknik ayarlar değişti' ],
	'set.automations': [ 'flow', 'Otomasyon değişti' ],
	'set.templates': [ 'message', 'Mesaj şablonu değişti' ],
	'set.store': [ 'store', 'Mağaza bilgileri değişti' ], 'set.contact': [ 'call', 'İletişim bilgileri değişti' ], 'set.seller': [ 'receipt', 'Satıcı bilgileri değişti' ], 'set.etbis': [ 'shield', 'ETBİS kaydı değişti' ],
	'set.account': [ 'bank', 'Banka hesabı değişti' ], 'set.shipping': [ 'truck', 'Kargo ücreti değişti' ], 'set.pickup': [ 'store', 'Mağazadan teslim ayarı değişti' ], 'set.mail': [ 'mail', 'E-postalar açıldı' ],
	'set.costs': [ 'bank', 'Giderler değişti' ], 'set.goods': [ 'bank', 'Ürün maliyetleri değişti' ], 'set.brain': [ 'spark', 'Brain ayarı değişti' ], 'brain.undo': [ 'undo', 'Brain’in işi geri alındı' ],
	'pay.on': [ 'card', i => named( i ) + ' açıldı' ], 'pay.off': [ 'card', i => named( i ) + ' kapatıldı' ],
	'module.on': [ 'grid', i => module( i ) + ' açıldı' ], 'module.off': [ 'grid', i => module( i ) + ' kapatıldı' ], 'module.set': [ 'grid', i => module( i ) + ' ayarı değişti' ],
	'link.on': [ 'link', i => named( i ) + ' bağlandı' ], 'link.off': [ 'link', i => named( i ) + ' bağlantısı kaldırıldı' ], 'link.set': [ 'link', i => named( i ) + ' ayarı değişti' ],
	'team.access': [ 'people', 'Ekip erişimi değişti', name ],
	'team.new': [ 'people', 'Ekibe davet gönderildi', name ], 'team.edit': [ 'people', 'Ekipte görev değişti', name ], 'team.again': [ 'people', 'Ekip daveti yeniden gönderildi', name ], 'team.remove': [ 'people', 'Ekipten çıkarıldı', name ],
};

/** The day over its first line; `last` goes on from one part of the list to the next. */
let last = '', many = false;
const under = ( at, line ) => { const day = dayName( at ), top = day === last ? '' : label( last = day ); return top + line; };
const line = ( glyph, head, sub, end, to = '' ) => {
	const inner = `<i>${ icon( glyph, 21 ) }</i><span class="grow">${ esc( head ) }${ sub ? `<small>${ esc( sub ) }</small>` : '' }</span>${ end }`;
	return to ? tap( { to, cls: 'job notice' }, inner ) : `<div class="job notice">${ inner }</div>`;
};
const time = at => `<time>${ clock( at ) }</time>`;
function changed( r ) {
	const known = lines[ r.what ];
	if ( ! known ) return '';
	const [ glyph, text, about ] = known;
	const summary = ( r.info.changes || [] ).map( c => c.label + ' · ' + ( c.status || c.before + ' → ' + c.after ) ).join( ', ' );
	return under( r.at, line( glyph, typeof text === 'function' ? text( r.info ) : text, [ about?.( r.info ), summary, many && ( r.who || 'Eski ekip üyesi' ) ].filter( Boolean ).join( ' · ' ), time( r.at ), r.to ) );
}
export const history = { tab: 'ayarlar', back: 'ayarlar/ekip', load: () => 'history?all=1', ghost: () => title( 'Değişiklik geçmişi' ) + ghosts( 6 ), rows: changed,
	view( data ) {
		last = '';
		// With one person in the shop the name would only be repeated.
		many = data.team;
		return title( 'Değişiklik geçmişi' ) + ( data.rows.length ? `<div data-list class="change-list">${ data.rows.map( changed ).join( '' ) }</div>` + ( data.more ? '<button type="button" class="quiet" data-act="more">Daha fazla</button>' : '' ) + hint( 'Panelde yapılan değişiklikler 90 gün burada durur.' )
			: blank( 'clock', 'Panelde bir şey değişince burada görünür.' ) );
	},
};

/* -------------------------------------------------------------- Brain */

export const ways = { tab: 'ayarlar', back: 'ayarlar', load: 'brain/ways', ghost: () => title( 'Brain' ) + ghosts( 3 ),
	view: w => title( 'Brain' ) + group( [ toggle( 'auto', 'spark', 'Küçük işleri kendi yapsın', w.auto ), w.desk && toggle( 'reply', 'message', 'Mesajlara cevap önersin', w.reply ) ] ) +
		hint( `Her gece ürün fotoğraflarını${ w.light ? ' hafifletir ve eksik açıklamalarını' : 'n eksik açıklamalarını' } yazar. İstersen geri alırsın.` ) +
		group( [ row( { to: 'ayarlar/brain/isler' }, 'check', 'Bitirdiği işler' ) ] ) +
		label( 'Her zaman sana sorar' ) + group( [ info( 'bank', 'Para ve iade', '' ), info( 'tag', 'Fiyat ve stok', '' ), w.desk && info( 'message', 'Mesaja cevap', '' ), info( 'trash', 'Silme', '' ) ] ),
	act: ( w, name ) => name in w ? post( 'brain/ways', { [ name ]: ! w[ name ] } ).then( fresh => { remember( 'brain/ways', fresh ); forget( 'messages/' ); return 'stay'; } ) : null,
};

const at = { trendyol: 'Trendyol’dan', n11: 'N11’den' };
const finished = {
	alts: n => [ 'image', `${ n } fotoğrafın açıklaması yazıldı`, 'Google’da daha kolay bulunur' ], light: n => [ 'image', `${ n } fotoğraf hafifletildi`, 'Mağazan daha hızlı açılır' ],
	cart: n => [ 'cart', `${ n } müşteriye sepeti hatırlatıldı` ], pay: n => [ 'bank', `${ n } müşteriye ödemesi hatırlatıldı` ], back: n => [ 'bell', `${ n } müşteriye ürünün geldiği yazıldı` ],
	ask: n => [ 'star', `${ n } müşteriden yorum istendi` ], done: n => [ 'truck', `${ n } sipariş teslim edildi, tamamlandı` ], market: ( n, firm ) => [ 'store', `${ at[ firm ] || 'Pazaryerinden' } ${ n } sipariş alındı` ],
};
export const done = { tab: 'ayarlar', back: 'ayarlar/brain', load: 'brain/done', ghost: () => title( 'Brain bitirdi' ) + ghosts( 4 ),
	view( { rows } ) {
		last = '';
		return title( 'Brain bitirdi' ) + ( rows.map( r => {
			const [ kind, firm ] = r.what.split( ':' ), said = finished[ kind ]?.( r.count, firm );
			return said ? under( r.at, line( said[ 0 ], said[ 1 ], said[ 2 ], r.undo ? tap( { act: 'undo:' + r.id, cls: 'take-back', extra: { 'aria-label': said[ 1 ] + ': geri al' } }, 'Geri al' ) : time( r.at ) ) ) : '';
		} ).join( '' ) || blank( 'check', 'Mağazan kendi başına bir iş bitirince burada görünür.' ) );
	},
	act: ( _, name, id ) => name === 'undo' ? post( `brain/done/${ id }/undo`, {} ).then( fresh => { remember( 'brain/done', fresh ); forget( 'home' ); toast( 'Geri alındı' ); return 'stay'; } ) : null,
};
/** The line under Brain's suggestions on the first page. */
export const today = n => n ? group( [ row( { to: 'ayarlar/brain/isler' }, 'check', `Brain bugün ${ n } iş bitirdi` ) ], 'did' ) : '';
