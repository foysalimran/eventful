#!/usr/bin/env bash
# Build and check a beta zip of this plugin (Eventful or Eventful Pro) for
# direct download. Not a WordPress.org release: nothing is tagged, pushed or
# uploaded (D-52).
#
#   tools/build-beta-zip.sh [--ref <last-release.zip>]
#       Build from the committed tree (HEAD, via git archive; refuses a dirty
#       tree), then run the checks below on the zip.
#   tools/build-beta-zip.sh --check <zip> [--ref <last-release.zip>]
#       Only run the checks on an existing zip.
#
# Output (EVF_BETA_OUT, default build/beta/, git-ignored):
#   <slug>-v<version>-beta.zip and <slug>-v<version>-beta.log. The log holds the
#   commit, the tool versions, every check, the zip's SHA-256 and the full file
#   list (size and SHA-256 of each file).
#
# Packaging rules are the ones the stable releases use: Free applies
# .distignore (what WordPress.org receives); Pro applies the exclusions of
# gulpfile.js's "copy" task (listed below; keep the two in step). The checks do
# not trust those rules: they refuse any dev file, test, fixture, source tree or
# node_modules on their own, check the version headers and the beta readme, and
# lint every PHP file. With --ref, files added or removed compared with the last
# release are listed in the log.
#
# Env: EVF_PHP (php used for linting; default: php in PATH).
# This file is developed in the Free repo and mirrored into Pro by
# tools/sync-core.sh.
set -euo pipefail
ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
PHP="${EVF_PHP:-php}"
if [ -f "$ROOT/eventful-pro.php" ]; then
  SLUG=eventful-pro; MAIN=eventful-pro.php; CONST=EVENTFUL_PRO_VERSION; APP=eventful-pro-admin-app
else
  SLUG=eventful; MAIN=eventful.php; CONST=EVENTFUL_VERSION; APP=eventful-admin-app
fi

CHECK_ONLY=""; REF=""
while [ $# -gt 0 ]; do
  case "$1" in
    --check) CHECK_ONLY="${2:?--check needs a zip}"; shift 2 ;;
    --ref)   REF="${2:?--ref needs a zip}"; shift 2 ;;
    *) echo "build-beta-zip: unknown argument $1" >&2; exit 2 ;;
  esac
done

W="$(mktemp -d "${TMPDIR:-/tmp}/evf-beta.XXXXXX")"
trap 'rm -rf "$W"' EXIT
OUT="${EVF_BETA_OUT:-$ROOT/build/beta}"; mkdir -p "$OUT"

