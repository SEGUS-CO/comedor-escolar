# Architecture

These are the design decisions behind Comedor Escolar. For each one, this document records **what** was decided,
**why**, and **where** it is enforced. When a decision changes, update this document **before** the SQL and the code.

The base technical conventions come from SEGUS's reference project: the stack, naming rules and code layout.
§14 lists where this project deliberately deviates from them.

---

## 1. Components

```
                 ┌──────────────────────────────────────────────┐
  Cashier ──────►│ POS (Blade + Alpine, QR via camera/scanner)  │
  Guardian ─────►│ Guardian portal (PWA)                        │──► Laravel 13 ──► PostgreSQL 18
  School admin ─►│ Administration panel                         │       │            (RLS per school)
                 └──────────────────────────────────────────────┘       │
  Payment gateway ─── signed webhook ───────────────────────────────────┘
```

- **One Laravel application serves all three front ends.** Routes are grouped by front end (`pos.*`, `portal.*`,
  `admin.*`), and each group has its own permission middleware.
- **POS:**
  - runs on a tablet or PC with a camera or a USB QR scanner;
  - the flow is: scan, see the photo and name, confirm, charge;
  - it generates one UUID per charge attempt, which is the idempotency key (§4).
- **Guardian portal:**
  - a PWA (manifest + service worker), installable on a phone, with no native app;
  - shows the balance and movements, takes top-ups and presents the student's QR.
- **Administration panel:** students, guardians, prices, users, reports and regional settings.
- **No SPA, no Livewire or Inertia, and no roles package**, as the conventions require.

## 2. Multi-school and Row Level Security

**Decision:** one schema and one database for every school.
- The `schools` table is the tenant registry.
- Every business table has `school_id NOT NULL`.
- PostgreSQL isolates the data with **Row Level Security**.

**How it works:**
- Every policy is `school_id = fn_current_school_id()`, in both `USING` and `WITH CHECK`.
  - `fn_current_school_id()` reads `current_setting('app.school_id')`.
  - On each request, Laravel sets that variable after authenticating the user and checking they hold a role in
    that school.
- **Without a context the database returns nothing** (it fails closed). A `WHERE` forgotten in a controller cannot
  leak another school's data.
- **Tables use both `ENABLE` and `FORCE ROW LEVEL SECURITY`.**
- **Laravel connects as `comedor_app`**: it owns no tables and has no `BYPASSRLS`.
- **Composite foreign keys:** every business table has `UNIQUE (school_id, id)`, and relations between business
  tables use `FOREIGN KEY (school_id, x_id)`. Postgres therefore cannot link, say, a student of one school with a
  guardian of another, even without RLS.

**Tables with RLS:**
- `students`, `guardians`, `student_guardians`, `student_qr_tokens`;
- `meal_prices`, `accounts`, `account_movements`, `top_ups`;
- `gateway_payments`, `gateway_events`, `audit_log`.

**Tables without RLS, on purpose:**

| Table | Why |
|---|---|
| `schools` | It is the tenant registry; it has to be read to choose a school |
| `users` | Global identity: a guardian with children in two schools has one account |
| `roles`, `permissions`, `role_permissions` | Global catalogs |
| `currencies`, `document_types` | Global reference catalogs |
| `user_roles` | Read at login, **before** the school is known. It has `school_id`, and the application filters by user |
| Laravel's internal tables | Sessions, cache and queues |

**`SECURITY DEFINER` functions:** there are few of them, they are narrow, and they run as `comedor_owner`, which
has `BYPASSRLS`.
- `fn_audit_log()`: writes to `audit_log` even when the audited table is global.
- `fn_gateway_payment_school(gateway, reference)`: tells a webhook which school a payment belongs to (§8).
- `fn_school_has_money_records(school_id)`: backs the currency lock (§5). Its answer must not depend on the
  caller's RLS context.

**Platform admins also work inside one school at a time:** they pick the school and the application sets
`app.school_id`. Cross-school reporting is out of scope for Phase 0. When it is needed, it will go through a
read-only role with `BYPASSRLS` or through aggregate views.

## 3. Balance in meal units and an immutable ledger

**Decision:** the balance is a number of **meals**, not of money.
- If a guardian paid for 20 meals at 12,000 each, the student has 20 meals, even if the price rises to 13,000.
- The school never deals with fractional balances ("4,000 left").

