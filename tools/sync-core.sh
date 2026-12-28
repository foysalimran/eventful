#!/usr/bin/env bash
# Eventful Core is developed in eventful/core/ and bundled byte-identical in
# every plugin that ships it (ADR-3).
#
# The reduced TEC checksum test (tools/tests/ci-tec-checksum.sh) also runs in
# Pro's CI, which cannot read this repo, so its harness files are mirrored into
# ../eventful-pro/tools/ the same way, with the beta zip build script.
# They are developed here only.
#
#   tools/sync-core.sh          copy core/ and the CI harness into ../eventful-pro/
#   tools/sync-core.sh --check  exit 1 if any bundled copy differs
set -euo pipefail
HERE="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
TARGETS=("$HERE/../eventful-pro")
HARNESS=(
  tools/snapshots/lib.php
  tools/snapshots/isolate.php
  tools/snapshots/teardown.php
  tools/tests/standalone/_lib.php
  tools/tests/migration/_lib.php
  tools/tests/migration/_fixtures.php
  tools/tests/migration/_checksum.php
  tools/tests/ci-tec-checksum.sh
  tools/build-beta-zip.sh
  tools/makepot-js.js
)
status=0
for t in "${TARGETS[@]}"; do
  if [ "${1:-}" = "--check" ]; then
    if diff -r "$HERE/core" "$t/core" >/dev/null 2>&1; then echo "in sync: $t/core"; else echo "OUT OF SYNC: $t/core"; status=1; fi
    for f in "${HARNESS[@]}"; do
      if ! cmp -s "$HERE/$f" "$t/$f"; then echo "OUT OF SYNC: $t/$f"; status=1; fi
    done
    [ $status = 0 ] && echo "in sync: $t (CI harness, ${#HARNESS[@]} files)"
  else
    mkdir -p "$t/core" && rsync -a --delete "$HERE/core/" "$t/core/" && echo "synced: $t/core"
    for f in "${HARNESS[@]}"; do
      mkdir -p "$(dirname "$t/$f")" && cp -p "$HERE/$f" "$t/$f"
    done
    echo "synced: $t (CI harness, ${#HARNESS[@]} files)"
  fi
done
exit $status
