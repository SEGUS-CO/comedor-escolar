#!/usr/bin/env bash
# ==================================================================
# comedor-escolar — production deploy.
#
# Usage:   scripts/deploy.sh [--force] [--skip-build]
#   --force       deploy even inside the school's meal service hours.
#   --skip-build  do not rebuild frontend assets (backend-only change).
#
# Configuration lives OUTSIDE the repository, in /etc/comedor-escolar/deploy.env
# (or the file in $DEPLOY_ENV). See docs/DEPLOY.md for every variable.
#
# Order: checks -> fetch -> maintenance ON -> update code -> dependencies -> build
#        -> DB backup + migrations (only if pending) -> caches -> reload -> maintenance OFF
#        -> health check.
# If anything fails the script stops and LEAVES MAINTENANCE MODE ON: in a system that moves
# money it is safer to stay down than to serve half-deployed code. Instructions are printed.
# ==================================================================
set -Eeuo pipefail

FORCE=0
SKIP_BUILD=0
for arg in "$@"; do
    case "$arg" in
        --force)      FORCE=1 ;;
        --skip-build) SKIP_BUILD=1 ;;
        *) echo "Unknown option: $arg" >&2; exit 2 ;;
    esac
done

# ── Configuration ─────────────────────────────────────────────────
DEPLOY_ENV="${DEPLOY_ENV:-/etc/comedor-escolar/deploy.env}"
if [[ ! -r "$DEPLOY_ENV" ]]; then
    echo "❌ Cannot read $DEPLOY_ENV (see docs/DEPLOY.md)." >&2
    exit 1
fi
# shellcheck source=/dev/null
source "$DEPLOY_ENV"

: "${APP_DIR:?APP_DIR is required}"                 # e.g. /var/www/comedor-escolar
: "${APP_URL:?APP_URL is required}"                 # e.g. https://comedor.example.org
: "${DBMATE_DATABASE_URL:?DBMATE_DATABASE_URL is required}"   # comedor_owner connection (never Laravel's)
BRANCH="${BRANCH:-main}"
WEB_USER="${WEB_USER:-www-data}"
WEB_GROUP="${WEB_GROUP:-www-data}"
PHP_FPM_SERVICE="${PHP_FPM_SERVICE:-php8.4-fpm}"
BACKUP_DIR="${BACKUP_DIR:-/var/backups/comedor-escolar}"
SERVICE_HOURS="${SERVICE_HOURS:-}"                  # e.g. "11:00-14:30" (server local time); empty = no guard
LOG_FILE="${LOG_FILE:-/var/log/comedor-escolar/deploy.log}"

mkdir -p "$(dirname "$LOG_FILE")"
exec > >(tee -a "$LOG_FILE") 2>&1

STEP="start"
MAINTENANCE_ON=0
step() { STEP="$1"; echo; echo "▶ $(date '+%F %T') — $1"; }

# shellcheck disable=SC2329  # invoked indirectly, by `trap on_error ERR` below
on_error() {
    local code=$?
    echo
    echo "❌ Deploy FAILED at step: $STEP (exit $code)."
    if [[ $MAINTENANCE_ON -eq 1 ]]; then
        echo "   The application is still in MAINTENANCE MODE on purpose."
        echo "   Previous commit: $(cat "$APP_DIR/.deploy/previous_commit" 2>/dev/null || echo unknown)"
        echo "   Fix the cause and run the deploy again, or roll back (docs/DEPLOY.md, \"Rollback\")."
        echo "   To reopen without fixing (only if you are sure): cd $APP_DIR && php artisan up"
    fi
    exit "$code"
}
trap on_error ERR

# ── Pre-flight checks (nothing is touched yet) ────────────────────
step "Pre-flight checks"

if [[ $EUID -eq 0 ]]; then
    echo "Do not run the deploy as root; use the deploy user (sudo is used only where needed)." >&2
    exit 1
fi

# Only one deploy at a time.
exec 9>"/tmp/comedor-escolar-deploy.lock"
flock -n 9 || { echo "Another deploy is running." >&2; exit 1; }