# Pro: gulpfile.js "copy" exclusions, in rsync form. gulp's "./**/*.*" glob
# also skips dotfiles and files without an extension (vendor/composer/LICENSE);
# the build drops those too, after rsync.
pro_excludes() {
  cat <<'EOF'
/.git
/.github
/.vscode
/.claude
/build
/eventful-admin
/tools
/docs
/node_modules
/v2-library
/test
/tests
/.docz
/bin
/readme.md
/LICENSE.txt
/*.lock
/*.js
/package.json
/package-lock.json
/yarn-error.log
/.env
/.phpunit.result.cache
/.travis.yml
/phpunit.xml
/phpunit.xml.dist
/phpcs.xml
/phpcs.xml.dist
*.zip
.DS_Store
.gitignore
.claude
/src/Frontend/assets/**.map
/src/Frontend/assets/react
/src/Frontend/assets/scss
/src/Frontend/assets/sass
/src/Frontend/assets/.sass-cache
/src/Frontend/assets/css/fonts/icofont.eot
/src/Frontend/assets/css/fonts/icofont.svg
/src/Frontend/assets/css/fonts/icofont.ttf
/src/Admin/GutenbergBlock/src
/src/Admin/GutenbergBlock/node_modules
/src/Admin/GutenbergBlock/package.json
/src/Admin/GutenbergBlock/yarn.lock
/src/Admin/GutenbergBlock/package-lock.json
/vendor/bin
EOF
}

LOG=""
log() { echo "$*"; [ -z "$LOG" ] || echo "$*" >> "$LOG"; }
fails=0
pass() { log "ok   $*"; }
bad()  { log "FAIL $*"; fails=$((fails + 1)); }

if [ -z "$CHECK_ONLY" ]; then
  cd "$ROOT"
  if [ -n "$(git status --porcelain)" ]; then
    echo "build-beta-zip: the working tree has uncommitted changes; commit first (the zip is built from HEAD)." >&2
    exit 2
  fi
  COMMIT="$(git rev-parse HEAD)"; BRANCH="$(git rev-parse --abbrev-ref HEAD)"
  VERSION="$(sed -nE 's/^[[:space:]]*\*[[:space:]]*Version:[[:space:]]*([^[:space:]]+).*/\1/p' "$MAIN" | head -n 1)"
  NAME="$SLUG-v$VERSION-beta"; ZIP="$OUT/$NAME.zip"; LOG="$OUT/$NAME.log"; : > "$LOG"
  log "# Beta zip build: $NAME"
  log "date (UTC):  $(date -u +%Y-%m-%dT%H:%M:%SZ)"
  log "commit:      $COMMIT ($BRANCH)"
  log "tools:       $(git --version), $(zip -v | sed -n 2p | sed 's/^ *//'), $("$PHP" -r 'echo "PHP ".PHP_VERSION;')"
  mkdir -p "$W/src" "$W/stage/$SLUG"
  git archive --format=tar HEAD | tar -x -C "$W/src"
  if [ "$SLUG" = eventful ]; then
    cp .distignore "$W/excludes"; log "rules:       .distignore (as for WordPress.org)"
  else
    pro_excludes > "$W/excludes"; log "rules:       gulpfile.js copy-task exclusions (tools/build-beta-zip.sh pro_excludes)"
  fi
  rsync -a --exclude-from="$W/excludes" "$W/src/" "$W/stage/$SLUG/"
  if [ "$SLUG" = eventful-pro ]; then
    find "$W/stage/$SLUG" -type f \( -name '.*' -o ! -name '*.*' \) -print -delete | sed "s#^$W/stage/#dropped (gulp *.* glob): #" | tee -a "$LOG"
  fi
  # Same bytes for the same commit: fixed file times, sorted entries, no extra attributes.
  stamp="$(git log -1 --format=%cd --date=format-local:%Y%m%d%H%M.%S HEAD)"
  find "$W/stage" -exec env TZ=UTC touch -h -t "$stamp" {} +
  rm -f "$ZIP"
  (cd "$W/stage" && find "$SLUG" | LC_ALL=C sort | TZ=UTC zip -X -q "$ZIP" -@)
  log "zip:         $ZIP"
else
  ZIP="$(cd "$(dirname "$CHECK_ONLY")" && pwd)/$(basename "$CHECK_ONLY")"
  LOG="$OUT/$(basename "${ZIP%.zip}").check.log"; : > "$LOG"
  log "# Check of $ZIP"
  log "date (UTC):  $(date -u +%Y-%m-%dT%H:%M:%SZ)"
fi

# ---- Checks -----------------------------------------------------------------
mkdir -p "$W/x"; unzip -q "$ZIP" -d "$W/x"
P="$W/x/$SLUG"
log ""; log "## Checks"
tops="$(cd "$W/x" && ls -A)"
[ "$tops" = "$SLUG" ] && pass "one top folder, $SLUG/ (installs over the existing plugin)" || bad "top level is not just $SLUG/: $tops"
(cd "$W/x" && find "$SLUG" -type f | LC_ALL=C sort) > "$W/files"
log "files:       $(wc -l < "$W/files" | tr -d ' ')"

forbidden='(^|/)(node_modules|\.git|\.github|\.vscode|\.claude|tools|docs|tests?|fixtures?|eventful-admin|bin|v2-library)(/|$)|\.(map|sh|zip|lock|log)$|(^|/)(package(-lock)?\.json|yarn\.lock|gulpfile\.js|\.nvmrc|\.distignore|\.gitignore|\.env|RELEASING\.md|CLAUDE\.md|README\.md|\.DS_Store|phpunit[^/]*|phpcs[^/]*|\.phpunit\.result\.cache)$|evfsnap|_fixtures|ci-tec-checksum|GutenbergBlock/src/|assets/(sass|scss|react)/'
if grep -E "$forbidden" "$W/files" > "$W/forbidden"; then
  bad "dev files, tests, fixtures, sources or node_modules found:"; sed 's/^/       /' "$W/forbidden" | tee -a "$LOG"
else
  pass "no dev files, tests, fixtures, tools, docs, source trees, lock files or node_modules"
fi

missing=0
for f in "$MAIN" README.txt uninstall.php index.php core/load.php "src/Admin/assets/app/$APP.js" "src/Admin/assets/app/$APP.css" vendor/autoload.php; do
  [ -f "$P/$f" ] || { bad "required file missing: $f"; missing=1; }
done
for d in core/src/Standalone languages; do [ -d "$P/$d" ] || { bad "required folder missing: $d"; missing=1; }; done
[ $missing = 0 ] && pass "required files present (main file, readme, uninstall, core/ with Standalone, admin bundle $APP.*, vendor autoload, languages)"

hv="$(sed -nE 's/^[[:space:]]*\*[[:space:]]*Version:[[:space:]]*([^[:space:]]+).*/\1/p' "$P/$MAIN" | head -n 1)"
cv="$(sed -nE "s/.*define\([[:space:]]*'$CONST',[[:space:]]*'([^']+)'.*/\1/p" "$P/$MAIN" | head -n 1)"
st="$(sed -nE 's/^Stable tag:[[:space:]]*([^[:space:]]+).*/\1/p' "$P/README.txt" | head -n 1)"
[ -n "${VERSION:-}" ] || VERSION="$hv"
if [ "$hv" = "$VERSION" ] && [ "$cv" = "$VERSION" ]; then pass "Version header $hv = $CONST $cv"; else bad "version mismatch: header '$hv', $CONST '$cv', expected '$VERSION'"; fi
if [ -n "$st" ] && [ "$st" != "$hv" ]; then pass "Stable tag $st (the last stable release), not $hv"; else bad "Stable tag '$st' must stay on the last stable release, not the beta '$hv'"; fi
if grep -qE "^= ${hv//./\\.} \(beta\)" "$P/README.txt"; then pass "readme changelog: \"= $hv (beta)\""; else bad "readme has no \"= $hv (beta)\" changelog heading"; fi
grep -q "Standalone mode (beta" "$P/core/src/Standalone/Admin/Mode_Page.php" && grep -q "beta_note" "$P/core/src/Standalone/Admin/Migration.php" \
  && pass "Calendar Mode page and Migration Center carry the beta labels" || bad "beta labels missing from Calendar Mode / Migration"
