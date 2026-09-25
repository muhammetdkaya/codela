"""Read-only check of the user-provisioned Codela plugin-scoped FTPS account.

Never print credential values, raw exceptions, or directory listings. Never
change directories outside the login root or weaken TLS verification.
"""
import ftplib
import json
import os
import ssl
import sys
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
        forbidden = {'wp-admin', 'wp-includes', 'wp-content', 'wp-config.php', 'public_html', 'santiye-yonetim.php'}
        if names & forbidden:
            sys.exit('STOP: login root is a website/hosting/other-plugin directory, not the Codela plugin directory. No files changed.')
        plugin_present = 'codela-commerce-toolkit.php' in names
        harmless = {'.', '..', '.ftpquota', '.htaccess', 'index.html', 'index.php'}
        if not plugin_present and names - harmless:
            sys.exit('STOP: non-empty target does not contain the Codela plugin. Confirm the restricted account directory. No files changed.')
        print('FTPS connection and certificate: verified.')
        print('Target: existing Codela installation.' if plugin_present else 'Target: empty/new plugin-scoped directory.')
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
