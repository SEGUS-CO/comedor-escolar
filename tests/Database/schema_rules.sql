-- ==================================================================
-- Database rule tests. Run by scripts/test-db.sh against comedor_test (after migration + demo seed).
--
-- Connected as a superuser ONLY to switch roles: setup runs as comedor_owner, every assertion
-- runs as comedor_app (the real application role, under RLS). Everything ends in ROLLBACK.
-- A failing test raises an exception, so psql (ON_ERROR_STOP) exits non-zero.
-- Each passing test prints "PASS Txx ...". Test ids match docs/PHASE0_SUMMARY.md.
-- ==================================================================
\set ON_ERROR_STOP on
\set QUIET on
SET client_min_messages = notice;

BEGIN;

-- ── Helpers (session-local) ─────────────────────────────────────────
CREATE FUNCTION pg_temp.pass(p_ok BOOLEAN, p_label TEXT) RETURNS void LANGUAGE plpgsql AS $$
BEGIN
    IF p_ok IS NOT TRUE THEN RAISE EXCEPTION 'FAIL %', p_label; END IF;
    RAISE NOTICE 'PASS %', p_label;
END $$;

-- Runs p_sql and requires it to fail with MESSAGE = p_code (or SQLSTATE = p_code).
CREATE FUNCTION pg_temp.expect_error(p_sql TEXT, p_code TEXT, p_label TEXT) RETURNS void LANGUAGE plpgsql AS $$
BEGIN
    BEGIN
        EXECUTE p_sql;
    EXCEPTION WHEN OTHERS THEN
        IF SQLERRM = p_code OR SQLSTATE = p_code THEN
            RAISE NOTICE 'PASS % (%)', p_label, p_code;
            RETURN;
        END IF;
        RAISE EXCEPTION 'FAIL %: expected %, got % / %', p_label, p_code, SQLSTATE, SQLERRM;
    END;
    RAISE EXCEPTION 'FAIL %: expected error %, but it succeeded', p_label, p_code;
END $$;
GRANT EXECUTE ON FUNCTION pg_temp.pass(BOOLEAN, TEXT), pg_temp.expect_error(TEXT, TEXT, TEXT) TO PUBLIC;

-- ── Setup as owner: a second school (USD, no money yet) with one student ──
SET LOCAL ROLE comedor_owner;
INSERT INTO schools (code, name, country_code, currency_code, default_locale, timezone)
VALUES ('OTHER', 'Other School', 'US', 'USD', 'en', 'America/New_York');
INSERT INTO students (school_id, student_code, first_names, last_names)
SELECT id, 'X1', 'Foreign', 'Student' FROM schools WHERE code = 'OTHER';
INSERT INTO accounts (school_id, student_id) SELECT school_id, id FROM students WHERE student_code = 'X1';
CREATE TEMP TABLE ids ON COMMIT DROP AS
SELECT (SELECT id FROM schools WHERE code = 'DEMO')  AS demo,
       (SELECT id FROM schools WHERE code = 'OTHER') AS other,
       (SELECT id FROM students WHERE student_code = 'X1') AS x1;
GRANT SELECT ON ids TO comedor_app;

-- ══ From here on: the application role ═════════════════════════════
SET LOCAL ROLE comedor_app;

-- ── Isolation (RLS) ──
SELECT set_config('app.school_id', '', true);
SELECT pg_temp.pass((SELECT count(*) FROM students) = 0 AND (SELECT count(*) FROM account_movements) = 0,
                    'T01 no app.school_id: no student or movement is visible');

SELECT set_config('app.school_id', (SELECT demo FROM ids)::text, true);
SELECT pg_temp.pass((SELECT count(*) FROM students) = 20 AND NOT EXISTS (SELECT 1 FROM students WHERE student_code = 'X1'),
                    'T02 DEMO context: 20 students, the other school''s student is invisible');

SELECT pg_temp.expect_error(format(
    'INSERT INTO students (school_id, student_code, first_names, last_names) VALUES (%s, %L, %L, %L)',
    (SELECT other FROM ids), 'X2', 'Intruder', 'Test'),
    '42501', 'T03 cannot insert into another school (RLS WITH CHECK)');

-- ── Consumption ──
DO $$
DECLARE v_student BIGINT; r RECORD; r2 RECORD;
BEGIN
    v_student := fn_resolve_qr_token('demo-qr-0003');
    SELECT * INTO r FROM fn_register_meal_consumption(v_student, 'pos-uuid-aaaa-0001', NULL);
    PERFORM pg_temp.pass(r.balance_after_units = 2 AND NOT r.was_duplicate,
                         'T04 QR demo-qr-0003 resolved and meal recorded: balance 3 -> 2');
    SELECT * INTO r2 FROM fn_register_meal_consumption(v_student, 'pos-uuid-aaaa-0001', NULL);
    PERFORM pg_temp.pass(r2.was_duplicate AND r2.movement_id = r.movement_id AND r2.balance_after_units = 2,
                         'T05 same idempotency_key returns the same movement (no double charge)');
