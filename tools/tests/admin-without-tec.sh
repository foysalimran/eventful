#!/usr/bin/env bash
# TEC mode with The Events Calendar inactive, for Free and Pro, in a
# throwaway evfsnap_ install (the site's own tables are never touched).
set -euo pipefail
HERE="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"; S="$HERE/../snapshots"
PLUGINS_DIR="$(cd "$HERE/../../.." && pwd)"
EVF_PHP="${EVF_PHP:-$HOME/Library/Application Support/Local/lightning-services/php-8.2.29+0/bin/darwin-arm64/bin/php}"
EVF_DB_SOCKET="${EVF_DB_SOCKET:-$HOME/Library/Application Support/Local/run/EeuAYDcgY/mysql/mysqld.sock}"
EVF_WP="${EVF_WP:-$(command -v wp)}"; EVF_WP_PATH="${EVF_WP_PATH:-$(cd "$PLUGINS_DIR/../.." && pwd)}"
wpcli() { "$EVF_PHP" -d memory_limit=1024M -d error_reporting='E_ALL & ~E_DEPRECATED' -d display_errors=stderr -d mysqli.default_socket="$EVF_DB_SOCKET" "$EVF_WP" --path="$EVF_WP_PATH" --url=http://eventful.local "$@"; }
iso() { wpcli --require="$S/isolate.php" "$@"; }
status=0
for ed in free pro; do
  plugin=$([ $ed = pro ] && echo eventful-pro || echo eventful)
  echo "== $ed"
  EVF_TEARDOWN_CHECK=1 wpcli --skip-plugins --skip-themes eval-file "$S/teardown.php" >/dev/null
  iso core install --title=t --admin_user=evfsnap --admin_password="$(openssl rand -hex 12)" --admin_email=e@example.invalid --skip-email >/dev/null
  iso option update evfsnap_harness 1 >/dev/null
  iso option update eventful_settings '{"clean_up_data":false}' --format=json >/dev/null   # existing-install marker
  iso --skip-themes plugin activate "$plugin" >/dev/null
  EVF_EDITION=$ed EVF_MODE=tec iso --skip-themes --user=evfsnap eval-file "$HERE/admin-without-tec.php" || status=1
  wpcli --skip-plugins --skip-themes eval-file "$S/teardown.php" >/dev/null
done
exit $status
