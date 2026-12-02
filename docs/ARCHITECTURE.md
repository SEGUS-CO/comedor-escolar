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

**Business tables with RLS** (policy `school_id = fn_current_school_id()`):
- `students`, `guardians`, `student_guardians`, `student_qr_tokens`;
- `meal_prices`, `accounts`, `account_movements`, `top_ups`;
- `gateway_payments`, `gateway_events`, `audit_log`.

**Identity tables with RLS** (Phase 0.1). `app.user_id` is the acting user.

| Table | Visible | Writable |
|---|---|---|
| `users` | Myself; users holding an active role in the current school; users I created (`created_by`), so I can give them their first role | Same rows |
| `user_roles` | Roles in the current school, plus my own roles. A platform role is therefore visible only to its own user | Only within the current school. Platform roles are granted by a database administrator |
| `schools` | The current school; schools where I hold a role; **all** schools for a platform admin, so they can pick one | Only the current school (`UPDATE`). Only platform admins create schools |

The policies call small `SECURITY DEFINER` helpers (`fn_user_in_current_school`,
`fn_current_user_has_school_role`, `fn_current_user_is_platform_admin`). They read `user_roles` without depending
on its own RLS, which also avoids recursion between policies.

**Login and password reset happen before any context exists**, when `users` is invisible:
- `fn_auth_find_user_by_email(email)` (`SECURITY DEFINER`) returns **only** `id`, the password hash and `active`.
- `App\Auth\DatabaseUserProvider` (auth driver `rls-eloquent`) uses it, verifies the password, then sets
  `app.user_id` and loads the full row.
- When the session already identifies the user, `retrieveById` sets `app.user_id` first.
- The `ResetDatabaseContext` middleware clears the context at the start of every request.

**Tables without RLS, on purpose:**

| Table | Why |
|---|---|
| `roles`, `permissions`, `role_permissions` | Global catalogs |
| `currencies`, `document_types` | Global reference catalogs |
| Laravel's internal tables | Sessions, cache and queues |

**`SECURITY DEFINER` functions** run as `comedor_owner`, which has `BYPASSRLS`. Each one therefore **filters
explicitly** by `fn_current_school_id()`, because RLS no longer does it for them.
- **The money functions (§3):** `fn_register_meal_consumption`, `fn_approve_top_up`, `fn_reverse_movement`,
  `fn_adjust_balance`, `fn_refund`.
- **The identity helpers and `fn_auth_find_user_by_email`** (above).
- **Triggers:** `fn_students_create_account()`, `fn_top_ups_state_machine()`, `fn_check_school_currency()`.
- **`fn_audit_log()`:** writes to `audit_log` even when the audited table is global.
- **`fn_gateway_payment_school(gateway, reference)`:** tells a webhook which school a payment belongs to (§8).
- **`fn_school_has_money_records(school_id)`:** backs the currency lock (§5).

**Platform admins:**
- **`comedor_app` never gets `BYPASSRLS`, not even for them.** A platform admin works inside one school at a time,
  like everyone else:
  1. they list the schools (the `schools` policy shows them all);
  2. they pick the school they administer;
  3. the tenant middleware sets `app.school_id` to it.
- **From then on they see and change only that school.** `Gate::before` gives them every permission inside it.
- **Cross-school reporting** is out of scope. When it is needed, it will go through a separate read-only role or
  aggregate views, never through `comedor_app`.

## 3. Balance in meal units and an immutable ledger

**Decision:** the balance is a number of **meals**, not of money.
- If a guardian paid for 20 meals at 12,000 each, the student has 20 meals, even if the price rises to 13,000.
- The school never deals with fractional balances ("4,000 left").

**Who guarantees what:**
- **The database guarantees money consistency:** ledger, balances, top-up states, currencies and isolation between
  schools. No bug or forgotten check in the application can break them.
- **The application guarantees authorization:** whether this user may do this. It checks the permission
  (`movements.adjust`, `movements.reverse`, `top_ups.approve`, `top_ups.override_price`...) **before** calling a
  money function. The database does not know permissions.

