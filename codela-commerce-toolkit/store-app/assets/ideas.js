/**
 * "Ne satacağımı bulalım": what somebody can sell follows from what they can do. One or two questions, then a short
 * list; the chosen one opens as a new product with its name and kind filled in. No price is ever suggested.
 */
import { esc, icon, tap, title, group } from 'codela-panel/ui';
import { plan } from 'codela-panel/products';

const asks = {
	'': [ 'Elinden ne geliyor?', [ [ 'el', 'brush', 'Elimle bir şey yapıyorum' ], [ 'hizmet', 'briefcase', 'Hizmet veriyorum' ], [ 'ders', 'people', 'Ders veriyorum' ], [ 'bul', 'question', 'Bilmiyorum, birlikte bulalım' ] ] ],
	el: [ 'Ne yapıyorsun?', [ [ 'dikis', 'bag', 'Dikiş, örgü, takı' ], [ 'evim', 'store', 'Ev eşyası, seramik, ahşap' ], [ 'bakim', 'gift', 'Sabun, mum, bakım' ], [ 'mutfak', 'cart', 'Yiyecek' ] ] ],
	bul: [ 'En iyi bildiğin iş ne?', [ [ 'muhasebe', 'doc', 'Muhasebe, ofis işi' ], [ 'ogretmen', 'people', 'Öğretmenlik' ], [ 'tasarim', 'brush', 'Tasarım, fotoğraf' ], [ 'tamir', 'wrench', 'Tamirat, ustalık' ], [ 'el', 'gift', 'El işi' ] ] ],
};
/** What it is: made to order travels like any product; a lesson is a service here. */
const G = [ 'goods', '', 'box' ], O = [ 'goods', 'Sipariş gelince yapılır', 'brush' ], H = [ 'service', 'Randevuyla', 'calendar' ], L = [ 'service', 'Yüz yüze ya da görüntülü', 'people' ], F = [ 'file', 'Bir kez hazırla, alan indirir', 'doc' ];
const lists = {
	dikis: [ [ 'İsim işlemeli çanta', O ], [ 'El dikimi tişört', G ], [ 'El örgüsü bere', G ], [ 'Ölçüye göre elbise', O ], [ 'Dikiş dersi', L ], [ 'Dikiş kalıbı', F ] ],
	evim: [ [ 'El yapımı vazo', G ], [ 'İsimli kase', O ], [ 'Ölçüye göre sehpa', O ], [ 'Sunum tepsisi', G ], [ 'Seramik dersi', L ], [ 'Mobilya yenileme', H ] ],
	bakim: [ [ 'El yapımı sabun', G ], [ 'Kokulu mum', G ], [ 'Hediye kutusu', G ], [ 'Nikâh hediyesi', O ], [ 'Sabun yapma dersi', L ], [ 'Tarif kitapçığı', F ] ],
	mutfak: [ [ 'Ev yapımı reçel', G ], [ 'Doğum günü pastası', O ], [ 'Kurabiye kutusu', O ], [ 'Kahvaltılık set', G ], [ 'Yemek dersi', L ], [ 'Tarif kitapçığı', F ] ],
	hizmet: [ [ 'Tanışma görüşmesi', H ], [ 'Yerinde hizmet', H ], [ 'Aylık destek', H ], [ 'Acil randevu', H ], [ 'Ekip eğitimi', L ], [ 'Kontrol listesi', F ] ],
	ders: [ [ 'Birebir ders', L ], [ 'Deneme dersi', L ], [ 'Küçük grup dersi', L ], [ 'Haftalık program', H ], [ 'Çalışma kâğıtları', F ], [ 'Kayıtlı ders', F ] ],
	muhasebe: [ [ 'Gelir gider tablosu', F ], [ 'Bütçe şablonu', F ], [ 'Yeni işe başlayana rehber', F ], [ 'Aylık takip görüşmesi', H ], [ 'Evrak düzenleme', H ], [ 'Tablo kullanma dersi', L ] ],
	ogretmen: [ [ 'Birebir ders', L ], [ 'Küçük grup dersi', L ], [ 'Yaz okulu programı', L ], [ 'Aileye yol haritası', H ], [ 'Çalışma kâğıtları', F ], [ 'Kayıtlı ders', F ] ],
	tasarim: [ [ 'Logo tasarımı', O ], [ 'Davetiye şablonu', F ], [ 'Sosyal medya paketi', H ], [ 'Ürün fotoğrafı çekimi', H ], [ 'Baskılı çanta', G ], [ 'Tasarım dersi', L ] ],
	tamir: [ [ 'Evde tamir', H ], [ 'Mobilya yenileme', H ], [ 'Yıllık bakım', H ], [ 'Lamba onarımı', H ], [ 'Kendin yap dersi', L ], [ 'Usta kontrol listesi', F ] ],
};
const word = { goods: 'Hazır ürün, kargoyla gider' };
const ask = ( [ head, list ] ) => title( head ) + group( list.map( ( [ key, glyph, text ] ) => tap( { to: 'urunler/fikir/' + key, cls: 'row' }, icon( glyph, 21 ) + `<span class="grow">${ esc( text ) }</span>` + icon( 'next', 16 ) ) ) );

export const skills = { tab: 'urunler', back: 'urunler', view: () => ask( asks[ '' ] ) };
export const ideas = { tab: 'urunler', back: 'urunler/fikir',
	view: ( _, { slug } ) => asks[ slug ] ? ask( asks[ slug ] ) : title( 'Bunları satabilirsin', 'Birini seç, adını sonra değiştirirsin.' ) + group( ( lists[ slug ] || lists.dikis ).map( ( [ name, [ kind, sub, glyph ] ], n ) =>
		tap( { act: 'pick:' + n, cls: 'mod on' }, `<i>${ icon( glyph, 22 ) }</i><span class="grow"><b>${ esc( name ) }</b><small>${ esc( sub || word[ kind ] ) }</small></span>` + icon( 'next', 16 ) ) ) ),
	act( _, name, n, screen, { slug } = {} ) {
		if ( name !== 'pick' ) return null;
		const [ said, [ kind ] ] = ( lists[ slug ] || lists.dikis )[ n ];
		plan( said, kind );
		return 'open:urunler/yeni';
	},
};
