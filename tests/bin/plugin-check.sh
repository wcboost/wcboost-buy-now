#!/usr/bin/env bash
#
# Run WordPress Plugin Check on a release zip, in the official wordpress:cli Docker image.
#
# Usage: tests/bin/plugin-check.sh <zip>
#
# Needs docker, and MySQL on 127.0.0.1:3306 (user root, password root, database wordpress_test).
# PC_WP_DIR (default /tmp/plugin-check/wordpress) can point to a ready WordPress copy.
# Fails when the report has an ERROR. Warnings are listed but don't fail.
#
set -euo pipefail

ZIP=$(cd "$(dirname "$1")" && pwd)/$(basename "$1")
SLUG=$(basename "$ZIP" .zip)
WP_DIR=${PC_WP_DIR:-/tmp/plugin-check/wordpress}
REPORT=${PC_REPORT:-/tmp/plugin-check/report.csv}

mkdir -p "$WP_DIR" "$(dirname "$REPORT")"

docker run --rm --network host -u root \
	-v "$WP_DIR:/var/www/html" -v "$(dirname "$ZIP"):/zips:ro" \
	-e SLUG="$SLUG" \
	wordpress:cli sh -ec '
		[ -f wp-includes/version.php ] || wp core download --allow-root --quiet
		[ -f wp-config.php ] || wp config create --allow-root --dbname=wordpress_test --dbuser=root --dbpass=root --dbhost=127.0.0.1 --skip-check
		wp core is-installed --allow-root || wp core install --allow-root --url=http://localhost --title="Plugin Check" --admin_user=admin --admin_password=password --admin_email=admin@example.com --skip-email
		wp plugin is-installed plugin-check --allow-root || wp plugin install plugin-check --allow-root
		wp plugin activate plugin-check --allow-root
		wp plugin install "/zips/$SLUG.zip" --force --allow-root
		echo "WordPress $(wp core version --allow-root), Plugin Check $(wp plugin get plugin-check --field=version --allow-root)"
		wp plugin check "$SLUG" --allow-root --format=csv --fields=line,column,type,code,message
	' > "$REPORT"

cat "$REPORT"

ERRORS=$(grep -c ',ERROR,' "$REPORT" || true)
WARNINGS=$(grep -c ',WARNING,' "$REPORT" || true)
echo
echo "Plugin Check: $ERRORS errors, $WARNINGS warnings."
[ "$ERRORS" -eq 0 ]
