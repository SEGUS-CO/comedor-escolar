# Database

The database is the source of truth and **does not depend on Laravel**. Another system (a BI tool, SQL scripts or
another framework) can read it and must respect its rules without knowing the application. The critical rules
live in the database itself: constraints, triggers, functions and RLS.

## Tool: dbmate

- **The whole schema lives in `db/migrations/`** as plain SQL and is applied by
  [dbmate](https://github.com/amacneil/dbmate).
- **Laravel has no migrations of its own.** There is no `database/migrations/`, and `php artisan migrate` is never
  run. Laravel's internal tables (`sessions`, `cache`, `jobs`...) are created by dbmate too.
- **dbmate records applied files in the `schema_migrations` table**, so one query tells what has run and what is
  pending.

### Installing dbmate

Any of these works; use whatever fits your system. The project was tested with dbmate 2.38.

| System | Command |
|---|---|
| macOS / Linux with Homebrew | `brew install dbmate` |
| Linux, standalone binary (any directory in your `PATH`) | `sudo curl -fsSL -o /usr/local/bin/dbmate https://github.com/amacneil/dbmate/releases/latest/download/dbmate-linux-amd64 && sudo chmod +x /usr/local/bin/dbmate` |
| Linux without sudo | download the same binary into a directory of your own that is in `PATH` (e.g. `~/bin`) |
| Linux ARM64 | same as above with `dbmate-linux-arm64` |
| Windows (Scoop) | `scoop install dbmate` |
| Node.js projects | `npx dbmate` (package `dbmate` on npm) |
| Docker | `docker run --rm -it --network=host -v "$(pwd)/db:/db" ghcr.io/amacneil/dbmate` |

Check with `dbmate --version`. Other options are in the
[dbmate installation guide](https://github.com/amacneil/dbmate#installation).

### Configuration

dbmate reads the project's `.env`:

```dotenv
DATABASE_URL="postgres://comedor_owner:PASSWORD@127.0.0.1:5432/comedor_escolar_dev?sslmode=disable"
DBMATE_MIGRATIONS_DIR=db/migrations
DBMATE_NO_DUMP_SCHEMA=true
```

`DBMATE_NO_DUMP_SCHEMA=true` stops dbmate from calling `pg_dump` after migrating. A local `pg_dump` older than the
server cannot dump it (for example, client 16 against server 18), and dbmate would fail.

## PostgreSQL version

Production runs **PostgreSQL 18**, and the test suite passes on 18 and on 16. The schema needs PostgreSQL 15 or
later (`security_invoker` views).

For development and tests, `docker-compose.yml` starts PostgreSQL 18 on `127.0.0.1:55432`, a port chosen so it
does not clash with a local server on 5432:

```bash
docker compose up -d
docker compose down -v      # stop and delete the data
```

## PostgreSQL roles

| Role | Purpose | Privileges |
|---|---|---|
| `comedor_owner` | Schema owner; dbmate runs as this role | Owns every table. `BYPASSRLS`, because the `SECURITY DEFINER` functions must see every school |
| `comedor_app` | Laravel's user (`DB_USERNAME`) | No `BYPASSRLS`: Row Level Security applies, including on `users`, `user_roles` and `schools`. **Only `SELECT` on `account_movements`** (movements are created by the money functions) and on `accounts` (created by a trigger). No `DELETE` on business tables. Read-only `audit_log` |

**Laravel must never connect as `comedor_owner`**, because that role bypasses the isolation between schools.

## First time (new server)

```bash
# 1. Roles and database (PostgreSQL superuser, once)
psql -h <host> -U postgres -v db=comedor_escolar_dev -f db/bootstrap/create-roles-and-database.sql

# 2. Passwords: typed hidden, never written to SQL or to the repository.
psql -h <host> -U postgres -c '\password comedor_owner'
psql -h <host> -U postgres -c '\password comedor_app'
#    → put them in .env: DATABASE_URL (owner) and DB_PASSWORD (app)

# 3. Schema
dbmate up

# 4. (Development only) fictitious data
set -a; . ./.env; set +a
psql "$DATABASE_URL" -v ON_ERROR_STOP=1 -f db/seeds/demo.sql
```

Both the bootstrap and the seed are idempotent: running them twice does nothing the second time.

> **Managed services** (RDS, Cloud SQL, Azure) may not allow `BYPASSRLS`. In that case the `SECURITY DEFINER`
> functions must be replaced by an RLS policy specific to the owner role. This is an open decision, to be taken
> when hosting is chosen.

## Day-to-day commands

| Command | What it does |
|---|---|
| `dbmate status` | Lists applied and pending migrations |
| `dbmate up` | Applies pending migrations (creates the database if missing) |
| `dbmate migrate` | Same as `up`, without creating the database |
| `dbmate rollback` | Reverts the **last** migration, using its `-- migrate:down` section |
| `dbmate new short-description` | Creates `db/migrations/<timestamp>_short-description.sql` with both sections |
| `composer test` | Full test suite on a throwaway database (see below) |

To see from SQL what has been applied: `SELECT version FROM schema_migrations ORDER BY version;`

## Writing a migration

```sql
-- migrate:up
-- ==================================================================
-- What it does, why, and which document holds the decision.
-- ==================================================================
CREATE TABLE ...;
-- RLS + GRANT to comedor_app + updated_at trigger + (audited? yes/no and why)

-- migrate:down
-- Exact statements to undo it. If that would destroy evidence: RAISE EXCEPTION.
DROP TABLE ...;
```

Rules:
- **dbmate wraps every file in a transaction.** Do not write `BEGIN;` or `COMMIT;`.
  - For statements that cannot run in a transaction (`CREATE INDEX CONCURRENTLY`), use
    `-- migrate:up transaction:false`.
- **A migration applied in any shared environment is never edited.** Write a new one.
- **Every money column** is `BIGINT` with the suffix `_minor`, next to a `currency_code` with the composite FK to
  `schools (id, currency_code)` and the trigger `trg_<table>_currency`.
- **Business errors** raise `MESSAGE = '<CODE>'` with SQLSTATE class `CE` and parameters as JSON in `DETAIL`.
  Never prose. Add the code to `lang/en/errors.php` and `lang/es/errors.php`; a test checks this.
- **Data fixes about specific people never go into the repository.** They go in `docs/sql/data/`, which is
  git-ignored.

## Tests: `composer test`

One command runs everything against a **throwaway database** that is created, migrated, seeded and dropped
automatically. The script is `scripts/test-db.sh`.

```bash
docker compose up -d     # PostgreSQL 18 on 127.0.0.1:55432 (the default target)
composer test
# CI (.github/workflows/tests.yml) runs the same command on every push and pull request, against a
# postgres:18 service container, with TEST_DB_ADMIN_URL=postgres://postgres@127.0.0.1:55432/postgres
# against another server (it needs a superuser; the database is created and dropped):
TEST_DB_ADMIN_URL=postgres://postgres@localhost:5432/postgres composer test
```

| Step | Tests |
|---|---|
| Bootstrap + `dbmate up` → `rollback` on the empty schema → `up` | T24 |
| Bootstrap and seed run twice (idempotent) | T26 |
| `tests/Database/schema_rules.sql` as `comedor_app` (and as owner for the "any path" checks), in a transaction ending in `ROLLBACK` | T01–T21, T29–T59 |
| Two real concurrent sessions on a copy of the database | T22, T23 |
| `dbmate rollback` with money records must refuse | T25 |
| PHPUnit as `comedor_app`, every test inside a rolled-back transaction | T27, login under RLS, and the Money, SchoolTime, locale, error-code and translation tests |
| `pint --test` | T28 |

**Why a superuser?** The script creates and drops the database, and switches roles with `SET ROLE` /
`PGOPTIONS=-c role=...`. That lets the migration run **as `comedor_owner`** and the assertions **as
`comedor_app`**, without knowing their passwords. The test database name must contain `test`, or the script
refuses to run.

## Session context the database expects

On each request Laravel sets these variables with `set_config(...)`. The RLS policies and the audit trigger use
them.

| Variable | Use |
|---|---|
| `app.school_id` | **Mandatory.** The request's school. Without it, RLS shows and allows nothing on business tables, and the money functions raise `NO_SCHOOL_CONTEXT` |
| `app.user_id` | **Mandatory for money functions** (`NO_USER_CONTEXT`). The acting user: `created_by` of every movement, `audit_log.user_id`, and the identity RLS policies. Set by `App\Auth\DatabaseUserProvider` once the user is authenticated |
| `app.user_login` | The user's login or email (`audit_log.user_login`) |
| `app.ip_address` | Client IP (`INET`) |
| `app.user_agent` | Client browser |

`App\Support\DatabaseContext` sets them. The `ResetDatabaseContext` middleware clears them at the start of every
request, so a reused connection never carries over the previous request's school or user.

**Login without context:** `users` is invisible until `app.user_id` is set. Login and password reset resolve the
email with `fn_auth_find_user_by_email(email)` (`SECURITY DEFINER`), which returns only `id`, the password hash
and `active`.

**Branding without context:** the login page shows the school's look and language through `fn_public_branding()`
(`SECURITY DEFINER`). It returns only public identity fields, and only when **exactly one** school is active;
with several it returns nothing and the platform brand is shown.

## Business error codes

The message is the code; parameters are JSON in `DETAIL`. `App\Support\DatabaseError` translates them.

| SQLSTATE | Code(s) |
|---|---|
| `CE000` | `NO_SCHOOL_CONTEXT` |
| `CE007` | `NO_USER_CONTEXT` |
| `CE001` | `INSUFFICIENT_BALANCE` `{balance, quantity}` |
| `CE002` | `ALREADY_CONSUMED_TODAY` `{date}` |
| `CE003` | `STUDENT_ACCOUNT_NOT_FOUND` `{student_id}`, `MOVEMENT_NOT_FOUND` `{movement_id}`, `TOP_UP_NOT_FOUND` `{top_up_id}` |
| `CE004` | `NO_ACTIVE_PRICE` `{date}` |
| `CE005` | `INVALID_IDEMPOTENCY_KEY`, `IDEMPOTENCY_KEY_REUSED` |
| `CE006` | `INVALID_TOKEN` |
| `CE010` | `IMMUTABLE_RECORD` `{table, operation}`, `ROLLBACK_REFUSED_MONEY_RECORDS_EXIST` |
| `CE011` | `QR_TOKEN_IMMUTABLE`, `QR_TOKEN_REVOKED_FOREVER` |
| `CE012` | `REASON_REQUIRED`, `REVERSAL_ACCOUNT_MISMATCH`, `REVERSAL_OF_REVERSAL`, `REVERSAL_QUANTITY_MISMATCH` `{expected}`, `ALREADY_REVERSED` `{movement_id}` |
| `CE013` | `CURRENCY_MISMATCH` `{table, given, school_currency}` |
| `CE014` | `CURRENCY_LOCKED` `{school_id, currency}` |
| `CE015` | `INVALID_TIMEZONE` `{timezone}` |
| `CE016` | `TOP_UP_NOT_APPROVED` `{top_up_id, status}`, `TOP_UP_MISMATCH` `{top_up_id}` |
| `CE017` | `INVALID_TOP_UP_TRANSITION` `{from, to}`, `TOP_UP_LOCKED` `{top_up_id, status}`, `TOP_UP_APPROVED_WITHOUT_PURCHASE` `{top_up_id}` |
| `CE018` | `TOP_UP_PRICE_MISMATCH` `{given, expected}` |
| `CE019` | `CONSUMED_AT_OUT_OF_RANGE` `{consumed_at, now}` |
| `CE020` | `INVALID_QUANTITY` `{quantity}` |
| `CE021` | `INVALID_EMAIL`, `NAME_REQUIRED`, `INVALID_ROLE` `{role}`, `ROLE_ALREADY_ASSIGNED` (from `fn_create_school_user`) |
| `CE022` | `REVERSAL_NOT_ALLOWED`, `REVERSAL_ONLY_OWN`, `REVERSAL_ONLY_TODAY` `{movement_id}` (from `fn_reverse_movement`) |

## Demo database (`php artisan demo:setup`)

The presentation database `comedor_dev` is rebuilt by `php artisan demo:setup`, or by `scripts/demo.sh`, which also
builds and starts everything. The command:
- **refuses to run** unless `APP_ENV=local` and the database is `comedor_dev`;
- drops and recreates the `public` schema **as `comedor_owner`** (no superuser needed);
- runs dbmate and loads `db/seeds/presentation.sql`;
- hashes the demo password into the demo accounts. The SQL never contains passwords.

The test suite keeps using `db/seeds/demo.sql`. See [DEMO.md](DEMO.md).

## Demo on a server (`db/demo/`)

To let a school try the application on the real server with fictitious data, three SQL files run as the schema
owner (no `APP_ENV=local`, no schema drop):

| File | What it does |
|---|---|
| `db/demo/1-load-demo-data.sql` | Loads the presentation school (`DEMO`, `is_demo = true`), on an empty database |
| `db/demo/2-demo-identity.sql` | Name, colors, font, contact and messages from **psql variables** (no school data in the repository) |
| `db/demo/wipe-demo.sql` | Deletes every school, user and movement. Refuses unless `-v confirm=<database>` matches **and** every school is a demo |

Passwords: `php artisan user:set-password <email>` (typed at a hidden prompt, twice). The logo is uploaded in
Settings → Identity and contact. `wipe-demo.sql` switches the ledger and audit `TRUNCATE` guards off **inside its
transaction** and back on before committing (tests T65a–c). Step by step: [DEPLOY.md](DEPLOY.md), section 6.

## Reverting Phase 0

`dbmate rollback` on `20261201000001_base-model.sql` **refuses** when money records exist
(`ROLLBACK_REFUSED_MONEY_RECORDS_EXIST`), because deleting the ledger destroys accounting evidence. If it really
must be undone:
1. back up the tables;
2. empty them by hand as superuser (`account_movements` and `audit_log` reject `DELETE` and `TRUNCATE`);
3. run the rollback.

## Backups

`pg_dump` is the normal tool, but the client must be **the same version as the server or newer**. Otherwise use
per-table CSV copies (`\copy table TO ... CSV HEADER`).
