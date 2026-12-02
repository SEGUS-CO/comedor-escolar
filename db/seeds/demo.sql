-- ==================================================================
-- FICTITIOUS demo data: one made-up school, 20 made-up students.
-- Any resemblance to real people is coincidental. Emails use the reserved .test domain.
--
-- Usage (as comedor_owner, after `dbmate up`; the owner bypasses RLS):
--   psql "$DATABASE_URL" -v ON_ERROR_STOP=1 -f db/seeds/demo.sql
--
-- IDEMPOTENT: if school DEMO already exists, it does nothing.
-- No passwords: accounts keep password NULL (they cannot log in until one is set).
--
-- Demo QR tokens (clear text, DEVELOPMENT ONLY): demo-qr-0001 ... demo-qr-0020, one per student in
-- list order. In production a token is 32 random bytes.
--
-- Regional settings of the demo school: country CO, currency COP, locale es, America/Bogota.
-- Amounts are in MINOR units: COP 12,000 = 1200000.
-- ==================================================================

BEGIN;

DO $$
DECLARE
    v_school   BIGINT;
    v_admin    BIGINT;
    v_cashier  BIGINT;
    v_cc       BIGINT;
    v_student  RECORD;
    v_guardian BIGINT;
    v_account  BIGINT;
    v_top_up   BIGINT;
    v_units    INTEGER;
    v_meals    INTEGER;
    v_day      DATE;
    v_first    BIGINT;
    v_names    TEXT[] := ARRAY['Ana','Carlos','Lucía','Jorge','Paula','Andrés','Diana','Felipe','Camila',
                               'Óscar','Natalia','Héctor','Liliana','Mauricio','Beatriz','Ramiro','Claudia'];
    i          INTEGER;
