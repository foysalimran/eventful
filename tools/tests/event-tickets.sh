#!/usr/bin/env bash
# Event Tickets, the real plugin (no mocks), with The Events Calendar.
#
# In a throwaway evfsnap_ install (and plugin folder), with the migration
# fixture ct1: Event Tickets' own API adds an RSVP with an attendee to one
# event and a Tickets Commerce ticket with an attendee and order to another.
# Runs twice, on fresh installs: RSVP v2 (Event Tickets 5.30+ default: a
# Tickets Commerce ticket of type tc-rsvp) and RSVP v1 (legacy
# tribe_rsvp_tickets, kept until Event Tickets' RSVP migration runs; selected
# with Event Tickets' own tec_tickets_rsvp_version filter).
# Then every Eventful step a site owner could try runs: the compatibility
# scan, `wp eventful migrate preflight`, the Migration Center's confirm step,
# the engine start and `wp eventful migrate run --yes`.
# Pass: the `tickets` blocker is shown, Start migration is disabled, the
# engine and the CLI refuse, no copy is made, the mode stays `tec`, and the
# checksums of Event Tickets' data (tickets, attendees, orders, their meta,
# its tables, ticket meta on events) and of The Events Calendar's data are
# unchanged after every step.
#
# No email and no outbound HTTP (_offline.php). PHP deprecations raised by
# Event Tickets' own templates are listed, not failed; a fatal error fails.
#
# Usage: tools/tests/event-tickets.sh <free|pro> <event-tickets plugin folder>
#   (an unzipped release from wordpress.org; it is symlinked, never changed)
# Env: EVF_ET_WORK (scratch folder, required), TEC_DIR, EVF_PHP, EVF_DB_SOCKET, EVF_WP, EVF_WP_PATH.
set -uo pipefail
ed="${1:?free or pro}"; ET_DIR="$(cd "${2:?event-tickets folder}" && pwd)"
HERE="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"; S="$HERE/../snapshots"; M="$HERE/migration"; X="$HERE/mixed"; T="$HERE/event-tickets"
FREE_REPO="$(cd "$HERE/../.." && pwd)"; PRO_REPO="$(cd "$FREE_REPO/../eventful-pro" && pwd)"
TEC_DIR="${TEC_DIR:-$(cd "$FREE_REPO/../the-events-calendar" && pwd)}"
W="${EVF_ET_WORK:?set EVF_ET_WORK to a scratch folder}"
EVF_PHP="${EVF_PHP:-$HOME/Library/Application Support/Local/lightning-services/php-8.2.29+0/bin/darwin-arm64/bin/php}"
EVF_DB_SOCKET="${EVF_DB_SOCKET:-$HOME/Library/Application Support/Local/run/EeuAYDcgY/mysql/mysqld.sock}"
EVF_WP="${EVF_WP:-$(command -v wp)}"; EVF_WP_PATH="${EVF_WP_PATH:?set EVF_WP_PATH to the WordPress folder}"
unset WP_CLI_CONFIG_PATH
wpcli() { "$EVF_PHP" -d memory_limit=1024M -d error_reporting='E_ALL & ~E_DEPRECATED' -d display_errors=stderr -d mysqli.default_socket="$EVF_DB_SOCKET" "$EVF_WP" --path="$EVF_WP_PATH" --url=http://eventful.local --require="$X/plugdir.php" "$@"; }
iso() { if [ "${RSVP:-v2}" = v1 ]; then wpcli --require="$S/isolate.php" --require="$T/_offline.php" --require="$T/_rsvp-v1.php" "$@"; else wpcli --require="$S/isolate.php" --require="$T/_offline.php" "$@"; fi; }
plugin=$([ "$ed" = pro ] && echo eventful-pro || echo eventful)
status=0
ok()   { echo "ok   $*"; }
fail() { echo "FAIL $*"; status=1; }
field() { php_json="$1" "$EVF_PHP" -r '$d = json_decode( getenv( "php_json" ), true ); $v = is_array( $d ) ? ( $d[ $argv[1] ] ?? "" ) : ""; echo is_array( $v ) ? json_encode( $v ) : ( is_bool( $v ) ? ( $v ? "true" : "false" ) : $v );' "$2"; }
state() { EVF_ET_RSVP=$RSVP EVF_EDITION=$ed EVF_FIXTURE=ct1 EVF_ET_STEP=state iso --skip-themes --user=evfsnap eval-file "$T/_et.php" 2>>"$W/php.log" | tail -n 1; }

for RSVP in v2 v1; do
D="$W/$ed-$RSVP"; rm -rf "$D"; mkdir -p "$D"; : > "$W/php.log"
ln -s "$TEC_DIR" "$D/the-events-calendar"; ln -s "$ET_DIR" "$D/event-tickets"
ln -s "$FREE_REPO" "$D/eventful"; ln -s "$PRO_REPO" "$D/eventful-pro"
export EVF_PLUGIN_DIR="$D"

echo "== $ed, RSVP $RSVP: Event Tickets $(sed -nE 's/^[[:space:]]*\*[[:space:]]*Version:[[:space:]]*([^[:space:]]+).*/\1/p' "$ET_DIR/event-tickets.php" | head -1), The Events Calendar $(sed -nE 's/^[[:space:]]*\*[[:space:]]*Version:[[:space:]]*([^[:space:]]+).*/\1/p' "$TEC_DIR/the-events-calendar.php" | head -1)"
EVF_TEARDOWN_CHECK=1 wpcli --skip-plugins --skip-themes eval-file "$S/teardown.php" >/dev/null
iso core install --title=t --admin_user=evfsnap --admin_password="$(openssl rand -hex 12)" --admin_email=e@example.invalid --skip-email >/dev/null
iso option update evfsnap_harness 1 >/dev/null
iso option update permalink_structure '/%postname%/' >/dev/null
iso option update eventful_settings '{"clean_up_data":false}' --format=json >/dev/null   # existing install → TEC mode
iso --skip-themes plugin activate the-events-calendar event-tickets "$plugin" 2>&1 | grep -v "^Success\|activated" || true
EVF_EDITION=$ed EVF_FIXTURE=ct1 iso --skip-themes --user=evfsnap eval-file "$M/_fixtures.php" >/dev/null 2>>"$W/php.log"
# Tickets Commerce loads at start-up only when enabled, so enable it in its own request first.
iso --skip-themes eval 'tribe_update_option( "tickets_commerce_enabled", true );' 2>>"$W/php.log"
fx="$(EVF_ET_RSVP=$RSVP EVF_EDITION=$ed EVF_FIXTURE=ct1 EVF_ET_STEP=fixture iso --skip-themes --user=evfsnap eval-file "$T/_et.php" 2>>"$W/php.log" | tail -n 1)"
echo "     tickets made by Event Tickets: $fx"
keys="$(field "$fx" link_keys)"
want_rsvp=$([ "$RSVP" = v1 ] && echo tribe_rsvp_tickets || echo tec_tc_ticket/tc-rsvp)
case "$(field "$fx" rsvp_type)" in "$want_rsvp"|"$want_rsvp"/*) true;; *) false;; esac && ok "RSVP $RSVP is stored as $want_rsvp" || fail "RSVP stored as '$(field "$fx" rsvp_type)', expected $want_rsvp"
if [ "$RSVP" = v1 ]; then
  case "$keys" in *_tribe_rsvp_for_event*) ok "the RSVP links to its event with _tribe_rsvp_for_event (a key the scan reads)";; *) fail "RSVP link key not one the scan reads: $keys";; esac
fi
case "$keys" in *_tec_tickets_commerce_event*) ok "Tickets Commerce tickets$([ "$RSVP" = v2 ] && echo " (and the v2 RSVP)") link with _tec_tickets_commerce_event (a key the scan reads)";; *) fail "Tickets Commerce link key not one the scan reads: $keys";; esac
[ "$(field "$fx" tc_type)" = tec_tc_ticket ] && [ "$(field "$fx" attendee1)" -gt 0 ] 2>/dev/null && [ "$(field "$fx" attendee2)" -gt 0 ] 2>/dev/null \
  && ok "an RSVP with an attendee and a Tickets Commerce ticket with an attendee exist" || fail "ticket fixtures incomplete: $fx"

base="$(state)"; tec0="$(field "$base" tec)"; et0="$(field "$base" et)"; evf0="$(field "$base" eventful)"
echo "     ticket posts: $(field "$base" et_counts)"
[ -n "$et0" ] && [ "$(field "$base" mode)" = tec ] && [ "$(field "$base" copies)" = 0 ] && ok "base: TEC mode, no copies, scan counts $(field "$base" with_tickets) events with tickets" || fail "base state [$base]"
[ "$(field "$base" with_tickets)" = 2 ] && ok "compatibility scan: 2 events with tickets or RSVPs" || fail "compatibility scan count: $(field "$base" with_tickets), expected 2"

same() { # label
  local now; now="$(state)"
  if [ "$(field "$now" et)" != "$et0" ]; then
    fail "$1: Event Tickets' data CHANGED  [$(field "$now" et_parts) vs $(field "$base" et_parts)]"
  elif [ "$(field "$now" tec)" != "$tec0" ]; then
    fail "$1: The Events Calendar's data CHANGED"
  elif [ "$(field "$now" copies)" != 0 ] || [ "$(field "$now" eventful)" != "$evf0" ] || [ "$(field "$now" mode)" != tec ] || [ "$(field "$now" run)" != no ]; then
    fail "$1: Eventful state changed  [$now]"
  else
    ok "$1: ticket data and TEC data unchanged, no copies, mode tec, no migration"
  fi
}

out="$(iso --skip-themes --user=evfsnap eventful migrate preflight 2>&1)"; rc=$?
echo "$out" | grep -qi "ticket" && ok "wp eventful migrate preflight names the ticket blocker (exit $rc)" || fail "preflight output has no ticket blocker (exit $rc): $out"
same "after preflight"

c="$(EVF_ET_RSVP=$RSVP EVF_EDITION=$ed EVF_FIXTURE=ct1 EVF_ET_STEP=confirm iso --skip-themes --user=evfsnap eval-file "$T/_et.php" 2>>"$W/php.log" | tail -n 1)"
echo "     confirm step: $c"
case "$(field "$c" blockers)" in *'"tickets"'*) ok "Migration Center: 'tickets' blocker";; *) fail "no 'tickets' blocker: $(field "$c" blockers)";; esac
[ "$(field "$c" start_button)" = true ] && [ "$(field "$c" start_disabled)" = true ] && ok "Migration Center: Start migration is disabled" || fail "Start migration not disabled [$c]"
[ "$(field "$c" engine)" = eventful_blocked ] && [ "$(field "$c" run_after)" = no ] && ok "engine start refused (eventful_blocked), no run state" || fail "engine did not refuse [$c]"
same "after the confirm step and engine start"

out="$(iso --skip-themes --user=evfsnap eventful migrate run --yes 2>&1)"; rc=$?
[ $rc != 0 ] && ok "wp eventful migrate run --yes refused (exit $rc): $(echo "$out" | grep -m1 -iE 'error|ticket' | cut -c1-160)" || fail "migrate run did not refuse: $out"
same "after migrate run"

# Negative check: the ticket checksum must notice a change to one attendee.
iso --skip-themes eval "update_post_meta( $(field "$fx" attendee2), '_evfet_probe', 'changed' );" 2>>"$W/php.log"
[ "$(field "$(state)" et)" != "$et0" ] && ok "negative check: changing one attendee's meta changes the ticket checksum" || fail "negative check: the ticket checksum missed a change"
n=$(grep -ciE "fatal|warning|notice:|deprecated" "$W/php.log"); n=${n:-0}
[ "$n" = 0 ] && ok "no PHP errors or warnings" || { echo "note PHP messages: $n"; grep -iE "fatal|warning|notice:|deprecated" "$W/php.log" | sed -E 's/ in \/.*//' | cut -c1-160 | sort | uniq -c | sed 's/^/     /'; }
grep -qi "fatal" "$W/php.log" && fail "a PHP fatal error occurred"
cp "$W/php.log" "$D/php.log"
wpcli --skip-plugins --skip-themes eval-file "$S/teardown.php" >/dev/null
done
[ $status = 0 ] && echo "-- Event Tickets ($ed): passed" || echo "-- Event Tickets ($ed): FAILED"
exit $status
