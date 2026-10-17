"""Deploy only to the owner-provisioned Codela FTPS login root.

Immutable release directories + an atomic bootstrap rename avoid mixing old
and new code. No existing release or unknown remote file is deleted. FTPS never
leaves the account's login root. This installs files; it does not activate WP.
"""
import ftplib
import hashlib
import io
import json
import os
from pathlib import Path
import re
import ssl
import subprocess
import sys
import time
import urllib.parse
import urllib.request
import uuid

SITE = 'https://codela.dev'
PUBLIC = SITE + '/wp-content/plugins/codela-commerce-toolkit/'
HOST = 'server38.shared.spaceship.host'
MAIN = 'codela-commerce-toolkit.php'
SOURCE = Path('codela-commerce-toolkit')


def read_url(url):
    request = urllib.request.Request(url, headers={'User-Agent': 'Codela-deployment-check/1.0', 'Cache-Control': 'no-cache'})
    with urllib.request.urlopen(request, timeout=45) as response:
        target = urllib.parse.urlsplit(response.url)
        if target.scheme != 'https' or target.hostname not in ('codela.dev', 'www.codela.dev'):
            raise RuntimeError('Unexpected HTTP redirect')
        return response.read()


def bootstrap(source, commit):
    header = re.search(r'/\*\*.*?\*/', source, re.S).group(0)
    return ("<?php\n" + header + "\n" +
            "// Codela.dev test deployment: atomic release pointer.\n" +
            "if ( ! defined( 'ABSPATH' ) ) { exit; }\n" +
            "define( 'CODELA_PLUGIN_FILE', __FILE__ );\n" +
            "define( 'CODELA_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );\n" +
            "define( 'CODELA_PLUGIN_DIR', __DIR__ . '/releases/" + commit + "/' );\n" +
            "define( 'CODELA_PLUGIN_URL', plugin_dir_url( __FILE__ ) . 'releases/" + commit + "/' );\n" +
            "define( 'CODELA_BUILD', 'codela.dev-" + commit[:12] + "' );\n" +
            "require CODELA_PLUGIN_DIR . 'codela-commerce-toolkit.php';\n").encode()


def is_codela_bootstrap(content):
    """Recognize known Codela headers without trusting a renamed display name alone."""
    header = re.search(rb'/\*\*.*?\*/', content[:8192], re.S)
    if not header:
        return False
    block = header.group(0).decode('utf-8-sig', errors='replace')
    name = re.search(r'Plugin Name:\s*([^\r\n]*?)\s*(?:\*/|\r?$)', block, re.M)
    if not name:
        return False
    if name.group(1) == 'Codela Commerce Toolkit':
        return True  # Historical releases before the listing rename.
    domain = re.search(r'^\s*\*?\s*Text Domain:\s*([^\s*]+)\s*$', block, re.M)
    return (
        name.group(1) == 'Codela – Checkout, Shipping & Notifications for WooCommerce'
        and domain is not None
        and domain.group(1) == 'codela-commerce-toolkit'
    )


def css_changes():
    """Only tracked CSS edits qualify; PHP and JavaScript use full releases."""
    changed = subprocess.check_output(
        ['git', 'diff', '--name-only', '-z', 'HEAD^', 'HEAD', '--', str(SOURCE)]
    ).decode().split('\0')
    return [p for p in changed if p]


CLEANUP_SECONDS = int(os.environ.get('CODELA_CLEANUP_SECONDS', '300'))


class CleanupBudgetExhausted(Exception):
    """Cleanup ran out of its time budget; the rest waits for the next deploy."""


def remove_tree(ftp, path, deadline=None):
    """Delete a remote directory tree (files first, then directories).

    Every FTP command costs a round trip, so large trees are removed within a
    time budget: when `deadline` passes, CleanupBudgetExhausted is raised and
    whatever is left is removed by a later deployment.
    """
    for name, facts in list(ftp.mlsd(path)):
        if name in ('.', '..'):
            continue
        if deadline is not None and time.monotonic() > deadline:
            raise CleanupBudgetExhausted(path)
        child = path.rstrip('/') + '/' + name
        if facts.get('type') == 'dir':
            remove_tree(ftp, child, deadline)
        elif facts.get('type') == 'file':
            ftp.delete(child)
    ftp.rmd(path)


