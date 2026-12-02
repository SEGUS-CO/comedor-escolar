-- ==================================================================
-- Database rule tests. Run by scripts/test-db.sh against comedor_test (after migration + demo seed).
--
-- Connected as a superuser ONLY to switch roles: setup and "any path" checks run as comedor_owner,
-- every application assertion runs as comedor_app (the real application role, under RLS).
-- Everything ends in ROLLBACK. A failing test raises an exception, so psql (ON_ERROR_STOP) exits
-- non-zero. Each passing test prints "PASS Txx ...". Test ids match docs/PHASE0_SUMMARY.md.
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

-- Request context: school and acting user (NULL clears).
CREATE FUNCTION pg_temp.ctx(p_school BIGINT, p_user BIGINT) RETURNS void LANGUAGE sql AS $$
    SELECT set_config('app.school_id', COALESCE(p_school::text, ''), true),
           set_config('app.user_id',   COALESCE(p_user::text, ''), true);
$$;

-- Number of rows an UPDATE touched.
CREATE FUNCTION pg_temp.rows_updated(p_sql TEXT) RETURNS integer LANGUAGE plpgsql AS $$
DECLARE n INTEGER;
BEGIN
    EXECUTE p_sql;
    GET DIAGNOSTICS n = ROW_COUNT;
    RETURN n;
END $$;
GRANT EXECUTE ON FUNCTION pg_temp.pass(BOOLEAN, TEXT), pg_temp.expect_error(TEXT, TEXT, TEXT),
      pg_temp.ctx(BIGINT, BIGINT), pg_temp.rows_updated(TEXT) TO PUBLIC;

-- ── Setup as owner ──────────────────────────────────────────────────
-- A second school (USD, no money yet) with one student and one staff member; a platform admin.
SET LOCAL ROLE comedor_owner;
INSERT INTO schools (code, name, country_code, currency_code, default_locale, timezone)
VALUES ('OTHER', 'Other School', 'US', 'USD', 'en', 'America/New_York');
INSERT INTO students (school_id, student_code, first_names, last_names)
SELECT id, 'X1', 'Foreign', 'Student' FROM schools WHERE code = 'OTHER';
INSERT INTO users (name, email) VALUES ('Other Staff', 'staff@other.test'), ('Platform Admin', 'platform@other.test');
INSERT INTO user_roles (user_id, role_id, role_is_platform, school_id)
SELECT u.id, r.id, r.is_platform, s.id FROM users u, roles r, schools s
WHERE u.email = 'staff@other.test' AND r.code = 'cashier' AND s.code = 'OTHER';
INSERT INTO user_roles (user_id, role_id, role_is_platform, school_id)
SELECT u.id, r.id, r.is_platform, NULL FROM users u, roles r
WHERE u.email = 'platform@other.test' AND r.code = 'platform_admin';

CREATE TEMP TABLE ids ON COMMIT DROP AS
SELECT (SELECT id FROM schools WHERE code = 'DEMO')  AS demo,
       (SELECT id FROM schools WHERE code = 'OTHER') AS other,
       (SELECT id FROM students WHERE student_code = 'X1') AS x1,
       (SELECT id FROM users WHERE email = 'till@demo.comedor.test')  AS till,
       (SELECT id FROM users WHERE email = 'admin@demo.comedor.test') AS admin,
       (SELECT id FROM users WHERE email = 'staff@other.test')        AS other_staff,
       (SELECT id FROM users WHERE email = 'platform@other.test')     AS platform;
CREATE TEMP TABLE st ON COMMIT DROP AS SELECT student_code AS code, id FROM students;
CREATE TEMP TABLE scratch (k TEXT PRIMARY KEY, v BIGINT) ON COMMIT DROP;
GRANT SELECT ON ids, st TO comedor_app;
GRANT ALL ON scratch TO comedor_app, comedor_owner;

-- ══ From here on: the application role ═════════════════════════════
SET LOCAL ROLE comedor_app;

-- ── Isolation (RLS) ──
SELECT pg_temp.ctx(NULL, NULL);
SELECT pg_temp.pass((SELECT count(*) FROM students) = 0 AND (SELECT count(*) FROM account_movements) = 0,
                    'T01 no app.school_id: no student or movement is visible');

SELECT pg_temp.ctx((SELECT demo FROM ids), (SELECT till FROM ids));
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
    SELECT * INTO r FROM fn_register_meal_consumption(v_student, 'pos-uuid-aaaa-0001');
    PERFORM pg_temp.pass(r.balance_after_units = 2 AND NOT r.was_duplicate,
                         'T04 QR demo-qr-0003 resolved and meal recorded: balance 3 -> 2');
    SELECT * INTO r2 FROM fn_register_meal_consumption(v_student, 'pos-uuid-aaaa-0001');
    PERFORM pg_temp.pass(r2.was_duplicate AND r2.movement_id = r.movement_id AND r2.balance_after_units = 2,
                         'T05 same idempotency_key returns the same movement (no double charge)');
    PERFORM pg_temp.pass((SELECT created_by FROM account_movements WHERE id = r.movement_id) = (SELECT till FROM ids),
                         'T58 created_by is taken from app.user_id (no user parameter)');
END $$;

