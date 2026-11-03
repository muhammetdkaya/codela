"""Export sanitized test artifacts from tmpfs, never credential state or inputs."""
from pathlib import Path
import os
import sys

TEXT_EXTENSIONS = {'.json', '.log', '.txt', '.html', '.sha256'}
ALLOWED_EXTENSIONS = TEXT_EXTENSIONS | {'.png'}


def export_reports(source: Path, target: Path, protected_values: list[str]) -> int:
    protected = [value.encode('utf-8') for value in protected_values if value]
    target.mkdir(parents=True, exist_ok=True)
    pending = []
    for path in sorted(source.rglob('*')):
        if path.is_symlink():
            raise RuntimeError('Symlink artifacts are not allowed.')
        if not path.is_file():
            continue
        relative = path.relative_to(source)
        if path.suffix not in ALLOWED_EXTENSIONS or 'login-state' in path.name:
            raise RuntimeError('Unexpected artifact type; nothing was exported.')
        content = path.read_bytes()
        if path.suffix in TEXT_EXTENSIONS:
            content.decode('utf-8')  # Fail closed on binary content in a text artifact.
            for value in protected:
                content = content.replace(value, b'[redacted ephemeral fixture credential]')
        if any(value in content for value in protected):
            raise RuntimeError('An artifact contains protected fixture data; nothing was exported.')
        pending.append((relative, content))
    for relative, content in pending:
        destination = target / relative
        destination.parent.mkdir(parents=True, exist_ok=True)
        destination.write_bytes(content)
    return len(pending)


if __name__ == '__main__':
    try:
        count = export_reports(Path('/work/reports'), Path('/reports'), [
            os.environ.get('SF_REPORT_REDACTION_PASSWORD', ''),
            os.environ.get('SF_REPORT_REDACTION_ADMIN_PASSWORD', ''),
        ])
        print(f'Exported {count} sanitized private test artifacts.')
    except Exception:
        print('Private artifact validation failed; raw tmpfs reports were not exported.', file=sys.stderr)
        sys.exit(1)
