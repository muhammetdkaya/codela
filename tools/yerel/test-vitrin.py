"""P1-94: Ayarlar kapağı kalır, Vitrin listesi doğrudan Logo ile başlar."""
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
    page.set_default_timeout(15000)
    screen = page.locator('#screen')
    for width in (320, 393, 1280):
        page.set_viewport_size({'width': width, 'height': 850})
        page.goto(url + '/panel/ayarlar/')
        screen.locator('.magaza .cover').wait_for()
        screen.locator('[data-to="vitrin"]').click()
        screen.locator('[data-to="vitrin/logo"]').wait_for()
        assert not screen.locator('.cover, .ghost-big').count(), 'Vitrin kapağı hâlâ var'
        assert screen.locator('.row').first.get_attribute('data-to') == 'vitrin/logo'
        page.mouse.move(0, 0)
        for theme in ('light', 'dark'):
            page.emulate_media(color_scheme=theme)
            assert screen.evaluate('el => el.scrollWidth <= el.clientWidth')
            if os.getenv('VITRIN_QA'):
                page.screenshot(path=f"{os.environ['VITRIN_QA']}/vitrin-{width}-{theme}.png")
        screen.get_by_text('Ana sayfa', exact=True).click()
        screen.get_by_text('Ana görsel', exact=True).first.click()
        screen.get_by_role('heading', name='Ana görsel', exact=True).wait_for()
        print(width, 'geçti')
    browser.close()
