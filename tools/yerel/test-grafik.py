"""Yerel mağazanın özet grafiği, küçük telefon ve klavye. python3 tools/yerel/test-grafik.py"""
import os
from pathlib import Path

from playwright.sync_api import sync_playwright

url = f"http://127.0.0.1:{int(os.getenv('PORT', '8899'))}"
password = (Path(os.getenv('YER', '/tmp/codela-yerel')) / 'sifre').read_text().strip()
errors = []
with sync_playwright() as p:
    browser = p.chromium.launch(args=['--proxy-server=direct://'])
    context = browser.new_context(locale='tr-TR', is_mobile=True, has_touch=True)
    context.request.post(url + '/wp-login.php', form={'log': 'magaza', 'pwd': password, 'wp-submit': 'x', 'testcookie': '1'},
                         headers={'Cookie': 'wordpress_test_cookie=WP%20Cookie%20check'})
    page = context.new_page()
    page.set_default_timeout(8000)
    for width in (320, 360, 361, 393, 1280):
        page.set_viewport_size({'width': width, 'height': 780})
        page.goto(url + '/panel/')
        graph = page.get_by_role('slider', name='Bugünün satışı')
        graph.wait_for()
        for size in (100, 200):
            page.add_style_tag(content=f'html{{font-size:{size}% !important}}')
            edge = page.evaluate('document.documentElement.scrollWidth')
            if edge > width:
                errors.append(f'{width}px / %{size} genişlik {edge}px')
        page.keyboard.press('Tab')
        graph.focus()
        if not graph.evaluate("e => e.matches(':focus-visible') && getComputedStyle(e).outlineStyle !== 'none'"):
            errors.append(f'{width}px odak görünmüyor')
        initial = graph.get_attribute('aria-valuetext')
        graph.press('ArrowLeft')
        assert graph.get_attribute('aria-valuetext'), width
        if int(graph.get_attribute('aria-valuemax')) > 1:
            assert int(graph.get_attribute('aria-valuenow')) < int(graph.get_attribute('aria-valuemax')), width
        graph.press('Tab')
        if graph.get_attribute('aria-valuetext') != initial or graph.get_attribute('aria-valuenow') != graph.get_attribute('aria-valuemax'):
            errors.append(f'{width}px odaktan çıkınca grafik değeri eski kaldı')
        graph.press('ArrowLeft')
        graph.press('ArrowRight')
        assert graph.get_attribute('aria-valuenow') == graph.get_attribute('aria-valuemax'), width
    browser.close()
assert not errors, errors
print('Grafik genişliği ve klavye odağı geçti.')
