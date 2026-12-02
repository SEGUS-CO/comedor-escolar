#!/usr/bin/env bash
# ==================================================================
# comedor-escolar — daily logical backup of the database (run by cron; see docs/DEPLOY.md).
#
# Usage:   scripts/backup.sh
#
# Reads the same configuration file as scripts/deploy.sh (/etc/comedor-escolar/deploy.env, or $DEPLOY_ENV):
#   DBMATE_DATABASE_URL    comedor_owner connection. The owner has BYPASSRLS, so the dump contains every
#                          school; an RLS-bound role would dump nothing (or fail).
#   BACKUP_DIR             where dumps are written (shared with the pre-deploy backups).
#   BACKUP_RETENTION_DAYS  daily dumps older than this are deleted (default 14). Pre-deploy dumps are kept.
#
# pg_dump must be the SAME major version as the PostgreSQL server, or newer: an older pg_dump refuses
# to dump a newer server. The script checks it before dumping.
# The dump is written to a .partial file, verified with pg_restore --list, then renamed: a file named
# daily_*.dump is always complete and readable.
# ==================================================================
set -Eeuo pipefail

DEPLOY_ENV="${DEPLOY_ENV:-/etc/comedor-escolar/deploy.env}"
if [[ ! -r "$DEPLOY_ENV" ]]; then
    echo "Cannot read $DEPLOY_ENV (see docs/DEPLOY.md)." >&2
    exit 1
fi
# shellcheck source=/dev/null
source "$DEPLOY_ENV"

: "${DBMATE_DATABASE_URL:?DBMATE_DATABASE_URL is required}"
BACKUP_DIR="${BACKUP_DIR:-/var/backups/comedor-escolar}"
BACKUP_RETENTION_DAYS="${BACKUP_RETENTION_DAYS:-14}"
if [[ ! "$BACKUP_RETENTION_DAYS" =~ ^[0-9]+$ ]] || (( BACKUP_RETENTION_DAYS < 1 )); then
    echo "BACKUP_RETENTION_DAYS must be a positive integer (got '$BACKUP_RETENTION_DAYS')." >&2
    exit 1
fi

for cmd in pg_dump pg_restore psql; do
    command -v "$cmd" >/dev/null || { echo "Missing command: $cmd" >&2; exit 1; }
done

# pg_dump major version >= server major version
server_major=$(( $(psql "$DBMATE_DATABASE_URL" -X -A -t -c 'SHOW server_version_num') / 10000 ))
client_major=$(pg_dump --version | grep -oE '[0-9]+' | head -n 1)
if (( client_major < server_major )); then
    echo "pg_dump $client_major is older than the server ($server_major). Install postgresql-client-$server_major." >&2
    exit 1
fi

umask 077   # dumps contain personal data of minors: readable by the backup owner only
mkdir -p "$BACKUP_DIR"

file="$BACKUP_DIR/daily_$(date +%Y%m%d_%H%M%S).dump"
partial="$file.partial"
trap 'rm -f "$partial"' EXIT

echo "$(date '+%F %T') backup start (pg_dump $client_major, server $server_major)"
pg_dump --dbname="$DBMATE_DATABASE_URL" --format=custom --file="$partial"
pg_restore --list "$partial" >/dev/null
mv "$partial" "$file"
echo "$(date '+%F %T') backup ok: $file ($(du -h "$file" | cut -f1))"

deleted=$(find "$BACKUP_DIR" -maxdepth 1 -type f -name 'daily_*.dump' -mtime +"$BACKUP_RETENTION_DAYS" -print -delete | wc -l)
echo "$(date '+%F %T') rotation: $deleted daily dump(s) older than $BACKUP_RETENTION_DAYS days deleted"
