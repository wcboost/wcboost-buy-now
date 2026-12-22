#!/usr/bin/env bash
# Build a throwaway WordPress + WooCommerce site (SQLite, no MySQL needed) for the e2e tests.
#
# Usage: tests/e2e/bin/setup-env.sh
# Env:   ENV_DIR (default: tests/e2e/.site), WP_VERSION (6.8.3), WC_VERSION (10.3.0 or "latest"), PORT (8899)
set -euo pipefail

E2E_DIR="$(cd "$(dirname "$0")/.." && pwd)"
PLUGIN_DIR="$(cd "$E2E_DIR/../.." && pwd)"
ENV_DIR="${ENV_DIR:-$E2E_DIR/.site}"
WP_VERSION="${WP_VERSION:-6.8.3}"
WC_VERSION="${WC_VERSION:-10.3.0}"
PORT="${PORT:-8899}"
WP="$ENV_DIR/wp"

mkdir -p "$ENV_DIR/src"
cd "$ENV_DIR/src"

[ -d wordpress ] || git clone -q --depth 1 --branch "$WP_VERSION" https://github.com/WordPress/WordPress.git wordpress
[ -d sqlite ] || git clone -q --depth 1 https://github.com/WordPress/sqlite-database-integration.git sqlite
if [ ! -d woocommerce ]; then
	if [ "$WC_VERSION" = "latest" ]; then
		WC_URL=https://github.com/woocommerce/woocommerce/releases/latest/download/woocommerce.zip
	else
		WC_URL=https://github.com/woocommerce/woocommerce/releases/download/$WC_VERSION/woocommerce.zip
	fi
	curl -fsSL -o woocommerce.zip "$WC_URL"
	unzip -q woocommerce.zip && rm woocommerce.zip
fi

# Fresh site on every run.
rm -rf "$WP"
cp -r wordpress "$WP"
rm -rf "$WP/.git"

SQLITE_SRC="$ENV_DIR/src/sqlite/packages/plugin-sqlite-database-integration"
SQLITE_DST="$WP/wp-content/plugins/sqlite-database-integration"
cp -rL "$SQLITE_SRC" "$SQLITE_DST"
sed -e "s#{SQLITE_IMPLEMENTATION_FOLDER_PATH}#$SQLITE_DST#" \
	-e "s#{SQLITE_PLUGIN}#sqlite-database-integration/load.php#" \
	"$SQLITE_SRC/db.copy" > "$WP/wp-content/db.php"

cp -r "$ENV_DIR/src/woocommerce" "$WP/wp-content/plugins/woocommerce"
ln -sfn "$PLUGIN_DIR" "$WP/wp-content/plugins/wcboost-buy-now"
mkdir -p "$WP/wp-content/database"

cat > "$WP/wp-config.php" <<PHP
<?php
define( 'DB_NAME', 'wp' ); define( 'DB_USER', '' ); define( 'DB_PASSWORD', '' ); define( 'DB_HOST', '' );
define( 'DB_CHARSET', 'utf8mb4' ); define( 'DB_COLLATE', '' );
define( 'DB_PATH', __DIR__ . '/wp-content/database/e2e.sqlite' );
foreach ( array( 'AUTH_KEY', 'SECURE_AUTH_KEY', 'LOGGED_IN_KEY', 'NONCE_KEY', 'AUTH_SALT', 'SECURE_AUTH_SALT', 'LOGGED_IN_SALT', 'NONCE_SALT' ) as \$k ) { define( \$k, 'e2e-' . \$k ); }
\$table_prefix = 'wp_';
define( 'WP_DEBUG', true ); define( 'WP_DEBUG_LOG', __DIR__ . '/debug.log' ); define( 'WP_DEBUG_DISPLAY', false );
define( 'WP_HOME', 'http://127.0.0.1:$PORT' ); define( 'WP_SITEURL', 'http://127.0.0.1:$PORT' );
define( 'DISABLE_WP_CRON', true ); define( 'WP_HTTP_BLOCK_EXTERNAL', true );
if ( ! defined( 'ABSPATH' ) ) define( 'ABSPATH', __DIR__ . '/' );
require_once ABSPATH . 'wp-settings.php';
PHP

php "$E2E_DIR/fixtures/install.php" "$WP" "$PORT"
php "$E2E_DIR/fixtures/products.php" "$WP" "$PORT" "$ENV_DIR/ids.json"

echo "Site ready at http://127.0.0.1:$PORT (admin / password)."
echo "Start it with: php -S 127.0.0.1:$PORT -t \"$WP\""
