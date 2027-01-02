#!/usr/bin/env python3
"""codela.dev'in açılışı: kim görür, herkese ne zaman açılır, seçilen tasarım açılan mağazaya geçer mi, eski adres nereye gider.

SITE (klasör), SITE_URL ve ADMIN (yönetici adı) ister; WP ile wp-cli komutu verilebilir. tools/test-merkez-trials.py'den
sonra çalışır: onun hazırladığı “ev” örneğini kullanır. Yalnız deneme sitesinde çalıştırın: üye ve mağaza açar, sonunda siler.
"""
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


def session(user):
    return wp('$id = get_current_user_id(); $end = time() + 3600; $t = WP_Session_Tokens::get_instance($id)->create($end); return LOGGED_IN_COOKIE . "=" . wp_generate_auth_cookie($id, $end, "logged_in", $t);', user)


CHOOSE = '$q = new WP_REST_Request; $q->set_param("who", "%s"); $r = %s::choose($q); return is_wp_error($r) ? $r->get_error_code() : true;'
before = wp('return [ get_option("codela_merkez_front"), get_option("codela_merkez_terms"), get_option("codela_merkez_trials") ];')
expect(wp('return Trials::settings()["samples"]["ev"];') == 'ready', 'önce tools/test-merkez-trials.py çalışmalı: “ev” örneği hazır değil')
wp(f'wp_insert_user(["user_login"=>"{MEMBER}","user_pass"=>wp_generate_password(),"user_email"=>"{MEMBER}@example.test","display_name"=>"Açılış Üye","role"=>"customer"]); delete_option("codela_merkez_front"); delete_option("codela_merkez_terms"); return true;')
wp(CHOOSE % ('team', 'Trials'))
team, member = session(ADMIN), session(MEMBER)

# Ekip görür; ziyaretçinin ve üyenin ana sayfası değişmez.
status, page, head = go('/', team)
data = front(page)
expect(status == 200 and data and data['signed'] is True, 'ekip açılışı görmüyor', status)
expect('noindex' in page and 'no-store' in (head.get('Cache-Control') or ''), 'ekibin sayfası aranabiliyor ya da saklanıyor')
expect(front(go('/')[1]) is None and front(go('/', member)[1]) is None, 'kapalıyken başkası gördü')
expect(front(go('/?onizleme=1', team)[1]) is None and front(go('/?utm_source=bulten', team)[1]) is not None, 'adrese eklenen şey yanlış okunuyor')
expect(front(go('/hesabim-yok/', team)[1]) is None, 'başka bir adreste açıldı')

# Deneme linki: anahtarı bilen görür, arama motoru görmez; ekip ajans sayfasına da bakabilir.
links = wp('return Front::status();')
expect(links['who'] == 'team' and links['ready'] is False, 'ilk durum yanlış', links)
tried = go(links['link'].replace(wp('return home_url("/");'), URL + '/'))
expect(front(tried[1]) is not None and 'noindex' in tried[1] and 'no-store' in (tried[2].get('Cache-Control') or ''), 'deneme linki çalışmıyor')
expect(front(go('/?acilis=yanlis')[1]) is None and front(go('/?acilis=')[1]) is None, 'yanlış anahtar açtı')
expect(front(go('/?acilis=kapali', team)[1]) is None, 'ajans sayfasına bakılamıyor')

# Üye mağaza açamıyorken herkese açılamaz.
expect(wp(CHOOSE % ('all', 'Front')) == 'panel_front', 'üyelere kapalıyken herkese açıldı')
wp('foreach ([ "member", "notice" ] as $k) { $ids[$k] = wp_insert_post([ "post_type" => "page", "post_status" => "publish", "post_title" => "Açılış " . $k, "post_content" => "Deneme metni" ]); } update_option("codela_merkez_terms", $ids); return true;')
wp(CHOOSE % ('members', 'Trials'))
expect(front(go('/')[1]) is None, 'ekip açmadan ziyaretçi gördü')
expect(wp(CHOOSE % ('all', 'Front')) is True, 'herkese açılamadı')
status, page, head = go('/')
data = front(page)
expect(data and data['signed'] is False and 'content="index,follow' in page and 'rel="canonical"' in page, 'ziyaretçi açılışı görmüyor ya da sayfa aranamıyor')
expect(not re.search(r'nonce', json.dumps(data)), 'saklanabilen sayfada form anahtarı var')
ready = wp('return array_keys(array_filter(Trials::settings()["samples"], static fn($s) => $s === "ready"));')
expect({d['kind'] for d in data['shops']} == set(ready) and len(data['firms']) == 4, 'açılamayan bir tür gösteriliyor', data['shops'])
for design in data['shops'] + data['firms']:
    expect(go(f"{data['pictures']}{design['picture']}.webp".replace(wp('return home_url();'), URL))[0] == 200, 'tasarımın görseli yok', design['picture'])
for kind, sample in data['samples'].items():
    expect(len(sample['categories']) == 4 and len(sample['products']) == 6, 'örneğin ürünleri okunamadı', kind)
    for name in {row[-1] for row in sample['categories'] + sample['products']}:
        expect(os.path.isfile(os.path.join(os.path.dirname(os.path.dirname(os.path.abspath(__file__))), 'codela-merkez/assets/front', name + '.webp')), 'ürünün görseli yok', name)
wp(CHOOSE % ('team', 'Trials'))
expect(front(go('/')[1]) is None, 'üyelere kapanınca ziyaretçi açılışta kaldı')
wp(CHOOSE % ('members', 'Trials'))

# Ayar yalnız ekibindir.
wp('return update_user_meta(get_current_user_id(), "_cdl_mail_known", wp_get_current_user()->user_email);', MEMBER)
ask = '$q = new WP_REST_Request("%s", "/codela/v1/merkez/%s"); foreach (%s as $k => $v) { $q->set_param($k, $v); } $r = rest_do_request($q); return [ $r->get_status(), $r->get_data() ];'
expect(wp(ask % ('GET', 'front', '[]'), MEMBER)[0] == 403 and wp(ask % ('POST', 'front', '["who"=>"team"]'), MEMBER)[0] == 403, 'üye ayara erişti')
expect(wp(ask % ('POST', 'front', '["who"=>"herkes"]'))[0] == 400, 'bilinmeyen seçim kabul edildi')

# Seçilen tasarım mağazaya geçer: stil ve ilk görsel. Bilinmeyen tasarım kabul edilmez.
expect(wp(ask % ('POST', 'open', '["name"=>"Açılış","kind"=>"ev","design"=>"yok"]'), MEMBER)[0] == 400, 'bilinmeyen tasarım kabul edildi')
look = '$p = "cdt%d_"; $read = static fn($o) => maybe_unserialize($wpdb->get_var($wpdb->prepare("SELECT option_value FROM {$p}options WHERE option_name = %%s", $o))); $d = $read("codela_storefront_demo"); $b = parse_blocks($wpdb->get_var("SELECT meta_value FROM {$p}postmeta WHERE post_id = {$d["page"]["home"]} AND meta_key = \'" . CODELA_LAYOUT_META . "\'")); return [ $read("codela_theme_settings")["shop_style"] ?? "", array_map(static fn($i) => [ $i["id"], $i["title"], basename($i["button_url"]), $i["image_id"] === $d["media"][substr($i["id"], 5)] ], $b[0]["innerBlocks"][0]["attrs"]["data"]["items"]) ];'
made = wp(ask % ('POST', 'open', '["name"=>"Açılış Luna","kind"=>"ev","design"=>"luna"]'), MEMBER)
expect(made[0] == 200, 'tasarımla mağaza açılmadı', made)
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
