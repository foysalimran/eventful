#!/usr/bin/env bash
# Mixed Free/Pro versions against the real 2.5.x code: exports old releases
# from the plugin repos (git archive) into a throwaway folder, builds one
# plugin folder per combination there (symlinks), and runs the 3.0.0
# preflight in the isolated evfsnap_ install. Never touches the site's
# plugin folder or the plugin repos' working trees.
#
# Usage: EVF_MIXED_WORK=/tmp/somewhere tools/tests/mixed-versions.sh
#   FREE_REPO / PRO_REPO: the 3.0.0 working trees (default: this plugin and its sibling eventful-pro)
#   TEC_DIR:   The Events Calendar (default: sibling the-events-calendar)
#   OLD_FREE:  "ref=name ..." (default: 2.5.5 = WordPress.org release, origin/release/2.5.1)
#   OLD_PRO:   "ref=name ..." (default: origin/main = 2.5.9 release, origin/release/2.5.5)
set -uo pipefail
HERE="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"; S="$HERE/../snapshots"; X="$HERE/mixed"
FREE_REPO="${FREE_REPO:-$(cd "$HERE/../.." && pwd)}"; PRO_REPO="${PRO_REPO:-$(cd "$FREE_REPO/../eventful-pro" && pwd)}"
TEC_DIR="${TEC_DIR:-$(cd "$FREE_REPO/../the-events-calendar" && pwd)}"
W="${EVF_MIXED_WORK:?set EVF_MIXED_WORK to a scratch folder}"
OLD_FREE="${OLD_FREE:-2.5.5=free-2.5.5 origin/release/2.5.1=free-2.5.1}"
OLD_PRO="${OLD_PRO:-origin/main=pro-2.5.9 origin/release/2.5.5=pro-2.5.5}"
EVF_PHP="${EVF_PHP:-$HOME/Library/Application Support/Local/lightning-services/php-8.2.29+0/bin/darwin-arm64/bin/php}"
EVF_DB_SOCKET="${EVF_DB_SOCKET:-$HOME/Library/Application Support/Local/run/EeuAYDcgY/mysql/mysqld.sock}"
EVF_WP="${EVF_WP:-$(command -v wp)}"; EVF_WP_PATH="${EVF_WP_PATH:?set EVF_WP_PATH to the WordPress folder}"
unset WP_CLI_CONFIG_PATH
wpcli() { "$EVF_PHP" -d memory_limit=1024M -d error_reporting='E_ALL & ~E_DEPRECATED' -d display_errors=stderr -d mysqli.default_socket="$EVF_DB_SOCKET" "$EVF_WP" --path="$EVF_WP_PATH" --url=http://eventful.local --require="$X/plugdir.php" "$@"; }
iso() { wpcli --require="$S/isolate.php" "$@"; }

mkdir -p "$W/src"
export_ref() { # repo ref name
  rm -rf "$W/src/$3"; mkdir -p "$W/src/$3"; git -C "$1" archive "$2" | tar -x -C "$W/src/$3"
}
for pair in $OLD_FREE; do export_ref "$FREE_REPO" "${pair%%=*}" "${pair#*=}"; done
for pair in $OLD_PRO; do export_ref "$PRO_REPO" "${pair%%=*}" "${pair#*=}"; done

combo() { # label free-src pro-src  (src: "new", an old name, or "-")
  local d="$W/c-$1"; rm -rf "$d"; mkdir -p "$d"; ln -s "$TEC_DIR" "$d/the-events-calendar"
  [ "$2" = new ] && ln -s "$FREE_REPO" "$d/eventful"; [ "$2" != new ] && [ "$2" != - ] && ln -s "$W/src/$2" "$d/eventful"
  [ "$3" = new ] && ln -s "$PRO_REPO" "$d/eventful-pro"; [ "$3" != new ] && [ "$3" != - ] && ln -s "$W/src/$3" "$d/eventful-pro"
  echo "$d"
}
setup() { # plugin dir, plugins to activate...
  export EVF_PLUGIN_DIR="$1"; shift
  EVF_TEARDOWN_CHECK=1 wpcli --skip-plugins --skip-themes eval-file "$S/teardown.php" >/dev/null
  iso core install --title=t --admin_user=evfsnap --admin_password="$(openssl rand -hex 12)" --admin_email=e@example.invalid --skip-email >/dev/null
  iso option update evfsnap_harness 1 >/dev/null
  iso option update permalink_structure '/%postname%/' >/dev/null
  iso option update eventful_settings '{"clean_up_data":false}' --format=json >/dev/null
  iso --skip-themes plugin activate the-events-calendar >/dev/null
  iso --skip-themes --user=evfsnap eval-file "$X/fixture.php" >/dev/null
  iso --skip-themes plugin activate "$@" 2>&1 | grep -v "^Success\|^Plugin '.*' activated" || true
}
check() { iso --skip-themes --user=evfsnap eval-file "$X/check.php" 2>"$W/stderr.log" | tail -1; local e; e=$(grep -c -iE "fatal|warning|notice" "$W/stderr.log"); [ "$e" != 0 ] && echo "   PHP messages: $e ($(grep -m1 -iE "fatal|warning|notice" "$W/stderr.log" | cut -c1-160))"; true; }

run_combo() { # label free pro
  local d; d="$(combo "$1" "$2" "$3")"; local act=()
  [ "$2" != - ] && act+=(eventful); [ "$3" != - ] && act+=(eventful-pro)
  echo "== $1 (Free: $2, Pro: $3)"
  setup "$d" "${act[@]}"
  check
}
run_combo new-new          new        new
run_combo new-alone        new        -
run_combo new-pro259       new        pro-2.5.9
run_combo new-pro255       new        pro-2.5.5
run_combo free255-new      free-2.5.5 new
run_combo free251-new      free-2.5.1 new
run_combo old-old          free-2.5.5 pro-2.5.9

# After a switch: Pro replaced by 2.5.9 (a downgrade, or an old Pro restored from a backup).
echo "== switched, then Pro 2.5.9 (Free 3.0.0)"
d="$(combo switched new new)"; setup "$d" eventful eventful-pro
iso --skip-themes plugin deactivate the-events-calendar >/dev/null
iso --skip-themes eventful migrate run --yes 2>&1 | tail -1
rm "$d/eventful-pro"; ln -s "$W/src/pro-2.5.9" "$d/eventful-pro"
check
echo "== switched, then Free 2.5.5 (Pro 3.0.0)"
rm "$d/eventful-pro" "$d/eventful"; ln -s "$PRO_REPO" "$d/eventful-pro"; ln -s "$W/src/free-2.5.5" "$d/eventful"
check
wpcli --skip-plugins --skip-themes eval-file "$S/teardown.php" >/dev/null
