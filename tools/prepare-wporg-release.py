#!/usr/bin/env python3
"""Resolve an explicit release request without publishing or reading secrets."""
import json
import os
from pathlib import Path
import re
import subprocess

def git(*args):
    return subprocess.check_output(["git", *args], text=True).strip()

def resolve(event, ref, manual_version="", manual_confirm=""):
    if ref != "refs/heads/main":
        raise ValueError("Releases must be requested from main.")
    head = git("rev-parse", "HEAD")
    if event == "push":
        request = json.loads(Path(".releases/wordpress-org.json").read_text())
        version = request.get("version", "")
        confirm = request.get("confirm", "")
        source = request.get("source_sha", "")
        if not isinstance(request.get("request_id"), str) or not request["request_id"].strip():
            raise ValueError("A non-empty release request_id is required.")
    elif event == "workflow_dispatch":
        version, confirm, source = manual_version.strip(), manual_confirm.strip(), head
    else:
        raise ValueError("Unsupported release event.")
    if confirm != "PUBLISH":
        raise ValueError("Explicit PUBLISH confirmation is required.")
    if not isinstance(version, str) or not re.fullmatch(r"[0-9]+\.[0-9]+\.[0-9]+", version):
        raise ValueError("Release version must use major.minor.patch.")
    if not isinstance(source, str) or not re.fullmatch(r"[0-9a-f]{40}", source):
        raise ValueError("Release source must be a full commit SHA.")
    subprocess.run(["git", "merge-base", "--is-ancestor", source, head], check=True)
    if git("rev-parse", source + ":codela-commerce-toolkit") != git("rev-parse", head + ":codela-commerce-toolkit"):
        raise ValueError("Plugin source changed since the approved release commit.")
    main = git("show", source + ":codela-commerce-toolkit/codela-commerce-toolkit.php")
    readme = git("show", source + ":codela-commerce-toolkit/readme.txt")
    if not re.search(r"^ \* Version:\s*" + re.escape(version) + r"\s*$", main, re.M):
        raise ValueError("Plugin header version does not match the release request.")
    if not re.search(r"^Stable tag:\s*" + re.escape(version) + r"\s*$", readme, re.M):
        raise ValueError("Readme Stable tag does not match the release request.")
    return version, source

if __name__ == "__main__":
    try:
        version, source = resolve(os.environ["GITHUB_EVENT_NAME"], os.environ["GITHUB_REF"],
                                  os.environ.get("MANUAL_VERSION", ""), os.environ.get("MANUAL_CONFIRM", ""))
        with open(os.environ["GITHUB_OUTPUT"], "a") as output:
            output.write("version=" + version + "\nsource_sha=" + source + "\n")
        print("Validated explicit release request: " + version + " from " + source)
    except (ValueError, KeyError, OSError, subprocess.CalledProcessError) as exc:
        raise SystemExit("Release request rejected: " + str(exc))
