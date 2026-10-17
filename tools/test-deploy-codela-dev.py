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
PARENT = 'b' * 40
BASE = 'c' * 40
CSS = 'admin/assets/admin.css'
OLD_CSS = b'.codela { color: red; }'
NEW_CSS = b'.codela { color: green; }'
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
    def mlsd(self, *args): return [(p.lstrip('/'), {'type': 'file'}) for p in self.files] if not args else []
    def cwd(self, *args): pass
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
    def execute(self, ftp, failure=None, css=False, no_change=False):
        def http(url):
            if 'codela-deploy-probe-' in url:
                if failure == 'mapping': return b'wrong site'
                return ftp.files['/' + url.split('/')[-1].split('?')[0]]
            if 'deployment-manifest.json' in url:
                return ftp.files['/' + url.split('codela-commerce-toolkit/', 1)[1].split('?')[0]]
            if failure == 'health': raise RuntimeError('health failed')
            return b'{"namespaces":["wp/v2"]}'
        tracked = b'codela-commerce-toolkit/codela-commerce-toolkit.php\0codela-commerce-toolkit/core/class-codela.php\0'
        if css:
            tracked += ('codela-commerce-toolkit/' + CSS + '\0').encode()
        def git_output(command):
            if command[1] == 'ls-files': return tracked
            if command[1] == 'rev-parse': return PARENT.encode()
            if command[1] == 'show': return OLD_CSS
            if command[1] == 'diff':
                return (('codela-commerce-toolkit/' + CSS + '\0').encode() if css else
                        b'' if no_change else b'codela-commerce-toolkit/core/class-codela.php\0')
            raise AssertionError(command)
        with tempfile.TemporaryDirectory() as temp, \
                patch.dict(os.environ, {'GITHUB_SHA': SHA, 'FTP_USERNAME': 'test', 'FTP_PASSWORD': 'test', 'RUNNER_TEMP': temp}), \
                patch.object(deploy.ftplib, 'FTP_TLS', return_value=ftp), \
                patch.object(deploy.subprocess, 'check_output', side_effect=git_output), \
                patch.object(Path, 'read_bytes', autospec=True, side_effect=lambda path: NEW_CSS if str(path).endswith(CSS) else b'<?php /** Plugin Name: Codela Commerce Toolkit */ ?>'), \
                patch.object(deploy.subprocess, 'run'), \
                patch.object(deploy, 'read_url', side_effect=http), \
                patch('sys.stdout', new_callable=io.StringIO), patch('sys.stderr', new_callable=io.StringIO):
            return deploy.main()

    def test_renamed_plugin_deploys_with_matching_text_domain(self):
        renamed = """<?php
/**
 * Plugin Name: Codela – Checkout, Shipping & Notifications for WooCommerce
 * Text Domain: codela-commerce-toolkit
 */
""".encode()
        ftp = FTP({'/' + deploy.MAIN: renamed})
        self.assertEqual(self.execute(ftp), 0)

    def test_renamed_plugin_with_wrong_domain_is_not_written(self):
        renamed = """<?php
/**
 * Plugin Name: Codela – Checkout, Shipping & Notifications for WooCommerce
 * Text Domain: unrelated-plugin
 */
""".encode()
        ftp = FTP({'/' + deploy.MAIN: renamed})
        self.assertEqual(self.execute(ftp), 1)
        self.assertEqual(ftp.events, [])

    def test_unrelated_plugin_is_not_written(self):
        ftp = FTP({'/' + deploy.MAIN: b'<?php /** Plugin Name: Other Plugin */'})
        self.assertEqual(self.execute(ftp), 1)
        self.assertEqual(ftp.events, [])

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

    def css_fixture(self):
        entry = deploy.bootstrap('''/** Plugin Name: Codela Commerce Toolkit */''', BASE)
        manifest = {'commit': BASE, 'site': deploy.SITE, 'files': {CSS: deploy.hashlib.sha256(OLD_CSS).hexdigest()}, 'asset_revision': PARENT}
        return FTP({'/' + deploy.MAIN: entry,
                    '/releases/' + BASE + '/' + CSS: OLD_CSS,
                    '/releases/' + BASE + '/deployment-manifest.json': deploy.json.dumps(manifest).encode()})

    def test_css_only_changes_one_asset_without_bootstrap_switch(self):
        ftp = self.css_fixture()
        self.assertEqual(self.execute(ftp, css=True), 0)
        self.assertEqual(ftp.files['/releases/' + BASE + '/' + CSS], NEW_CSS)
        self.assertEqual(ftp.files['/releases/' + BASE + '/asset-backups/' + SHA + '/' + CSS], OLD_CSS)
        self.assertEqual(deploy.json.loads(ftp.files['/releases/' + BASE + '/deployment-manifest.json'])['asset_revision'], SHA)
        self.assertFalse(any(event == ('rename', '/' + deploy.MAIN) for event in ftp.events))

    def test_css_health_failure_restores_asset_and_manifest(self):
        ftp = self.css_fixture()
        previous = ftp.files['/releases/' + BASE + '/deployment-manifest.json']
        self.assertEqual(self.execute(ftp, 'health', css=True), 1)
        self.assertEqual(ftp.files['/releases/' + BASE + '/' + CSS], OLD_CSS)
        self.assertEqual(ftp.files['/releases/' + BASE + '/deployment-manifest.json'], previous)

    def test_tooling_only_revision_still_deploys_pinned_package(self):
        ftp = FTP({'/' + deploy.MAIN: OLD})
        self.assertEqual(self.execute(ftp, no_change=True), 0)
        self.assertIn(SHA.encode(), ftp.files['/' + deploy.MAIN])
        self.assertIn('/releases/' + SHA + '/deployment-manifest.json', ftp.files)

    def test_tooling_only_revision_preserves_mapping_guard(self):
        ftp = FTP()
        self.assertEqual(self.execute(ftp, 'mapping', no_change=True), 1)
        self.assertEqual(ftp.files, {})
        self.assertFalse(any(e[0] == 'rename' for e in ftp.events))



