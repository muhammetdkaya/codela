"""P1-95: Ayarlar, geri dönüş, taslak ve otomasyon kontrolleri."""
import os
from pathlib import Path

from playwright.sync_api import sync_playwright

url = f"http://127.0.0.1:{int(os.getenv('PORT', '8899'))}"
password = (Path(os.getenv('YER', '/tmp/codela-yerel')) / 'sifre').read_text().strip()

with sync_playwright() as p:
    browser = p.chromium.launch(executable_path=os.getenv('CHROMIUM'))
    context = browser.new_context(locale='tr-TR', reduced_motion='reduce')
    context.request.post(url + '/wp-login.php', form={'log': 'magaza', 'pwd': password, 'testcookie': '1'},
                         headers={'Cookie': 'wordpress_test_cookie=WP%20Cookie%20check'})
    page = context.new_page()
    page.set_default_timeout(40000)
    screen = page.locator('#screen')
    errors = []
    page.on('pageerror', lambda error: errors.append(str(error)))

    def follow(path):
        screen.locator(f'[data-to="{path}"]:visible').click()

    def back(label):
        page.locator('.v6back').get_by_text(label, exact=True).click()

    def check(name):
        assert screen.evaluate('el => el.scrollWidth <= el.clientWidth'), name
        if os.getenv('VITRIN_QA'):
            page.screenshot(path=f"{os.environ['VITRIN_QA']}/{name}.png")

    page.goto(url + '/panel/ayarlar/')
    screen.locator('.magaza .cover').wait_for()
    assert screen.locator('.sade-main .row').count() == 8
    assert not screen.locator('input[type=search]').count()
    if screen.locator('.sade-warn').count():
        screen.locator('.sade-warn').click()
        screen.locator('#needs .mod').first.wait_for()
        screen.locator('.sade-warn').click()
        assert screen.locator('#needs').is_hidden()
    for width in (320, 393, 1280):
        page.set_viewport_size({'width': width, 'height': 850})
        for theme in ('light', 'dark'):
            page.emulate_media(color_scheme=theme)
            check(f'ayarlar-{width}-{theme}')
    page.set_viewport_size({'width': 393, 'height': 850})
    page.locator('.v5profile').click()
    screen.get_by_role('heading', name='Profil ve görünüm').wait_for()
    back('Ayarlar')
    follow('ayarlar/magazam')
    follow('ayarlar/magaza')
    name = screen.locator('[name=name]')
    name.wait_for()
    assert screen.locator('form').count() == 1
    name.fill('Deneme taslağı')
    back('Mağazam')
    page.get_by_text('Düzenlemeye devam et').click()
    assert name.input_value() == 'Deneme taslağı'
    back('Mağazam')
    page.get_by_text('Kaydetmeden çık', exact=True).click()
    screen.locator('[data-to="ayarlar/magaza"]').wait_for()
    back('Ayarlar')
    follow('ayarlar/odeme')
    screen.locator('[data-to="ayarlar/a/taksit"]').wait_for()
    follow('ayarlar/odeme/havale')
    screen.locator('[data-to="ayarlar/a/eft-notify"]').wait_for()
    back('Ödeme yöntemleri')
    screen.locator('[data-to="ayarlar/a/taksit"]').wait_for()
    back('Ayarlar')
    follow('ayarlar/ozellikler')
    follow('ayarlar/ozellik/odeme')
    screen.locator('[data-to="ayarlar/a/free-shipping-bar"]').wait_for()
    assert 'Taksit' not in screen.inner_text()
    back('Özellikler')
    follow('ayarlar/otomasyon')
    screen.locator('[data-fold="Siparişten önce"] summary').click()
    check('otomasyonlar')
    follow('ayarlar/otomasyon/sepet')
    screen.locator('.akis').wait_for()
    if screen.locator('[data-editor=tune]').count():
        screen.locator('[data-editor=tune] form').wait_for()
        assert screen.locator('[data-editor=tune] .cta').is_visible()
        assert not screen.locator('details .cta').count()
        screen.locator('[data-fold="Adım ekle"] summary').click()
        screen.locator('[data-act="add:musteri"]').wait_for()
        check('sepet-akisi')
        screen.locator('[data-editor=template] [data-way=email]').click()
        subject = screen.locator('[name=email_subject]')
        subject.fill('Kaydedilmemiş konu')
        screen.locator('[data-editor=tune] [type=submit]').click()
        screen.locator('[data-editor=tune] [type=submit]:not([disabled])').wait_for()
        assert subject.input_value() == 'Kaydedilmemiş konu'
        assert not screen.locator('form .error').count()
        back('Otomasyonlar')
        page.get_by_text('Kaydetmeden çık', exact=True).click()
        screen.locator('[data-fold="Sipariş"] summary').wait_for()
    page.goto(url + '/panel/ayarlar/otomasyon/yeni-siparis/')
    screen.locator('h1').wait_for()
    back('Otomasyonlar')
    screen.locator('[data-fold="Sipariş"] summary').wait_for()
    assert not errors, errors
    print('Ayarlar, profil, mağaza, ödeme, sepet, otomasyon ve geri dönüş geçti.')
    browser.close()
