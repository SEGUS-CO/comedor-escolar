-- ==================================================================
-- PRESENTATION demo data (used by `php artisan demo:setup`). FICTITIOUS: made-up school, students
-- and people. Emails use the reserved .test domain. No passwords (demo:setup sets them).
--
-- School "Colegio Demo" (CO, COP, es, America/Bogota), 60 students in grades 1° to 11°, meal price
-- $12.000, three weeks of weekday history (top-ups and meals), several students under the
-- low-balance threshold and two at zero. Nothing is consumed TODAY: the counter starts at 0 and the
-- presenter records meals live.
--
-- Demo QR tokens (clear text, DEVELOPMENT ONLY): DEMO-A001 ... DEMO-A060, typeable in the POS.
--
-- History note: the ledger trigger always stamps account_movements.created_at = now(), so historical
-- PURCHASE rows carry today's timestamp; the business date of a top-up is top_ups.created_at, which
-- the seed back-dates. Meals carry their real day in consumed_on. (docs/ASSUMPTIONS.md)
--
-- Usage: psql "$DATABASE_URL" -v ON_ERROR_STOP=1 -f db/seeds/presentation.sql   (as comedor_owner)
-- ==================================================================

BEGIN;
SELECT setseed(0.20261202);

DO $$
DECLARE
    v_school   BIGINT;
    v_admin    BIGINT;
    v_cashier  BIGINT;
    v_treasury BIGINT;
    v_parent   BIGINT;
    v_cc       BIGINT;
    v_price    BIGINT;
    v_student  RECORD;
    v_guardian BIGINT;
    v_account  BIGINT;
    v_top_up   BIGINT;
    v_channel  VARCHAR(20);
    v_balance  INTEGER;
    v_day      DATE;
    v_today    DATE := (now() AT TIME ZONE 'America/Bogota')::date;
    v_days     DATE[];
    v_qty      INTEGER;
    v_kind     TEXT;
    v_first    TEXT[] := ARRAY['Sofía','Santiago','Valentina','Matías','Isabella','Sebastián','Mariana','Nicolás',
                                'Gabriela','Samuel','Luciana','Tomás','Salomé','Emiliano','Antonella','Martín',
                                'Daniela','Jerónimo','Sara','Juan José','Manuela','Felipe','Valeria','Andrés',
                                'Camila','David','Paula','Simón','Julieta','Miguel'];
    v_last     TEXT[] := ARRAY['Rincón','Pardo','Villamil','Arbeláez','Cifuentes','Montaño','Quiroga','Barrera',
                               'Urrego','Salcedo','Bustos','Galeano','Herrán','Lozano','Mesa','Naranjo','Otálora',
                               'Peñuela','Rozo','Tafur','Uribe','Vela','Zapata','Acero','Bonilla','Camacho',
                               'Duarte','Espitia','Forero','Guevara'];
    v_names    TEXT[] := ARRAY['Marta','Jorge','Patricia','Luis','Claudia','Hernán','Adriana','Ricardo','Gloria',
                               'Fernando','Ángela','Mauricio','Liliana','Óscar','Beatriz','Germán'];
    i          INTEGER;
    n          INTEGER;