**The ledger (`account_movements`):**
- **No movement without a function (Phase 0.1).** `comedor_app` has **no `INSERT`** on `account_movements`.
  Movements are created only by these `SECURITY DEFINER` functions:

  | Function | Movement | Permission checked by the app |
  |---|---|---|
  | `fn_register_meal_consumption(student_id, key, consumed_at)` | `CONSUMPTION` | `pos.register_meal` |
  | `fn_approve_top_up(top_up_id, key)` | `PURCHASE` | `top_ups.approve` |
  | `fn_reverse_movement(movement_id, reason, key)` | `REVERSAL` | `movements.reverse` |
  | `fn_adjust_balance(student_id, quantity, reason, key)` | `ADJUSTMENT` (quantity ≠ 0) | `movements.adjust` |
  | `fn_refund(student_id, quantity, reason, key)` | `REFUND` (quantity > 0 meals out) | `movements.adjust` |

  - **Every function:**
    - requires a school context (`NO_SCHOOL_CONTEXT`) **and** a user context (`NO_USER_CONTEXT`);
    - filters explicitly by the current school;
    - takes the acting user from `app.user_id`. There is no user parameter that could be spoofed;
    - is idempotent: the same key returns the original movement with `was_duplicate = true`.
  - **Value of one meal:**
    - an adjustment is valued at today's price;
    - a refund at the latest purchase price of that account, which is what the guardian paid, falling back to
      today's price.
- **It is append-only.** A trigger rejects `UPDATE`, `DELETE` and `TRUNCATE`, even for the table owner, with the
  code `IMMUTABLE_RECORD`.
  - Mistakes are corrected with new movements: `REVERSAL` undoes an earlier one, `ADJUSTMENT` corrects with a
    reason.
- **Accounts are created automatically** by an `AFTER INSERT` trigger on `students`. The application cannot insert
  accounts.
- **Each movement stores:**
  - `quantity_units`: signed, positive in and negative out;
  - `currency_code` + `unit_price_minor`: the value of **one** meal at that moment (§5);
  - `total_amount_minor`: a generated column, `quantity_units * unit_price_minor`;
  - `balance_after_units`: the balance after the movement;
  - `account_sequence`: 1, 2, 3... per account.

**Movement types** (stored as English codes; the UI translates them through `lang/*/app.php`):

| Type | Quantity | Requires |
|---|---|---|
| `PURCHASE` | > 0 | `top_up_id`. The top-up must be `APPROVED`, with the same account, quantity, unit price and currency (`TOP_UP_NOT_APPROVED` / `TOP_UP_MISMATCH`, checked by the insert trigger on **any** path). A top-up is credited once |
| `CONSUMPTION` | exactly −1 | `consumed_on` and `meal_price_id`. One per student per day (§4) |
| `ADJUSTMENT` | ≠ 0 | `reason` |
| `REVERSAL` | the opposite of the original | `reverses_movement_id` and `reason`. A movement is reversed once; a reversal is never reversed |
| `REFUND` | < 0 | `reason`. Meals paid back to the guardian in money |

**Where the balance lives:** in the latest movement (`balance_after_units`), never in a column of `accounts`. The
balance is never edited: only rows are added.
- **A `BEFORE INSERT` trigger builds every movement.** It locks the account (`SELECT ... FOR UPDATE`), reads the
  last movement, sets `account_sequence + 1` and computes the balance. **It ignores whatever the caller sends** in
  those two columns, so no insertion path, including the owner's console, can break the balance chain. It also
  checks a `PURCHASE` against its top-up.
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

**`fn_register_meal_consumption(student_id, idempotency_key, consumed_at = now())`**, step by step:
1. Requires a school and a user context (`NO_SCHOOL_CONTEXT`, `NO_USER_CONTEXT`).
   - `consumed_at` must lie within **[now − 12 hours, now + 2 minutes]**. Otherwise it raises
     `CONSUMED_AT_OUT_OF_RANGE`.
   - The 2 minutes absorb clock skew between the POS and the server. The 12 hours let a till that lost connection
     during lunch send that day's meals afterwards.
   - **Phase 4 (offline POS) will widen this with an explicit synchronisation mechanism:** batches recorded
     offline, signed by the device and with their own audit trail. Relaxing this check is not the way.
2. Locks the student's account with `SELECT ... FOR UPDATE`. Two tills scanning the same student at the same time
   are served one after the other.