END $$;

SELECT pg_temp.expect_error(format('SELECT fn_register_meal_consumption(%s, %L, NULL)',
    (SELECT id FROM students WHERE student_code = 'D0003'), 'pos-uuid-aaaa-0002'),
    'ALREADY_CONSUMED_TODAY', 'T06 second meal on the same day rejected');
SELECT pg_temp.expect_error(format('SELECT fn_register_meal_consumption(%s, %L, NULL)',
    (SELECT id FROM students WHERE student_code = 'D0020'), 'pos-uuid-aaaa-0003'),
    'INSUFFICIENT_BALANCE', 'T07 zero balance rejected');
SELECT pg_temp.expect_error(format('SELECT fn_register_meal_consumption(%s, %L, NULL)',
    (SELECT id FROM students WHERE student_code = 'D0004'), 'pos-uuid-aaaa-0001'),
    'IDEMPOTENCY_KEY_REUSED', 'T08 key reused for another student rejected');
SELECT pg_temp.expect_error(format('SELECT fn_register_meal_consumption(%s, %L, NULL)',
    (SELECT x1 FROM ids), 'pos-uuid-aaaa-0009'),
    'STUDENT_ACCOUNT_NOT_FOUND', 'T09 student of another school (explicit id) rejected');

-- ── Immutable ledger ──
SELECT pg_temp.expect_error('UPDATE account_movements SET quantity_units = 100 WHERE id = (SELECT min(id) FROM account_movements)',
    '42501', 'T10 application cannot UPDATE movements');
SELECT pg_temp.expect_error('DELETE FROM account_movements', '42501', 'T11 application cannot DELETE movements');
SELECT pg_temp.expect_error(
    'INSERT INTO account_movements (school_id, account_id, student_id, movement_type, quantity_units, unit_price_minor,
                                    balance_after_units, account_sequence, idempotency_key, reason)
     SELECT a.school_id, a.id, a.student_id, ''ADJUSTMENT'', -50, 1200000, 999, 0, ''bad-adjustment-1'', ''negative test''
     FROM accounts a JOIN students s ON s.id = a.student_id WHERE s.student_code = ''D0005''',
    'INSUFFICIENT_BALANCE', 'T12 direct insert leaving a negative balance rejected (trigger ignores the sent balance)');

-- ── QR tokens ──
UPDATE student_qr_tokens SET revoked_at = now(), revocation_reason = 'Lost card' WHERE token_hint = '0007';
SELECT pg_temp.expect_error(
    'UPDATE student_qr_tokens SET revoked_at = NULL, revocation_reason = NULL WHERE token_hint = ''0007''',
    'QR_TOKEN_REVOKED_FOREVER', 'T13 a revoked token cannot be reactivated');
SELECT pg_temp.expect_error('SELECT fn_resolve_qr_token(''demo-qr-0007'')', 'INVALID_TOKEN',
    'T14 a revoked QR no longer resolves');

-- ── Prices ──
SELECT pg_temp.expect_error(format(
    'INSERT INTO meal_prices (school_id, price_minor, valid_from) VALUES (%s, 1300000, DATE ''2026-11-01'')',
    (SELECT demo FROM ids)), '23P01', 'T15 overlapping price validity rejected (EXCLUDE)');

-- ── Audit ──
SELECT pg_temp.pass((SELECT count(*) FROM audit_log) > 0
                    AND NOT EXISTS (SELECT 1 FROM audit_log WHERE school_id IS DISTINCT FROM fn_current_school_id()),
                    'T16 the application only sees audit rows of its own school');
SELECT pg_temp.pass(NOT EXISTS (SELECT 1 FROM audit_log WHERE table_name = 'student_qr_tokens'
                                AND (new_values ? 'token_hash' OR old_values ? 'token_hash')),
                    'T17 the audit trail never stores the QR hash');

-- ── Reversals ──
DO $$
DECLARE v BIGINT; r RECORD;
BEGIN
    SELECT id INTO v FROM account_movements WHERE idempotency_key = 'pos-uuid-aaaa-0001';
    SELECT * INTO r FROM fn_reverse_movement(v, 'Reversal test', 'rev-0001-xyz', NULL);
    PERFORM pg_temp.pass(r.balance_after_units = 3, 'T18 a reversal gives the meal back (balance 3)');
    PERFORM pg_temp.expect_error(format('SELECT fn_reverse_movement(%s, %L, %L, NULL)', v, 'Double reversal', 'rev-0002-xyz'),
                                 'ALREADY_REVERSED', 'T19 a movement is reversed only once');