**The ledger (`account_movements`):**
- **It is append-only.** A trigger rejects `UPDATE`, `DELETE` and `TRUNCATE`, even for the table owner, with the
  code `IMMUTABLE_RECORD`. `comedor_app` does not even have those privileges.
  - Mistakes are corrected with new movements: `REVERSAL` undoes an earlier one, `ADJUSTMENT` corrects with a
    reason.
- **Each movement stores:**
  - `quantity_units`: signed, positive in and negative out;
  - `currency_code` + `unit_price_minor`: the value of **one** meal at that moment (§5);
  - `total_amount_minor`: a generated column, `quantity_units * unit_price_minor`;
  - `balance_after_units`: the balance after the movement;
  - `account_sequence`: 1, 2, 3... per account.

**Movement types** (stored as English codes; the UI translates them through `lang/*/app.php`):

| Type | Quantity | Requires |
|---|---|---|
| `PURCHASE` | > 0 | `top_up_id`: the top-up that created it. A top-up is credited once (unique index) |
| `CONSUMPTION` | exactly −1 | `consumed_on` and `meal_price_id`. One per student per day (§4) |
| `ADJUSTMENT` | ≠ 0 | `reason` |
| `REVERSAL` | the opposite of the original | `reverses_movement_id` and `reason`. A movement is reversed once; a reversal is never reversed |
| `REFUND` | < 0 | `reason`. Meals paid back to the guardian in money |

**Where the balance lives:** in the latest movement (`balance_after_units`), never in a column of `accounts`. The
balance is never edited: only rows are added.
- **A `BEFORE INSERT` trigger builds every movement.** It locks the account (`SELECT ... FOR UPDATE`), reads the
  last movement, sets `account_sequence + 1` and computes the balance. **It ignores whatever the application sends**
  in those two columns, so no insertion path can break the balance chain.
- **`CHECK (balance_after_units >= 0)`** forbids a negative balance.
- **The `v_account_balances` view** gives the current balance of each account and the `is_low_balance` flag. It is
  `security_invoker`, so it honours RLS.

**Why ordering is by `account_sequence` and not by `id`:** two concurrent transactions can draw ids in one order
and commit in the other. Ordering by `id` would make one of them compute the balance from the wrong row.
`account_sequence` is assigned **after** the account lock, so it follows the real order.

## 4. One meal per student per day and atomic consumption

**Guarantee in the database:**
`CREATE UNIQUE INDEX uq_account_movements_one_meal_per_day ON account_movements (student_id, consumed_on) WHERE movement_type = 'CONSUMPTION'`.

**The day is computed in the school's time zone** (`schools.timezone`), not in UTC.

**`fn_register_meal_consumption(student_id, idempotency_key, user_id, consumed_at)`**, step by step:
1. Requires a school context. If there is none, it raises `NO_SCHOOL_CONTEXT`.
2. Locks the student's account with `SELECT ... FOR UPDATE`. Two tills scanning the same student at the same time
   are served one after the other.
3. **Idempotency:** if the key exists and belongs to a consumption of the same student, it returns that movement
   with `was_duplicate = true` and charges nothing again. If the key was used for another operation, it raises
   `IDEMPOTENCY_KEY_REUSED`. The check runs **after** the lock, so a concurrent retry sees the first attempt.
4. No other consumption that day. Otherwise `ALREADY_CONSUMED_TODAY`.
5. Balance > 0. Otherwise `INSUFFICIENT_BALANCE`.
6. Takes the meal price in force that day. If there is none, `NO_ACTIVE_PRICE`.
7. Inserts the `CONSUMPTION`; the trigger computes the balance.

It is `SECURITY INVOKER`: it runs with the cashier's privileges and RLS, so it cannot charge a student of another
school (`STUDENT_ACCOUNT_NOT_FOUND`).

**The client generates the idempotency key:** the POS creates one UUID per charge attempt and resends it on a
timeout. Keys are unique per school (`UNIQUE (school_id, idempotency_key)`) and mandatory on **every** movement,
not only on consumptions.

**A reversed consumption still occupies its day.** If the cashier charged the wrong student, that charge is
reversed and the right student, who had no meal that day, is charged. What is not allowed is to "give back" a meal
and charge the same student again the same day. If that is ever needed, a new migration changes the index to
exclude reversed consumptions.

