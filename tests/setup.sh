#!/usr/bin/env bash
# Puts WordPress, WooCommerce and this plugin into $WP_DIR and starts the site on localhost:8099.
# Needs PHP with mysqli and a MySQL or MariaDB server. Everything in the database $DB_NAME is deleted.
set -euo pipefail
here=$(cd "$(dirname "$0")/.." && pwd)
WP_DIR=${WP_DIR:-/tmp/amarco-test}
WP_VERSION=${WP_VERSION:-6.8.3}
WC_VERSION=${WC_VERSION:-10.3.0}
export DB_NAME=${DB_NAME:-amarco_test} DB_USER=${DB_USER:-root} DB_PASS=${DB_PASS-root} DB_HOST=${DB_HOST:-127.0.0.1}

if [ ! -f "$WP_DIR/wp-load.php" ]; then
	mkdir -p "$WP_DIR"
	curl -fsSL --retry 3 "https://github.com/WordPress/WordPress/archive/refs/tags/$WP_VERSION.tar.gz" | tar -xz -C "$WP_DIR" --strip-components=1
	curl -fsSL --retry 3 -o /tmp/amarco-wc.zip "https://github.com/woocommerce/woocommerce/releases/download/$WC_VERSION/woocommerce.zip"
	unzip -q /tmp/amarco-wc.zip -d "$WP_DIR/wp-content/plugins"
fi
ln -sfn "$here" "$WP_DIR/wp-content/plugins/amarcheckout"
mkdir -p "$WP_DIR/wp-content/mu-plugins"
cp "$here/tests/mu.php" "$WP_DIR/wp-content/mu-plugins/amarco-test.php"

cat > "$WP_DIR/wp-config.php" <<PHP
<?php
define( 'DB_NAME', '$DB_NAME' );
define( 'DB_USER', '$DB_USER' );
define( 'DB_PASSWORD', '$DB_PASS' );
define( 'DB_HOST', '$DB_HOST' );
define( 'DB_CHARSET', 'utf8mb4' );
define( 'DB_COLLATE', '' );
\$table_prefix = 'wp_';
define( 'WP_DEBUG', true );
define( 'WP_DEBUG_LOG', '$WP_DIR/debug.log' );
define( 'WP_DEBUG_DISPLAY', false );
define( 'WP_HTTP_BLOCK_EXTERNAL', true );
define( 'DISABLE_WP_CRON', true );
define( 'WP_HOME', 'http://localhost:8099' );
define( 'WP_SITEURL', 'http://localhost:8099' );
if ( ! defined( 'ABSPATH' ) ) { define( 'ABSPATH', __DIR__ . '/' ); }
require ABSPATH . 'wp-settings.php';
PHP
rm -f "$WP_DIR/debug.log"
php "$here/tests/site.php" "$WP_DIR" install
php "$here/tests/site.php" "$WP_DIR" activate
php "$here/tests/site.php" "$WP_DIR" seed
WP_DIR="$WP_DIR" PHP_CLI_SERVER_WORKERS=4 nohup php -S localhost:8099 -t "$WP_DIR" "$here/tests/router.php" > /tmp/amarco-server.log 2>&1 &
for _ in $(seq 1 30); do curl -fs --noproxy localhost -o /dev/null http://localhost:8099/ && exit 0; sleep 1; done
echo "The test site did not start." >&2
exit 1
