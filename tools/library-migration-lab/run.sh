#!/usr/bin/env bash
set -euo pipefail
export SF_WP_DIR=/work/wordpress SF_REPORT_DIR=/work/reports
SF_TEST_USERNAME=''
SF_TEST_PASSWORD=''
SF_ADMIN_PASSWORD=''
case "${SF_ENGINE:?}" in chromium|webkit) ;; *) exit 2;; esac
test "${CODELA_LAB_RUNTIME:-}" = 1
test ! -e /var/run/docker.sock
test "$(ls /sys/class/net)" = lo
python3 - <<'PY'
import socket
for family, address in [(socket.AF_INET, ('192.0.2.1', 443)), (socket.AF_INET6, ('2001:db8::1', 443))]:
    sock=socket.socket(family, socket.SOCK_STREAM); sock.settimeout(1)
    try:
        sock.connect(address)
        raise SystemExit('Network sandbox self-test failed')
    except OSError:
        pass
    finally:
        sock.close()
print('Only loopback exists; IPv4/IPv6 external socket attempts fail before WordPress starts.')
PY
mkdir -p /work/mysql "$SF_WP_DIR" "$SF_REPORT_DIR"
cp /opt/deps/downloads.sha256 /opt/deps/system-versions.txt "$SF_REPORT_DIR/"
php /opt/lab/test-guard.php
node /opt/lab/test-guard.cjs
PYTHONDONTWRITEBYTECODE=1 python3 /opt/lab/test-export-reports.py
PYTHONDONTWRITEBYTECODE=1 python3 /opt/lab/test-redact-stream.py
NODE_OPTIONS='--require /opt/lab/browser-guard.cjs' timeout 45 node /opt/lab/test-browser-guard.cjs
mariadb-install-db --no-defaults --datadir=/work/mysql --auth-root-authentication-method=normal --skip-test-db > "$SF_REPORT_DIR/database-init.log" 2>&1
mariadbd --no-defaults --datadir=/work/mysql --socket=/tmp/mysql.sock --pid-file=/tmp/mysql.pid --bind-address=127.0.0.1 --port=3306 --skip-log-bin --log-error="$SF_REPORT_DIR/mariadb.log" &
DB_PID=$!
SERVER_PID=''
cleanup() {
  local result=$?
  trap - EXIT
  test -z "$SERVER_PID" || kill "$SERVER_PID" 2>/dev/null || true
  kill "$DB_PID" 2>/dev/null || true
  if ! SF_REPORT_REDACTION_PASSWORD="$SF_TEST_PASSWORD" SF_REPORT_REDACTION_ADMIN_PASSWORD="$SF_ADMIN_PASSWORD" \
    python3 /opt/lab/export-reports.py; then result=1; fi
  exit "$result"
}
trap cleanup EXIT
for attempt in $(seq 1 60); do
  if mariadb-admin --no-defaults --socket=/tmp/mysql.sock -u root ping --silent; then break; fi
  sleep 1
done
mariadb --no-defaults --socket=/tmp/mysql.sock -u root -e 'CREATE DATABASE storefront_lab;'
cp -a /opt/deps/wordpress/. "$SF_WP_DIR/"
mkdir -p "$SF_WP_DIR/wp-content/mu-plugins"
cp /opt/lab/isolated-only.php "$SF_WP_DIR/wp-content/mu-plugins/000-codela-lab.php"
wp config create --path="$SF_WP_DIR" --dbname=storefront_lab --dbuser=root --dbpass='' --dbhost=127.0.0.1:3306 --skip-check
wp config set WP_HOME http://127.0.0.1:8888 --path="$SF_WP_DIR"
wp config set WP_SITEURL http://127.0.0.1:8888 --path="$SF_WP_DIR"
wp config set CODELA_LAB_ISOLATED true --raw --path="$SF_WP_DIR"
wp config set DISABLE_WP_CRON true --raw --path="$SF_WP_DIR"
wp config set AUTOMATIC_UPDATER_DISABLED true --raw --path="$SF_WP_DIR"
wp config set WP_HTTP_BLOCK_EXTERNAL true --raw --path="$SF_WP_DIR"
wp config set WP_ACCESSIBLE_HOSTS 127.0.0.1 --path="$SF_WP_DIR"
wp config set WP_ENVIRONMENT_TYPE local --path="$SF_WP_DIR"
SF_ADMIN_PASSWORD="$(php -r 'echo bin2hex(random_bytes(24));')"
printf '%s\n' "$SF_ADMIN_PASSWORD" | wp core install --path="$SF_WP_DIR" --url=http://127.0.0.1:8888 \
  --title='Disposable migration lab' --admin_user=ci-admin --admin_email=admin@example.test --skip-email \
  --prompt=admin_password 2>&1 | \
  SF_STREAM_REDACTION_PASSWORD="$SF_ADMIN_PASSWORD" python3 /opt/lab/redact-stream.py > "$SF_REPORT_DIR/core-install.log"