**Value of a consumption:** it is valued at the price in force that day (`meal_prices`). That value serves to
report how much was consumed. It is not a FIFO valuation of the purchased batch; if accounting ever needs FIFO, it
can be computed from the ledger.

## 5. Currencies and money

**Every amount is a `BIGINT` in the currency's MINOR units**, in columns with the suffix `_minor`
(`price_minor`, `unit_price_minor`, `total_amount_minor`, `amount_minor`). Never `NUMERIC`, `FLOAT` or `MONEY`.
- **`currencies` is an ISO 4217 catalog:**
  - PK `code CHAR(3)`, plus `numeric_code`;
  - `minor_unit` is the ISO exponent: how amounts are **stored**;
  - `display_decimals` is how many decimals the UI **shows**.
  - COP: `minor_unit` 2, `display_decimals` 0, so 12,000 pesos are stored as `1200000` and shown as "$ 12.000".
  - CLP: `minor_unit` 0.
  - Seeded with COP, USD, EUR, MXN, PEN, CLP, ARS, BRL, GTQ and CRC.
- **A school has exactly one currency:** `schools.currency_code`.
- **Every row with money** (`meal_prices`, `account_movements`, `top_ups`, `gateway_payments`) stores
  `currency_code`, and it must be the school's:
  - **guarantee:** a composite FK `(school_id, currency_code) → schools (id, currency_code)`;
  - **clear error:** the trigger `fn_check_school_currency` raises `CURRENCY_MISMATCH` instead of a bare FK
    violation, and fills `currency_code` when it is omitted.
- **Currency lock:** `fn_schools_validate` rejects a currency change with `CURRENCY_LOCKED` once the school has
  prices, top-ups, payments or movements.
  - The check uses a `SECURITY DEFINER` function, so it holds even if the person editing the school is working in
    another school's RLS context.
  - Changing currency would silently relabel existing amounts. If a school was configured with the wrong currency
    and already has prices, a database administrator fixes it by hand.

**Displaying and reading money: `App\Support\Money` is mandatory.**
- `Money::format(int $amountMinor, string $currency, ?string $locale)`:
  - uses `NumberFormatter` (PHP intl) and respects `display_decimals`, rounding half up;
  - without a locale, it combines the app language with the current school's country (`es` + `CO` → `es_CO`),
    because the same language formats differently per country.
- `Money::parse(string $input, string $currency, ?string $locale)`:
  - reads what a person typed, in their locale, and returns minor units;
  - rejects more decimals than the currency allows.
- **Formatting money in any other way is forbidden:** no `number_format`, no `"$".$x`, no dividing by 100 in a
  view. A code review must reject it.

## 6. Displaying dates: `App\Support\SchoolTime` is mandatory

- **Instants are `TIMESTAMPTZ` in UTC**, the database session is UTC (`config/database.php`) and
  `app.timezone = UTC`.
- **`SchoolTime::format($instant)`** converts any instant to the time zone of the current user's school
  (`CurrentSchool`), falling back to `config('app.display_timezone')`, and formats it `d/m/Y H:i`.
- **`SchoolTime::formatDate($date)`** formats a calendar `DATE`, such as `consumed_on`, as `d/m/Y`, without time
  zone conversion.
- **`SchoolTime::today()`** is today's date in the school's zone.
- **Formatting a date in any other way is forbidden:** no `->format()` in a view, no `date()` in a controller.
  A code review must reject it.

**Bug found and fixed in Phase 0, verified with a round-trip test:**
- Laravel sent dates as `Y-m-d H:i:s`, **without an offset**.
- A Carbon in Bogotá time (12:30) reached the UTC session as 12:30 UTC and was read back as 07:30.
- **Fix:** `App\Database\PostgresGrammar` uses `Y-m-d H:i:sP`, registered in `AppServiceProvider`.
- `TimezoneRoundTripTest` keeps it fixed for Carbons in four zones.

**Validity ranges are half-open `[from, until)`**, as in `meal_prices.valid_from` / `valid_until`. An `EXCLUDE`
constraint prevents overlapping prices.

## 7. Languages (i18n)

- **Identifiers, comments, commit messages and technical documentation are in English.** `README.es.md` and
  `docs/INSTALL.es.md` are the Spanish companions for end users.
- **Stored values are English UPPER_CASE codes:**
  - movement types: `PURCHASE`, `CONSUMPTION`...;
  - top-up channels: `CASH`, `TRANSFER`, `GATEWAY`;
  - statuses: `PENDING`, `APPROVED`, `REJECTED`, `VOIDED`;
  - relationships: `MOTHER`...
