#!/usr/bin/env bash
# Real upgrade test from the release zips, in TEC Compatibility Mode.
#
# For each scenario, in a throwaway evfsnap_ install with The Events Calendar:
#   1. install the OLD release zips (unzipped into a throwaway plugin folder)
#      and activate them with their real activation code;
#   2. load the snapshot fixtures (events, venues, organizers, layouts), render
#      every snapshot variant and request case, play an admin page load, and
#      take a picture of the data (tests/upgrade/_state.php);
#   3. replace the plugin folders with the NEW zips, as "Upload plugin →
#      Replace current with uploaded" does (no reactivation);
#   4. play the first admin page load and run due cron events, take the
#      picture again, and render everything again.
# Each scenario runs twice: a control run that "upgrades" to the same old zips,
# then the real run. A change that also happens in the control run comes from
# WordPress, The Events Calendar or the test itself, not from the upgrade; it is
# listed, not failed.
# Pass: the output rendered after the upgrade is byte-identical to the output
# the control run renders at the same point (same steps, same history, only the
# plugin code differs), The Events Calendar's data is unchanged, no Eventful
# post, term, map row, migration or Eventful cron hook appears, and the mode is
# `tec`. Option changes and admin notices are listed.
# Why against the control run: the snapshot harness's render.php inserts its
# layout posts on each render, so a second render on the same install orders
# some paginated Pro results differently even with unchanged code (seen with
# 2.5.9 -> 2.5.9). It was built for one render per fresh install.
# Known, intended differences (named, never silent):
#   pro: meta__series-first-tec-pro-inactive.html  BUG-005 fix (no leading " | "
#        for the empty Series meta when TEC Pro is inactive; bug-log.md).
#
# Usage: tools/tests/upgrade-from-release.sh <old-free.zip> <old-pro.zip> <new-free.zip> <new-pro.zip>
# Env: EVF_UPGRADE_WORK (scratch folder, required), TEC_DIR (default: sibling
# the-events-calendar), EVF_PHP, EVF_DB_SOCKET, EVF_WP, EVF_WP_PATH.
set -uo pipefail
OLD_FREE="${1:?old free zip}"; OLD_PRO="${2:?old pro zip}"; NEW_FREE="${3:?new free zip}"; NEW_PRO="${4:?new pro zip}"
HERE="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"; S="$HERE/../snapshots"; U="$HERE/upgrade"; X="$HERE/mixed"
FREE_REPO="$(cd "$HERE/../.." && pwd)"; TEC_DIR="${TEC_DIR:-$(cd "$FREE_REPO/../the-events-calendar" && pwd)}"
W="${EVF_UPGRADE_WORK:?set EVF_UPGRADE_WORK to a scratch folder}"
EVF_PHP="${EVF_PHP:-$HOME/Library/Application Support/Local/lightning-services/php-8.2.29+0/bin/darwin-arm64/bin/php}"
EVF_DB_SOCKET="${EVF_DB_SOCKET:-$HOME/Library/Application Support/Local/run/EeuAYDcgY/mysql/mysqld.sock}"
EVF_WP="${EVF_WP:-$(command -v wp)}"; EVF_WP_PATH="${EVF_WP_PATH:?set EVF_WP_PATH to the WordPress folder}"
unset WP_CLI_CONFIG_PATH
wpcli() { "$EVF_PHP" -d memory_limit=1024M -d error_reporting='E_ALL & ~E_DEPRECATED' -d display_errors=stderr -d mysqli.default_socket="$EVF_DB_SOCKET" "$EVF_WP" --path="$EVF_WP_PATH" --url=http://eventful.local --require="$X/plugdir.php" "$@"; }
iso() { wpcli --require="$S/isolate.php" "$@"; }
status=0

render() { # edition out-dir
  local ed="$1" out="$2" cases f; cases="$(mktemp -d "$W/cases.XXXX")"; rm -rf "$out"
  EVF_EDITION="$ed" EVF_OUT="$out" EVF_CASES="$cases" iso --require="$S/bootstrap.php" --require="$U/_ids-shim.php" --skip-themes --user=evfsnap eval-file "$S/render.php" >/dev/null 2>>"$W/php.log"
  for f in "$cases"/*.json; do
    [ -e "$f" ] || continue
    EVF_EDITION="$ed" EVF_CASE_FILE="$f" EVF_CASE_OUT="$out" iso --require="$S/bootstrap.php" --require="$U/_ids-shim.php" --require="$S/case-pre.php" --skip-themes --user=evfsnap eval-file "$S/case.php" >/dev/null 2>>"$W/php.log" || echo "   case failed: $(basename "$f")"
  done
  rm -rf "$cases"
  echo "   rendered $(find "$out" -type f ! -name _run.json | wc -l | tr -d ' ') files ($(sed -n 's/.*"eventful": "\(.*\)".*/\1/p' "$out/_run.json"))"
}
state() { EVF_STATE="$1" iso --skip-themes eval-file "$U/_state.php" 2>>"$W/php.log"; }
firstload() { iso --require="$U/_admin.php" --skip-themes --user=evfsnap eval-file "$U/_firstload.php" 2>>"$W/php.log" | grep '^notices:' || echo "notices: (first load failed, see php.log)"; }
phase() { local n; n=$(grep -ciE "fatal|warning|notice:|deprecated" "$W/php.log"); echo "${n:-0}"; }

scenario() { # control|upgrade label edition-to-render plugins...
  local kind="$1" label="$2" ed="$3"; shift 3
  local d="$W/$label-$kind"; rm -rf "$d"; mkdir -p "$d/plugins"; : > "$W/php.log"
  local nf="$NEW_FREE" np="$NEW_PRO"; [ "$kind" = control ] && { nf="$OLD_FREE"; np="$OLD_PRO"; }
  echo "== $label, $kind run: $* (render: $ed)"
  ln -s "$TEC_DIR" "$d/plugins/the-events-calendar"
  for p in "$@"; do unzip -q "$( [ "$p" = eventful ] && echo "$OLD_FREE" || echo "$OLD_PRO" )" -d "$d/plugins"; done
  export EVF_PLUGIN_DIR="$d/plugins"
  EVF_TEARDOWN_CHECK=1 wpcli --skip-plugins --skip-themes eval-file "$S/teardown.php" >/dev/null
  iso core install --title=t --admin_user=evfsnap --admin_password="$(openssl rand -hex 12)" --admin_email=e@example.invalid --skip-email >/dev/null
  iso option update evfsnap_harness 1 >/dev/null
  iso option update permalink_structure '/%postname%/' >/dev/null
  iso option update uploads_use_yearmonth_folders 0 >/dev/null
  iso --skip-themes plugin activate the-events-calendar "$@" 2>&1 | grep -v "^Success\|activated" || true
  echo "   before: $(iso --skip-themes plugin list --status=active --field=name --format=csv 2>/dev/null | tr '\n' ' ')/ $(for p in "$@"; do iso --skip-themes plugin get "$p" --field=version 2>/dev/null; done | tr '\n' ' ')"
  EVF_EDITION="$ed" iso --require="$S/bootstrap.php" --require="$U/_ids-shim.php" --skip-themes --user=evfsnap eval-file "$S/fixtures.php" >/dev/null 2>>"$W/php.log"
  render "$ed" "$d/before"
  echo "   first load (old): $(firstload)"
  state "$d/state-before.json"
  local p_before; p_before=$(phase)

  for p in "$@"; do rm -rf "$d/plugins/$p"; unzip -q "$( [ "$p" = eventful ] && echo "$nf" || echo "$np" )" -d "$d/plugins"; done
  echo "   after:  $(for p in "$@"; do iso --skip-themes plugin get "$p" --field=version 2>/dev/null; done | tr '\n' ' ')(active: $(iso --skip-themes plugin list --status=active --field=name --format=csv 2>/dev/null | tr '\n' ' '))"
  echo "   first load (new): $(firstload)"
  iso --skip-themes cron event run --due-now 2>>"$W/php.log" | tail -1 | sed 's/^/   cron: /'
  state "$d/state-after.json"
  if [ "$kind" = upgrade ]; then
    echo "   mode (Mode::provider): $(iso --skip-themes eval 'echo \ThemeAtelier\EventfulCore\Mode::provider();' 2>>"$W/php.log")"
    python3 -I "$U/_diff.py" "$d/state-before.json" "$d/state-after.json" "$W/$label-control/state-before.json" "$W/$label-control/state-after.json" | sed 's/^/   /'; [ "${PIPESTATUS[0]}" = 0 ] || status=1
  fi
  render "$ed" "$d/after"
  local same; same=$(diff -r -q --exclude=_run.json "$d/before" "$d/after" | wc -l | tr -d ' ')
  echo "   same install, render 1 vs render 2: $same files differ (harness writes between renders; see header)"
  if [ "$kind" = upgrade ]; then
    local c="$W/$label-control" f got=0 expected
    expected=$([ "$ed" = pro ] && echo "meta__series-first-tec-pro-inactive.html" || echo "")
    diff -r -q --exclude=_run.json "$c/before" "$d/before" > /dev/null && echo "   old code, render 1: identical to the control run" || { echo "   FAIL old code, render 1 differs from the control run"; status=1; }
    diff -r -q --exclude=_run.json "$c/after" "$d/after" > "$d/render.diff"
    while read -r _ a _ b _; do
      f="$(basename "$a")"
      if [ -n "$expected" ] && [ "$f" = "$expected" ]; then echo "   expected difference: $f (BUG-005 fix)"; else echo "   FAIL rendered output differs: $f"; got=1; status=1; fi
    done < <(grep '^Files' "$d/render.diff")
    if grep -q -v '^Files' "$d/render.diff"; then grep -v '^Files' "$d/render.diff" | sed 's/^/   FAIL /'; got=1; status=1; fi
    [ $got = 0 ] && echo "   rendered output after the upgrade: identical to 2.5.x at the same point ($(find "$d/after" -type f ! -name _run.json | wc -l | tr -d ' ') files)$([ -n "$expected" ] && echo ", except the BUG-005 fix")"
  fi
  local n; n=$(phase); cp "$W/php.log" "$d/php.log"
  echo "   PHP messages: $p_before with the old code, $((n - p_before)) after the swap (all: $d/php.log)"
  grep -iE "fatal|warning|notice:|deprecated" "$W/php.log" | sed -E 's/ in \/.*//; s/<[^>]+>//g' | cut -c1-150 | sort | uniq -c | sed 's/^/     /'

  wpcli --skip-plugins --skip-themes eval-file "$S/teardown.php" >/dev/null
}
for sc in "free-only free eventful" "free-and-pro pro eventful eventful-pro" "free-and-pro-render-free free eventful eventful-pro"; do
  # shellcheck disable=SC2086
  scenario control $sc
  scenario upgrade $sc
done
[ $status = 0 ] && echo "-- upgrade test: passed" || echo "-- upgrade test: FAILED"
exit $status
