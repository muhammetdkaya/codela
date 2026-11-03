import importlib.util
from pathlib import Path
import tempfile
import sys

sys.dont_write_bytecode = True

spec = importlib.util.spec_from_file_location('report_export', Path(__file__).with_name('export-reports.py'))
module = importlib.util.module_from_spec(spec)
spec.loader.exec_module(module)
marker = 'UNIT-ONLY-REDACTION-MARKER'
other_marker = 'SECOND-UNIT-ONLY-REDACTION-MARKER'
with tempfile.TemporaryDirectory() as directory:
    root = Path(directory); raw = root / 'raw'; out = root / 'out'; raw.mkdir()
    (raw / 'layout.log').write_text('Diagnostic: ' + marker + ' ' + other_marker)
    (raw / 'result.json').write_text('{"status":"pass"}')
    assert module.export_reports(raw, out, [other_marker, marker]) == 2
    assert marker not in (out / 'layout.log').read_text()
    assert other_marker not in (out / 'layout.log').read_text()
    assert '[redacted ephemeral fixture credential]' in (out / 'layout.log').read_text()
    (raw / 'failure.png').write_bytes(b'\x89PNG' + marker.encode())
    blocked = root / 'blocked'
    try:
        module.export_reports(raw, blocked, [marker])
        raise AssertionError('Protected bytes must block the entire export')
    except RuntimeError:
        assert not list(blocked.iterdir())
    (raw / 'failure.png').unlink()
    (raw / 'layout-login-state.json').write_text('{}')
    try:
        module.export_reports(raw, blocked, [])
        raise AssertionError('Credential state must never be exported')
    except RuntimeError:
        pass
print('Report export tests passed: text redaction, binary fail-closed, and credential-state exclusion.')
