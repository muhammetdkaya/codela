"""Run the real generated PHP copier against isolated on-disk releases."""
import hashlib
import importlib.util
import json
import os
from pathlib import Path
import subprocess
import tempfile
import time
import unittest

spec = importlib.util.spec_from_file_location('deploy', Path(__file__).with_name('deploy-codela-dev.py'))
deploy = importlib.util.module_from_spec(spec)
spec.loader.exec_module(deploy)
BASE, SHA = 'b' * 40, 'a' * 40
TOKEN = 'test-only-token'


class CopierTests(unittest.TestCase):
    def setUp(self):
        self.temp = tempfile.TemporaryDirectory()
        self.addCleanup(self.temp.cleanup)
        self.root = Path(self.temp.name)
        self.base = self.root / 'releases' / BASE
        self.target = self.root / 'releases' / SHA
        self.base.mkdir(parents=True)
        self.target.mkdir(parents=True)
        self.bootstrap = self.root / deploy.MAIN
        self.bootstrap.write_bytes(b'current bootstrap')
        self.files = {deploy.MAIN: b'<?php // package', 'core/class-codela.php': b'unchanged core',
                      'admin/new.js': b'new javascript'}
        for path, data in self.files.items():
            dest = self.target / path if path == 'admin/new.js' else self.base / path
            dest.parent.mkdir(parents=True, exist_ok=True)
            dest.write_bytes(data)
        (self.base / 'removed.txt').write_bytes(b'old only')
        self.record = {'commit': SHA, 'site': deploy.SITE,
                       'files': {p: hashlib.sha256(b).hexdigest() for p, b in self.files.items()}}
        self.plan = {'commit': SHA, 'base': BASE, 'reuse': [deploy.MAIN, 'core/class-codela.php'],
                     'token_sha256': hashlib.sha256(TOKEN.encode()).hexdigest(),
                     'bootstrap_sha256': hashlib.sha256(self.bootstrap.read_bytes()).hexdigest(),
                     'expires': int(time.time()) + 60}

    def run_copier(self, token=TOKEN, method='POST'):
        manifest = json.dumps(self.record).encode()
        (self.target / 'deployment-manifest.json').write_bytes(manifest)
        self.plan['manifest_sha256'] = hashlib.sha256(manifest).hexdigest()
        helper = self.target / 'codela-deploy-materialize.php'
        helper.write_bytes(deploy.materializer(self.plan))
        code = '$_SERVER["REQUEST_METHOD"]=$argv[1];$_SERVER["HTTP_X_CODELA_DEPLOY_TOKEN"]=$argv[2];require $argv[3];'
        result = subprocess.run([os.environ.get('PHP_BIN', 'php'), '-r', code, method, token, str(helper)],
                                capture_output=True, text=True, check=True)
        self.assertEqual(result.stderr, '')
        return json.loads(result.stdout) if result.stdout else None

    def assert_rejected(self):
        self.assertEqual(self.run_copier(), {'error': 'release verification failed'})
        self.assertEqual(self.bootstrap.read_bytes(), b'current bootstrap')

    def test_real_copy_verifies_all_files_and_consumes_helper(self):
        self.assertEqual(self.run_copier(), {'commit': SHA, 'verified': 3, 'reused': 2})
        self.assertFalse((self.target / 'codela-deploy-materialize.php').exists())
        self.assertFalse((self.target / 'removed.txt').exists())
        for path, data in self.files.items():
            self.assertEqual((self.target / path).read_bytes(), data)
        # Independent copies preserve old releases even if a new file changes.
        (self.target / 'core/class-codela.php').write_bytes(b'changed later')
        self.assertEqual((self.base / 'core/class-codela.php').read_bytes(), b'unchanged core')

    def test_wrong_token_does_not_copy_or_consume(self):
        self.assertIsNone(self.run_copier(token='wrong'))
        self.assertTrue((self.target / 'codela-deploy-materialize.php').exists())
        self.assertFalse((self.target / deploy.MAIN).exists())

    def test_get_does_not_copy(self):
        self.assertIsNone(self.run_copier(method='GET'))
        self.assertFalse((self.target / deploy.MAIN).exists())

    def test_expired_token_does_not_copy(self):
        self.plan['expires'] = int(time.time()) - 1
        self.assertIsNone(self.run_copier())
        self.assertFalse((self.target / deploy.MAIN).exists())

    def test_bootstrap_race_rejected(self):
        self.plan['bootstrap_sha256'] = '0' * 64
        self.assert_rejected()

    def test_corrupt_base_rejected(self):
        (self.base / 'core/class-codela.php').write_bytes(b'corrupt')
        self.assert_rejected()

    def test_corrupt_uploaded_asset_rejected(self):
        (self.target / 'admin/new.js').write_bytes(b'corrupt')
        self.assert_rejected()

    def test_traversal_manifest_rejected_before_copy(self):
        self.record['files']['../escape.txt'] = '0' * 64
        self.assert_rejected()
        self.assertFalse((self.target / deploy.MAIN).exists())

    def test_symlink_source_file_rejected(self):
        path = self.base / 'core/class-codela.php'
        path.unlink()
        path.symlink_to(self.target / 'admin/new.js')
        self.assert_rejected()

    def test_symlink_source_directory_rejected(self):
        path = self.base / 'core'
        (path / 'class-codela.php').unlink()
        path.rmdir()
        path.symlink_to(self.target / 'admin', target_is_directory=True)
        self.assert_rejected()

    def test_symlink_target_directory_rejected(self):
        (self.target / 'core').symlink_to(self.base / 'core', target_is_directory=True)
        self.assert_rejected()

    def test_missing_reuse_entry_rejected(self):
        self.plan['reuse'].append('not-in-package.php')
        self.assert_rejected()


if __name__ == '__main__':
    unittest.main()
