"""Yerel mağazada Teklif geçerlilik süresini yönetici olarak değiştirin. Geçmişte uzun satır kesilmemeli."""
import os
from pathlib import Path

from playwright.sync_api import sync_playwright

url = f"http://127.0.0.1:{int(os.getenv('PORT', '8899'))}"
password = (Path(os.getenv('YER', '/tmp/codela-yerel')) / 'sifre').read_text().strip()
with sync_playwright() as p:
    browser = p.chromium.launch(args=['--proxy-server=direct://'])
    context = browser.new_context(viewport={'width': 320, 'height': 780}, locale='tr-TR')
    context.request.post(url + '/wp-login.php', form={'log': 'magaza', 'pwd': password, 'wp-submit': 'x', 'testcookie': '1'},
                         headers={'Cookie': 'wordpress_test_cookie=WP%20Cookie%20check'})
    page = context.new_page()
    page.set_default_timeout(6000)
    page.goto(url + '/panel/ayarlar/gecmis/')
    item = page.locator('.job small').filter(has_text='Geçerlilik süresi').first
    item.wait_for()
    assert item.evaluate('(el) => el.scrollWidth <= el.clientWidth && el.scrollHeight <= el.clientHeight'), 'Ayar geçmişi kesiliyor.'
    browser.close()
print('Ayar değişikliği 320 pikselde okunuyor.')
