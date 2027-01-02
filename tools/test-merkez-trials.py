#!/usr/bin/env python3
"""Deneme mağazası kabulü: örnek kurulur, üye mağaza açar; kim girer, ne yazılır, süre dolunca ve silinince ne olur.

SITE (klasör), SITE_URL ve ADMIN (yönetici adı) ister; WP ile wp-cli komutu verilebilir.
Codela Merkez eklentisi açık olmalı. Yalnız deneme sitesinde çalıştırın: üye ve mağaza açar, sonunda siler.
"""
import hashlib
import http.cookiejar
import json
import os
import re
import secrets
import subprocess
import time
import urllib.error
import urllib.parse
import urllib.request

SITE, URL, ADMIN = os.environ['SITE'], os.environ['SITE_URL'].rstrip('/'), os.environ['ADMIN']
WP = os.environ.get('WP', 'wp').split()
MEMBER = 'deneme-' + secrets.token_hex(4)
checked = 0


def expect(ok, text, seen=''):
    global checked
    checked += 1
    if not ok:
        message = f'Deneme mağazası kabulü: {text}' + (f' — {str(seen)[:400]}' if seen != '' else '')
        if os.environ.get('GITHUB_ACTIONS'):
            print('::error title=Deneme mağazası::' + message.replace('%', '%25').replace('\n', '%0A'))
        raise SystemExit(message)


def wp(code, user=ADMIN):
    done = subprocess.run([*WP, 'eval', "use Codela\\Merkez\\Trials; echo '@@' . wp_json_encode((static function(){ global $wpdb; " + code + ' })());', f'--path={SITE}', f'--user={user}'], capture_output=True, text=True)
    expect('@@' in done.stdout, 'komut çalışmadı', done.stdout[-300:] + done.stderr[-600:])
    return json.loads(done.stdout.split('@@')[-1])


class Browser:
    """Çerez tutan, yönlendirmeyi izlemeyen küçük bir ziyaretçi."""

    def __init__(self):
        self.jar = http.cookiejar.CookieJar(http.cookiejar.DefaultCookiePolicy(rfc2965=False))

        class Stay(urllib.request.HTTPRedirectHandler):
            def redirect_request(self, *_):
                return None
        self.opener = urllib.request.build_opener(Stay, urllib.request.HTTPCookieProcessor(self.jar))

    def go(self, url, data=None, headers=None, method=None):
        body = json.dumps(data).encode() if isinstance(data, dict) else data
        request = urllib.request.Request(url, data=body, method=method, headers=headers or {})
        try:
            answer = self.opener.open(request, timeout=150)
        except urllib.error.HTTPError as error:
            answer = error
        return answer.status, answer.read().decode('utf-8', 'replace'), answer.headers


def rest(shop, browser):
    status, page, _ = browser.go(shop + '/panel/')
    expect(status == 200, 'panel açılmadı', (status, page[-300:]))
    boot = json.loads(re.search(r'id="codela-panel-data"[^>]*>(.*?)</script>', page, re.S).group(1))
    head = {'X-WP-Nonce': boot['nonce'], 'Content-Type': 'application/json'}

    def call(path, data=None, **extra):
        status, text, _ = browser.go(path if path.startswith('http') else boot['root'] + path, data, {**head, **extra.pop('headers', {})}, **extra)
        return status, text
    return boot, call


before = set(wp('return $wpdb->get_col("SHOW TABLES");'))
root_files = {name: open(os.path.join(SITE, name), 'rb').read() for name in ('.htaccess', 'wp-config.php') if os.path.isfile(os.path.join(SITE, name))}

# Barındırmada site klasörü çoğu zaman 0750'dir; mağaza klasörü bu izni miras alırsa web sunucusu içine giremez.
mode = os.stat(SITE).st_mode & 0o777
os.chmod(SITE, 0o750)