3. **Idempotency:** if the key exists and belongs to a consumption of the same student, it returns that movement
   with `was_duplicate = true` and charges nothing again. If the key was used for another operation, it raises
   `IDEMPOTENCY_KEY_REUSED`. The check runs **after** the lock, so a concurrent retry sees the first attempt.
4. No other consumption that day. Otherwise `ALREADY_CONSUMED_TODAY`.
5. Balance > 0. Otherwise `INSUFFICIENT_BALANCE`.
6. Takes the meal price in force that day. If there is none, `NO_ACTIVE_PRICE`.
7. Inserts the `CONSUMPTION`; the trigger computes the balance.

It is `SECURITY DEFINER` and filters every query by the current school, so it cannot charge a student of another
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

**Top-up state machine (trigger `fn_top_ups_state_machine`, Phase 0.1):**

```
            ┌──────────► APPROVED ──(only after its PURCHASE was reversed)──► VOIDED
 PENDING ───┼──────────► REJECTED
            └──────────► VOIDED
```

- **Every top-up is inserted as `PENDING`.** Any other status on insert raises `INVALID_TOP_UP_TRANSITION`.
- **Price:** `unit_price_minor` must be the meal price in force **today in the school's time zone**. If it is
  omitted, the trigger fills it in; if it differs, `TOP_UP_PRICE_MISMATCH`.
  - **Exception:** a user with the permission `top_ups.override_price` may set another price. The application
    checks that permission and sets `price_overridden = true`; the database then only requires the price to be
    > 0 and keeps the flag for audit.
- **Transitions:** any other transition raises `INVALID_TOP_UP_TRANSITION`.
- **Outside `PENDING`, a top-up is locked:** `account_id`, `quantity_units`, `unit_price_minor`,
  `price_overridden`, `currency_code` and `channel` cannot change (`TOP_UP_LOCKED`).
- **`fn_approve_top_up(top_up_id, key)`** does the transition and creates the `PURCHASE` in the same transaction.
  - It is idempotent: the same key, or approving an already approved top-up, returns the existing `PURCHASE`.
  - **Approving by a plain `UPDATE` cannot commit:** a deferred constraint trigger raises
    `TOP_UP_APPROVED_WITHOUT_PURCHASE` at `COMMIT`.
- **Voiding an approved top-up** is a two-step operation that leaves a trail: `fn_reverse_movement` on its
  `PURCHASE`, then `UPDATE status = 'VOIDED'`.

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
   4. if the payment was approved and the amount and currency match, in **one transaction**:
      - `gateway_payments` becomes `APPROVED`;
      - the webhook sets `app.user_id` to a dedicated system user and calls
        `fn_approve_top_up(top_up_id, '<gateway>:<transaction_id>')`;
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
- **Top-up permissions:** `top_ups.approve` (credits the meals; cashiers have it, for cash) and
  `top_ups.override_price` (sets a non-standard price; school admins only).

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
- **Since 2026-12-03 the token is also stored encrypted** (`token_encrypted`, Laravel `Crypt` with `APP_KEY`),
  only so the **same** sticker can be printed again. Lookups still use the hash.
  - Reprinting (`qr_tokens.print`) invalidates nothing; reissuing (`qr_tokens.manage`, loss or theft) revokes the
    current token and issues a new one.
  - The ciphertext is written once and never changes. The audit trail never stores it.
  - The trade-off: a leak of the database **and** of `APP_KEY` together would expose the active tokens. The
    database alone still cannot produce valid QRs. Rotate `APP_KEY` with `APP_PREVIOUS_KEYS`, or every sticker has
    to be reissued.
  - Tokens issued before 2026-12-03 have no ciphertext and must be reissued once to be printable.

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

## 13b. Phase 1 (presentation demo, 2026-12-02)

Migration `20261202000001_demo-features.sql` adds the following. Every item still follows the rules above; the
open decisions are in [ASSUMPTIONS.md](ASSUMPTIONS.md).

- **Users are created only by `fn_create_school_user(email, name, role_code)`** (`SECURITY DEFINER`).
  - It creates the user and its first role in the current school, in one transaction.
  - An existing email only receives the role.
  - `comedor_app` has no `INSERT` on `users`, and the "visible to its creator" rule of Phase 0.1 was reverted
    (architect decision).
- **A system user, `system@comedor-escolar.invalid`,** is inactive and has no password. It is `app.user_id` when a
  payment webhook approves a top-up (`fn_system_user_id()`).
