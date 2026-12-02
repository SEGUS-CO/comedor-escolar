-- migrate:up
-- ==================================================================
-- Post-demo corrections (2026-12-03). Decisions recorded in docs/ASSUMPTIONS.md ("Decided").
--   1. QR: the token is ALSO stored encrypted (Laravel Crypt, APP_KEY) so a sticker can be REPRINTED
--      without invalidating it. Lookup is still by hash. Tokens without a ciphertext must be reissued.
--   2. Permissions: qr_tokens.print, movements.reverse_own_today, top_ups.verify_transfers, reports.export.
--      Cashiers lose movements.reverse (they keep reversing their own movements of the same day).
--   3. fn_reverse_movement enforces that rule in the database.
--   4. Transfer top-ups: bank reference (required), optional receipt file, review (who/when/why).
--   5. Per-school gateway commission mode and top-up shortcuts.
-- ==================================================================

-- ── 1. QR tokens: encrypted copy ──
ALTER TABLE student_qr_tokens ADD COLUMN token_encrypted TEXT;
COMMENT ON COLUMN student_qr_tokens.token_encrypted IS
    'Laravel Crypt::encryptString(token) with APP_KEY, used only to REPRINT the same sticker. NULL: issued before '
    '2026-12-03, cannot be reprinted (reissue it). Written once; never changes afterwards.';

-- Same rules as before, plus: the ciphertext is written once (NULL -> value is allowed a single time, so a
-- seed can attach it after insert; the application verifies decrypt(token_encrypted) against token_hash).
CREATE OR REPLACE FUNCTION fn_student_qr_tokens_immutable() RETURNS trigger
LANGUAGE plpgsql AS $$
BEGIN
    IF NEW.token_hash IS DISTINCT FROM OLD.token_hash
       OR NEW.student_id IS DISTINCT FROM OLD.student_id
       OR NEW.school_id IS DISTINCT FROM OLD.school_id
       OR NEW.issued_at IS DISTINCT FROM OLD.issued_at
       OR (OLD.token_encrypted IS NOT NULL AND NEW.token_encrypted IS DISTINCT FROM OLD.token_encrypted) THEN
        RAISE EXCEPTION USING ERRCODE = 'CE011', MESSAGE = 'QR_TOKEN_IMMUTABLE';
    END IF;
    IF OLD.revoked_at IS NOT NULL AND NEW.revoked_at IS DISTINCT FROM OLD.revoked_at THEN
        RAISE EXCEPTION USING ERRCODE = 'CE011', MESSAGE = 'QR_TOKEN_REVOKED_FOREVER';
    END IF;
    RETURN NEW;
END $$;

-- The audit trail never stores the ciphertext either (same rule as the hash).
CREATE OR REPLACE FUNCTION fn_audit_log() RETURNS trigger
LANGUAGE plpgsql SECURITY DEFINER SET search_path = public, pg_temp AS $$
DECLARE
    v_old JSONB := CASE WHEN TG_OP IN ('UPDATE', 'DELETE') THEN to_jsonb(OLD) END;
    v_new JSONB := CASE WHEN TG_OP IN ('INSERT', 'UPDATE') THEN to_jsonb(NEW) END;
    v_row JSONB := COALESCE(v_new, v_old);
BEGIN
    IF TG_OP = 'UPDATE' AND v_old - 'updated_at' - 'updated_by' = v_new - 'updated_at' - 'updated_by' THEN
        RETURN NULL;   -- nothing relevant changed
    END IF;
    IF TG_TABLE_NAME = 'users' THEN   -- never store password hashes or tokens
        v_old := v_old - 'password' - 'remember_token';
        v_new := v_new - 'password' - 'remember_token';
    END IF;
    IF TG_TABLE_NAME = 'student_qr_tokens' THEN
        v_old := v_old - 'token_hash' - 'token_encrypted';
        v_new := v_new - 'token_hash' - 'token_encrypted';
    END IF;

    INSERT INTO audit_log (school_id, user_id, user_login, action, table_name, record_id,
                           old_values, new_values, ip_address, user_agent)
    VALUES (
        CASE WHEN TG_TABLE_NAME = 'schools' THEN (v_row->>'id')::bigint ELSE (v_row->>'school_id')::bigint END,
        fn_current_user_id(),
        NULLIF(current_setting('app.user_login', true), ''),
        TG_OP, TG_TABLE_NAME, COALESCE(v_row->>'id', v_row->>'code'),
        v_old, v_new,
        NULLIF(current_setting('app.ip_address', true), '')::inet,
        NULLIF(current_setting('app.user_agent', true), '')
    );
    RETURN NULL;
