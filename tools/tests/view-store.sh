#!/usr/bin/env bash
# View saving (create, edit, partial save, duplicate, bulk, preview, trash) for
# Free and Pro, in TEC mode and in Standalone mode, each in a throwaway evfsnap_
# install (the site's own tables are never touched).
#
#   tools/tests/view-store.sh [free|pro|all] [tec|standalone|all]
#
# Each run writes a normalized transcript to $EVF_OUT_DIR (default:
# a new temp dir) as <edition>-<mode>.json. Compare two directories, for
# example a run on main and a run on a branch, with `diff -r`.
set -euo pipefail
HERE="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"; S="$HERE/../snapshots"
PLUGINS_DIR="$(cd "$HERE/../../.." && pwd)"
EVF_PHP="${EVF_PHP:-$HOME/Library/Application Support/Local/lightning-services/php-8.2.29+0/bin/darwin-arm64/bin/php}"
EVF_DB_SOCKET="${EVF_DB_SOCKET:-$HOME/Library/Application Support/Local/run/EeuAYDcgY/mysql/mysqld.sock}"
EVF_WP="${EVF_WP:-$(command -v wp)}"; EVF_WP_PATH="${EVF_WP_PATH:-$(cd "$PLUGINS_DIR/../.." && pwd)}"
wpcli() { "$EVF_PHP" -d memory_limit=1024M -d error_reporting='E_ALL & ~E_DEPRECATED' -d display_errors=stderr -d mysqli.default_socket="$EVF_DB_SOCKET" "$EVF_WP" --path="$EVF_WP_PATH" --url=http://eventful.local "$@"; }
iso() { wpcli --require="$S/isolate.php" "$@"; }
eds=(free pro); [ "${1:-all}" != all ] && eds=("$1")
modes=(tec standalone); [ "${2:-all}" != all ] && modes=("$2")
OUT="${EVF_OUT_DIR:-$(mktemp -d -t evf-view-store)}"; mkdir -p "$OUT"
status=0
for ed in "${eds[@]}"; do
  plugin=$([ $ed = pro ] && echo eventful-pro || echo eventful)
  for mode in "${modes[@]}"; do
    echo "== $ed ($mode)"
    EVF_TEARDOWN_CHECK=1 wpcli --skip-plugins --skip-themes eval-file "$S/teardown.php" >/dev/null
    iso core install --title=t --admin_user=evfsnap --admin_password="$(openssl rand -hex 12)" --admin_email=e@example.invalid --skip-email >/dev/null
    iso option update evfsnap_harness 1 >/dev/null
    iso option update permalink_structure '/%postname%/' >/dev/null
    if [ "$mode" = tec ]; then
      # Existing-install marker: classified as TEC mode, not "pending" (Mode.php).
      iso option update eventful_settings '{"clean_up_data":false}' --format=json >/dev/null
      iso --skip-themes plugin activate the-events-calendar "$plugin" >/dev/null
    else
      iso --skip-themes plugin activate "$plugin" >/dev/null
    fi
    got="$(iso --skip-themes eval 'echo \ThemeAtelier\EventfulCore\Mode::provider();')"
    echo "mode: $got"
    if [ "$got" != "$mode" ]; then echo "FAIL install is in mode '$got', expected '$mode'"; status=1; fi
    EVF_EDITION=$ed EVF_MODE=$mode EVF_OUT="$OUT/$ed-$mode.json" \
      iso --skip-themes --user=evfsnap eval-file "$HERE/view-store.php" || status=1
    wpcli --skip-plugins --skip-themes eval-file "$S/teardown.php" >/dev/null
  done
done
echo "transcripts: $OUT"
exit $status