END $$;
SELECT pg_temp.expect_error(format('SELECT fn_register_meal_consumption(%s, %L, NULL)',
    (SELECT id FROM students WHERE student_code = 'D0003'), 'pos-uuid-aaaa-0010'),
    'ALREADY_CONSUMED_TODAY', 'T20 a reversed meal still occupies its day (documented decision)');

-- ── Currencies ──
SELECT pg_temp.expect_error(
    'INSERT INTO account_movements (school_id, account_id, student_id, movement_type, quantity_units, currency_code,
                                    unit_price_minor, balance_after_units, account_sequence, idempotency_key, reason)
     SELECT a.school_id, a.id, a.student_id, ''ADJUSTMENT'', 1, ''USD'', 500, 0, 0, ''usd-adjustment-1'', ''currency test''
     FROM accounts a JOIN students s ON s.id = a.student_id WHERE s.student_code = ''D0005''',
    'CURRENCY_MISMATCH', 'T29 a movement in a currency other than the school''s is rejected');

DO $$
DECLARE v_price RECORD;
BEGIN
    INSERT INTO meal_prices (school_id, price_minor, valid_from, valid_until)
    VALUES (fn_current_school_id(), 1000000, DATE '2025-01-01', DATE '2025-12-31')
    RETURNING currency_code INTO v_price;
    PERFORM pg_temp.pass(v_price.currency_code = 'COP', 'T32 an omitted currency_code is filled with the school''s currency');
END $$;

-- Locked, even when the caller is working in ANOTHER school's context (SECURITY DEFINER check)
SELECT set_config('app.school_id', (SELECT other FROM ids)::text, true);
SELECT pg_temp.expect_error(format('UPDATE schools SET currency_code = ''USD'' WHERE id = %s', (SELECT demo FROM ids)),
    'CURRENCY_LOCKED', 'T30 a school with movements cannot change its currency');

UPDATE schools SET currency_code = 'EUR' WHERE code = 'OTHER';
SELECT pg_temp.pass((SELECT currency_code FROM schools WHERE code = 'OTHER') = 'EUR',
                    'T31 a school without money records can still change its currency');

SELECT pg_temp.expect_error('UPDATE schools SET timezone = ''Mars/Olympus'' WHERE code = ''OTHER''',
    'INVALID_TIMEZONE', 'T33 an unknown time zone is rejected');

DO $$
DECLARE v_top_up BIGINT;
BEGIN
    INSERT INTO top_ups (school_id, account_id, channel, quantity_units, unit_price_minor)
    SELECT school_id, id, 'GATEWAY', 10, 500 FROM accounts WHERE student_id = (SELECT x1 FROM ids)
    RETURNING id INTO v_top_up;
    PERFORM pg_temp.expect_error(format(
        'INSERT INTO gateway_payments (school_id, top_up_id, gateway_code, reference, amount_minor) VALUES (%s, %s, ''wompi'', ''ref-eur-1'', 5000)',
        fn_current_school_id(), v_top_up),
        '23514', 'T34 Wompi refuses a non-COP payment (chk_gateway_payments_wompi_currency)');
END $$;

-- ── Catalogs ──
SELECT pg_temp.pass((SELECT array_agg(code ORDER BY display_order) FROM document_types WHERE country_code = 'CO')
                    = ARRAY['CC', 'TI', 'RC', 'CE', 'PA', 'NIT']::varchar[],
                    'T35 Colombian document types are seeded (CC, TI, RC, CE, PA, NIT)');
SELECT pg_temp.pass((SELECT count(*) FROM currencies) = 10
                    AND (SELECT minor_unit = 2 AND display_decimals = 0 FROM currencies WHERE code = 'COP')
                    AND (SELECT minor_unit = 0 FROM currencies WHERE code = 'CLP'),
                    'T36 currencies seeded with ISO minor units (COP 2/0, CLP 0)');
SELECT set_config('app.school_id', (SELECT demo FROM ids)::text, true);
SELECT pg_temp.expect_error(format(
    'INSERT INTO guardians (school_id, first_names, last_names, document_number) VALUES (%s, %L, %L, %L)',
    (SELECT demo FROM ids), 'No', 'Type', '123'),
    '23514', 'T37 a document number without a document type is rejected');

-- ── Immutability for the owner too ──
SET LOCAL ROLE comedor_owner;
SELECT pg_temp.expect_error('UPDATE account_movements SET quantity_units = 5 WHERE id = (SELECT min(id) FROM account_movements)',
    'IMMUTABLE_RECORD', 'T21a even the owner cannot UPDATE the ledger');
SELECT pg_temp.expect_error('TRUNCATE account_movements', 'IMMUTABLE_RECORD', 'T21b even the owner cannot TRUNCATE the ledger');

ROLLBACK;