- **The UI never shows a code:** it translates it with `lang/{en,es}/app.php`.
- **No visible text is hand-written in views or controllers;** it always goes through `__('...')`.
  `TranslationsTest` fails on hand-written text in Blade views and on keys missing in any language.
- **UI language:** `users.locale` → `schools.default_locale` → `en`, resolved by the `SetLocale` middleware.
  - A regional variant falls back to its language (`es_CO` → `es`).
  - Supported languages: `config('app.supported_locales')`.
- **Database errors are codes, never prose:**
  - functions and triggers raise `MESSAGE = 'INSUFFICIENT_BALANCE'` with SQLSTATE class `CE` and their parameters
    as JSON in `DETAIL`;
  - `App\Support\DatabaseError` extracts the code and parameters and translates them with `lang/*/errors.php`;
  - a test fails if the schema raises a code without a translation.
- **Document types are a per-country catalog** (`document_types`: `country_code`, `code`, `name`), not fixed
  values. Colombia is seeded: CC, TI, RC, CE, PA and NIT.

**Regional settings of a school:** `country_code`, `currency_code`, `default_locale` and `timezone`. They are
edited with the permission `settings.regional`; the screen is built in Phase 1.

## 8. Payment gateways

**Interface `App\Services\Payments\PaymentGateway`.** Each gateway is an adapter. The rest of the system does not
know any gateway's details.
- **Phase 0 methods:**
  - `code()`;
  - `supportedCurrencies(): array`: the ISO codes the gateway can charge. The UI must not offer a gateway whose
    list does not contain the school's currency;
  - `supportsCurrency()`.
- **Phase 1 adds:** `startPayment()`, `verifyWebhookSignature()`, `parseWebhookEvent()` and `fetchTransaction()`.

**First gateway: Wompi (`WompiGateway`). Wompi only processes COP.** The database enforces it too, with
`chk_gateway_payments_wompi_currency`. Schools in other currencies need another adapter.

**Online top-up flow:**
1. The guardian picks N meals. The system creates:
   - `top_ups` (`PENDING`, `GATEWAY`);
   - `gateway_payments`, with its own unique reference (`UNIQUE (gateway_code, reference)`) and `amount_minor` in
     the school's currency.
2. The gateway calls the webhook. The webhook:
   1. **verifies the signature**;
   2. resolves the school with `fn_gateway_payment_school(gateway, reference)` and sets `app.school_id`;
   3. inserts into `gateway_events` with `ON CONFLICT (gateway_code, event_id) DO NOTHING`. **If the event
      already existed, it answers 200 and stops**: this is the idempotency;
   4. if the payment was approved and the amount and currency match, in **one transaction**: `gateway_payments`
      becomes `APPROVED`, `top_ups` becomes `APPROVED`, and the `PURCHASE` is created with the key
      `<gateway>:<transaction_id>`;
   5. marks the event as processed (`processed_at`).
3. **Three independent defences prevent double crediting:**
   - the event is unique;
   - the movement's idempotency key is unique;
   - a top-up can have only one `PURCHASE` (partial unique index).
4. **An event with an invalid signature is stored** (`signature_valid = false`) for investigation, but a CHECK
   ensures it is **never processed**.

**Unknown reference:** the webhook answers 200 and logs it in Laravel's log. It is not stored in `gateway_events`,
because it has no school.

## 9. Users, roles and permissions

- **Own tables**, as the conventions require: `users`, `roles`, `permissions`, `role_permissions` and
  `user_roles` (with `assigned_at`, `assigned_by` and `revoked_at`).
- **Roles are either platform-wide or per school:**
  - `roles.is_platform` distinguishes the two kinds;
  - `user_roles` copies that flag (composite FK trick), and a CHECK requires `school_id` to be NULL for platform
    roles and NOT NULL for school roles;
  - so one person can be a cashier at one school and a guardian at another.
- **Initial roles:** `platform_admin`, `school_admin`, `cashier` and `guardian`.
- **The code asks for permissions** (`pos.register_meal`, `settings.regional`), never for roles. The only exception
  is `Gate::before` for `platform_admin`.
- **Passwords never go into SQL**: accounts are created with a NULL `password`.

## 10. QR identification with an opaque, revocable token

