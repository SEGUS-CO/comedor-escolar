-- ==================================================================
-- WIPE the demo: deletes EVERY school, student, movement, user and audit row, and leaves the database
-- empty and ready for real use. Keeps the schema, the migrations, the reference catalogs (roles,
-- permissions, currencies, document types) and the internal system user.
--
-- Guards (it refuses and changes nothing unless ALL hold):
--   1. -v confirm=<database name>   you type the name of the database you mean to wipe;
--   2. every school is a demo (schools.is_demo = true): it never runs once a real school exists.
-- Everything happens in ONE transaction: either all is wiped or nothing is.
--
-- Before: take a backup (scripts/backup.sh). Run as the schema owner:
--   psql "$DBMATE_DATABASE_URL" -X -v ON_ERROR_STOP=1 -v confirm=comedor_escolar -f db/demo/wipe-demo.sql
-- After: delete the demo files (logos and transfer receipts) and the sessions, see docs/DEPLOY.md.
--
-- The ledger and the audit trail refuse TRUNCATE by design. This script switches those two guards off
-- INSIDE its transaction and back on before committing; nothing else is allowed meanwhile.
-- ==================================================================
\set ON_ERROR_STOP on

\if :{?confirm}
\else
    \echo 'Refused: pass -v confirm=<database name>. Nothing was changed.'
    \quit
\endif
SELECT :'confirm' = current_database() AS confirmed \gset
\if :confirmed
\else
    \echo 'Refused: confirm does not match the database name. Nothing was changed.'
    \quit
\endif

BEGIN;
SET LOCAL lock_timeout = '10s';

DO $$
DECLARE
    v_real INTEGER;
BEGIN
    SELECT count(*) INTO v_real FROM schools WHERE NOT is_demo;
    IF v_real > 0 THEN
        RAISE EXCEPTION 'Refused: % school(s) are NOT demo schools (is_demo = false). Nothing was changed.', v_real;
    END IF;
END $$;

SELECT (SELECT count(*) FROM schools) AS schools, (SELECT count(*) FROM students) AS students,
       (SELECT count(*) FROM account_movements) AS movements, (SELECT count(*) FROM users) AS users;

ALTER TABLE account_movements DISABLE TRIGGER trg_account_movements_no_truncate;
ALTER TABLE audit_log DISABLE TRIGGER trg_audit_log_no_truncate;

-- 1. Business data, queues and sessions (every table that hangs from schools, plus the framework tables).
TRUNCATE low_balance_alerts, gateway_events, gateway_payments, account_movements, top_ups, accounts,
         meal_prices, student_qr_tokens, student_guardians, guardians, students, user_roles, schools,
         audit_log, sessions, password_reset_tokens, cache, cache_locks, jobs, job_batches, failed_jobs
         RESTART IDENTITY;

-- 2. Kept tables (catalogs) may point to demo users in created_by / updated_by: clear those references.
DO $$
DECLARE
    r RECORD;
BEGIN
    FOR r IN
        SELECT c.conrelid::regclass AS tbl, a.attname AS col
        FROM pg_constraint c
        JOIN pg_attribute a ON a.attrelid = c.conrelid AND a.attnum = ANY (c.conkey)
        WHERE c.contype = 'f' AND c.confrelid = 'users'::regclass AND c.conrelid <> 'users'::regclass
    LOOP
        EXECUTE format('UPDATE %s SET %I = NULL WHERE %I IS NOT NULL', r.tbl, r.col, r.col);
    END LOOP;
END $$;

-- 3. Users: all but the internal system user (payment webhooks).
UPDATE users SET created_by = NULL, updated_by = NULL WHERE email = 'system@comedor-escolar.invalid';
DELETE FROM users WHERE email <> 'system@comedor-escolar.invalid';

-- 4. The deletions above were audited: start the audit trail empty too.
TRUNCATE audit_log RESTART IDENTITY;

ALTER TABLE audit_log ENABLE TRIGGER trg_audit_log_no_truncate;
ALTER TABLE account_movements ENABLE TRIGGER trg_account_movements_no_truncate;

SELECT (SELECT count(*) FROM schools) AS schools, (SELECT count(*) FROM students) AS students,
       (SELECT count(*) FROM account_movements) AS movements, (SELECT count(*) FROM users) AS users_left;
COMMIT;
\echo 'Demo wiped. Remaining user: the internal system user only.'