SELECT pg_temp.expect_error(format('SELECT fn_register_meal_consumption(%s, %L)',
    (SELECT id FROM st WHERE code = 'D0003'), 'pos-uuid-aaaa-0002'),
    'ALREADY_CONSUMED_TODAY', 'T06 second meal on the same day rejected');
SELECT pg_temp.expect_error(format('SELECT fn_register_meal_consumption(%s, %L)',
    (SELECT id FROM st WHERE code = 'D0020'), 'pos-uuid-aaaa-0003'),
    'INSUFFICIENT_BALANCE', 'T07 zero balance rejected');
SELECT pg_temp.expect_error(format('SELECT fn_register_meal_consumption(%s, %L)',
    (SELECT id FROM st WHERE code = 'D0004'), 'pos-uuid-aaaa-0001'),
    'IDEMPOTENCY_KEY_REUSED', 'T08 key reused for another student rejected');
SELECT pg_temp.expect_error(format('SELECT fn_register_meal_consumption(%s, %L)',
    (SELECT x1 FROM ids), 'pos-uuid-aaaa-0009'),
    'STUDENT_ACCOUNT_NOT_FOUND', 'T09 student of another school (explicit id) rejected by the SECURITY DEFINER function');

SELECT pg_temp.expect_error(format('SELECT fn_register_meal_consumption(%s, %L, now() + interval ''10 minutes'')',
    (SELECT id FROM st WHERE code = 'D0006'), 'pos-uuid-future-01'),
    'CONSUMED_AT_OUT_OF_RANGE', 'T50a a meal in the future (beyond 2 minutes) is rejected');
SELECT pg_temp.expect_error(format('SELECT fn_register_meal_consumption(%s, %L, now() - interval ''13 hours'')',
    (SELECT id FROM st WHERE code = 'D0006'), 'pos-uuid-late-0001'),
    'CONSUMED_AT_OUT_OF_RANGE', 'T50b a meal older than 12 hours is rejected');
SELECT pg_temp.pass((SELECT NOT was_duplicate FROM fn_register_meal_consumption(
                        (SELECT id FROM st WHERE code = 'D0006'), 'pos-uuid-skew-0001', now() + interval '1 minute')),
                    'T50c a clock skew within the 2-minute tolerance is accepted');

SELECT pg_temp.ctx((SELECT demo FROM ids), NULL);
SELECT pg_temp.expect_error(format('SELECT fn_register_meal_consumption(%s, %L)',
    (SELECT id FROM st WHERE code = 'D0004'), 'pos-uuid-nouser-01'),
    'NO_USER_CONTEXT', 'T52 money functions refuse without app.user_id');
SELECT pg_temp.ctx(NULL, (SELECT till FROM ids));
SELECT pg_temp.expect_error(format('SELECT fn_register_meal_consumption(%s, %L)',
    (SELECT id FROM st WHERE code = 'D0004'), 'pos-uuid-noschool'),
    'NO_SCHOOL_CONTEXT', 'T52b money functions refuse without app.school_id');
SELECT pg_temp.ctx((SELECT demo FROM ids), (SELECT till FROM ids));

-- ── The ledger is written only by functions ──
SELECT pg_temp.expect_error('UPDATE account_movements SET quantity_units = 100 WHERE id = (SELECT min(id) FROM account_movements)',
    '42501', 'T10 application cannot UPDATE movements');
