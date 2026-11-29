#!/usr/bin/env bash
set -euo pipefail
SCRIPT_DIR="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd -P)"
SRC="${1:-$SCRIPT_DIR/../dist}"
LIVE="${MSL_LIVE:-/var/www/cup}"
WWW="${MSL_WWW:-www-data}"
API_SRC="${MSL_API_SRC:-$SCRIPT_DIR/../api}"
PHP_BIN="${PHP_BIN:-php}"
STAMP="$(date -u +%Y%m%dT%H%M%SZ)"
ROOT="$(dirname -- "$LIVE")"
NEXT="$ROOT/.cup-next-$STAMP"
PREV="$ROOT/.cup-prev-$STAMP"
[[ -s "$SRC/index.html" ]] || { echo "missing build: $SRC/index.html" >&2; exit 2; }
[[ -d "$LIVE/api" ]] || { echo "missing live API" >&2; exit 2; }
mkdir -p "$NEXT"
cp -a "$SRC/." "$NEXT/"
for keep in data obs; do
  [[ -e "$LIVE/$keep" ]] && cp -a "$LIVE/$keep" "$NEXT/$keep"
done
if [[ -s "$API_SRC/index.php" ]]; then
  rm -rf "$NEXT/api"
  mkdir -p "$NEXT/api"
  cp -a "$API_SRC/." "$NEXT/api/"
  for keep in config.php config.local.php; do
    [[ -e "$LIVE/api/$keep" ]] && cp -a "$LIVE/api/$keep" "$NEXT/api/$keep"
  done
  echo "api=$API_SRC"
else
  cp -a "$LIVE/api" "$NEXT/api"
  echo "api=live (source tree not found at $API_SRC)"
fi
chown -R "$WWW:$WWW" "$NEXT" 2>/dev/null || true
chmod -R u=rwX,g=rX,o=rX "$NEXT"
mv "$LIVE" "$PREV"
if ! mv "$NEXT" "$LIVE"; then
  mv "$PREV" "$LIVE"
  exit 1
fi
if [[ -s "$LIVE/api/migrate.php" ]]; then
  if ! (cd "$LIVE" && "$PHP_BIN" api/migrate.php >/dev/null); then
    echo "migration failed; rolling back to $PREV" >&2
    mv "$LIVE" "$ROOT/.cup-bad-$STAMP"
    mv "$PREV" "$LIVE"
    exit 1
  fi
fi
echo "$PREV" > "$ROOT/.cup-last-rollback"
echo "deployed=$LIVE"
echo "rollback=$PREV"
