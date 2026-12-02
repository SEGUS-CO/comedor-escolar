#!/usr/bin/env bash
# ==================================================================
# Presentation demo, one command:  scripts/demo.sh
#
#   1. rebuilds the local demo database (php artisan demo:setup: refuses unless APP_ENV=local and
#      the database is comedor_dev),
#   2. builds the front-end assets,
#   3. starts the queue worker (low-balance e-mails, written to storage/logs/laravel.log) and the web
#      server on http://localhost:8000. Ctrl+C stops both.
#
# Prerequisites (docs/DEMO.md): PHP 8.4, Composer, Node 22, dbmate, a local PostgreSQL where the
# bootstrap was run for comedor_dev, and a .env with DB_* (comedor_app) and DATABASE_URL (comedor_owner).
# ==================================================================
set -euo pipefail
cd "$(dirname "$0")/.."

PORT="${DEMO_PORT:-8000}"
HOST="${DEMO_HOST:-127.0.0.1}"   # DEMO_HOST=0.0.0.0 to open it from a phone on the same network
[[ -f .env ]] || { echo "Missing .env: see docs/DEMO.md (section 'Primera vez')." >&2; exit 1; }
for tool in php composer npm dbmate; do
    command -v "$tool" >/dev/null || { echo "Missing tool: $tool (see docs/DEMO.md)" >&2; exit 1; }
done

# The demo uses the database queue (so alerts really go through a worker) and the simulated gateway.
export QUEUE_CONNECTION=database PAYMENT_GATEWAY=demo MAIL_MAILER=log PHP_CLI_SERVER_WORKERS=4

[[ -d vendor ]] || composer install --no-interaction --no-progress
[[ -d node_modules ]] || npm ci --ignore-scripts --no-audit --no-fund

php artisan optimize:clear >/dev/null
php artisan demo:setup
npm run build >/dev/null
echo "Assets built."

pids=()
cleanup() { kill "${pids[@]}" 2>/dev/null || true; }
trap cleanup EXIT INT TERM

php artisan queue:work --sleep=1 --tries=3 --quiet &
pids+=($!)
echo "Queue worker started (pid ${pids[0]})."

echo
echo "  Comedor Escolar demo: http://localhost:${PORT}"
echo "  Users: admin@demo.test, tesoreria@demo.test, cajero@demo.test, acudiente@demo.test — password demo1234"
echo "  POS without a scanner: type DEMO-A001 ... DEMO-A060 and press Enter."
echo "  Ctrl+C to stop."
echo
php artisan serve --host="$HOST" --port="$PORT" --no-reload &
pids+=($!)
wait -n "${pids[@]}"
