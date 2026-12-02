# Instalación (desarrollo)

*[Read in English](INSTALL.md)*

## Requisitos

- **PHP 8.4** con las extensiones `intl`, `pdo_pgsql` y `mbstring`.
- **Composer 2** y **Node 22**.
- **PostgreSQL 18** (para desarrollo sirve la 16 o superior). Lo más fácil es usar Docker (`docker-compose.yml`).
- **[dbmate](https://github.com/amacneil/dbmate)**. Las opciones de instalación están en
  [DATABASE.md](DATABASE.md#installing-dbmate).

## 1. Código y dependencias

```bash
git clone <url-del-repositorio> comedor-escolar
cd comedor-escolar
composer install
npm install --ignore-scripts
npm run build
cp .env.example .env
php artisan key:generate
```

## 2. Base de datos

### Opción A: Docker (recomendada)

```bash
docker compose up -d        # PostgreSQL 18 en 127.0.0.1:55432, datos locales desechables
psql -h 127.0.0.1 -p 55432 -U postgres -v db=comedor_escolar_dev -f db/bootstrap/create-roles-and-database.sql
psql -h 127.0.0.1 -p 55432 -U postgres -c '\password comedor_owner'
psql -h 127.0.0.1 -p 55432 -U postgres -c '\password comedor_app'
```

### Opción B: un servidor PostgreSQL existente

Corre los mismos tres comandos `psql` contra tu servidor, como superusuario.

### Después, en los dos casos

1. Edita `.env`:
   - `DB_HOST`, `DB_PORT`, y `DB_PASSWORD` = la contraseña de `comedor_app`;
   - `DATABASE_URL`, con la contraseña de `comedor_owner`.
2. Corre:

```bash
dbmate up                                                     # esquema
set -a; . ./.env; set +a
psql "$DATABASE_URL" -v ON_ERROR_STOP=1 -f db/seeds/demo.sql  # colegio de prueba ficticio (opcional)
```

El colegio de prueba usa COP, español, Colombia y America/Bogota. Sus tokens QR de prueba van de `demo-qr-0001` a
`demo-qr-0020`.

## 3. Ejecutar

```bash
composer dev      # servidor web, logs y Vite
```

## 4. Pruebas

```bash
composer test     # crea, migra, prueba y borra una base desechable
```

Ver [DATABASE.md](DATABASE.md#tests-composer-test) para saber qué corre y cómo apuntarlo a otro servidor.
