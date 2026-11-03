import importlib.util
import io
import os
from pathlib import Path
import shlex
import subprocess
import sys

sys.dont_write_bytecode = True
script = Path(__file__).with_name('redact-stream.py')
spec = importlib.util.spec_from_file_location('stream_redactor', script)
module = importlib.util.module_from_spec(spec)
spec.loader.exec_module(module)
# Test-only markers, not account credentials.
marker = 'UNIT-ONLY-STREAM-REDACTION-MARKER'
raw = ('prefix ' + marker + ' middle ' + marker + ' suffix').encode()
expected = raw.replace(marker.encode(), module.REPLACEMENT)
for size in range(1, len(marker) * 2 + 1):
    output = io.BytesIO()
    module.redact_stream(io.BytesIO(raw), output, marker.encode(), chunk_size=size)
    assert output.getvalue() == expected, 'Chunk boundary must not leak protected bytes'
try:
    output = io.BytesIO()
    module.redact_stream(io.BytesIO(raw), output, b'')
    raise AssertionError('Missing protection must fail closed')
except ValueError:
    assert output.getvalue() == b''

producer = "import os; v=os.environ['PRODUCER_TEST_TEXT'].encode(); os.write(1,b'out '+v[:7]); os.write(1,v[7:]+b'\\n'); os.write(2,b'err '+v[:11]); os.write(2,v[11:]+b'\\n'); raise SystemExit(19)"
environment = dict(os.environ, PRODUCER_TEST_TEXT=marker, SF_STREAM_REDACTION_PASSWORD=marker)
command = shlex.join([sys.executable, '-c', producer]) + ' 2>&1 | ' + shlex.join([sys.executable, str(script)])
result = subprocess.run(['bash', '-o', 'pipefail', '-c', command], env=environment, capture_output=True)
assert result.returncode == 19, 'Producer failure must survive a successful filter'
assert marker.encode() not in result.stdout + result.stderr
assert result.stdout.count(module.REPLACEMENT) == 2, 'Both stdout and stderr must be filtered'
missing = subprocess.run([sys.executable, str(script)], input=raw, env={k:v for k,v in environment.items() if k != 'SF_STREAM_REDACTION_PASSWORD'}, capture_output=True)
assert missing.returncode == 2 and missing.stdout == b'', 'Unconfigured filter must not forward raw bytes'
assert marker.encode() not in missing.stderr
failed_filter = subprocess.run(['bash', '-o', 'pipefail', '-c', command], env={k:v for k,v in environment.items() if k != 'SF_STREAM_REDACTION_PASSWORD'}, capture_output=True)
assert failed_filter.returncode == 2, 'Filter failure must fail the entire pipeline'
assert failed_filter.stdout == b'' and marker.encode() not in failed_filter.stderr
print('Stream redaction tests passed: split chunks, stdout/stderr, producer status and fail-closed configuration.')
