#!/usr/bin/env bash
# Run only on the ephemeral MariaDB service provisioned by store-setup.yml.
set -euo pipefail
[[ ${GITHUB_ACTIONS:-} == true && "$SITE" == /tmp/kurulum-wp ]]
[[ $(wp --path="$SITE" config get DB_NAME) == kurulum_ci ]]
work=$(mktemp -d)
trap 'rm -rf -- "$work"' EXIT
mkdir -m 700 "$work/backups"
copy="$work/restore"
snapshot() {
  wp --path="$1" eval 'echo wp_json_encode([get_bloginfo("name"), get_option("woocommerce_currency"), get_stylesheet(), CODELA_VERSION, WC_VERSION, wp_count_posts("product")->publish, get_option(CODELA_DEMO_STATE)["done"]]);'
}
echo "P2-3: source snapshot and backup"
before=$(snapshot "$SITE")
backup=$(bash scripts/store-backup.sh backup "$SITE" "$work/backups")
echo "P2-3: isolated extraction and database creation"
start=$(date +%s%N)
bash scripts/store-backup.sh unpack "$backup" "$copy"
# The source config and credentials never travel in the backup. No network salts.
wp --path="$copy" config create --dbname=kurulum_restore --dbuser=root --dbpass=ci-kurulum-local --dbhost=127.0.0.1:3306 --skip-check --skip-salts
wp --path="$copy" config set DISABLE_WP_CRON true --raw
wp --path="$copy" config set WP_HTTP_BLOCK_EXTERNAL true --raw
wp --path="$copy" config set WP_HOME http://127.0.0.1:8898
wp --path="$copy" config set WP_SITEURL http://127.0.0.1:8898
[[ $(wp --path="$copy" config get DB_NAME) == kurulum_restore ]]
wp --path="$copy" db create
echo "P2-3: database import and validation"
wp --path="$copy" db import "$backup/store.sql"
[[ $(wp --path="$copy" db query 'SELECT DATABASE()' --skip-column-names) == kurulum_restore ]]
[[ $(snapshot "$copy") == "$before" ]]
wp --path="$copy" eval-file tools/test-store-setup-wordpress.php final
wp --path="$copy" option add codela_isolation_probe local
[[ $(wp --path="$SITE" eval 'echo get_option("codela_isolation_probe","absent");') == absent ]]
duration=$((($(date +%s%N)-start)/1000000))
echo "P2-3 restore verified: ${duration} ms (separate files and database)" | tee -a "$GITHUB_STEP_SUMMARY"
