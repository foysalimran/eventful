#!/usr/bin/env bash
# Reduced TEC-data safety check for CI (the full suite is migration.sh).
#
# One fixture (ct1: The Events Calendar's custom tables in use), one edition,
# the real WP-CLI commands. The Events Calendar's data (posts, meta, terms,
# term meta, term links, comments, comment meta, tec_* tables and TEC's
# options) must have the same checksum before and after each step:
#   migrate run (copy, verify, switch to Standalone) → mode return (back to
#   TEC) → migrate run again → migrate rollback.
# Runs in a throwaway evfsnap_ install (tools/snapshots/isolate.php).
# Left out (reported, see migration/_checksum.php): the option
# tribe_last_generate_rewrite_rules, a timestamp TEC itself rewrites on every
# rewrite-rule flush.
#
# Usage: tools/tests/ci-tec-checksum.sh <free|pro>
# Env (defaults are a Local site on macOS): EVF_PHP, EVF_DB_SOCKET, EVF_WP, EVF_WP_PATH.
set -euo pipefail
ed="${1:?free or pro}"
HERE="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"; S="$HERE/../snapshots"; M="$HERE/migration"
PLUGINS_DIR="$(cd "$HERE/../../.." && pwd)"
EVF_PHP="${EVF_PHP:-$HOME/Library/Application Support/Local/lightning-services/php-8.2.29+0/bin/darwin-arm64/bin/php}"
EVF_DB_SOCKET="${EVF_DB_SOCKET:-$HOME/Library/Application Support/Local/run/EeuAYDcgY/mysql/mysqld.sock}"
EVF_WP="${EVF_WP:-$(command -v wp)}"; EVF_WP_PATH="${EVF_WP_PATH:-$(cd "$PLUGINS_DIR/../.." && pwd)}"
wpcli() { "$EVF_PHP" -d memory_limit=1024M -d error_reporting='E_ALL & ~E_DEPRECATED' -d display_errors=stderr -d mysqli.default_socket="$EVF_DB_SOCKET" "$EVF_WP" --path="$EVF_WP_PATH" --url=http://eventful.local "$@"; }
iso() { wpcli --require="$S/isolate.php" "$@"; }
plugin=$([ "$ed" = pro ] && echo eventful-pro || echo eventful)
status=0
ok()   { echo "ok   $*"; }
fail() { echo "FAIL $*"; status=1; }
state() { EVF_EDITION=$ed EVF_FIXTURE=ct1 iso --skip-themes --user=evfsnap eval-file "$M/_checksum.php" 2>/dev/null | tail -n 1; }
field() { php_json="$1" "$EVF_PHP" -r '$d = json_decode( getenv( "php_json" ), true ); echo is_array( $d ) ? $d[ $argv[1] ] : "";' "$2"; }

echo "== $ed / ct1 (TEC checksum, CI)"
EVF_TEARDOWN_CHECK=1 wpcli --skip-plugins --skip-themes eval-file "$S/teardown.php" >/dev/null
iso core install --title=t --admin_user=evfsnap --admin_password="$(openssl rand -hex 12)" --admin_email=e@example.invalid --skip-email >/dev/null
iso option update evfsnap_harness 1 >/dev/null
iso option update permalink_structure '/%postname%/' >/dev/null
iso option update eventful_settings '{"clean_up_data":false}' --format=json >/dev/null   # existing install → TEC mode
iso --skip-themes plugin activate the-events-calendar "$plugin" >/dev/null
EVF_EDITION=$ed EVF_FIXTURE=ct1 iso --skip-themes --user=evfsnap eval-file "$M/_fixtures.php" >/dev/null

base="$(state)"; c0="$(field "$base" tec)"; t0="$(field "$base" rewrite_ts)"
[ -n "$c0" ] && [ "$(field "$base" mode)" = tec ] && [ "$(field "$base" copies)" = 0 ] && ok "fixtures: TEC mode, no copies, checksum $c0" || fail "fixtures  [$base]"

step() { # label, expected mode, expected copies (">0" or "0"), wp-cli args...
  local label="$1" mode="$2" copies="$3"; shift 3
  local out; out="$(iso --skip-themes "$@" 2>&1)" || { fail "$label: command failed  [$out]"; return; }
  local now; now="$(state)"
  local c; c="$(field "$now" copies)"
  if [ "$(field "$now" tec)" != "$c0" ]; then fail "$label: The Events Calendar's data CHANGED  [$now]"; return; fi
  if [ "$(field "$now" mode)" != "$mode" ]; then fail "$label: mode $(field "$now" mode), expected $mode"; return; fi
  if [ "$copies" = ">0" ] && [ "${c:-0}" -le 0 ]; then fail "$label: no copies"; return; fi
  if [ "$copies" = "0" ] && [ "${c:-1}" != 0 ]; then fail "$label: $c copies left"; return; fi
  local ts=""; [ "$(field "$now" rewrite_ts)" != "$t0" ] && ts=" (TEC's own rewrite-flush timestamp updated)"
  ok "$label: TEC checksum unchanged, mode $mode, copies $c$ts"
}
step "migrate run (copy, verify, switch)" standalone ">0" eventful migrate run --yes
step "mode return (back to TEC)"         tec        ">0" eventful mode return --yes
step "migrate run again"                 standalone ">0" eventful migrate run --yes
step "migrate rollback"                  tec        "0"  eventful migrate rollback --yes

wpcli --skip-plugins --skip-themes eval-file "$S/teardown.php" >/dev/null
[ $status = 0 ] && echo "-- TEC checksum ($ed): passed" || echo "-- TEC checksum ($ed): FAILED"
exit $status
