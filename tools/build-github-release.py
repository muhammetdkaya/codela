#!/usr/bin/env python3
"""Build a deterministic WordPress ZIP from one explicit Git commit."""
import hashlib
import io
import json
from pathlib import Path, PurePosixPath
import re
import subprocess
import tarfile
import zipfile

def git(*args):
    return subprocess.check_output(["git", *args])

def build():
    manifest = json.loads(Path(".releases/github.json").read_text())
    version, source = manifest["version"], manifest["source_sha"]
    if not re.fullmatch(r"[0-9]+\.[0-9]+\.[0-9]+", version):
        raise ValueError("Invalid version")
    if not re.fullmatch(r"[a-f0-9]{40}", source):
        raise ValueError("Expected a full source commit SHA")
    notes = manifest["notes"]
    if not isinstance(notes, list) or not all(isinstance(n, str) for n in notes):
        raise ValueError("Release notes must be strings")
    subprocess.run(["git", "merge-base", "--is-ancestor", source, "HEAD"], check=True)
    # The validation job must exercise the same runtime and tests being packaged.
    subprocess.run(["git", "diff", "--exit-code", source, "HEAD", "--",
                    "codela-commerce-toolkit", "tools/test-theme-support.php"], check=True)
    root = "codela-commerce-toolkit"
    payload = git("archive", "--format=tar", source, root)
    files = {}
    with tarfile.open(fileobj=io.BytesIO(payload)) as archive:
        for member in archive.getmembers():
            if member.isdir():
                continue
            path = PurePosixPath(member.name)
            if not member.isfile() or path.is_absolute() or ".." in path.parts or path.parts[0] != root:
                raise ValueError("Unsafe package member: " + member.name)
            if len(path.parts) >= 3 and path.parts[1] == 'modules' and path.parts[2] in ('customer-acquisition', 'merkez'):
                raise ValueError("Private module found in public source; release blocked")
            files[member.name] = archive.extractfile(member).read()
    header = files[root + "/" + root + ".php"].decode()
    readme = files[root + "/readme.txt"].decode()
    if not re.search(r"(?m)^ \* Version:\s+" + re.escape(version) + r"\s*$", header):
        raise ValueError("Plugin header version mismatch")
    if "define( 'CODELA_VERSION', '" + version + "' )" not in header:
        raise ValueError("Runtime version mismatch")
    if not re.search(r"(?m)^Stable tag:\s*" + re.escape(version) + r"\s*$", readme):
        raise ValueError("Readme version mismatch")
    out = Path("dist")
    out.mkdir(exist_ok=True)
    package = out / (root + "-" + version + ".zip")
    with zipfile.ZipFile(package, "w", compression=zipfile.ZIP_DEFLATED, compresslevel=9) as result:
        for name, data in sorted(files.items()):
            info = zipfile.ZipInfo(name, (2026, 1, 1, 0, 0, 0))
            info.compress_type = zipfile.ZIP_DEFLATED
            info.create_system = 3
            info.external_attr = 0o100644 << 16
            result.writestr(info, data)
    with zipfile.ZipFile(package) as result:
        if result.testzip() is not None or len(result.namelist()) != len(files):
            raise ValueError("ZIP verification failed")
    digest = hashlib.sha256(package.read_bytes()).hexdigest()
    package.with_suffix(".zip.sha256").write_text(digest + "  " + package.name + "\n")
    (out / "release-notes.md").write_text(
        "\n".join("- " + note for note in notes) +
        "\n\nSource: `" + source + "`\n\nSHA256: `" + digest + "`\n" +
        "\nWordPress.org ve FTP yayını yapılmaz.\n"
    )
    print(json.dumps({"version": version, "source_sha": source, "files": len(files),
                      "bytes": package.stat().st_size, "sha256": digest}))

if __name__ == "__main__":
    build()
