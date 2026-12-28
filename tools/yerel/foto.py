#!/usr/bin/env python3
"""Yerel mağazada bir yolu gerçekten yürür ve ekranları yan yana tek resme koyar.

    pip install playwright pillow && playwright install chromium
    python3 tools/yerel/foto.py cikti.png light 393 magaza go:/panel/ayarlar shot "click:text=Brain" wait:800 shot

Tema light ya da dark; genişlik 320, 393 ya da 1280; kullanıcı magaza, yonetici, musteri ya da - (giriş yapmadan).
Adımlar: go:YOL click:SEÇİCİ fill:SEÇİCİ~YAZI file:SEÇİCİ~DOSYA wait:MS back url text[:SEÇİCİ] shot
Sonda tarayıcının hataları yazılır; boş olması gerekir.
"""
import os
import sys

from PIL import Image
from playwright.sync_api import sync_playwright

out, theme, width, who, *steps = sys.argv[1:]
width = int(width)
height = {320: 568, 1280: 800}.get(width, 780)
place = os.environ.get('YER', '/tmp/codela-yerel')
url = f"http://127.0.0.1:{os.environ.get('PORT', '8899')}"
shots, errors = [], []

with sync_playwright() as p:
    browser = p.chromium.launch(args=['--proxy-server=direct://'])
    context = browser.new_context(viewport={'width': width, 'height': height}, color_scheme=theme, has_touch=width < 800,
                                  is_mobile=width < 800, locale='tr-TR', timezone_id='Europe/Istanbul')
    if who != '-':
        password = open(f'{place}/sifre').read().strip()
        context.request.post(f'{url}/wp-login.php', form={'log': who, 'pwd': password, 'wp-submit': 'x', 'testcookie': '1'},
                             headers={'Cookie': 'wordpress_test_cookie=WP%20Cookie%20check'})
    page = context.new_page()
    page.on('pageerror', lambda error: errors.append(str(error)))
    page.on('console', lambda line: line.type == 'error' and errors.append(f"{line.text} {line.location.get('url', '')}"))

    def shoot():
        page.screenshot(path=out)
        with Image.open(out) as image:
            shots.append(image.convert('RGB').copy())

    def find(selector):
        return page.locator(selector).locator('visible=true').first

    for step in steps:
        kind, _, value = step.partition(':')
        try:
            if kind == 'go':
                page.goto(url + value)
                page.wait_for_timeout(1500)
            elif kind == 'click':
                find(value).click(timeout=6000)
                page.wait_for_timeout(1000)
            elif kind == 'fill':
                target, text = value.split('~', 1)
                page.locator(target).first.fill(text)
            elif kind == 'file':
                target, path = value.split('~', 1)
                page.locator(target).first.set_input_files(path)
                page.wait_for_timeout(1500)
            elif kind == 'wait':
                page.wait_for_timeout(int(value))
            elif kind == 'back':
                page.go_back()
                page.wait_for_timeout(1500)
            elif kind == 'url':
                print(page.url)
            elif kind == 'text':
                print(page.locator(value or 'body').first.inner_text()[:1500])
            elif kind == 'shot':
                shoot()
            else:
                sys.exit(f'Bilinmeyen adım: {step}')
        except Exception as error:  # noqa: BLE001 - the picture shows where it stopped
            print('OLMADI', step, str(error)[:300])
            shoot()
            break
    browser.close()

if shots:
    row = min(6 if width < 800 else 2, len(shots))
    sheet = Image.new('RGB', ((width + 6) * row, (height + 6) * -(-len(shots) // row)), '#777')
    for n, shot in enumerate(shots):
        sheet.paste(shot, (n % row * (width + 6), n // row * (height + 6)))
    sheet.save(out)
    print(out, sheet.size)
print('Tarayıcı hataları:', errors or 'yok')
