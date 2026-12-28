#!/usr/bin/env bash
# V2 runtime lab: with TEC absent and the TEC-compatible post types registered
# (Approach B Standalone simulation), render events pages through popular
# themes/plugins that check for `tribe_*` post types, and report fatals.
#
#   EVF_V2_DIR=/path/with/plugins-and-themes tools/validation/v2-runtime/run.sh
#
# EVF_V2_DIR/plugins and /themes hold downloaded WordPress.org copies; the
# site's own wp-content folders and tables are never touched.
set -euo pipefail
HERE="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
SIM="$HERE/../v1-ct1/sim-standalone.php"
PLUGINS_DIR="$(cd "$HERE/../../../.." && pwd)"
: "${EVF_V2_DIR:?set EVF_V2_DIR}"
export EVF_V2_DIR
EVF_PHP="${EVF_PHP:-$HOME/Library/Application Support/Local/lightning-services/php-8.2.29+0/bin/darwin-arm64/bin/php}"
EVF_DB_SOCKET="${EVF_DB_SOCKET:-$HOME/Library/Application Support/Local/run/EeuAYDcgY/mysql/mysqld.sock}"
EVF_WP="${EVF_WP:-$(command -v wp)}"
EVF_WP_PATH="${EVF_WP_PATH:-$(cd "$PLUGINS_DIR/../.." && pwd)}"
wpcli() { "$EVF_PHP" -d memory_limit=1024M -d error_reporting='E_ALL & ~E_DEPRECATED' -d display_errors=stderr \
  -d mysqli.default_socket="$EVF_DB_SOCKET" "$EVF_WP" --path="$EVF_WP_PATH" --url=http://eventful.local "$@"; }
lab() { wpcli --require="$HERE/env.php" --require="$SIM" "$@"; }
mkdir -p "$EVF_V2_DIR/mu-plugins"

wpcli --skip-plugins --skip-themes eval-file "$HERE/teardown.php"
lab core install --title="Eventful V2 lab" --admin_user=evflab --admin_password="$(openssl rand -hex 16)" \
  --admin_email=evflab@example.invalid --skip-email >/dev/null
lab option update evflab_harness 1 >/dev/null
for p in $(ls "$EVF_V2_DIR/plugins"); do lab plugin activate "$p" >/dev/null 2>&1 && echo "activated $p" || echo "activation failed: $p"; done
lab --user=evflab eval-file "$HERE/fixtures.php"
# "kadence+breadcrumb": Kadence with its event breadcrumb title element turned
# on, as saved by a site that enabled it while The Events Calendar was active
# (Kadence ships it off). The scanner flags this call as unguarded.
for theme in twentytwentyfive kadence kadence+breadcrumb blocksy magazine-news-byte nightingale; do
  slug="${theme%%+*}"
  lab theme activate "$slug" >/dev/null 2>&1 || { echo "{\"theme\":\"$theme\",\"status\":\"ACTIVATE_FAILED\"}"; continue; }
  if [ "$theme" = "kadence+breadcrumb" ]; then
    lab eval 'set_theme_mod("tribe_events_title_elements", array("breadcrumb", "title")); set_theme_mod("tribe_events_title_element_breadcrumb", array("enabled" => true, "show_title" => true));' >/dev/null
  fi
  lab rewrite flush >/dev/null 2>&1 || true
  for path in /events/ /event/lab-standalone-event/ /events/category/lab-music/; do
    if ! out="$(EVF_PATH="$path" lab eval-file "$HERE/page.php" 2>"$EVF_V2_DIR/last-stderr.log")"; then
      err="$(grep -m1 -E 'Fatal|Uncaught' "$EVF_V2_DIR/last-stderr.log" | sed "s#$EVF_V2_DIR##g" | cut -c1-300)"
      python3 -c 'import json, sys; print(json.dumps({"theme": sys.argv[1], "path": sys.argv[2], "status": "FATAL", "fatal": sys.argv[3]}))' "$theme" "$path" "$err"
    else
      echo "$out" | tail -1 | sed "s/\"theme\":\"$slug\"/\"theme\":\"$theme\"/"
    fi
  done
done
wpcli --skip-plugins --skip-themes eval-file "$HERE/teardown.php"
