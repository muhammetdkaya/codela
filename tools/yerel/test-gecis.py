"""P1-97: menü ve iç sayfa geçişleri takılmadan yürür, menü parmağı izler. Panel ve Merkez, telefon ölçüsü.

    python3 tools/yerel/test-gecis.py          hepsi (bir buçuk dakika)
    python3 tools/yerel/test-gecis.py panel    yalnız panel; merkez de yazılabilir
"""
import os
import sys
from pathlib import Path

from playwright.sync_api import sync_playwright

url = f"http://127.0.0.1:{int(os.getenv('PORT', '8899'))}"
password = (Path(os.getenv('YER', '/tmp/codela-yerel')) / 'sifre').read_text().strip()

# Her karede sayfanın yeri, süren geçişler ve o karede ekranın yeniden çizilip çizilmediği yazılır.
RECORD = '''() => {
  const start = performance.now(), page = document.querySelector('#page');
  let swaps = 0;
  window.seen = [];
  new MutationObserver(() => swaps++).observe(document.querySelector('#screen'), { childList: true });
  const look = () => {
    const slides = document.getAnimations().filter(a => a.effect?.pseudoElement?.startsWith('::view-transition') && !a.animationName.startsWith('-ua'));
    seen.push({ at: performance.now() - start, x: page.getBoundingClientRect().x, swaps,
      slide: slides.map(a => [a.effect.pseudoElement, new DOMMatrix(getComputedStyle(document.documentElement, a.effect.pseudoElement).transform).e, a.effect.getComputedTiming().progress]) });
    if (performance.now() - start < 1500) requestAnimationFrame(look);
  };
  requestAnimationFrame(look);
}'''
wrong = []


def check(ok, text):
    print(('geçti  ' if ok else 'KALDI  ') + text)
    if not ok:
        wrong.append(text)


