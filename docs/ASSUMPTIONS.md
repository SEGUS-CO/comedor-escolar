# Assumptions (night of 2026-12-02, presentation demo)

These decisions were taken without asking, because the work ran unattended. Each entry says **what** was assumed,
**why**, and **what to confirm**. The night report (`NIGHT_REPORT.md`) summarises them in Spanish.

## Decided after the demo (2026-12-03)

The product owner corrected these assumptions. They are implemented in migration `20261203000001_post-demo.sql`
(see `POST_DEMO_REPORT.md`, ARCHITECTURE §13c and `PERMISSIONS.md`).

| Was | Decision |
|---|---|
| A6 "mes" = 20, "año escolar" = 200, fixed in config | **Shortcuts are configurable per school** (label + quantity), plus "rest of the month" = school days left (Monday to Friday, from today inclusive, **no public holidays yet**) |
| B1 treasurer permissions | **Listed in `PERMISSIONS.md`.** Treasury has no `pos.register_meal`; cashiers have no `settings.*` and no `reports.export` (new permission) |
| B2 cashiers get `movements.reverse` | **Cashiers reverse only their own movements of the same school day** (`movements.reverse_own_today`); later, only `movements.reverse` (treasury/admin). Enforced in `fn_reverse_movement` too |
| D1 printing stickers reissues the tokens | **Reprint never invalidates.** The token is also stored encrypted; "print" (`qr_tokens.print`) and "reissue" for loss or theft (`qr_tokens.manage`) are separate actions |
| E1 every treasury top-up approved at once | **Cash: approved at once. Transfers: always PENDING**, with a required bank reference and an optional proof (image/PDF, private storage). Treasury approves or rejects them on "Transfers to verify" |
| E3 the school absorbs the gateway fee | **Per school:** the school absorbs it (default) or the guardian pays it (added to the total before paying) |

### New assumptions of the post-demo work

| # | Assumption | Why | Confirm |
|---|---|---|---|
| P1 | Stored fee-mode codes are **`SCHOOL_ABSORBS` / `GUARDIAN_PAYS`** (the request said ABSORBE_COLEGIO / LA_PAGA_ACUDIENTE); the UI shows them in Spanish | Stored values are English UPPER_CASE codes (project rule) | — |
| P2 | **GUARDIAN_PAYS grosses up:** the charge is the smallest amount whose estimated commission still leaves the school the full meals value. The estimate uses `config/payments.php` rates and ignores VAT on the commission | "La paga el acudiente" means the school receives the whole price | Real Wompi rates and whether their VAT must be added |
| P3 | The **demo gateway now shows example rates** (2.65 % + $700), only so the setting is visible. It still charges nothing | A zero fee made the setting invisible in presentations | — |
| P4 | Printing a student **with no active QR at all** issues their first token (with `qr_tokens.print`) | It invalidates nothing, which is what separates print from reissue | Or require `qr_tokens.manage` for a first token |
| P5 | Tokens issued **before 2026-12-03 have no ciphertext** and must be reissued once to be printable. `demo:setup` attaches the ciphertext to the demo tokens (`DEMO-A001`…) | The clear token was never stored, so it cannot be recovered | Plan a one-time reissue for real schools (none in production yet) |
| P6 | **Encrypted token = trade-off:** a leak of the database **and** `APP_KEY` would expose active tokens. Rotating `APP_KEY` needs `APP_PREVIOUS_KEYS` or a mass reissue | The only way to reprint the same sticker | Accept, or keep reprint for admins only |
| P7 | "**Same day**" for a cashier reversal is the movement's recording time (`created_at`) in the school's time zone | Works for meals and cash top-ups alike | — |
| P8 | Reissue by **grade** asks to **type the grade name** (second confirmation). There is no "reissue the whole school" action | A whole school is never lost at once | — |
| P9 | The sticker sheet is **3 columns × 7 rows** (letter); the start position (row, column) skips that many cells on the first sheet | Matches the previous layout (3.1 cm stickers) | The school's real label paper (D2) |
| P10 | **Transfers are recorded with `top_ups.cash`** (so a cashier can record one, still pending). `top_ups.approve` now means cash only; transfers need `top_ups.verify_transfers` (checked by the application; `fn_approve_top_up` was not changed, to leave the money core intact) | Smallest change that separates the two approvals | Move the transfer check into the database later? |
| P11 | **Proof of transfer:** JPG/PNG/WEBP/PDF up to 5 MB on Laravel's private `local` disk (`storage/app/private/transfer-receipts/<school>/`). It is only served to `top_ups.verify_transfers` | Never public | **Backups must include `storage/app/private`** (docs/DEPLOY.md) |
| P12 | Transfers recorded **before** this migration get the reference `NOT-RECORDED` (and rejected ones a placeholder reason) so the new CHECK constraints can be valid | Constraints are not left `NOT VALID` | — |
| P13 | Shortcut **labels are free text** typed by the school, so they are not translated. Without a list, the defaults are 1, 5, 10, 20, rest of the month, school year (200, `config/comedor.php`) | Each school names its own packages | — |
| P14 | **Permissions of the new codes:** `qr_tokens.print` → school_admin; `top_ups.verify_transfers` and `reports.export` → school_admin and treasurer; `movements.reverse_own_today` → cashier | — | `PERMISSIONS.md` |

