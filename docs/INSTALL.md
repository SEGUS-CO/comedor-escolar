# Installation (development)

*[Leer en español](INSTALL.es.md)*

## Requirements

- **PHP 8.4** with the extensions `intl`, `pdo_pgsql` and `mbstring`.
- **Composer 2** and **Node 22**.
- **PostgreSQL 18** (16 or later works for development). The easiest way to get it is Docker (`docker-compose.yml`).
- **[dbmate](https://github.com/amacneil/dbmate)**. Installation options are listed in
  [DATABASE.md](DATABASE.md#installing-dbmate).

## 1. Code and dependencies

```bash
git clone <repository-url> comedor-escolar
cd comedor-escolar
composer install
npm install --ignore-scripts
npm run build
cp .env.example .env
php artisan key:generate
```

## 2. Database

### Option A: Docker (recommended)

```bash
docker compose up -d        # PostgreSQL 18 on 127.0.0.1:55432, local throwaway data
psql -h 127.0.0.1 -p 55432 -U postgres -v db=comedor_escolar_dev -f db/bootstrap/create-roles-and-database.sql
psql -h 127.0.0.1 -p 55432 -U postgres -c '\password comedor_owner'
psql -h 127.0.0.1 -p 55432 -U postgres -c '\password comedor_app'
```

### Option B: an existing PostgreSQL server

Run the same three `psql` commands against your server, as a superuser.

### Then, in both cases

1. Edit `.env`:
   - `DB_HOST`, `DB_PORT`, and `DB_PASSWORD` = the `comedor_app` password;
   - `DATABASE_URL`, with the `comedor_owner` password.
2. Run:

```bash
dbmate up                                                     # schema
set -a; . ./.env; set +a
psql "$DATABASE_URL" -v ON_ERROR_STOP=1 -f db/seeds/demo.sql  # fictitious demo school (optional)
```

The demo school uses COP, Spanish, Colombia and America/Bogota. Its demo QR tokens are `demo-qr-0001` to
`demo-qr-0020`.

## 3. Run

```bash
composer dev      # web server, logs and Vite
```

## 4. Tests

```bash
composer test     # creates, migrates, tests and drops a throwaway database
```

See [DATABASE.md](DATABASE.md#tests-composer-test) for what it runs and how to point it at another server.