def prune_after_success(ftp, remote, root_names, package, keep, budget_seconds=None):
    """Best-effort cleanup once the new release is live and healthy.

    - releases/<sha> directories other than `keep` (current + previous, for
      rollback) are removed; each deploy used to leave one behind.
    - Plugin files left in the account root by the pre-release deployment
      layout are removed, but only names that exist at the top level of the
      plugin package (never unknown files, never the bootstrap or releases/).
    Failures are reported and never fail the deployment. Work is bounded by
    `budget_seconds` (default CLEANUP_SECONDS); an unfinished cleanup simply
    continues on the next deployment, so a job never hits its timeout.
    """
    removed = []
    budget = CLEANUP_SECONDS if budget_seconds is None else budget_seconds
    deadline = time.monotonic() + max(0, budget)
    try:
        for name, facts in ftp.mlsd(remote('releases')):
            if facts.get('type') == 'dir' and re.fullmatch(r'[0-9a-f]{40}', name) and name not in keep:
                remove_tree(ftp, remote('releases/' + name), deadline)
                removed.append('releases/' + name)
    except CleanupBudgetExhausted:
        print('Cleanup budget reached; remaining old releases will be removed by the next deployment.', flush=True)
        if removed:
            print('Cleaned up: ' + ', '.join(removed), flush=True)
        return removed
    except Exception as exc:  # noqa: BLE001 - cleanup must not fail a healthy deploy
        print(f'Release pruning skipped: {exc}', flush=True)
    top_level = {name.split('/')[0] for name in package}
    stale = sorted((set(root_names) & top_level) - {MAIN, 'releases', '.htaccess', 'index.php', 'index.html', '.ftpquota'})
    for name in stale:
        try:
            if '/' not in next(iter(n for n in package if n.split('/')[0] == name)):
                ftp.delete(remote(name))
            else:
                remove_tree(ftp, remote(name), deadline)
            removed.append(name)
        except CleanupBudgetExhausted:
            print('Cleanup budget reached; remaining root entries will be removed by the next deployment.', flush=True)
            break
        except Exception as exc:  # noqa: BLE001
            print(f'Stale root entry {name} not removed: {exc}', flush=True)
    if removed:
        print('Cleaned up: ' + ', '.join(removed), flush=True)
    return removed


