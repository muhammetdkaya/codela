#!/usr/bin/env python3
"""codela.dev'in açılışı: şablon olarak seçilince kim görür, temanın sayfası içinde mi durur, “Ön izle” gerçek mağazayı gösterir ve hiçbir şey yazmaz mı,
seçilen tasarım açılan mağazaya ya da isteğe geçer mi, eski adres nereye gider.

SITE (klasör), SITE_URL ve ADMIN (yönetici adı) ister; WP ile wp-cli komutu verilebilir. tools/test-merkez-trials.py'den
sonra çalışır: onun hazırladığı “ev” örneğini kullanır. Yalnız deneme sitesinde çalıştırın: üye ve mağaza açar, sonunda siler.
"""
import html
import json
import os
import re
import secrets
import subprocess
import urllib.error
import urllib.request

SITE, URL, ADMIN = os.environ['SITE'], os.environ['SITE_URL'].rstrip('/'), os.environ['ADMIN']
WP = os.environ.get('WP', 'wp').split()
MEMBER = 'acilis-' + secrets.token_hex(4)
checked = 0


def expect(ok, text, seen=''):
    global checked
    checked += 1
    if not ok:
        message = f'Açılış kabulü: {text}' + (f' — {str(seen)[:400]}' if seen != '' else '')
        if os.environ.get('GITHUB_ACTIONS'):
            print('::error title=Açılış::' + message.replace('%', '%25').replace('\n', '%0A'))
        raise SystemExit(message)


def wp(code, user=ADMIN):
    done = subprocess.run([*WP, 'eval', "use Codela\\Merkez\\{Trials,Terms,Front,Plugin,Designs}; echo '@@' . wp_json_encode((static function(){ global $wpdb; " + code + ' })());', f'--path={SITE}', f'--user={user}'], capture_output=True, text=True)
    expect('@@' in done.stdout, 'komut çalışmadı', done.stdout[-300:] + done.stderr[-600:])
    return json.loads(done.stdout.split('@@')[-1])


class Stay(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, *_):
        return None


def go(path, cookie=''):
    request = urllib.request.Request(path if path.startswith('http') else URL + path, headers={'Cookie': cookie} if cookie else {})
    try:
        answer = urllib.request.build_opener(Stay).open(request, timeout=60)
    except urllib.error.HTTPError as error:
        answer = error
    return answer.status, answer.read().decode('utf-8', 'replace'), answer.headers


def front(page):
    """Açılışın verisi; sayfa açılış değilse None."""
    found = re.search(r'id="codela-front-data"[^>]*>(.*?)</script>', page, re.S)
    return json.loads(found.group(1)) if found else None


def stage(page):
    """Başlıkla sayfa sonu arasında açılışın kendi parçası."""
    found = re.search(r'<main id="sf-content" class="cf-stage".*?</main>', page, re.S)
    return found.group(0) if found else ''


def session(user):
    return wp('$id = get_current_user_id(); $end = time() + 3600; $t = WP_Session_Tokens::get_instance($id)->create($end); return LOGGED_IN_COOKIE . "=" . wp_generate_auth_cookie($id, $end, "logged_in", $t);', user)


esc = html.escape
CHOOSE = '$q = new WP_REST_Request; $q->set_param("who", "%s"); $r = %s::choose($q); return is_wp_error($r) ? $r->get_error_code() : true;'
before = wp('return [ get_option("codela_merkez_front"), get_option("codela_merkez_terms"), get_option("codela_merkez_trials") ];')
expect(wp('return Trials::settings()["samples"]["ev"];') == 'ready', 'önce tools/test-merkez-trials.py çalışmalı: “ev” örneği hazır değil')
wp(f'wp_insert_user(["user_login"=>"{MEMBER}","user_pass"=>wp_generate_password(),"user_email"=>"{MEMBER}@example.test","display_name"=>"Açılış Üye","role"=>"customer"]); delete_option("codela_merkez_front"); delete_option("codela_merkez_terms"); return true;')
wp(CHOOSE % ('team', 'Trials'))
team, member = session(ADMIN), session(MEMBER)

