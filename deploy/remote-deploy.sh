#!/usr/bin/env bash
# Runs on the server for every deploy (called by .github/workflows/ci.yml after all checks pass).
#
#   bash ~/apps/mohamedabdoo/remote-deploy.sh <release.tar.gz> <git sha>
#
# Layout (created on first run):
#   ~/apps/mohamedabdoo/releases/<time>-<sha>   one folder per deploy, the last five are kept
#   ~/apps/mohamedabdoo/shared/.env             production settings (never in Git)
#   ~/apps/mohamedabdoo/shared/storage          uploads, backups, logs, sessions: survive every deploy
#   ~/apps/mohamedabdoo/current                 symlink to the live release; the domain's public_html
#                                               points at current/public
#
# The new release is installed, migrated and cached before `current` switches, so visitors never see a
# half-deployed site. Rollback: ln -sfn ~/apps/mohamedabdoo/releases/<older> ~/apps/mohamedabdoo/current
set -euo pipefail

APP="${APP_DIR:-$HOME/apps/mohamedabdoo}"
ARCHIVE="$1"
SHA="${2:-manual}"
PHP="${PHP:-php}"
COMPOSER="${COMPOSER:-composer}"
RELEASE="$APP/releases/$(date +%Y%m%d%H%M%S)-${SHA:0:12}"

[ -f "$APP/shared/.env" ] || { echo "Missing $APP/shared/.env (see docs/ci-cd.md)."; exit 1; }
mkdir -p "$APP/shared/storage"/{app/public,app/private,framework/cache/data,framework/sessions,framework/views,logs}

mkdir -p "$RELEASE"
tar -xzf "$ARCHIVE" -C "$RELEASE"
rm -f "$ARCHIVE"

ln -sfn "$APP/shared/.env" "$RELEASE/.env"
rm -rf "$RELEASE/storage" && ln -sfn "$APP/shared/storage" "$RELEASE/storage"

cd "$RELEASE"
"$COMPOSER" install --no-dev --prefer-dist --optimize-autoloader --no-interaction --no-progress
grep -q '^APP_KEY=base64:' .env || "$PHP" artisan key:generate --force
ln -sfn "$RELEASE/storage/app/public" public/storage

# Never put a debug or non-production configuration live: it would show settings and code to visitors.
if [ "$("$PHP" artisan tinker --execute='echo (int) (config("app.debug") || ! app()->isProduction());' 2>/dev/null | tail -1)" != "0" ]; then
  echo "shared/.env must have APP_ENV=production and APP_DEBUG=false. Nothing was switched."; exit 1
fi

# Database: back up (stop if that fails while migrations are pending), then migrate.
# Maintenance mode lives in the shared storage, so it also covers the release that is live now.
if "$PHP" artisan migrate:status --database=migrate >/dev/null 2>&1; then
  if "$PHP" artisan migrate:status --database=migrate --pending 2>/dev/null | grep -q Pending; then
    "$PHP" artisan portfolio:backup --no-media || { echo "Backup failed: not migrating."; exit 1; }
  fi
fi
"$PHP" artisan down --retry=30 || true
trap '"$PHP" artisan up' EXIT
"$PHP" artisan migrate --database=migrate --force
# First install only: import the original content (the importer never overwrites the owner's edits).
if [ "$("$PHP" artisan tinker --execute='echo \App\Models\Page::count();' 2>/dev/null | tail -1)" = "0" ]; then
  "$PHP" artisan db:seed --force
fi

"$PHP" artisan optimize:clear >/dev/null
"$PHP" artisan optimize
"$PHP" artisan filament:optimize

# Atomic switch: the web server follows the symlink to the new release.
ln -sfn "$RELEASE" "$APP/current.next" && mv -Tf "$APP/current.next" "$APP/current"
"$PHP" artisan queue:restart
"$PHP" artisan up
trap - EXIT

cd "$APP/releases" && ls -1dt */ | tail -n +6 | xargs -r rm -rf
echo "Deployed $RELEASE"

# Lists anything still to finish (mail, owner account, CV…) without failing the deploy.
"$PHP" "$APP/current/artisan" portfolio:preflight || echo "Preflight: items above still to finish."
