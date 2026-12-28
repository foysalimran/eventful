#!/usr/bin/env bash
# Migration timing (G9) in the throwaway evfsnap_ install: N events created
# through The Events Calendar's API, then `wp eventful migrate run` (batches
# of 50), verify and rollback, each timed. Usage: migration-perf.sh [N] [free|pro]
set -euo pipefail
HERE="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"; S="$HERE/../snapshots"; M="$HERE/migration"
PLUGINS_DIR="$(cd "$HERE/../../.." && pwd)"
EVF_PHP="${EVF_PHP:-$HOME/Library/Application Support/Local/lightning-services/php-8.2.29+0/bin/darwin-arm64/bin/php}"
EVF_DB_SOCKET="${EVF_DB_SOCKET:-$HOME/Library/Application Support/Local/run/EeuAYDcgY/mysql/mysqld.sock}"
EVF_WP="${EVF_WP:-$(command -v wp)}"; EVF_WP_PATH="${EVF_WP_PATH:-$(cd "$PLUGINS_DIR/../.." && pwd)}"
wpcli() { "$EVF_PHP" -d memory_limit=512M -d error_reporting='E_ALL & ~E_DEPRECATED' -d display_errors=stderr -d mysqli.default_socket="$EVF_DB_SOCKET" "$EVF_WP" --path="$EVF_WP_PATH" --url=http://eventful.local "$@"; }
iso() { wpcli --require="$S/isolate.php" "$@"; }
n="${1:-2000}"; ed="${2:-free}"; plugin=$([ "$ed" = pro ] && echo eventful-pro || echo eventful)
EVF_TEARDOWN_CHECK=1 wpcli --skip-plugins --skip-themes eval-file "$S/teardown.php" >/dev/null
iso core install --title=t --admin_user=evfsnap --admin_password="$(openssl rand -hex 12)" --admin_email=e@example.invalid --skip-email >/dev/null
iso option update evfsnap_harness 1 >/dev/null
iso option update permalink_structure '/%postname%/' >/dev/null
iso option update eventful_settings '{"clean_up_data":false}' --format=json >/dev/null
iso --skip-themes plugin activate the-events-calendar "$plugin" >/dev/null
EVF_PERF_EVENTS="$n" iso --skip-themes --user=evfsnap eval-file "$M/_perf-fixtures.php"
log="$(mktemp "${TMPDIR:-/tmp}/evfperf.XXXXXX")"
t() { local t0; t0=$(date +%s); "$@" > "$log" 2>&1 || { cat "$log"; exit 1; }; echo $(( $(date +%s) - t0 )); }
s_run=$(t iso --skip-themes eventful migrate run --yes)
grep -E "^Run |^  (category|venue|organizer|event|comment) " "$log" || true
s_verify=$(t iso --skip-themes eventful migrate verify)
s_back=$(t iso --skip-themes eventful migrate rollback --yes)
batches=$(iso --skip-themes eventful migrate status --format=json | "$EVF_PHP" -r '$d=json_decode(stream_get_contents(STDIN),true); echo $d["state"]["batches"];')
echo "== $ed, $n events: run (copy + verify + switch) ${s_run}s; verify again ${s_verify}s; rollback ${s_back}s; rollback batches ${batches}"
rm -f "$log"
wpcli --skip-plugins --skip-themes eval-file "$S/teardown.php" >/dev/null
