#!/usr/bin/env bash
# Tests for the release gate (tools/ci/require-checks.sh) with recorded check
# runs, no network. Usage: tools/tests/ci-gate-test.sh
# Live, read-only dry run against GitHub (needs gh logged in):
#   tools/ci/require-checks.sh foysalimran/eventful <sha> admin-bundle tec-checksum php74
set -uo pipefail
HERE="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"; GATE="$HERE/../ci/require-checks.sh"
W="$(mktemp -d "${TMPDIR:-/tmp}/evfgate.XXXXXX")"; trap 'rm -rf "$W"' EXIT
status=0
mk() { # dir check status conclusion started_at [id]
  local f="$W/$1/$2.json"; mkdir -p "$W/$1"
  local entry="{\"id\":${6:-1},\"name\":\"$2\",\"status\":\"$3\",\"conclusion\":$4,\"started_at\":\"$5\",\"html_url\":\"https://example.invalid/$2\"}"
  if [ -f "$f" ]; then
    python3 - "$f" "$entry" <<'EOF'
import json, sys
d = json.load(open(sys.argv[1])); d["check_runs"].append(json.loads(sys.argv[2])); json.dump(d, open(sys.argv[1], "w"))
EOF
  else
    echo "{\"check_runs\":[$entry]}" > "$f"
  fi
}
expect() { # case expected-exit
  local out rc
  out="$(EVF_GATE_FIXTURE="$W/$1" EVF_GATE_WAIT=0 EVF_GATE_POLL=0 bash "$GATE" example/repo 0123456789abcdef0123456789abcdef01234567 admin-bundle tec-checksum php74 2>&1)"; rc=$?
  if [ "$rc" = "$2" ]; then echo "ok   $1 (exit $rc)"; else echo "FAIL $1: exit $rc, expected $2"; echo "$out" | sed 's/^/     /'; status=1; fi
}
T1=2026-12-14T04:00:00Z; T2=2026-12-14T05:00:00Z

for c in admin-bundle tec-checksum php74; do mk all-green $c completed '"success"' $T1; done
expect all-green 0

mk missing-php74 admin-bundle completed '"success"' $T1; mk missing-php74 tec-checksum completed '"success"' $T1
expect missing-php74 1

for c in admin-bundle php74; do mk tec-failed $c completed '"success"' $T1; done; mk tec-failed tec-checksum completed '"failure"' $T1
expect tec-failed 1

for c in admin-bundle tec-checksum php74; do mk rerun-fixed $c completed '"success"' $T2 2; done; mk rerun-fixed php74 completed '"failure"' $T1 1
expect rerun-fixed 0

for c in admin-bundle tec-checksum php74; do mk latest-failed $c completed '"success"' $T1 1; done; mk latest-failed admin-bundle completed '"failure"' $T2 2
expect latest-failed 1

for c in admin-bundle tec-checksum php74; do mk still-running $c completed '"success"' $T1 1; done; mk still-running tec-checksum in_progress null $T2 2
expect still-running 1

for c in admin-bundle tec-checksum; do mk cancelled $c completed '"success"' $T1; done; mk cancelled php74 completed '"cancelled"' $T1
expect cancelled 1

for c in admin-bundle tec-checksum php74; do mk other-name $c completed '"success"' $T1; done
python3 - "$W/other-name/php74.json" <<'EOF'
import json, sys
d = json.load(open(sys.argv[1])); d["check_runs"][0]["name"] = "php74-other"; json.dump(d, open(sys.argv[1], "w"))
EOF
expect other-name 1

out="$(EVF_GATE_FIXTURE="$W/all-green" bash "$GATE" example/repo 'main; rm -rf /' admin-bundle 2>&1)"; rc=$?
[ "$rc" = 2 ] && echo "ok   a ref that is not a sha is refused (exit 2)" || { echo "FAIL non-sha accepted: $rc $out"; status=1; }

[ "$status" = 0 ] && echo "-- release gate: all passed" || echo "-- release gate: FAILED"
exit $status
