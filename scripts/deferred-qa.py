#!/usr/bin/env python3
"""Deterministic CSS-only release lane and read-only deferred QA ledger."""
import datetime as dt
from heapq import merge
import json
import os
from pathlib import PurePosixPath
import re
import subprocess
import sys

REPO = os.environ.get("GITHUB_REPOSITORY", "")
THEME = REPO.endswith("/codela-storefront")
AUDIT = "deferred-qa.yml"
RELAY_BRANCH = "ci/dot-deferred-qa"
RELAY_PATHS = {".github/workflows/deferred-qa.yml", ".github/workflows/dot-deferred-qa.yml"}
OWNER_ID = 58561893
# Fixed setup boundary: do not age out unaudited deployments as time moves forward.
INITIAL_CUTOFF = dt.datetime(2026, 11, 29, tzinfo=dt.timezone.utc)
DEPLOY = "deploy.yml" if THEME else "deploy-codela-dev.yml"
ROOT = "theme/codela-storefront/" if THEME else "codela-commerce-toolkit/"
STEP = "Deploy Storefront only" if THEME else "Verify public mapping, then deploy only the authorized Codela directory"
SHA = re.compile("[0-9a-f]{40}")
LIMIT = 10
IDLE = dt.timedelta(hours=1)
MAX_AGE = dt.timedelta(hours=48)

def git(*args):
    return subprocess.check_output(["git", *args])

def api(path):
    return json.loads(subprocess.check_output(["gh", "api", "repos/" + REPO + "/" + path]))

def timestamp(value):
    return dt.datetime.fromisoformat(value.replace("Z", "+00:00"))

def changes(base, head):
    raw = git("diff", "--name-status", "--no-renames", "-z", base, head).split(b"\0")
    if raw[-1] != b"" or len(raw[:-1]) % 2:
        raise ValueError("Invalid diff")
    return [(s.decode(), p.decode()) for s, p in zip(raw[0:-1:2], raw[1:-1:2])]

def css_only(base, head):
    if not all(SHA.fullmatch(x or "") for x in (base, head)):
        return False
    files = changes(base, head)
    files = [(status, path) for status, path in files
             if not (path == "AGENTS.md" or path.startswith("docs/") or path == ".releases/github.json")]
    if not files:
        return False
    for status, path in files:
        if status not in ("A", "M") or not path.startswith(ROOT) or not re.fullmatch(r"[A-Za-z0-9_./-]+", path):
            return False
        if PurePosixPath(path).suffix != ".css" or any(part.startswith(".") for part in PurePosixPath(path).parts):
            return False
        mode = git("ls-tree", head, "--", path).split(b" ", 1)[0]
        if mode != b"100644":
            return False
        # Theme stylesheet begins with the WordPress metadata comment. No header edits in this lane.
        if THEME and path == ROOT + "style.css":
            def header(ref):
                data = git("show", ref + ":" + path)
                m = re.match(rb"\s*/\*.*?\*/", data, re.S)
                return m.group() if m else None
            if status != "M" or not header(base) or header(base) != header(head):
                return False
    return True

def history(endpoint, filters):
    page = 1
    while True:
        result = api(f"{endpoint}?per_page=100&page={page}{filters}")
        batch = result["workflow_runs"]
        yield from batch
        if len(batch) < 100:
            return
        page += 1


def runs(workflow, query="", branch="main"):
    return history(f"actions/workflows/{workflow}/runs", f"&branch={branch}{query}")


def audit_history():
    manual = runs(AUDIT)
    relay = history("actions/runs", "&branch=ci%2Fdot-deferred-qa&event=push")
    return merge(manual, relay, key=lambda run: timestamp(run["created_at"]), reverse=True)


def exact_relay_receipt(run, snapshot):
    if run.get("path") not in RELAY_PATHS:
        return False
    details = api(f"actions/runs/{run['id']}")
    if (details.get("head_branch") != RELAY_BRANCH or details.get("event") != "push"
            or details.get("path") != run["path"]
            or details.get("head_sha") != run.get("head_sha")
            or (details.get("actor") or {}).get("id") != OWNER_ID
            or (details.get("head_repository") or {}).get("full_name") != REPO):
        return False
    # The Actions run belongs to the launcher, whose head is the marker, not audited code.
    pinned = f"{REPO}/.github/workflows/{AUDIT}@{snapshot}"
    return any(ref.get("path") == pinned and ref.get("sha") == snapshot
               for ref in details.get("referenced_workflows") or [])


def jobs(run):
    return api("actions/runs/" + str(run["id"]) + "/attempts/" + str(run["run_attempt"]) + "/jobs?per_page=100")["jobs"]

def transferred(run):
    if run["event"] not in ("push", "workflow_dispatch") or run["status"] != "completed":
        return False
    for job in jobs(run):
        if job["name"] == "deploy" and job["conclusion"] == "success":
            return any(s["name"] == STEP and s["conclusion"] == "success" for s in job.get("steps", []))
    return False

def last_deployed():
    for run in runs(DEPLOY):
        if transferred(run):
            return run["head_sha"]
    return ""

def output(name, value):
    with open(os.environ["GITHUB_OUTPUT"], "a") as f:
        print(name + "=" + str(value).lower(), file=f)

