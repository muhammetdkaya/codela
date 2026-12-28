#!/usr/bin/env python3
"""Check the distributable free edition, without contacting external services."""
from pathlib import Path
import gettext
import os
import re

root = Path(__file__).resolve().parents[1] / 'codela-commerce-toolkit'
main = (root / 'codela-commerce-toolkit.php').read_text()
readme = (root / 'readme.txt').read_text()
version = re.search(r'^ \* Version:\s+(\S+)', main, re.M).group(1)
assert re.search(r'^Stable tag:\s+(\S+)', readme, re.M).group(1) == version
assert re.fullmatch(r'\d+\.\d+\.\d+', version)
expected = os.environ.get('RELEASE_VERSION')
assert not expected or expected == version, 'Requested version differs from plugin version.'
assert 'Completely free' in readme and 'third-party' in readme.lower()
for slug in ('customer-acquisition', 'merkez'):
    assert not (root / 'modules' / slug).exists(), f'Private module in the public source: {slug}'
for path in root.rglob('*'):
    assert 'freemius' not in path.name.lower(), str(path)
    if path.suffix not in ('.php', '.js') or any(p.startswith('vendor') for p in path.parts):
        continue
    text = path.read_text()
    assert not re.search(r'fs_dynamic_init\s*\(|@fs_premium_only|Upgrade to unlock|This module requires a %s license|settings\.isPro\b', text), str(path)
    if path.name in ('module.php', 'bridge.php'):
        assert not re.search(r"'type'\s*=>\s*'(pro|business)'|'requires_pro'\s*=>\s*true", text), str(path)
with (root / 'languages/codela-commerce-toolkit-tr_TR.mo').open('rb') as stream:
    tr = gettext.GNUTranslations(stream)
assert tr.gettext('All modules are free') == 'Tüm modüller ücretsiz'
assert tr.gettext('Advanced Checkout') == 'Adım adım ödeme'
assert tr.gettext('All webhook nodes are available.') == 'Tüm webhook düğümleri kullanılabilir.'
print(f'Free edition package checks passed for {version}.')