# Hazır mağazaların içeriği: her ürünün görseli yerinde, yazılarda adı geçen her ürün ve kategori var.
TRIAL = os.path.join(os.path.dirname(os.path.dirname(os.path.abspath(__file__))), 'codela-commerce-toolkit/data/presets')
SETS = {name[:-5]: json.load(open(os.path.join(TRIAL, 'samples', name))) for name in os.listdir(os.path.join(TRIAL, 'samples'))}
expect(sorted(SETS) == ['genel', 'giyim', 'kozmetik'], 'hazır mağaza dosyaları eksik', sorted(SETS))
for kind, ready in SETS.items():
    images, groups, goods = ({row['key'] for row in ready[part]} for part in ('images', 'categories', 'products'))
    for picture in ready['images']:
        data = open(os.path.join(TRIAL, 'pictures', picture['file']), 'rb').read()
        expect(hashlib.sha256(data).hexdigest() == picture['sha256'] and len(data) == picture['bytes'], f'{kind}: görselin özeti tutmuyor', picture['file'])
    words = ready['words']
    named = {row[0] for row in words['hero']} | {words['promo'][0], words['story'][0]} | {row['image'] for row in ready['categories'] + ready['products']}
    expect(named <= images and goods <= images and {row['category'] for row in ready['products']} | {words['selection'][0]} <= groups, f'{kind}: olmayan bir ürün anılıyor', named - images)


# Örnek, kendi kapısından adım adım kurulur; anahtarsız kimse adım attıramaz.
def prepare(kind):
    start = wp(f'$r = Trials::sample_start("{kind}"); return is_wp_error($r) ? [ "error" => $r->get_error_code(), "why" => Trials::status() ] : $r;')
    os.chmod(SITE, mode)
    expect('door' in start, 'örnek başlamadı', start)
    expect(visitor.go(start['door'] + '?step=install')[0] == 503, 'anahtarsız kurulum adımı çalıştı')
    step, turns = start['step'], 0
    while step:
        turns += 1
        expect(turns < 60, 'örnek bitmiyor')
        status, text, _ = visitor.go(start['door'] + '?step=' + step, headers={'X-Codela-Build': start['key']})
        expect(status == 200, f'{kind}: adım {step} başarısız', text[-500:])
        step = json.loads(text)['next']
    expect(wp(f'$r = Trials::sample_done("{kind}"); return is_wp_error($r) ? "" : $r["samples"]["{kind}"];') == 'ready', 'örnek hazır sayılmadı')
    expect(visitor.go(start['door'], headers={'X-Codela-Build': start['key']})[0] == 404, 'örnek mağaza gezilebiliyor')


visitor = Browser()
expect(wp('$r = Trials::sample_start("yok"); return is_wp_error($r);') is True, 'bilinmeyen tür kurulmaya başladı')
prepare('ev')
expect({n: open(os.path.join(SITE, n), 'rb').read() for n in root_files} == root_files, 'sitenin kendi ayar dosyaları değişti')
expect(wp('update_option("codela_merkez_trials", [ "who" => "team", "limit" => 20, "sample" => "ready", "files" => "" ]); return [ Trials::status()["samples"], Trials::kinds() ];') == [{'ev': 'ready', 'giyim': '', 'kozmetik': '', 'genel': ''}, ['giyim', 'ev', 'kozmetik', 'genel']], 'önceki sürümde hazırlanan örnek unutuldu')

# Önce yalnız ekip açar, sonra her üyenin bir mağazası olur.
wp(f'$id = wp_insert_user(["user_login"=>"{MEMBER}","user_pass"=>wp_generate_password(),"user_email"=>"{MEMBER}@example.test","display_name"=>"Deneme Üye","role"=>"customer"]); return is_int($id);')
choose = '$q = new WP_REST_Request; foreach (%s as $k => $v) { $q->set_param($k, $v); } Trials::choose($q); return true;'
opened = '$r = Trials::open("%s", "ev"); return is_wp_error($r) ? $r->get_error_code() : $r;'
wp(choose % '["who"=>"team"]')
expect(wp(opened % 'Işık Butik', MEMBER) == 'panel_closed', 'kapalıyken üye mağaza açtı')
closed = '$q = new WP_REST_Request; $q->set_param("who", "members"); $r = Trials::choose($q); return is_wp_error($r) ? $r->get_error_code() : $r;'
TEXTS = '$q = new WP_REST_Request; foreach ([ "member" => "Üyelik sözleşmesi", "notice" => "Aydınlatma metni" ] as $k => $n) { $q->set_param($k, wp_insert_post([ "post_type" => "page", "post_status" => "publish", "post_title" => $n, "post_content" => "Deneme metni" ])); } update_option("ci_metinler_eski", get_option("codela_merkez_terms", [])); $r = \\Codela\\Merkez\\Terms::choose($q); return $r["ready"];'
if wp('return \\Codela\\Merkez\\Terms::ready();') is not True:
    expect(wp(closed) == 'panel_texts', 'sözleşme olmadan herkese açıldı')
