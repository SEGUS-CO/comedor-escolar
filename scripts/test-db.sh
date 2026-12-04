#!/usr/bin/env bash
# ==================================================================
# Full test suite: database rules + PHP. One command:  composer test   (or scripts/test-db.sh)
#
# 1. Creates a throwaway database (default: comedor_test), migrates it with dbmate, seeds it.
# 2. Runs migration/rollback checks, the SQL rule tests, the concurrency tests, PHPUnit and Pint.
# 3. Drops the database at the end, whatever happens.
#
# Needs: psql, dbmate, php. And a PostgreSQL SUPERUSER connection (it creates/drops the test
# database and switches between comedor_owner and comedor_app, so no role passwords are needed):
#   TEST_DB_ADMIN_URL   default postgres://postgres@127.0.0.1:55432/postgres  (docker compose up -d)
#   TEST_DB_NAME        default comedor_test
# Example against a local cluster:  TEST_DB_ADMIN_URL=postgres://postgres@localhost:5432/postgres composer test
# ==================================================================
set -euo pipefail

cd "$(dirname "$0")/.."

ADMIN_URL="${TEST_DB_ADMIN_URL:-postgres://postgres@127.0.0.1:55432/postgres}"
DB="${TEST_DB_NAME:-comedor_test}"

if [[ ! "$DB" =~ ^[a-z0-9_]*test[a-z0-9_]*$ ]]; then
    echo "Refusing to run: TEST_DB_NAME must contain 'test' (got '$DB'). This script DROPS that database." >&2
    exit 2
fi
for tool in psql dbmate php; do
    command -v "$tool" >/dev/null || { echo "Missing tool: $tool (see docs/DATABASE.md)" >&2; exit 2; }
done

# URL of another database on the same server: replace the path, keep credentials and query string.
db_url() {
    local base="${ADMIN_URL%%\?*}" query=""
    [[ "$ADMIN_URL" == *\?* ]] && query="${ADMIN_URL#*\?}"
    base="${base%/*}/$1"
    local extra="${2:-}"
    if [[ -n "$query" && -n "$extra" ]]; then echo "$base?$query&$extra"
    elif [[ -n "$query$extra" ]]; then echo "$base?$query$extra"
    else echo "$base"; fi
}

ADMIN_DB_URL="$(db_url "$DB")"
OWNER_URL="$(db_url "$DB" "role=comedor_owner")"      # superuser login, acting as the schema owner
[[ "$OWNER_URL" == *sslmode=* ]] || OWNER_URL="$OWNER_URL&sslmode=disable"

PASSED=0
pass() { PASSED=$((PASSED + 1)); echo "  PASS $*"; }
section() { echo; echo "── $* ──"; }
psql_admin() { psql "$ADMIN_URL" -X -q -v ON_ERROR_STOP=1 "$@"; }
psql_as() { local role="$1"; shift; PGOPTIONS="-c role=$role" psql "$ADMIN_DB_URL" -X -q -v ON_ERROR_STOP=1 "$@"; }
dbm() { dbmate --url "$OWNER_URL" --migrations-dir db/migrations --no-dump-schema "$@"; }

cleanup() {
    psql "$ADMIN_URL" -X -q -c "DROP DATABASE IF EXISTS ${DB}_concurrency WITH (FORCE)" -c "DROP DATABASE IF EXISTS ${DB}_demo WITH (FORCE)" -c "DROP DATABASE IF EXISTS $DB WITH (FORCE)" >/dev/null 2>&1 || true
}
trap cleanup EXIT

section "Server"
psql_admin -At -c "SELECT version()"
cleanup