END $$;

-- ── 2. Permissions ──
UPDATE permissions SET name = 'Issue, reissue (revoke and replace) and revoke QR codes' WHERE code = 'qr_tokens.manage';
UPDATE permissions SET name = 'Reverse any movement' WHERE code = 'movements.reverse';
UPDATE permissions SET name = 'Record top-ups at the till or treasury (cash; transfers stay pending)' WHERE code = 'top_ups.cash';
UPDATE permissions SET name = 'Approve cash top-ups (credits the meals)' WHERE code = 'top_ups.approve';
INSERT INTO permissions (code, name, module, display_order) VALUES
    ('qr_tokens.print',             'Print the current QR sticker again (invalidates nothing)', 'qr_tokens', 18),
    ('movements.reverse_own_today', 'Reverse own movements of the same school day',             'movements', 19),
    ('top_ups.verify_transfers',    'Approve or reject bank-transfer top-ups after checking the bank', 'top_ups', 20),
    ('reports.export',              'Export reports to Excel',                                  'reports',   21);

DELETE FROM role_permissions
 WHERE role_id = (SELECT id FROM roles WHERE code = 'cashier')
   AND permission_id = (SELECT id FROM permissions WHERE code = 'movements.reverse');

INSERT INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p ON (
       (r.code = 'school_admin' AND p.code IN ('qr_tokens.print', 'top_ups.verify_transfers', 'reports.export'))
    OR (r.code = 'treasurer'    AND p.code IN ('top_ups.verify_transfers', 'reports.export'))
    OR (r.code = 'cashier'      AND p.code = 'movements.reverse_own_today'));

-- Does the CURRENT user hold that permission in the CURRENT school (or is a platform admin)?
-- Same rule as App\Models\User::permissionCodes() + Gate::before.
CREATE FUNCTION fn_current_user_has_permission(p_code TEXT) RETURNS boolean
LANGUAGE sql STABLE SECURITY DEFINER SET search_path = public, pg_temp AS $$
    SELECT fn_current_user_is_platform_admin() OR EXISTS (
        SELECT 1 FROM user_roles ur
        JOIN roles r             ON r.id = ur.role_id AND r.active
        JOIN role_permissions rp ON rp.role_id = r.id
        JOIN permissions p       ON p.id = rp.permission_id AND p.active
        WHERE ur.user_id = fn_current_user_id() AND ur.revoked_at IS NULL
          AND ur.school_id = fn_current_school_id() AND p.code = p_code)
$$;

-- ── 3. Reversals: movements.reverse reverses anything; movements.reverse_own_today only the
--       caller's own movements recorded today (school's time zone). Checked after the idempotent
--       replay, so retrying an accepted reversal never fails.
CREATE OR REPLACE FUNCTION fn_reverse_movement(p_movement_id BIGINT, p_reason TEXT, p_idempotency_key VARCHAR)
RETURNS TABLE (movement_id BIGINT, balance_after_units INTEGER, was_duplicate BOOLEAN)
LANGUAGE plpgsql SECURITY DEFINER SET search_path = public, pg_temp AS $$
DECLARE
    v_school_id BIGINT := fn_require_school_id();
    v_user_id   BIGINT := fn_require_user_id();
    v_original  account_movements;
    v_existing  account_movements;
