#!/usr/bin/env bash
# Release gate for deploys to WordPress.org.
#
# Passes only when, for each named check, the LATEST check run on the exact
# commit finished with "success". If the latest run is still queued or running
# (a tag push re-runs the checks), it waits. A missing check, or a latest run
# that failed, was cancelled, timed out or was skipped, fails the gate.
#
# Usage: tools/ci/require-checks.sh <owner/repo> <commit sha> <check name>...
# Env:
#   GH_TOKEN            token for the GitHub API (in Actions: github.token, checks: read)
#   EVF_GATE_WAIT       seconds to wait for running checks (default 1200)
#   EVF_GATE_POLL       seconds between polls (default 30)
#   EVF_GATE_FIXTURE    directory with <check name>.json files instead of the API (tests)
# Read-only: it only reads check runs.
set -uo pipefail
repo="${1:?owner/repo}"; sha="${2:?commit sha}"; shift 2
[ "$#" -gt 0 ] || { echo "::error::no check names given"; exit 2; }
wait_max="${EVF_GATE_WAIT:-1200}"; poll="${EVF_GATE_POLL:-30}"; fixture="${EVF_GATE_FIXTURE:-}"
[[ "$sha" =~ ^[0-9a-f]{7,40}$ ]] || { echo "::error::not a commit sha: $sha"; exit 2; }

runs_json() { # name -> JSON of check runs
  if [ -n "$fixture" ]; then
    cat "$fixture/$1.json" 2>/dev/null || echo '{"check_runs":[]}'
  else
    gh api -H "Accept: application/vnd.github+json" "repos/$repo/commits/$sha/check-runs?check_name=$1&filter=all&per_page=100"
  fi
}
# name -> "pass|wait|fail<TAB>detail"
verdict() {
  runs_json "$1" | python3 -c '
import json, sys
runs = json.load(sys.stdin).get("check_runs", [])
runs = [r for r in runs if r.get("name") == sys.argv[1]]
if not runs:
    print("fail\tno check run with this name on the commit"); sys.exit()
runs.sort(key=lambda r: (r.get("started_at") or "", r.get("id") or 0))
r = runs[-1]
detail = "latest of %d run(s): %s/%s %s" % (len(runs), r.get("status"), r.get("conclusion"), r.get("html_url") or "")
if r.get("status") != "completed":
    print("wait\t" + detail)
elif r.get("conclusion") == "success":
    print("pass\t" + detail)
else:
    print("fail\t" + detail)
' "$1"
}

echo "Release gate: $repo @ $sha, required: $*"
start=$(date +%s)
while true; do
  pending=0; failed=0
  for name in "$@"; do
    out="$(verdict "$name")" || { out="fail	could not read check runs"; }
    v="${out%%	*}"; d="${out#*	}"
    printf '  %-14s %-5s %s\n' "$name" "$v" "$d"
    case "$v" in pass) ;; wait) pending=1 ;; *) failed=1 ;; esac
  done
  if [ "$failed" = 1 ]; then
    echo "::error::Release gate: a required check is missing or did not pass on $sha. Merge to main and tag only after admin-bundle, tec-checksum and php74 are green on that commit."
    exit 1
  fi
  if [ "$pending" = 0 ]; then
    echo "Release gate: all required checks passed on $sha."
    exit 0
  fi
  if [ $(( $(date +%s) - start )) -ge "$wait_max" ]; then
    echo "::error::Release gate: required checks still running after ${wait_max}s on $sha."
    exit 1
  fi
  echo "  waiting ${poll}s for running checks..."
  sleep "$poll"
done
