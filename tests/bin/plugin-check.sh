#!/usr/bin/env bash
#
# Run WordPress Plugin Check on a release zip, with the PHP and WP-CLI on the PATH
# (in CI: shivammathur/setup-php).
#
# Usage: tests/bin/plugin-check.sh <zip>
#
# Needs php (with mysqli), wp (WP-CLI), and MySQL on 127.0.0.1:3306 (user root,
# password root, database wordpress_test).
# PC_WP_DIR (default /tmp/plugin-check/wordpress) can point to a ready WordPress copy.
# Fails when the report has an ERROR. Warnings are listed but don't fail.
#
set -euo pipefail

ZIP=$(cd "$(dirname "$1")" && pwd)/$(basename "$1")
SLUG=$(basename "$ZIP" .zip)
WP_DIR=${PC_WP_DIR:-/tmp/plugin-check/wordpress}
REPORT=${PC_REPORT:-/tmp/plugin-check/report.csv}

mkdir -p "$WP_DIR" "$(dirname "$REPORT")"

(
	set -e
	cd "$WP_DIR"
	[ -f wp-includes/version.php ] || wp core download --quiet
	[ -f wp-config.php ] || wp config create --dbname=wordpress_test --dbuser=root --dbpass=root --dbhost=127.0.0.1 --skip-check
	wp core is-installed || wp core install --url=http://localhost --title="Plugin Check" --admin_user=admin --admin_password=password --admin_email=admin@example.com --skip-email
	wp plugin is-installed plugin-check || wp plugin install plugin-check
	wp plugin activate plugin-check
	wp plugin install "$ZIP" --force
	echo "WordPress $(wp core version), Plugin Check $(wp plugin get plugin-check --field=version)"
	wp plugin check "$SLUG" --format=csv --fields=line,column,type,code,message
) > "$REPORT"

cat "$REPORT"

ERRORS=$(grep -c ',ERROR,' "$REPORT" || true)
WARNINGS=$(grep -c ',WARNING,' "$REPORT" || true)
echo
echo "Plugin Check: $ERRORS errors, $WARNINGS warnings."
[ "$ERRORS" -eq 0 ]