BEGIN
    PERFORM fn_check_idempotency_key(p_idempotency_key);
    PERFORM fn_check_reason(p_reason);

    SELECT * INTO v_original FROM account_movements m WHERE m.id = p_movement_id AND m.school_id = v_school_id;
    IF NOT FOUND THEN
        RAISE EXCEPTION USING ERRCODE = 'CE003', MESSAGE = 'MOVEMENT_NOT_FOUND',
            DETAIL = json_build_object('movement_id', p_movement_id)::text;
    END IF;
    PERFORM 1 FROM accounts WHERE id = v_original.account_id AND school_id = v_school_id FOR UPDATE;

    SELECT * INTO v_existing FROM account_movements m
    WHERE m.school_id = v_school_id AND m.idempotency_key = p_idempotency_key;
    IF FOUND THEN
        IF v_existing.reverses_movement_id IS DISTINCT FROM p_movement_id THEN
            RAISE EXCEPTION USING ERRCODE = 'CE005', MESSAGE = 'IDEMPOTENCY_KEY_REUSED';
        END IF;
        RETURN QUERY SELECT v_existing.id, v_existing.balance_after_units, true;
        RETURN;
    END IF;

    IF NOT fn_current_user_has_permission('movements.reverse') THEN
        IF NOT fn_current_user_has_permission('movements.reverse_own_today') THEN
            RAISE EXCEPTION USING ERRCODE = 'CE022', MESSAGE = 'REVERSAL_NOT_ALLOWED',
                DETAIL = json_build_object('movement_id', p_movement_id)::text;
        END IF;
        IF v_original.created_by IS DISTINCT FROM v_user_id THEN
            RAISE EXCEPTION USING ERRCODE = 'CE022', MESSAGE = 'REVERSAL_ONLY_OWN',
                DETAIL = json_build_object('movement_id', p_movement_id)::text;
        END IF;
        IF (v_original.created_at AT TIME ZONE (SELECT timezone FROM schools WHERE id = v_school_id))::date
           <> fn_school_today(v_school_id) THEN
            RAISE EXCEPTION USING ERRCODE = 'CE022', MESSAGE = 'REVERSAL_ONLY_TODAY',
                DETAIL = json_build_object('movement_id', p_movement_id)::text;
        END IF;
    END IF;

    IF EXISTS (SELECT 1 FROM account_movements m
               WHERE m.school_id = v_school_id AND m.reverses_movement_id = p_movement_id) THEN
        RAISE EXCEPTION USING ERRCODE = 'CE012', MESSAGE = 'ALREADY_REVERSED',
            DETAIL = json_build_object('movement_id', p_movement_id)::text;
    END IF;

    RETURN QUERY
    INSERT INTO account_movements AS m (school_id, account_id, student_id, movement_type, quantity_units,
                                        currency_code, unit_price_minor, balance_after_units, account_sequence,
                                        reverses_movement_id, idempotency_key, reason, created_by)
    VALUES (v_school_id, v_original.account_id, v_original.student_id, 'REVERSAL', -v_original.quantity_units,
            v_original.currency_code, v_original.unit_price_minor, 0, 0,
            p_movement_id, p_idempotency_key, p_reason, v_user_id)
    RETURNING m.id, m.balance_after_units, false;
END $$;

-- ── 4. Transfer top-ups ──
ALTER TABLE top_ups
    ADD COLUMN transfer_reference VARCHAR(60),
    ADD COLUMN receipt_path       VARCHAR(255),
    ADD COLUMN reviewed_by        BIGINT REFERENCES users(id),
    ADD COLUMN reviewed_at        TIMESTAMPTZ,
    ADD COLUMN rejection_reason   VARCHAR(300);
COMMENT ON COLUMN top_ups.transfer_reference IS 'Bank reference of a TRANSFER top-up (required), checked against the bank before approval.';
COMMENT ON COLUMN top_ups.receipt_path IS 'Optional proof of transfer (image/PDF) on the private disk; never public.';

-- Transfers recorded before this migration have no reference: mark them explicitly.
UPDATE top_ups SET transfer_reference = 'NOT-RECORDED' WHERE channel = 'TRANSFER' AND transfer_reference IS NULL;
UPDATE top_ups SET rejection_reason = 'Not recorded (before 2026-12-03)'
 WHERE channel = 'TRANSFER' AND status = 'REJECTED' AND rejection_reason IS NULL;

