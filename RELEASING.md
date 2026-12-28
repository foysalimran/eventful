# Releasing Eventful

Pushing a version tag deploys the committed files to WordPress.org. CI does not build anything, so build before you commit.

## Every release

1. Set the new version in all four places:
   - `eventful.php`: the `Version:` header and `EVENTFUL_VERSION`
   - `README.txt`: `Stable tag`, plus the changelog entry
   - `package.json`: `version` (gulp names the zip from it)
2. Build, from the plugin root, on the Node version in `eventful-admin/.nvmrc` (`nvm use "$(cat eventful-admin/.nvmrc)"`). Skip the first two lines if that code didn't change:

   ```bash
   bash tools/build-admin.sh && \
   (cd src/Admin/GutenbergBlock && npm install && npm run build) && \
   yarn install && yarn build
   ```

   Build the admin app with `tools/build-admin.sh`, never `npm run build` in `eventful-admin/`. The script installs the exact versions in the lock file, so the bundle is what the "Admin bundle matches source" check expects. Pro 3.0.2 was first built with older packages and failed that check.
3. If anything in `core/` changed, run `bash tools/sync-core.sh` and commit the result in `eventful-pro` too. `bash tools/sync-core.sh --check` must say "in sync" before any release.
4. `main` only takes pull requests, and only when `admin-bundle`, `tec-checksum` and `php74` are green. Commit on the release branch, push it, and open a pull request titled `Release X.Y.Z`. When it is green, merge it with a commit message that starts with `Release `:

   ```bash
   gh pr merge <number> --merge --subject "Release X.Y.Z"
   ```

   Wait until the same three checks are green on `main` too. Then tag that commit. Use the bare version, with no `v`. Pushing the tag starts the release:

   ```bash
   git switch main && git pull
   git tag X.Y.Z
   git push origin X.Y.Z
   ```

5. Watch the run in the Actions tab. It fails before deploying if the tag, the `Version:` header, `EVENTFUL_VERSION` and `Stable tag` don't all match.
6. Publish the draft GitHub release it creates.

## Rules

- The commit message of the merge must start with `Release ` so the assets workflow skips it. Otherwise that workflow runs alongside the deploy.
- Only change `Stable tag` in a release commit.
- To update only the readme or the store assets, edit `README.txt` or `.wordpress-org/` and merge that into `main`. No tag is needed. This only works while the rest of the repo matches trunk, so it stops with "Other files have been modified" when unreleased code is on `main`. That failure is harmless.