BEGIN
    IF EXISTS (SELECT 1 FROM schools WHERE code = 'DEMO') THEN
        RAISE NOTICE 'School DEMO already exists: nothing loaded.';
        RETURN;
    END IF;

    -- ── People with a login (passwords are set by `php artisan demo:setup`) ──
    INSERT INTO users (name, email, email_verified_at, locale) VALUES ('Coordinación Colegio Demo', 'admin@demo.test', now(), NULL) RETURNING id INTO v_admin;
    INSERT INTO users (name, email, email_verified_at, created_by) VALUES ('Caja Comedor', 'cajero@demo.test', now(), v_admin) RETURNING id INTO v_cashier;
    INSERT INTO users (name, email, email_verified_at, created_by) VALUES ('Tesorería', 'tesoreria@demo.test', now(), v_admin) RETURNING id INTO v_treasury;
    INSERT INTO users (name, email, email_verified_at, created_by) VALUES ('Marta Rincón', 'acudiente@demo.test', now(), v_admin) RETURNING id INTO v_parent;

    PERFORM set_config('app.user_id', v_admin::text, true);
    PERFORM set_config('app.user_login', 'seed', true);

    INSERT INTO schools (code, name, tax_id, country_code, currency_code, default_locale, timezone,
                         low_balance_threshold_units, min_top_up_units, service_starts_at, service_ends_at, is_demo, created_by)
    VALUES ('DEMO', 'Colegio Demo', '900123456-7', 'CO', 'COP', 'es', 'America/Bogota', 3, 5, '11:30', '14:00', true, v_admin)
    RETURNING id INTO v_school;
    PERFORM set_config('app.school_id', v_school::text, true);

    INSERT INTO user_roles (user_id, role_id, role_is_platform, school_id, assigned_by, created_by)
    SELECT u, r.id, false, v_school, v_admin, v_admin
    FROM (VALUES (v_admin, 'school_admin'), (v_cashier, 'cashier'), (v_treasury, 'treasurer'), (v_parent, 'guardian')) AS x(u, code)
    JOIN roles r ON r.code = x.code;

    INSERT INTO meal_prices (school_id, price_minor, valid_from, created_by)
    VALUES (v_school, 1200000, DATE '2026-01-01', v_admin)
    RETURNING price_minor INTO v_price;

    -- ── 60 students, grades 1° to 11° (accounts are created by the trigger) ──
    FOR n IN 1..60 LOOP
        INSERT INTO students (school_id, student_code, first_names, last_names, grade_name, created_by)
        VALUES (v_school, format('A%s', lpad(n::text, 3, '0')),
                v_first[((n * 7 + n / 30) % 30) + 1],
                -- students n and n+30 (n <= 8) are siblings: same last names
                v_last[((CASE WHEN n > 30 AND n <= 38 THEN n - 30 ELSE n END) % 30) + 1] || ' ' ||
                v_last[(((CASE WHEN n > 30 AND n <= 38 THEN n - 30 ELSE n END) * 11
                         + 7 * ((CASE WHEN n > 30 AND n <= 38 THEN n - 30 ELSE n END) / 30)) % 30) + 1],
                format('%s°', ((n - 1) % 11) + 1), v_admin);
    END LOOP;

    INSERT INTO student_qr_tokens (school_id, student_id, token_hash, token_hint, created_by)
    SELECT v_school, id, sha256(convert_to('DEMO-' || student_code, 'UTF8')), right(student_code, 4), v_admin
    FROM students WHERE school_id = v_school;

    -- ── Guardians: one per family; the login guardian has students A001 and A031 ──
    SELECT id INTO v_cc FROM document_types WHERE country_code = 'CO' AND code = 'CC';
    i := 0;
    FOR v_student IN SELECT id, last_names, student_code FROM students
                     WHERE school_id = v_school AND NOT (student_code BETWEEN 'A031' AND 'A038') ORDER BY id
    LOOP
        i := i + 1;
        INSERT INTO guardians (school_id, user_id, first_names, last_names, document_type_id, document_number,
                               email, phone, created_by)
        VALUES (v_school, CASE WHEN v_student.student_code = 'A001' THEN v_parent END,
                CASE WHEN v_student.student_code = 'A001' THEN 'Marta' ELSE v_names[(i % 16) + 1] END,
                v_student.last_names, v_cc, format('52%s', lpad(i::text, 6, '0')),
                CASE WHEN v_student.student_code = 'A001' THEN 'acudiente@demo.test'
                     ELSE format('familia%s@demo.test', lpad(i::text, 2, '0')) END,
                format('+57 310 555 %s', lpad(i::text, 4, '0')), v_admin)
        RETURNING id INTO v_guardian;

        INSERT INTO student_guardians (school_id, student_id, guardian_id, relationship, is_primary, created_by)
        SELECT v_school, s.id, v_guardian, CASE WHEN i % 3 = 0 THEN 'FATHER' ELSE 'MOTHER' END, true, v_admin
        FROM students s WHERE s.school_id = v_school
          AND (s.id = v_student.id                                   -- the student
               OR (v_student.student_code BETWEEN 'A001' AND 'A008'  -- and its younger sibling A031..A038
                   AND s.student_code = format('A%s', lpad((right(v_student.student_code, 3)::int + 30)::text, 3, '0'))));
    END LOOP;

    -- ── History: weekdays of the last three weeks (today excluded) ──
    SELECT array_agg(d::date ORDER BY d) INTO v_days
    FROM generate_series(v_today - 21, v_today - 1, interval '1 day') d
    WHERE extract(isodow FROM d) < 6;

    PERFORM set_config('app.user_id', v_treasury::text, true);
    FOR v_student IN SELECT s.id, right(s.student_code, 3)::int AS n FROM students s WHERE s.school_id = v_school ORDER BY s.id
    LOOP
        SELECT id INTO v_account FROM accounts WHERE student_id = v_student.id;
        v_kind := CASE WHEN v_student.n IN (59, 60) THEN 'zero'
                       WHEN v_student.n IN (5, 12, 19, 26, 33, 40, 47) THEN 'low'
                       ELSE 'regular' END;
        v_qty := CASE v_kind WHEN 'zero' THEN 8
                             WHEN 'low'  THEN array_length(v_days, 1) + 1 + (v_student.n % 3)   -- ends with 1..3
                             ELSE (ARRAY[10, 20, 20, 40])[(v_student.n % 4) + 1] END;
        v_balance := 0;

        FOR i IN 1..array_length(v_days, 1) LOOP
            v_day := v_days[i];
            -- top-up on the first day, and for regular students whenever they run low
            IF i = 1 OR (v_kind = 'regular' AND v_balance <= 2 AND random() < 0.8) THEN
                v_channel := CASE WHEN random() < 0.6 THEN 'CASH' ELSE 'TRANSFER' END;
                INSERT INTO top_ups (school_id, account_id, channel, transfer_reference, quantity_units, received_by, created_by, created_at)
                VALUES (v_school, v_account, v_channel,
                        CASE WHEN v_channel = 'TRANSFER' THEN 'BANCO-' || lpad((floor(random() * 1e8))::text, 8, '0') END,
                        CASE WHEN i = 1 THEN v_qty ELSE (ARRAY[10, 20])[(v_student.n % 2) + 1] END,
                        v_treasury, v_treasury, (v_day + TIME '07:20' + (random() * interval '40 minutes')) AT TIME ZONE 'America/Bogota')
                RETURNING id INTO v_top_up;
                SELECT balance_after_units INTO v_balance FROM fn_approve_top_up(v_top_up, format('seed-approve-%s', v_top_up));
            END IF;
            -- meal: always for 'low'/'zero' students while they have balance, ~85% for the rest
            IF v_balance > 0 AND (v_kind <> 'regular' OR random() < 0.85) THEN
                INSERT INTO account_movements (school_id, account_id, student_id, movement_type, quantity_units,
                                               unit_price_minor, balance_after_units, account_sequence,
                                               consumed_on, meal_price_id, idempotency_key, created_by)
                SELECT v_school, v_account, v_student.id, 'CONSUMPTION', -1, p.price_minor, 0, 0,
                       v_day, p.id, format('seed-meal-%s-%s', v_student.id, v_day), v_cashier
                FROM fn_meal_price_on(v_school, v_day) p
                RETURNING balance_after_units INTO v_balance;
            END IF;
        END LOOP;
    END LOOP;

    -- ── Today: a few top-ups already registered this morning (dashboard), no meals yet ──
    FOR v_student IN SELECT s.id FROM students s WHERE s.school_id = v_school AND s.student_code IN ('A002', 'A009', 'A017', 'A044') LOOP
        SELECT id INTO v_account FROM accounts WHERE student_id = v_student.id;
        v_channel := CASE WHEN v_student.id % 2 = 0 THEN 'CASH' ELSE 'TRANSFER' END;
        INSERT INTO top_ups (school_id, account_id, channel, transfer_reference, quantity_units, received_by, created_by)
        VALUES (v_school, v_account, v_channel,
                CASE WHEN v_channel = 'TRANSFER' THEN 'BANCO-' || lpad(v_student.id::text, 8, '0') END, 10, v_treasury, v_treasury)
        RETURNING id INTO v_top_up;
        PERFORM fn_approve_top_up(v_top_up, format('seed-approve-%s', v_top_up));
    END LOOP;

    -- ── Today: two bank transfers reported by guardians, waiting for treasury to check the bank ──
    INSERT INTO top_ups (school_id, account_id, channel, transfer_reference, quantity_units, notes, received_by, created_by)
    SELECT v_school, a.id, 'TRANSFER', r.ref, r.qty, r.note, v_treasury, v_treasury
    FROM (VALUES ('A010', 'BANCO-55012874', 20, 'Transferencia reportada por WhatsApp'),
                 ('A021', 'NEQUI-3104472210', 10, NULL)) AS r(code, ref, qty, note)
    JOIN students s ON s.school_id = v_school AND s.student_code = r.code
    JOIN accounts a ON a.student_id = s.id;

    RAISE NOTICE 'Presentation school DEMO loaded with id %', v_school;
END $$;

SELECT s.name AS school, count(*) AS students,
       count(*) FILTER (WHERE b.balance_units = 0) AS at_zero,
       count(*) FILTER (WHERE b.is_low_balance) AS low_or_zero
FROM v_account_balances b JOIN schools s ON s.id = b.school_id GROUP BY s.name;

COMMIT;