wp eval-file /opt/lab/runtime-check.php --path="$SF_WP_DIR"
wp option update woocommerce_allow_tracking no --path="$SF_WP_DIR"
cp -a /opt/deps/woocommerce "$SF_WP_DIR/wp-content/plugins/"
cp -a /input/plugin "$SF_WP_DIR/wp-content/plugins/codela-commerce-toolkit"
cp -a /input/theme "$SF_WP_DIR/wp-content/themes/codela-storefront"
mkdir -p /work/theme-source/tests
cp /input/tests/wordpress-{layout.php,layout.cjs,commerce.cjs} /work/theme-source/tests/
wp plugin activate woocommerce --path="$SF_WP_DIR"
wp plugin activate codela-commerce-toolkit --path="$SF_WP_DIR"
wp theme activate codela-storefront --path="$SF_WP_DIR"
wp rewrite structure '/%postname%/' --path="$SF_WP_DIR"
wp eval-file /work/theme-source/tests/wordpress-layout.php --path="$SF_WP_DIR"
python3 - <<'PY'
import json, os, re
from pathlib import Path
from urllib.parse import urlsplit
report=Path(os.environ['SF_REPORT_DIR'])
seed=json.loads((report/'layout-seed.json').read_text())
for key in ('order','simple','variable','checkout','account'):
    value=seed[key]; parts=urlsplit(value)
    assert value.startswith('http://127.0.0.1:8888/') and parts.scheme=='http' and parts.netloc=='127.0.0.1:8888', key
sources={name:os.environ[name] for name in ('SF_THEME_SOURCE','SF_PLUGIN_SOURCE','SF_LAB_SOURCE')}
assert all(re.fullmatch('[0-9a-f]{40}', value) for value in sources.values())
sources.update(versions=seed['versions'],engine=os.environ['SF_ENGINE'],network='none',fake_data_only=True)
(report/'sources.json').write_text(json.dumps(sources,indent=2))
PY
PHP_CLI_SERVER_WORKERS=4 php -S 127.0.0.1:8888 -t "$SF_WP_DIR" /opt/lab/router.php > "$SF_REPORT_DIR/server.log" 2>&1 &
SERVER_PID=$!
ready=0
for attempt in $(seq 1 40); do
  if curl --fail --silent --noproxy '*' http://127.0.0.1:8888/ > /dev/null; then ready=1; break; fi
  sleep 1
done
test "$ready" = 1
export NODE_OPTIONS='--require /opt/lab/browser-guard.cjs'
node - <<'JS'
const fs=require('node:fs'),pw=require('playwright');
(async()=>{const b=await pw[process.env.SF_ENGINE].launch();fs.writeFileSync(process.env.SF_REPORT_DIR+'/browser-version.json',JSON.stringify({playwright:require('playwright/package.json').version,engine:process.env.SF_ENGINE,version:b.version()}));await b.close();})().catch(e=>{console.error(e);process.exitCode=1});
JS
# Keep all three independent outcomes even when a preceding suite fails.
set +e
# Created only now, inside the offline runtime. Never a CLI argument or report value.
SF_TEST_USERNAME=layout-customer
SF_TEST_PASSWORD="$(php -r 'echo bin2hex(random_bytes(24));')"
SF_TEST_USERNAME="$SF_TEST_USERNAME" SF_TEST_PASSWORD="$SF_TEST_PASSWORD" SF_FIXTURE_LOGIN_PHASE=prepare \
  wp eval-file /opt/lab/fixture-login.php --path="$SF_WP_DIR" > "$SF_REPORT_DIR/fixture-login.log" 2>&1; fixture_prepare=$?
layout=125
if [ "$fixture_prepare" = 0 ]; then
  SF_TEST_USERNAME="$SF_TEST_USERNAME" SF_TEST_PASSWORD="$SF_TEST_PASSWORD" \
    timeout 240 node /work/theme-source/tests/wordpress-layout.cjs > "$SF_REPORT_DIR/layout.log" 2>&1; layout=$?
fi
SF_FIXTURE_LOGIN_PHASE=restore wp eval-file /opt/lab/fixture-login.php --path="$SF_WP_DIR" >> "$SF_REPORT_DIR/fixture-login.log" 2>&1; fixture_restore=$?
commerce=125
if [ "$fixture_restore" = 0 ]; then
  timeout 240 node /work/theme-source/tests/wordpress-commerce.cjs > "$SF_REPORT_DIR/commerce.log" 2>&1; commerce=$?
fi
wp eval-file /opt/lab/order-setup.php --path="$SF_WP_DIR" > "$SF_REPORT_DIR/order-setup.log" 2>&1; order_setup=$?
checkout=125
if [ "$order_setup" = 0 ]; then timeout 150 node /opt/lab/checkout.cjs > "$SF_REPORT_DIR/checkout.log" 2>&1; checkout=$?; fi
printf '{"fixture_prepare":%d,"layout":%d,"fixture_restore":%d,"commerce":%d,"order_setup":%d,"checkout":%d}\n' "$fixture_prepare" "$layout" "$fixture_restore" "$commerce" "$order_setup" "$checkout" > "$SF_REPORT_DIR/results.json"
cat "$SF_REPORT_DIR/results.json"
test "$fixture_prepare" = 0 && test "$layout" = 0 && test "$fixture_restore" = 0 && test "$commerce" = 0 && test "$order_setup" = 0 && test "$checkout" = 0
