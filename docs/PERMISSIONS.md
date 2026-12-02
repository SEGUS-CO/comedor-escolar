# Permissions (role × permission)

The code asks for **permissions**, never for roles (`can:` middleware, `@can`, `Gate`). Roles are bundles of
permissions stored in the database (`roles`, `permissions`, `role_permissions`). `platform_admin` passes every
check (`Gate::before`) and is not listed. A user's permissions are those of their active roles **in the current
school**.

This table is the state after migration `20261203000001_post-demo.sql`. `tests/Feature/PermissionsDocTest.php`
fails if it drifts from the database.

<!-- permissions-table:start -->
| Permission | What it allows | school_admin | treasurer | cashier | guardian |
|---|---|:-:|:-:|:-:|:-:|
| `guardian_portal.access` | Use the guardian portal |  |  |  | ✓ |
| `movements.reverse` | Reverse any movement | ✓ | ✓ |  |  |
| `movements.adjust` | Record balance adjustments and refunds | ✓ | ✓ |  |  |
| `movements.reverse_own_today` | Reverse own movements of the same school day |  |  | ✓ |  |
| `pos.access` | Use the point of sale | ✓ |  | ✓ |  |
| `pos.register_meal` | Record a meal | ✓ |  | ✓ |  |
| `prices.manage` | Manage meal prices | ✓ |  |  |  |
| `qr_tokens.manage` | Issue, reissue (revoke and replace) and revoke QR codes | ✓ |  |  |  |
| `qr_tokens.print` | Print the current QR sticker again (invalidates nothing) | ✓ |  |  |  |
| `reports.view` | View reports | ✓ | ✓ |  |  |
| `reports.export` | Export reports to Excel | ✓ | ✓ |  |  |
| `schools.manage` | Configure the school | ✓ |  |  |  |
| `settings.regional` | Edit regional settings (country, currency, language, time zone) | ✓ |  |  |  |
| `students.view` | View students | ✓ | ✓ | ✓ |  |
| `students.manage` | Create and edit students and guardians | ✓ |  |  |  |
| `top_ups.cash` | Record top-ups at the till or treasury (cash; transfers stay pending) | ✓ | ✓ | ✓ |  |
| `top_ups.view` | View top-ups | ✓ | ✓ | ✓ |  |
| `top_ups.approve` | Approve cash top-ups (credits the meals) | ✓ | ✓ | ✓ |  |
| `top_ups.override_price` | Set a top-up price different from the current meal price | ✓ |  |  |  |
| `top_ups.verify_transfers` | Approve or reject bank-transfer top-ups after checking the bank | ✓ | ✓ |  |  |
| `users.manage` | Manage school users | ✓ |  |  |  |
<!-- permissions-table:end -->

## Rules worth knowing

- **Treasury does not record meals.** `treasurer` has no `pos.access` or `pos.register_meal`.
- **Cashiers configure nothing and export nothing.** `cashier` has no `settings.regional`, `schools.manage`,
  `prices.manage`, `users.manage`, `reports.view` or `reports.export`.
- **Reversals have two levels**, and the database enforces both (`fn_reverse_movement`):
  - `movements.reverse_own_today` (cashier): only movements the same user recorded, on the same school day
    (school time zone). Otherwise `REVERSAL_ONLY_OWN` / `REVERSAL_ONLY_TODAY`;
  - `movements.reverse` (treasurer, school_admin): any movement, any day.
- **Bank transfers** are recorded with `top_ups.cash` (the screen "New top-up") but always stay `PENDING`.
  Only `top_ups.verify_transfers` (treasurer, school_admin) approves or rejects them, after checking the bank.
  `top_ups.approve` alone (cashier) approves cash only.
- **QR codes:** `qr_tokens.print` prints the current sticker again and invalidates nothing;
  `qr_tokens.manage` issues, **reissues** (loss or theft: the old sticker stops working) and revokes.
- **Settings:** `settings.regional` (country, currency, language, time zone, thresholds),
  `prices.manage`, `schools.manage` (top-ups and payments: gateway fee mode, shortcuts), `users.manage`.
