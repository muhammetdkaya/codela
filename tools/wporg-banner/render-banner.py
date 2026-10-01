"""Renders the banner HTML from build-banner.php into the WordPress.org banner sizes."""
import os, tempfile
from pathlib import Path
from playwright.sync_api import sync_playwright
from PIL import Image

HTML = os.environ.get('CODELA_BANNER_HTML', os.path.join(tempfile.gettempdir(), 'codela-banner.html'))
OUT = Path(__file__).resolve().parents[2] / 'wporg-assets'
with sync_playwright() as p:
    b=p.chromium.launch(); pg=b.new_page(viewport={'width':1544,'height':500})
    pg.goto('file://' + HTML); pg.wait_for_timeout(800)
    pg.screenshot(path=str(OUT / 'banner-1544x500.png'))
    b.close()
im=Image.open(str(OUT / 'banner-1544x500.png'))
im.resize((772,250),Image.LANCZOS).save(OUT / 'banner-772x250.png')
print(im.size)
