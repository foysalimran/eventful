#!/usr/bin/env bash
# Migration tests (D-38): copy The Events Calendar's data into Eventful, for
# Free and Pro, on two fixtures (TEC custom tables in use, and legacy: post
# meta only), in a throwaway evfsnap_ install (the site's own tables are never
# touched). Usage: tools/tests/migration.sh [free|pro|all] [ct1|legacy|all]
set -euo pipefail
# Output is checked with <<< and not `echo | grep -q`: grep -q stops at the first
# match, and under pipefail the closed pipe then counted as a failure now and then.
HERE="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"; S="$HERE/../snapshots"; M="$HERE/migration"
PLUGINS_DIR="$(cd "$HERE/../../.." && pwd)"
EVF_PHP="${EVF_PHP:-$HOME/Library/Application Support/Local/lightning-services/php-8.2.29+0/bin/darwin-arm64/bin/php}"
EVF_DB_SOCKET="${EVF_DB_SOCKET:-$HOME/Library/Application Support/Local/run/EeuAYDcgY/mysql/mysqld.sock}"
EVF_WP="${EVF_WP:-$(command -v wp)}"; EVF_WP_PATH="${EVF_WP_PATH:-$(cd "$PLUGINS_DIR/../.." && pwd)}"
wpcli() { "$EVF_PHP" -d memory_limit=1024M -d error_reporting='E_ALL & ~E_DEPRECATED' -d display_errors=stderr -d mysqli.default_socket="$EVF_DB_SOCKET" "$EVF_WP" --path="$EVF_WP_PATH" --url=http://eventful.local "$@"; }
iso() { wpcli --require="$S/isolate.php" "$@"; }
eds=(free pro); [ "${1:-all}" != all ] && eds=("$1")
fxs=(ct1 legacy); [ "${2:-all}" != all ] && fxs=("$2")
status=0
run() { # file [extra env]
  EVF_EDITION=$ed EVF_FIXTURE=$fx EVF_MODE=tec iso --skip-themes --user=evfsnap eval-file "$M/$1" || status=1
}
for ed in "${eds[@]}"; do
  plugin=$([ $ed = pro ] && echo eventful-pro || echo eventful)
  for fx in "${fxs[@]}"; do
    echo "== $ed / $fx"
    EVF_TEARDOWN_CHECK=1 wpcli --skip-plugins --skip-themes eval-file "$S/teardown.php" >/dev/null
    iso core install --title=t --admin_user=evfsnap --admin_password="$(openssl rand -hex 12)" --admin_email=e@example.invalid --skip-email >/dev/null
    iso option update evfsnap_harness 1 >/dev/null
    iso option update permalink_structure '/%postname%/' >/dev/null
    iso option update eventful_settings '{"clean_up_data":false}' --format=json >/dev/null   # existing install → TEC mode
    iso --skip-themes plugin activate the-events-calendar "$plugin" >/dev/null
    # Fixtures in their own process: TEC writes its custom-table rows on shutdown.
    EVF_EDITION=$ed EVF_FIXTURE=$fx iso --skip-themes --user=evfsnap eval-file "$M/_fixtures.php" || { status=1; continue; }
    [ "$fx" = legacy ] && { EVF_EDITION=$ed EVF_FIXTURE=$fx iso --skip-themes --user=evfsnap eval-file "$M/_legacy.php" || status=1; }
    for f in "$M"/[0-9]*.php; do
      case "$(basename "$f")" in 44-*|45-*|46-*|6[0-9]-*|99-*) continue ;; esac
      # EVF_ONLY='51-*' runs only the matching tests (as standalone.sh).
      if [ -n "${EVF_ONLY:-}" ]; then case "$(basename "$f")" in $EVF_ONLY) ;; *) continue ;; esac; fi
      run "$(basename "$f")"
    done
    # WP-CLI commands (from a clean state: no copies, TEC mode).
    run _reset.php
    out="$(iso --skip-themes eventful migrate preflight 2>&1)" && echo "ok   cli: preflight passes" || { echo "FAIL cli: preflight  [$out]"; status=1; }
    <<<"$out" grep -q "Slugs already used in Eventful (1)" && <<<"$out" grep -q "evfm-conflict-2" && echo "ok   cli: preflight lists the slug conflict and the new slug" || { echo "FAIL cli: slug conflict list  [$out]"; status=1; }
    out="$(iso --skip-themes eventful migrate preflight --format=json 2>&1)"
    <<<"$out" grep -q '"action":"existing_moved"' && echo "ok   cli: preflight json has the slug conflicts" || { echo "FAIL cli: preflight json  [$out]"; status=1; }
    out="$(iso --skip-themes eventful migrate run --yes --dry-run 2>&1)"
    <<<"$out" grep -q "Dry run: nothing is written" && <<<"$(iso --skip-themes eventful migrate status 2>&1)" grep -q "No migration has run" && echo "ok   cli: run --dry-run writes nothing" || { echo "FAIL cli: dry-run  [$out]"; status=1; }
    out="$(iso --skip-themes eventful mode status --format=json 2>&1)"
    <<<"$out" grep -q '"mode":"tec"' && echo "ok   cli: mode status" || { echo "FAIL cli: mode status  [$out]"; status=1; }
    out="$(iso --skip-themes eventful mode choose standalone 2>&1)" && { echo "FAIL cli: mode choose should refuse once chosen  [$out]"; status=1; } || echo "ok   cli: mode choose refuses once a mode is chosen"
    out="$(iso --skip-themes eventful migrate run --yes --batch-size=4 --max-batches=3 2>&1)"
    <<<"$out" grep -q "Run the command again to continue" && echo "ok   cli: run stops after --max-batches" || { echo "FAIL cli: max-batches  [$out]"; status=1; }
    out="$(iso --skip-themes eventful migrate status --format=json 2>&1)"
    <<<"$out" grep -q '"status":"running"' && echo "ok   cli: status shows the unfinished run" || { echo "FAIL cli: status  [$out]"; status=1; }
    out="$(iso --skip-themes eventful migrate run --yes 2>&1)"
    <<<"$out" grep -q "Copied, verified and switched to Standalone" && echo "ok   cli: run resumes, verifies and switches" || { echo "FAIL cli: resume  [$out]"; status=1; }
    out="$(iso --skip-themes eventful migrate preflight 2>&1)" && { echo "FAIL cli: preflight should block in Standalone"; status=1; } || echo "ok   cli: preflight blocked once Standalone is selected"
    out="$(iso --skip-themes eventful migrate verify 2>&1)" && <<<"$out" grep -q "Every copy matches" && echo "ok   cli: verify passes after the run" || { echo "FAIL cli: verify  [$out]"; status=1; }
    diag="$(mktemp "${TMPDIR:-/tmp}/evfdiag.XXXXXX")"
    out="$(iso --skip-themes eventful diagnostics --file="$diag" 2>&1)"
    if grep -q '"status": "done"' "$diag" && ! grep -qi -e 'eventful.local' -e 'e@example.invalid' -e '"evfsnap"' "$diag"; then echo "ok   cli: diagnostics file written, no personal data"; else echo "FAIL cli: diagnostics  [$out]"; status=1; fi
    rm -f "$diag"
    out="$(iso --skip-themes eventful mode return --yes 2>&1)"
    <<<"$out" grep -q "Mode: tec" && echo "ok   cli: mode return keeps the copies, TEC mode" || { echo "FAIL cli: mode return  [$out]"; status=1; }
    out="$(iso --skip-themes eventful migrate rollback --yes 2>&1)"
    <<<"$out" grep -q "Rolled back. Mode: tec" && echo "ok   cli: rollback returns to TEC mode" || { echo "FAIL cli: rollback  [$out]"; status=1; }
    run 99-clean-after-cli.php
    # Old addresses with The Events Calendar deactivated (after a full migration).
    run 44-redirects-prepare.php
    iso --skip-themes plugin deactivate the-events-calendar >/dev/null
    run 45-redirects-without-tec.php
    run 46-tec-aliases.php
    # Uninstall ("Delete all data"), through the plugin's own uninstall.php.
    run 60-uninstall-prepare.php
    iso --skip-themes plugin deactivate "$plugin" >/dev/null
    run 61-uninstall-kept.php
    run 62-uninstall.php
    wpcli --skip-plugins --skip-themes eval-file "$S/teardown.php" >/dev/null
  done
done
exit $status