expect(wp(TEXTS) is True, 'üyelik metinleri seçilemedi')
wp(choose % '["who"=>"members"]')
expect(wp(opened % 'Işık Butik', MEMBER) == 'panel_mail', 'e-postası doğrulanmayan üye mağaza açtı')
wp('return update_user_meta(get_current_user_id(), "_cdl_mail_known", wp_get_current_user()->user_email);', MEMBER)
shop = wp(opened % 'Işık Butik', MEMBER)
expect(isinstance(shop, dict) and '/deneme/isik-butik' in shop['go'], 'üye mağaza açamadı', shop)
expect('metnin tarihi' in wp('return \\Codela\\Merkez\\Terms::accepted(get_current_user_id());', MEMBER), 'sözleşme kabulü saklanmadı')
expect(wp(opened % 'İkinci', MEMBER) == 'panel_closed', 'bir üye iki mağaza açtı')
other = wp(opened % 'Işık Butik')
expect(isinstance(other, dict) and other['go'].split('?')[0] != shop['go'].split('?')[0], 'aynı ad aynı adresi aldı', other)
for folder, _, files in os.walk(os.path.join(SITE, 'deneme')):
    expect(os.stat(folder).st_mode & 0o777 == 0o755, 'klasör web sunucusuna kapalı: ' + folder, oct(os.stat(folder).st_mode))
    for name in files:
        expect(os.stat(os.path.join(folder, name)).st_mode & 0o444 == 0o444, 'dosya web sunucusuna kapalı: ' + name)

# Her türün kendi örneği vardır; biri kurulurken öteki ve açık mağazalar değişmez.
expect(wp('$r = Trials::open("Ada Butik", "giyim"); return is_wp_error($r) ? $r->get_error_code() : $r;') == 'panel_unready', 'hazır olmayan türden mağaza açıldı')
expect(wp('return Trials::kinds();', MEMBER) == ['ev'], 'üyeye hazır olmayan tür gösterildi')
rows = 'return (int) $wpdb->get_var("SELECT COUNT(*) FROM cdt0_posts") + (int) $wpdb->get_var("SELECT COUNT(*) FROM cdt%d_posts");' % other['id']
count = wp(rows)
prepare('giyim')
expect(wp(rows) == count and wp('return Trials::kinds();', MEMBER) == ['giyim', 'ev'], 'ikinci örnek birinciyi değiştirdi')
butik = wp('$r = Trials::open("Örnek Giyim", "giyim"); return is_wp_error($r) ? $r->get_error_code() : $r;')
expect(isinstance(butik, dict) and '/deneme/ornek-giyim-2/' in butik['go'], 'örneğin adresi bir mağazaya verildi', butik)
names = wp(f'return $wpdb->get_col("SELECT post_title FROM cdt{butik["id"]}_posts WHERE post_type=\'product\' AND post_status=\'publish\' ORDER BY post_title");')
expect(sorted(names) == sorted(row['name'] for row in SETS['giyim']['products']), 'mağaza seçilen türün ürünleriyle açılmadı', names)
expect(wp(f'return (int) $wpdb->get_var("SELECT COUNT(*) FROM cdt{butik["id"]}_postmeta WHERE meta_key=\'attribute_beden\'");') == 20, 'bedenler gelmedi')
expect(wp(f'$ok = Trials::remove({butik["id"]}); wp_delete_post({butik["id"]}, true); return $ok;') is True, 'giyim mağazası silinmedi')
expect(wp(rows) == count and wp('return (int) $wpdb->get_var("SELECT COUNT(*) FROM cdt0g_posts");') > 0, 'silme örneğe dokundu')
STORE, OTHER, ID = shop['go'].split('/?')[0], other['go'].split('/?')[0], shop['id']

# Kapı: yalnız sahibi, yalnız kendi geçişiyle.
for path in ('/', '/wp-json/codela/v1/panel/home', '/?rest_route=/wc/store/v1/products', '/?wc-ajax=get_refreshed_fragments', '/feed/'):
    status, text, headers = visitor.go(STORE + path)
    expect(status == 401 and 'Işık' not in text and 'noindex' in headers.get('X-Robots-Tag', ''), 'ziyaretçi girdi: ' + path, (status, text[:200]))
expect(visitor.go(STORE + '/panel/')[2].get('Location') == f'{URL}/nokta/gir/{ID}/', 'panel girişe yollamadı')
until, once, sign = shop['go'].split('?gir=')[1].split('.')
for name, ticket in {'uzatılmış': f'{int(until) + 30}.{once}.{sign}', 'başka mağazanın': other['go'].split('?gir=')[1], 'imzasız': f'{until}.{once}.'}.items():
    visitor.go(f'{STORE}/?gir={ticket}')
    expect(not list(visitor.jar), f'{name} geçiş kabul edildi')