BEGIN
    IF EXISTS (SELECT 1 FROM schools WHERE code = 'DEMO') THEN
        RAISE NOTICE 'School DEMO already exists: nothing loaded.';
        RETURN;
    END IF;

    -- Staff users
    INSERT INTO users (name, email, email_verified_at, locale)
    VALUES ('Demo Administration', 'admin@demo.comedor.test', now(), 'es')
    RETURNING id INTO v_admin;
    INSERT INTO users (name, email, email_verified_at, created_by)       -- locale NULL: uses the school's
    VALUES ('Demo Till', 'till@demo.comedor.test', now(), v_admin)
    RETURNING id INTO v_cashier;

    PERFORM set_config('app.user_id', v_admin::text, true);
    PERFORM set_config('app.user_login', 'seed', true);

    INSERT INTO schools (code, name, tax_id, country_code, currency_code, default_locale, timezone, created_by)
    VALUES ('DEMO', 'Colegio Demostración Los Almendros', '900000000-0', 'CO', 'COP', 'es', 'America/Bogota', v_admin)
    RETURNING id INTO v_school;
    PERFORM set_config('app.school_id', v_school::text, true);

    INSERT INTO user_roles (user_id, role_id, role_is_platform, school_id, assigned_by, created_by)
    SELECT v_admin, id, is_platform, v_school, v_admin, v_admin FROM roles WHERE code = 'school_admin';
    INSERT INTO user_roles (user_id, role_id, role_is_platform, school_id, assigned_by, created_by)
    SELECT v_cashier, id, is_platform, v_school, v_admin, v_admin FROM roles WHERE code = 'cashier';

    -- Prices: a mid-year price change, to exercise validity ranges. currency_code is filled by the trigger.
    INSERT INTO meal_prices (school_id, price_minor, valid_from, valid_until, created_by)
    VALUES (v_school, 1100000, DATE '2026-01-01', DATE '2026-07-01', v_admin);
    INSERT INTO meal_prices (school_id, price_minor, valid_from, valid_until, created_by)
    VALUES (v_school, 1200000, DATE '2026-07-01', NULL, v_admin);

    -- Students (made-up names)
    INSERT INTO students (school_id, student_code, first_names, last_names, grade_name, created_by)
    SELECT v_school, format('D%s', lpad(n::text, 4, '0')), f, l, g, v_admin
    FROM (VALUES
        ( 1, 'Mariana Sofía',   'Quintero Lasso',   'Transición'),
        ( 2, 'Tomás',           'Quintero Lasso',   'Tercero'),
        ( 3, 'Valentina',       'Ríos Mejía',       'Primero'),
        ( 4, 'Samuel David',    'Orozco Patiño',    'Segundo'),
        ( 5, 'Isabella',        'Cárdenas Ruiz',    'Segundo'),
        ( 6, 'Jerónimo',        'Velandia Toro',    'Tercero'),
        ( 7, 'Antonella',       'Bermúdez Cano',    'Cuarto'),
        ( 8, 'Emiliano',        'Bermúdez Cano',    'Quinto'),
        ( 9, 'Salomé',          'Arango Prieto',    'Cuarto'),
        (10, 'Martín Alejandro','Zuluaga Henao',    'Quinto'),
        (11, 'Luciana',         'Montoya Castaño',  'Sexto'),
        (12, 'Matías',          'Restrepo Gil',     'Sexto'),
        (13, 'Gabriela',        'Salazar Duque',    'Séptimo'),
        (14, 'Juan Pablo',      'Ospina Rendón',    'Séptimo'),
        (15, 'Sara Lucía',      'Echeverri Vargas', 'Octavo'),
        (16, 'Nicolás',         'Echeverri Vargas', 'Noveno'),
        (17, 'Manuela',         'Giraldo Soto',     'Noveno'),
        (18, 'Santiago',        'Hoyos Marín',      'Décimo'),
        (19, 'Daniela',         'Pineda Upegui',    'Undécimo'),
        (20, 'Agustín',         'Tamayo Correa',    'Undécimo')
    ) AS t(n, f, l, g);

    -- Guardians: one per family (siblings share a guardian), with a Colombian CC document.
    SELECT id INTO v_cc FROM document_types WHERE country_code = 'CO' AND code = 'CC';
    i := 0;
    FOR v_student IN
        SELECT DISTINCT ON (last_names) id, last_names
        FROM students WHERE school_id = v_school ORDER BY last_names, id
    LOOP
        i := i + 1;
        INSERT INTO users (name, email, created_by)
        VALUES (format('%s %s', v_names[i], split_part(v_student.last_names, ' ', 1)),
                format('guardian%s@demo.comedor.test', lpad(i::text, 2, '0')), v_admin);
        INSERT INTO guardians (school_id, user_id, first_names, last_names, document_type_id, document_number,
                               email, phone, created_by)
        VALUES (v_school, currval(pg_get_serial_sequence('users', 'id')), v_names[i], v_student.last_names,
                v_cc, format('1000000%s', lpad(i::text, 3, '0')),
                format('guardian%s@demo.comedor.test', lpad(i::text, 2, '0')),
                format('+57 300 000 %s', lpad(i::text, 4, '0')), v_admin)
        RETURNING id INTO v_guardian;

        INSERT INTO user_roles (user_id, role_id, role_is_platform, school_id, assigned_by, created_by)
        SELECT g.user_id, r.id, r.is_platform, v_school, v_admin, v_admin
        FROM guardians g, roles r WHERE g.id = v_guardian AND r.code = 'guardian';

        INSERT INTO student_guardians (school_id, student_id, guardian_id, relationship, is_primary, created_by)
        SELECT v_school, s.id, v_guardian, CASE WHEN i % 2 = 0 THEN 'FATHER' ELSE 'MOTHER' END, true, v_admin
        FROM students s WHERE s.school_id = v_school AND s.last_names = v_student.last_names;
    END LOOP;

    -- QR tokens (accounts were created automatically by trg_students_create_account)
    INSERT INTO student_qr_tokens (school_id, student_id, token_hash, token_hint, created_by)
    SELECT v_school, id,
           sha256(convert_to(format('demo-qr-%s', right(student_code, 4)), 'UTF8')),
           right(student_code, 4), v_admin
    FROM students WHERE school_id = v_school;

    -- Top-ups and meals. Varied final balances: several under the threshold (3), one at zero.
    PERFORM set_config('app.user_id', v_cashier::text, true);
    FOR v_student IN SELECT s.id, right(s.student_code, 4)::int AS n FROM students s WHERE s.school_id = v_school ORDER BY s.id
    LOOP
        SELECT id INTO v_account FROM accounts WHERE student_id = v_student.id;
        v_units := CASE WHEN v_student.n % 5 = 0 THEN 5 WHEN v_student.n % 3 = 0 THEN 10 ELSE 20 END;
        v_meals := CASE WHEN v_student.n = 20 THEN 5               -- ends at 0
                        WHEN v_student.n % 5 = 0 THEN 3            -- ends at 2 (alert)
                        WHEN v_student.n % 3 = 0 THEN 7            -- ends at 3 (alert)
                        ELSE (v_student.n % 6) END;

        -- A cash top-up (PENDING, price filled in by the trigger), approved through the money function
        INSERT INTO top_ups (school_id, account_id, channel, quantity_units, received_by, created_by)
        VALUES (v_school, v_account, 'CASH', v_units, v_cashier, v_cashier)
        RETURNING id INTO v_top_up;
        PERFORM fn_approve_top_up(v_top_up, format('seed-approve-%s', v_top_up));

        -- HISTORICAL meals on weekdays before today. fn_register_meal_consumption only accepts the last
        -- 12 hours, so this demo history is inserted directly as the owner; the ledger trigger still
        -- numbers each row, computes the balance and enforces every rule. The application cannot do this.
        v_day := (now() AT TIME ZONE 'America/Bogota')::date - 1;
        i := 0;
        WHILE i < v_meals LOOP
            IF extract(isodow FROM v_day) < 6 THEN
                INSERT INTO account_movements (school_id, account_id, student_id, movement_type, quantity_units,
                                               unit_price_minor, balance_after_units, account_sequence,
                                               consumed_on, meal_price_id, idempotency_key, created_by)
                SELECT v_school, v_account, v_student.id, 'CONSUMPTION', -1, p.price_minor, 0, 0,
                       v_day, p.id, format('seed-meal-%s-%s', v_student.id, v_day), v_cashier
                FROM fn_meal_price_on(v_school, v_day) p;
                i := i + 1;
            END IF;
            v_day := v_day - 1;
        END LOOP;
    END LOOP;
    PERFORM set_config('app.user_id', v_admin::text, true);

    -- One meal charged by mistake and reversed (student D0001)
    SELECT m.id INTO v_first FROM account_movements m JOIN students s ON s.id = m.student_id
    WHERE s.student_code = 'D0001' AND m.movement_type = 'CONSUMPTION' ORDER BY m.account_sequence DESC LIMIT 1;
    IF v_first IS NOT NULL THEN
        PERFORM fn_reverse_movement(v_first, 'Duplicated charge at the till (demo data)', 'seed-reversal-1');
    END IF;

    RAISE NOTICE 'School DEMO loaded with id %', v_school;
END $$;

-- ── Verification ──
SELECT s.code, s.currency_code, s.default_locale, count(DISTINCT st.id) AS students, count(DISTINCT g.id) AS guardians
FROM schools s LEFT JOIN students st ON st.school_id = s.id LEFT JOIN guardians g ON g.school_id = s.id
WHERE s.code = 'DEMO' GROUP BY s.code, s.currency_code, s.default_locale;

SELECT st.student_code, st.first_names, st.last_names, b.balance_units, b.is_low_balance
FROM v_account_balances b JOIN students st ON st.id = b.student_id
JOIN schools s ON s.id = b.school_id AND s.code = 'DEMO'
ORDER BY st.student_code;

COMMIT;
