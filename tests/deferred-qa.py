#!/usr/bin/env python3
import importlib.util, os, subprocess, tempfile, unittest
from pathlib import Path
import datetime as dt
import io
from contextlib import redirect_stdout
from unittest.mock import patch
spec=importlib.util.spec_from_file_location("qa",Path(__file__).resolve().parents[1]/"scripts/deferred-qa.py")
qa=importlib.util.module_from_spec(spec)
spec.loader.exec_module(qa)
class Policy(unittest.TestCase):
    def test_real_git(self):
        old=os.getcwd()
        with tempfile.TemporaryDirectory() as d:
            os.chdir(d)
            try:
                def git(*args): return subprocess.check_output(["git",*args]).decode().strip()
                def commit():
                    git("add","-A"); git("commit","-qm","fixture"); return git("rev-parse","HEAD")
                git("init","-q"); git("config","user.name","QA"); git("config","user.email","qa@example.invalid")
                p=Path(qa.ROOT+"assets/appearance.css"); p.parent.mkdir(parents=True); p.write_text("body {}")
                php=Path(qa.ROOT+"entry.php"); php.write_text("<?php")
                b=commit(); p.write_text("body {color:red}"); a=commit()
                self.assertTrue(qa.css_only(b,a))
                php.write_text("<?php echo 1;"); m=commit()
                self.assertFalse(qa.css_only(b,m))
                p.unlink(); deleted=commit(); self.assertFalse(qa.css_only(m,deleted))
                self.assertFalse(qa.css_only(b,b))
            finally: os.chdir(old)

    def test_visual_debt_ignores_php_and_deduplicates_css(self):
        def run(sha, hour):
            return {"head_sha": sha, "updated_at": f"2026-12-06T{hour:02}:00:00Z"}
        with patch.object(qa, "css_only", side_effect=lambda b, h: h in ("css", "css2")), patch.object(
            qa, "changes", return_value=[("M", qa.ROOT + "assets/appearance.css")]
        ):
            visual, unknown, files = qa.visual_debt(
                [run("php", 1), run("css", 2), run("php2", 3), run("css", 4), run("css2", 5)], "base"
            )
            self.assertEqual(list(visual), ["css", "css2"])
            self.assertEqual(visual["css"]["updated_at"], "2026-12-06T02:00:00Z")
            self.assertEqual(unknown, {})
            self.assertEqual(files, {qa.ROOT + "assets/appearance.css": 2})

    def test_new_transfer_keeps_batch_waiting_even_with_old_commit(self):
        now = dt.datetime.now(dt.timezone.utc)
        def run(sha, age):
            when = (now - dt.timedelta(hours=age)).isoformat()
            return dict(head_sha=sha, event="push", status="completed", conclusion="success",
                        created_at=when, updated_at=when)
        baseline = dict(run("a" * 40, 60), head_branch="main", event="schedule")
        runs = [run(str(i), 0.1) for i in range(10)] + [run("base", 61)]
        with tempfile.TemporaryDirectory() as tmp, patch.dict(os.environ, {
                  "GITHUB_SHA": "launcher", "QA_SOURCE_SHA": "head", "GITHUB_OUTPUT": tmp + "/output",
                  "GITHUB_STEP_SUMMARY": tmp + "/summary", "FORCE_QA": "false",
              }), patch.object(qa, "audit_history", return_value=[baseline]), patch.object(qa, "runs", return_value=runs), patch.object(
                  qa, "jobs", return_value=[{"name": "QA verified " + "a" * 40, "conclusion": "success"}]
              ), patch.object(qa, "transferred", return_value=True), patch.object(
                  qa, "git", return_value=(now - dt.timedelta(hours=4)).isoformat().encode()
              ), patch.object(qa, "css_only", return_value=True), patch.object(qa, "changes", return_value=[]), redirect_stdout(io.StringIO()):
            qa.status()
            self.assertEqual(Path(tmp + "/output").read_text().splitlines(), ["run_qa=false", "count=10"])

    def test_baseline_requires_matching_successful_full_audit_receipt(self):
        snapshot = "a" * 40
        marker = "b" * 40
        proof = {"name": "audit / QA verified " + snapshot, "conclusion": "success"}
        run = dict(head_sha=marker, head_branch="ci/dot-deferred-qa", event="push",
                   status="completed", conclusion="success")
        run["path"] = ".github/workflows/dot-deferred-qa.yml"
        with patch.object(qa, "jobs", return_value=[proof]), patch.object(qa, "exact_relay_receipt", return_value=True):
            self.assertEqual(qa.verified_baseline([run]), (run, snapshot))
            self.assertEqual(qa.verified_baseline([dict(run, head_branch="main", event="schedule")]),
                             (None, None))
            self.assertEqual(qa.verified_baseline([dict(run, conclusion="failure")]), (None, None))
        with patch.object(qa, "jobs", return_value=[dict(proof, conclusion="skipped")]):
            self.assertEqual(qa.verified_baseline([run]), (None, None))
        with patch.object(qa, "jobs", return_value=[{"name": "audit / validate", "conclusion": "success"}]):
            self.assertEqual(qa.verified_baseline([run]), (None, None))

    def test_actual_caller_history_and_aged_debt_reconciliation(self):
        snapshot, marker = "a" * 40, "b" * 40
        now = dt.datetime(2026, 12, 16, 12, tzinfo=dt.timezone.utc)
        path = ".github/workflows/dot-deferred-qa.yml"
        reply = dict(id=123, path=path, head_sha=marker, head_branch=qa.RELAY_BRANCH,
                     status="completed", conclusion="success", event="push",
                     created_at="2026-12-07T10:00:00Z")
        base_details = dict(reply, actor={"id": qa.OWNER_ID}, head_repository={"full_name": qa.REPO})
        caller_pin = dict(path=f"{qa.REPO}/.github/workflows/deferred-qa.yml@{snapshot}", sha=snapshot)
        mode = "absent"
        def endpoint(url):
            if url.startswith("actions/runs?"):
                self.assertIn("branch=ci%2Fdot-deferred-qa&event=push", url)
                return {"workflow_runs": [] if mode == "absent" else [reply]}
            if url.startswith("actions/workflows/deferred-qa.yml/runs?"):
                self.assertIn("&branch=main", url)
                return {"workflow_runs": []}
            if url == "actions/runs/123":
                self.assertNotEqual(mode, "absent")
                if mode == "wrong sender":
                    return dict(base_details, actor={"id": 99}, referenced_workflows=[caller_pin])
                if mode == "wrong workflow":
                    return dict(base_details, referenced_workflows=[dict(caller_pin, path="different.yml")])
                return dict(base_details, referenced_workflows=[caller_pin])
            self.fail(f"unexpected endpoint: {url}")
        def transfer(sha, ts):
            return dict(head_sha=sha, created_at=ts, updated_at=ts, event="push", status="completed")
        pipeline = [
            transfer("later", "2026-12-07T12:00:00Z"),
            transfer("old1", "2026-12-03T06:00:00Z"),
            transfer("old2", "2026-12-02T06:00:00Z"),
            transfer("baseline deployment", "2026-11-28T05:00:00Z"),
        ]
        real_runs = qa.runs
        def combined_runs(w, *args, **kw):
            return iter(pipeline) if w == qa.DEPLOY else real_runs(w, *args, **kw)
        with tempfile.TemporaryDirectory() as tmp, patch.dict(os.environ, {
                "QA_SOURCE_SHA": snapshot, "GITHUB_OUTPUT": tmp + "/out",
                "GITHUB_STEP_SUMMARY": tmp + "/summary", "FORCE_QA": "false",
            }), patch.object(qa, "api", side_effect=endpoint), patch.object(
                qa, "runs", side_effect=combined_runs
            ), patch.object(qa, "jobs", return_value=[
                {"name": "audit / QA verified " + snapshot, "conclusion": "success"},
            ]), patch.object(qa, "transferred", return_value=True), patch.object(
                qa, "git", return_value=b"2026-12-07T12:00:00Z"
            ), patch.object(qa, "css_only", return_value=True), patch.object(
                qa, "changes", return_value=[("M", qa.ROOT + "assets/appearance.css")]
            ):
            for mode, count in [("absent", 3), ("wrong sender", 3), ("wrong workflow", 3), ("valid", 1)]:
                out = Path(tmp + "/out")
                out.write_text("")
                with self.subTest(mode=mode), redirect_stdout(io.StringIO()):
                    qa.status(now=now)
                self.assertIn(f"count={count}", out.read_text().splitlines())
                summary = Path(tmp + "/summary").read_text().split("## Deferred QA")[-1]
                self.assertIn("- later", summary)
                self.assertEqual("- old1" in summary, mode != "valid")
if __name__=="__main__": unittest.main()
