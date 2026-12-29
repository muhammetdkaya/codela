"""Satıcı bilgileri eski bağlantısı. Yerel mağazada KVKK kapalı ve açık durumları ayrı çalıştırılır.

    python3 tools/yerel/test-satici.py kapali
    python3 tools/yerel/test-satici.py acik
"""
import os
import sys
from pathlib import Path

from playwright.sync_api import sync_playwright

assert sys.argv[1:] in (['acik'], ['kapali'])
enabled = sys.argv[1] == 'acik'
url = f"http://127.0.0.1:{int(os.getenv('PORT', '8899'))}"
password = (Path(os.getenv('YER', '/tmp/codela-yerel')) / 'sifre').read_text().strip()
with sync_playwright() as p:
    browser = p.chromium.launch(args=['--proxy-server=direct://'])
    context = browser.new_context(viewport={'width': 393, 'height': 780}, locale='tr-TR')
    context.request.post(url + '/wp-login.php', form={'log': 'magaza', 'pwd': password, 'wp-submit': 'x', 'testcookie': '1'},
                         headers={'Cookie': 'wordpress_test_cookie=WP%20Cookie%20check'})
    page = context.new_page()
    page.set_default_timeout(6000)
    page.goto(url + '/panel/ayarlar/satici/')
    page.get_by_role('heading', name='Satıcı bilgileri').wait_for()
    assert page.locator('form[data-form="seller"]').count() == int(enabled)
    if enabled:
        page.locator('input[name="legal_name"]').wait_for()
    else:
        page.get_by_text('Bu ayar şu anda kapalı.').wait_for()
        page.get_by_role('link', name='Ayarlara dön').click()
        page.get_by_role('heading', name='Ayarlar', exact=True).wait_for()
        page.locator('#screen a[data-to="ayarlar/satici"] .warn').wait_for()
    browser.close()
print('Satıcı sayfası geçti.', sys.argv[1])
