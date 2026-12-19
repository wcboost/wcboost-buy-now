#!/usr/bin/env bash
#
# Start PHP in the official php:<version>-cli Docker image and put a `php` wrapper
# for it on the PATH of the next GitHub Actions steps. Used by the e2e job, so the
# test site runs on that PHP version without third-party actions.
#
# Usage: tests/bin/php-docker.sh <php>
#
set -euo pipefail

PHP_VERSION=$1
ROOT=$(cd "$(dirname "$0")/../.." && pwd)
CONTAINER=wcboost-php
BIN_DIR=${RUNNER_TEMP:-/tmp}/php-docker-bin

docker rm -f "$CONTAINER" > /dev/null 2>&1 || true
docker run --name "$CONTAINER" -d --network host -v "$ROOT:$ROOT" -w "$ROOT" "php:$PHP_VERSION-cli" sleep infinity > /dev/null

mkdir -p "$BIN_DIR"
cat > "$BIN_DIR/php" <<SH
#!/bin/sh
exec docker exec -i -w "\$PWD" $CONTAINER php "\$@"
SH
chmod +x "$BIN_DIR/php"

if [ -n "${GITHUB_PATH:-}" ]; then
	echo "$BIN_DIR" >> "$GITHUB_PATH"
fi

"$BIN_DIR/php" -v | head -1
"$BIN_DIR/php" -m | grep -qi pdo_sqlite && echo "pdo_sqlite: yes"