owner = Browser()
expect(owner.go(shop['go'])[2].get('Location') == STORE + '/panel/' and list(owner.jar), 'sahibi giremedi')
expect(all(cookie.path == STORE[len(URL):] + '/' for cookie in owner.jar), 'oturum çerezi başka yere de gidiyor')
visitor.go(shop['go'])
expect(not list(visitor.jar), 'geçiş ikinci kez kullanıldı')
# "Nasıl başlamak istersin?" cevabı yalnız üç sayfayı açar.
for word, page in {'yeni': 'urunler/yeni/', 'getir': 'urunler/getir/', 'fikir': 'urunler/fikir/', 'https://example.com': '', '../../wp-admin/': ''}.items():
    fresh = wp(f'return Trials::pass({ID});', MEMBER)
    expect(owner.go(fresh + '&ac=' + urllib.parse.quote(word))[2].get('Location') == STORE + '/panel/' + page, 'mağaza istenen sayfada açılmadı: ' + word)
expect(owner.go(OTHER + '/panel/')[0] == 302, 'sahibi başka mağazaya girdi')

# İçerisi: kendi ürünü, kendi modülleri; WordPress yönetimi ve sitenin kendisi yok.
boot, call = rest(STORE, owner)
expect(boot['store'] == 'Işık Butik' and boot['note']['text'] == 'Deneme · 14 gün kaldı', 'panel mağazayı tanımıyor', boot)
expect(boot['stage'] == 1 and re.findall(r'data-dock-view="([^"]*)"', owner.go(STORE + '/panel/')[1]) == ['', 'vitrin', 'urunler'], 'deneme mağazasının alt menüsünde Vitrin yok', boot['stage'])
status, text = call('modules')
expect(status == 200, 'özellikler açılmadı', status)
# "Bildirim Merkezi" gibi çevrilen adlar bir yetki göstergesi değildir.
# Kimlikleri, alt satırları, bağlantıları ve doğrudan okuma/yazma yetkisini ayrı dene.
features = json.loads(text)
rows_in_panel = features['rows'] + [kid for row in features['rows'] for kid in row['kids']]
expect(any(row['slug'] == 'helpdesk' for row in rows_in_panel), 'özellik listesi boş')
for row in rows_in_panel:
    row.pop('name', None)
    row.pop('about', None)
for slug in ('merkez', 'customer-acquisition'):
    expect(slug not in json.dumps(features).lower(), 'özel özellik veya bağlantısı göründü', slug)
    for body in (None, {'on': True}):
        expect(call('modules/' + slug, body)[0] in (403, 404), 'özel özellik açıldı', slug)
for path in ('wp/v2/users', 'wp/v2/settings', 'wc/v3/settings', 'codela/v1/merkez/home'):
    expect(call(f'{STORE}/wp-json/{path}')[0] in (403, 404), 'kapalı adres açıldı: ' + path)
expect((owner.go(STORE + '/wp-admin/')[2].get('Location') or '').startswith(STORE + '/panel/'), 'WordPress yönetimi göründü')
for action in ('codela_toggle_module', 'codela_theme_manage', 'heartbeat'):
    expect(call(f'{STORE}/wp-admin/admin-ajax.php?action={action}')[0] == 400, 'yönetim işi çalıştı: ' + action)
expect(call(f'{STORE}/wp-admin/admin-ajax.php?action=codela_address_get_districts')[1] != '0', 'mağazanın kendi isteği çalışmadı')
expect('image' in json.loads(call('home')[1]).get('cover', {}), 'yeni mağazanın görüntüsü panelde yok')
status, text = call('products', {'name': 'Kendi ürünüm', 'price': '100', 'visible': True, 'description': '<img src=x onerror=alert(1)>iyi'})
product = json.loads(text).get('id')
expect(status in (200, 201) and product, 'ürün eklenmedi', text)
expect('cover' not in json.loads(call('home')[1]), 'kendi ürünü olan mağaza hâlâ yeni sayılıyor')
table = f'cdt{ID}_'
expect(wp(f'return (int) $wpdb->get_var("SELECT COUNT(*) FROM {table}posts WHERE post_excerpt LIKE \'%onerror%\'");') == 0, 'ürün yazısına kod girdi')
expect(wp('return count(get_posts(["post_type"=>"product","title"=>"Kendi ürünüm","post_status"=>"any"]));') == 0, 'ürün ana siteye yazıldı')
expect(wp(f'return [$wpdb->get_var("SELECT COUNT(*) FROM {table}users"), $wpdb->get_var("SELECT COUNT(*) FROM {table}usermeta WHERE meta_value LIKE \'%administrator%\'")];') == ['1', '0'], 'mağazada yönetici hesabı var')
expect(wp(f'$n = 0; foreach ($wpdb->get_col("SHOW TABLES LIKE \'{table}%\'") as $t) {{ foreach ($wpdb->get_results("SELECT * FROM `$t`", ARRAY_A) as $row) {{ $n += (int) (false !== strpos(implode(" ", $row), "deneme/ornek/")); }} }} return $n;') == 0, 'örneğin adresi kopyada kaldı')