SELECT pg_temp.expect_error('DELETE FROM account_movements', '42501', 'T11 application cannot DELETE movements');
SELECT pg_temp.expect_error(
    'INSERT INTO account_movements (school_id, account_id, student_id, movement_type, quantity_units, unit_price_minor,
                                    balance_after_units, account_sequence, top_up_id, idempotency_key)
     SELECT a.school_id, a.id, a.student_id, ''PURCHASE'', 50, 1200000, 0, 0,
            (SELECT min(id) FROM top_ups), ''direct-purchase-1''
     FROM accounts a JOIN students s ON s.id = a.student_id WHERE s.student_code = ''D0005''',
    '42501', 'T38 application cannot INSERT a PURCHASE (or any movement) directly');

-- ── Adjustments and refunds ──
DO $$
DECLARE r RECORD; r2 RECORD; v_d5 BIGINT := (SELECT id FROM st WHERE code = 'D0005');
BEGIN
    SELECT * INTO r FROM fn_adjust_balance(v_d5, 2, 'Meals lost by a system error', 'adjust-0001-xyz');
    PERFORM pg_temp.pass(r.balance_after_units = 4, 'T53a fn_adjust_balance adds meals (2 -> 4)');
    SELECT * INTO r2 FROM fn_adjust_balance(v_d5, 2, 'Meals lost by a system error', 'adjust-0001-xyz');
    PERFORM pg_temp.pass(r2.was_duplicate AND r2.movement_id = r.movement_id, 'T53b adjustments are idempotent');
    PERFORM pg_temp.expect_error(format('SELECT fn_adjust_balance(%s, 0, %L, %L)', v_d5, 'Zero adjustment', 'adjust-0002-xyz'),
                                 'INVALID_QUANTITY', 'T53c an adjustment of 0 meals is rejected');
    PERFORM pg_temp.expect_error(format('SELECT fn_adjust_balance(%s, 1, %L, %L)', v_d5, 'no', 'adjust-0003-xyz'),
                                 'REASON_REQUIRED', 'T53d an adjustment needs a reason');
    SELECT * INTO r FROM fn_refund(v_d5, 1, 'Student left the school', 'refund-0001-xyz');
    PERFORM pg_temp.pass(r.balance_after_units = 3
                         AND (SELECT quantity_units = -1 AND unit_price_minor = 1200000 AND movement_type = 'REFUND'
                              FROM account_movements WHERE id = r.movement_id),
                         'T53e fn_refund takes meals out at the last purchase price (4 -> 3)');
    PERFORM pg_temp.expect_error(format('SELECT fn_refund(%s, 10, %L, %L)', v_d5, 'Refund too much', 'refund-0002-xyz'),
                                 'INSUFFICIENT_BALANCE', 'T53f a refund cannot exceed the balance');
END $$;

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
    SELECT * INTO r FROM fn_reverse_movement(v, 'Reversal test', 'rev-0001-xyz');
    PERFORM pg_temp.pass(r.balance_after_units = 3, 'T18 a reversal gives the meal back (balance 3)');
    PERFORM pg_temp.expect_error(format('SELECT fn_reverse_movement(%s, %L, %L)', v, 'Double reversal', 'rev-0002-xyz'),
                                 'ALREADY_REVERSED', 'T19 a movement is reversed only once');
END $$;
SELECT pg_temp.expect_error(format('SELECT fn_register_meal_consumption(%s, %L)',
    (SELECT id FROM st WHERE code = 'D0003'), 'pos-uuid-aaaa-0010'),
    'ALREADY_CONSUMED_TODAY', 'T20 a reversed meal still occupies its day (documented decision)');

-- ── Top-ups: price rule and state machine (acting user: school admin) ──
SELECT pg_temp.ctx((SELECT demo FROM ids), (SELECT admin FROM ids));
DO $$
DECLARE v_acc BIGINT := (SELECT a.id FROM accounts a WHERE a.student_id = (SELECT id FROM st WHERE code = 'D0010'));
        v_t1 BIGINT; v_t2 BIGINT; v_t3 BIGINT; v_t4 BIGINT; r RECORD; r2 RECORD; r3 RECORD; v_before INTEGER;
BEGIN
    INSERT INTO top_ups (school_id, account_id, channel, quantity_units)
    VALUES (fn_current_school_id(), v_acc, 'CASH', 10) RETURNING id INTO v_t1;
    PERFORM pg_temp.pass((SELECT status = 'PENDING' AND unit_price_minor = 1200000 AND NOT price_overridden
                          AND currency_code = 'COP' FROM top_ups WHERE id = v_t1),
                         'T49a a new top-up starts PENDING with the current price filled in');
    PERFORM pg_temp.expect_error(format(
        'INSERT INTO top_ups (school_id, account_id, channel, quantity_units, unit_price_minor) VALUES (%s, %s, ''CASH'', 5, 999)',
        fn_current_school_id(), v_acc), 'TOP_UP_PRICE_MISMATCH', 'T49b a price other than the current one is rejected');
    INSERT INTO top_ups (school_id, account_id, channel, quantity_units, unit_price_minor, price_overridden)
    VALUES (fn_current_school_id(), v_acc, 'CASH', 5, 999, true) RETURNING id INTO v_t2;
    PERFORM pg_temp.pass((SELECT unit_price_minor = 999 AND price_overridden FROM top_ups WHERE id = v_t2),
                         'T49c an overridden price (top_ups.override_price) is accepted and flagged');
    PERFORM pg_temp.expect_error(format(
        'INSERT INTO top_ups (school_id, account_id, channel, quantity_units, status) VALUES (%s, %s, ''CASH'', 5, ''APPROVED'')',
        fn_current_school_id(), v_acc), 'INVALID_TOP_UP_TRANSITION', 'T42 a top-up cannot be inserted already APPROVED');

    SELECT balance_units INTO v_before FROM v_account_balances WHERE account_id = v_acc;
    SELECT * INTO r FROM fn_approve_top_up(v_t1, 'approve-t1-0001');
    PERFORM pg_temp.pass(NOT r.was_duplicate AND r.balance_after_units = v_before + 10
                         AND (SELECT status FROM top_ups WHERE id = v_t1) = 'APPROVED'
                         AND (SELECT quantity_units = 10 AND unit_price_minor = 1200000 AND top_up_id = v_t1
                              FROM account_movements WHERE id = r.movement_id),
                         'T47 fn_approve_top_up approves and credits the top-up (PURCHASE = top-up) in one step');
    SELECT * INTO r2 FROM fn_approve_top_up(v_t1, 'approve-t1-0001');
    SELECT * INTO r3 FROM fn_approve_top_up(v_t1, 'approve-t1-0002');
    PERFORM pg_temp.pass(r2.was_duplicate AND r3.was_duplicate AND r2.movement_id = r.movement_id
                         AND r3.movement_id = r.movement_id
                         AND (SELECT count(*) FROM account_movements WHERE top_up_id = v_t1) = 1,
                         'T46 approving twice (same or another key) is idempotent: one PURCHASE');

    PERFORM pg_temp.expect_error(format('UPDATE top_ups SET quantity_units = 50 WHERE id = %s', v_t1),
                                 'TOP_UP_LOCKED', 'T45a an approved top-up cannot change its quantity');
    PERFORM pg_temp.expect_error(format('UPDATE top_ups SET channel = ''TRANSFER'' WHERE id = %s', v_t1),
                                 'TOP_UP_LOCKED', 'T45b an approved top-up cannot change its channel');
    PERFORM pg_temp.expect_error(format('UPDATE top_ups SET status = ''PENDING'' WHERE id = %s', v_t1),
                                 'INVALID_TOP_UP_TRANSITION', 'T43a APPROVED -> PENDING is invalid');
    PERFORM pg_temp.expect_error(format('UPDATE top_ups SET status = ''VOIDED'' WHERE id = %s', v_t1),
                                 'INVALID_TOP_UP_TRANSITION', 'T43b APPROVED -> VOIDED is invalid while its PURCHASE stands');

    UPDATE top_ups SET status = 'REJECTED' WHERE id = v_t2;
    PERFORM pg_temp.expect_error(format('UPDATE top_ups SET status = ''APPROVED'' WHERE id = %s', v_t2),
                                 'INVALID_TOP_UP_TRANSITION', 'T43c REJECTED -> APPROVED is invalid');
    PERFORM pg_temp.expect_error(format('SELECT fn_approve_top_up(%s, %L)', v_t2, 'approve-t2-0001'),
                                 'INVALID_TOP_UP_TRANSITION', 'T43d fn_approve_top_up refuses a REJECTED top-up');

    PERFORM fn_reverse_movement(r.movement_id, 'Cash was counterfeit', 'rev-t1-0001');
    UPDATE top_ups SET status = 'VOIDED' WHERE id = v_t1;
    PERFORM pg_temp.pass((SELECT status FROM top_ups WHERE id = v_t1) = 'VOIDED',
                         'T44 APPROVED -> VOIDED is allowed once its PURCHASE was reversed');

    INSERT INTO top_ups (school_id, account_id, channel, transfer_reference, quantity_units)
    VALUES (fn_current_school_id(), v_acc, 'TRANSFER', 'BANK-0003', 4) RETURNING id INTO v_t3;
    INSERT INTO top_ups (school_id, account_id, channel, transfer_reference, quantity_units)
    VALUES (fn_current_school_id(), v_acc, 'TRANSFER', 'BANK-0004', 6) RETURNING id INTO v_t4;
    INSERT INTO scratch VALUES ('t2_rejected', v_t2), ('t3_pending', v_t3), ('t4_pending', v_t4);
END $$;

-- An APPROVED top-up must have its PURCHASE: a plain UPDATE cannot commit (deferred check).
UPDATE top_ups SET status = 'APPROVED' WHERE id = (SELECT v FROM scratch WHERE k = 't4_pending');
SELECT pg_temp.expect_error('SET CONSTRAINTS trg_top_ups_approved_has_purchase IMMEDIATE',
    'TOP_UP_APPROVED_WITHOUT_PURCHASE', 'T48 approving by a plain UPDATE (no PURCHASE) cannot commit');

-- ── Accounts ──
INSERT INTO students (school_id, student_code, first_names, last_names) VALUES (fn_current_school_id(), 'D0021', 'New', 'Student');
SELECT pg_temp.pass(EXISTS (SELECT 1 FROM accounts a JOIN students s ON s.id = a.student_id WHERE s.student_code = 'D0021'),
                    'T51a creating a student creates its account automatically');
SELECT pg_temp.expect_error(format('INSERT INTO accounts (school_id, student_id) VALUES (%s, %s)',
    (SELECT demo FROM ids), (SELECT id FROM st WHERE code = 'D0001')),
    '42501', 'T51b the application cannot insert accounts');

-- ── Currencies ──
SELECT pg_temp.expect_error(format(
    'INSERT INTO top_ups (school_id, account_id, channel, quantity_units, currency_code) SELECT %s, a.id, ''CASH'', 1, ''USD'' FROM accounts a WHERE a.student_id = %s',
    (SELECT demo FROM ids), (SELECT id FROM st WHERE code = 'D0001')),
    'CURRENCY_MISMATCH', 'T29a a top-up in a currency other than the school''s is rejected');

DO $$
DECLARE v_price RECORD;
BEGIN
    INSERT INTO meal_prices (school_id, price_minor, valid_from, valid_until)
    VALUES (fn_current_school_id(), 1000000, DATE '2025-01-01', DATE '2025-12-31')
    RETURNING currency_code INTO v_price;
    PERFORM pg_temp.pass(v_price.currency_code = 'COP', 'T32 an omitted currency_code is filled with the school''s currency');
END $$;

SELECT pg_temp.expect_error(format('UPDATE schools SET currency_code = ''USD'' WHERE id = %s', (SELECT demo FROM ids)),
    'CURRENCY_LOCKED', 'T30 a school with money records cannot change its currency');

SELECT pg_temp.ctx((SELECT other FROM ids), (SELECT other_staff FROM ids));
UPDATE schools SET currency_code = 'EUR' WHERE code = 'OTHER';   -- (a separate statement: a later one sees it)
SELECT pg_temp.pass((SELECT currency_code FROM schools WHERE code = 'OTHER') = 'EUR',
                    'T31 a school without money records can still change its currency');
SELECT pg_temp.expect_error('UPDATE schools SET timezone = ''Mars/Olympus'' WHERE code = ''OTHER''',
    'INVALID_TIMEZONE', 'T33 an unknown time zone is rejected');