## Data and seeds

| # | Assumption | Why | Confirm |
|---|---|---|---|
| A1 | **Two seeds:** `db/seeds/demo.sql` (20 students) stays the **test** fixture; the new `db/seeds/presentation.sql` (60 students, "Colegio Demo") is loaded by `demo:setup` | The 86 database checks and the PHP tests are written against `demo.sql`. Rewriting them overnight risked weakening the money core | Keep both, or move the tests to the presentation seed later |
| A2 | **Historical meals in the presentation seed are inserted directly as `comedor_owner`**, not through `fn_register_meal_consumption` | The function accepts only the last 12 hours (Phase 0.1 rule); three weeks of history are older. The ledger trigger still enforces every rule on those rows | Acceptable for demo data only |
| A3 | **Historical PURCHASE movements carry today's `created_at`**, because the ledger trigger forces `now()`. The business date of a top-up is `top_ups.created_at`, which the seed back-dates; the student page and the top-up reports use it | Weakening the trigger to fake dates was not an option | Fine for a demo; real data never has this issue |
| A4 | **Predictable QR tokens `DEMO-A001` … `DEMO-A060` exist only in the presentation database**, so the POS can be demonstrated without a scanner (type the code + Enter) | A live demo without printed stickers | Never load `presentation.sql` in production (the command refuses anyway) |
| A5 | **The school language is `es`**, not `es_CO` | Supported UI locales are `en`/`es`; `Money` combines the language with the school country, so amounts still format as `es_CO` ("$ 12.000") | — |
| A6 | ~~Superseded 2026-12-03~~ Presentation shortcuts: **"mes" = 20 meals, "año escolar" = 200 meals** (`config/comedor.php`) | School days in a month and in a Colombian school year (approx.) | Real numbers per school, maybe a per-school setting |

## Roles, permissions and users

| # | Assumption | Why | Confirm |
|---|---|---|---|
| B1 | ~~Decided 2026-12-03, see PERMISSIONS.md~~ **New role `treasurer`:** `top_ups.cash/view/approve`, `students.view`, `reports.view`, `movements.adjust`, `movements.reverse` | The demo needs a `tesoreria@demo.test` user | The exact permission list |
| B2 | ~~Superseded 2026-12-03~~ **Cashiers also get `movements.reverse`** | The POS "reverse last" button is meant for the till that made the mistake | Or keep it for treasurers/admins only |
| B3 | **`fn_create_school_user` with an existing email only adds the role** (no new account). It therefore tells a school admin that the email exists | A guardian with children in two schools must have ONE account | Acceptable disclosure? Alternative: invitation flow |
| B4 | **No "set password" screen:** new users choose their password with "Forgot your password?" (mail goes to the log in local) | Fastest secure path; passwords never travel by admin hands | An invitation e-mail in Phase 1 proper |
| B5 | **No school switcher in the UI** (the `school.switch` route exists). Platform admins land on the first school | Not needed for a single-school demo | UI for multi-school users |
| B6 | **A school admin cannot remove their own roles** (lock-out protection) | — | — |

## Point of sale and alerts

| # | Assumption | Why | Confirm |
|---|---|---|---|
| C1 | **Business errors come back as HTTP 200 with `status=error`.** The browser retries **only** network or HTTP failures, always with the same UUID key | So a retry can never be confused with a business rejection | — |
| C2 | **Low-balance alert:** sent only after a **POS meal** leaves the balance at or below the threshold, at most once per student and school-local day, to guardians with `receives_alerts` and an e-mail, in the guardian's language (or the school's) | The spec says "cuando un consumo deja al alumno en el umbral" | Also after adjustments/refunds? SMS/WhatsApp later? |
| C3 | **Sounds** are generated with WebAudio (no audio files) | No assets to license or ship | — |
| C4 | **Camera scanning** uses `html5-qrcode` (npm), loaded only when the button is pressed. Browsers require HTTPS or localhost for the camera | — | Production must be HTTPS (it is, docs/DEPLOY.md) |