# Seçilmemiş şablonu kimse görmez, ekip de; önizleme linki olan bakabilir.
template = lambda: wp('$t = Front::template([])["nokta"]; unset($t["set"]); return $t;')
link = template()['preview'].replace(wp('return home_url("/");'), URL + '/')
expect(template()['on'] is False, 'ilk durumda seçili')
expect(front(go('/')[1]) is None and front(go('/', member)[1]) is None and front(go('/', team)[1]) is None, 'seçilmemişken görüldü')
tried = go(link)
expect(front(tried[1]) is not None and 'noindex' in tried[1] and 'no-store' in (tried[2].get('Cache-Control') or ''), 'önizleme linki çalışmıyor')
expect(front(go('/?acilis=yanlis')[1]) is None and front(go('/?acilis=')[1]) is None, 'yanlış anahtar açtı')

# Seçilince herkes görür. Üye henüz mağaza açamıyorsa düğme iletişime götürür, deneme sözü verilmez; ekip yine açabilir.
wp('Front::use(true); return true;')
status, page, head = go('/')
data = front(page)
expect(status == 200 and data and data['signed'] is False and 'rel="canonical"' in page, 'ziyaretçi açılışı görmüyor')
expect(('noindex' in re.findall(r"<meta name='robots'[^>]*>", page)[0]) != bool(int(wp('return get_option("blog_public");'))), 'sayfanın aranabilirliği sitenin ayarından ayrıldı')
expect(stage(page) and 'ücretsiz' not in stage(page) and template()['note'], 'açılamayan deneme söz veriliyor')
expect(not re.search(r'nonce', json.dumps(data)), 'saklanabilen sayfada form anahtarı var')
# Başlık, menü ve giriş temanındır; altındaki sayfadan ve onun tanıtım yazısından bir şey kalmaz.
expect(all(part in page for part in ('class="sf-header', 'id="sf-panel"', 'data-panel="menu"', 'id="sf-account"', 'codela-opening')) and page.count('<main') == 1 and 'class="sf-footer' not in page, 'açılış temanın sayfası içinde değil')
expect(page.count('property="og:title"') == 1 and page.count('name="description"') == 1, 'sayfa kendini iki kez tanıtıyor')
page = go(link, team)[1]
expect(front(page)['signed'] is True and 'ücretsiz' in stage(page), 'ekip önizlemeden açamıyor')
# Çıkan, giriş ekranına düşer; girişten sonra herkes doğru yerde başlar.
told = wp('return [ 0, 0, apply_filters("logout_redirect", home_url("/"), "", null), apply_filters("logout_redirect", "https://baska.example/", "", null), codela_account_url() ];')
expect(told[2].endswith('/?giris=1') and told[3] == 'https://baska.example/' and 'cf-hello is-on' not in stage(go('/?giris=1')[1]) and 'cf-hello is-on' in stage(go('/')[1]), 'çıkıştan sonra giriş ekranı yok', told)
start = lambda user: wp('return apply_filters("woocommerce_login_redirect", codela_account_url(), wp_get_current_user());', user)
expect(start(ADMIN) == wp('return Plugin::url();') and start(MEMBER).startswith(told[4]), 'girişten sonra yanlış sayfa', [start(ADMIN), start(MEMBER)])
# Seçim sunucuda kalır: girişe giderken bırakılan iz, girişten sonra aynı tasarıma götürür.
status, _, head = go('/nokta/ac/luna/')
mark = next((c.split(';')[0] for c in head.get_all('Set-Cookie') or [] if c.startswith('codela_merkez_next=')), '')
expect(status == 302 and mark, 'giderken nereye gidildiği unutuldu', head)
for address in ('/', wp('return codela_account_url();').replace(wp('return home_url();'), '')):
    expect(go(address, member + '; ' + mark)[2].get('Location') == wp('return Plugin::url("ac/luna");'), 'girişten sonra seçilen tasarıma dönülmedi', address)
