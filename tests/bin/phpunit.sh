#!/usr/bin/env bash
#
# Run the PHPUnit tests with the PHP on the PATH (in CI: shivammathur/setup-php).
#
# Usage: tests/bin/phpunit.sh <php> <wp> <wc>
#   php  PHP version the job asked for, e.g. 7.4 or 8.4. The script stops if the
#        PHP on the PATH is another version.
#   wp   WordPress branch, e.g. 6.4 or 7.2. The newest release of that branch is used,
#        for both WordPress core and the WordPress test library (wp-phpunit).
#   wc   WooCommerce release, e.g. 8.0.0, or "latest" for the latest stable release.
#
# Needs php (with mysqli), composer, curl, tar and unzip, and MySQL on
# 127.0.0.1:3306 (user root, password root, database wordpress_test).
# WP_CORE_DIR (default /tmp/wp-tests/<wp>/wordpress) can point to a ready WordPress copy.
#
set -euo pipefail

if [ $# -lt 3 ]; then
	echo "Usage: $0 <php> <wp> <wc>"
	exit 1
fi

PHP_VERSION=$1
WP_BRANCH=$2
WC_VERSION=$3

ROOT=$(cd "$(dirname "$0")/../.." && pwd)
export WP_CORE_DIR=${WP_CORE_DIR:-/tmp/wp-tests/$WP_BRANCH/wordpress}
WC_DIR=$WP_CORE_DIR/wp-content/plugins/woocommerce

cd "$ROOT"

ACTUAL_PHP=$(php -r 'echo PHP_MAJOR_VERSION . "." . PHP_MINOR_VERSION;')
if [ "$ACTUAL_PHP" != "$PHP_VERSION" ]; then
	echo "PHP $PHP_VERSION was asked for, but php on the PATH is $ACTUAL_PHP."
	exit 1
fi
php -r 'echo "PHP ", PHP_VERSION, PHP_EOL;'

# Composer dependencies for the PHP version under test, with the test library of the WordPress branch.
# composer.json is changed only while the dependencies are resolved.
cp composer.json /tmp/composer.json.orig
trap 'cp /tmp/composer.json.orig "$ROOT/composer.json"' EXIT
composer config platform.php "$(php -r 'echo PHP_VERSION;')"
composer require --dev --no-update --no-interaction "wp-phpunit/wp-phpunit:$WP_BRANCH.*"
composer update --no-interaction --no-progress --prefer-dist
cp /tmp/composer.json.orig composer.json

# WordPress core, same release as the test library.
WP_VERSION=$(composer show wp-phpunit/wp-phpunit --format=json | php -r '$p = json_decode( stream_get_contents( STDIN ) ); echo $p->versions[0];')
WP_VERSION=${WP_VERSION%.0}
if [ ! -f "$WP_CORE_DIR/wp-includes/version.php" ]; then
	mkdir -p "$WP_CORE_DIR"
	echo "Downloading WordPress $WP_VERSION"
	curl -fsSL "https://wordpress.org/wordpress-$WP_VERSION.tar.gz" | tar -xz --strip-components=1 -C "$WP_CORE_DIR"
fi

# WooCommerce.
if [ ! -f "$WC_DIR/woocommerce.php" ]; then
	if [ "$WC_VERSION" = "latest" ]; then
		WC_URL=https://github.com/woocommerce/woocommerce/releases/latest/download/woocommerce.zip
	else
		WC_URL=https://github.com/woocommerce/woocommerce/releases/download/$WC_VERSION/woocommerce.zip
	fi
	echo "Downloading $WC_URL"
	curl -fsSL -o /tmp/woocommerce.zip "$WC_URL"
	mkdir -p "$WP_CORE_DIR/wp-content/plugins"
	unzip -q -o /tmp/woocommerce.zip -d "$WP_CORE_DIR/wp-content/plugins/"
	rm /tmp/woocommerce.zip
fi

echo "WordPress $(grep -oP "wp_version = '\K[^']+" "$WP_CORE_DIR/wp-includes/version.php"), WooCommerce $(grep -m1 -oP '^\s*\*\s*Version:\s*\K\S+' "$WC_DIR/woocommerce.php")"

export WP_DB_HOST="${WP_DB_HOST:-127.0.0.1}" WP_DB_USER="${WP_DB_USER:-root}"
export WP_DB_PASSWORD="${WP_DB_PASSWORD:-root}" WP_DB_NAME="${WP_DB_NAME:-wordpress_test}"

php -d error_reporting=E_ALL -d display_errors=On vendor/bin/phpunit
