#!/usr/bin/env python3
import importlib.util, os, subprocess, tempfile, unittest
from pathlib import Path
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
if __name__=="__main__": unittest.main()
