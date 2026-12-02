# Phase 0 summary: for the architect's review

**Date:** 2026-12-02. Phase 0 was committed to `main`; **Phase 0.1 (hardening)**, below, is on the branch
`hardening/ledger-guarantees`.

**Status:** the schema is applied and the full suite (`composer test`) passes on **PostgreSQL 18.7** and on 16.15.
CI runs the same suite on every push and pull request.

## Delivered

| Item | Where |
|---|---|
| Repository: `.gitignore` (with `.env`), AGPL-3.0 `LICENSE`, `README.md` + `README.es.md`, `CONTRIBUTING.md` | root |
| Laravel 13 / PHP 8.4, Tailwind 3 + Alpine + Vite 8; no Laravel migrations | root |
| dbmate migrations (plain SQL), bootstrap script, fictitious seed | `db/` |
| Architecture, database and installation docs (`INSTALL.md` + `INSTALL.es.md`) | `docs/` |
| Base model + atomic consumption function + currencies + i18n | `db/migrations/20261201000001_base-model.sql` |
| Permanent tests, one command (`composer test`), throwaway `comedor_test` database | `scripts/test-db.sh`, `tests/` |
| PostgreSQL 18 for development and tests | `docker-compose.yml` (127.0.0.1:55432) |
| Display helpers: `SchoolTime` (dates), `Money` (amounts); `SetLocale`; `DatabaseError` | `app/Support/`, `app/Http/Middleware/` |
| `PaymentGateway` interface + `WompiGateway` (COP only) | `app/Services/Payments/` |
| Translations: `lang/en` and `lang/es` (Laravel base files + `app`, `errors`, `money`) | `lang/` |

## Changes since the previous version

The previous version was reviewed on 2026-12-01 and never committed. The migration was rewritten in place
because it had not been applied outside development.