ALTER TABLE top_ups
    ADD CONSTRAINT chk_top_ups_transfer_reference CHECK (
        (channel = 'TRANSFER') = (transfer_reference IS NOT NULL)
        AND (transfer_reference IS NULL OR length(btrim(transfer_reference)) >= 3)),
    ADD CONSTRAINT chk_top_ups_receipt_only_transfer CHECK (receipt_path IS NULL OR channel = 'TRANSFER'),
    ADD CONSTRAINT chk_top_ups_transfer_rejection_reason CHECK (
        channel <> 'TRANSFER' OR status <> 'REJECTED' OR coalesce(length(btrim(rejection_reason)), 0) >= 5);

-- The transfer evidence is frozen once the top-up leaves PENDING.
CREATE FUNCTION fn_top_ups_transfer_evidence_locked() RETURNS trigger
LANGUAGE plpgsql AS $$
BEGIN
    IF OLD.status <> 'PENDING' AND (NEW.transfer_reference IS DISTINCT FROM OLD.transfer_reference
                                    OR NEW.receipt_path IS DISTINCT FROM OLD.receipt_path) THEN
        RAISE EXCEPTION USING ERRCODE = 'CE017', MESSAGE = 'TOP_UP_LOCKED',
            DETAIL = json_build_object('top_up_id', OLD.id, 'status', OLD.status)::text;
    END IF;
    RETURN NEW;
END $$;
CREATE TRIGGER trg_top_ups_transfer_evidence_locked BEFORE UPDATE ON top_ups
    FOR EACH ROW EXECUTE FUNCTION fn_top_ups_transfer_evidence_locked();
CREATE INDEX idx_top_ups_pending_transfers ON top_ups (school_id, created_at)
    WHERE channel = 'TRANSFER' AND status = 'PENDING';

-- ── 5. Per-school payment settings ──
ALTER TABLE schools
    ADD COLUMN gateway_fee_mode VARCHAR(20) NOT NULL DEFAULT 'SCHOOL_ABSORBS',
    ADD COLUMN top_up_shortcuts JSONB,
    ADD CONSTRAINT chk_schools_gateway_fee_mode CHECK (gateway_fee_mode IN ('SCHOOL_ABSORBS', 'GUARDIAN_PAYS')),
    ADD CONSTRAINT chk_schools_top_up_shortcuts CHECK (top_up_shortcuts IS NULL OR jsonb_typeof(top_up_shortcuts) = 'array');
COMMENT ON COLUMN schools.gateway_fee_mode IS 'Who pays the online gateway commission: SCHOOL_ABSORBS (guardian pays the meals only) or GUARDIAN_PAYS (added to the amount charged).';
COMMENT ON COLUMN schools.top_up_shortcuts IS 'Quick picks: [{"label": "Week", "units": 5}, {"label": "Rest of the month", "kind": "REST_OF_MONTH"}]. NULL = application defaults.';

ALTER TABLE gateway_payments
    ADD COLUMN fee_minor BIGINT NOT NULL DEFAULT 0,
    ADD CONSTRAINT chk_gateway_payments_fee CHECK (fee_minor >= 0 AND fee_minor < amount_minor);
COMMENT ON COLUMN gateway_payments.fee_minor IS 'Commission charged to the guardian on top of the meals (GUARDIAN_PAYS); 0 when the school absorbs it. amount_minor = meals + fee_minor.';

GRANT EXECUTE ON FUNCTION fn_current_user_has_permission(TEXT) TO comedor_app;


-- migrate:down
-- Dropping the transfer evidence or the charged commissions would destroy money records.
DO $$
BEGIN
    IF EXISTS (SELECT 1 FROM top_ups WHERE (transfer_reference IS NOT NULL AND transfer_reference <> 'NOT-RECORDED')
                                        OR receipt_path IS NOT NULL OR reviewed_by IS NOT NULL)
       OR EXISTS (SELECT 1 FROM gateway_payments WHERE fee_minor > 0) THEN
        RAISE EXCEPTION USING ERRCODE = 'CE010', MESSAGE = 'ROLLBACK_REFUSED_MONEY_RECORDS_EXIST';
    END IF;
