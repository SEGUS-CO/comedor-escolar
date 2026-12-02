# Comedor Escolar — prepaid school lunches

[![tests](https://github.com/SEGUS-CO/comedor-escolar/actions/workflows/tests.yml/badge.svg)](https://github.com/SEGUS-CO/comedor-escolar/actions/workflows/tests.yml)

*[Leer en español](README.es.md)*

Free software for schools to manage their students' **prepaid lunches**. Developed by **SEGUS** and released
under the **AGPL-3.0** license.

> **Status: Phase 0.** The data model, the architecture and the application skeleton are done. There are no screens
> yet.

## What it is

Guardians buy meals in advance and students eat them at the school cafeteria.

- **The balance is counted in meals, not money.** If a guardian buys 20 meals, the student has 20 meals, even if
  the price rises later.
- **Students identify themselves with a QR code** on their ID card or on the guardian's phone.
  - The QR holds a random token, never the student's code.
  - A lost card is revoked and replaced.
- **The cashier scans the QR and one meal is deducted.** At most one meal per student per day.
- **Guardians top up online** (first payment gateway: Wompi, for COP) or in cash at the till.
- **Low-balance alerts** fire when the balance reaches a threshold each school sets (3 meals by default).
- **Several schools share one server.** Each school's data is isolated inside the database (Row Level Security).
- **International:**
  - each school has its own country, currency (ISO 4217), language and time zone;
  - the interface is available in English and Spanish.

## Who it is for

| User | What they do | Where |
|---|---|---|
| Cafeteria cashier | Scans QRs, records meals and cash top-ups | POS (point of sale) |
| Guardian | Checks balance and history, tops up online, gets alerts | Web portal installable on a phone (PWA) |
| School administration | Manages students, guardians, prices, users, regional settings and reports | Administration panel |

## Technology

| Piece | Version |
|---|---|
| PHP | 8.4 (extensions `intl`, `pdo_pgsql`, `mbstring`) |
| Laravel | 13 |
| PostgreSQL | 18 in production (16+ for development) |
| Migrations | [dbmate](https://github.com/amacneil/dbmate): plain SQL, independent of Laravel |
| Front end | Blade + Tailwind CSS 3 + Alpine.js, built with Vite (Node 22) |

## Installing

See **[docs/INSTALL.md](docs/INSTALL.md)**. The short version, with Docker for the database:

```bash
composer install && npm install --ignore-scripts && npm run build
cp .env.example .env && php artisan key:generate
docker compose up -d          # PostgreSQL 18 on 127.0.0.1:55432
composer test                 # full test suite on a throwaway database
```

> This project **never** uses `php artisan migrate`. The schema lives in `db/migrations/` and dbmate applies it.

## Documentation

| Document | Content |
|---|---|
| [docs/INSTALL.md](docs/INSTALL.md) | Installation |
| [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md) | Design decisions |
| [docs/DATABASE.md](docs/DATABASE.md) | Database, migrations, roles and tests |
| [docs/DEMO.md](docs/DEMO.md) | Presentation demo (`scripts/demo.sh`), accounts and script (Spanish) |
| [docs/DEPLOY.md](docs/DEPLOY.md) | Production server setup, deploy, backups and rollback |
| [docs/PHASE0_SUMMARY.md](docs/PHASE0_SUMMARY.md) | Phase 0 summary with the full DDL |
| [CONTRIBUTING.md](CONTRIBUTING.md) | How to contribute |

## License

Copyright © 2026 SEGUS.

This program is free software: you can redistribute it and/or modify it under the terms of the **GNU Affero
General Public License version 3**, as published by the Free Software Foundation. See [`LICENSE`](LICENSE).

The AGPL requires that, if you offer this system as a service over a network (for example, to other schools),
you make the source code, including your changes, available to its users.
