"""Redact an ephemeral value before process output reaches a log or console."""
import os
import sys

REPLACEMENT = b'[redacted ephemeral fixture credential]'


def redact_stream(source, destination, protected: bytes, chunk_size: int = 4096):
    if not protected or chunk_size < 1:
        raise ValueError('Missing stream protection.')
    pending = b''
    while True:
        chunk = source.read(chunk_size)
        if not chunk:
            destination.write(pending.replace(protected, REPLACEMENT))
            destination.flush()
            return
        pending += chunk
        # Resolve complete matches first, then retain enough raw suffix to
        # recognize a protected value split across arbitrary read boundaries.
        while protected in pending:
            before, _, pending = pending.partition(protected)
            destination.write(before + REPLACEMENT)
        keep = len(protected) - 1
        if len(pending) > keep:
            emit = len(pending) - keep
            destination.write(pending[:emit])
            pending = pending[emit:]
        destination.flush()


if __name__ == '__main__':
    try:
        value = os.environ.get('SF_STREAM_REDACTION_PASSWORD', '')
        if not value:
            raise ValueError('Missing stream protection.')
        redact_stream(sys.stdin.buffer, sys.stdout.buffer, value.encode('utf-8'))
    except Exception:
        print('Protected process-output filter failed; raw output was not forwarded.', file=sys.stderr)
        sys.exit(2)