expect(go('/?tasarim=luna', team)[2].get('Location') == wp('return Plugin::url("ac/luna");') and go('/?tasarim=baska', team)[2].get('Location') == wp('return Plugin::url();'), 'ön izlemede seçilen tasarım ekipte kayboldu')
# Ekip ana sayfadan kendi sayfasına geçer; sitesi olmayan üye tasarım seçer, sitesi olunca o da geçer.
moved = lambda cookie: (lambda a: a[0] == 302 and a[2].get('Location') == wp('return Plugin::url();') and 'no-store' in (a[2].get('Cache-Control') or ''))(go('/', cookie))
expect(moved(team) and front(go('/', member)[1])['signed'] is True, 'giriş yapan yanlış sayfada')
expect(front(go('/?onizleme=1')[1]) is None and front(go('/?utm_source=bulten')[1]) is not None, 'adrese eklenen şey yanlış okunuyor')
expect(front(go('/hesabim-yok/')[1]) is None and front(go('/?acilis=kapali')[1]) is None, 'başka bir adreste açıldı')

# Metinler ve üyelik hazır olunca aynı düğme mağaza açar.
wp('foreach ([ "member", "notice" ] as $k) { $ids[$k] = wp_insert_post([ "post_type" => "page", "post_status" => "publish", "post_title" => "Açılış " . $k, "post_content" => "Deneme metni" ]); } update_option("codela_merkez_terms", $ids); return true;')
wp(CHOOSE % ('members', 'Trials'))
page = go('/')[1]
data = front(page)
expect('ücretsiz' in stage(page) and template()['note'] == '', 'üyelere açılınca söz değişmedi')
ready = wp('return array_keys(array_filter(Trials::settings()["samples"], static fn($s) => $s === "ready"));')
kinds = wp('return array_map(static fn($d) => $d["kind"] ?? "", Designs::index());')
expect({kinds[d['id']] for d in data['shops']} == set(ready) and {d['id'] for d in data['firms']} >= {'kemer', 'koru', 'denge', 'nabiz'}, 'açılamayan bir tür gösteriliyor', data['shops'])
for design in data['shops'] + data['firms']:
    expect(go(f"{data['pictures']}{design['picture']}.webp".replace(wp('return home_url();'), URL))[0] == 200, 'tasarımın görseli yok', design['picture'])

# “Ön izle”: her tasarım gerçek mağazadır, tasarımıyla açılır, herkes gezer, hiçbir şey yazılmaz.
total = 'foreach ($wpdb->get_col("SHOW TABLES LIKE \'cdt0\\_%\'") as $t) { $sum[$t] = $wpdb->get_row("CHECKSUM TABLE `$t`")->Checksum; } return $sum;'
sums = wp(total)
expect(len(sums) > 20 and all(d['look'] for d in data['shops']), 'ön izleme adresi yok', data['shops'])
for design in data['shops']:
    look_at = design['look'].replace(wp('return home_url();'), URL)
    status, page, head = go(look_at)
    expect(status == 200 and f"<title>{design['name']}" in page and f"sf-style-{design['style']}" in page and 'noindex' in (head.get('X-Robots-Tag') or ''), 'tasarım gerçek mağazada görünmüyor', [design['id'], look_at, status, re.findall(r'<title>.*?</title>', page), re.findall(r'sf-style-\w+', page)[:1], head.get('X-Robots-Tag'), head.get('Location'), page[:120] if status != 200 else ''])
    hero = re.search(r'<main.*?</h[12]>', page, re.S).group(0)
    expect(esc(design['words']) in hero and f"/?tasarim={design['id']}" in page, 'ön izleme kapaktaki sözle açılmıyor ya da seçilemiyor', design['id'])
    links = set(re.findall(r'href="([^"]*/deneme/[^"]*)"', page))
    expect(len(links) > 4 and all(look_at.split('/deneme/')[1] in one or '/files/' in one for one in links), 'ön izlemede başka mağazaya giden bağ var', [one for one in links if look_at.split('/deneme/')[1] not in one][:5])
