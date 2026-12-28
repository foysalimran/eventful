#!/usr/bin/env bash
# Reproducible build of the admin app (eventful-admin/ → src/Admin/assets/app/).
#
# The bundle is committed and shipped, so it must be exactly what the source
# and the lock file produce. This script builds in a temporary copy with the
# lock file's exact versions (`yarn install --frozen-lockfile` when
# eventful-admin/yarn.lock exists, else `npm ci` with package-lock.json), so a
# stale or hand-updated eventful-admin/node_modules can never change the result.
# Keep exactly one lock file in eventful-admin/.
#
#   tools/build-admin.sh          build and write the committed bundle
#   tools/build-admin.sh --check  build and exit 1 if the committed bundle differs
#
# Node: the version in eventful-admin/.nvmrc (checked; other majors refused).
# EVF_NPM_OFFLINE=1 installs from the local npm/yarn cache only (no network).
set -euo pipefail
ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
SRC="$ROOT/eventful-admin"
OUT="$ROOT/src/Admin/assets/app"
CHECK=0; [ "${1:-}" = "--check" ] && CHECK=1

want="$(tr -d ' \n' < "$SRC/.nvmrc")"
have="$(node -p 'process.versions.node')"
if [ "${want%%.*}" != "${have%%.*}" ]; then
  echo "build-admin: Node $want required (eventful-admin/.nvmrc), found $have." >&2
  exit 2
fi
[ "$want" = "$have" ] || echo "build-admin: note: Node $have, pinned $want (same major)." >&2

W="$(mktemp -d "${TMPDIR:-/tmp}/evf-admin.XXXXXX")"
trap 'rm -rf "$W"' EXIT
# Sources only: never the developer's node_modules or build leftovers.
rsync -a --exclude node_modules --exclude dist --exclude 'dist-ssr' "$SRC/" "$W/eventful-admin/"
# Eventful Core's calendar screens, imported as @core (../core/admin-src).
mkdir -p "$W/core" && rsync -a "$ROOT/core/admin-src/" "$W/core/admin-src/"
offline=(); [ "${EVF_NPM_OFFLINE:-0}" = 1 ] && offline=(--offline)
(
  cd "$W/eventful-admin"
  if [ -f yarn.lock ] && [ -f package-lock.json ]; then
    echo "build-admin: both yarn.lock and package-lock.json in eventful-admin/; keep one." >&2; exit 2
  elif [ -f yarn.lock ]; then
    case "$(yarn --version 2>/dev/null)" in 1.*) ;; *) echo "build-admin: Yarn 1 (classic) required for yarn.lock." >&2; exit 2;; esac
    yarn install --frozen-lockfile --ignore-scripts --non-interactive ${offline[@]+"${offline[@]}"} > "$W/npm.log" 2>&1 || { cat "$W/npm.log" >&2; exit 1; }
  else
    npm ci --ignore-scripts --no-audit --no-fund ${offline[@]+"${offline[@]}"} > "$W/npm.log" 2>&1 || { cat "$W/npm.log" >&2; exit 1; }
  fi
  npx --no-install vite build --outDir "$W/out" --emptyOutDir > "$W/vite.log" 2>&1 || { cat "$W/vite.log" >&2; exit 1; }
)

if [ $CHECK = 1 ]; then
  if diff -r -q "$W/out" "$OUT" > "$W/diff.txt"; then
    echo "build-admin: committed bundle matches a fresh build."
  else
    cat "$W/diff.txt" >&2
    echo "build-admin: the committed bundle differs from a fresh build of eventful-admin/. Run tools/build-admin.sh and commit the result." >&2
    exit 1
  fi
else
  rsync -a --delete "$W/out/" "$OUT/"
  echo "build-admin: wrote $(cd "$OUT" && ls | tr '\n' ' ')"
fi
