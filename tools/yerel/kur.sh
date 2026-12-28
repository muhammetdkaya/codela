#!/usr/bin/env bash
# Yerel deneme mağazası: gerçek WordPress, WooCommerce, bu depodaki eklenti ve Storefront teması.
# Panel ve Merkez testleri burada koşar, sayfalara tools/yerel/foto.py ile bakılır. Yeniden çalıştırmak güvenlidir.
# Ayrıntı: docs/2.1/devir.md. Müşteri sitesinde ya da codela.dev'de çalıştırılmaz.
#
#   tools/yerel/kur.sh          kurar ve sunucuyu açar
#   tools/yerel/kur.sh ac       yalnız veritabanını ve sunucuyu açar (makine yeniden başladıysa)
set -euo pipefail

REPO=$(cd "$(dirname "$0")/../.." && pwd)
YER=${YER:-/tmp/codela-yerel} PORT=${PORT:-8899} DB_PORT=${DB_PORT:-3398}
TEMA=${TEMA:-$REPO/../codela-storefront/theme/codela-storefront}
WORDPRESS=${WORDPRESS:-7.1.3} WOOCOMMERCE=${WOOCOMMERCE:-11.2.1}
SITE=$YER/site URL=http://127.0.0.1:$PORT
fail() { echo "HATA: $*" >&2; exit 1; }

command -v php >/dev/null && command -v mariadbd >/dev/null && command -v unzip >/dev/null || fail "Önce kur: apt-get install -y unzip mariadb-server php-cli php-mysql php-gd php-mbstring php-zip php-xml php-curl php-intl"
[ -f "$TEMA/style.css" ] || fail "Tema bulunamadı: $TEMA. codela-storefront deposunu bu deponun yanına klonla ya da TEMA=... ver."
mkdir -p "$YER"

indir() { [ -s "$2" ] || { curl -fsSL --retry 3 -o "$2.yarim" "$1" && mv "$2.yarim" "$2"; } || fail "İnmedi: $1"; }
indir https://github.com/wp-cli/wp-cli/releases/download/v2.12.0/wp-cli-2.12.0.phar "$YER/wp.phar"
cat > "$YER/wp" <<WP
#!/usr/bin/env bash
exec php -d memory_limit=1G "$YER/wp.phar" --allow-root --path="$SITE" "\$@"
WP
chmod +x "$YER/wp"
wp() { "$YER/wp" "$@"; }

veritabani() {
	mariadb -S "$YER/db.sock" -e 'select 1' >/dev/null 2>&1 && return
	[ -d "$YER/db/mysql" ] || mariadb-install-db --datadir="$YER/db" --auth-root-authentication-method=normal --skip-test-db >/dev/null
	setsid nohup mariadbd --user="$(id -un)" --datadir="$YER/db" --socket="$YER/db.sock" --pid-file="$YER/db.pid" --port="$DB_PORT" --bind-address=127.0.0.1 >"$YER/db.log" 2>&1 </dev/null &
	for _ in $(seq 30); do sleep 1; mariadb -S "$YER/db.sock" -e 'select 1' >/dev/null 2>&1 && return; done
	fail "Veritabanı açılmadı: $YER/db.log"
}
sunucu() {
	curl -s -o /dev/null --max-time 5 "$URL/wp-login.php" && return
	# Deneme mağazalarının adresini (/deneme/<mağaza>/) bu yönlendirici çözer.
	PHP_CLI_SERVER_WORKERS=4 setsid nohup php -d memory_limit=512M -d upload_max_filesize=32M -d post_max_size=64M -S "127.0.0.1:$PORT" -t "$SITE" "$REPO/tools/fixtures/deneme-router.php" >"$YER/web.log" 2>&1 </dev/null &
	sleep 2
}

veritabani
if [ "${1:-}" != ac ]; then
	if [ ! -f "$SITE/wp-load.php" ]; then
		indir "https://github.com/WordPress/WordPress/archive/refs/tags/$WORDPRESS.zip" "$YER/wordpress-$WORDPRESS.zip"
		rm -rf "$YER/ac" && unzip -q "$YER/wordpress-$WORDPRESS.zip" -d "$YER/ac" && mv "$YER/ac/WordPress-$WORDPRESS" "$SITE" && rm -rf "$YER/ac"
	fi
	if [ ! -d "$SITE/wp-content/plugins/woocommerce" ]; then
		indir "https://github.com/woocommerce/woocommerce/releases/download/$WOOCOMMERCE/woocommerce.zip" "$YER/woocommerce-$WOOCOMMERCE.zip"
		unzip -q "$YER/woocommerce-$WOOCOMMERCE.zip" -d "$SITE/wp-content/plugins"
	fi
	# Eklenti ve tema kopyalanmaz: depodaki değişiklik hemen görünür.
	ln -sfn "$REPO/codela-commerce-toolkit" "$SITE/wp-content/plugins/codela-commerce-toolkit"
	ln -sfn "$REPO/codela-merkez" "$SITE/wp-content/plugins/codela-merkez"
	ln -sfn "$(cd "$TEMA" && pwd)" "$SITE/wp-content/themes/codela-storefront"
	mariadb -S "$YER/db.sock" -e "create database if not exists wp; create user if not exists 'wp'@'127.0.0.1' identified by 'wp'; grant all on wp.* to 'wp'@'127.0.0.1'; create user if not exists 'wp'@'localhost' identified by 'wp'; grant all on wp.* to 'wp'@'localhost';"
	[ -f "$SITE/wp-config.php" ] || wp config create --dbname=wp --dbuser=wp --dbpass=wp --dbhost="127.0.0.1:$DB_PORT" --extra-php <<<"define( 'WP_HOME', '$URL' ); define( 'WP_SITEURL', '$URL' ); define( 'DISABLE_WP_CRON', true );"
	[ -s "$YER/sifre" ] || openssl rand -hex 12 > "$YER/sifre"
	wp core is-installed 2>/dev/null || wp core install --url="$URL" --title="Deneme Mağazası" --admin_user=yonetici --admin_password="$(cat "$YER/sifre")" --admin_email=yonetici@example.test --skip-email
	wp theme activate codela-storefront
	wp plugin activate woocommerce codela-commerce-toolkit codela-merkez
	# Testler Türkçe cümle bekler. wordpress.org kapalıysa WordPress'in kendi çevirisi inmez; boş bir dosya dili yine de seçtirir.
	wp language core install tr_TR --activate >/dev/null 2>&1 || {
		mkdir -p "$SITE/wp-content/languages"; echo "<?php return [ 'messages' => [] ];" > "$SITE/wp-content/languages/tr_TR.l10n.php"; wp option update WPLANG tr_TR
	}
	for _ in $(seq 20); do wp codela kurulum && break; done
	wp rewrite structure '/%postname%/' --hard >/dev/null 2>&1 || true
	wp user get magaza >/dev/null 2>&1 || wp user create magaza magaza@example.test --role=codela_store_owner --user_pass="$(cat "$YER/sifre")"
	wp user get musteri >/dev/null 2>&1 || wp user create musteri musteri@example.test --role=customer --user_pass="$(cat "$YER/sifre")"
	wp eval '$s = (array) get_option( "codela_settings", [] ); $s[ Codela\Includes\StoreApp::SETTING ] = 1; update_option( "codela_settings", $s ); update_option( "woocommerce_coming_soon", "no" );'
fi
sunucu
echo "Hazır: $URL/panel/ · kullanıcılar: magaza (mağaza sahibi), yonetici, musteri · şifre: $YER/sifre · WP-CLI: $YER/wp"
