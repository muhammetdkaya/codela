#!/usr/bin/env python3
"""Build a deterministic, source-verified manual plugin ZIP; never deploy."""
import argparse
import hashlib
import json
import re
import stat
import subprocess
import zipfile
from pathlib import Path

ROOT = "codela-commerce-toolkit/"

def git(*args):
    return subprocess.check_output(["git", *args])

def build(source, version, out):
    if not re.fullmatch(r"[0-9a-f]{40}", source):
        raise SystemExit("Full source commit SHA required")
    if not re.fullmatch(r"[0-9]+\.[0-9]+\.[0-9]+", version):
        raise SystemExit("Invalid release version")
    if git("rev-parse", "HEAD").decode().strip() != source:
        raise SystemExit("Checkout does not match approved source")
    if git("cat-file", "-t", source).decode().strip() != "commit":
        raise SystemExit("Source must be a commit")
    base = Path.cwd().resolve()
    entries = []
    for row in git("ls-tree", "-rz", source, "--", ROOT).split(b"\0"):
        if not row:
            continue
        metadata, raw_path = row.split(b"\t", 1)
        mode, kind, oid = metadata.decode().split()
        path = raw_path.decode("utf-8")
        if kind != "blob" or mode not in ("100644", "100755"):
            raise SystemExit("Only regular plugin files may be packaged: " + path)
        if not path.startswith(ROOT) or ".." in Path(path).parts or "\\" in path:
            raise SystemExit("Unsafe package path")
        file = base / path
        if not file.is_file() or file.is_symlink() or not file.resolve().is_relative_to(base):
            raise SystemExit("Unsafe source file: " + path)
        content = file.read_bytes()
        blob = hashlib.sha1(b"blob " + str(len(content)).encode() + b"\0" + content).hexdigest()
        if blob != oid:
            raise SystemExit("Checkout differs from approved Git blob: " + path)
        entries.append((path, mode, oid, content))
    if not entries:
        raise SystemExit("Empty plugin source")
    content_map = {p: data for p, _, _, data in entries}
    main = content_map[ROOT + "codela-commerce-toolkit.php"].decode("utf-8")
    readme = content_map[ROOT + "readme.txt"].decode("utf-8")
    v = re.escape(version)
    checks = [
        re.search(r"^ \* Version:\s+" + v + r"\s*$", main, re.M),
        re.search(r"define\( 'CODELA_VERSION', '" + v + r"' \);", main),
        re.search(r"^Stable tag:\s+" + v + r"\s*$", readme, re.M),
    ]
    if not all(checks):
        raise SystemExit("Header, CODELA_VERSION and readme version must agree")
    out = Path(out)
    out.mkdir(parents=True, exist_ok=True)
    target = out / ("codela-commerce-toolkit-" + version + ".zip")
    manifest_path = out / ("codela-commerce-toolkit-" + version + ".manifest.json")
    if target.exists() or manifest_path.exists():
        raise SystemExit("Refusing to overwrite an existing package")
    with zipfile.ZipFile(target, "w", compression=zipfile.ZIP_DEFLATED, compresslevel=9) as archive:
        for path, mode, _, content in sorted(entries):
            info = zipfile.ZipInfo(path, (2000, 1, 1, 0, 0, 0))
            info.create_system = 3
            info.external_attr = (stat.S_IFREG | int(mode, 8)) << 16
            info.compress_type = zipfile.ZIP_DEFLATED
            archive.writestr(info, content, compress_type=zipfile.ZIP_DEFLATED, compresslevel=9)
    with zipfile.ZipFile(target) as archive:
        if archive.testzip() is not None:
            raise SystemExit("ZIP CRC validation failed")
        if archive.namelist() != sorted(content_map):
            raise SystemExit("ZIP inventory differs from approved source")
        for path, content in content_map.items():
            if archive.read(path) != content:
                raise SystemExit("ZIP content mismatch: " + path)
    package = target.read_bytes()
    manifest = {
        "version": version, "source_sha": source, "file_count": len(entries),
        "package": target.name, "size_bytes": len(package),
        "sha256": hashlib.sha256(package).hexdigest(),
        "files": [{"path": p, "git_blob": oid, "sha256": hashlib.sha256(data).hexdigest()} for p, _, oid, data in sorted(entries)],
    }
    manifest_path.write_text(json.dumps(manifest, indent=2, ensure_ascii=False) + "\n")
    print(json.dumps({k: v for k, v in manifest.items() if k != "files"}))
    return target

if __name__ == "__main__":
    parser = argparse.ArgumentParser()
    parser.add_argument("--source", required=True)
    parser.add_argument("--version", required=True)
    parser.add_argument("--out", required=True)
    args = parser.parse_args()
    build(args.source, args.version, args.out)