# Do not deploy while the dining room is serving.
if [[ -n "$SERVICE_HOURS" && $FORCE -eq 0 ]]; then
    now=$(date +%H%M); from=${SERVICE_HOURS%-*}; to=${SERVICE_HOURS#*-}
    if (( 10#$now >= 10#${from/:/} && 10#$now < 10#${to/:/} )); then
        echo "⛔ Inside meal service hours ($SERVICE_HOURS). Use --force if it is an emergency." >&2
        exit 1
    fi
fi

for cmd in git composer php dbmate pg_dump curl flock; do
    command -v "$cmd" >/dev/null || { echo "Missing command: $cmd" >&2; exit 1; }
done
[[ $SKIP_BUILD -eq 1 ]] || command -v npm >/dev/null || { echo "Missing command: npm" >&2; exit 1; }

cd "$APP_DIR"

if [[ -n "$(git status --porcelain --untracked-files=no)" ]]; then
    echo "The server has local changes to versioned files. Production is never edited by hand:" >&2
    git status --short --untracked-files=no >&2
    exit 1
fi

# ── Fetch ─────────────────────────────────────────────────────────
step "Fetching $BRANCH from origin"
git fetch --prune origin "$BRANCH"
current=$(git rev-parse HEAD)
target=$(git rev-parse "origin/$BRANCH")
if [[ "$current" == "$target" && $FORCE -eq 0 ]]; then
    echo "✅ Already on $(git rev-parse --short HEAD). Nothing to deploy (use --force to redeploy)."
    # A deploy that failed after updating the code leaves HEAD on the target AND maintenance mode on;
    # a plain re-run would stop here. Say so instead of exiting silently.
    if [[ -f storage/framework/down ]]; then
        echo "⚠️  The application is in MAINTENANCE MODE (a previous deploy probably failed)."
        echo "    Fix the cause and run: scripts/deploy.sh --force   (see docs/DEPLOY.md)"
    fi
    exit 0
fi
echo "   $(git rev-parse --short "$current") -> $(git rev-parse --short "$target")"
git --no-pager log --oneline "$current..$target" | head -20

# ── Maintenance mode ──────────────────────────────────────────────
step "Maintenance mode ON"
php artisan down --retry=60 --refresh=15
MAINTENANCE_ON=1

mkdir -p .deploy
echo "$current" > .deploy/previous_commit

# ── Code ──────────────────────────────────────────────────────────
step "Updating code"
git merge --ff-only "origin/$BRANCH"

step "Preparing writable directories"
mkdir -p storage/app/private storage/app/public storage/framework/{cache,sessions,views} storage/logs bootstrap/cache
# The deploy user must belong to $WEB_GROUP (docs/DEPLOY.md). Group-writable (umask 002 keeps new files that way),
# no recursive chown to root. Absolute paths so the sudoers rules in docs/DEPLOY.md match them exactly.
# sudo -n: never prompt. If a sudoers rule does not match, fail now (on_error explains) instead of hanging
# for a password while the site is in maintenance mode.
sudo -n chgrp -R "$WEB_GROUP" "$APP_DIR/storage" "$APP_DIR/bootstrap/cache"
sudo -n chmod -R ug+rwX "$APP_DIR/storage" "$APP_DIR/bootstrap/cache"

step "PHP dependencies"
composer install --no-dev --optimize-autoloader --no-interaction --no-progress

if [[ $SKIP_BUILD -eq 0 ]]; then
    step "Frontend assets"
    npm ci --no-audit --no-fund
    npm run build
fi

# ── Database ──────────────────────────────────────────────────────
# dbmate runs as comedor_owner (DBMATE_DATABASE_URL), never with Laravel's comedor_app credentials.
# --no-dump-schema: do not write db/schema.sql on the server (it would dirty the working tree).
DBMATE=(dbmate --url "$DBMATE_DATABASE_URL" --migrations-dir db/migrations --no-dump-schema)

step "Checking pending migrations"
if "${DBMATE[@]}" status --exit-code >/dev/null 2>&1; then
    echo "   No pending migrations."
else
    "${DBMATE[@]}" status || true

    step "Database backup before migrating"
    mkdir -p "$BACKUP_DIR"
    backup="$BACKUP_DIR/pre-deploy_$(date +%Y%m%d_%H%M%S)_$(git rev-parse --short HEAD).dump"
    # pg_dump must be the same major version as the server (or newer).
    # umask 077: the dump holds personal data of minors; readable by the deploy user only.
    (umask 077 && pg_dump --dbname="$DBMATE_DATABASE_URL" --format=custom --file="$backup")
    pg_restore --list "$backup" >/dev/null   # proves the file is readable
    echo "   Backup: $backup ($(du -h "$backup" | cut -f1))"

    step "Applying migrations"
    "${DBMATE[@]}" migrate
fi

# ── Laravel caches and services ───────────────────────────────────
step "Laravel caches"
php artisan optimize:clear
php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan event:cache
php artisan storage:link 2>/dev/null || true

step "Reloading PHP-FPM (OPcache) and restarting queue workers"
sudo -n systemctl reload "$PHP_FPM_SERVICE"
php artisan queue:restart

# ── Back online ───────────────────────────────────────────────────
step "Maintenance mode OFF"
php artisan up
MAINTENANCE_ON=0

step "Health check"
for _ in 1 2 3 4 5; do
    if curl -fsS --max-time 10 "$APP_URL/up" >/dev/null; then
        echo "✅ Deploy completed: $(git rev-parse --short HEAD) — $(git log -1 --format=%s)"
        exit 0
    fi
    sleep 3
done
echo "⚠️  The application is up but $APP_URL/up does not answer. Check the logs NOW:"
echo "    tail -n 100 $APP_DIR/storage/logs/laravel.log"
exit 1