section "Bootstrap, migrations and seed"
psql_admin -v db="$DB" -f db/bootstrap/create-roles-and-database.sql >/dev/null
dbm up >/dev/null
for _ in db/migrations/*.sql; do dbm rollback >/dev/null; done   # every migration, newest first
[[ "$(psql "$ADMIN_DB_URL" -X -At -c "SELECT count(*) FROM pg_tables WHERE schemaname = 'public' AND tablename <> 'schema_migrations'")" == 0 ]]
dbm up >/dev/null
pass "T24 dbmate up -> rollback of every migration (empty schema) -> up"

psql_admin -v db="$DB" -f db/bootstrap/create-roles-and-database.sql >/dev/null
psql_as comedor_owner -f db/seeds/demo.sql >/dev/null 2>&1
SEED_AGAIN="$(psql_as comedor_owner -f db/seeds/demo.sql 2>&1)"
grep -q "already exists: nothing loaded" <<<"$SEED_AGAIN"
pass "T26 bootstrap and seed are idempotent (run twice)"

section "SQL rule tests (as comedor_app)"
if ! SQL_OUT="$(psql "$ADMIN_DB_URL" -X -q -v ON_ERROR_STOP=1 -f tests/Database/schema_rules.sql 2>&1)"; then
    echo "$SQL_OUT" >&2
    exit 1
fi
sed -n 's/.*NOTICE:  PASS /  PASS /p' <<<"$SQL_OUT"
PASSED=$((PASSED + $(grep -c 'NOTICE:  PASS' <<<"$SQL_OUT")))

section "Concurrency (separate sessions, committed, on a copy of the test database)"
psql_admin -c "CREATE DATABASE ${DB}_concurrency TEMPLATE $DB OWNER comedor_owner"
CONC_URL="$(db_url "${DB}_concurrency")"
# Looked up as superuser: under RLS the application role sees nothing until the context is set.
DEMO_ID="$(psql "$CONC_URL" -X -At -c "SELECT id FROM schools WHERE code = 'DEMO'")"
TILL_ID="$(psql "$CONC_URL" -X -At -c "SELECT id FROM users WHERE email = 'till@demo.comedor.test'")"
till() {   # till <label> <student_code> <key> <seconds-to-hold-the-transaction>
    PGOPTIONS="-c role=comedor_app" psql "$CONC_URL" -X -q -At \
        -c "BEGIN" \
        -c "SELECT set_config('app.school_id', '$DEMO_ID', true), set_config('app.user_id', '$TILL_ID', true)" \
        -c "SELECT '$1 ' || movement_id || ' ' || was_duplicate FROM fn_register_meal_consumption((SELECT id FROM students WHERE student_code = '$2'), '$3')" \
        -c "SELECT pg_sleep($4)" -c "COMMIT" 2>&1 | grep -E "^$1 |ERROR" || true
}
OUT="$( { till A D0004 conc-key-A-0001 1.5 & sleep 0.4; till B D0004 conc-key-B-0002 0 & wait; } )"
printf '    %s\n' "${OUT//$'\n'/$'\n'    }"
grep -q "^A [0-9]* f" <<<"$OUT" && grep -q "ALREADY_CONSUMED_TODAY" <<<"$OUT"
pass "T22 two tills charge the same student at once: the second waits for the lock and gets ALREADY_CONSUMED_TODAY"

OUT="$( { till S1 D0005 conc-retry-0001 1.5 & sleep 0.4; till S2 D0005 conc-retry-0001 0 & wait; } )"
printf '    %s\n' "${OUT//$'\n'/$'\n'    }"
FIRST="$(sed -n 's/^S1 \([0-9]*\) f$/\1/p' <<<"$OUT")"
[[ -n "$FIRST" ]] && grep -q "^S2 $FIRST t$" <<<"$OUT"
[[ "$(psql "$CONC_URL" -X -At -c "SELECT count(*) FROM account_movements WHERE idempotency_key = 'conc-retry-0001'")" == 1 ]]
pass "T23 the same key from two sessions: the second waits and gets was_duplicate=true; one movement"

section "Demo SQL (load, identity, wipe) on a copy of the test database"
psql_admin -c "CREATE DATABASE ${DB}_demo TEMPLATE $DB OWNER comedor_owner" >/dev/null
DEMO_URL="$(db_url "${DB}_demo")"
demo_sql() { PGOPTIONS="-c role=comedor_owner" psql "$DEMO_URL" -X -q -v ON_ERROR_STOP=1 "$@" 2>&1; }
demo_count() { psql "$DEMO_URL" -X -At -c "$1"; }
BEFORE="$(demo_count "SELECT count(*) FROM account_movements")"

OUT="$(demo_sql -f db/demo/wipe-demo.sql || true)"
grep -q "pass -v confirm" <<<"$OUT" && [[ "$(demo_count "SELECT count(*) FROM account_movements")" == "$BEFORE" ]]
OUT="$(demo_sql -v confirm=wrong_name -f db/demo/wipe-demo.sql || true)"
grep -q "does not match" <<<"$OUT" && [[ "$(demo_count "SELECT count(*) FROM account_movements")" == "$BEFORE" ]]
OUT="$(demo_sql -v confirm="${DB}_demo" -f db/demo/wipe-demo.sql || true)"
grep -q "NOT demo schools" <<<"$OUT" && [[ "$(demo_count "SELECT count(*) FROM account_movements")" == "$BEFORE" ]]
pass "T65a wipe-demo refuses without confirm, with a wrong name, and while a non-demo school exists (nothing changed)"

demo_count "UPDATE schools SET is_demo = true" >/dev/null
demo_sql -v confirm="${DB}_demo" -f db/demo/wipe-demo.sql >/dev/null
[[ "$(demo_count "SELECT (SELECT count(*) FROM schools) + (SELECT count(*) FROM students) + (SELECT count(*) FROM account_movements) + (SELECT count(*) FROM audit_log)")" == 0 ]]
[[ "$(demo_count "SELECT string_agg(email, ',') FROM users")" == "system@comedor-escolar.invalid" ]]
[[ "$(demo_count "SELECT count(*) FROM roles")" -gt 0 && "$(demo_count "SELECT count(*) FROM role_permissions")" -gt 0 ]]
if demo_sql -c "TRUNCATE account_movements" >/dev/null; then echo "  FAIL T65b the ledger TRUNCATE guard was left disabled" >&2; exit 1; fi
if demo_sql -c "TRUNCATE audit_log" >/dev/null; then echo "  FAIL T65b the audit TRUNCATE guard was left disabled" >&2; exit 1; fi
pass "T65b wipe-demo empties every school, user (but the system user) and audit row; keeps the catalogs; guards back on"

demo_sql -f db/demo/1-load-demo-data.sql >/dev/null
[[ "$(demo_count "SELECT count(*) FROM students s JOIN schools c ON c.id = s.school_id WHERE c.code = 'DEMO' AND c.is_demo")" == 60 ]]
demo_sql -v name='Colegio de Prueba' -v short_name=CP -v primary='#0C1A40' -v accent='#00bac7' -v font=nunito \
    -v website='https://example.org' -f db/demo/2-demo-identity.sql >/dev/null
[[ "$(demo_count "SELECT name || '|' || short_name || '|' || brand_primary_color || '|' || brand_font || '|' || timezone FROM schools WHERE code = 'DEMO'")" \
    == "Colegio de Prueba|CP|#0c1a40|NUNITO|America/Bogota" ]]
demo_sql -v confirm="${DB}_demo" -f db/demo/wipe-demo.sql >/dev/null
[[ "$(demo_count "SELECT count(*) FROM schools")" == 0 ]]
psql_admin -c "DROP DATABASE ${DB}_demo WITH (FORCE)" >/dev/null
pass "T65c demo load (60 students, is_demo) -> identity from psql variables (others kept) -> wipe again"

section "Rollback guard"
# Later migrations may roll back; the BASE migration (it holds the ledger) must refuse.
LATER=$(( $(find db/migrations -name '*.sql' | wc -l) - 1 ))
for ((i = 0; i < LATER; i++)); do dbm rollback >/dev/null; done
if dbm rollback >/dev/null 2>&1; then echo "  FAIL T25 rollback of the base migration succeeded with money records" >&2; exit 1; fi
dbm up >/dev/null   # restore the later migrations for PHPUnit
pass "T25 dbmate rollback of the base migration refuses when money records exist"

section "PHPUnit (as comedor_app, inside transactions)"
export DB_CONNECTION=pgsql
export DB_URL="$ADMIN_DB_URL"
php artisan config:clear --ansi >/dev/null
php artisan test
pass "T27/T38+ PHPUnit suite (timezone round trip, Money, SchoolTime, SetLocale, DB error codes, translations)"

section "Code style"
vendor/bin/pint --test
pass "T28 pint --test"

echo
echo "All checks passed: $PASSED groups/tests OK on $(psql_admin -At -c 'SHOW server_version')."