# “Mağazamı aç”: şimdilik yalnız Codela ekibinin mağazasında. Seçimler ve dört hazırlık adımı gerçektir, ödeme ve taşıma örnektir.
status, page, _ = owner.go(STORE + '/panel/')
own = re.search(r'"codela-panel.{0,2}own":"([^"]+)"', page)
expect(own and '/deneme/rules/panel.js?v=' in own[1].replace('\\/', '/') and '/deneme/rules/panel.css?v=' in page, 'panel kendi sayfalarını almadı', own and own[1])
for name, words in {'panel.js': 'export const routes', 'panel.css': '.go-view'}.items():
    status, text, _ = visitor.go(f'{URL}/deneme/rules/{name}')
    expect(status == 200 and words in text, 'panel dosyası açılmadı: ' + name, status)
for name in ('trial.php', 'plan.php', 'visitor.php'):
    expect(visitor.go(f'{URL}/deneme/rules/{name}')[0] == 404, 'kural dosyası dışarıdan açıldı: ' + name)
expect('plan' not in json.loads(call('home')[1]) and call('plan')[0] == 403 and call('plan', {'host': 'pro'})[0] == 403, '“Mağazamı aç” üyeye göründü')
chief = Browser()
chief.go(wp(f'return Trials::pass({other["id"]});'))
_, plan = rest(OTHER, chief)
first = json.loads(plan('plan')[1])
expect([first[k] for k in ('link', 'domain', 'host', 'since')] == ['new', 'isikbutik.com', 'start', 0] and first['packs']['start']['first'] < first['packs']['start']['next'], 'ilk seçim yanlış', first)
expect(json.loads(plan('home')[1])['plan'] == {'since': 0}, 'panelde “Mağazamı aç” yok')
for link, written, kept in (('own', 'https://www.Isik.com.tr/urunler?a=1', 'isik.com.tr'), ('new', ' isikshop ', 'isikshop.com')):
    expect(json.loads(plan('plan', {'link': link, 'domain': written})[1])['domain'] == kept, 'alan adı yanlış okundu: ' + written)
for link, written in (('new', 'ışık butik'), ('own', 'isikshop'), ('new', 'isik..com'), ('own', '"><b>.com'), ('own', '')):
    expect(plan('plan', {'link': link, 'domain': written})[0] == 400, 'bozuk alan adı kaydedildi: ' + written)
expect(plan('plan', {'host': 'bedava'})[0] == 400 and plan('plan', {'stage': 'bitti'})[0] == 400, 'olmayan seçim kaydedildi')
expect(json.loads(plan('plan', {'host': 'own'})[1])['domain'] == 'isikshop.com', 'hosting seçimi alan adını değiştirdi')
expect(json.loads(plan('plan', {'stage': 'go'})[1])['since'] > time.time() - 60 and plan('plan', {'host': 'pro'})[0] == 409, 'yoldaki mağazanın seçimi değişti')
needs = lambda: json.loads(plan('home')[1])['plan']['needs']
expect(needs() == {'product': False, 'draft': 0, 'seller': False, 'shipping': False, 'payment': False}, 'örnekler hazırlık sayıldı', needs())
draft = json.loads(plan('products', {'name': 'İlk ürünüm', 'price': '50', 'visible': False})[1])['id']
expect(needs()['draft'] == draft and not needs()['product'], 'yarım kalan ürün tamamlanmaya çağrılmadı')
wp(f'$wpdb->update("cdt{other["id"]}_posts", ["post_status" => "publish"], ["ID" => {draft}]); return true;')
plan('settings/seller', {'legal_name': 'Işık Yılmaz', 'address': 'Örnek Sokak 1'})
plan('shipping', {'mode': 'fixed', 'fee': '79,90', 'limit': ''})
plan('payment/turn', {'method': 'door', 'on': True})
expect(needs() == {'product': True, 'draft': 0, 'seller': True, 'shipping': True, 'payment': True}, 'tamamlanan adımlar görülmedi', needs())
door = os.path.join(SITE, 'deneme', OTHER.rsplit('/', 1)[1], 'store.php')
kept = open(door).read()
open(door, 'w').write(re.sub(r'"ends":\d+', f'"ends":{int(time.time()) - 60}', kept))
expect(json.loads(plan('plan', {'stage': 'choose'})[1]).get('since') == 0 and plan(f'products/{draft}', {'price': '1'})[0] == 403, 'süresi dolan mağaza açılış seçimini yapamadı')
expect(rest(OTHER, chief)[0]['note'].get('to') == 'magaza-ac', 'süresi dolan mağaza açmaya yollanmadı')
open(door, 'w').write(kept)