END $$;
ALTER TABLE gateway_payments DROP CONSTRAINT chk_gateway_payments_fee, DROP COLUMN fee_minor;
ALTER TABLE schools DROP CONSTRAINT chk_schools_top_up_shortcuts, DROP CONSTRAINT chk_schools_gateway_fee_mode,
    DROP COLUMN top_up_shortcuts, DROP COLUMN gateway_fee_mode;

DROP INDEX idx_top_ups_pending_transfers;
DROP TRIGGER trg_top_ups_transfer_evidence_locked ON top_ups;
DROP FUNCTION fn_top_ups_transfer_evidence_locked();
ALTER TABLE top_ups DROP CONSTRAINT chk_top_ups_transfer_rejection_reason,
    DROP CONSTRAINT chk_top_ups_receipt_only_transfer, DROP CONSTRAINT chk_top_ups_transfer_reference,
    DROP COLUMN rejection_reason, DROP COLUMN reviewed_at, DROP COLUMN reviewed_by,
    DROP COLUMN receipt_path, DROP COLUMN transfer_reference;

CREATE OR REPLACE FUNCTION fn_reverse_movement(p_movement_id BIGINT, p_reason TEXT, p_idempotency_key VARCHAR)
RETURNS TABLE (movement_id BIGINT, balance_after_units INTEGER, was_duplicate BOOLEAN)
LANGUAGE plpgsql SECURITY DEFINER SET search_path = public, pg_temp AS $$
DECLARE
    v_school_id BIGINT := fn_require_school_id();
    v_user_id   BIGINT := fn_require_user_id();
    v_original  account_movements;
    v_existing  account_movements;
BEGIN
    PERFORM fn_check_idempotency_key(p_idempotency_key);
    PERFORM fn_check_reason(p_reason);

    SELECT * INTO v_original FROM account_movements m WHERE m.id = p_movement_id AND m.school_id = v_school_id;
    IF NOT FOUND THEN
        RAISE EXCEPTION USING ERRCODE = 'CE003', MESSAGE = 'MOVEMENT_NOT_FOUND',
            DETAIL = json_build_object('movement_id', p_movement_id)::text;
    END IF;
    PERFORM 1 FROM accounts WHERE id = v_original.account_id AND school_id = v_school_id FOR UPDATE;

    SELECT * INTO v_existing FROM account_movements m
    WHERE m.school_id = v_school_id AND m.idempotency_key = p_idempotency_key;
    IF FOUND THEN
        IF v_existing.reverses_movement_id IS DISTINCT FROM p_movement_id THEN
            RAISE EXCEPTION USING ERRCODE = 'CE005', MESSAGE = 'IDEMPOTENCY_KEY_REUSED';
        END IF;
        RETURN QUERY SELECT v_existing.id, v_existing.balance_after_units, true;
        RETURN;
    END IF;

    IF EXISTS (SELECT 1 FROM account_movements m
               WHERE m.school_id = v_school_id AND m.reverses_movement_id = p_movement_id) THEN
        RAISE EXCEPTION USING ERRCODE = 'CE012', MESSAGE = 'ALREADY_REVERSED',
            DETAIL = json_build_object('movement_id', p_movement_id)::text;
    END IF;

    RETURN QUERY
    INSERT INTO account_movements AS m (school_id, account_id, student_id, movement_type, quantity_units,
                                        currency_code, unit_price_minor, balance_after_units, account_sequence,
                                        reverses_movement_id, idempotency_key, reason, created_by)
    VALUES (v_school_id, v_original.account_id, v_original.student_id, 'REVERSAL', -v_original.quantity_units,
            v_original.currency_code, v_original.unit_price_minor, 0, 0,
            p_movement_id, p_idempotency_key, p_reason, v_user_id)
    RETURNING m.id, m.balance_after_units, false;