def panel(browser, who, base, pick, inner, width, theme):
    name = f'{base} {width} {theme}'
    context = browser.new_context(viewport={'width': width, 'height': 780}, has_touch=True, is_mobile=True, locale='tr-TR', color_scheme=theme)
    context.request.post(url + '/wp-login.php', form={'log': who, 'pwd': password, 'testcookie': '1'},
                         headers={'Cookie': 'wordpress_test_cookie=WP%20Cookie%20check'})
    page = context.new_page()
    page.set_default_timeout(20000)
    errors = []
    page.on('pageerror', lambda error: errors.append(str(error)))
    page.goto(url + base)
    page.locator('.sf-menu-trigger').wait_for()
    page.wait_for_timeout(1500)
    # Cevap tam geçişin ortasında gelsin ve ekranı değiştirsin.
    page.evaluate('''() => { const real = window.fetch; window.fetch = async (...a) => {
      const answer = await real(...a), type = answer.headers.get('content-type') || '';
      if (!type.includes('json')) return answer;
      const body = await answer.json(); await new Promise(r => setTimeout(r, Math.max(0, 170 - (performance.now() - (window.tapped || 0)))));
      if (body && typeof body === 'object' && !Array.isArray(body)) body.sinama = Math.random();
      return new Response(JSON.stringify(body), { status: answer.status, headers: { 'content-type': type } }); }; }''')

    def record(act):
        page.evaluate(RECORD)
        page.evaluate('() => { window.tapped = performance.now(); }')
        act()
        page.wait_for_timeout(1700)
        return page.evaluate('seen')

    def tap(selector):
        return lambda: page.evaluate('q => [...document.querySelectorAll(q)].find(el => el.offsetParent).click()', selector)

    def quiet(frames):
        """Hareket sürerken ekran yeniden çizilmedi."""
        return len(frames) > 3 and len({f['swaps'] for f in frames[1:]}) == 1

    def aside():
        return page.evaluate("document.querySelector('#page').getBoundingClientRect().x")

    rail = page.evaluate("document.querySelector('#drawer').getBoundingClientRect().width")
    # Seçilen sayfa bir kez açılır ki ikinci gelişte son cevabı hazır olsun.
    for _ in range(2):
        record(tap('.sf-menu-trigger'))
        seen = record(tap(f'#drawer [data-to="{pick}"]'))
        assert aside() == 0
        if _ == 0:
            record(tap('.sf-menu-trigger'))
            record(tap('#drawer [data-to=""]')) if page.locator('#drawer [data-to=""]:visible').count() else page.go_back()
            page.wait_for_timeout(600)
    moving = [f for f in seen if 1 < f['x'] < rail - 1]
    check(quiet(moving), f'{name}: menüden seçilen sayfa kapanırken yeniden çizilmez')
    check(not any(f['slide'] for f in seen), f'{name}: menü kapanırken ikinci bir kayma başlamaz')
    check(all(a['x'] >= b['x'] - .5 for a, b in zip(seen, seen[1:])), f'{name}: menü geri sıçramadan kapanır')

    if inner:
        page.goto(url + base + inner[0])
        page.locator(inner[1]).first.wait_for()
        page.wait_for_timeout(800)
        page.evaluate('window.scrollTo(0, 60)')
        page.wait_for_timeout(100)
        read = page.evaluate('scrollY')
        seen = record(tap(inner[1]))
        moving = [f for f in seen if f['slide']]
        check(quiet(moving), f'{name}: iç sayfa kayarken yeniden çizilmez')
        seen = record(tap('[data-act=back]'))
        moving = [f for f in seen if f['slide']]
        check(quiet(moving), f'{name}: geri dönerken yeniden çizilmez')
        # Geri dönüş hızlı başlar, yavaşlayarak durur: yarı sürede yolun yarısından çoğu biter.
        half = [abs(e) for f in moving for q, e, p in f['slide'] if 'old' in q and .45 < p < .62]
        check(bool(half) and max(half) > width * .6, f'{name}: geri dönüş yavaşlayarak durur')
        check(page.evaluate('scrollY') == read, f'{name}: geri dönünce sayfa kaldığı yerdedir')

        # Telefonun kendi geri kaydırması sayfayı zaten taşıdı: ikinci kez kaymaz.
        record(tap(inner[1]))
        page.evaluate("() => { Object.defineProperty(PopStateEvent.prototype, 'hasUAVisualTransition', { get: () => true }); }")
        seen = record(lambda: page.evaluate('history.back()'))
        check(not any(f['slide'] for f in seen), f'{name}: telefonun geri kaydırması ikinci kez oynatılmaz')

    touch = context.new_cdp_session(page)

    def finger(kind, x=0, y=0):
        touch.send('Input.dispatchTouchEvent', {'type': kind, 'touchPoints': [] if kind in ('touchEnd', 'touchCancel') else [{'x': x, 'y': y}]})

    def slide(x, to, y=60, up=0, end='touchEnd', steps=10):
        finger('touchStart', x, y)
        for i in range(1, steps + 1):
            finger('touchMove', x + (to - x) * i / steps, y - up * i / steps)
            page.wait_for_timeout(16)
        page.wait_for_timeout(120)
        place = aside()
        finger(end)
        page.wait_for_timeout(600)
        return place

    place = slide(60, 60 + rail * .7)
    check(rail * .55 < place < rail * .75, f'{name}: sayfa parmağı izler')
    check(abs(aside() - rail) < 1, f'{name}: sağa kaydırınca menü açılır')
    slide(width - 30, 30, 300)
    check(aside() == 0 and not page.evaluate("document.body.matches('.menu-held,.menu-open,.menu-drag')"), f'{name}: sola kaydırınca menü kapanır')
    slide(60, 60 + rail * .3)
    check(aside() == 0, f'{name}: yarıda bırakılan menü geri döner')
    slide(60, 60 + rail * .7, end='touchCancel')
    check(aside() == 0, f'{name}: kesilen hareket menüyü açmaz')
    slide(60, 90, 500, up=250)
    check(aside() == 0, f'{name}: aşağı okurken menü açılmaz')
    slide(6, rail)
    check(aside() == 0, f'{name}: ekranın kenarı telefonun geri hareketine kalır')
    check(page.evaluate('document.documentElement.scrollWidth <= innerWidth'), f'{name}: yana taşma yok')
    check(not errors, f'{name}: hata yok {errors}')
    context.close()


with sync_playwright() as p:
    browser = p.chromium.launch(executable_path=os.getenv('CHROMIUM'))
    for size, look in ((320, 'dark'), (393, 'light')):
        if sys.argv[1:] != ['merkez']:
            panel(browser, 'magaza', '/panel/', os.getenv('SAYFA', 'raporlar'), ('ayarlar/', '#screen [data-to="ayarlar/magazam"]'), size, look)
        if sys.argv[1:] != ['panel']:
            panel(browser, 'yonetici', '/merkez/', 'destek', None, size, look)
    browser.close()
print(f'Kalan: {len(wrong)}')
raise SystemExit(bool(wrong))
