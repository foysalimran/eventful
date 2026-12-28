#!/usr/bin/env bash
# V1 lab — do events created/edited while TEC is inactive appear correctly
# after TEC is reactivated, and which repair restores them?
#
#   tools/validation/v1-ct1/run.sh [out_dir]
#
# For each method (none, a, b, c, c2) it rebuilds a throwaway WordPress under
# the `evflab_` table prefix from scratch, so every method starts from the
# identical state. The site's own tables are never touched.
set -euo pipefail

HERE="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
OUT="${1:-$HERE/results}"
PLUGINS_DIR="$(cd "$HERE/../../.." && pwd)/.."
EVF_PHP="${EVF_PHP:-$HOME/Library/Application Support/Local/lightning-services/php-8.2.29+0/bin/darwin-arm64/bin/php}"
EVF_DB_SOCKET="${EVF_DB_SOCKET:-$HOME/Library/Application Support/Local/run/EeuAYDcgY/mysql/mysqld.sock}"
EVF_WP="${EVF_WP:-$(command -v wp)}"
EVF_WP_PATH="${EVF_WP_PATH:-$(cd "$PLUGINS_DIR/../.." && pwd)}"
EVF_URL="${EVF_URL:-http://eventful.local}"

wpcli() {
  "$EVF_PHP" -d memory_limit=1024M -d error_reporting='E_ALL & ~E_DEPRECATED' -d display_errors=stderr \
    -d mysqli.default_socket="$EVF_DB_SOCKET" "$EVF_WP" --path="$EVF_WP_PATH" --url="$EVF_URL" "$@"
}
lab() { wpcli --require="$HERE/isolate.php" --skip-themes "$@"; }
teardown() { wpcli --skip-plugins --skip-themes eval-file "$HERE/teardown.php"; }

mkdir -p "$OUT"

build_state() {
  teardown
  lab core install --title="Eventful V1 lab" --admin_user=evflab --admin_password="$(openssl rand -hex 16)" \
    --admin_email=evflab@example.invalid --skip-email >/dev/null
  lab option update evflab_harness 1 >/dev/null
  lab plugin activate the-events-calendar >/dev/null
  lab --user=evflab eval 'echo "";' >/dev/null          # let TEC finish CT1 activation on init
  lab --user=evflab eval-file "$HERE/build-control.php"
  EVF_LABEL="1-control-created" lab --user=evflab eval-file "$HERE/observe.php" >"$OUT/$1-1-control.json"
  lab plugin deactivate the-events-calendar >/dev/null
  lab --require="$HERE/sim-standalone.php" --user=evflab eval-file "$HERE/standalone-edits.php"
  lab plugin activate the-events-calendar >/dev/null
  lab --user=evflab eval 'echo "";' >/dev/null
  EVF_LABEL="2-after-reactivation" lab --user=evflab eval-file "$HERE/observe.php" >"$OUT/$1-2-reactivated.json"
}

for method in none a b b2 c c2; do
  echo "== method $method"
  build_state "$method"
  if [ "$method" != none ]; then
    EVF_REPAIR="$method" lab --user=evflab eval-file "$HERE/repair.php"
    EVF_LABEL="3-after-repair" lab --user=evflab eval-file "$HERE/observe.php" >"$OUT/$method-3-repaired.json"
    EVF_REPAIR="$method" lab --user=evflab eval-file "$HERE/repair.php"
    EVF_LABEL="4-after-second-repair" lab --user=evflab eval-file "$HERE/observe.php" >"$OUT/$method-4-repaired-again.json"
  fi
done
teardown
echo "Results in $OUT"
