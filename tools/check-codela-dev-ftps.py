"""Read-only discovery within the owner-authorized Codela site FTPS root.

Never print credential values, raw exceptions, or directory listings. Never
change directories outside the login root or weaken TLS verification.
"""
import ftplib
import json
import os
import ssl
import sys
import urllib.parse
import urllib.request


def main():
    host, user, password = (os.environ.get(k, '') for k in ('FTP_SERVER', 'FTP_USERNAME', 'FTP_PASSWORD'))
    if not all((host, user, password)):
        sys.exit('Missing FTP_SERVER, FTP_USERNAME or FTP_PASSWORD repository secret.')
    if host != host.strip() or any(c in host for c in '/:\r\n'):
        sys.exit('FTP_SERVER must be the official FTPS hostname only, without a URL scheme, port or path.')
    ftp = ftplib.FTP_TLS(context=ssl.create_default_context(), timeout=25)
    stage = 'connection'
    try:
        ftp.connect(host, 21)
        stage = 'TLS certificate verification'
        ftp.auth()
        stage = 'authentication'
        ftp.login(user, password)
        ftp.prot_p()
        ftp.set_pasv(True)
        stage = 'read-only target inspection'
        try:
            names = {name for name, facts in ftp.mlsd() if facts.get('type') not in ('cdir', 'pdir')}
        except ftplib.error_perm as exc:
            if str(exc)[:3] not in ('500', '502'):
                raise
            names = {name.rstrip('/').rsplit('/', 1)[-1] for name in ftp.nlst()}
        print('FTPS connection and certificate: verified.')
        root = ftp.pwd().rstrip('/')
        print('Login root entry count: ' + str(len(names)))
        print('Login root plugin entry present: ' + str('codela-commerce-toolkit.php' in names))
        print('Login root WordPress directory present: ' + str('wp-content' in names))
        # Inspect only conventional Codela website paths, never parent folders
        # or another domain. No configuration file contents are read.
        candidates = ['', 'public_html', 'htdocs', 'www', 'codela.dev',
                      'codela.dev/public_html', 'domains/codela.dev/public_html']
        found = []
        for relative in candidates:
            target = root + '/' + relative if relative else root or '/'
            try:
                ftp.cwd(target)
                entries = set(ftp.nlst())
                entries = {p.rstrip('/').rsplit('/', 1)[-1] for p in entries}
            except ftplib.error_perm as exc:
                print('Candidate ' + (relative or '.') + ': unavailable (' + str(exc)[:3] + ').')
                continue
            print('Candidate ' + (relative or '.') + ': entries=' + str(len(entries)) +
                  ', WordPress=' + str({'wp-admin', 'wp-includes', 'wp-content'} <= entries))
            if {'wp-admin', 'wp-includes', 'wp-content'} <= entries:
                plugin = target.rstrip('/') + '/wp-content/plugins/codela-commerce-toolkit'
                try:
                    ftp.cwd(plugin)
                    plugin_entries = {p.rstrip('/').rsplit('/', 1)[-1] for p in ftp.nlst()}
                    print('Codela target relative to login root: ' +
                          (relative + '/' if relative else '') + 'wp-content/plugins/codela-commerce-toolkit')
                    print('Codela main file present: ' + str('codela-commerce-toolkit.php' in plugin_entries))
                    found.append(relative or '.')
                except ftplib.error_perm as exc:
                    print('Codela plugin directory unavailable (' + str(exc)[:3] + ').')
        ftp.cwd(root or '/')
        print('Accessible WordPress roots containing Codela directory: ' + str(len(found)))
        print('No remote files uploaded, modified or deleted.')
    except ssl.SSLCertVerificationError:
        sys.exit('STOP: FTPS certificate verification failed. Use the hosting provider official FTPS hostname; do not disable TLS checks.')
    except Exception as exc:
        sys.exit('STOP: FTPS check failed at ' + stage + ' (' + type(exc).__name__ + '). No files changed.')
    finally:
        ftp.close()
    try:
        request = urllib.request.Request('https://codela.dev/wp-json/', headers={'User-Agent': 'Codela-deployment-check/1.0'})
        with urllib.request.urlopen(request, timeout=30) as response:
            if urllib.parse.urlsplit(response.url).hostname not in ('codela.dev', 'www.codela.dev'):
                sys.exit('STOP: site redirects to a different domain. Confirm the target before deployment.')
            data = json.load(response)
        print('codela.dev WordPress REST endpoint: verified.' if 'wp/v2' in data.get('namespaces', []) else 'WordPress REST endpoint could not be verified; activation requires an administrator check.')
    except Exception:
        print('Public WordPress REST check unavailable. FTPS does not establish plugin activation or WooCommerce availability.')


if __name__ == '__main__':
    main()
