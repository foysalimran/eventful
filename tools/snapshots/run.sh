#!/usr/bin/env bash
# Eventful HTML snapshot harness.
#
#   tools/snapshots/run.sh baseline [EDITION|all|tec|standalone]   write baselines
#   tools/snapshots/run.sh check    [EDITION|all|tec|standalone]   render + diff (exit 1 on diff)
#   tools/snapshots/run.sh parity   [free|pro]   compare Standalone vs TEC baselines (normalized)
#
# Editions: free, pro (The Events Calendar active, TEC mode) and
# free-standalone, pro-standalone (no TEC installed/active, Standalone mode,
# same fixtures written through Eventful's own data layer).
#
# Runs against a throwaway WordPress install in the same database under the
# `evfsnap_` table prefix (see isolate.php). The site's own tables are never
# touched. Set EVF_KEEP=1 to keep the throwaway install for debugging.
#
# Defaults target the eventful.local Local site; override with env vars:
#   EVF_PHP, EVF_DB_SOCKET, EVF_WP (wp-cli path), EVF_WP_PATH, EVF_URL
set -euo pipefail

MODE="${1:-check}"
WHICH="${2:-all}"

HERE="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
FREE_DIR="$(cd "$HERE/../.." && pwd)"
PLUGINS_DIR="$(cd "$FREE_DIR/.." && pwd)"

EVF_PHP="${EVF_PHP:-$HOME/Library/Application Support/Local/lightning-services/php-8.2.29+0/bin/darwin-arm64/bin/php}"
EVF_DB_SOCKET="${EVF_DB_SOCKET:-$HOME/Library/Application Support/Local/run/EeuAYDcgY/mysql/mysqld.sock}"
EVF_WP="${EVF_WP:-$(command -v wp)}"
EVF_WP_PATH="${EVF_WP_PATH:-$(cd "$PLUGINS_DIR/../.." && pwd)}"
EVF_URL="${EVF_URL:-http://eventful.local}"

wpcli() {
  "$EVF_PHP" -d memory_limit=1024M -d error_reporting='E_ALL & ~E_DEPRECATED' -d display_errors=stderr \
    -d mysqli.default_socket="$EVF_DB_SOCKET" "$EVF_WP" --path="$EVF_WP_PATH" --url="$EVF_URL" "$@"
}
iso() { wpcli --require="$HERE/isolate.php" "$@"; }

teardown() { wpcli --skip-plugins --skip-themes eval-file "$HERE/teardown.php"; }

baseline_dir() {
  case "$1" in
    free)            echo "$FREE_DIR/tools/snapshots/baseline/free" ;;
    pro)             echo "$PLUGINS_DIR/eventful-pro/tools/snapshots/baseline/pro" ;;
    free-standalone) echo "$FREE_DIR/tools/snapshots/baseline/free-standalone" ;;
    pro-standalone)  echo "$PLUGINS_DIR/eventful-pro/tools/snapshots/baseline/pro-standalone" ;;
  esac
}

render_edition() { # edition-name out_dir
  local name="$1" out="$2" plugin pass ed mode
  ed="${name%-standalone}"
  mode=$([ "$name" = "$ed" ] && echo tec || echo standalone)
  export EVF_MODE="$mode"
  plugin=$([ "$ed" = pro ] && echo eventful-pro || echo eventful)
  pass="$(openssl rand -hex 16)"

  EVF_TEARDOWN_CHECK=1 teardown
  iso core install --title="Eventful Snapshots" --admin_user=evfsnap --admin_password="$pass" \
    --admin_email=evfsnap@example.invalid --skip-email >/dev/null
  iso option update evfsnap_harness 1 >/dev/null
  iso option update uploads_use_yearmonth_folders 0 >/dev/null
  if [ "$mode" = tec ]; then
    iso --skip-themes plugin activate the-events-calendar "$plugin" >/dev/null
  else
    iso --skip-themes plugin activate "$plugin" >/dev/null
  fi

  EVF_EDITION="$ed" iso --require="$HERE/bootstrap.php" --skip-themes --user=evfsnap eval-file "$HERE/fixtures.php"
  rm -rf "$out"
  local cases
  cases="$(mktemp -d)"
  EVF_EDITION="$ed" EVF_OUT="$out" EVF_CASES="$cases" \
    iso --require="$HERE/bootstrap.php" --skip-themes --user=evfsnap eval-file "$HERE/render.php"

  # Request cases: one process each (AJAX handlers end in die()).
  local f n=0
  for f in "$cases"/*.json; do
    [ -e "$f" ] || continue
    EVF_EDITION="$ed" EVF_CASE_FILE="$f" EVF_CASE_OUT="$out" \
      iso --require="$HERE/bootstrap.php" --require="$HERE/case-pre.php" --skip-themes --user=evfsnap \
      eval-file "$HERE/case.php" || { echo "Case failed: $f" >&2; cat "$f" >&2; exit 1; }
    n=$((n + 1))
  done
  if [ "${EVF_KEEP:-0}" = 1 ]; then echo "Case files kept: $cases"; else rm -rf "$cases"; fi
  echo "Success: $name: ran $n request cases."

  # Read-only compatibility scanner: proves no table changes, snapshots the report.
  EVF_EDITION="$ed" EVF_OUT="$out" iso --require="$HERE/bootstrap.php" --skip-themes --user=evfsnap eval-file "$HERE/scan.php"

  if [ "${EVF_KEEP:-0}" != 1 ]; then teardown; fi
}

if [ "$MODE" = parity ]; then
  ed="${WHICH/all/free}"
  python3 "$HERE/parity.py" "$(baseline_dir "$ed")" "$(baseline_dir "$ed-standalone")"
  exit $?
fi

editions=()
case "$WHICH" in
  free|pro|free-standalone|pro-standalone) editions=("$WHICH") ;;
  all) editions=(free pro free-standalone pro-standalone) ;;
  tec) editions=(free pro) ;;
  standalone) editions=(free-standalone pro-standalone) ;;
  *) echo "Unknown edition: $WHICH" >&2; exit 2 ;;
esac

status=0
for ed in "${editions[@]}"; do
  base="$(baseline_dir "$ed")"
  case "$MODE" in
    baseline)
      render_edition "$ed" "$base"
      echo "Baseline written: $base"
      ;;
    check)
      [ -d "$base" ] || { echo "No baseline for $ed at $base" >&2; exit 2; }
      tmp="$(mktemp -d)"
      render_edition "$ed" "$tmp/out"
      if diff -ru --exclude=_run.json "$base" "$tmp/out" >"$tmp/diff.txt"; then
        echo "[$ed] OK: output identical to baseline."
      else
        echo "[$ed] DIFF: $(grep -c '^[-+][^-+]' "$tmp/diff.txt" || true) changed lines. Full diff: $tmp/diff.txt"
        status=1
      fi
      ;;
    *) echo "Unknown mode: $MODE" >&2; exit 2 ;;
  esac
done
exit $status