DO $$
DECLARE v_top_up BIGINT;
BEGIN
    INSERT INTO top_ups (school_id, account_id, channel, quantity_units, unit_price_minor, price_overridden)
    SELECT school_id, id, 'GATEWAY', 10, 500, true FROM accounts WHERE student_id = (SELECT x1 FROM ids)
    RETURNING id INTO v_top_up;
    PERFORM pg_temp.expect_error(format(
        'INSERT INTO gateway_payments (school_id, top_up_id, gateway_code, reference, amount_minor) VALUES (%s, %s, ''wompi'', ''ref-eur-1'', 5000)',
        fn_current_school_id(), v_top_up),
        '23514', 'T34 Wompi refuses a non-COP payment (chk_gateway_payments_wompi_currency)');
END $$;

-- ── Identity under RLS ──
SELECT pg_temp.ctx((SELECT demo FROM ids), (SELECT till FROM ids));
SELECT pg_temp.pass(EXISTS (SELECT 1 FROM users WHERE email = 'admin@demo.comedor.test')
                    AND NOT EXISTS (SELECT 1 FROM users WHERE email IN ('staff@other.test', 'platform@other.test'))
                    AND NOT EXISTS (SELECT 1 FROM schools WHERE code = 'OTHER')
                    AND (SELECT count(*) FROM schools) = 1,
                    'T54a a DEMO user sees DEMO users and the DEMO school only');