# Görme linki: sahibi açar ve kapatır; açan gezer, “Ben alırım” der, başka bir şey yapamaz.
def ask(who, item, shop=STORE):
    return who.go(shop + '/wp-json/codela/v1/trial/want', {'product': item}, {'Content-Type': 'application/json'})[0]


state = json.loads(call('link')[1])
expect(state['url'] == '' and state['left'] == 14, 'link kendiliğinden açık', state)
expect(visitor.go(STORE + '/wp-json/codela/v1/panel/link', {'open': True}, {'Content-Type': 'application/json'})[0] == 401, 'ziyaretçi link açtı')
link = json.loads(call('link', {'open': True})[1])['url']
expect(re.fullmatch(re.escape(STORE) + r'/\?gor=[a-f0-9]{24}', link) and json.loads(call('link', {'open': True})[1])['url'] == link, 'link açılmadı', link)
expect(visitor.go(STORE + '/')[0] == 401 and visitor.go(link[:-1] + ('0' if link[-1] != '0' else '1'))[0] == 401 and not list(visitor.jar), 'yanlış link açtı')
expect(visitor.go(OTHER + '/?gor=' + link.split('gor=')[1])[0] == 401, 'link başka mağazayı da açtı')
guest, friend = Browser(), Browser()
status, page, headers = guest.go(link)
expect(status == 200 and 'og:title' in page and 'Henüz sipariş alınmıyor' in page and 'noindex' in headers.get('X-Robots-Tag', '') and 'no-store' in headers.get('Cache-Control', ''), 'link mağazayı göstermedi', (status, page[:200]))
expect([(c.path, c.has_nonstandard_attr('HttpOnly')) for c in guest.jar] == [(STORE[len(URL):] + '/', True)], 'link çerezi başka yere de gidiyor', list(guest.jar))
expect(guest.go(STORE + '/')[0] == 200, 'linki açan ikinci sayfayı göremedi')
status, page, _ = guest.go(f'{STORE}/?p={product}')
if status == 301:
    status, page, _ = guest.go(_['Location'])
expect(status == 200 and 'Ben alırım' in page and 'name="add-to-cart"' not in page, 'ürün sayfasında “Ben alırım” yok', (status, page[:200]))
expect(MEMBER not in page and 'Deneme Üye' not in page, 'sahibinin bilgisi ziyaretçiye göründü')
expect(guest.go(STORE + '/panel/')[2].get('Location') == f'{URL}/nokta/gir/{ID}/', 'linki açan panele girdi')
form = {'Content-Type': 'application/x-www-form-urlencoded'}
for name, answer in {
    'sepete ekleme': guest.go(f'{STORE}/?add-to-cart={product}'),
    'sepet isteği': guest.go(f'{STORE}/?wc-ajax=add_to_cart&product_id={product}'),
    'ödeme isteği': guest.go(STORE + '/?wc-ajax=checkout', b'a=1', form),
    'form': guest.go(STORE + '/', b'a=1', form),
    '“Ben alırım” adresinden form': guest.go(STORE + '/wp-json/codela/v1/trial/want', b'product=1&register=1', form),
    '“Ben alırım” adresinden ödeme': guest.go(STORE + '/wp-json/codela/v1/trial/want?wc-api=bacs', {'product': product}, {'Content-Type': 'application/json'}),
    'yönetim isteği': guest.go(STORE + '/wp-admin/admin-ajax.php?action=codela_address_get_districts'),
    'mağaza sepeti': guest.go(STORE + '/wp-json/wc/store/v1/cart/add-item', {'id': product, 'quantity': 1}, {'Content-Type': 'application/json'}),
    'gizli yazma': guest.go(STORE + '/wp-json/wc/store/v1/cart?_method=POST'),
    'panel verisi': guest.go(STORE + '/wp-json/codela/v1/panel/home'),
    'panel linki': guest.go(STORE + '/wp-json/codela/v1/panel/link'),
    'üyeler': guest.go(STORE + '/wp-json/wp/v2/users'),
}.items():
    expect(answer[0] == 403, 'linki açan yaptı: ' + name, answer[:2])