product = next(one for one in links if re.search(r'/(product|urun)/', one)).replace(wp('return home_url();'), URL)
expect(go(product)[0] == 200 and 'single_add_to_cart_button' in go(product)[1], 'ön izlemede ürün açılmıyor')
post = lambda address, body=b'a=1': urllib.request.build_opener(Stay).open(urllib.request.Request(address, data=body), timeout=60).status


def refused(ask):
    try:
        return ask()
    except urllib.error.HTTPError as error:
        return error.code


expect([refused(lambda: post(product)), refused(lambda: post(look_at + 'wp-json/wc/store/v1/cart/add-item')), go(look_at + 'wp-admin/admin-ajax.php?action=x')[0], go(look_at + '?wc-ajax=get_refreshed_fragments')[0], go(look_at + 'wp-json/wp/v2/users')[0], go(look_at + 'wp-json/codela/v1/panel/home')[0]] == [403] * 6, 'ön izlemede bir kapı açık')
expect(go(look_at + 'wp-json/wc/store/v1/cart')[0] == 200 and go(look_at + 'panel/')[0] == 302 and go(product + '?add-to-cart=1')[0] == 302 and go('/deneme/ornek/')[0] == 404, 'ön izlemenin sayfaları yanlış')
expect(wp(total) == sums, 'bakan biri hazır mağazaya yazdı', [t for t, n in wp(total).items() if sums.get(t) != n])
again = '(new ReflectionMethod(Trials::class, "shows"))->invoke(null);'
gone = wp('$o = get_option("codela_merkez_trials"); $samples = $o["samples"]; $o["samples"]["ev"] = ""; update_option("codela_merkez_trials", $o); ' + again + ' $gone = Trials::look("luna"); $o["samples"] = $samples; update_option("codela_merkez_trials", $o); ' + again + ' return [ $gone, Trials::look("luna") !== "" ];')
expect(gone == ['', True], 'hazır olmayan mağazanın ön izlemesi duruyor', gone)

# Temanın bir şablonu seçilince açılış kalkar; panelde ikisi aynı listededir.
wp('codela_site_template_use(""); return true;')
expect(front(go('/')[1]) is None and template()['on'] is False, 'başka şablon seçilince açılış kaldı')
pick = '$q = new WP_REST_Request("%s", "/codela/v1/panel/settings/presets"); $q->set_param("slug", "nokta"); $r = rest_do_request($q); return [ $r->get_status(), json_decode(wp_json_encode($r->get_data()), true) ];'
# Panel bu sırada açık olmalı; ayar sonunda bulunduğu hâle döner, sonraki testler onu kapalı bekler.
panel = lambda on: wp('$s = (array) get_option("codela_settings"); $k = Codela\\Includes\\StoreApp::SETTING; $old = $s[$k] ?? null; if (%s === null) { unset($s[$k]); } else { $s[$k] = %s; } update_option("codela_settings", $s); return $old;' % ((json.dumps(on),) * 2))
shut = panel(1)
listed = wp(pick % 'GET')
expect(listed[0] == 200 and 'nokta' in listed[1]['choices'] and listed[1]['current'] != 'nokta' and listed[1]['more']['nokta']['name'] == 'Codela açılışı' and 'set' not in listed[1]['more']['nokta'], 'panelin şablonlarında yok', listed)
expect(wp(pick % 'POST', MEMBER)[0] == 403 and front(go('/')[1]) is None, 'üye şablon seçti')
# İki paneli olan ekip, ikisinin menüsünde de aynı geçişi görür; üye görmez.
both = 'return array_map(static fn($p) => [ $p[0], $p[4] ], apply_filters("codela_store_app_page", [])["places"] ?? []);'
expect(wp(both) == [['Codela Nokta', False], [wp('return wp_parse_url(home_url(), PHP_URL_HOST);'), True]] and wp(both, MEMBER) == [], 'paneller arası geçiş yanlış')
inside = go('/nokta/', team)[1]
expect(('class="places"' in inside) and 'class="places"' not in go('/nokta/', member)[1], 'Nokta menüsünde geçiş yanlış')
chosen = wp(pick % 'POST')
panel(shut)
expect(chosen[0] == 200 and chosen[1]['current'] == 'nokta' and front(go('/')[1]) is not None, 'panelden seçilemedi', chosen)

