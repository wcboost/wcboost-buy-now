#!/usr/bin/env bash
#
# Build the release zip from the files committed to git, leaving out everything
# that matches .distignore (same pattern rules as .gitignore).
#
# Usage: tests/bin/build-zip.sh [output dir]   (default: build-zip)
# Creates <output dir>/wcboost-buy-now.zip with a wcboost-buy-now/ folder inside.
#
set -euo pipefail

SLUG=wcboost-buy-now
ROOT=$(cd "$(dirname "$0")/../.." && pwd)
OUT=${1:-$ROOT/build-zip}
mkdir -p "$OUT"
OUT=$(cd "$OUT" && pwd)

cd "$ROOT"
rm -rf "${OUT:?}/$SLUG" "$OUT/$SLUG.zip"
mkdir -p "$OUT/$SLUG"

comm -23 \
	<(git ls-files | sort) \
	<(git ls-files --cached --ignored --exclude-from=.distignore | sort) \
	| tr '\n' '\0' | xargs -0 cp --parents -t "$OUT/$SLUG"

(cd "$OUT" && zip -qr "$SLUG.zip" "$SLUG")

echo "Built $OUT/$SLUG.zip:"
(cd "$OUT" && find "$SLUG" -type f | sort)
