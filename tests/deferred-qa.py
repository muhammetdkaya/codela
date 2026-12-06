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
              }), patch.object(qa, "runs", side_effect=lambda w, **kwargs: [baseline] if w == "deferred-qa.yml" else runs), patch.object(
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
        with patch.object(qa, "jobs", return_value=[proof]):
            self.assertEqual(qa.verified_baseline([run]), (run, snapshot))
            self.assertEqual(qa.verified_baseline([dict(run, head_branch="main", event="schedule")]),
                             (None, None))
            self.assertEqual(qa.verified_baseline([dict(run, conclusion="failure")]), (None, None))
        with patch.object(qa, "jobs", return_value=[dict(proof, conclusion="skipped")]):
            self.assertEqual(qa.verified_baseline([run]), (None, None))
        with patch.object(qa, "jobs", return_value=[{"name": "audit / validate", "conclusion": "success"}]):
            self.assertEqual(qa.verified_baseline([run]), (None, None))

if __name__=="__main__": unittest.main()
