# Contributing

Thank you for helping improve Comedor Escolar. This document explains how to propose changes.

## Before you start

- **Read [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md).** The money rules (balance in units, immutable ledger,
  amounts in minor units, one meal per day) and the isolation between schools (RLS) are not changed in a small
  pull request.
- For a big change, open an issue first describing the problem and the proposal.
- **Document before building.** Every design decision is written in `docs/` before the SQL and the code.

## Running the tests

**One command runs everything:**

```bash
docker compose up -d     # PostgreSQL 18 on 127.0.0.1:55432 (first time only)
composer test
```

`composer test` runs `scripts/test-db.sh`, which:
1. creates a throwaway database (`comedor_test`), migrates it with dbmate and loads the demo seed;
2. checks migration, rollback and idempotency;
3. runs the SQL rule tests (`tests/Database/`) as the application role;
4. runs two real concurrent sessions;
5. runs PHPUnit and Pint;
6. **drops the database at the end, even if something fails.**

To use another PostgreSQL server, pass a superuser URL; the database is created and dropped there:

```bash
TEST_DB_ADMIN_URL=postgres://postgres@localhost:5432/postgres composer test
```

CI (`.github/workflows/tests.yml`) runs `composer test` on every push and pull request against PostgreSQL 18.
Every pull request must keep it green, and new rules come with new tests:
- database rules go in `tests/Database/*.sql`, using the `pg_temp.pass`, `pg_temp.expect_error`, `pg_temp.ctx` and
  `pg_temp.rows_updated` helpers;
- PHP goes in `tests/Feature` or `tests/Unit`.

## Workflow

1. Fork the repository and branch from `main`: `feat/cash-top-ups`, `fix/consumption-timezone`.
2. Write small commits with **messages in English**, in the imperative mood:
   `feat: record cash top-ups from the POS`. Prefixes: `feat`, `fix`, `docs`, `db`, `refactor`, `test`, `chore`.
3. Run `composer test`.
4. Open the pull request explaining **what** changes, **why**, and **how you tested it**.

## Language

- **English:** code, identifiers, comments, commit messages and technical documentation.
- **Stored values:** English UPPER_CASE codes (`PURCHASE`, `PENDING`...).
- **Visible text:**
  - always through `__('...')`, with the text in `lang/en` **and** `lang/es`;
  - never hand-written in views or controllers;
  - a test enforces both rules.
- **Database errors:** codes, never prose. Add every new code to `lang/*/errors.php`.

## Database

- **Never** use `php artisan migrate` or create `database/migrations`.
  - Schema changes are SQL files in `db/migrations/`, created with `dbmate new <kebab-case-description>`.
- Every migration has a `-- migrate:down` section.
  - If undoing it would destroy evidence (movements, payments), it must refuse with `RAISE EXCEPTION`.
- **A published migration is never edited.** Write a new one.
- **Naming:**
  - English `snake_case` identifiers;
  - CHECKs `chk_<table>_<what>`; indexes `idx_`, partial unique indexes `uq_`;
  - functions `fn_`; triggers `trg_<table>_<what>`.
- Every new business table gets:
  - `school_id`;
  - an RLS policy;
  - explicit `GRANT`s for `comedor_app`;
  - a line in the docs saying whether it is audited and why.
- **Money:**
  - movements are created **only** by the `SECURITY DEFINER` money functions (`fn_register_meal_consumption`,
    `fn_approve_top_up`, `fn_reverse_movement`, `fn_adjust_balance`, `fn_refund`). `comedor_app` has no
    `INSERT` on `account_movements`; never grant it;
  - a new `SECURITY DEFINER` function must use `SET search_path`, require the context (`fn_require_school_id()`,
    `fn_require_user_id()`) and filter explicitly by the current school, because the owner bypasses RLS;
  - the database guarantees money consistency, the application checks permissions **before** calling a money
    function;
  - `BIGINT` in minor units, with the suffix `_minor` and a `currency_code`. Never `FLOAT`, `NUMERIC` or `MONEY`;
  - show and read amounts **only** through `App\Support\Money`.
- **Dates:** show them **only** through `App\Support\SchoolTime`.

## Code

- Laravel with controllers, Services and models. No Repositories, Actions or DTOs.
- Eloquent models **map** existing tables: always an explicit `protected $table` and the `casts()` method.
- Code asks for **permissions** (`$user->can('pos.register_meal')`), never for roles.

## Personal data

The system handles data about **minors**.
- **Never** commit real data: not in seeds, tests or screenshots.
- Demo data is fictitious (`db/seeds/demo.sql`) and uses the reserved `.test` domain.
- If you find a vulnerability, **do not open a public issue**. Report it privately to the SEGUS maintainers.

## License

By contributing, you agree that your contribution is published under the project's AGPL-3.0 license.