grep -qiE '^[[:space:]]*\*[[:space:]]*Requires Plugins:' "$P/$MAIN" && bad "Requires Plugins header present (D-50)" || pass "no Requires Plugins header (D-50)"

lint=0
while IFS= read -r f; do
  "$PHP" -l "$W/x/$f" > "$W/lint.err" 2>&1 || { lint=1; bad "php -l: $f"; sed 's/^/       /' "$W/lint.err" | tee -a "$LOG"; }
done < <(grep '\.php$' "$W/files")
[ $lint = 0 ] && pass "php -l: all $(grep -c '\.php$' "$W/files") PHP files parse ($("$PHP" -r 'echo PHP_VERSION;'))"

if [ -n "$REF" ]; then
  mkdir -p "$W/ref"; unzip -q "$REF" -d "$W/ref"
  (cd "$W/ref" && find "$SLUG" -type f | LC_ALL=C sort) > "$W/reffiles"
  comm -13 "$W/reffiles" "$W/files" > "$W/added"; comm -23 "$W/reffiles" "$W/files" > "$W/removed"
  log ""; log "## Compared with $(basename "$REF")"
  log "added:   $(wc -l < "$W/added" | tr -d ' ') files; removed: $(wc -l < "$W/removed" | tr -d ' ') files"
  log "added, by folder:"; sed -E 's#^([^/]+/[^/]+(/[^/]+)?)/.*#\1/#' "$W/added" | sort | uniq -c | sed 's/^/  /' | tee -a "$LOG" > /dev/null
  log "removed:"; sed 's/^/  - /' "$W/removed" | tee -a "$LOG" > /dev/null
  grep -E "$forbidden" "$W/reffiles" > /dev/null && log "note: the reference zip itself contains files this check refuses." || true
fi

log ""; log "## Result"
log "sha256:      $(shasum -a 256 "$ZIP" | cut -d' ' -f1)"
log "size:        $(wc -c < "$ZIP" | tr -d ' ') bytes"
if [ $fails = 0 ]; then log "PASSED: $(basename "$ZIP")"; else log "FAILED: $fails check(s)"; fi
log ""; log "## File list (size, sha256, path)"
while IFS= read -r f; do
  printf '%9s  %s  %s\n' "$(wc -c < "$W/x/$f" | tr -d ' ')" "$(shasum -a 256 "$W/x/$f" | cut -d' ' -f1)" "$f" >> "$LOG"
done < "$W/files"
echo "log: $LOG"
[ $fails = 0 ]