def visual_debt(deployments, predecessor):
    """Count each successful CSS SHA once, in actual transfer order."""
    visual, unknown, per_file = {}, {}, {}
    previous = predecessor
    for run in sorted(deployments, key=lambda r: timestamp(r["updated_at"])):
        sha = run["head_sha"]
        if sha == previous:
            continue
        try:
            if not previous:
                unknown.setdefault(sha, run)
            elif sha not in visual and css_only(previous, sha):
                paths = [path for _, path in changes(previous, sha) if path.startswith(ROOT)]
                visual[sha] = run
                unknown.pop(sha, None)
                for path in paths:
                    per_file[path] = per_file.get(path, 0) + 1
        except (subprocess.CalledProcessError, ValueError):
            # No trustworthy comparison: do not count it as CSS, but do not lose QA debt.
            unknown.setdefault(sha, run)
        previous = sha
    return visual, unknown, per_file


def verified_baseline(run_history):
    for run in run_history:
        branch = run.get("head_branch")
        event = run.get("event")
        if not ((branch == "main" and event in ("schedule", "workflow_dispatch"))
                or (branch == RELAY_BRANCH and event == "push")):
            continue
        if run["status"] != "completed" or run["conclusion"] != "success":
            continue
        if branch == RELAY_BRANCH and run.get("path") not in RELAY_PATHS:
            continue
        for job in jobs(run):
            match = re.fullmatch(r"(?:audit / )?QA verified ([0-9a-f]{40})", job["name"])
            if job["conclusion"] == "success" and match:
                snapshot = match.group(1)
                if branch == "main" and snapshot != run["head_sha"]:
                    continue
                if branch == RELAY_BRANCH and not exact_relay_receipt(run, snapshot):
                    continue
                return run, snapshot
    return None, None


def status(now=None):
    now = now or dt.datetime.now(dt.timezone.utc)
    baseline, baseline_sha = verified_baseline(audit_history())
    cutoff = max(INITIAL_CUTOFF, timestamp(baseline["created_at"])) if baseline else INITIAL_CUTOFF
    deployments = []
    predecessor = None
    active = False
    for run in runs(DEPLOY):
        if run["event"] not in ("push", "workflow_dispatch"):
            continue
        if run["status"] != "completed":
            active = True
            continue
        if timestamp(run["updated_at"]) <= cutoff:
            # Runs are ordered by creation, not completion; keep scanning the cutoff day.
            if predecessor is None and transferred(run):
                predecessor = run["head_sha"]
            if timestamp(run["created_at"]) < cutoff - dt.timedelta(days=7):
                break
            continue
        if transferred(run):
            deployments.append(run)
    unique, unknown, per_file = visual_debt(deployments, predecessor)
    count = len(unique)
    head = os.environ.get("QA_SOURCE_SHA") or os.environ["GITHUB_SHA"]
    commit_at = timestamp(git("show", "-s", "--format=%cI", head).decode().strip())
    last_transfer = max((timestamp(r["updated_at"]) for r in deployments), default=commit_at)
    last_activity = max(commit_at, last_transfer)
    debt = list(unique.values()) + list(unknown.values())
    oldest = min((timestamp(r["updated_at"]) for r in debt), default=now)
    overdue = bool(debt and now - oldest >= MAX_AGE)
    due = bool(debt and (count >= LIMIT or overdue or baseline is None))
    idle = not active and now - last_activity >= IDLE
    force = os.environ.get("FORCE_QA") == "true"
    output("run_qa", (force or due) and idle)
    output("count", count)
    print(json.dumps({"last_qa": baseline_sha, "pending_deployments": count,
                      "due": due, "idle": idle, "active_deployment": active, "snapshot": head, "overdue": overdue, "unclassified_deployments": len(unknown), "file_changes": per_file}, indent=2))
    with open(os.environ["GITHUB_STEP_SUMMARY"], "a") as f:
        print("## Deferred QA\n\nPending successful distinct CSS deployments: **%d / %d**\n\nDue: %s; idle: %s; snapshot: %s" % (count, LIMIT, due, idle, head), file=f)
        print("\nUnknown deployment diffs: **%d** (retain for full audit)." % len(unknown), file=f)
        print("\nCSS deployments since audit started (newer changes remain pending):", file=f)
        for sha in unique:
            print("- " + sha, file=f)
        print("\n### Per-file deployment count", file=f)
        for path, n in sorted(per_file.items()):
            print("- %s: %d" % (path, n), file=f)

def main():
    command = sys.argv[1]
    if command == "status":
        status()
    elif command == "visual":
        try:
            base = sys.argv[2]
            head = sys.argv[3]
            if base == "production":
                base = last_deployed()
                if not SHA.fullmatch(base):
                    output("visual", False)
                    return
                if subprocess.call(["git", "cat-file", "-e", base + "^{commit}"], stderr=subprocess.DEVNULL):
                    git("fetch", "--no-tags", "--depth=1", "origin", base)
                if subprocess.call(["git", "merge-base", "--is-ancestor", base, head]):
                    # Full history is checked out for the production comparison.
                    output("visual", False)
                    return
            output("visual", css_only(base, head))
        except (ValueError, subprocess.CalledProcessError, UnicodeError, OSError, KeyError):
            output("visual", False)
    else:
        raise SystemExit("Unknown command")

if __name__ == "__main__":
    main()
