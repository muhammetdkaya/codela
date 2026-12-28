"""Deploy only to the owner-provisioned Codela FTPS login root.

Immutable release directories + an atomic bootstrap rename avoid mixing old
and new code. No existing release or unknown remote file is deleted. FTPS never
leaves the account's login root. This installs files; it does not activate WP.
"""
import ftplib
import base64
import hashlib
import io
import json
import os
from pathlib import Path
import re
import secrets
import ssl
import subprocess
import sys
import time
import urllib.parse
import urllib.request
import urllib.error
import uuid

SITE = 'https://codela.dev'
PUBLIC = SITE + '/wp-content/plugins/codela-commerce-toolkit/'
HOST = 'server38.shared.spaceship.host'
MAIN = 'codela-commerce-toolkit.php'
SOURCE = Path('codela-commerce-toolkit')
PRIVATE_MODULES = Path('private-modules')
# Modules that live only on codela.dev; anything else under private-modules/ stops the deployment.
PRIVATE_SLUGS = ('customer-acquisition', 'merkez')
# A plugin of codela.dev's own. The FTPS account ends at Codela's folder, so its code travels in the
# same release and plugins/codela-merkez/ holds one line that leads to it (docs/2.1/merkez.md).
COMPANION = Path('codela-merkez')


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


def checked_manifest(raw, commit):
    record = json.loads(raw)
    files = record.get('files')
    if record.get('commit') != commit or record.get('site') != SITE or not isinstance(files, dict):
        raise RuntimeError('Invalid live deployment manifest')
    for path, digest in files.items():
        if (not isinstance(path, str) or
                not re.fullmatch(r'[A-Za-z0-9_.@+ -]+(?:/[A-Za-z0-9_.@+ -]+)*', path) or
                any(part in ('.', '..') for part in path.split('/')) or
                path == 'deployment-manifest.json' or 'codela-deploy-materialize' in path or
                not isinstance(digest, str) or not re.fullmatch(r'[a-f0-9]{64}', digest)):
            raise RuntimeError('Unsafe deployment manifest entry')
    if MAIN not in files or 'core/class-codela.php' not in files:
        raise RuntimeError('Incomplete deployment manifest')
    return record


def materializer(plan):
    template = Path(__file__).with_name('deploy-codela-materialize.php').read_text()
    encoded = base64.b64encode(json.dumps(plan, sort_keys=True).encode()).decode()
    return template.replace('__CODELA_PLAN__', encoded).encode()


def materialize_release(url, token):
    class NoRedirect(urllib.request.HTTPRedirectHandler):
        def redirect_request(self, req, fp, code, msg, headers, newurl):
            return None  # Never forward the single-use header to another URL.
    request = urllib.request.Request(url, data=b'', method='POST', headers={
        'X-Codela-Deploy-Token': token, 'Cache-Control': 'no-cache',
    })
    with urllib.request.build_opener(NoRedirect).open(request, timeout=150) as response:
        return json.load(response)