| Area | Before | Now |
|---|---|---|
| Scope | Colombia | **International**: country, currency, language and time zone per school |
| Language of code, comments, docs | Spanish | **English**. `README.es.md` and `INSTALL.es.md` for end users |
| Stored values | Spanish (`COMPRA`, `CONSUMO`, `EFECTIVO`, `APROBADA`...) | **English codes**: `PURCHASE`, `CONSUMPTION`, `ADJUSTMENT`, `REVERSAL`, `REFUND`; `CASH`, `TRANSFER`, `GATEWAY`; `PENDING`, `APPROVED`, `REJECTED`, `VOIDED`; relationships `MOTHER`... |
| DB error messages | Spanish prose (`'Saldo insuficiente: ...'`) | **Codes** (`INSUFFICIENT_BALANCE`...) + JSON parameters in `DETAIL`; translated by `App\Support\DatabaseError` + `lang/*/errors.php` |
| Money | `BIGINT` pesos, columns `*_cop`, `currency = 'COP'` | `BIGINT` **minor units**, columns `*_minor` + `currency_code` (FK `currencies`) on `meal_prices`, `top_ups`, `account_movements`, `gateway_payments` |
| Currency rules | none | `currencies` catalog (ISO 4217, 10 seeded). Composite FK `(school_id, currency_code) → schools (id, currency_code)`. `CURRENCY_MISMATCH` trigger. `CURRENCY_LOCKED` once money exists. Wompi ⇒ COP (CHECK) |
| `schools` | `timezone` (default Bogotá), `low_balance_threshold_units` | + `country_code`, `currency_code`, `default_locale`; `timezone` has no default and is validated (`INVALID_TIMEZONE`) |
| `users` | — | + `locale` (UI language: `users.locale` → `schools.default_locale` → `en`) |
| Guardian ID documents | free `document_number` | `document_types` catalog per country (Colombia: CC, TI, RC, CE, PA, NIT) + `document_type_id`; both or neither |
| QR resolution | a query in the application | `fn_resolve_qr_token(token)` → `INVALID_TOKEN` |
| `audit_log.record_id` | `BIGINT` | `VARCHAR(64)` (catalogs with natural keys: `currencies.code`) |
| Permissions | 14 | + `settings.regional` |
| Laravel locale | `es` | `en` default; `lang/en` + `lang/es`; `SetLocale` middleware; no hand-written text in views (a test enforces it) |
| Dates for people | `->timezone()` by hand | **`App\Support\SchoolTime`** only (`d/m/Y H:i`, school's time zone) |
| Amounts for people | — | **`App\Support\Money`** only (`NumberFormatter`, `display_decimals`, `parse()`) |
| Payment gateways | documented only | `PaymentGateway` interface with `supportedCurrencies()`; `WompiGateway` = `['COP']` |
| Tests | throwaway scripts (as in the reference conventions) | **Permanent**: `composer test` creates, migrates, tests and drops `comedor_test` |
| PostgreSQL | tested on 16 only | `docker-compose.yml` with `postgres:18`; suite verified on **18.7** and 16.15 |
| dbmate install docs | assumed `~/.local/bin` | options per platform (Homebrew, binary, Scoop, npm, Docker) |
| File names | `modelo-base.sql`, `crear-roles-y-base.sql`, `ARQUITECTURA.md`, `BASE_DE_DATOS.md`, `RESUMEN_FASE0.md` | `base-model.sql`, `create-roles-and-database.sql`, `ARCHITECTURE.md`, `DATABASE.md`, `PHASE0_SUMMARY.md` |
| Reference project | named by path in the docs | "the reference project" only |

## Schema inventory (PostgreSQL 18 catalog, after Phase 0.1)

| Object | Count |
|---|---|
| Tables (excluding schema_migrations) | 26 |
| Tables with RLS ENABLE + FORCE | 14 |
| RLS policies | 18 |
| CHECK constraints named chk_ | 41 of 41 |
| Functions fn_ (of which SECURITY DEFINER) | 32 (20) |
| SECURITY DEFINER functions without SET search_path | 0 |
| Triggers | 46 |
| comedor_app privileges on account_movements | SELECT |
| Money columns (*_minor, all BIGINT) | 6 (6 bigint) |
| NUMERIC / REAL / DOUBLE / MONEY columns | 0 |
| Business error codes raised (MESSAGE = code) | 30 |

## Tests (`composer test`)

Last run: all green on PostgreSQL 18.7 (`docker-compose` port, 127.0.0.1:55432) and on PostgreSQL 16.15. The
script prints one `PASS` line per test.

| # | Test | Where |
|---|---|---|
| T01 | No `app.school_id`: no student or movement is visible | SQL |
| T02 | DEMO context: 20 students; another school's student is invisible | SQL |
| T03 | Inserting into another school is rejected (RLS `WITH CHECK`) | SQL |
| T04 | QR `demo-qr-0003` resolved via `fn_resolve_qr_token`, meal recorded (3 → 2) | SQL |
| T05 | Same idempotency key returns the same movement, no double charge | SQL |
| T06 | Second meal the same day: `ALREADY_CONSUMED_TODAY` | SQL |
| T07 | Zero balance: `INSUFFICIENT_BALANCE` | SQL |
| T08 | Key reused for another student: `IDEMPOTENCY_KEY_REUSED` | SQL |
| T09 | Student of another school (explicit id): `STUDENT_ACCOUNT_NOT_FOUND` | SQL |
| T10–T11 | The application cannot `UPDATE` or `DELETE` movements | SQL |
| T12 | Direct insert leaving a negative balance: `INSUFFICIENT_BALANCE` (sent balance ignored) | SQL |
| T13–T14 | A revoked token cannot be reactivated, and no longer resolves (`INVALID_TOKEN`) | SQL |
| T15 | Overlapping price validity rejected (`EXCLUDE`) | SQL |
| T16–T17 | Audit rows: own school only; never the QR hash | SQL |
| T18–T20 | A reversal gives the meal back; no double reversal; the day stays occupied | SQL |
| T21 | Even the owner cannot `UPDATE` / `TRUNCATE` the ledger (`IMMUTABLE_RECORD`) | SQL |
| T22 | Concurrency: two tills, same student; the second waits for the lock and gets `ALREADY_CONSUMED_TODAY` | bash, 2 sessions |
| T23 | Concurrency: same key from two sessions; the second gets `was_duplicate = true`; 1 movement | bash, 2 sessions |
| T24 | `dbmate up` → `rollback` (empty) → `up` | bash |
| T25 | `dbmate rollback` refuses when money records exist | bash |
| T26 | Bootstrap and seed are idempotent | bash |
| T27 | Laravel connects as `comedor_app` in UTC; an instant round-trips unchanged from 4 time zones | PHPUnit |
| T28 | `pint --test` | bash |
| T29 | Movement in a currency other than the school's: `CURRENCY_MISMATCH` | SQL |
| T30 | School with movements cannot change currency (`CURRENCY_LOCKED`), even from another school's context | SQL |
| T31 | School without money records can change currency | SQL |
| T32 | Omitted `currency_code` is filled with the school's | SQL |
| T33 | Unknown time zone: `INVALID_TIMEZONE` | SQL |
| T34 | Wompi refuses a non-COP payment | SQL |
| T35 | Colombian document types seeded | SQL |
| T36 | Currencies seeded with ISO minor units (COP 2/0, CLP 0) | SQL |
| T37 | Document number without a type is rejected | SQL |
| MoneyTest | COP/USD/EUR (and CLP) formatted in `es` and `en`; rounding; default locale = language + school country; `parse()` per locale; too many decimals; unknown currency | PHPUnit |
| SchoolTimeTest | Instant → school zone `d/m/Y H:i`; midnight crossing; per-school zone; fallback; dates not shifted | PHPUnit |
| SetLocaleTest | `users.locale` → `schools.default_locale` → `en`; regional variants; pages rendered in the school language | PHPUnit |
| DatabaseErrorTest | DB codes extracted and translated in `en`/`es`; every code the schema raises has a translation | PHPUnit |
| TranslationsTest | `lang/en` and `lang/es` have the same files and keys; no hand-written text in Blade views | PHPUnit |
| WompiGatewayTest | `supportedCurrencies() === ['COP']` | PHPUnit |

## Points for review

1. **`BYPASSRLS` on `comedor_owner`:** some managed PostgreSQL services do not allow it (DATABASE.md).
2. ~~`users` and `user_roles` have no RLS~~: **resolved in Phase 0.1** (identity tables under RLS).
3. **A consumption is valued at the day's price**, not FIFO.
4. **A reversed consumption still blocks the day.**
5. **`student_guardians.relationship`** is a fixed English code list with a CHECK. Should it become a catalog like
   `document_types`?
6. **`display_decimals`:** only COP (0) and CLP (no minor unit) are shown without decimals. ARS and CRC are
   usually shown without decimals in practice too; that is a one-row `UPDATE` if wanted.
7. **`gateway_payments.status`** keeps `ERROR` besides the four common statuses, because gateways report it.
8. **`document_types.name`** stores the official local name (e.g. "Cédula de ciudadanía"); the UI may translate
   it.
9. **`CURRENCY_LOCKED` also counts `meal_prices`:** a school configured with the wrong currency that already
   entered prices needs a manual fix by a DBA.

## Phase 0.1 — hardening

The architect reviewed Phase 0, and this phase applies that review. The base migration was **edited in place**, as
the architect asked, because the schema is not in production yet.

### Changes

| # | Review item | What changed | Where |
|---|---|---|---|
| 1 | No movement without a function | `REVOKE INSERT ON account_movements FROM comedor_app` (only `SELECT`). Movements are created only by `SECURITY DEFINER` functions with `SET search_path`. Each requires `fn_current_school_id()` and `app.user_id` (`NO_SCHOOL_CONTEXT` / `NO_USER_CONTEXT`), filters explicitly by the current school, and takes the acting user from `app.user_id`. **The `p_user_id` parameters were removed.** New functions: `fn_approve_top_up(top_up_id, key)`, `fn_adjust_balance(student, qty, reason, key)`, `fn_refund(student, qty, reason, key)`. Permissions are checked by the app; ARCHITECTURE §3 documents "the database guarantees money consistency, the app guarantees authorization" | migration, ARCHITECTURE §2–3 |
| 2 | Consistent PURCHASE | `fn_account_movements_before_insert` (every insertion path, owner included): a `PURCHASE` needs an `APPROVED` top-up with the same account, quantity, unit price and currency. Codes `TOP_UP_NOT_APPROVED`, `TOP_UP_MISMATCH` | migration |
| 3 | Top-up state machine | Trigger `fn_top_ups_state_machine`: insert only as `PENDING`; `PENDING → APPROVED / REJECTED / VOIDED`; `APPROVED → VOIDED` only after its `PURCHASE` was reversed; otherwise `INVALID_TOP_UP_TRANSITION`. Outside `PENDING` the money fields are locked (`TOP_UP_LOCKED`). The price must be today's price in the school's zone (`TOP_UP_PRICE_MISMATCH`; filled in when omitted) unless `price_overridden` (new column; permission `top_ups.override_price`, checked by the app). New permissions `top_ups.approve` and `top_ups.override_price`. **Extra:** a deferred constraint trigger makes an `APPROVED` top-up without `PURCHASE` impossible to commit (`TOP_UP_APPROVED_WITHOUT_PURCHASE`), so approval only works through `fn_approve_top_up` | migration, ARCHITECTURE §8 |
| 4 | Consumption time | `p_consumed_at` must be within `[now() − 12 h, now() + 2 min]` (`CONSUMED_AT_OUT_OF_RANGE`). ARCHITECTURE §4 documents that Phase 4 (offline POS) will widen this with an explicit synchronisation mechanism | migration, ARCHITECTURE §4 |
| 5 | Automatic account | `AFTER INSERT` trigger on `students` creates the account. `comedor_app` lost `INSERT` on `accounts` | migration |
| 6 | RLS on identity | **`user_roles`:** `school_id = current OR user_id = app.user_id` (writes: current school only). **`users`:** myself, or with an active role in the current school; **plus users I created**, see note below. **`schools`:** current school or schools where I hold a role (platform admin: all, to choose); `UPDATE` only the current one; `INSERT` only platform admins. **Login/reset:** `fn_auth_find_user_by_email` (id, password hash, active) and `App\Auth\DatabaseUserProvider` (auth driver `rls-eloquent`), plus `DatabaseContext` and the `ResetDatabaseContext` middleware. Platform admins operate by setting the context of the school they administer; `comedor_app` never has `BYPASSRLS` | migration, `app/Auth`, `app/Support`, ARCHITECTURE §2 |
| 7 | Tests | 33 new SQL assertions + `AuthenticationTest` (6) + 2 new error tests. Detail below | `tests/` |
| 8 | CI | `.github/workflows/tests.yml`: on every push and PR, `postgres:18` service on port 55432, dbmate v2.38.2, PHP 8.4 (intl, pdo_pgsql), Node 22, then `composer test`. Badge in both READMEs. The script needed no CI-specific change: it reads `TEST_DB_ADMIN_URL` | `.github/`, README |

**Seed:**
- top-ups are created `PENDING` and approved with `fn_approve_top_up`;
- accounts are no longer inserted, because the trigger creates them;
- the **historical** meals are inserted directly as the owner, because the function only accepts the last 12
  hours. The ledger trigger still enforces every rule on them;
- the final balances are identical to Phase 0.

**Error codes added** (translated in `lang/en` and `lang/es`):
- `NO_USER_CONTEXT`, `TOP_UP_NOT_FOUND`;
- `TOP_UP_NOT_APPROVED`, `TOP_UP_MISMATCH`;
- `INVALID_TOP_UP_TRANSITION`, `TOP_UP_LOCKED`, `TOP_UP_APPROVED_WITHOUT_PURCHASE`, `TOP_UP_PRICE_MISMATCH`;
- `CONSUMED_AT_OUT_OF_RANGE`, `INVALID_QUANTITY`;
- `REASON_REQUIRED`, which replaces `REVERSAL_REASON_REQUIRED`.

### Decisions to confirm

1. **`users` also visible to its creator (`created_by = app.user_id`).** Without this, a school admin cannot
   create a user. A new user has no role yet, so the row would fail the policy, and `INSERT ... RETURNING id`
   (what Eloquent does) would be refused. The alternative is a `SECURITY DEFINER` function that creates the user
   and their first role together.
2. **Platform admins list every school** (`schools` `SELECT` policy). They still read and write business data only
   through the context of one school. The review text said "schools where the user has a role"; a platform role
   has no school, so it was read as "all".
3. **`fn_approve_top_up` with a different key on an already approved top-up** returns the existing `PURCHASE`
   (`was_duplicate = true`) instead of `IDEMPOTENCY_KEY_REUSED`.
4. **Refund value:** the latest purchase price of the account, falling back to today's price. **Adjustment value:**
   today's price.
5. **Platform roles** can only be granted by a database administrator (`user_roles` `INSERT` policy: current school
   only).
6. **Webhooks need a system user** for `app.user_id` when they approve a top-up (Phase 1).

### New and changed tests (all passing on PostgreSQL 18.7 and 16.15)

| # | Test | Result |
|---|---|---|
| T38 | The application cannot `INSERT` a `PURCHASE` (or any movement) directly: permission denied | PASS |
| T39 | `PURCHASE` for a `PENDING` top-up → `TOP_UP_NOT_APPROVED` (owner path) | PASS |
| T40 | `PURCHASE` for a `REJECTED` top-up → `TOP_UP_NOT_APPROVED` (owner path) | PASS |
| T41 | `PURCHASE` with a quantity different from its `APPROVED` top-up → `TOP_UP_MISMATCH` (owner path) | PASS |
| T42 | A top-up inserted as `APPROVED` → `INVALID_TOP_UP_TRANSITION` | PASS |
| T43a–d | `APPROVED → PENDING`, `APPROVED → VOIDED` with its `PURCHASE` standing, `REJECTED → APPROVED` (by `UPDATE` and by `fn_approve_top_up`) → `INVALID_TOP_UP_TRANSITION` | PASS |
| T44 | `APPROVED → VOIDED` allowed once its `PURCHASE` was reversed | PASS |
| T45a–b | Editing the quantity or channel of an approved top-up → `TOP_UP_LOCKED` | PASS |
| T46 | Approving twice (same key, another key) → same `PURCHASE`, `was_duplicate`, one movement | PASS |
| T47 | `fn_approve_top_up` approves and credits in one step; `PURCHASE` equals the top-up | PASS |
| T48 | Approving by a plain `UPDATE` cannot commit → `TOP_UP_APPROVED_WITHOUT_PURCHASE` | PASS |
| T49a–c | Price filled in when omitted; another price → `TOP_UP_PRICE_MISMATCH`; overridden price accepted and flagged | PASS |
| T50a | Meal 10 minutes in the future → `CONSUMED_AT_OUT_OF_RANGE` | PASS |
| T50b | Meal 13 hours ago → `CONSUMED_AT_OUT_OF_RANGE` | PASS |
| T50c | Meal 1 minute ahead (clock skew within tolerance) → accepted | PASS |
| T51a–b | Creating a student creates its account; the application cannot insert accounts | PASS |
| T52, T52b | Money functions refuse without `app.user_id` / `app.school_id` | PASS |
| T53a–f | Adjustment (+2), idempotent, 0 → `INVALID_QUANTITY`, no reason → `REASON_REQUIRED`; refund at the last purchase price; refund above the balance → `INSUFFICIENT_BALANCE` | PASS |
| T54a–d | A user of school A sees neither the users nor the school of B (both directions); cannot update a B user; without school context only itself and its schools | PASS |
| T55a–b | Platform roles visible only to their user; a platform admin lists every school | PASS |
| T56 | `schools` updatable only in the current context, platform admin included | PASS |
| T57 | Without context `users` is invisible, but `fn_auth_find_user_by_email` resolves an email (login works) | PASS |
| T58 | `created_by` comes from `app.user_id` | PASS |
| T59 | A school admin can create a user (visible to its creator) | PASS |
| AuthenticationTest | `Auth::attempt` works without context and loads the full user; wrong password / unknown email fail; inactive users cannot log in; session user resolved by id; password reset finds the user by email | PASS (6) |
| DatabaseErrorTest | + `NO_USER_CONTEXT` translated; direct ledger insert from PHP is a permission error, not a business code | PASS |
| changed | T04–T09, T18–T20 call the functions without `p_user_id`; T09 is now enforced by the `SECURITY DEFINER` filter; T12 and T29b run on the owner path ("any path"); T29a checks a top-up in another currency; T30/T31 run in each school's own context (`schools` RLS) | PASS |

**Totals:**
- `scripts/test-db.sh`: **80 PASS lines**, i.e. 66 SQL assertions plus the step checks T22–T28;
- PHPUnit: **54 tests, 163 assertions**;
- `pint`: clean.

---

## Full DDL

### 1. Bootstrap: `db/bootstrap/create-roles-and-database.sql`

Run once per server by a superuser.

```sql
-- ==================================================================
-- PostgreSQL bootstrap for comedor-escolar.
--
-- Run ONCE per server by a superuser, BEFORE the first dbmate migration:
--   psql -h <host> -U postgres -v db=comedor_escolar_dev -f db/bootstrap/create-roles-and-database.sql
--
-- Creates:
--   comedor_owner  schema owner; dbmate runs as this role. BYPASSRLS because the SECURITY DEFINER
--                  functions (audit trail, webhook resolution, currency lock) must see every school.
--   comedor_app    Laravel's role. Owns nothing and has NO BYPASSRLS: Row Level Security applies.
--                  Its privileges (GRANT) are given by the migration.
--
-- Passwords are NOT set here (and never in the repository). Afterwards:
--   psql -h <host> -U postgres -c '\password comedor_owner'
--   psql -h <host> -U postgres -c '\password comedor_app'
--
-- IDEMPOTENT: safe to run twice.
-- REVERSE (destroys the database): DROP DATABASE <db>; DROP ROLE comedor_app; DROP ROLE comedor_owner;
-- ==================================================================

\set ON_ERROR_STOP on

SELECT 'CREATE ROLE comedor_owner LOGIN BYPASSRLS'
WHERE NOT EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'comedor_owner') \gexec

SELECT 'CREATE ROLE comedor_app LOGIN NOBYPASSRLS'
WHERE NOT EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'comedor_app') \gexec

SELECT format('CREATE DATABASE %I OWNER comedor_owner ENCODING ''UTF8'' TEMPLATE template0', :'db')
WHERE NOT EXISTS (SELECT 1 FROM pg_database WHERE datname = :'db') \gexec

SELECT format('REVOKE ALL ON DATABASE %I FROM PUBLIC', :'db') \gexec
SELECT format('GRANT CONNECT, TEMPORARY ON DATABASE %I TO comedor_app', :'db') \gexec

-- The public schema belongs to the owner; PUBLIC cannot create objects in it.
\connect :db
ALTER SCHEMA public OWNER TO comedor_owner;
REVOKE CREATE ON SCHEMA public FROM PUBLIC;
GRANT USAGE ON SCHEMA public TO comedor_app;

-- ── Verification ──
SELECT rolname, rolsuper, rolbypassrls, rolcanlogin
FROM pg_roles WHERE rolname IN ('comedor_owner', 'comedor_app') ORDER BY rolname;
```

### 2. Migration: `db/migrations/20261201000001_base-model.sql` (Phase 0 + 0.1)

```sql
-- migrate:up
-- ==================================================================
-- comedor-escolar — Phase 0 base model (+ Phase 0.1 hardening, edited in place: not yet in production).
--
-- Design decisions: docs/ARCHITECTURE.md. How to run it: docs/DATABASE.md.
-- Runs as comedor_owner. dbmate wraps the file in a transaction and records the version in
-- schema_migrations, so there is no BEGIN/COMMIT here and no IF NOT EXISTS: it cannot be applied twice.
-- REVERSE: "migrate:down" section at the end. It refuses to run if money records exist.
--
-- Naming: English snake_case identifiers; stored values are English UPPER_CASE codes; the UI
-- translates them. BIGINT GENERATED ALWAYS AS IDENTITY primary keys; named CHECKs (chk_);
-- indexes idx_ / uq_; functions fn_; triggers trg_<table>_<what>; policies pol_<table>_<what>.
-- Money: BIGINT in the currency's MINOR units (column suffix _minor) + currency_code. Never NUMERIC/FLOAT.
--
-- Business errors raised by this schema carry a CODE as the message (never prose) and their
-- parameters as JSON in DETAIL. The application translates the code (lang/*/errors.php).
--
-- Responsibility split: the DATABASE guarantees money consistency (ledger, balances, top-up states,
-- currencies, tenant isolation); the APPLICATION guarantees authorization (permissions such as
-- movements.adjust). See docs/ARCHITECTURE.md §2 and §3.
-- ==================================================================

CREATE EXTENSION IF NOT EXISTS btree_gist;   -- for EXCLUDE (school_id WITH =, range WITH &&)

-- ──────────────────────────────────────────────────────────────────
-- Generic functions and request context
-- ──────────────────────────────────────────────────────────────────

-- updated_at is maintained by the database, not only by Eloquent.
CREATE FUNCTION fn_set_updated_at() RETURNS trigger
LANGUAGE plpgsql AS $$
BEGIN
    NEW.updated_at := now();
    RETURN NEW;
END $$;

-- Append-only tables: no UPDATE, DELETE or TRUNCATE.
CREATE FUNCTION fn_append_only() RETURNS trigger
LANGUAGE plpgsql AS $$
BEGIN
    RAISE EXCEPTION USING ERRCODE = 'CE010', MESSAGE = 'IMMUTABLE_RECORD',
        DETAIL = json_build_object('table', TG_TABLE_NAME, 'operation', TG_OP)::text,
        HINT = 'Correct it with a new ADJUSTMENT or REVERSAL movement; never edit or delete.';
END $$;

-- School and user of the current request. Laravel sets them with set_config('app.school_id' /
-- 'app.user_id', ...). Without them RLS shows nothing (fail closed) and money functions refuse.
CREATE FUNCTION fn_current_school_id() RETURNS bigint
LANGUAGE sql STABLE AS $$
    SELECT NULLIF(current_setting('app.school_id', true), '')::bigint
$$;

CREATE FUNCTION fn_current_user_id() RETURNS bigint
LANGUAGE sql STABLE AS $$
    SELECT NULLIF(current_setting('app.user_id', true), '')::bigint
$$;

CREATE FUNCTION fn_require_school_id() RETURNS bigint
LANGUAGE plpgsql STABLE AS $$
DECLARE v BIGINT := fn_current_school_id();
BEGIN
    IF v IS NULL THEN
        RAISE EXCEPTION USING ERRCODE = 'CE000', MESSAGE = 'NO_SCHOOL_CONTEXT';
    END IF;
    RETURN v;
END $$;

CREATE FUNCTION fn_require_user_id() RETURNS bigint
LANGUAGE plpgsql STABLE AS $$
DECLARE v BIGINT := fn_current_user_id();
BEGIN
    IF v IS NULL THEN
        RAISE EXCEPTION USING ERRCODE = 'CE007', MESSAGE = 'NO_USER_CONTEXT';
    END IF;
    RETURN v;
END $$;

CREATE FUNCTION fn_check_idempotency_key(p_key VARCHAR) RETURNS void
LANGUAGE plpgsql IMMUTABLE AS $$
BEGIN
    IF p_key IS NULL OR length(p_key) < 8 OR length(p_key) > 100 THEN
        RAISE EXCEPTION USING ERRCODE = 'CE005', MESSAGE = 'INVALID_IDEMPOTENCY_KEY';
    END IF;
END $$;

CREATE FUNCTION fn_check_reason(p_reason TEXT) RETURNS void
LANGUAGE plpgsql IMMUTABLE AS $$
BEGIN
    IF p_reason IS NULL OR length(trim(p_reason)) < 5 THEN
        RAISE EXCEPTION USING ERRCODE = 'CE012', MESSAGE = 'REASON_REQUIRED';
    END IF;
END $$;

-- ──────────────────────────────────────────────────────────────────
-- Users, roles and permissions
-- ──────────────────────────────────────────────────────────────────

CREATE TABLE users (
    id                BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    name              VARCHAR(150) NOT NULL,
    email             VARCHAR(190) NOT NULL UNIQUE,
    email_verified_at TIMESTAMPTZ,
    password          VARCHAR(255),            -- NULL until set with the artisan command
    remember_token    VARCHAR(100),
    locale            VARCHAR(10),             -- NULL = use the school's default_locale
    active            BOOLEAN NOT NULL DEFAULT true,
    created_by        BIGINT REFERENCES users(id),
    updated_by        BIGINT REFERENCES users(id),
    created_at        TIMESTAMPTZ NOT NULL DEFAULT now(),
    updated_at        TIMESTAMPTZ NOT NULL DEFAULT now(),
    CONSTRAINT chk_users_email_lowercase CHECK (email = lower(email)),
    CONSTRAINT chk_users_locale_format CHECK (locale IS NULL OR locale ~ '^[a-z]{2,3}(_[A-Z]{2})?$')
);
COMMENT ON TABLE users IS 'Login accounts (school staff, platform admins and guardians). Deactivated, never deleted. RLS: self, created by me, or holding a role in the current school.';
COMMENT ON COLUMN users.locale IS 'UI language. Resolution order: users.locale -> schools.default_locale -> en.';

CREATE TABLE roles (
    id            BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    code          VARCHAR(50)  NOT NULL UNIQUE,
    name          VARCHAR(100) NOT NULL,
    description   TEXT,
    is_platform   BOOLEAN NOT NULL DEFAULT false,
    active        BOOLEAN NOT NULL DEFAULT true,
    display_order INTEGER NOT NULL DEFAULT 0,
    created_by    BIGINT REFERENCES users(id),
    updated_by    BIGINT REFERENCES users(id),
    created_at    TIMESTAMPTZ NOT NULL DEFAULT now(),
    updated_at    TIMESTAMPTZ NOT NULL DEFAULT now(),
    UNIQUE (id, is_platform)                     -- target of user_roles' composite FK
);
COMMENT ON COLUMN roles.is_platform IS 'true: platform-wide role (no school). false: role granted within one school.';

CREATE TABLE permissions (
    id            BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    code          VARCHAR(80)  NOT NULL UNIQUE,  -- module.action
    name          VARCHAR(150) NOT NULL,
    module        VARCHAR(50)  NOT NULL,
    description   TEXT,
    active        BOOLEAN NOT NULL DEFAULT true,
    display_order INTEGER NOT NULL DEFAULT 0,
    created_by    BIGINT REFERENCES users(id),
    updated_by    BIGINT REFERENCES users(id),
    created_at    TIMESTAMPTZ NOT NULL DEFAULT now(),
    updated_at    TIMESTAMPTZ NOT NULL DEFAULT now(),
    CONSTRAINT chk_permissions_code_format CHECK (code ~ '^[a-z_]+\.[a-z_]+$')
);

CREATE TABLE role_permissions (
    id            BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    role_id       BIGINT NOT NULL REFERENCES roles(id) ON DELETE CASCADE,
    permission_id BIGINT NOT NULL REFERENCES permissions(id) ON DELETE CASCADE,
    created_by    BIGINT REFERENCES users(id),
    updated_by    BIGINT REFERENCES users(id),
    created_at    TIMESTAMPTZ NOT NULL DEFAULT now(),
    updated_at    TIMESTAMPTZ NOT NULL DEFAULT now(),
    UNIQUE (role_id, permission_id)
);

-- ──────────────────────────────────────────────────────────────────
-- Reference catalogs (global, no RLS)
-- ──────────────────────────────────────────────────────────────────

-- ISO 4217. minor_unit = ISO exponent (how amounts are STORED: amount_minor / 10^minor_unit).
-- display_decimals = how many decimals the UI SHOWS (COP: stored in cents, shown without decimals).
CREATE TABLE currencies (
    code             CHAR(3)     PRIMARY KEY,     -- natural key (ISO alpha code)
    numeric_code     CHAR(3)     NOT NULL UNIQUE, -- ISO numeric code, kept as text: '032'
    minor_unit       SMALLINT    NOT NULL,
    display_decimals SMALLINT    NOT NULL,
    symbol           VARCHAR(5)  NOT NULL,
    name             VARCHAR(60) NOT NULL,
    active           BOOLEAN NOT NULL DEFAULT true,
    display_order    INTEGER NOT NULL DEFAULT 0,
    created_by       BIGINT REFERENCES users(id),
    updated_by       BIGINT REFERENCES users(id),
    created_at       TIMESTAMPTZ NOT NULL DEFAULT now(),
    updated_at       TIMESTAMPTZ NOT NULL DEFAULT now(),
    CONSTRAINT chk_currencies_code_format CHECK (code ~ '^[A-Z]{3}$'),
    CONSTRAINT chk_currencies_numeric_code_format CHECK (numeric_code ~ '^[0-9]{3}$'),
    CONSTRAINT chk_currencies_minor_unit CHECK (minor_unit BETWEEN 0 AND 4),
    CONSTRAINT chk_currencies_display_decimals CHECK (display_decimals BETWEEN 0 AND minor_unit)
);
COMMENT ON TABLE currencies IS 'ISO 4217 catalog. All money columns are BIGINT minor units of one of these currencies.';

-- Identity document types per country (CC, TI, NIT in Colombia; DNI in Peru; ...).
CREATE TABLE document_types (
    id            BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    country_code  CHAR(2)      NOT NULL,          -- ISO 3166-1 alpha-2
    code          VARCHAR(10)  NOT NULL,
    name          VARCHAR(100) NOT NULL,          -- official local name; the UI may translate it
    active        BOOLEAN NOT NULL DEFAULT true,
    display_order INTEGER NOT NULL DEFAULT 0,
    created_by    BIGINT REFERENCES users(id),
    updated_by    BIGINT REFERENCES users(id),
    created_at    TIMESTAMPTZ NOT NULL DEFAULT now(),
    updated_at    TIMESTAMPTZ NOT NULL DEFAULT now(),
    UNIQUE (country_code, code),
    CONSTRAINT chk_document_types_country_format CHECK (country_code ~ '^[A-Z]{2}$'),
    CONSTRAINT chk_document_types_code_format CHECK (code ~ '^[A-Z0-9_]+$')
);

-- ──────────────────────────────────────────────────────────────────
-- Schools (tenant registry) and their regional settings
-- ──────────────────────────────────────────────────────────────────

CREATE TABLE schools (
    id                          BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    code                        VARCHAR(30)  NOT NULL UNIQUE,
    name                        VARCHAR(200) NOT NULL,
    tax_id                      VARCHAR(30),
    -- Regional settings (permission settings.regional)
    country_code                CHAR(2)      NOT NULL,
    currency_code               CHAR(3)      NOT NULL REFERENCES currencies(code),
    default_locale              VARCHAR(10)  NOT NULL DEFAULT 'en',
    timezone                    VARCHAR(64)  NOT NULL,
    --
    low_balance_threshold_units INTEGER      NOT NULL DEFAULT 3,
    active                      BOOLEAN NOT NULL DEFAULT true,
    created_by                  BIGINT REFERENCES users(id),
    updated_by                  BIGINT REFERENCES users(id),
    created_at                  TIMESTAMPTZ NOT NULL DEFAULT now(),
    updated_at                  TIMESTAMPTZ NOT NULL DEFAULT now(),
    UNIQUE (id, currency_code),                  -- target of the money tables' composite FKs
    CONSTRAINT chk_schools_low_balance_threshold CHECK (low_balance_threshold_units >= 0),
    CONSTRAINT chk_schools_code_format CHECK (code ~ '^[A-Z0-9_-]+$'),
    CONSTRAINT chk_schools_country_format CHECK (country_code ~ '^[A-Z]{2}$'),
    CONSTRAINT chk_schools_locale_format CHECK (default_locale ~ '^[a-z]{2,3}(_[A-Z]{2})?$')
);
COMMENT ON COLUMN schools.timezone IS 'IANA zone. Defines which calendar day a meal belongs to and how instants are displayed.';
COMMENT ON COLUMN schools.currency_code IS 'Currency of every amount of this school. Locked once the school has money records.';
COMMENT ON COLUMN schools.low_balance_threshold_units IS 'Low-balance alert when the student balance is <= this number of meals.';

CREATE TABLE user_roles (
    id               BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    user_id          BIGINT  NOT NULL REFERENCES users(id),
    role_id          BIGINT  NOT NULL,
    role_is_platform BOOLEAN NOT NULL,               -- copy of roles.is_platform (composite FK trick)
    school_id        BIGINT REFERENCES schools(id),  -- NULL only for platform roles
    assigned_at      TIMESTAMPTZ NOT NULL DEFAULT now(),
    assigned_by      BIGINT REFERENCES users(id),
    revoked_at       TIMESTAMPTZ,
    revoked_by       BIGINT REFERENCES users(id),
    created_by       BIGINT REFERENCES users(id),
    updated_by       BIGINT REFERENCES users(id),
    created_at       TIMESTAMPTZ NOT NULL DEFAULT now(),
    updated_at       TIMESTAMPTZ NOT NULL DEFAULT now(),
    FOREIGN KEY (role_id, role_is_platform) REFERENCES roles (id, is_platform),
    CONSTRAINT chk_user_roles_scope CHECK ((role_is_platform AND school_id IS NULL)
                                        OR (NOT role_is_platform AND school_id IS NOT NULL)),
    CONSTRAINT chk_user_roles_revoked CHECK (revoked_at IS NULL OR revoked_at >= assigned_at)
);
CREATE UNIQUE INDEX uq_user_roles_one_active ON user_roles (user_id, role_id, COALESCE(school_id, 0))
    WHERE revoked_at IS NULL;
CREATE INDEX idx_user_roles_school ON user_roles (school_id);

-- ── Identity helpers used by the RLS policies (SECURITY DEFINER: they read user_roles without
--    depending on its own RLS, which also avoids policy recursion) ──

-- Does the user hold an active role in the CURRENT school?
CREATE FUNCTION fn_user_in_current_school(p_user_id BIGINT) RETURNS boolean
LANGUAGE sql STABLE SECURITY DEFINER SET search_path = public, pg_temp AS $$
    SELECT EXISTS (SELECT 1 FROM user_roles
                   WHERE user_id = p_user_id AND school_id = fn_current_school_id() AND revoked_at IS NULL)
$$;

-- Does the CURRENT user hold an active role in that school?
CREATE FUNCTION fn_current_user_has_school_role(p_school_id BIGINT) RETURNS boolean
LANGUAGE sql STABLE SECURITY DEFINER SET search_path = public, pg_temp AS $$
    SELECT EXISTS (SELECT 1 FROM user_roles
                   WHERE user_id = fn_current_user_id() AND school_id = p_school_id AND revoked_at IS NULL)
$$;

-- Is the CURRENT user a platform administrator?
CREATE FUNCTION fn_current_user_is_platform_admin() RETURNS boolean
LANGUAGE sql STABLE SECURITY DEFINER SET search_path = public, pg_temp AS $$
    SELECT EXISTS (SELECT 1 FROM user_roles ur JOIN roles r ON r.id = ur.role_id
                   WHERE ur.user_id = fn_current_user_id() AND ur.revoked_at IS NULL
                     AND r.code = 'platform_admin' AND r.active)
$$;

-- Login and password reset happen BEFORE any context exists. This narrow function resolves an
-- email to id, password hash and active flag, and nothing else (Laravel: App\Auth\DatabaseUserProvider).
CREATE FUNCTION fn_auth_find_user_by_email(p_email TEXT)
RETURNS TABLE (id BIGINT, password VARCHAR, active BOOLEAN)
LANGUAGE sql STABLE SECURITY DEFINER SET search_path = public, pg_temp AS $$
    SELECT u.id, u.password, u.active FROM users u WHERE u.email = lower(trim(p_email))
$$;

-- ──────────────────────────────────────────────────────────────────
-- Students and guardians
-- Every business table has school_id and UNIQUE (school_id, id): FKs between them are composite
-- (school_id, x_id), so Postgres itself prevents mixing data of two schools.
-- ──────────────────────────────────────────────────────────────────

CREATE TABLE students (
    id           BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    school_id    BIGINT NOT NULL REFERENCES schools(id),
    student_code VARCHAR(30)  NOT NULL,          -- the school's internal code; NOT used in the QR
    first_names  VARCHAR(100) NOT NULL,
    last_names   VARCHAR(100) NOT NULL,
    grade_name   VARCHAR(30),
    active       BOOLEAN NOT NULL DEFAULT true,
    deleted_at   TIMESTAMPTZ,
    created_by   BIGINT REFERENCES users(id),
    updated_by   BIGINT REFERENCES users(id),
    created_at   TIMESTAMPTZ NOT NULL DEFAULT now(),
    updated_at   TIMESTAMPTZ NOT NULL DEFAULT now(),
    UNIQUE (school_id, id),
    UNIQUE (school_id, student_code)
);
COMMENT ON TABLE students IS 'Minors'' data: the minimum needed (data-minimisation). No ID document, no birth date.';

CREATE TABLE guardians (
    id               BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    school_id        BIGINT NOT NULL REFERENCES schools(id),
    user_id          BIGINT REFERENCES users(id),   -- portal account; NULL until activated
    first_names      VARCHAR(100) NOT NULL,
    last_names       VARCHAR(100) NOT NULL,
    document_type_id BIGINT REFERENCES document_types(id),
    document_number  VARCHAR(30),
    email            VARCHAR(190),
    phone            VARCHAR(30),
    active           BOOLEAN NOT NULL DEFAULT true,
    deleted_at       TIMESTAMPTZ,
    created_by       BIGINT REFERENCES users(id),
    updated_by       BIGINT REFERENCES users(id),
    created_at       TIMESTAMPTZ NOT NULL DEFAULT now(),
    updated_at       TIMESTAMPTZ NOT NULL DEFAULT now(),
    UNIQUE (school_id, id),
    UNIQUE (school_id, document_type_id, document_number),
    UNIQUE (school_id, user_id),
    CONSTRAINT chk_guardians_email_lowercase CHECK (email IS NULL OR email = lower(email)),
    CONSTRAINT chk_guardians_document_pair CHECK ((document_type_id IS NULL) = (document_number IS NULL))
);
CREATE INDEX idx_guardians_user ON guardians (user_id);

CREATE TABLE student_guardians (
    id              BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    school_id       BIGINT NOT NULL,
    student_id      BIGINT NOT NULL,
    guardian_id     BIGINT NOT NULL,
    relationship    VARCHAR(30) NOT NULL,
    is_primary      BOOLEAN NOT NULL DEFAULT false,
    receives_alerts BOOLEAN NOT NULL DEFAULT true,
    active          BOOLEAN NOT NULL DEFAULT true,
    created_by      BIGINT REFERENCES users(id),
    updated_by      BIGINT REFERENCES users(id),
    created_at      TIMESTAMPTZ NOT NULL DEFAULT now(),
    updated_at      TIMESTAMPTZ NOT NULL DEFAULT now(),
    FOREIGN KEY (school_id, student_id)  REFERENCES students  (school_id, id),
    FOREIGN KEY (school_id, guardian_id) REFERENCES guardians (school_id, id),
    UNIQUE (student_id, guardian_id),
    CONSTRAINT chk_student_guardians_relationship CHECK (relationship IN
        ('MOTHER', 'FATHER', 'GRANDMOTHER', 'GRANDFATHER', 'AUNT', 'UNCLE', 'SIBLING', 'LEGAL_GUARDIAN', 'OTHER'))
);
CREATE UNIQUE INDEX uq_student_guardians_one_primary ON student_guardians (student_id) WHERE is_primary AND active;
CREATE INDEX idx_student_guardians_guardian ON student_guardians (guardian_id);

-- ──────────────────────────────────────────────────────────────────
-- QR tokens: opaque and revocable. Only the SHA-256 of the token is stored;
-- the clear token exists only printed on the ID card / on the guardian's phone.
-- ──────────────────────────────────────────────────────────────────

CREATE TABLE student_qr_tokens (
    id                BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    school_id         BIGINT NOT NULL,
    student_id        BIGINT NOT NULL,
    token_hash        BYTEA  NOT NULL UNIQUE,
    token_hint        VARCHAR(8) NOT NULL,       -- last characters, to recognise it on screen
    issued_at         TIMESTAMPTZ NOT NULL DEFAULT now(),
    revoked_at        TIMESTAMPTZ,
    revoked_by        BIGINT REFERENCES users(id),
    revocation_reason VARCHAR(200),
    created_by        BIGINT REFERENCES users(id),
    updated_by        BIGINT REFERENCES users(id),
    created_at        TIMESTAMPTZ NOT NULL DEFAULT now(),
    updated_at        TIMESTAMPTZ NOT NULL DEFAULT now(),
    FOREIGN KEY (school_id, student_id) REFERENCES students (school_id, id),
    CONSTRAINT chk_student_qr_tokens_hash_length CHECK (octet_length(token_hash) = 32),
    CONSTRAINT chk_student_qr_tokens_revocation CHECK (
        (revoked_at IS NULL AND revoked_by IS NULL AND revocation_reason IS NULL)
     OR (revoked_at IS NOT NULL AND revocation_reason IS NOT NULL))
);
CREATE UNIQUE INDEX uq_student_qr_tokens_one_active ON student_qr_tokens (student_id) WHERE revoked_at IS NULL;
COMMENT ON COLUMN student_qr_tokens.token_hash IS 'sha256(token). Resolve a scanned QR with fn_resolve_qr_token(token).';

-- A token can only be revoked: hash, student and school never change, and it is never un-revoked.
CREATE FUNCTION fn_student_qr_tokens_immutable() RETURNS trigger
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

-- Resolves a scanned token to a student of the CURRENT school (runs under the caller's RLS).
CREATE FUNCTION fn_resolve_qr_token(p_token TEXT) RETURNS bigint
LANGUAGE plpgsql STABLE AS $$
DECLARE
    v_student_id BIGINT;
BEGIN
    SELECT t.student_id INTO v_student_id
    FROM student_qr_tokens t
    JOIN students s ON s.id = t.student_id
    WHERE t.token_hash = sha256(convert_to(p_token, 'UTF8'))
      AND t.revoked_at IS NULL
      AND t.school_id = fn_current_school_id()
      AND s.active AND s.deleted_at IS NULL;
    IF v_student_id IS NULL THEN
        RAISE EXCEPTION USING ERRCODE = 'CE006', MESSAGE = 'INVALID_TOKEN';
    END IF;
    RETURN v_student_id;
END $$;

-- ──────────────────────────────────────────────────────────────────
-- Money: every row with an amount stores currency_code, which must be the school's currency.
--   * Guarantee: composite FK (school_id, currency_code) -> schools (id, currency_code).
--   * Clear error + convenience: this trigger fills currency_code when omitted and raises
--     CURRENCY_MISMATCH (instead of a bare FK violation) when it differs.
-- ──────────────────────────────────────────────────────────────────

CREATE FUNCTION fn_check_school_currency() RETURNS trigger
LANGUAGE plpgsql SECURITY DEFINER SET search_path = public, pg_temp AS $$
DECLARE
    v_school_currency CHAR(3);
BEGIN
    SELECT currency_code INTO v_school_currency FROM schools WHERE id = NEW.school_id;
    IF NEW.currency_code IS NULL THEN
        NEW.currency_code := v_school_currency;
    ELSIF NEW.currency_code <> v_school_currency THEN
        RAISE EXCEPTION USING ERRCODE = 'CE013', MESSAGE = 'CURRENCY_MISMATCH',
            DETAIL = json_build_object('table', TG_TABLE_NAME, 'given', NEW.currency_code,
                                       'school_currency', v_school_currency)::text;
    END IF;
    RETURN NEW;
END $$;

-- Schools: valid IANA timezone, and currency locked once money exists.
CREATE FUNCTION fn_schools_validate() RETURNS trigger
LANGUAGE plpgsql AS $$
BEGIN
    IF NOT EXISTS (SELECT 1 FROM pg_timezone_names WHERE name = NEW.timezone) THEN
        RAISE EXCEPTION USING ERRCODE = 'CE015', MESSAGE = 'INVALID_TIMEZONE',
            DETAIL = json_build_object('timezone', NEW.timezone)::text;
    END IF;
    IF TG_OP = 'UPDATE' AND NEW.currency_code IS DISTINCT FROM OLD.currency_code
       AND fn_school_has_money_records(OLD.id) THEN
        RAISE EXCEPTION USING ERRCODE = 'CE014', MESSAGE = 'CURRENCY_LOCKED',
            DETAIL = json_build_object('school_id', OLD.id, 'currency', OLD.currency_code)::text;
    END IF;
    RETURN NEW;
END $$;

-- Today's calendar date in the school's time zone.
CREATE FUNCTION fn_school_today(p_school_id BIGINT) RETURNS date
LANGUAGE sql STABLE SECURITY DEFINER SET search_path = public, pg_temp AS $$
    SELECT (now() AT TIME ZONE timezone)::date FROM schools WHERE id = p_school_id
$$;

-- ──────────────────────────────────────────────────────────────────
-- Meal prices with validity [valid_from, valid_until) and no overlaps
-- ──────────────────────────────────────────────────────────────────

CREATE TABLE meal_prices (
    id            BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    school_id     BIGINT  NOT NULL,
    currency_code CHAR(3) NOT NULL,
    price_minor   BIGINT  NOT NULL,
    valid_from    DATE    NOT NULL,
    valid_until   DATE,                           -- exclusive; NULL = open-ended
    created_by    BIGINT REFERENCES users(id),
    updated_by    BIGINT REFERENCES users(id),
    created_at    TIMESTAMPTZ NOT NULL DEFAULT now(),
    updated_at    TIMESTAMPTZ NOT NULL DEFAULT now(),
    FOREIGN KEY (school_id, currency_code) REFERENCES schools (id, currency_code),
    UNIQUE (school_id, id),
    CONSTRAINT chk_meal_prices_positive CHECK (price_minor > 0),
    CONSTRAINT chk_meal_prices_range CHECK (valid_until IS NULL OR valid_until > valid_from),
    CONSTRAINT excl_meal_prices_no_overlap EXCLUDE USING gist (
        school_id WITH =, daterange(valid_from, valid_until, '[)') WITH &&)
);

-- The price in force for a school on a date (all-NULL row when there is none).
CREATE FUNCTION fn_meal_price_on(p_school_id BIGINT, p_date DATE) RETURNS meal_prices
LANGUAGE sql STABLE SECURITY DEFINER SET search_path = public, pg_temp AS $$
    SELECT * FROM meal_prices
    WHERE school_id = p_school_id AND valid_from <= p_date AND (valid_until IS NULL OR valid_until > p_date)
$$;

-- ──────────────────────────────────────────────────────────────────
-- Accounts and the movement ledger (balance in meal UNITS)
-- ──────────────────────────────────────────────────────────────────

CREATE TABLE accounts (
    id         BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    school_id  BIGINT NOT NULL,
    student_id BIGINT NOT NULL,
    active     BOOLEAN NOT NULL DEFAULT true,
    created_by BIGINT REFERENCES users(id),
    updated_by BIGINT REFERENCES users(id),
    created_at TIMESTAMPTZ NOT NULL DEFAULT now(),
    updated_at TIMESTAMPTZ NOT NULL DEFAULT now(),
    FOREIGN KEY (school_id, student_id) REFERENCES students (school_id, id),
    UNIQUE (school_id, id),
    UNIQUE (school_id, student_id, id),           -- target of account_movements' FK
    UNIQUE (student_id)                           -- one account per student
);
COMMENT ON TABLE accounts IS 'Prepaid account of a student, created automatically with the student. It holds NO balance: the balance is balance_after_units of its latest movement.';

-- Every student gets its account the moment it is created (the application cannot insert accounts).
CREATE FUNCTION fn_students_create_account() RETURNS trigger
LANGUAGE plpgsql SECURITY DEFINER SET search_path = public, pg_temp AS $$
BEGIN
    INSERT INTO accounts (school_id, student_id, created_by)
    VALUES (NEW.school_id, NEW.id, COALESCE(fn_current_user_id(), NEW.created_by));
    RETURN NULL;
END $$;

CREATE TABLE top_ups (
    id                 BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    school_id          BIGINT  NOT NULL,
    account_id         BIGINT  NOT NULL,
    guardian_id        BIGINT,
    channel            VARCHAR(20) NOT NULL,
    quantity_units     INTEGER NOT NULL,
    currency_code      CHAR(3) NOT NULL,
    unit_price_minor   BIGINT  NOT NULL,          -- omitted => the price in force today (set by trigger)
    price_overridden   BOOLEAN NOT NULL DEFAULT false,
    total_amount_minor BIGINT  GENERATED ALWAYS AS (quantity_units * unit_price_minor) STORED,
    status             VARCHAR(20) NOT NULL DEFAULT 'PENDING',
    status_changed_at  TIMESTAMPTZ NOT NULL DEFAULT now(),
    received_by        BIGINT REFERENCES users(id),   -- cashier, for cash top-ups
    notes              TEXT,
    created_by         BIGINT REFERENCES users(id),
    updated_by         BIGINT REFERENCES users(id),
    created_at         TIMESTAMPTZ NOT NULL DEFAULT now(),
    updated_at         TIMESTAMPTZ NOT NULL DEFAULT now(),
    FOREIGN KEY (school_id, account_id)    REFERENCES accounts  (school_id, id),
    FOREIGN KEY (school_id, guardian_id)   REFERENCES guardians (school_id, id),
    FOREIGN KEY (school_id, currency_code) REFERENCES schools   (id, currency_code),
    UNIQUE (school_id, id),
    CONSTRAINT chk_top_ups_channel  CHECK (channel IN ('CASH', 'TRANSFER', 'GATEWAY')),
    CONSTRAINT chk_top_ups_status   CHECK (status IN ('PENDING', 'APPROVED', 'REJECTED', 'VOIDED')),
    CONSTRAINT chk_top_ups_quantity CHECK (quantity_units > 0),
    CONSTRAINT chk_top_ups_price    CHECK (unit_price_minor > 0)
);
CREATE INDEX idx_top_ups_account ON top_ups (account_id);
COMMENT ON TABLE top_ups IS 'Top-up: purchase of N meals. State machine PENDING -> APPROVED | REJECTED | VOIDED; APPROVED -> VOIDED only after its PURCHASE was reversed. Approved only through fn_approve_top_up, which creates exactly one PURCHASE.';
COMMENT ON COLUMN top_ups.price_overridden IS 'true: the price was set by a user with top_ups.override_price (checked by the application); the database then only requires > 0.';

CREATE TABLE account_movements (
    id                   BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    school_id            BIGINT  NOT NULL,
    account_id           BIGINT  NOT NULL,
    student_id           BIGINT  NOT NULL,          -- copy of accounts.student_id (composite FK)
    account_sequence     INTEGER NOT NULL,          -- 1, 2, 3... per account; set by the trigger
    movement_type        VARCHAR(20) NOT NULL,
    quantity_units       INTEGER NOT NULL,          -- signed: + in, - out
    currency_code        CHAR(3) NOT NULL,
    unit_price_minor     BIGINT  NOT NULL,          -- value of ONE meal at that moment
    total_amount_minor   BIGINT  GENERATED ALWAYS AS (quantity_units * unit_price_minor) STORED,
    balance_after_units  INTEGER NOT NULL,          -- balance after this movement; set by the trigger
    consumed_on          DATE,                      -- CONSUMPTION only: calendar day in the school's zone
    meal_price_id        BIGINT,
    top_up_id            BIGINT,
    reverses_movement_id BIGINT REFERENCES account_movements(id),
    idempotency_key      VARCHAR(100) NOT NULL,
    reason               TEXT,
    created_by           BIGINT REFERENCES users(id),
    created_at           TIMESTAMPTZ NOT NULL DEFAULT now(),
    FOREIGN KEY (school_id, student_id, account_id) REFERENCES accounts (school_id, student_id, id),
    FOREIGN KEY (school_id, meal_price_id)          REFERENCES meal_prices (school_id, id),
    FOREIGN KEY (school_id, top_up_id)              REFERENCES top_ups (school_id, id),
    FOREIGN KEY (school_id, currency_code)          REFERENCES schools (id, currency_code),
    UNIQUE (account_id, account_sequence),
    UNIQUE (school_id, idempotency_key),
    CONSTRAINT chk_account_movements_type CHECK (movement_type IN ('PURCHASE', 'CONSUMPTION', 'ADJUSTMENT', 'REVERSAL', 'REFUND')),
    CONSTRAINT chk_account_movements_balance_non_negative CHECK (balance_after_units >= 0),
    CONSTRAINT chk_account_movements_unit_price CHECK (unit_price_minor >= 0),
    CONSTRAINT chk_account_movements_sequence CHECK (account_sequence > 0),
    CONSTRAINT chk_account_movements_shape CHECK (
        CASE movement_type
            WHEN 'PURCHASE'    THEN quantity_units > 0 AND top_up_id IS NOT NULL
            WHEN 'CONSUMPTION' THEN quantity_units = -1 AND consumed_on IS NOT NULL AND meal_price_id IS NOT NULL
            WHEN 'ADJUSTMENT'  THEN quantity_units <> 0 AND reason IS NOT NULL
            WHEN 'REVERSAL'    THEN quantity_units <> 0 AND reverses_movement_id IS NOT NULL AND reason IS NOT NULL
            WHEN 'REFUND'      THEN quantity_units < 0 AND reason IS NOT NULL
        END),
    CONSTRAINT chk_account_movements_consumed_on_only_consumption CHECK ((movement_type = 'CONSUMPTION') = (consumed_on IS NOT NULL)),
    CONSTRAINT chk_account_movements_reverses_only_reversal CHECK ((movement_type = 'REVERSAL') = (reverses_movement_id IS NOT NULL)),
    CONSTRAINT chk_account_movements_top_up_only_purchase CHECK ((movement_type = 'PURCHASE') = (top_up_id IS NOT NULL))
);
-- Core business rule: at most one meal per student per day.
CREATE UNIQUE INDEX uq_account_movements_one_meal_per_day ON account_movements (student_id, consumed_on)
    WHERE movement_type = 'CONSUMPTION';
-- A top-up is credited once; a movement is reversed once.
CREATE UNIQUE INDEX uq_account_movements_one_purchase_per_top_up ON account_movements (top_up_id)
    WHERE movement_type = 'PURCHASE';
CREATE UNIQUE INDEX uq_account_movements_one_reversal ON account_movements (reverses_movement_id)
    WHERE reverses_movement_id IS NOT NULL;
CREATE INDEX idx_account_movements_school_created ON account_movements (school_id, created_at);
COMMENT ON TABLE account_movements IS 'IMMUTABLE (append-only) ledger. Rows are created ONLY by the fn_* money functions (comedor_app has no INSERT). Corrections are ADJUSTMENT or REVERSAL movements.';
COMMENT ON COLUMN account_movements.idempotency_key IS 'Generated by the client (POS, webhook). Repeating the key returns the already recorded movement.';

-- Before insert: lock the account, number the movement, compute the resulting balance and check a
-- PURCHASE against its top-up. Every insertion path (functions, owner console, another system) goes
-- through here, so the ledger's consistency never depends on the caller.
CREATE FUNCTION fn_account_movements_before_insert() RETURNS trigger
LANGUAGE plpgsql AS $$
DECLARE
    v_prev_sequence INTEGER;
    v_prev_balance  INTEGER;
    v_original      account_movements%ROWTYPE;
    v_top_up        top_ups%ROWTYPE;
BEGIN
    PERFORM 1 FROM accounts WHERE id = NEW.account_id FOR UPDATE;

    SELECT account_sequence, balance_after_units INTO v_prev_sequence, v_prev_balance
    FROM account_movements
    WHERE account_id = NEW.account_id
    ORDER BY account_sequence DESC
    LIMIT 1;

    NEW.account_sequence    := COALESCE(v_prev_sequence, 0) + 1;
    NEW.balance_after_units := COALESCE(v_prev_balance, 0) + NEW.quantity_units;
    NEW.created_at          := now();
    NEW.created_by          := COALESCE(NEW.created_by, fn_current_user_id());

    IF NEW.movement_type = 'PURCHASE' THEN
        SELECT * INTO v_top_up FROM top_ups WHERE id = NEW.top_up_id;
        IF v_top_up.status IS DISTINCT FROM 'APPROVED' THEN
            RAISE EXCEPTION USING ERRCODE = 'CE016', MESSAGE = 'TOP_UP_NOT_APPROVED',
                DETAIL = json_build_object('top_up_id', NEW.top_up_id, 'status', v_top_up.status)::text;
        END IF;
        IF v_top_up.school_id <> NEW.school_id OR v_top_up.account_id <> NEW.account_id
           OR v_top_up.quantity_units <> NEW.quantity_units OR v_top_up.unit_price_minor <> NEW.unit_price_minor
           OR v_top_up.currency_code <> NEW.currency_code THEN
            RAISE EXCEPTION USING ERRCODE = 'CE016', MESSAGE = 'TOP_UP_MISMATCH',
                DETAIL = json_build_object('top_up_id', NEW.top_up_id)::text;
        END IF;
    END IF;

    IF NEW.movement_type = 'REVERSAL' THEN
        SELECT * INTO v_original FROM account_movements WHERE id = NEW.reverses_movement_id;
        IF v_original.account_id IS DISTINCT FROM NEW.account_id THEN
            RAISE EXCEPTION USING ERRCODE = 'CE012', MESSAGE = 'REVERSAL_ACCOUNT_MISMATCH';
        END IF;
        IF v_original.movement_type = 'REVERSAL' THEN
            RAISE EXCEPTION USING ERRCODE = 'CE012', MESSAGE = 'REVERSAL_OF_REVERSAL';
        END IF;
        IF NEW.quantity_units <> -v_original.quantity_units THEN
            RAISE EXCEPTION USING ERRCODE = 'CE012', MESSAGE = 'REVERSAL_QUANTITY_MISMATCH',
                DETAIL = json_build_object('expected', -v_original.quantity_units)::text;
        END IF;
    END IF;

    IF NEW.balance_after_units < 0 THEN
        RAISE EXCEPTION USING ERRCODE = 'CE001', MESSAGE = 'INSUFFICIENT_BALANCE',
            DETAIL = json_build_object('balance', COALESCE(v_prev_balance, 0),
                                       'quantity', NEW.quantity_units)::text;
    END IF;

    RETURN NEW;
END $$;

-- ── Top-up state machine ──
--   INSERT: always PENDING; unit_price_minor = price in force today (school's zone) unless
--           price_overridden (then only > 0). Omitted price is filled in.
--   UPDATE: PENDING -> APPROVED | REJECTED | VOIDED; APPROVED -> VOIDED only if its PURCHASE was
--           reversed. Outside PENDING the money fields are locked.
CREATE FUNCTION fn_top_ups_state_machine() RETURNS trigger
LANGUAGE plpgsql SECURITY DEFINER SET search_path = public, pg_temp AS $$
DECLARE
    v_price   meal_prices;
    v_allowed BOOLEAN;
BEGIN
    IF TG_OP = 'INSERT' THEN
        IF NEW.status IS DISTINCT FROM 'PENDING' THEN
            RAISE EXCEPTION USING ERRCODE = 'CE017', MESSAGE = 'INVALID_TOP_UP_TRANSITION',
                DETAIL = json_build_object('from', NULL, 'to', NEW.status)::text;
        END IF;
        NEW.status_changed_at := now();
    ELSE
        IF NEW.school_id IS DISTINCT FROM OLD.school_id
           OR (OLD.status <> 'PENDING' AND (
                  NEW.account_id       IS DISTINCT FROM OLD.account_id
               OR NEW.quantity_units   IS DISTINCT FROM OLD.quantity_units
               OR NEW.unit_price_minor IS DISTINCT FROM OLD.unit_price_minor
               OR NEW.price_overridden IS DISTINCT FROM OLD.price_overridden
               OR NEW.currency_code    IS DISTINCT FROM OLD.currency_code
               OR NEW.channel          IS DISTINCT FROM OLD.channel)) THEN
            RAISE EXCEPTION USING ERRCODE = 'CE017', MESSAGE = 'TOP_UP_LOCKED',
                DETAIL = json_build_object('top_up_id', OLD.id, 'status', OLD.status)::text;
        END IF;

        IF NEW.status IS DISTINCT FROM OLD.status THEN
            v_allowed := (OLD.status = 'PENDING' AND NEW.status IN ('APPROVED', 'REJECTED', 'VOIDED'))
                      OR (OLD.status = 'APPROVED' AND NEW.status = 'VOIDED' AND EXISTS (
                              SELECT 1 FROM account_movements p
                              JOIN account_movements r ON r.reverses_movement_id = p.id
                              WHERE p.top_up_id = OLD.id AND p.movement_type = 'PURCHASE'));
            IF NOT v_allowed THEN
                RAISE EXCEPTION USING ERRCODE = 'CE017', MESSAGE = 'INVALID_TOP_UP_TRANSITION',
                    DETAIL = json_build_object('from', OLD.status, 'to', NEW.status)::text;
            END IF;
            NEW.status_changed_at := now();
        END IF;
    END IF;

    -- Price rule (on insert, or when a PENDING top-up's price fields change)
    IF TG_OP = 'INSERT' OR NEW.unit_price_minor IS DISTINCT FROM OLD.unit_price_minor
                        OR NEW.price_overridden IS DISTINCT FROM OLD.price_overridden THEN
        IF NOT NEW.price_overridden THEN
            v_price := fn_meal_price_on(NEW.school_id, fn_school_today(NEW.school_id));
            IF v_price.id IS NULL THEN
                RAISE EXCEPTION USING ERRCODE = 'CE004', MESSAGE = 'NO_ACTIVE_PRICE',
                    DETAIL = json_build_object('date', fn_school_today(NEW.school_id))::text;
            END IF;
            IF NEW.unit_price_minor IS NULL THEN
                NEW.unit_price_minor := v_price.price_minor;
            ELSIF NEW.unit_price_minor <> v_price.price_minor THEN
                RAISE EXCEPTION USING ERRCODE = 'CE018', MESSAGE = 'TOP_UP_PRICE_MISMATCH',
                    DETAIL = json_build_object('given', NEW.unit_price_minor, 'expected', v_price.price_minor)::text;
            END IF;
        END IF;
    END IF;

    RETURN NEW;
END $$;

-- Deferred (checked at COMMIT): an APPROVED top-up must have its PURCHASE. Approving by a plain
-- UPDATE (outside fn_approve_top_up) therefore cannot commit.
CREATE FUNCTION fn_top_ups_check_purchase() RETURNS trigger
LANGUAGE plpgsql SECURITY DEFINER SET search_path = public, pg_temp AS $$
BEGIN
    IF EXISTS (SELECT 1 FROM top_ups t WHERE t.id = NEW.id AND t.status = 'APPROVED')
       AND NOT EXISTS (SELECT 1 FROM account_movements
                       WHERE top_up_id = NEW.id AND movement_type = 'PURCHASE') THEN
        RAISE EXCEPTION USING ERRCODE = 'CE017', MESSAGE = 'TOP_UP_APPROVED_WITHOUT_PURCHASE',
            DETAIL = json_build_object('top_up_id', NEW.id)::text;
    END IF;
    RETURN NULL;
END $$;

-- ──────────────────────────────────────────────────────────────────
-- Payment gateways
-- ──────────────────────────────────────────────────────────────────

CREATE TABLE gateway_payments (
    id                     BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    school_id              BIGINT NOT NULL,
    top_up_id              BIGINT NOT NULL,
    gateway_code           VARCHAR(20)  NOT NULL,
    reference              VARCHAR(100) NOT NULL,     -- ours, sent to the gateway
    gateway_transaction_id VARCHAR(100),              -- assigned by the gateway
    currency_code          CHAR(3) NOT NULL,
    amount_minor           BIGINT  NOT NULL,
    status                 VARCHAR(20) NOT NULL DEFAULT 'PENDING',
    status_changed_at      TIMESTAMPTZ NOT NULL DEFAULT now(),
    last_gateway_response  JSONB,
    created_by             BIGINT REFERENCES users(id),
    updated_by             BIGINT REFERENCES users(id),
    created_at             TIMESTAMPTZ NOT NULL DEFAULT now(),
    updated_at             TIMESTAMPTZ NOT NULL DEFAULT now(),
    FOREIGN KEY (school_id, top_up_id)     REFERENCES top_ups (school_id, id),
    FOREIGN KEY (school_id, currency_code) REFERENCES schools (id, currency_code),
    UNIQUE (school_id, id),
    UNIQUE (gateway_code, reference),
    UNIQUE (top_up_id),
    CONSTRAINT chk_gateway_payments_gateway CHECK (gateway_code IN ('wompi')),
    CONSTRAINT chk_gateway_payments_status  CHECK (status IN ('PENDING', 'APPROVED', 'REJECTED', 'VOIDED', 'ERROR')),
    CONSTRAINT chk_gateway_payments_amount  CHECK (amount_minor > 0),
    -- Defence in depth for PaymentGateway::supportedCurrencies(): Wompi only processes COP.
    CONSTRAINT chk_gateway_payments_wompi_currency CHECK (gateway_code <> 'wompi' OR currency_code = 'COP')
);
CREATE UNIQUE INDEX uq_gateway_payments_transaction ON gateway_payments (gateway_code, gateway_transaction_id)
    WHERE gateway_transaction_id IS NOT NULL;

CREATE TABLE gateway_events (
    id                 BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    school_id          BIGINT NOT NULL REFERENCES schools(id),
    gateway_payment_id BIGINT,
    gateway_code       VARCHAR(20)  NOT NULL,
    event_id           VARCHAR(150) NOT NULL,   -- the gateway's event id, or sha256 of the body if it has none
    event_type         VARCHAR(100) NOT NULL,
    signature_valid    BOOLEAN NOT NULL,
    payload            JSONB   NOT NULL,
    received_at        TIMESTAMPTZ NOT NULL DEFAULT now(),
    processed_at       TIMESTAMPTZ,
    processing_error   TEXT,
    FOREIGN KEY (school_id, gateway_payment_id) REFERENCES gateway_payments (school_id, id),
    UNIQUE (gateway_code, event_id),            -- idempotency: the same event is stored once
    CONSTRAINT chk_gateway_events_gateway CHECK (gateway_code IN ('wompi')),
    CONSTRAINT chk_gateway_events_processed_requires_signature CHECK (processed_at IS NULL OR signature_valid)
);
COMMENT ON TABLE gateway_events IS 'Log of received webhooks. Only processed_at, processing_error and gateway_payment_id change after insert.';

-- Does the school already have money records? SECURITY DEFINER so the answer does not depend on
-- the caller's RLS context.
CREATE FUNCTION fn_school_has_money_records(p_school_id BIGINT) RETURNS boolean
LANGUAGE sql STABLE SECURITY DEFINER SET search_path = public, pg_temp AS $$
    SELECT EXISTS (SELECT 1 FROM account_movements WHERE school_id = p_school_id)
        OR EXISTS (SELECT 1 FROM top_ups          WHERE school_id = p_school_id)
        OR EXISTS (SELECT 1 FROM gateway_payments WHERE school_id = p_school_id)
        OR EXISTS (SELECT 1 FROM meal_prices      WHERE school_id = p_school_id)
$$;

-- Webhooks arrive without a school. This function (SECURITY DEFINER, sees every school) tells which
-- school a payment reference belongs to, and nothing else; the webhook then sets app.school_id and
-- works under RLS like any other request.
CREATE FUNCTION fn_gateway_payment_school(p_gateway_code VARCHAR, p_reference VARCHAR) RETURNS bigint
LANGUAGE sql STABLE SECURITY DEFINER SET search_path = public, pg_temp AS $$
    SELECT school_id FROM gateway_payments WHERE gateway_code = p_gateway_code AND reference = p_reference
$$;

-- ──────────────────────────────────────────────────────────────────
-- Global audit trail (append-only)
-- ──────────────────────────────────────────────────────────────────

CREATE TABLE audit_log (
    id          BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    school_id   BIGINT REFERENCES schools(id),    -- NULL for global tables (users, roles, catalogs)
    user_id     BIGINT REFERENCES users(id),
    user_login  VARCHAR(190),
    action      VARCHAR(10) NOT NULL,
    table_name  VARCHAR(63) NOT NULL,
    record_id   VARCHAR(64) NOT NULL,             -- text: some catalogs have natural keys (currencies.code)
    old_values  JSONB,
    new_values  JSONB,
    ip_address  INET,
    user_agent  TEXT,
    created_at  TIMESTAMPTZ NOT NULL DEFAULT now(),
    CONSTRAINT chk_audit_log_action CHECK (action IN ('INSERT', 'UPDATE', 'DELETE'))
);
CREATE INDEX idx_audit_log_table_record ON audit_log (table_name, record_id);
CREATE INDEX idx_audit_log_school_created ON audit_log (school_id, created_at);

-- Who made the change comes from session variables Laravel sets per request:
-- app.user_id, app.user_login, app.ip_address, app.user_agent. SECURITY DEFINER so it can write
-- to audit_log even for global tables (school_id NULL) and although comedor_app has no INSERT on it.
CREATE FUNCTION fn_audit_log() RETURNS trigger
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

-- ──────────────────────────────────────────────────────────────────
-- Balances (view)
-- ──────────────────────────────────────────────────────────────────

-- security_invoker: the view honours the RLS of whoever queries it (without it, the view would run
-- as its owner and see every school).
CREATE VIEW v_account_balances WITH (security_invoker = true) AS
SELECT a.school_id,
       a.id         AS account_id,
       a.student_id,
       COALESCE(last.balance_after_units, 0) AS balance_units,
       COALESCE(last.balance_after_units, 0) <= s.low_balance_threshold_units AS is_low_balance,
       last.created_at AS last_movement_at
FROM accounts a
JOIN schools s ON s.id = a.school_id
LEFT JOIN LATERAL (
    SELECT m.balance_after_units, m.created_at
    FROM account_movements m
    WHERE m.account_id = a.id
    ORDER BY m.account_sequence DESC
    LIMIT 1
) last ON true;

-- ──────────────────────────────────────────────────────────────────
-- Money functions: the ONLY way the application creates movements.
--
-- All are SECURITY DEFINER (they run as comedor_owner, which bypasses RLS), so every one of them:
--   * requires a school context (NO_SCHOOL_CONTEXT) and a user context (NO_USER_CONTEXT);
--   * filters EXPLICITLY by fn_current_school_id() in every query;
--   * records app.user_id as created_by (there is no user parameter to spoof).
-- Authorization (movements.adjust, movements.reverse, top_ups.approve...) is checked by the
-- application before calling them.
-- Each returns (movement_id, balance_after_units, was_duplicate): repeating the idempotency key
-- returns the original movement with was_duplicate = true.
-- ──────────────────────────────────────────────────────────────────

-- Locks and returns the active account of an active student of the given school.
CREATE FUNCTION fn_lock_student_account(p_school_id BIGINT, p_student_id BIGINT) RETURNS accounts
LANGUAGE plpgsql SECURITY DEFINER SET search_path = public, pg_temp AS $$
DECLARE
    v_account accounts;
BEGIN
    SELECT a.* INTO v_account
    FROM accounts a
    JOIN students st ON st.id = a.student_id
    WHERE a.student_id = p_student_id
      AND a.school_id  = p_school_id
      AND st.school_id = p_school_id
      AND a.active AND st.active AND st.deleted_at IS NULL
    FOR UPDATE OF a;
    IF NOT FOUND THEN
        RAISE EXCEPTION USING ERRCODE = 'CE003', MESSAGE = 'STUDENT_ACCOUNT_NOT_FOUND',
            DETAIL = json_build_object('student_id', p_student_id)::text;
    END IF;
    RETURN v_account;
END $$;

-- Records a student's meal.
--   p_consumed_at: when the meal happened. It must be within [now() - 12 hours, now() + 2 minutes]
--   (CONSUMED_AT_OUT_OF_RANGE). Phase 4 (offline POS) will widen this with an explicit
--   synchronisation mechanism, not by relaxing this check.
CREATE FUNCTION fn_register_meal_consumption(
    p_student_id      BIGINT,
    p_idempotency_key VARCHAR,
    p_consumed_at     TIMESTAMPTZ DEFAULT now()
) RETURNS TABLE (movement_id BIGINT, balance_after_units INTEGER, was_duplicate BOOLEAN)
LANGUAGE plpgsql SECURITY DEFINER SET search_path = public, pg_temp AS $$
DECLARE
    v_school_id   BIGINT := fn_require_school_id();
    v_user_id     BIGINT := fn_require_user_id();
    v_account     accounts;
    v_timezone    VARCHAR;
    v_consumed_on DATE;
    v_balance     INTEGER;
    v_price       meal_prices;
    v_existing    account_movements;
BEGIN
    PERFORM fn_check_idempotency_key(p_idempotency_key);
    IF p_consumed_at IS NULL
       OR p_consumed_at > now() + interval '2 minutes'
       OR p_consumed_at < now() - interval '12 hours' THEN
        RAISE EXCEPTION USING ERRCODE = 'CE019', MESSAGE = 'CONSUMED_AT_OUT_OF_RANGE',
            DETAIL = json_build_object('consumed_at', p_consumed_at, 'now', now())::text;
    END IF;

    -- 1. Lock the account: two tills scanning the same student are served one after the other.
    v_account := fn_lock_student_account(v_school_id, p_student_id);

    -- 2. Idempotency (after the lock, so a concurrent retry sees the first attempt).
    SELECT * INTO v_existing FROM account_movements m
    WHERE m.school_id = v_school_id AND m.idempotency_key = p_idempotency_key;
    IF FOUND THEN
        IF v_existing.movement_type <> 'CONSUMPTION' OR v_existing.student_id <> p_student_id THEN
            RAISE EXCEPTION USING ERRCODE = 'CE005', MESSAGE = 'IDEMPOTENCY_KEY_REUSED';
        END IF;
        RETURN QUERY SELECT v_existing.id, v_existing.balance_after_units, true;
        RETURN;
    END IF;

    -- 3. Calendar day in the school's time zone.
    SELECT timezone INTO v_timezone FROM schools WHERE id = v_school_id;
    v_consumed_on := (p_consumed_at AT TIME ZONE v_timezone)::date;

    -- 4. One meal per day (the unique index is the final guarantee; this gives a clear code).
    IF EXISTS (SELECT 1 FROM account_movements m
               WHERE m.school_id = v_school_id AND m.student_id = p_student_id
                 AND m.consumed_on = v_consumed_on AND m.movement_type = 'CONSUMPTION') THEN
        RAISE EXCEPTION USING ERRCODE = 'CE002', MESSAGE = 'ALREADY_CONSUMED_TODAY',
            DETAIL = json_build_object('date', v_consumed_on)::text;
    END IF;

    -- 5. Balance > 0.
    SELECT m.balance_after_units INTO v_balance FROM account_movements m
    WHERE m.account_id = v_account.id ORDER BY m.account_sequence DESC LIMIT 1;
    IF COALESCE(v_balance, 0) <= 0 THEN
        RAISE EXCEPTION USING ERRCODE = 'CE001', MESSAGE = 'INSUFFICIENT_BALANCE',
            DETAIL = json_build_object('balance', COALESCE(v_balance, 0), 'quantity', -1)::text;
    END IF;

    -- 6. Price in force that day (money value of the consumed unit, for reporting).
    v_price := fn_meal_price_on(v_school_id, v_consumed_on);
    IF v_price.id IS NULL THEN
        RAISE EXCEPTION USING ERRCODE = 'CE004', MESSAGE = 'NO_ACTIVE_PRICE',
            DETAIL = json_build_object('date', v_consumed_on)::text;
    END IF;

    -- 7. Insert. The trigger numbers it and computes balance_after_units.
    RETURN QUERY
    INSERT INTO account_movements AS m (school_id, account_id, student_id, movement_type, quantity_units,
                                        currency_code, unit_price_minor, balance_after_units, account_sequence,
                                        consumed_on, meal_price_id, idempotency_key, created_by)
    VALUES (v_school_id, v_account.id, p_student_id, 'CONSUMPTION', -1,
            v_price.currency_code, v_price.price_minor, 0, 0,
            v_consumed_on, v_price.id, p_idempotency_key, v_user_id)
    RETURNING m.id, m.balance_after_units, false;
END $$;

-- Approves a PENDING top-up and credits it (PURCHASE) in the same transaction.
-- Idempotent: the same key, or approving an already APPROVED top-up, returns its PURCHASE.
CREATE FUNCTION fn_approve_top_up(p_top_up_id BIGINT, p_idempotency_key VARCHAR)
RETURNS TABLE (movement_id BIGINT, balance_after_units INTEGER, was_duplicate BOOLEAN)
LANGUAGE plpgsql SECURITY DEFINER SET search_path = public, pg_temp AS $$
DECLARE
    v_school_id BIGINT := fn_require_school_id();
    v_user_id   BIGINT := fn_require_user_id();
    v_top_up    top_ups;
    v_student   BIGINT;
    v_existing  account_movements;
BEGIN
    PERFORM fn_check_idempotency_key(p_idempotency_key);

    SELECT * INTO v_top_up FROM top_ups WHERE id = p_top_up_id AND school_id = v_school_id FOR UPDATE;
    IF NOT FOUND THEN
        RAISE EXCEPTION USING ERRCODE = 'CE003', MESSAGE = 'TOP_UP_NOT_FOUND',
            DETAIL = json_build_object('top_up_id', p_top_up_id)::text;
    END IF;

    SELECT * INTO v_existing FROM account_movements m
    WHERE m.school_id = v_school_id AND m.idempotency_key = p_idempotency_key;
    IF FOUND AND (v_existing.movement_type <> 'PURCHASE' OR v_existing.top_up_id IS DISTINCT FROM p_top_up_id) THEN
        RAISE EXCEPTION USING ERRCODE = 'CE005', MESSAGE = 'IDEMPOTENCY_KEY_REUSED';
    END IF;

    IF v_top_up.status = 'APPROVED' THEN
        SELECT * INTO v_existing FROM account_movements m
        WHERE m.school_id = v_school_id AND m.top_up_id = p_top_up_id AND m.movement_type = 'PURCHASE';
        RETURN QUERY SELECT v_existing.id, v_existing.balance_after_units, true;
        RETURN;
    END IF;
    IF v_top_up.status <> 'PENDING' THEN
        RAISE EXCEPTION USING ERRCODE = 'CE017', MESSAGE = 'INVALID_TOP_UP_TRANSITION',
            DETAIL = json_build_object('from', v_top_up.status, 'to', 'APPROVED')::text;
    END IF;

    UPDATE top_ups SET status = 'APPROVED', updated_by = v_user_id WHERE id = p_top_up_id AND school_id = v_school_id;
    SELECT student_id INTO v_student FROM accounts WHERE id = v_top_up.account_id AND school_id = v_school_id;

    RETURN QUERY
    INSERT INTO account_movements AS m (school_id, account_id, student_id, movement_type, quantity_units,
                                        currency_code, unit_price_minor, balance_after_units, account_sequence,
                                        top_up_id, idempotency_key, created_by)
    VALUES (v_school_id, v_top_up.account_id, v_student, 'PURCHASE', v_top_up.quantity_units,
            v_top_up.currency_code, v_top_up.unit_price_minor, 0, 0,
            p_top_up_id, p_idempotency_key, v_user_id)
    RETURNING m.id, m.balance_after_units, false;
END $$;

-- Reverses a movement (meal charged by mistake, duplicated purchase...).
-- A reversed consumption STILL occupies its day: ARCHITECTURE §4.
CREATE FUNCTION fn_reverse_movement(p_movement_id BIGINT, p_reason TEXT, p_idempotency_key VARCHAR)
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

-- Shared body of fn_adjust_balance and fn_refund (internal; not granted to the application).
CREATE FUNCTION fn_record_manual_movement(
    p_type VARCHAR, p_student_id BIGINT, p_quantity INTEGER, p_reason TEXT, p_idempotency_key VARCHAR
) RETURNS TABLE (movement_id BIGINT, balance_after_units INTEGER, was_duplicate BOOLEAN)
LANGUAGE plpgsql SECURITY DEFINER SET search_path = public, pg_temp AS $$
DECLARE
    v_school_id BIGINT := fn_require_school_id();
    v_user_id   BIGINT := fn_require_user_id();
    v_account   accounts;
    v_existing  account_movements;
    v_price     BIGINT;
    v_currency  CHAR(3);
BEGIN
    PERFORM fn_check_idempotency_key(p_idempotency_key);
    PERFORM fn_check_reason(p_reason);
    v_account := fn_lock_student_account(v_school_id, p_student_id);

    SELECT * INTO v_existing FROM account_movements m
    WHERE m.school_id = v_school_id AND m.idempotency_key = p_idempotency_key;
    IF FOUND THEN
        IF v_existing.movement_type <> p_type OR v_existing.student_id <> p_student_id
           OR v_existing.quantity_units <> p_quantity THEN
            RAISE EXCEPTION USING ERRCODE = 'CE005', MESSAGE = 'IDEMPOTENCY_KEY_REUSED';
        END IF;
        RETURN QUERY SELECT v_existing.id, v_existing.balance_after_units, true;
        RETURN;
    END IF;

    -- Value of one meal: a REFUND pays back what the guardian last paid (latest PURCHASE);
    -- otherwise (and as fallback) the price in force today.
    IF p_type = 'REFUND' THEN
        SELECT m.unit_price_minor, m.currency_code INTO v_price, v_currency FROM account_movements m
        WHERE m.account_id = v_account.id AND m.movement_type = 'PURCHASE'
        ORDER BY m.account_sequence DESC LIMIT 1;
    END IF;
    IF v_price IS NULL THEN
        SELECT p.price_minor, p.currency_code INTO v_price, v_currency
        FROM fn_meal_price_on(v_school_id, fn_school_today(v_school_id)) p;
        IF v_price IS NULL THEN
            RAISE EXCEPTION USING ERRCODE = 'CE004', MESSAGE = 'NO_ACTIVE_PRICE',
                DETAIL = json_build_object('date', fn_school_today(v_school_id))::text;
        END IF;
    END IF;

    RETURN QUERY
    INSERT INTO account_movements AS m (school_id, account_id, student_id, movement_type, quantity_units,
                                        currency_code, unit_price_minor, balance_after_units, account_sequence,
                                        idempotency_key, reason, created_by)
    VALUES (v_school_id, v_account.id, p_student_id, p_type, p_quantity,
            v_currency, v_price, 0, 0, p_idempotency_key, p_reason, v_user_id)
    RETURNING m.id, m.balance_after_units, false;
END $$;

-- Corrects a balance by p_quantity meals (positive or negative, never 0). Permission: movements.adjust.
CREATE FUNCTION fn_adjust_balance(p_student_id BIGINT, p_quantity INTEGER, p_reason TEXT, p_idempotency_key VARCHAR)
RETURNS TABLE (movement_id BIGINT, balance_after_units INTEGER, was_duplicate BOOLEAN)
LANGUAGE plpgsql SECURITY DEFINER SET search_path = public, pg_temp AS $$
BEGIN
    IF p_quantity IS NULL OR p_quantity = 0 THEN
        RAISE EXCEPTION USING ERRCODE = 'CE020', MESSAGE = 'INVALID_QUANTITY',
            DETAIL = json_build_object('quantity', p_quantity)::text;
    END IF;
    RETURN QUERY SELECT * FROM fn_record_manual_movement('ADJUSTMENT', p_student_id, p_quantity, p_reason, p_idempotency_key);
END $$;

-- Pays back p_quantity (> 0) meals in money to the guardian. Permission: movements.adjust (ARCHITECTURE §3).
CREATE FUNCTION fn_refund(p_student_id BIGINT, p_quantity INTEGER, p_reason TEXT, p_idempotency_key VARCHAR)
RETURNS TABLE (movement_id BIGINT, balance_after_units INTEGER, was_duplicate BOOLEAN)
LANGUAGE plpgsql SECURITY DEFINER SET search_path = public, pg_temp AS $$
BEGIN
    IF p_quantity IS NULL OR p_quantity <= 0 THEN
        RAISE EXCEPTION USING ERRCODE = 'CE020', MESSAGE = 'INVALID_QUANTITY',
            DETAIL = json_build_object('quantity', p_quantity)::text;
    END IF;
    RETURN QUERY SELECT * FROM fn_record_manual_movement('REFUND', p_student_id, -p_quantity, p_reason, p_idempotency_key);
END $$;

-- ──────────────────────────────────────────────────────────────────
-- Laravel internal tables (Laravel has no migrations of its own: they are created here)
-- They follow the shape Laravel expects, not the business conventions.
-- ──────────────────────────────────────────────────────────────────

CREATE TABLE password_reset_tokens (
    email      VARCHAR(255) PRIMARY KEY,
    token      VARCHAR(255) NOT NULL,
    created_at TIMESTAMPTZ
);

CREATE TABLE sessions (
    id            VARCHAR(255) PRIMARY KEY,
    user_id       BIGINT,
    ip_address    VARCHAR(45),
    user_agent    TEXT,
    payload       TEXT NOT NULL,
    last_activity INTEGER NOT NULL
);
CREATE INDEX idx_sessions_user_id ON sessions (user_id);
CREATE INDEX idx_sessions_last_activity ON sessions (last_activity);

CREATE TABLE cache (
    key        VARCHAR(255) PRIMARY KEY,
    value      TEXT NOT NULL,
    expiration BIGINT NOT NULL
);
CREATE INDEX idx_cache_expiration ON cache (expiration);

CREATE TABLE cache_locks (
    key        VARCHAR(255) PRIMARY KEY,
    owner      VARCHAR(255) NOT NULL,
    expiration BIGINT NOT NULL
);
CREATE INDEX idx_cache_locks_expiration ON cache_locks (expiration);

CREATE TABLE jobs (
    id           BIGINT GENERATED BY DEFAULT AS IDENTITY PRIMARY KEY,
    queue        VARCHAR(255) NOT NULL,
    payload      TEXT NOT NULL,
    attempts     SMALLINT NOT NULL,
    reserved_at  INTEGER,
    available_at INTEGER NOT NULL,
    created_at   INTEGER NOT NULL
);
CREATE INDEX idx_jobs_queue ON jobs (queue);

CREATE TABLE job_batches (
    id             VARCHAR(255) PRIMARY KEY,
    name           VARCHAR(255) NOT NULL,
    total_jobs     INTEGER NOT NULL,
    pending_jobs   INTEGER NOT NULL,
    failed_jobs    INTEGER NOT NULL,
    failed_job_ids TEXT NOT NULL,
    options        TEXT,
    cancelled_at   INTEGER,
    created_at     INTEGER NOT NULL,
    finished_at    INTEGER
);

CREATE TABLE failed_jobs (
    id         BIGINT GENERATED BY DEFAULT AS IDENTITY PRIMARY KEY,
    uuid       VARCHAR(255) NOT NULL UNIQUE,
    connection TEXT NOT NULL,
    queue      TEXT NOT NULL,
    payload    TEXT NOT NULL,
    exception  TEXT NOT NULL,
    failed_at  TIMESTAMPTZ NOT NULL DEFAULT now()
);
CREATE INDEX idx_failed_jobs_connection_queue_failed ON failed_jobs (connection, queue, failed_at);

-- ──────────────────────────────────────────────────────────────────
-- Triggers
-- ──────────────────────────────────────────────────────────────────

-- updated_at on every table that has it.
DO $$
DECLARE t TEXT;
BEGIN
    FOREACH t IN ARRAY ARRAY['users', 'roles', 'permissions', 'role_permissions', 'currencies', 'document_types',
                             'schools', 'user_roles', 'students', 'guardians', 'student_guardians',
                             'student_qr_tokens', 'meal_prices', 'accounts', 'top_ups', 'gateway_payments'] LOOP
        EXECUTE format('CREATE TRIGGER trg_%1$s_upd BEFORE UPDATE ON %1$I FOR EACH ROW EXECUTE FUNCTION fn_set_updated_at()', t);
    END LOOP;
END $$;

-- Audit by trigger: explicit decision per table.
--   Audited: identity and permissions, reference catalogs, schools, students/guardians data, tokens,
--   prices, top-ups and payments (everything mutable that affects money or access).
--   Not audited: account_movements and audit_log (immutable already: they are their own log),
--   gateway_events (webhook log) and Laravel's internal tables.
DO $$
DECLARE t TEXT;
BEGIN
    FOREACH t IN ARRAY ARRAY['users', 'roles', 'permissions', 'role_permissions', 'currencies', 'document_types',
                             'schools', 'user_roles', 'students', 'guardians', 'student_guardians',
                             'student_qr_tokens', 'meal_prices', 'accounts', 'top_ups', 'gateway_payments'] LOOP
        EXECUTE format('CREATE TRIGGER trg_audit_%1$s AFTER INSERT OR UPDATE OR DELETE ON %1$I FOR EACH ROW EXECUTE FUNCTION fn_audit_log()', t);
    END LOOP;
END $$;

-- Currency of every money row = currency of its school.
DO $$
DECLARE t TEXT;
BEGIN
    FOREACH t IN ARRAY ARRAY['meal_prices', 'top_ups', 'account_movements', 'gateway_payments'] LOOP
        EXECUTE format('CREATE TRIGGER trg_%1$s_currency BEFORE INSERT OR UPDATE OF currency_code, school_id ON %1$I FOR EACH ROW EXECUTE FUNCTION fn_check_school_currency()', t);
    END LOOP;
END $$;

CREATE TRIGGER trg_schools_validate BEFORE INSERT OR UPDATE OF timezone, currency_code ON schools
    FOR EACH ROW EXECUTE FUNCTION fn_schools_validate();
CREATE TRIGGER trg_students_create_account AFTER INSERT ON students
    FOR EACH ROW EXECUTE FUNCTION fn_students_create_account();
CREATE TRIGGER trg_top_ups_state_machine BEFORE INSERT OR UPDATE ON top_ups
    FOR EACH ROW EXECUTE FUNCTION fn_top_ups_state_machine();
CREATE CONSTRAINT TRIGGER trg_top_ups_approved_has_purchase AFTER INSERT OR UPDATE OF status ON top_ups
    DEFERRABLE INITIALLY DEFERRED FOR EACH ROW EXECUTE FUNCTION fn_top_ups_check_purchase();
CREATE TRIGGER trg_account_movements_before_insert BEFORE INSERT ON account_movements
    FOR EACH ROW EXECUTE FUNCTION fn_account_movements_before_insert();
CREATE TRIGGER trg_account_movements_append_only BEFORE UPDATE OR DELETE ON account_movements
    FOR EACH ROW EXECUTE FUNCTION fn_append_only();
CREATE TRIGGER trg_account_movements_no_truncate BEFORE TRUNCATE ON account_movements
    FOR EACH STATEMENT EXECUTE FUNCTION fn_append_only();
CREATE TRIGGER trg_audit_log_append_only BEFORE UPDATE OR DELETE ON audit_log
    FOR EACH ROW EXECUTE FUNCTION fn_append_only();
CREATE TRIGGER trg_audit_log_no_truncate BEFORE TRUNCATE ON audit_log
    FOR EACH STATEMENT EXECUTE FUNCTION fn_append_only();
CREATE TRIGGER trg_student_qr_tokens_immutable BEFORE UPDATE ON student_qr_tokens
    FOR EACH ROW EXECUTE FUNCTION fn_student_qr_tokens_immutable();

-- ──────────────────────────────────────────────────────────────────
-- Row Level Security
-- ──────────────────────────────────────────────────────────────────

-- Business tables: isolation per school.
DO $$
DECLARE t TEXT;
BEGIN
    FOREACH t IN ARRAY ARRAY['students', 'guardians', 'student_guardians', 'student_qr_tokens', 'meal_prices',
                             'accounts', 'account_movements', 'top_ups', 'gateway_payments', 'gateway_events',
                             'audit_log'] LOOP
        EXECUTE format('ALTER TABLE %I ENABLE ROW LEVEL SECURITY', t);
        EXECUTE format('ALTER TABLE %I FORCE ROW LEVEL SECURITY', t);
        EXECUTE format('CREATE POLICY pol_%1$s_school_isolation ON %1$I
                            USING (school_id = fn_current_school_id())
                            WITH CHECK (school_id = fn_current_school_id())', t);
    END LOOP;
END $$;

-- Identity tables.
ALTER TABLE users      ENABLE ROW LEVEL SECURITY;
ALTER TABLE users      FORCE  ROW LEVEL SECURITY;
ALTER TABLE user_roles ENABLE ROW LEVEL SECURITY;
ALTER TABLE user_roles FORCE  ROW LEVEL SECURITY;
ALTER TABLE schools    ENABLE ROW LEVEL SECURITY;
ALTER TABLE schools    FORCE  ROW LEVEL SECURITY;

-- users: myself, users I created (so I can give them their first role), or users holding an active
-- role in the current school. Login/reset use fn_auth_find_user_by_email instead (no context yet).
CREATE POLICY pol_users_visible ON users
    USING (id = fn_current_user_id() OR created_by = fn_current_user_id() OR fn_user_in_current_school(id))
    WITH CHECK (id = fn_current_user_id() OR created_by = fn_current_user_id() OR fn_user_in_current_school(id));

-- user_roles: roles in the current school, or my own (platform roles are only visible to their user).
-- Writes only within the current school: platform roles are granted by a database administrator.
CREATE POLICY pol_user_roles_select ON user_roles FOR SELECT
    USING (school_id = fn_current_school_id() OR user_id = fn_current_user_id());
CREATE POLICY pol_user_roles_insert ON user_roles FOR INSERT
    WITH CHECK (school_id = fn_current_school_id());
CREATE POLICY pol_user_roles_update ON user_roles FOR UPDATE
    USING (school_id = fn_current_school_id()) WITH CHECK (school_id = fn_current_school_id());

-- schools: read the current school and every school where I hold a role (platform admins: all, to
-- choose one); write only the current school. Only platform admins create schools.
CREATE POLICY pol_schools_select ON schools FOR SELECT
    USING (id = fn_current_school_id() OR fn_current_user_has_school_role(id) OR fn_current_user_is_platform_admin());
CREATE POLICY pol_schools_insert ON schools FOR INSERT
    WITH CHECK (fn_current_user_is_platform_admin());
CREATE POLICY pol_schools_update ON schools FOR UPDATE
    USING (id = fn_current_school_id()) WITH CHECK (id = fn_current_school_id());

-- ──────────────────────────────────────────────────────────────────
-- Privileges of the application role (comedor_app). No DELETE on business tables: things are
-- deactivated. NO INSERT on account_movements or accounts: movements only through the money
-- functions, accounts only through the students trigger. Audit: read only.
-- ──────────────────────────────────────────────────────────────────

REVOKE ALL ON ALL TABLES IN SCHEMA public FROM PUBLIC;
REVOKE ALL ON ALL FUNCTIONS IN SCHEMA public FROM PUBLIC;

GRANT SELECT, INSERT, UPDATE ON users, roles, permissions, currencies, document_types, schools, user_roles,
      students, guardians, student_guardians, student_qr_tokens, meal_prices,
      top_ups, gateway_payments TO comedor_app;
GRANT SELECT ON accounts TO comedor_app;
GRANT UPDATE (active, updated_at, updated_by) ON accounts TO comedor_app;
GRANT SELECT, INSERT, DELETE ON role_permissions TO comedor_app;
GRANT UPDATE (updated_at, updated_by) ON role_permissions TO comedor_app;
GRANT SELECT ON account_movements TO comedor_app;
GRANT SELECT, INSERT ON gateway_events TO comedor_app;
GRANT UPDATE (processed_at, processing_error, gateway_payment_id) ON gateway_events TO comedor_app;
GRANT SELECT ON audit_log, v_account_balances TO comedor_app;
GRANT SELECT, INSERT, UPDATE, DELETE ON password_reset_tokens, sessions, cache, cache_locks,
      jobs, job_batches, failed_jobs TO comedor_app;

GRANT EXECUTE ON FUNCTION
      -- context and identity (also used inside RLS policies)
      fn_current_school_id(), fn_current_user_id(),
      fn_user_in_current_school(BIGINT), fn_current_user_has_school_role(BIGINT),
      fn_current_user_is_platform_admin(), fn_auth_find_user_by_email(TEXT),
      -- money
      fn_register_meal_consumption(BIGINT, VARCHAR, TIMESTAMPTZ),
      fn_approve_top_up(BIGINT, VARCHAR),
      fn_reverse_movement(BIGINT, TEXT, VARCHAR),
      fn_adjust_balance(BIGINT, INTEGER, TEXT, VARCHAR),
      fn_refund(BIGINT, INTEGER, TEXT, VARCHAR),
      -- lookups
      fn_resolve_qr_token(TEXT), fn_gateway_payment_school(VARCHAR, VARCHAR), fn_school_has_money_records(BIGINT)
      TO comedor_app;
-- Not granted (internal, only called by the SECURITY DEFINER functions as owner):
-- fn_lock_student_account, fn_record_manual_movement, fn_meal_price_on, fn_school_today,
-- fn_require_school_id, fn_require_user_id, fn_check_idempotency_key, fn_check_reason.

-- ──────────────────────────────────────────────────────────────────
-- Reference data
-- ──────────────────────────────────────────────────────────────────

-- ISO 4217 (minor_unit = ISO exponent). display_decimals: COP is shown without decimals
-- although ISO defines 2; CLP has no minor unit at all.
INSERT INTO currencies (code, numeric_code, minor_unit, display_decimals, symbol, name, display_order) VALUES
    ('COP', '170', 2, 0, '$',   'Colombian peso',     1),
    ('USD', '840', 2, 2, 'US$', 'US dollar',          2),
    ('EUR', '978', 2, 2, '€',   'Euro',               3),
    ('MXN', '484', 2, 2, '$',   'Mexican peso',       4),
    ('PEN', '604', 2, 2, 'S/',  'Peruvian sol',       5),
    ('CLP', '152', 0, 0, '$',   'Chilean peso',       6),
    ('ARS', '032', 2, 2, '$',   'Argentine peso',     7),
    ('BRL', '986', 2, 2, 'R$',  'Brazilian real',     8),
    ('GTQ', '320', 2, 2, 'Q',   'Guatemalan quetzal', 9),
    ('CRC', '188', 2, 2, '₡',   'Costa Rican colón', 10);

-- Colombia (official names; the UI may translate them through lang files).
INSERT INTO document_types (country_code, code, name, display_order) VALUES
    ('CO', 'CC',  'Cédula de ciudadanía',          1),
    ('CO', 'TI',  'Tarjeta de identidad',          2),
    ('CO', 'RC',  'Registro civil de nacimiento',  3),
    ('CO', 'CE',  'Cédula de extranjería',         4),
    ('CO', 'PA',  'Pasaporte',                     5),
    ('CO', 'NIT', 'Número de identificación tributaria', 6);

-- Base roles and permissions (code asks for permissions, never for roles).
INSERT INTO roles (code, name, is_platform, display_order, description) VALUES
    ('platform_admin', 'Platform administrator', true,  1, 'Passes every permission (Gate::before). The only role check in the code. Works inside one school at a time by setting its context.'),
    ('school_admin',   'School administrator',   false, 2, 'Configures the school: students, prices, users, reports, regional settings.'),
    ('cashier',        'Cashier',                false, 3, 'Runs the POS: records meals and cash top-ups.'),
    ('guardian',       'Guardian',               false, 4, 'Portal: sees balance and movements of their students, tops up online.');

INSERT INTO permissions (code, name, module, display_order) VALUES
    ('pos.access',             'Use the point of sale',             'pos',              1),
    ('pos.register_meal',      'Record a meal',                     'pos',              2),
    ('top_ups.cash',           'Record a cash top-up',              'top_ups',          3),
    ('top_ups.view',           'View top-ups',                      'top_ups',          4),
    ('top_ups.approve',        'Approve top-ups (credits the meals)', 'top_ups',        5),
    ('top_ups.override_price', 'Set a top-up price different from the current meal price', 'top_ups', 6),
    ('movements.reverse',      'Reverse movements',                 'movements',        7),
    ('movements.adjust',       'Record balance adjustments and refunds', 'movements',   8),
    ('students.view',          'View students',                     'students',         9),
    ('students.manage',        'Create and edit students and guardians', 'students',   10),
    ('qr_tokens.manage',       'Issue and revoke QR codes',         'qr_tokens',       11),
    ('prices.manage',          'Manage meal prices',                'prices',          12),
    ('reports.view',           'View reports',                      'reports',         13),
    ('users.manage',           'Manage school users',               'users',           14),
    ('schools.manage',         'Configure the school',              'schools',         15),
    ('settings.regional',      'Edit regional settings (country, currency, language, time zone)', 'settings', 16),
    ('guardian_portal.access', 'Use the guardian portal',           'guardian_portal', 17);

INSERT INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p ON (
       (r.code = 'school_admin' AND p.code <> 'guardian_portal.access')
    OR (r.code = 'cashier'  AND p.code IN ('pos.access', 'pos.register_meal', 'top_ups.cash', 'top_ups.view',
                                           'top_ups.approve', 'students.view'))
    OR (r.code = 'guardian' AND p.code = 'guardian_portal.access'));


-- migrate:down
-- The reverse destroys evidence: it refuses if there are movements or payments.
DO $$
BEGIN
    IF EXISTS (SELECT 1 FROM account_movements) OR EXISTS (SELECT 1 FROM gateway_payments) THEN
        RAISE EXCEPTION USING ERRCODE = 'CE010', MESSAGE = 'ROLLBACK_REFUSED_MONEY_RECORDS_EXIST',
            HINT = 'Back up and empty those tables manually (as superuser) if you really want to undo this migration.';
    END IF;
END $$;

DROP FUNCTION fn_refund(BIGINT, INTEGER, TEXT, VARCHAR);
DROP FUNCTION fn_adjust_balance(BIGINT, INTEGER, TEXT, VARCHAR);
DROP FUNCTION fn_record_manual_movement(VARCHAR, BIGINT, INTEGER, TEXT, VARCHAR);
DROP FUNCTION fn_reverse_movement(BIGINT, TEXT, VARCHAR);
DROP FUNCTION fn_approve_top_up(BIGINT, VARCHAR);
DROP FUNCTION fn_register_meal_consumption(BIGINT, VARCHAR, TIMESTAMPTZ);
DROP FUNCTION fn_lock_student_account(BIGINT, BIGINT);
DROP FUNCTION fn_meal_price_on(BIGINT, DATE);
DROP VIEW v_account_balances;
DROP TABLE failed_jobs, job_batches, jobs, cache_locks, cache, sessions, password_reset_tokens;
DROP TABLE audit_log, gateway_events;
DROP FUNCTION fn_gateway_payment_school(VARCHAR, VARCHAR);
DROP FUNCTION fn_school_has_money_records(BIGINT);
DROP TABLE account_movements, gateway_payments, top_ups, accounts, meal_prices,
           student_qr_tokens, student_guardians, guardians, students,
           user_roles, schools, document_types, currencies, role_permissions, permissions, roles, users;
DROP FUNCTION fn_school_today(BIGINT);
DROP FUNCTION fn_auth_find_user_by_email(TEXT);
DROP FUNCTION fn_current_user_is_platform_admin();
DROP FUNCTION fn_current_user_has_school_role(BIGINT);
DROP FUNCTION fn_user_in_current_school(BIGINT);
DROP FUNCTION fn_top_ups_check_purchase();
DROP FUNCTION fn_top_ups_state_machine();
DROP FUNCTION fn_students_create_account();
DROP FUNCTION fn_resolve_qr_token(TEXT);
DROP FUNCTION fn_schools_validate();
DROP FUNCTION fn_check_school_currency();
DROP FUNCTION fn_account_movements_before_insert();
DROP FUNCTION fn_student_qr_tokens_immutable();
DROP FUNCTION fn_audit_log();
DROP FUNCTION fn_check_reason(TEXT);
DROP FUNCTION fn_check_idempotency_key(VARCHAR);
DROP FUNCTION fn_require_user_id();
DROP FUNCTION fn_require_school_id();
DROP FUNCTION fn_current_user_id();
DROP FUNCTION fn_current_school_id();
DROP FUNCTION fn_append_only();
DROP FUNCTION fn_set_updated_at();
DROP EXTENSION IF EXISTS btree_gist;
```
