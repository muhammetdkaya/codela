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
        ftp.auth()
        ftp.login(user, password)
        ftp.prot_p()
        ftp.set_pasv(True)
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

        names = {name for name, facts in ftp.mlsd() if facts.get('type') not in ('cdir', 'pdir')}
        if names & {'wp-admin', 'wp-includes', 'wp-content', 'wp-config.php', 'public_html', 'santiye-yonetim.php'}:
            raise RuntimeError('Account is not restricted to the Codela plugin directory')
        if MAIN not in names and names - {'.', '..', '.ftpquota', '.htaccess', 'index.html', 'index.php', 'releases'}:
            raise RuntimeError('Unknown non-empty target')
        if MAIN in names:
            old_entry = get(MAIN)
            if b'Plugin Name:' not in old_entry or b'Codela Commerce Toolkit' not in old_entry:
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
        print(f'Deployed {commit}; {len(package)} files verified. Previous releases retained.', flush=True)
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