## QR codes

| # | Assumption | Why | Confirm |
|---|---|---|---|
| D1 | ~~Superseded 2026-12-03~~ **Printing a sticker sheet ISSUES NEW tokens** for every student on it, so their previous stickers stop working. The screen warns and requires a checkbox | The clear token is never stored (ARCHITECTURE §10): it can only be shown when issued | The school's workflow: print once per year/term, reprint individual cards |
| D2 | Sticker layout: letter size, 3 columns, 3.1 cm high, printed from the browser (no PDF) | Conventions: thermal/label printing via HTML | Exact label paper (Avery code) the school uses |

## Treasury and payments

| # | Assumption | Why | Confirm |
|---|---|---|---|
| E1 | ~~Superseded 2026-12-03~~ **A treasury top-up is approved immediately** when the user has `top_ups.approve`; otherwise it stays PENDING for someone who has it | Cash in hand is final; transfers may need checking | Should TRANSFER always wait for a second person? |
| E2 | **The double-submit guard** of the treasury form is a cache key per form (2 hours) | The database already prevents double crediting; this avoids two PENDING top-ups | — |
| E3 | ~~Superseded 2026-12-03~~ **Gateway commission is absorbed by the school.** The guardian pays exactly the meals; the portal shows the estimated commission (`config/payments.php`) | Simplest for parents; the spec asked to show the cost | Who pays the fee, and Wompi's current rates (2.65 % + $700 is a placeholder) |
| E4 | **Wompi is implemented from its public documentation but NOT tested against the sandbox** (no keys available overnight). Covered by unit tests with example payloads: integrity signature `SHA256(reference + amountInCents + currency + integritySecret)`, event checksum `SHA256(values of signature.properties + timestamp + eventsSecret)`, `amount_in_cents` = `amount_minor` for COP | — | Run one sandbox payment with `pub_test_` keys; configure the events URL `https://<domain>/webhooks/wompi` in the Wompi dashboard |
| E5 | **Wompi events have no id:** `event_id = 'wompi:' + checksum` | The unique key that makes webhooks idempotent | — |
| E6 | **A webhook with a bad signature is stored (`signature_valid = false`) and answered 401.** A webhook for an unknown reference is logged and answered 200 | ARCHITECTURE §8 | — |
| E7 | **The demo checkout calls the webhook pipeline in-process** (same code path, same signature check), not over HTTP | `php artisan serve` handles one request at a time, and an HTTP call to itself could deadlock | — |
| E8 | **Minimum online top-up:** column `schools.min_top_up_units` (default 1; 5 in the demo). It applies to the portal only, not to the treasury | — | — |
| E9 | **The receipt PDF embeds the DejaVu font (~850 KB)** | Accents and "$" render correctly | Fine |

## Settings, reports and import

| # | Assumption | Why | Confirm |
|---|---|---|---|
| F1 | **A new price closes the open price on the day it starts.** A price that would overlap another scheduled one is refused (the database `EXCLUDE` decides) | ARCHITECTURE §6 (half-open ranges) | — |
| F2 | **Reports:** a meal is valued at the day's price, and reversed meals are excluded; the movement report is by recording date (`created_at`). The Excel has a frozen header, auto-filter, numbers as numbers, dates as Excel dates and codes as text | Conventions §6 | Report list for the school's accountant |
| F3 | **Import** creates or updates **students only** (code, names, grade), up to 2000 rows. Nothing is saved while any row has an error. The CSV delimiter (`,` or `;`) and encoding (UTF-8 or Windows-1252) are detected | Excel exports from Colombia often use `;` and Windows-1252 | Guardians import (with document type) as a second step |

## Code and tooling

| # | Assumption | Why | Confirm |
|---|---|---|---|
| G1 | Minor Eloquent models use `$guarded = ['id']` instead of an explicit `$fillable` | Time; all writes go through validated controllers or database functions | Switch to explicit `$fillable` (conventions §4) |
| G2 | `TranslationsTest` checks views for hand-written text **heuristically** (any letter outside `__()` after stripping Blade and tags) | A real Blade parser is out of scope | — |
| G3 | **Breeze:** registration, e-mail verification, password confirmation and account deletion were removed. Accounts are created by the school and never deleted | Phase 0 rules | — |
| G4 | **`scripts/demo.sh` forces `QUEUE_CONNECTION=database` and `PAYMENT_GATEWAY=demo`** for its processes; `.env` keeps `sync` for development and tests | Alerts really go through a worker during the demo | — |
| G5 | **The login page shows the demo accounts only when `APP_ENV=local`** | Help during the presentation | — |