SELECT pg_temp.pass(NOT EXISTS (SELECT 1 FROM user_roles WHERE school_id IS NULL OR school_id <> (SELECT demo FROM ids)),
                    'T55a a DEMO user sees no platform roles and no roles of other schools');
SELECT pg_temp.pass(pg_temp.rows_updated('UPDATE users SET name = name WHERE email = ''staff@other.test''') = 0,
                    'T54b a DEMO user cannot update a user of another school');

SELECT pg_temp.ctx((SELECT other FROM ids), (SELECT other_staff FROM ids));
SELECT pg_temp.pass(NOT EXISTS (SELECT 1 FROM users WHERE email LIKE '%@demo.comedor.test')
                    AND NOT EXISTS (SELECT 1 FROM schools WHERE code = 'DEMO'),
                    'T54c a user of school OTHER sees no DEMO user and not the DEMO school');

SELECT pg_temp.ctx(NULL, (SELECT till FROM ids));
SELECT pg_temp.pass((SELECT count(*) FROM schools) = 1 AND EXISTS (SELECT 1 FROM schools WHERE code = 'DEMO')
                    AND (SELECT count(*) FROM users) = 1,
                    'T54d without a school context a user sees only itself and the schools where it holds a role');

SELECT pg_temp.ctx(NULL, (SELECT platform FROM ids));
SELECT pg_temp.pass((SELECT count(*) FROM schools) = 2
                    AND EXISTS (SELECT 1 FROM user_roles WHERE school_id IS NULL AND user_id = (SELECT platform FROM ids)),
                    'T55b a platform admin lists every school and sees its own platform role');
SELECT pg_temp.ctx((SELECT demo FROM ids), (SELECT platform FROM ids));
SELECT pg_temp.pass(pg_temp.rows_updated('UPDATE schools SET name = name || '''' WHERE code = ''OTHER''') = 0
                    AND pg_temp.rows_updated('UPDATE schools SET name = name || '''' WHERE code = ''DEMO''') = 1,
                    'T56 schools can be updated only in the current context (platform admin included)');

SELECT pg_temp.ctx((SELECT demo FROM ids), (SELECT admin FROM ids));
-- Users are created only through fn_create_school_user (architect decision 2026-12-02)
SELECT pg_temp.expect_error(
    'INSERT INTO users (name, email) VALUES (''Direct'', ''direct@demo.comedor.test'')',
    '42501', 'T59a the application cannot INSERT users directly');
DO $$
DECLARE v_new BIGINT; v_again BIGINT;
BEGIN
    v_new := fn_create_school_user('  New.Cashier@Demo.Comedor.Test ', 'New Cashier', 'cashier');
    PERFORM pg_temp.pass(EXISTS (SELECT 1 FROM users WHERE id = v_new AND email = 'new.cashier@demo.comedor.test')
                         AND EXISTS (SELECT 1 FROM user_roles WHERE user_id = v_new AND school_id = fn_current_school_id()
                                     AND role_id = (SELECT id FROM roles WHERE code = 'cashier')),
                         'T59b fn_create_school_user creates the user and its first role in the current school');
    PERFORM pg_temp.expect_error('SELECT fn_create_school_user(''new.cashier@demo.comedor.test'', ''New Cashier'', ''cashier'')',
                                 'ROLE_ALREADY_ASSIGNED', 'T59c the same role cannot be assigned twice');
    PERFORM pg_temp.expect_error('SELECT fn_create_school_user(''x@demo.comedor.test'', ''Someone'', ''platform_admin'')',
                                 'INVALID_ROLE', 'T59d platform roles cannot be granted from a school');
    PERFORM pg_temp.expect_error('SELECT fn_create_school_user(''not-an-email'', ''Someone'', ''cashier'')',
                                 'INVALID_EMAIL', 'T59e an invalid email is rejected');
    v_again := fn_create_school_user('new.cashier@demo.comedor.test', 'New Cashier', 'treasurer');
    PERFORM pg_temp.pass(v_again = v_new, 'T59f an existing user only receives the new role (no duplicate account)');