for name in ('cart', 'checkout', 'myaccount'):
    slug = wp(f'return $wpdb->get_var("SELECT p.post_name FROM {table}posts p JOIN {table}options o ON o.option_value=p.ID WHERE o.option_name=\'woocommerce_{name}_page_id\'");')
    expect(guest.go(f'{STORE}/{slug}/')[2].get('Location') == STORE + '/', 'linki açan sayfayı gördü: ' + name)
expect(ask(visitor, product) == 401 and ask(owner, product) in (401, 403), 'linksiz kişi “Ben alırım” dedi')
friend.go(link)
expect([ask(guest, product), ask(guest, product), ask(friend, product), ask(guest, 999999)] == [200, 200, 200, 404], '“Ben alırım” yazılmadı')
state = json.loads(call('link')[1])
expect([(w['id'], w['many']) for w in state['wants']] == [(product, 2)] and '2 kişi' in state['note']['sub'], 'aynı kişi iki kez sayıldı', state)
expect(wp(f'return Trials::row({ID})["shown"];') is True, 'Merkez linkin açık olduğunu görmüyor')
expect(json.loads(call('link', {'open': False})[1])['url'] == '', 'link kapanmadı')
expect(guest.go(STORE + '/')[0] == 401 and Browser().go(link)[0] == 401 and ask(guest, product) == 401, 'kapanan link hâlâ çalışıyor')
again = json.loads(call('link', {'open': True})[1])['url']
expect(again != link and guest.go(STORE + '/')[0] == 401 and guest.go(link)[0] == 401 and Browser().go(again)[0] == 200, 'eski link yeniden açıldı')

# Codela mağazaya ancak sahibi izin verirse girer; izin bitince içerideki oturum da biter.
care = '$q = new WP_REST_Request("POST", "/codela/v1/merkez/shops/%d/%%s"); $q->set_param("on", %%s); $r = rest_do_request($q); return [$r->get_status(), $r->get_data()];' % ID
come = f'return Trials::pass({ID});'
expect(wp(come) == '' and wp(care % ('access', 'true'))[0] == 404 and wp(come) == '', 'ekip izinsiz girdi ya da izni kendi verdi')
expect(wp(care % ('access', 'true'), MEMBER)[1]['access'] > time.time() + 6 * 86400, 'izin verilemedi')
helper = Browser()
expect(helper.go(wp(come))[2].get('Location') == STORE + '/panel/' and helper.go(STORE + '/panel/')[0] == 200, 'izinle girilemedi')
expect(wp(f'return Trials::row({ID});')['mine'] is False and wp(f'return \\Codela\\Merkez\\Care::row({ID});')['came'] > time.time() - 120, 'giriş sahibine yazılmadı')
late = wp(come)
expect(wp(care % ('access', 'false'), MEMBER)[1]['access'] == 0, 'izin kapanmadı')
expect(helper.go(STORE + '/panel/')[0] == 401 and helper.go(STORE + '/panel/')[0] == 302, 'izin kapanınca ekip içeride kaldı')
late_one = Browser()
late_one.go(late)
expect(not list(late_one.jar) and wp(come) == '', 'eski geçiş izinsiz çalıştı')
expect(call('home')[0] == 200 and call('plan')[0] == 403, 'ekibin girişi sahibinin oturumunu ya da sayfalarını değiştirdi')