- **The QR holds a random 32-byte token** (base64url, from `random_bytes`). It contains **no** student code or
  guessable data.
- **The database stores only `sha256(token)`** and a few trailing characters as a hint. A leaked copy of the
  database cannot produce valid QRs, and the audit trail never records the hash.
- **`fn_resolve_qr_token(token)`** resolves a scan to a student of the **current** school. It raises
  `INVALID_TOKEN` if the token is unknown, revoked, or belongs to another school.
- **A student has at most one active token.** To replace it, the current one is revoked (date, user, reason) and a
  new one is issued.
- **A trigger forbids** changing the hash or the student of a token, and reactivating a revoked one.

## 11. Low-balance alert

- **The threshold is per school:** `schools.low_balance_threshold_units`, 3 meals by default.
- **The rule:** a balance is low when it is ≤ the threshold (`v_account_balances.is_low_balance`).
- **Recipients:** guardians with `student_guardians.receives_alerts = true`.
- **Phase 1** decides the channel (email, PWA push notification) and the timing: once per threshold crossing, not
  on every meal below it.

## 12. Audit trail

- **Per row:** `created_by`, `updated_by`, `created_at` and `updated_at` on mutable tables.
  - The `trg_<table>_upd` trigger maintains `updated_at` in the database, even for updates made outside Laravel.
- **Exception:** append-only tables (`account_movements`, `audit_log`, `gateway_events`) only have `created_*`.
- **Global `audit_log`:**
  - filled by the `fn_audit_log` trigger, with the user, IP and user agent taken from `app.*`;
  - append-only, with RLS: each school sees only its own rows;
  - it **never stores** `password`, `remember_token` or `token_hash`.
- **Audited tables:**
  - identity and permissions: `users`, `roles`, `permissions`, `role_permissions`, `user_roles`;
  - catalogs: `currencies`, `document_types`;
  - `schools`;
  - `students`, `guardians`, `student_guardians`, `student_qr_tokens`;
  - `meal_prices`, `accounts`, `top_ups`, `gateway_payments`.
- **Not audited:** `account_movements` (it is immutable and its own log), `gateway_events` (webhook log) and
  Laravel's internal tables.

## 13. Personal data of minors

The system stores **the minimum** about students: internal code, names and grade. It stores no ID document, birth
date or address. The student photo for the POS is decided in Phase 1, with its own permission and the guardian's
consent.

## 14. Deviations from the reference conventions

| Convention | Here | Why |
|---|---|---|
| Money as `NUMERIC(14,2)` | `BIGINT` minor units + `currency_code` | International: exact integer arithmetic in any ISO 4217 currency |
| Identifiers in English, **values** in the user's language | Values are English codes too, translated by the UI | International project: the same database serves several languages |
| Hand-run SQL files in `docs/sql/`, unordered | dbmate, versioned files in `db/migrations/` | The database knows what was applied (`schema_migrations`) |
| `BEGIN/COMMIT` inside the file, idempotent with `IF NOT EXISTS` | Neither | dbmate wraps each file in a transaction and never applies it twice. The bootstrap and the seed are idempotent |
| Throwaway verification scripts, not committed | **Permanent tests** in the repo, one command (`composer test`) | The project is public and has outside contributors |
| PK `BIGSERIAL` | `BIGINT GENERATED ALWAYS AS IDENTITY` | Recommended by the conventions' own "what I would change" list |
| `updated_at` only from Eloquent | Trigger on every table | Same list |
| Audit columns on every table | Only `created_*` on append-only tables | §12 |
| `app.timezone` = local zone | `app.timezone = UTC` + offset-aware grammar + `SchoolTime` | Verified bug (§6). Each school has its own zone |
| Laravel tables created by Laravel migrations | Created by dbmate | Laravel has no migrations at all |

## 15. Pending (outside Phase 0)

- Tenant middleware: sets `CurrentSchool` and `app.school_id`, `app.user_id`, `app.user_login`, `app.ip_address`
  and `app.user_agent` per request, resets them afterwards, and runs **before** `SetLocale`.
- Services: consumption, top-up, reversal, QR and payments; the rest of `PaymentGateway`.
- An artisan command to set passwords (asked for hidden).
- Login (Breeze, adapted), POS, PWA portal, administration panel and the regional settings screen.
- The low-balance alert channel, the student photo policy and cross-school reporting.
