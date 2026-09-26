"""Offline deployment safety tests: no network and no credentials required."""
import importlib.util
import io
import os
from pathlib import Path
import tempfile
import unittest
from unittest.mock import patch

spec = importlib.util.spec_from_file_location('deploy', Path(__file__).with_name('deploy-codela-dev.py'))
deploy = importlib.util.module_from_spec(spec)
spec.loader.exec_module(deploy)
SHA = 'a' * 40
OLD = b'<?php /** Plugin Name: Codela Commerce Toolkit */ // old'


class FTP:
    def __init__(self, files=None):
        self.files = dict(files or {})
        self.events = []

    def connect(self, *args): pass
    def auth(self): pass
    def login(self, *args): pass
    def prot_p(self): pass
    def set_pasv(self, *args): pass
    def close(self): pass
    def pwd(self): return '/'
    def mlsd(self): return [(p.lstrip('/'), {'type': 'file'}) for p in self.files]
    def mkd(self, path): self.events.append(('mkdir', path))
    def storbinary(self, command, stream):
        path = command[5:]
        self.files[path] = stream.read()
        self.events.append(('put', path))
    def retrbinary(self, command, callback): callback(self.files[command[5:]])
    def delete(self, path):
        del self.files[path]
        self.events.append(('delete', path))
    def rename(self, source, target):
        self.files[target] = self.files.pop(source)
        self.events.append(('rename', target))


class DeploymentTests(unittest.TestCase):
    def execute(self, ftp, failure=None):
        def http(url):
            if 'codela-deploy-probe-' in url:
                if failure == 'mapping': return b'wrong site'
                return ftp.files['/' + url.split('/')[-1].split('?')[0]]
            if 'deployment-manifest.json' in url:
                return ftp.files['/releases/' + SHA + '/deployment-manifest.json']
            if failure == 'health': raise RuntimeError('health failed')
            return b'{"namespaces":["wp/v2"]}'
        tracked = b'codela-commerce-toolkit/codela-commerce-toolkit.php\0codela-commerce-toolkit/core/class-codela.php\0'
        with tempfile.TemporaryDirectory() as temp, \
                patch.dict(os.environ, {'GITHUB_SHA': SHA, 'FTP_USERNAME': 'test', 'FTP_PASSWORD': 'test', 'RUNNER_TEMP': temp}), \
                patch.object(deploy.ftplib, 'FTP_TLS', return_value=ftp), \
                patch.object(deploy.subprocess, 'check_output', return_value=tracked), \
                patch.object(deploy.subprocess, 'run'), \
                patch.object(deploy, 'read_url', side_effect=http), \
                patch('sys.stdout', new_callable=io.StringIO), patch('sys.stderr', new_callable=io.StringIO):
            return deploy.main()

    def test_wrong_root_never_written(self):
        ftp = FTP({'/wp-config.php': b'private'})
        self.assertEqual(self.execute(ftp), 1)
        self.assertEqual(ftp.events, [])

    def test_mapping_failure_cleans_only_probe(self):
        ftp = FTP()
        self.assertEqual(self.execute(ftp, 'mapping'), 1)
        self.assertEqual(ftp.files, {})
        self.assertFalse(any(e[0] == 'rename' for e in ftp.events))

    def test_success_switches_after_manifest(self):
        ftp = FTP({'/' + deploy.MAIN: OLD})
        self.assertEqual(self.execute(ftp), 0)
        self.assertIn(SHA.encode(), ftp.files['/' + deploy.MAIN])
        self.assertLess(ftp.events.index(('put', '/releases/' + SHA + '/deployment-manifest.json')), ftp.events.index(('rename', '/' + deploy.MAIN)))

    def test_health_failure_restores_previous_entry(self):
        ftp = FTP({'/' + deploy.MAIN: OLD})
        self.assertEqual(self.execute(ftp, 'health'), 1)
        self.assertEqual(ftp.files['/' + deploy.MAIN], OLD)

    def test_first_install_health_failure_removes_only_entry(self):
        ftp = FTP()
        self.assertEqual(self.execute(ftp, 'health'), 1)
        self.assertNotIn('/' + deploy.MAIN, ftp.files)
        self.assertIn('/releases/' + SHA + '/' + deploy.MAIN, ftp.files)


if __name__ == '__main__':
    unittest.main()