# Üyenin e-postası doğrulanmış sayılır; kodun kendisi tools/test-merkez-wordpress.php'dedir.
wp('return update_user_meta(get_current_user_id(), "_cdl_mail_known", wp_get_current_user()->user_email);', MEMBER)
ask = '$q = new WP_REST_Request("%s", "/codela/v1/merkez/%s"); foreach (%s as $k => $v) { $q->set_param($k, $v); } $r = rest_do_request($q); return [ $r->get_status(), $r->get_data() ];'

# Üye kendisi açamazken seçtiği tasarım ekibe istek olarak gelir; açabilirken de sitesi olan yeniden isteyemez.
wp(CHOOSE % ('team', 'Trials'))
expect(wp(ask % ('POST', 'open', '["name"=>"Açılış","kind"=>"ev","design"=>"luna"]'), MEMBER)[0] == 409, 'kapalıyken üye mağaza açtı')
wanted = wp(ask % ('POST', 'ask', '["name"=>"Açılış İstek","design"=>"luna"]'), MEMBER)
said = wp('$t = get_posts(["post_type"=>"cdl_shop_talk","numberposts"=>1,"orderby"=>"ID","order"=>"DESC"])[0]; return [ $t->ID, get_post_meta($t->ID) ];')
expect(wanted[0] == 201 and wanted[1]['asked'] and not wanted[1]['service'] and wanted[1]['trial'] is None and 'Luna (Ev)' in json.dumps(said[1], ensure_ascii=False), 'seçim ekibe istek olarak gitmedi', wanted)
expect(wp(ask % ('POST', 'ask', '["name"=>"Açılış İki","design"=>"luna"]'), MEMBER)[0] == 409, 'üye ikinci kez istedi')
wp(f'wp_delete_post({wanted[1]["id"]}, true); wp_delete_post({said[0]}, true); return true;')
wp(CHOOSE % ('members', 'Trials'))

# Seçilen tasarım mağazaya geçer: stil ve ilk görsel. Bilinmeyen tasarım kabul edilmez.
expect(wp(ask % ('POST', 'open', '["name"=>"Açılış","kind"=>"ev","design"=>"yok"]'), MEMBER)[0] == 400, 'bilinmeyen tasarım kabul edildi')
look = '$p = "cdt%d_"; $read = static fn($o) => maybe_unserialize($wpdb->get_var($wpdb->prepare("SELECT option_value FROM {$p}options WHERE option_name = %%s", $o))); $d = $read("codela_storefront_demo"); $b = parse_blocks($wpdb->get_var("SELECT meta_value FROM {$p}postmeta WHERE post_id = {$d["page"]["home"]} AND meta_key = \'" . CODELA_LAYOUT_META . "\'")); return [ $read("codela_theme_settings")["shop_style"] ?? "", array_map(static fn($i) => [ $i["id"], $i["title"], basename($i["button_url"]), $i["image_id"] === $d["media"][substr($i["id"], 5)] ], $b[0]["innerBlocks"][0]["attrs"]["data"]["items"]) ];'
made = wp(ask % ('POST', 'open', '["name"=>"Açılış Luna","kind"=>"ev","design"=>"luna"]'), MEMBER)
expect(made[0] == 200, 'tasarımla mağaza açılmadı', made)
expect(moved(member) and front(go('/')[1]) is not None, 'sitesi olan üye ana sayfada yeniden site kurmaya çağrılıyor')
expect(start(MEMBER) == wp('return Plugin::url();'), 'sitesi olan üye girişten sonra Nokta\'da başlamıyor')
style, items = wp(look % made[1]['id'])
expect(style == 'modern' and [row[0] for row in items] == ['item-luna-abajur', 'item-terra-vazo'] and items[0][1] == 'Evinize sıcak bir dokunuş' and items[0][2] == 'luna-masa-lambasi' and all(row[3] for row in items), 'Luna olduğu gibi açılmadı', (style, items))
plain = wp(ask % ('POST', 'open', '["name"=>"Açılış Terra","kind"=>"ev","design"=>"terra"]'))
style, items = wp(look % plain[1]['id'])
expect(style == 'classic' and items[0][0] == 'item-terra-vazo', 'Terra olduğu gibi açılmadı', (style, items))
bare = wp(ask % ('POST', 'open', '["name"=>"Açılış Sade","kind"=>"ev","design"=>"mira"]'))
style, items = wp(look % bare[1]['id'])
expect(style == '' and items[0][0] == 'item-terra-vazo', 'başka türün tasarımı uygulandı', (style, items))
expect(go(made[1]['go'].split('?')[0].replace(wp('return home_url();'), URL))[0] in (302, 401, 403), 'mağaza yabancıya açık')