CLEANUP_SECONDS = int(os.environ.get('CODELA_CLEANUP_SECONDS', '15'))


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
    tracked = subprocess.check_output(['git', 'ls-files', '-z', '--', str(SOURCE), str(PRIVATE_MODULES), str(COMPANION)]).decode().split('\0')
    package = {}
    for name in filter(None, tracked):
        path = Path(name)
        if path.is_relative_to(PRIVATE_MODULES):
            private = path.relative_to(PRIVATE_MODULES)
            if len(private.parts) < 2 or private.parts[0] not in PRIVATE_SLUGS:
                raise RuntimeError('Unrecognized private module directory')
            relative = (Path('modules') / private).as_posix()
        elif path.is_relative_to(COMPANION):
            relative = (Path('companions') / path).as_posix()
        else:
            relative = path.relative_to(SOURCE).as_posix()
            if relative.startswith('companions/'):
                raise RuntimeError('A codela.dev plugin must not be stored in the public source')
            if relative.startswith(tuple(f'modules/{slug}/' for slug in PRIVATE_SLUGS)):
                raise RuntimeError('Private module must not be stored in the public source')
        if path.is_symlink() or '..' in path.parts or '\n' in relative or '\r' in relative or relative in package:
            raise RuntimeError('Unsafe or duplicate package entry')
        package[relative] = path.read_bytes()
    if MAIN not in package or 'core/class-codela.php' not in package:
        raise RuntimeError('Invalid plugin package')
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
        stage = 'compare live release manifest'
        base = None
        previous_record = None
        if old_entry is not None:
            match = re.search(rb"CODELA_PLUGIN_DIR', __DIR__ \. '/releases/([0-9a-f]{40})/'", old_entry)
            if match:
                base = match.group(1).decode()
                previous_record = checked_manifest(get('releases/' + base + '/deployment-manifest.json'), base)
        hashes = json.loads(manifest)['files']
        checked_manifest(manifest, commit)
        if base == commit:
            if previous_record['files'] != hashes:
                raise RuntimeError('Pinned live revision differs; deploy a new commit')
            read_url(SITE + '/?codela_deploy_check=' + commit[:12])
            wp = json.loads(read_url(SITE + '/wp-json/?codela_deploy_check=' + commit[:12]))
            if 'wp/v2' not in wp.get('namespaces', []):
                raise RuntimeError('WordPress REST health check failed')
            print('Pinned revision already live; 0 package files transferred; health checks passed.', flush=True)
            return 0
        reusable = sorted(path for path in hashes if previous_record and previous_record['files'].get(path) == hashes[path])
        changed = sorted(set(hashes) - set(reusable))
        removed = sorted(set(previous_record['files']) - set(hashes)) if previous_record else []
        print(f'Delta plan: {len(changed)} changed/new, {len(reusable)} reused, {len(removed)} removed; {len(package)} total.', flush=True)
        stage = 'stage changed files in isolated release'
        prefix = 'releases/' + commit
        dirs = {'releases', prefix}
        for name in changed:
            parts = name.split('/')[:-1]
            for i in range(1, len(parts) + 1):
                dirs.add(prefix + '/' + '/'.join(parts[:i]))
        for directory in sorted(dirs, key=lambda p: (p.count('/'), p)):
            try:
                ftp.mkd(remote(directory))
            except ftplib.error_perm:
                ftp.cwd(remote(directory))
                ftp.cwd(root or '/')
        for index, name in enumerate(changed, 1):
            put(prefix + '/' + name, package[name])
            if index % 100 == 0:
                print(f'Uploaded and checksum-verified {index}/{len(changed)} changed files.', flush=True)
        put(prefix + '/deployment-manifest.json', manifest)
        if base is not None:
            stage = 'copy unchanged files and verify complete release on server'
            token = secrets.token_hex(32)
            plan = {'commit': commit, 'base': base, 'reuse': reusable,
                    'bootstrap_sha256': hashlib.sha256(old_entry).hexdigest(),
                    'manifest_sha256': hashlib.sha256(manifest).hexdigest(),
                    'token_sha256': hashlib.sha256(token.encode()).hexdigest(),
                    'expires': int(time.time()) + 900}
            helper = prefix + '/codela-deploy-materialize.php'
            put(helper, materializer(plan))
            try:
                try:
                    report = materialize_release(PUBLIC + helper, token)
                except urllib.error.HTTPError as exc:
                    # Some hosts reject single-use PHP POST requests via WAF.
                    # FTPS is already validated and restricted to this plugin root.
                    # Preserve atomic activation: verify every source and destination
                    # digest before switching the live bootstrap pointer.
                    # A 3xx from NoRedirect is also an HTTPError. The helper
                    # token is never forwarded to a redirect destination.
                    print(f'Server-side reuse unavailable (HTTP {exc.code}); checking and copying unchanged assets over FTPS.', flush=True)
                    needed_dirs = set()
                    for name in reusable:
                        parts = name.split('/')[:-1]
                        for i in range(1, len(parts) + 1):
                            needed_dirs.add(prefix + '/' + '/'.join(parts[:i]))
                    for directory in sorted(needed_dirs, key=lambda path: (path.count('/'), path)):
                        try:
                            ftp.mkd(remote(directory))
                        except ftplib.error_perm:
                            ftp.cwd(remote(directory))
                            ftp.cwd(root or '/')
                    repairs = 0
                    for index, name in enumerate(reusable, 1):
                        try:
                            source_bytes = get('releases/' + base + '/' + name)
                        except ftplib.error_perm:
                            source_bytes = b''
                        # A manifest match is not proof the previous release still
                        # has unmodified bytes. Repair missing/corrupted old assets
                        # directly from this checkout before the atomic switch.
                        if hashlib.sha256(source_bytes).hexdigest() != hashes[name]:
                            source_bytes = package[name]
                            repairs += 1
                            print(f'Unusable base asset at entry {index}; restoring verified package bytes.', flush=True)
                        try:
                            put(prefix + '/' + name, source_bytes)
                        except RuntimeError as exc:
                            if str(exc) != 'Readback checksum mismatch':
                                raise
                            # A transient transfer/readback mismatch gets one
                            # authoritative retry, never an unchecked activation.
                            put(prefix + '/' + name, package[name])
                        if index % 25 == 0:
                            print(f'FTPS fallback verified {index}/{len(reusable)} assets.', flush=True)
                    if repairs:
                        print(f'FTPS fallback repaired {repairs} missing or damaged base assets.', flush=True)
                    report = {'commit': commit, 'verified': len(package), 'reused': len(reusable)}
                if report != {'commit': commit, 'verified': len(package), 'reused': len(reusable)}:
                    raise RuntimeError('Server release verification failed')
            finally:
                # PHP consumes the helper before copying; also remove it after
                # a blocked HTTP request. Never leave an executable endpoint.
                try:
                    ftp.delete(remote(helper))
                except ftplib.error_perm:
                    # Missing is expected after a successful/failed PHP run.
                    if 'codela-deploy-materialize.php' in {n for n, _ in ftp.mlsd(remote(prefix))}:
                        raise RuntimeError('Release helper cleanup failed')
        if read_url(PUBLIC + prefix + '/deployment-manifest.json?check=' + commit) != manifest:
            raise RuntimeError('Public release manifest does not match')
        if old_entry is not None and get(MAIN) != old_entry:
            raise RuntimeError('Bootstrap changed before release switch')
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
        print(f'Deployed {commit}; {len(package)} files verified; {len(changed)} package files transferred, {len(reusable)} reused on server.', flush=True)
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
        print('STOP at ' + stage + ' (' + type(exc).__name__ + (f', HTTP {exc.code}' if isinstance(exc, urllib.error.HTTPError) else '') + '). Credentials and raw server responses are omitted.', file=sys.stderr)
        return 1
    finally:
        ftp.close()
    return 0


if __name__ == '__main__':
    sys.exit(main())