END $$;
DROP FUNCTION fn_current_user_has_permission(TEXT);

DELETE FROM role_permissions WHERE permission_id IN (SELECT id FROM permissions WHERE code IN
    ('qr_tokens.print', 'movements.reverse_own_today', 'top_ups.verify_transfers', 'reports.export'));
DELETE FROM permissions WHERE code IN
    ('qr_tokens.print', 'movements.reverse_own_today', 'top_ups.verify_transfers', 'reports.export');
INSERT INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p ON r.code = 'cashier' AND p.code = 'movements.reverse';
UPDATE permissions SET name = 'Reverse movements' WHERE code = 'movements.reverse';
UPDATE permissions SET name = 'Record a cash top-up' WHERE code = 'top_ups.cash';
UPDATE permissions SET name = 'Approve top-ups (credits the meals)' WHERE code = 'top_ups.approve';
UPDATE permissions SET name = 'Issue and revoke QR codes' WHERE code = 'qr_tokens.manage';

CREATE OR REPLACE FUNCTION fn_student_qr_tokens_immutable() RETURNS trigger
LANGUAGE plpgsql AS $$
BEGIN
    IF NEW.token_hash IS DISTINCT FROM OLD.token_hash
       OR NEW.student_id IS DISTINCT FROM OLD.student_id
       OR NEW.school_id IS DISTINCT FROM OLD.school_id
       OR NEW.issued_at IS DISTINCT FROM OLD.issued_at THEN
        RAISE EXCEPTION USING ERRCODE = 'CE011', MESSAGE = 'QR_TOKEN_IMMUTABLE';
    END IF;
    IF OLD.revoked_at IS NOT NULL AND NEW.revoked_at IS DISTINCT FROM OLD.revoked_at THEN
        RAISE EXCEPTION USING ERRCODE = 'CE011', MESSAGE = 'QR_TOKEN_REVOKED_FOREVER';
    END IF;
    RETURN NEW;
END $$;
CREATE OR REPLACE FUNCTION fn_audit_log() RETURNS trigger
LANGUAGE plpgsql SECURITY DEFINER SET search_path = public, pg_temp AS $$
DECLARE
    v_old JSONB := CASE WHEN TG_OP IN ('UPDATE', 'DELETE') THEN to_jsonb(OLD) END;
    v_new JSONB := CASE WHEN TG_OP IN ('INSERT', 'UPDATE') THEN to_jsonb(NEW) END;
    v_row JSONB := COALESCE(v_new, v_old);
BEGIN
    IF TG_OP = 'UPDATE' AND v_old - 'updated_at' - 'updated_by' = v_new - 'updated_at' - 'updated_by' THEN
        RETURN NULL;   -- nothing relevant changed
    END IF;
    IF TG_TABLE_NAME = 'users' THEN   -- never store password hashes or tokens
        v_old := v_old - 'password' - 'remember_token';
        v_new := v_new - 'password' - 'remember_token';
    END IF;
    IF TG_TABLE_NAME = 'student_qr_tokens' THEN
        v_old := v_old - 'token_hash';
        v_new := v_new - 'token_hash';
    END IF;

    INSERT INTO audit_log (school_id, user_id, user_login, action, table_name, record_id,
                           old_values, new_values, ip_address, user_agent)
    VALUES (
        CASE WHEN TG_TABLE_NAME = 'schools' THEN (v_row->>'id')::bigint ELSE (v_row->>'school_id')::bigint END,
        fn_current_user_id(),
        NULLIF(current_setting('app.user_login', true), ''),
        TG_OP, TG_TABLE_NAME, COALESCE(v_row->>'id', v_row->>'code'),
        v_old, v_new,
        NULLIF(current_setting('app.ip_address', true), '')::inet,
        NULLIF(current_setting('app.user_agent', true), '')
    );
    RETURN NULL;
END $$;
ALTER TABLE student_qr_tokens DROP COLUMN token_encrypted;