# Kurumsal örnek teklif isteğinde anılır.
asked = wp(ask % ('POST', 'ask', '["name"=>"Açılış Mimarlık","design"=>"kemer"]'))
talk = wp('$t = get_posts(["post_type"=>"cdl_shop_talk","numberposts"=>1,"orderby"=>"ID","order"=>"DESC"])[0]; return [ $t->ID, get_post_meta($t->ID) ];')
expect(asked[0] == 201 and 'Kemer' in json.dumps(talk[1], ensure_ascii=False), 'seçilen örnek istekte yok', asked)

# Yeni ad ve adres; eski adres aynı sayfaya gider, başka yere gitmez.
status, _, head = go('/merkez/destek/')
expect(status == 302 and head.get('Location', '').endswith('/nokta/destek/'), 'eski adres yeni sayfaya gitmiyor', head.get('Location'))
expect(go('/merkez//baska.example/')[2].get('Location', '').startswith(('None', wp('return home_url("/");'))) or go('/merkez//baska.example/')[0] == 404, 'eski adres dışarı yolluyor')
expect(wp('return apply_filters("all_plugins", ["codela-merkez/codela-merkez.php"=>["Name"=>"Codela Merkez","Title"=>"x"]])["codela-merkez/codela-merkez.php"]["Name"];') == 'Codela Nokta', 'eklenti listesinde eski ad duruyor')
status, page, _ = go('/nokta/ac/terra/', member)
expect(status == 200 and 'style data-ground' in page and 'Codela Nokta' in page and 'Codela Merkez' not in page, 'tabela sayfası koyu açılmıyor')
expect('style data-ground' not in go('/nokta/', team)[1], 'ekibin sayfası koyu açılıyor')

clean = wp(f'$ok = true; foreach ([{made[1]["id"]}, {plain[1]["id"]}, {bare[1]["id"]}] as $id) {{ $ok = Trials::remove($id) && $ok; wp_delete_post($id, true); }} wp_delete_post({asked[1]["id"]}, true); wp_delete_post({talk[0]}, true); foreach (get_option("codela_merkez_terms") as $id) {{ wp_delete_post($id, true); }} require_once ABSPATH . "wp-admin/includes/user.php"; wp_delete_user(get_user_by("login", "{MEMBER}")->ID); foreach ([ "front", "terms", "trials" ] as $n => $o) {{ $v = json_decode(\'{json.dumps(before)}\', true)[$n]; false === $v ? delete_option("codela_merkez_$o") : update_option("codela_merkez_$o", $v); }} return $ok;')
expect(clean is True, 'temizlenemedi')
print(f'Açılış kabulü tamam: {checked} kontrol.')