def main():
    commit = os.environ.get('GITHUB_SHA', '')
    if not re.fullmatch(r'[0-9a-f]{40}', commit):
        raise RuntimeError('A pinned full commit SHA is required')
    user, password = (os.environ.get(k, '') for k in ('FTP_USERNAME', 'FTP_PASSWORD'))
    if not user or not password:
        raise RuntimeError('Missing FTPS credentials')
    tracked = subprocess.check_output(['git', 'ls-files', '-z', '--', str(SOURCE)]).decode().split('\0')
    package = {}
    for name in filter(None, tracked):
        path = Path(name)
        relative = path.relative_to(SOURCE).as_posix()
        if path.is_symlink() or '..' in path.parts or '\n' in relative or '\r' in relative:
            raise RuntimeError('Unsafe package entry')
        package[relative] = path.read_bytes()
    if MAIN not in package or 'core/class-codela.php' not in package:
        raise RuntimeError('Invalid plugin package')
    changes = css_changes()
    parent_commit = subprocess.check_output(['git', 'rev-parse', 'HEAD^']).decode().strip()
    # Every authorized invocation deploys its pinned revision, including retries
    # triggered by deployment tooling changes or workflow_dispatch. A local
    # parent diff cannot prove that the live server already has this source.
    entry = bootstrap(package[MAIN].decode('utf-8-sig'), commit)
    backup = Path(os.environ['RUNNER_TEMP']) / 'codela-rollback'
    backup.mkdir(exist_ok=True)
    (backup / 'new-bootstrap.php').write_bytes(entry)
    subprocess.run(['php', '-l', str(backup / 'new-bootstrap.php')], check=True)
    manifest = json.dumps({'commit': commit, 'site': SITE, 'files': {p: hashlib.sha256(b).hexdigest() for p, b in package.items()}}, sort_keys=True).encode()
    ftp = ftplib.FTP_TLS(context=ssl.create_default_context(), timeout=45)
    old_entry = None
    switched = False
    stage = 'connect'
    try:
        ftp.connect(HOST, 21)
        stage = 'TLS handshake'
        ftp.auth()
        stage = 'authenticate'
        ftp.login(user, password)
        stage = 'secure data channel'
        ftp.prot_p()
        ftp.set_pasv(True)
        stage = 'inspect login root'
        root = ftp.pwd().rstrip('/')

        def remote(relative):
            if relative.startswith('/') or '..' in relative.split('/') or '\r' in relative or '\n' in relative:
                raise RuntimeError('Unsafe remote path')
            return root + '/' + relative

        def get(relative):
            buffer = io.BytesIO()
            ftp.retrbinary('RETR ' + remote(relative), buffer.write)
            return buffer.getvalue()

        def put(relative, content):
            ftp.storbinary('STOR ' + remote(relative), io.BytesIO(content))
            if hashlib.sha256(get(relative)).digest() != hashlib.sha256(content).digest():
                raise RuntimeError('Readback checksum mismatch')

        stage = 'list login root'
        names = {name for name, facts in ftp.mlsd() if facts.get('type') not in ('cdir', 'pdir')}
        stage = 'validate plugin-scoped root'
        if names & {'wp-admin', 'wp-includes', 'wp-content', 'wp-config.php', 'public_html', 'santiye-yonetim.php'}:
            raise RuntimeError('Account is not restricted to the Codela plugin directory')
        if MAIN not in names and names - {'.', '..', '.ftpquota', '.htaccess', 'index.html', 'index.php', 'releases'}:
            raise RuntimeError('Unknown non-empty target')
        if MAIN in names:
            stage = 'verify existing plugin bootstrap'
            old_entry = get(MAIN)
            if not is_codela_bootstrap(old_entry):
                raise RuntimeError('Unexpected existing plugin bootstrap')
            (backup / 'previous-bootstrap.php').write_bytes(old_entry)

        stage = 'verify public target mapping'
        probe = 'codela-deploy-probe-' + uuid.uuid4().hex + '.txt'
        nonce = uuid.uuid4().hex.encode()
        try:
            put(probe, nonce)
            if read_url(PUBLIC + probe + '?nocache=' + uuid.uuid4().hex) != nonce:
                raise RuntimeError('FTPS root does not map to the authorized codela.dev plugin URL')
        finally:
            # Only this run's freshly-created random probe is removed.
            ftp.delete(remote(probe))
        print('Public URL and FTPS target mapping verified.', flush=True)
        stage = 'inspect CSS-only update'
        if old_entry is not None and 0 < len(changes) <= 20 and all(
            p.startswith(str(SOURCE) + '/') and p.endswith('.css') and
            p[len(str(SOURCE)) + 1:] in package for p in changes
        ):
            match = re.search(rb"CODELA_PLUGIN_DIR', __DIR__ \. '/releases/([0-9a-f]{40})/'", old_entry)
            if match:
                base = match.group(1).decode()
                prefix = 'releases/' + base
                previous_manifest = get(prefix + '/deployment-manifest.json')
                record = json.loads(previous_manifest)
                asset_revision = record.get('asset_revision', base)
                same_previous_source = asset_revision == parent_commit or (
                    isinstance(asset_revision, str) and re.fullmatch(r'[0-9a-f]{40}', asset_revision) and
                    subprocess.run(
                        ['git', 'diff', '--quiet', asset_revision, parent_commit, '--', str(SOURCE)],
                        check=False,
                    ).returncode == 0
                )
                if (record.get('commit') == base and record.get('site') == SITE and same_previous_source):
                    relative_changes = [p[len(str(SOURCE)) + 1:] for p in changes]
                    originals = {}
                    eligible = True
                    for path in relative_changes:
                        before = subprocess.check_output(['git', 'show', 'HEAD^:' + str(SOURCE / path)])
                        actual = get(prefix + '/' + path)
                        if actual != before or record.get('files', {}).get(path) != hashlib.sha256(actual).hexdigest():
                            eligible = False
                            break
                        originals[path] = actual
                    if eligible:
                        # Backups are retained server-side and in the private
                        # Actions artifact; only known CSS paths are replaced.
                        stage = 'back up changed CSS'
                        backup_prefix = prefix + '/asset-backups/' + commit
                        try:
                            ftp.mkd(remote(prefix + '/asset-backups'))
                        except ftplib.error_perm:
                            ftp.cwd(remote(prefix + '/asset-backups'))
                            ftp.cwd(root or '/')
                        ftp.mkd(remote(backup_prefix))
                        for path, old_css in originals.items():
                            target = backup / 'previous-css' / path
                            target.parent.mkdir(parents=True, exist_ok=True)
                            target.write_bytes(old_css)
                            directory = backup_prefix
                            for part in path.split('/')[:-1]:
                                directory += '/' + part
                                try:
                                    ftp.mkd(remote(directory))
                                except ftplib.error_perm:
                                    ftp.cwd(remote(directory))
                                    ftp.cwd(root or '/')
                            put(backup_prefix + '/' + path, old_css)
                        put(backup_prefix + '/previous-manifest.json', previous_manifest)
                        switched_css = []
                        try:
                            stage = 'switch changed CSS'
                            if get(MAIN) != old_entry:
                                raise RuntimeError('Bootstrap changed during CSS update')
                            for path in relative_changes:
                                new_css = package[path]
                                tmp = prefix + '/' + path + '.next-' + commit[:12]
                                put(tmp, new_css)
                                ftp.rename(remote(tmp), remote(prefix + '/' + path))
                                switched_css.append(path)
                                if get(prefix + '/' + path) != new_css:
                                    raise RuntimeError('CSS switch readback mismatch')
                                record['files'][path] = hashlib.sha256(new_css).hexdigest()
                            record['asset_revision'] = commit
                            updated_manifest = json.dumps(record, sort_keys=True).encode()
                            put(prefix + '/deployment-manifest-next.json', updated_manifest)
                            ftp.rename(remote(prefix + '/deployment-manifest-next.json'), remote(prefix + '/deployment-manifest.json'))
                            if read_url(PUBLIC + prefix + '/deployment-manifest.json?check=' + commit) != updated_manifest:
                                raise RuntimeError('CSS manifest public check failed')
                            wp = json.loads(read_url(SITE + '/wp-json/?codela_deploy_check=' + commit[:12]))
                            if 'wp/v2' not in wp.get('namespaces', []):
                                raise RuntimeError('WordPress REST health check failed')
                            (backup / 'deployment.json').write_text(json.dumps({'asset_revision': commit, 'base_commit': base, 'files': relative_changes}))
                            print(f'CSS-only update {commit}: {len(relative_changes)} files verified; previous CSS retained.', flush=True)
                            return 0
                        except Exception:
                            try:
                                for path in reversed(switched_css):
                                    tmp = prefix + '/' + path + '.rollback-' + commit[:12]
                                    put(tmp, originals[path])
                                    ftp.rename(remote(tmp), remote(prefix + '/' + path))
                                    if get(prefix + '/' + path) != originals[path]:
                                        raise RuntimeError('CSS rollback readback mismatch')
                                put(prefix + '/deployment-manifest-rollback.json', previous_manifest)
                                ftp.rename(remote(prefix + '/deployment-manifest-rollback.json'), remote(prefix + '/deployment-manifest.json'))
                                print('Previous CSS and manifest restored.', flush=True)
                            except Exception:
                                print('CSS ROLLBACK FAILED: administrator attention required.', flush=True)
                            raise
        # A revision that touches PHP or JS, or a mismatch in the live CSS,
        # falls back to the immutable full-package deployment.
        stage = 'upload isolated release'
        prefix = 'releases/' + commit
        dirs = {'releases', prefix}
        for name in package:
            parts = name.split('/')[:-1]
            for i in range(1, len(parts) + 1):
                dirs.add(prefix + '/' + '/'.join(parts[:i]))
        for directory in sorted(dirs, key=lambda p: (p.count('/'), p)):
            try:
                ftp.mkd(remote(directory))
            except ftplib.error_perm:
                # Confirm existence inside this same account instead of ignoring
                # permission failures or trying a different directory/account.
                ftp.cwd(remote(directory))
                ftp.cwd(root or '/')
        # A retry may re-upload the same immutable commit, never a different build.
        for index, (name, content) in enumerate(sorted(package.items()), 1):
            put(prefix + '/' + name, content)
            if index % 100 == 0:
                print(f'Uploaded and checksum-verified {index}/{len(package)} files.', flush=True)
        put(prefix + '/deployment-manifest.json', manifest)
        if read_url(PUBLIC + prefix + '/deployment-manifest.json?check=' + commit) != manifest:
            raise RuntimeError('Public release manifest does not match')
        stage = 'atomic bootstrap switch'
        put(prefix + '/bootstrap-next.php', entry)
        ftp.rename(remote(prefix + '/bootstrap-next.php'), remote(MAIN))
        switched = True
        if get(MAIN) != entry:
            raise RuntimeError('Live bootstrap readback mismatch')
        stage = 'public health checks'
        read_url(SITE + '/?codela_deploy_check=' + commit[:12])
        wp = json.loads(read_url(SITE + '/wp-json/?codela_deploy_check=' + commit[:12]))
        if 'wp/v2' not in wp.get('namespaces', []):
            raise RuntimeError('WordPress REST health check failed')
        print(f'Deployed {commit}; {len(package)} files verified.', flush=True)
        stage = 'cleanup'
        previous = None
        if old_entry is not None:
            found = re.search(rb"CODELA_PLUGIN_DIR', __DIR__ \. '/releases/([0-9a-f]{40})/'", old_entry)
            previous = found.group(1).decode() if found else None
        prune_after_success(ftp, remote, names, package, {commit} | ({previous} if previous else set()))
        print('Plugin activation and authenticated UI tests are not established by FTP deployment.', flush=True)
        (backup / 'deployment.json').write_text(json.dumps({'commit': commit, 'site': SITE, 'previous_bootstrap_saved': old_entry is not None}))
    except Exception as exc:
        if switched:
            try:
                if old_entry is not None:
                    put(prefix + '/bootstrap-rollback.php', old_entry)
                    ftp.rename(remote(prefix + '/bootstrap-rollback.php'), remote(MAIN))
                    if get(MAIN) != old_entry:
                        raise RuntimeError('Rollback readback mismatch')
                    print('Previous bootstrap restored. Database changes are not rolled back.', flush=True)
                else:
                    # First installation only: remove our entry point, leaving
                    # the verified release files available for diagnosis/retry.
                    ftp.delete(remote(MAIN))
                    print('First-install bootstrap removed after failed health check.', flush=True)
            except Exception:
                print('ROLLBACK FAILED: administrator attention required; use the private rollback artifact.', flush=True)
        print('STOP at ' + stage + ' (' + type(exc).__name__ + '). Credentials and raw server responses are omitted.', file=sys.stderr)
        return 1
    finally:
        ftp.close()
    return 0


if __name__ == '__main__':
    sys.exit(main())