END $$;
SELECT pg_temp.pass(NOT EXISTS (SELECT 1 FROM users WHERE email = 'staff@other.test')
                    AND fn_system_user_id() IS NOT NULL
                    AND (SELECT NOT active AND password IS NULL FROM fn_auth_find_user_by_email('system@comedor-escolar.invalid')),
                    'T60 users are not visible to their creator any more; the webhook system user exists, inactive, without password');

SELECT pg_temp.ctx(NULL, NULL);
SELECT pg_temp.pass((SELECT count(*) FROM users) = 0
                    AND (SELECT active AND password IS NULL FROM fn_auth_find_user_by_email('  TILL@demo.comedor.test '))
                    AND NOT EXISTS (SELECT 1 FROM fn_auth_find_user_by_email('nobody@demo.comedor.test')),
                    'T57 without context users are invisible, but login can resolve an email (fn_auth_find_user_by_email)');

-- ══ Post-demo corrections (migration 20261203000001) ═══════════════
-- ── Permissions per role ──
SELECT pg_temp.pass(
    (SELECT array_agg(p.code ORDER BY p.code) FROM role_permissions rp JOIN roles r ON r.id = rp.role_id
       JOIN permissions p ON p.id = rp.permission_id WHERE r.code = 'cashier')
    = ARRAY['movements.reverse_own_today', 'pos.access', 'pos.register_meal', 'students.view', 'top_ups.approve',
            'top_ups.cash', 'top_ups.view']::varchar[]
    AND NOT EXISTS (SELECT 1 FROM role_permissions rp JOIN roles r ON r.id = rp.role_id JOIN permissions p ON p.id = rp.permission_id
                    WHERE r.code = 'treasurer' AND p.code = 'pos.register_meal')
    AND EXISTS (SELECT 1 FROM role_permissions rp JOIN roles r ON r.id = rp.role_id JOIN permissions p ON p.id = rp.permission_id
                WHERE r.code = 'school_admin' AND p.code = 'qr_tokens.print'),
    'T61 cashier: no movements.reverse, settings.* or reports.export; treasurer has no pos.register_meal; admin may print QR');

-- ── Reversal rule in the database ──
SELECT pg_temp.ctx((SELECT demo FROM ids), (SELECT till FROM ids));
SELECT pg_temp.pass(fn_current_user_has_permission('movements.reverse_own_today')
                    AND NOT fn_current_user_has_permission('movements.reverse'),
                    'T62a fn_current_user_has_permission follows the roles of the current school');
DO $$
DECLARE v_a BIGINT; v_b BIGINT; v_c BIGINT; r RECORD;
BEGIN
    -- three students with balance and no meal today
    SELECT b.student_id INTO v_a FROM v_account_balances b
     WHERE b.balance_units > 0 AND NOT EXISTS (SELECT 1 FROM account_movements m WHERE m.student_id = b.student_id
                                               AND m.consumed_on = (now() AT TIME ZONE (SELECT timezone FROM schools WHERE id = fn_current_school_id()))::date)
     ORDER BY b.student_id LIMIT 1;
    SELECT * INTO r FROM fn_register_meal_consumption(v_a, 'post-demo-meal-a');
    INSERT INTO scratch VALUES ('till_meal_today', r.movement_id);
    SELECT * INTO r FROM fn_reverse_movement(r.movement_id, 'Wrong student at the till', 'post-demo-rev-a');
    PERFORM pg_temp.pass(NOT r.was_duplicate, 'T62b a cashier reverses their OWN movement of TODAY');

    SELECT b.student_id INTO v_b FROM v_account_balances b
     WHERE b.balance_units > 0 AND b.student_id <> v_a AND NOT EXISTS (SELECT 1 FROM account_movements m
           WHERE m.student_id = b.student_id AND m.consumed_on = (now() AT TIME ZONE (SELECT timezone FROM schools WHERE id = fn_current_school_id()))::date)
     ORDER BY b.student_id LIMIT 1;
    SELECT * INTO r FROM fn_register_meal_consumption(v_b, 'post-demo-meal-b');
    INSERT INTO scratch VALUES ('till_meal_old', r.movement_id);

    PERFORM pg_temp.ctx((SELECT demo FROM ids), (SELECT admin FROM ids));
    SELECT b.student_id INTO v_c FROM v_account_balances b
     WHERE b.balance_units > 0 AND b.student_id NOT IN (v_a, v_b) AND NOT EXISTS (SELECT 1 FROM account_movements m
           WHERE m.student_id = b.student_id AND m.consumed_on = (now() AT TIME ZONE (SELECT timezone FROM schools WHERE id = fn_current_school_id()))::date)
     ORDER BY b.student_id LIMIT 1;
    SELECT * INTO r FROM fn_register_meal_consumption(v_c, 'post-demo-meal-c');
    INSERT INTO scratch VALUES ('admin_meal', r.movement_id);

    PERFORM pg_temp.ctx((SELECT demo FROM ids), (SELECT till FROM ids));
    PERFORM pg_temp.expect_error(format('SELECT fn_reverse_movement(%s, %L, %L)', r.movement_id, 'Not my charge', 'post-demo-rev-c'),
                                 'REVERSAL_ONLY_OWN', 'T62c a cashier cannot reverse another user''s movement');
END $$;

