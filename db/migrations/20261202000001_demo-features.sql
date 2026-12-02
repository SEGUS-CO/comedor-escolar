-- migrate:up
-- ==================================================================
-- Phase 1 (presentation demo) additions — architect decisions of 2026-12-02. See docs/ARCHITECTURE.md
-- and docs/ASSUMPTIONS.md.
--   1. Users are created ONLY through fn_create_school_user (user + first role of the current school in
--      one transaction). The "visible to its creator" rule of Phase 0.1 is reverted.
--   2. A system user (inactive, no password) acts as app.user_id when a payment webhook approves a top-up.
--   3. Role `treasurer`; cashiers may reverse their own mistakes at the till (movements.reverse).
--   4. Regional settings: minimum top-up (meals) and meal service hours per school.
--   5. low_balance_alerts: at most one low-balance alert per student and day.
--   6. Payment gateway code 'demo' (simulated gateway used in presentations).
-- ==================================================================

-- ── 1. Users ──
DROP POLICY pol_users_visible ON users;
CREATE POLICY pol_users_visible ON users
    USING (id = fn_current_user_id() OR fn_user_in_current_school(id))
    WITH CHECK (id = fn_current_user_id() OR fn_user_in_current_school(id));
REVOKE INSERT ON users FROM comedor_app;

-- Creates a user and gives it its first role in the CURRENT school. If the email already exists
-- (for example a guardian with children in two schools), only the role is added.
-- Permission users.manage is checked by the application.
CREATE FUNCTION fn_create_school_user(p_email TEXT, p_name TEXT, p_role_code TEXT) RETURNS bigint
LANGUAGE plpgsql SECURITY DEFINER SET search_path = public, pg_temp AS $$
DECLARE
    v_school_id BIGINT := fn_require_school_id();
    v_actor_id  BIGINT := fn_require_user_id();
    v_email     TEXT   := lower(trim(p_email));
    v_role      roles;
    v_user_id   BIGINT;
BEGIN
    IF v_email IS NULL OR v_email !~ '^[^@\s]+@[^@\s]+\.[^@\s]+$' THEN
        RAISE EXCEPTION USING ERRCODE = 'CE021', MESSAGE = 'INVALID_EMAIL';
    END IF;
    IF p_name IS NULL OR length(trim(p_name)) < 2 THEN
        RAISE EXCEPTION USING ERRCODE = 'CE021', MESSAGE = 'NAME_REQUIRED';
    END IF;
    SELECT * INTO v_role FROM roles WHERE code = p_role_code AND active AND NOT is_platform;
    IF NOT FOUND THEN
        RAISE EXCEPTION USING ERRCODE = 'CE021', MESSAGE = 'INVALID_ROLE',
            DETAIL = json_build_object('role', p_role_code)::text;
    END IF;

    SELECT id INTO v_user_id FROM users WHERE email = v_email;
    IF v_user_id IS NULL THEN
        INSERT INTO users (name, email, created_by, updated_by)
        VALUES (trim(p_name), v_email, v_actor_id, v_actor_id)
        RETURNING id INTO v_user_id;
    ELSIF EXISTS (SELECT 1 FROM user_roles WHERE user_id = v_user_id AND role_id = v_role.id
                  AND school_id = v_school_id AND revoked_at IS NULL) THEN
        RAISE EXCEPTION USING ERRCODE = 'CE021', MESSAGE = 'ROLE_ALREADY_ASSIGNED';
    END IF;

    INSERT INTO user_roles (user_id, role_id, role_is_platform, school_id, assigned_by, created_by)
    VALUES (v_user_id, v_role.id, false, v_school_id, v_actor_id, v_actor_id);
    RETURN v_user_id;
END $$;

-- ── 2. System user for webhooks ──
INSERT INTO users (name, email, active) VALUES ('System (payment webhooks)', 'system@comedor-escolar.invalid', false);

CREATE FUNCTION fn_system_user_id() RETURNS bigint
LANGUAGE sql STABLE SECURITY DEFINER SET search_path = public, pg_temp AS $$
    SELECT id FROM users WHERE email = 'system@comedor-escolar.invalid'
$$;

-- ── 3. Roles ──
INSERT INTO roles (code, name, is_platform, display_order, description) VALUES
    ('treasurer', 'Treasurer', false, 3, 'Cash and transfer top-ups, approvals, adjustments, refunds and reports.');
UPDATE roles SET display_order = 4 WHERE code = 'cashier';
UPDATE roles SET display_order = 5 WHERE code = 'guardian';

INSERT INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p ON (
       (r.code = 'treasurer' AND p.code IN ('top_ups.cash', 'top_ups.view', 'top_ups.approve', 'students.view',
                                            'reports.view', 'movements.adjust', 'movements.reverse'))
    OR (r.code = 'cashier' AND p.code = 'movements.reverse'));

