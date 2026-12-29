#!/usr/bin/env bash
# Eventful MCP write tools (dry runs, writes, refusals, roles, and the MCP
# server when the MCP Adapter plugin is installed) for Free and Pro, in TEC
# mode and in Standalone mode, each in a throwaway evfsnap_ install (the
# site's own tables are never touched). Uses the snapshot fixtures.
#
#   tools/tests/mcp-write.sh [free|pro|all] [tec|standalone|all]
#
# Needs WordPress 6.9+ (Abilities API). The MCP server checks are skipped when
# wp-content/plugins/mcp-adapter is missing.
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
adapter=""; [ -d "$PLUGINS_DIR/mcp-adapter" ] && adapter="mcp-adapter"
status=0
for ed in "${eds[@]}"; do
  plugin=$([ $ed = pro ] && echo eventful-pro || echo eventful)
  for mode in "${modes[@]}"; do
    echo "== $ed ($mode)"
    EVF_TEARDOWN_CHECK=1 wpcli --skip-plugins --skip-themes eval-file "$S/teardown.php" >/dev/null
    iso core install --title=t --admin_user=evfsnap --admin_password="$(openssl rand -hex 12)" --admin_email=e@example.invalid --skip-email >/dev/null
    iso option update evfsnap_harness 1 >/dev/null
    iso option update permalink_structure '/%postname%/' >/dev/null
    iso option update timezone_string 'America/Chicago' >/dev/null
    if [ "$mode" = tec ]; then
      # Existing-install marker: classified as TEC mode, not "pending" (Mode.php).
      iso option update eventful_settings '{"clean_up_data":false}' --format=json >/dev/null
      iso --skip-themes plugin activate the-events-calendar "$plugin" >/dev/null
      # TEC sets a one-time "guided setup" redirect on activation (30 s transient). Under
      # WP-CLI 3, which loads plugin commands in the admin context, the next `plugin
      # activate` runs that redirect and exits before WordPress saves active_plugins,
      # so the MCP Adapter stayed inactive with no error. An admin opening wp-admin
      # uses it up on a real site; do the same here.
      iso --skip-themes transient delete _tribe_events_activation_redirect >/dev/null
    else
      iso --skip-themes plugin activate "$plugin" >/dev/null
    fi
    got="$(iso --skip-themes eval 'echo \ThemeAtelier\EventfulCore\Mode::provider();')"
    echo "mode: $got"
    if [ "$got" != "$mode" ]; then echo "FAIL install is in mode '$got', expected '$mode'"; status=1; fi
    # Fixtures in their own process (TEC writes its custom tables on shutdown).
    EVF_EDITION=$ed EVF_MODE=$mode iso --require="$S/bootstrap.php" --skip-themes --user=evfsnap eval-file "$S/fixtures.php" >/dev/null
    if [ -n "$adapter" ]; then
      # The MCP server checks need it; never skip them quietly when it is installed.
      out="$(iso --skip-themes plugin activate "$adapter" 2>&1)" || true
      if ! iso --skip-themes plugin is-active "$adapter" >/dev/null 2>&1; then
        echo "FAIL the MCP Adapter is installed but did not stay active ($ed, $mode): $out"
        echo "     active_plugins: $(iso --skip-themes option get active_plugins --format=json 2>&1 | tail -1)"
        status=1
      fi
    fi
    EVF_EDITION=$ed EVF_MODE=$mode iso --skip-themes --user=evfsnap eval-file "$HERE/mcp-write.php" || status=1
    # The same install with the trash switched off: trash-items and the admin's own
    # "move to the trash" must refuse.
    EVF_EDITION=$ed EVF_MODE=$mode iso --exec="define( 'EMPTY_TRASH_DAYS', 0 );" --skip-themes --user=evfsnap eval-file "$HERE/trash-off.php" || status=1
    wpcli --skip-plugins --skip-themes eval-file "$S/teardown.php" >/dev/null
  done
done
exit $status