# Sahibi kapatır, günleri bitmediyse yeniden açar.
expect(wp(care % ('rest', 'true'))[0] == 404 and wp(care % ('rest', 'false'), MEMBER)[0] == 409, 'mağazayı sahibi olmayan kapattı ya da açık mağaza yeniden açıldı')
ends = wp(f'return Trials::of({ID})["ends"];')
closed = wp(care % ('rest', 'true'), MEMBER)[1]['trial']
expect(closed['closed'] and closed['again'] and closed['left'] == 0 and closed['kept'] == 30, 'mağaza kapanmadı', closed)
expect(call(f'products/{product}', {'price': '1'})[0] == 403 and call('home')[0] == 200, 'kapalı mağaza değişti ya da görünmez oldu')
expect(wp(care % ('rest', 'false'), MEMBER)[1]['trial']['left'] == 14 and wp(f'return Trials::of({ID})["ends"];') == ends and call(f'products/{product}', {'price': '100'})[0] == 200, 'mağaza yeniden açılmadı')

# Süre dolunca bakılır, değiştirilmez.
record = os.path.join(SITE, 'deneme', STORE.rsplit('/', 1)[1], 'store.php')
text = open(record).read()
open(record, 'w').write(re.sub(r'"ends":\d+', f'"ends":{int(time.time()) - 60}', text))
expect(call('home')[0] == 200, 'dolunca panele bakılamıyor')
expect(Browser().go(again)[0] == 401 and call('link', {'open': True})[0] == 403, 'dolunca link çalışıyor')
change = {'price': '1'}
for name, answer in {
    'kayıt': call(f'products/{product}', change),
    '_method': call(f'products/{product}?_method=POST&price=1'),
    'başlık': call(f'products/{product}', change, method='GET', headers={'X-HTTP-Method-Override': 'POST'}),
    'Brain yaptı': call('brain/do', {'do': 'price', 'id': product, 'set': {'price': '1', 'sale': ''}, 'seen': {'price': '100', 'sale': ''}}),
    'sepet': call(f'{STORE}/?wc-ajax=add_to_cart&product_id={product}'),
}.items():
    expect(answer[0] == 403 and 'trial_over' in answer[1], 'dolunca yazıldı: ' + name, answer)
expect(json.loads(call('brain', {'q': 'bugün ne kadar sattım'})[1])['kind'] == 'sales' and json.loads(call('brain', {'q': 'mağazayı aç'})[1])['kind'] == 'closed', 'dolunca Brain cevap vermiyor ya da mağazayı açıyor')
expect(wp(f'return (float) $wpdb->get_var("SELECT meta_value FROM {table}postmeta WHERE post_id={product} AND meta_key=\'_regular_price\'");') == 100, 'dolunca fiyat değişti')
open(record, 'w').write(text)

# Gün sonu: haber verilmeden hiçbir mağaza silinmez.
days = '$mails = []; add_filter("pre_wp_mail", static function ($d, $m) use (&$mails) { $mails[] = $m["subject"]; return true; }, 10, 2); $t = get_post_meta(%d, "_cdl_shop_trial", true); $t["ends"] = time() - 200 * DAY_IN_SECONDS; %s update_post_meta(%d, "_cdl_shop_trial", $t); Trials::daily(); return [count($mails), (bool) Trials::of(%d)];'
expect(wp(days % (ID, '', ID, ID)) == [1, True], 'haber verilmeden silindi')
expect(wp(days % (ID, '$t["told"]["gone1"] -= DAY_IN_SECONDS;', ID, ID)) == [0, False], 'haber verilen mağaza silinmedi')
left = set(wp('return $wpdb->get_col("SHOW TABLES");'))
expect(not [t for t in left if t.startswith(table)] and [t for t in left if t.startswith(f"cdt{other['id']}_")], 'silme yalnız o mağazayı silmedi')
expect(before - {t for t in before if t.startswith('cdt')} == left - {t for t in left if t.startswith('cdt')}, 'sitenin tabloları değişti')
expect(not os.path.exists(os.path.dirname(record)) and visitor.go(STORE + '/')[0] == 404, 'silinen mağaza açılıyor')

wp('foreach (get_option("codela_merkez_terms", []) as $id) { wp_delete_post($id, true); } update_option("codela_merkez_terms", get_option("ci_metinler_eski", [])); delete_option("ci_metinler_eski"); return true;')
removed = wp(f'$ok = Trials::remove({other["id"]}); wp_delete_post({other["id"]}, true); wp_delete_post({ID}, true); require_once ABSPATH . "wp-admin/includes/user.php"; wp_delete_user(get_user_by("login", "{MEMBER}")->ID); ' + (choose % '["who"=>"team"]').replace('return true;', 'return $ok;'))
expect(removed is True, 'temizlenemedi')
print(f'Deneme mağazası kabulü tamam: {checked} kontrol.')