-- Age the till's second meal by one day (superuser, trigger disabled only inside this rolled-back transaction).
RESET ROLE;
ALTER TABLE account_movements DISABLE TRIGGER trg_account_movements_append_only;
UPDATE account_movements SET created_at = created_at - interval '1 day' WHERE id = (SELECT v FROM scratch WHERE k = 'till_meal_old');
ALTER TABLE account_movements ENABLE TRIGGER trg_account_movements_append_only;
SET LOCAL ROLE comedor_app;

SELECT pg_temp.ctx((SELECT demo FROM ids), (SELECT till FROM ids));
SELECT pg_temp.expect_error(format('SELECT fn_reverse_movement(%s, %L, %L)', (SELECT v FROM scratch WHERE k = 'till_meal_old'),
    'Noticed it the next day', 'post-demo-rev-b'), 'REVERSAL_ONLY_TODAY', 'T62d a cashier cannot reverse their movement of a previous day');
SELECT pg_temp.pass((SELECT was_duplicate FROM fn_reverse_movement((SELECT v FROM scratch WHERE k = 'till_meal_today'),
                     'Wrong student at the till', 'post-demo-rev-a')),
                    'T62e replaying an accepted reversal (same key) never fails');
SELECT pg_temp.ctx((SELECT demo FROM ids), (SELECT id FROM users WHERE email = 'guardian01@demo.comedor.test'));
SELECT pg_temp.expect_error(format('SELECT fn_reverse_movement(%s, %L, %L)', (SELECT v FROM scratch WHERE k = 'admin_meal'),
    'A guardian trying', 'post-demo-rev-g'), 'REVERSAL_NOT_ALLOWED', 'T62f without a reversal permission the database refuses');
SELECT pg_temp.ctx((SELECT demo FROM ids), (SELECT admin FROM ids));
SELECT pg_temp.pass(NOT (SELECT was_duplicate FROM fn_reverse_movement((SELECT v FROM scratch WHERE k = 'till_meal_old'),
                         'Checked by the administrator', 'post-demo-rev-b2')),
                    'T62g movements.reverse (treasury/admin) reverses any movement of any day');

-- ── Transfer top-ups ──
DO $$
DECLARE v_acc BIGINT; v_t BIGINT;
BEGIN
    SELECT a.id INTO v_acc FROM accounts a JOIN students s ON s.id = a.student_id WHERE s.student_code = 'D0002';
    PERFORM pg_temp.expect_error(format('INSERT INTO top_ups (school_id, account_id, channel, quantity_units) VALUES (%s, %s, %L, 2)',
        fn_current_school_id(), v_acc, 'TRANSFER'), '23514', 'T63a a transfer without bank reference is rejected');
    PERFORM pg_temp.expect_error(format('INSERT INTO top_ups (school_id, account_id, channel, transfer_reference, quantity_units) VALUES (%s, %s, %L, %L, 2)',
        fn_current_school_id(), v_acc, 'CASH', 'BANK-1'), '23514', 'T63b a cash top-up cannot carry a bank reference');
    INSERT INTO top_ups (school_id, account_id, channel, transfer_reference, quantity_units)
    VALUES (fn_current_school_id(), v_acc, 'TRANSFER', 'BANK-777', 2) RETURNING id INTO v_t;
    PERFORM pg_temp.expect_error(format('UPDATE top_ups SET status = %L WHERE id = %s', 'REJECTED', v_t),
        '23514', 'T63c rejecting a transfer requires a reason');
    PERFORM fn_approve_top_up(v_t, 'post-demo-transfer-1');
    PERFORM pg_temp.expect_error(format('UPDATE top_ups SET transfer_reference = %L WHERE id = %s', 'BANK-778', v_t),
        'TOP_UP_LOCKED', 'T63d the bank reference is frozen once the transfer is approved');
END $$;

-- ── QR ciphertext ──
DO $$
DECLARE v_student BIGINT; v_tok BIGINT;
BEGIN
    SELECT id INTO v_student FROM students WHERE student_code = 'D0021';
    INSERT INTO student_qr_tokens (school_id, student_id, token_hash, token_hint, token_encrypted)
    VALUES (fn_current_school_id(), v_student, sha256('post-demo-qr-1'), 'qr-1', 'cipher-1') RETURNING id INTO v_tok;
    PERFORM pg_temp.expect_error(format('UPDATE student_qr_tokens SET token_encrypted = %L WHERE id = %s', 'cipher-2', v_tok),
        'QR_TOKEN_IMMUTABLE', 'T64a the encrypted token never changes once written');
    UPDATE student_qr_tokens SET revoked_at = now(), revoked_by = fn_current_user_id(), revocation_reason = 'Lost' WHERE id = v_tok;
    INSERT INTO student_qr_tokens (school_id, student_id, token_hash, token_hint)
    VALUES (fn_current_school_id(), v_student, sha256('post-demo-qr-2'), 'qr-2') RETURNING id INTO v_tok;
    UPDATE student_qr_tokens SET token_encrypted = 'cipher-3' WHERE id = v_tok;
    PERFORM pg_temp.pass((SELECT token_encrypted FROM student_qr_tokens WHERE id = v_tok) = 'cipher-3',
                         'T64b a missing ciphertext can be attached once (seed backfill)');
    PERFORM pg_temp.pass(NOT EXISTS (SELECT 1 FROM audit_log WHERE table_name = 'student_qr_tokens'
                                     AND (new_values ? 'token_encrypted' OR old_values ? 'token_encrypted')),
                         'T64c the audit trail never stores the encrypted token');