-- ── 4. Regional settings ──
ALTER TABLE schools
    ADD COLUMN min_top_up_units  INTEGER NOT NULL DEFAULT 1,
    ADD COLUMN service_starts_at TIME,
    ADD COLUMN service_ends_at   TIME,
    ADD CONSTRAINT chk_schools_min_top_up CHECK (min_top_up_units > 0),
    ADD CONSTRAINT chk_schools_service_hours CHECK (
        (service_starts_at IS NULL) = (service_ends_at IS NULL)
        AND (service_starts_at IS NULL OR service_ends_at > service_starts_at));
COMMENT ON COLUMN schools.min_top_up_units IS 'Smallest online top-up a guardian may buy, in meals.';
COMMENT ON COLUMN schools.service_starts_at IS 'Meal service window (school local time). Informational for the POS and deploys.';

-- ── 5. Low-balance alerts ──
CREATE TABLE low_balance_alerts (
    id            BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    school_id     BIGINT  NOT NULL,
    student_id    BIGINT  NOT NULL,
    alert_date    DATE    NOT NULL,                -- school-local day
    balance_units INTEGER NOT NULL,
    created_at    TIMESTAMPTZ NOT NULL DEFAULT now(),
    FOREIGN KEY (school_id, student_id) REFERENCES students (school_id, id),
    UNIQUE (student_id, alert_date)                -- one alert per student and day
);
COMMENT ON TABLE low_balance_alerts IS 'Append-only log of low-balance notifications: the unique key makes the alert at most daily.';
ALTER TABLE low_balance_alerts ENABLE ROW LEVEL SECURITY;
ALTER TABLE low_balance_alerts FORCE ROW LEVEL SECURITY;
CREATE POLICY pol_low_balance_alerts_school_isolation ON low_balance_alerts
    USING (school_id = fn_current_school_id()) WITH CHECK (school_id = fn_current_school_id());
CREATE TRIGGER trg_low_balance_alerts_append_only BEFORE UPDATE OR DELETE ON low_balance_alerts
    FOR EACH ROW EXECUTE FUNCTION fn_append_only();
GRANT SELECT, INSERT ON low_balance_alerts TO comedor_app;

-- ── 6. Gateways ──
ALTER TABLE gateway_payments DROP CONSTRAINT chk_gateway_payments_gateway,
    ADD CONSTRAINT chk_gateway_payments_gateway CHECK (gateway_code IN ('wompi', 'demo'));
ALTER TABLE gateway_events DROP CONSTRAINT chk_gateway_events_gateway,
    ADD CONSTRAINT chk_gateway_events_gateway CHECK (gateway_code IN ('wompi', 'demo'));

GRANT EXECUTE ON FUNCTION fn_create_school_user(TEXT, TEXT, TEXT), fn_system_user_id() TO comedor_app;


-- migrate:down
DO $$
BEGIN
    IF EXISTS (SELECT 1 FROM gateway_payments WHERE gateway_code = 'demo') THEN
        RAISE EXCEPTION USING ERRCODE = 'CE010', MESSAGE = 'ROLLBACK_REFUSED_MONEY_RECORDS_EXIST';
    END IF;
END $$;
ALTER TABLE gateway_events DROP CONSTRAINT chk_gateway_events_gateway,
    ADD CONSTRAINT chk_gateway_events_gateway CHECK (gateway_code IN ('wompi'));
ALTER TABLE gateway_payments DROP CONSTRAINT chk_gateway_payments_gateway,
    ADD CONSTRAINT chk_gateway_payments_gateway CHECK (gateway_code IN ('wompi'));
DROP TABLE low_balance_alerts;
ALTER TABLE schools DROP CONSTRAINT chk_schools_service_hours, DROP CONSTRAINT chk_schools_min_top_up,
    DROP COLUMN service_ends_at, DROP COLUMN service_starts_at, DROP COLUMN min_top_up_units;
DELETE FROM role_permissions WHERE role_id = (SELECT id FROM roles WHERE code = 'treasurer')
    OR (role_id = (SELECT id FROM roles WHERE code = 'cashier')
        AND permission_id = (SELECT id FROM permissions WHERE code = 'movements.reverse'));
DELETE FROM roles WHERE code = 'treasurer';
DROP FUNCTION fn_system_user_id();
DELETE FROM users WHERE email = 'system@comedor-escolar.invalid';
DROP FUNCTION fn_create_school_user(TEXT, TEXT, TEXT);
GRANT INSERT ON users TO comedor_app;
DROP POLICY pol_users_visible ON users;
CREATE POLICY pol_users_visible ON users
    USING (id = fn_current_user_id() OR created_by = fn_current_user_id() OR fn_user_in_current_school(id))
    WITH CHECK (id = fn_current_user_id() OR created_by = fn_current_user_id() OR fn_user_in_current_school(id));