class TreeFTP:
    """Directory-aware fake for the post-deploy cleanup."""
    def __init__(self, paths, fail_on=()):
        self.paths = set(paths)          # files; directories are implied by their contents
        self.dirs = {p.rsplit('/', 1)[0] for p in self.paths if '/' in p}
        for d in list(self.dirs):
            parts = d.split('/')
            for i in range(1, len(parts)):
                self.dirs.add('/'.join(parts[:i]))
        self.fail_on = set(fail_on)

    def _check(self, path):
        if path in self.fail_on:
            raise OSError('denied: ' + path)

    def mlsd(self, path=''):
        path = path.strip('/')
        prefix = path + '/' if path else ''
        out = {}
        for d in self.dirs:
            if d.startswith(prefix) and '/' not in d[len(prefix):] and d != path:
                out[d[len(prefix):]] = {'type': 'dir'}
        for f in self.paths:
            if f.startswith(prefix) and '/' not in f[len(prefix):]:
                out[f[len(prefix):]] = {'type': 'file'}
        return list(out.items())

    def delete(self, path):
        self._check(path.strip('/'))
        self.paths.discard(path.strip('/'))

    def rmd(self, path):
        path = path.strip('/')
        self._check(path)
        if any(p.startswith(path + '/') for p in self.paths | self.dirs):
            raise OSError('not empty: ' + path)
        self.dirs.discard(path)


class CleanupTests(unittest.TestCase):
    PREV = 'd' * 40
    OLD1 = 'e' * 40
    OLD2 = 'f' * 40

    def tree(self, extra=(), fail_on=()):
        files = [deploy.MAIN, '.ftpquota', 'notes-from-host.txt']
        for sha in (SHA, self.PREV, self.OLD1, self.OLD2):
            files += ['releases/%s/codela-commerce-toolkit.php' % sha, 'releases/%s/includes/a.php' % sha]
        files += list(extra)
        return TreeFTP(files, fail_on)

    PACKAGE = {'includes/a.php': b'', 'modules/m/b.php': b'', 'readme.txt': b'', deploy.MAIN: b''}

    def run_cleanup(self, ftp):
        names = {n for n, f in ftp.mlsd('')}
        with patch('builtins.print'):
            return deploy.prune_after_success(ftp, lambda r: r, names, self.PACKAGE, {SHA, self.PREV})

    def test_keeps_current_and_previous_release_only(self):
        ftp = self.tree()
        self.run_cleanup(ftp)
        left = {n for n, f in ftp.mlsd('releases')}
        self.assertEqual(left, {SHA, self.PREV})
        self.assertIn('releases/%s/includes/a.php' % SHA, ftp.paths)

    def test_removes_only_packaged_names_from_root(self):
        ftp = self.tree(extra=['includes/old.php', 'modules/m/old.php', 'readme.txt'])
        self.run_cleanup(ftp)
        root = {n for n, f in ftp.mlsd('')}
        self.assertNotIn('includes', root)
        self.assertNotIn('modules', root)
        self.assertNotIn('readme.txt', root)
        for kept in (deploy.MAIN, 'releases', '.ftpquota', 'notes-from-host.txt'):
            self.assertIn(kept, root)

    def test_budget_stops_cleanup_without_raising(self):
        ftp = self.tree(extra=['includes/old.php'])
        names = {n for n, f in ftp.mlsd('')}
        with patch('builtins.print') as out:
            deploy.prune_after_success(ftp, lambda r: r, names, self.PACKAGE, {SHA, self.PREV}, budget_seconds=0)
        self.assertTrue(any('budget' in str(c) for c in out.call_args_list))
        # Nothing required for the live site was touched.
        self.assertIn('releases/%s/includes/a.php' % SHA, ftp.paths)
        self.assertIn(deploy.MAIN, ftp.paths)

    def test_later_run_finishes_what_budget_left(self):
        ftp = self.tree()
        names = {n for n, f in ftp.mlsd('')}
        with patch('builtins.print'):
            deploy.prune_after_success(ftp, lambda r: r, names, self.PACKAGE, {SHA, self.PREV}, budget_seconds=0)
            deploy.prune_after_success(ftp, lambda r: r, names, self.PACKAGE, {SHA, self.PREV}, budget_seconds=60)
        self.assertEqual({n for n, f in ftp.mlsd('releases')}, {SHA, self.PREV})

    def test_cleanup_failure_never_raises(self):
        ftp = self.tree(extra=['includes/old.php'], fail_on=['releases/' + self.OLD1, 'includes/old.php'])
        self.run_cleanup(ftp)  # must not raise
        self.assertIn(deploy.MAIN, {n for n, f in ftp.mlsd('')})


if __name__ == '__main__':
    unittest.main()