- **Role `treasurer`:** cash and transfer top-ups, approval, adjustments, refunds and reports. Cashiers also got
  `movements.reverse` here; on 2026-12-03 it was narrowed to `movements.reverse_own_today` (§13c).
- **Regional settings:** `schools.min_top_up_units` and the meal service window (`service_starts_at` /
  `service_ends_at`).
- **`low_balance_alerts`:**
  - append-only, with RLS;
  - `UNIQUE (student_id, alert_date)` limits it to one e-mail per student and school-local day;
  - the POS inserts the row, and only when the insert succeeds does it queue `SendLowBalanceAlert`.
- **Gateway code `demo`:** `DemoGateway` is the simulated checkout. It builds a signed webhook and feeds it to the
  same pipeline as Wompi (`PaymentService::handleWebhook`).

**Request context in Laravel.** The `web` middleware runs in this order:
1. `ResetDatabaseContext` clears `app.*`;
2. the session and the auth provider run; the provider sets `app.user_id`;
3. `SetCurrentSchool` sets `app.school_id` and the audit data;
4. `SetLocale` picks the language.

`SetCurrentSchool` and `SetLocale` have **priority over `SubstituteBindings`**, because route model binding
queries tables under RLS.

**Money calls run in `DB::transaction`.** Inside an outer transaction that becomes a savepoint, so a business error
(for example `ALREADY_CONSUMED_TODAY`) never poisons the request's transaction.

## 13c. Post-demo corrections (2026-12-03)

Migration `20261203000001_post-demo.sql`; decisions in [ASSUMPTIONS.md](ASSUMPTIONS.md) ("Decided") and the role
matrix in [PERMISSIONS.md](PERMISSIONS.md).

- **QR reprint vs reissue:** §10.
- **Reversals have two levels, enforced in `fn_reverse_movement`:**
  - `movements.reverse` reverses anything;
  - `movements.reverse_own_today` (cashiers) reverses only the caller's own movements recorded on the current
    school day. Otherwise `REVERSAL_ONLY_OWN` or `REVERSAL_ONLY_TODAY`, and `REVERSAL_NOT_ALLOWED` without
    either permission;
  - the check runs after the idempotent replay, so retrying an accepted reversal never fails.
  - `fn_current_user_has_permission(code)` mirrors `User::permissionCodes()` + `Gate::before` inside the database.
- **Bank transfers** always start `PENDING`:
  - `transfer_reference` is required (CHECK), and an optional proof file lives on the private disk
    (`receipt_path`);
  - treasury approves (`fn_approve_top_up`) or rejects with a reason (CHECK), recording `reviewed_by` and
    `reviewed_at`;
  - reference and proof are frozen once the top-up leaves `PENDING` (trigger);
  - the screen is "Transfers to verify" (`top_ups.verify_transfers`).
- **Gateway commission per school** (`schools.gateway_fee_mode`):
  - `SCHOOL_ABSORBS` (default): the guardian pays the meals;
  - `GUARDIAN_PAYS`: the amount charged is grossed up so that, after the gateway's fee, the school receives the
    full value of the meals;
  - `gateway_payments.fee_minor` records it, with `amount_minor` = meals + fee. The webhook still checks the
    amount against `amount_minor`.
- **Top-up shortcuts per school** (`schools.top_up_shortcuts`, JSONB): fixed quantities, plus "rest of the month"
  (Monday to Friday from today, without public holidays).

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

## 15. Pending

- Tenant middleware: sets `CurrentSchool`, `app.school_id`, `app.user_login`, `app.ip_address` and
  `app.user_agent` per request, after `ResetDatabaseContext` and **before** `SetLocale`. `app.user_id` is
  already set by the auth provider.
- A system user for webhooks (`app.user_id` when a gateway approves a top-up).
- Phase 4: offline POS with an explicit synchronisation mechanism (see §4, `CONSUMED_AT_OUT_OF_RANGE`).
- Services: consumption, top-up, reversal, QR and payments; the rest of `PaymentGateway`.
- An artisan command to set passwords (asked for hidden).
- Login (Breeze, adapted), POS, PWA portal, administration panel and the regional settings screen.
- The low-balance alert channel, the student photo policy and cross-school reporting.