END $$;
SELECT pg_temp.ctx(NULL, NULL);

-- ── Catalogs ──
SELECT pg_temp.pass((SELECT array_agg(code ORDER BY display_order) FROM document_types WHERE country_code = 'CO')
                    = ARRAY['CC', 'TI', 'RC', 'CE', 'PA', 'NIT']::varchar[],
                    'T35 Colombian document types are seeded (CC, TI, RC, CE, PA, NIT)');
SELECT pg_temp.pass((SELECT count(*) FROM currencies) = 10
                    AND (SELECT minor_unit = 2 AND display_decimals = 0 FROM currencies WHERE code = 'COP')
                    AND (SELECT minor_unit = 0 FROM currencies WHERE code = 'CLP'),
                    'T36 currencies seeded with ISO minor units (COP 2/0, CLP 0)');
SELECT pg_temp.ctx((SELECT demo FROM ids), (SELECT admin FROM ids));
SELECT pg_temp.expect_error(format(
    'INSERT INTO guardians (school_id, first_names, last_names, document_number) VALUES (%s, %L, %L, %L)',
    (SELECT demo FROM ids), 'No', 'Type', '123'),
    '23514', 'T37 a document number without a document type is rejected');

-- ══ Any path: the owner (bypasses RLS and functions) is still bound by the ledger rules ══
SET LOCAL ROLE comedor_owner;
SELECT pg_temp.expect_error(format(
    'INSERT INTO account_movements (school_id, account_id, student_id, movement_type, quantity_units, unit_price_minor,
                                    balance_after_units, account_sequence, top_up_id, idempotency_key)
     SELECT t.school_id, t.account_id, a.student_id, ''PURCHASE'', t.quantity_units, t.unit_price_minor, 0, 0, t.id, ''owner-purchase-1''
     FROM top_ups t JOIN accounts a ON a.id = t.account_id WHERE t.id = %s', (SELECT v FROM scratch WHERE k = 't3_pending')),
    'TOP_UP_NOT_APPROVED', 'T39 a PURCHASE for a PENDING top-up is rejected on any path');
SELECT pg_temp.expect_error(format(
    'INSERT INTO account_movements (school_id, account_id, student_id, movement_type, quantity_units, unit_price_minor,
                                    balance_after_units, account_sequence, top_up_id, idempotency_key)
     SELECT t.school_id, t.account_id, a.student_id, ''PURCHASE'', t.quantity_units, t.unit_price_minor, 0, 0, t.id, ''owner-purchase-2''
     FROM top_ups t JOIN accounts a ON a.id = t.account_id WHERE t.id = %s', (SELECT v FROM scratch WHERE k = 't2_rejected')),
    'TOP_UP_NOT_APPROVED', 'T40 a PURCHASE for a REJECTED top-up is rejected on any path');
SELECT pg_temp.expect_error(format(
    'INSERT INTO account_movements (school_id, account_id, student_id, movement_type, quantity_units, unit_price_minor,
                                    balance_after_units, account_sequence, top_up_id, idempotency_key)
     SELECT t.school_id, t.account_id, a.student_id, ''PURCHASE'', t.quantity_units + 1, t.unit_price_minor, 0, 0, t.id, ''owner-purchase-3''
     FROM top_ups t JOIN accounts a ON a.id = t.account_id WHERE t.id = %s', (SELECT v FROM scratch WHERE k = 't4_pending')),
    'TOP_UP_MISMATCH', 'T41 a PURCHASE whose quantity differs from its APPROVED top-up is rejected on any path');
SELECT pg_temp.expect_error(
    'INSERT INTO account_movements (school_id, account_id, student_id, movement_type, quantity_units, unit_price_minor,
                                    balance_after_units, account_sequence, idempotency_key, reason)
     SELECT a.school_id, a.id, a.student_id, ''ADJUSTMENT'', -50, 1200000, 999, 0, ''bad-adjustment-1'', ''negative test''
     FROM accounts a JOIN students s ON s.id = a.student_id WHERE s.student_code = ''D0001''',
    'INSUFFICIENT_BALANCE', 'T12 a direct insert leaving a negative balance is rejected (the sent balance is ignored)');
SELECT pg_temp.expect_error(
    'INSERT INTO account_movements (school_id, account_id, student_id, movement_type, quantity_units, currency_code,
                                    unit_price_minor, balance_after_units, account_sequence, idempotency_key, reason)
     SELECT a.school_id, a.id, a.student_id, ''ADJUSTMENT'', 1, ''USD'', 500, 0, 0, ''usd-adjustment-1'', ''currency test''
     FROM accounts a JOIN students s ON s.id = a.student_id WHERE s.student_code = ''D0001''',
    'CURRENCY_MISMATCH', 'T29b a movement in a currency other than the school''s is rejected on any path');
SELECT pg_temp.expect_error('UPDATE account_movements SET quantity_units = 5 WHERE id = (SELECT min(id) FROM account_movements)',
    'IMMUTABLE_RECORD', 'T21a even the owner cannot UPDATE the ledger');
SELECT pg_temp.expect_error('TRUNCATE account_movements', 'IMMUTABLE_RECORD', 'T21b even the owner cannot TRUNCATE the ledger');

ROLLBACK;
