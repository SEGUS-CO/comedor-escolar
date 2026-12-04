# Deploying to production

*[Leer en español](DEPLOY.es.md)*

This guide describes one Linux server (Ubuntu 24.04 or similar) running Nginx, PHP-FPM 8.4 and PostgreSQL 18,
deployed with `scripts/deploy.sh`.

Every name below is a **generic example**; replace it consistently everywhere, including in sudoers:
- deploy user `deploy`;
- web group `www-data`;
- application directory `/var/www/comedor-escolar`;
- domain `comedor.example.org`;
- database `comedor_escolar`.

## Overview

| Piece | Where | Who |
|---|---|---|
| Code (git checkout) | `/var/www/comedor-escolar` | owned by `deploy`, group `www-data` |
| Laravel config (`.env`, role **comedor_app**) | `/var/www/comedor-escolar/.env` | `deploy:www-data`, mode 640 |
| Deploy config (`deploy.env`, role **comedor_owner**) | `/etc/comedor-escolar/deploy.env` | `deploy:deploy`, mode 600 |
| Deploy log | `/var/log/comedor-escolar/deploy.log` | `deploy` |
| Backups | `/var/backups/comedor-escolar/` | `deploy`, mode 700 |
| Root privileges | `/etc/sudoers.d/comedor-escolar`: three exact commands | the `deploy` user |

**Two credentials, never mixed:**
- **Laravel's `.env`** has only `comedor_app`, which is subject to RLS and cannot write the ledger directly.
- **`deploy.env`** has `comedor_owner`, the schema owner. Only migrations and backups use it.

## 1. One-time server preparation

### 1.1 Packages

```bash
sudo apt install nginx php8.4-fpm php8.4-cli php8.4-pgsql php8.4-intl php8.4-mbstring php8.4-xml \
                 php8.4-curl php8.4-zip php8.4-bcmath composer git curl unzip certbot python3-certbot-nginx
# Node 22 (for the asset build) from your preferred source (NodeSource, nvm for the deploy user...).
# PostgreSQL client of the SAME major version as the server (pg_dump requirement, see section 5):
sudo apt install postgresql-client-18        # from the PGDG repository if your distribution lacks it
# dbmate: see docs/DATABASE.md, "Installing dbmate" (it must be in the deploy user's PATH)
```

### 1.2 Deploy user, umask and directories

The deploy user is a normal user. **It is not root and does not log in as root.** It belongs to the web group, so
both it and PHP-FPM can write `storage/` and `bootstrap/cache/`.

```bash
sudo adduser --disabled-password --gecos "" deploy
sudo usermod -aG www-data deploy
# umask 002: files the deploy user creates are group-writable, so PHP-FPM (www-data) can use them.
echo 'umask 002' | sudo tee -a /home/deploy/.profile

sudo install -d -m 2775 -o deploy -g www-data /var/www/comedor-escolar   # setgid: new files inherit www-data
sudo install -d -m 750  -o deploy -g deploy   /var/log/comedor-escolar
sudo install -d -m 700  -o deploy -g deploy   /var/backups/comedor-escolar
```

**PHP-FPM must use the same umask.** Otherwise the files it creates (logs, cache) are not group-writable, and
the deploy user cannot write them:

```bash
sudo systemctl edit php8.4-fpm     # add the two lines below, save
#   [Service]
#   UMask=0002
sudo systemctl restart php8.4-fpm
```

### 1.3 Clone

```bash
sudo -iu deploy
git clone <repository-url> /var/www/comedor-escolar
cd /var/www/comedor-escolar
git checkout main
```

### 1.4 Laravel `.env` (application role only)

```bash
cp .env.example .env
chmod 640 .env              # deploy:www-data — PHP-FPM reads it, nobody else
php artisan key:generate
```

Edit `.env`:
- `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://comedor.example.org`;
- `DB_HOST`, `DB_PORT`, `DB_DATABASE=comedor_escolar`, `DB_USERNAME=comedor_app`, `DB_PASSWORD=...`;
- `SESSION_SECURE_COOKIE=true`;
- **delete the `DATABASE_URL` and `DBMATE_*` lines.** Those owner credentials belong in `deploy.env` only. Laravel
  must not be able to read them.

### 1.5 `deploy.env` (schema owner)

```bash
sudo install -d -m 750 -o root -g deploy /etc/comedor-escolar
sudo install -m 600 -o deploy -g deploy /var/www/comedor-escolar/deploy/deploy.env.example /etc/comedor-escolar/deploy.env
sudo -u deploy editor /etc/comedor-escolar/deploy.env
```

Every variable is explained in [`deploy/deploy.env.example`](../deploy/deploy.env.example). `DBMATE_DATABASE_URL`
uses `comedor_owner`.

### 1.6 Database roles and first migration

The PostgreSQL superuser runs this once:

```bash
psql -h <db-host> -U postgres -v db=comedor_escolar -f db/bootstrap/create-roles-and-database.sql
psql -h <db-host> -U postgres -c '\password comedor_owner'    # → deploy.env
psql -h <db-host> -U postgres -c '\password comedor_app'      # → .env
```

Then, as `deploy`, run the first installation and migration by hand. `deploy.sh` needs a working installation to
put into maintenance mode.

```bash
cd /var/www/comedor-escolar
composer install --no-dev --optimize-autoloader --no-interaction
npm ci --no-audit --no-fund && npm run build
set -a; . /etc/comedor-escolar/deploy.env; set +a
dbmate --url "$DBMATE_DATABASE_URL" --migrations-dir db/migrations --no-dump-schema up
php artisan config:cache && php artisan route:cache && php artisan view:cache
```

**Never load `db/seeds/demo.sql` in production.**

### 1.7 sudoers: exactly three commands

`deploy.sh` needs root for three things only:
- give the web group write access to `storage/` and `bootstrap/cache/`;
- reload PHP-FPM, which clears OPcache.

Create the file with `sudo visudo -f /etc/sudoers.d/comedor-escolar`:

```sudoers
# /etc/sudoers.d/comedor-escolar — the ONLY root commands the deploy user may run.
# The arguments must match what scripts/deploy.sh runs, character for character:
# APP_DIR=/var/www/comedor-escolar (no trailing slash), WEB_GROUP=www-data, PHP_FPM_SERVICE=php8.4-fpm.
Cmnd_Alias COMEDOR_DEPLOY = \
    /usr/bin/chgrp -R www-data /var/www/comedor-escolar/storage /var/www/comedor-escolar/bootstrap/cache, \
    /usr/bin/chmod -R ug+rwX /var/www/comedor-escolar/storage /var/www/comedor-escolar/bootstrap/cache, \
    /usr/bin/systemctl reload php8.4-fpm
deploy ALL=(root) NOPASSWD: COMEDOR_DEPLOY
```

- **There is no `ALL` command, no wildcard and no shell.** Check the file with
  `sudo visudo -cf /etc/sudoers.d/comedor-escolar`.
- The script calls `sudo -n`, which never prompts. If you change `APP_DIR`, `WEB_GROUP` or `PHP_FPM_SERVICE`, change
  this file to match, or the deploy stops at that step (in maintenance mode).
- Test it as `deploy`: `sudo -n -l` lists exactly these three commands.

### 1.8 Nginx + PHP-FPM with HTTPS (Certbot)

`/etc/nginx/sites-available/comedor-escolar`:

```nginx
server {
    listen 80;
    listen [::]:80;
    server_name comedor.example.org;
    return 301 https://$host$request_uri;
}

server {
    listen 443 ssl;
    listen [::]:443 ssl;
    http2 on;
    server_name comedor.example.org;

    root /var/www/comedor-escolar/public;
    index index.php;
    charset utf-8;
    client_max_body_size 10m;

    # Written by Certbot (see below)
    ssl_certificate     /etc/letsencrypt/live/comedor.example.org/fullchain.pem;
    ssl_certificate_key /etc/letsencrypt/live/comedor.example.org/privkey.pem;
    include /etc/letsencrypt/options-ssl-nginx.conf;
    ssl_dhparam /etc/letsencrypt/ssl-dhparams.pem;

    add_header Strict-Transport-Security "max-age=31536000" always;
    add_header X-Content-Type-Options "nosniff" always;
    add_header X-Frame-Options "SAMEORIGIN" always;
    add_header Referrer-Policy "strict-origin-when-cross-origin" always;

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location = /favicon.ico { access_log off; log_not_found off; }
    location = /robots.txt  { access_log off; log_not_found off; }

    # Only the front controller is executed
    location ~ ^/index\.php(/|$) {
        fastcgi_pass unix:/run/php/php8.4-fpm.sock;
        fastcgi_split_path_info ^(.+\.php)(/.*)$;
        include fastcgi_params;
        fastcgi_param SCRIPT_FILENAME $realpath_root$fastcgi_script_name;
        fastcgi_param DOCUMENT_ROOT $realpath_root;
        fastcgi_hide_header X-Powered-By;
        internal;
    }
    location ~ \.php$ { return 404; }

    # No dotfiles (.env, .git...) except ACME challenges
    location ~ /\.(?!well-known).* { deny all; }
}
```

Enable it and get the certificate:
1. Start with only the port-80 block, without `return 301`, so Certbot can answer the challenge.
2. Run:

```bash
sudo ln -s /etc/nginx/sites-available/comedor-escolar /etc/nginx/sites-enabled/
sudo nginx -t && sudo systemctl reload nginx
sudo certbot --nginx -d comedor.example.org      # obtains the certificate and renews it automatically
sudo nginx -t && sudo systemctl reload nginx
```

### 1.9 Queue worker (systemd) and scheduler (cron)

**`/etc/systemd/system/comedor-escolar-queue.service`:**

```ini
[Unit]
Description=comedor-escolar queue worker
After=network-online.target postgresql.service
Wants=network-online.target

[Service]
User=www-data
Group=www-data
UMask=0002
WorkingDirectory=/var/www/comedor-escolar
ExecStart=/usr/bin/php artisan queue:work --sleep=3 --tries=3 --max-time=3600
Restart=always
RestartSec=5

[Install]
WantedBy=multi-user.target
```

```bash
sudo systemctl daemon-reload && sudo systemctl enable --now comedor-escolar-queue
```

- **Restarts:** `Restart=always` restarts the worker if it dies. `--max-time=3600` recycles it every hour. After
  each deploy, `php artisan queue:restart` tells it to finish the current job and exit, and systemd starts it
  again with the new code.
- **Database context:** a job runs outside any request, so a job that touches the database must set the context
  itself (`App\Support\DatabaseContext::setSchool()` / `setUser()`).
- Phase 0 has no queued jobs (`QUEUE_CONNECTION=sync`). The worker is ready for when there are.

**`/etc/cron.d/comedor-escolar`:**

```cron
SHELL=/bin/bash
PATH=/usr/local/sbin:/usr/local/bin:/usr/sbin:/usr/bin:/sbin:/bin

# Laravel scheduler, every minute, as the web user (umask 002: files stay group-writable)
* * * * *  www-data  umask 002; cd /var/www/comedor-escolar && php artisan schedule:run >> /dev/null 2>&1

# Daily database backup at 02:30 (section 5)
30 2 * * *  deploy  /var/www/comedor-escolar/scripts/backup.sh >> /var/log/comedor-escolar/backup.log 2>&1
```

## 2. Deploying: `scripts/deploy.sh`

Run it as `deploy`, from anywhere. It reads `/etc/comedor-escolar/deploy.env`, or `$DEPLOY_ENV` if set.

```bash
/var/www/comedor-escolar/scripts/deploy.sh               # normal deploy
/var/www/comedor-escolar/scripts/deploy.sh --skip-build  # backend-only change: do not rebuild assets
/var/www/comedor-escolar/scripts/deploy.sh --force       # deploy inside SERVICE_HOURS, or redeploy the same commit
```

What it does, in order:
1. **Pre-flight checks**, before anything is touched:
   - it is not root, and no other deploy is running;
   - it is outside `SERVICE_HOURS` (unless `--force`);
   - every tool is present;
   - the checkout has no local changes to versioned files.
2. Fetches `origin/$BRANCH`. If it is already there, it stops: "Nothing to deploy".
3. **Turns maintenance mode ON** and saves the current commit in `.deploy/previous_commit`.
4. Fast-forwards the code, fixes the permissions of `storage/` and `bootstrap/cache/` (sudo), runs
   `composer install --no-dev`, and builds the assets (unless `--skip-build`).
5. If migrations are pending: takes a **pre-deploy backup** (`pre-deploy_<date>_<commit>.dump`), verifies it, and
   applies the migrations with dbmate as `comedor_owner`.
6. Rebuilds the Laravel caches, reloads PHP-FPM (sudo) and restarts the queue workers.
7. **Turns maintenance mode OFF** and checks `$APP_URL/up`. `/up` only proves that Laravel boots: it does not query
   the database, and it answers 200 even in maintenance mode. That is why the release checklist (section 6) ends
   with a manual spot check.

The output is also appended to `LOG_FILE`.

### If it stops in maintenance mode

**By design, a failure leaves the site in maintenance mode.** In a system that moves money, it is safer to be down
than to serve half-deployed code. The script prints the failed step and the previous commit.
1. Read the error (`LOG_FILE`) and fix the cause: a sudoers mismatch, a missing tool, a failing migration...
2. Run the deploy again **with `--force`**. The code is often already on the target commit, and a plain run would
   say "Nothing to deploy". The script now warns about this when it sees maintenance mode on.
3. If the release itself is bad, roll back (section 4).
4. Only if you are sure the running code is consistent: `cd /var/www/comedor-escolar && php artisan up`.

## 3. Migrations: expand / contract

**A migration never breaks the code that is currently running.** During a deploy, and after a rollback, the old
code runs against the new schema:
- migrations run before PHP-FPM is reloaded;
- queue workers finish their current job with the old code;
- a code rollback keeps the migrated database.

| Phase | Deploy N (expand) | Deploy N+1 (migrate code) | Deploy N+2 or later (contract) |
|---|---|---|---|
| Add a column | add it nullable or with a default | start using it | — |
| Rename a column | add the new column and copy the data (or write both) | code reads/writes only the new column | drop the old column |
| Drop a column or table | — | code stops using it | drop it |
| Make a column NOT NULL | add it nullable, backfill | code always fills it | `SET NOT NULL` |
| New constraint | add it `NOT VALID`, fix data | — | `VALIDATE CONSTRAINT` |

- **Dropping columns or tables always happens in a later deploy** than the code that stopped using them, never in
  the same one.
- A migration that rewrites a big table, or takes a long lock, is deployed outside `SERVICE_HOURS`.
- Each migration still has its `-- migrate:down`, but in production you roll **forward** with a new migration
  (section 4).

## 4. Rollback

### Code rollback (the usual case)

The previous commit is in `.deploy/previous_commit`. Thanks to expand/contract, the previous code works with the
current schema.

```bash
cd /var/www/comedor-escolar
php artisan down --retry=60                                  # if it is not down already
git reset --hard "$(cat .deploy/previous_commit)"            # the server never has local changes
composer install --no-dev --optimize-autoloader --no-interaction --no-progress
npm ci --no-audit --no-fund && npm run build
php artisan optimize:clear
php artisan config:cache && php artisan route:cache && php artisan view:cache && php artisan event:cache
sudo -n systemctl reload php8.4-fpm
php artisan queue:restart
php artisan up
curl -fsS https://comedor.example.org/up
```

Then fix forward in `main`, with a revert or a fix commit. The next `deploy.sh` deploys `origin/main` again,
including the bad commit if it is still there.

### Restoring the pre-deploy backup (exceptional)

Restore the database **only** when a migration damaged data and a corrective migration cannot repair it. A restore
**discards everything written since the backup**, including meals served and top-ups paid. In this system that is
almost never acceptable: prefer a corrective migration.

If it has to be done:

```bash
php artisan down
sudo systemctl stop comedor-escolar-queue
# as the PostgreSQL superuser:
dropdb  -h <db-host> -U postgres comedor_escolar
createdb -h <db-host> -U postgres -O comedor_owner comedor_escolar
pg_restore -h <db-host> -U postgres --dbname=comedor_escolar --no-owner --role=comedor_owner \
           /var/backups/comedor-escolar/pre-deploy_<date>_<commit>.dump
# then: code rollback (above) to the commit that matches the restored schema
```

Record what was lost (time window, affected schools) and tell the schools.

**`dbmate rollback` is not a production tool.** The base migration's `down` section refuses to run when money
records exist (`ROLLBACK_REFUSED_MONEY_RECORDS_EXIST`), because deleting the ledger destroys accounting evidence.

## 5. Backups

`scripts/backup.sh`, run by cron every day (section 1.9):
- reads `DBMATE_DATABASE_URL`, `BACKUP_DIR` and `BACKUP_RETENTION_DAYS` from `deploy.env`;
- writes `daily_<date>.dump` (`pg_dump` custom format, mode 600, because it holds personal data of minors);
- verifies it with `pg_restore --list` and deletes daily dumps older than the retention period;
- keeps pre-deploy dumps (delete them by hand when they are no longer needed).

> **`pg_dump` must be the same major version as the PostgreSQL server, or newer.** An older `pg_dump` refuses to
> dump a newer server, and the backup would silently stop working. `backup.sh` checks the versions and fails
> loudly. When the server is upgraded, upgrade `postgresql-client-NN` on this machine first.

- **Copy the dumps off the server:** another machine or object storage, encrypted.
- **Proofs of bank transfers are files, not rows:** `storage/app/private/transfer-receipts/`. `backup.sh` does not
  copy them yet. Include that directory in the off-server copy, or the database will point to missing files
  after a restore.
- **`APP_KEY` must be backed up too** (outside the server, like the database password): the QR codes are stored
  encrypted with it so stickers can be reprinted. Without the same key, every sticker has to be reissued.
- **Test a restore at least once**, and after every PostgreSQL major upgrade: `pg_restore` into a scratch database,
  then count rows.

## 6. Demo period on the production server

A school can try the application on the real server with **fictitious** data before going live. Every page shows a
"DEMO" banner while the school is marked `is_demo`.

```bash
set -a; . /etc/comedor-escolar/deploy.env; set +a       # DBMATE_DATABASE_URL (schema owner)
cd "$APP_DIR"
psql "$DBMATE_DATABASE_URL" -X -v ON_ERROR_STOP=1 -f db/demo/1-load-demo-data.sql
psql "$DBMATE_DATABASE_URL" -X -v ON_ERROR_STOP=1 -v name='…' -v short_name='…' -v primary='#rrggbb' \
     -v accent='#rrggbb' -v font=NUNITO -f db/demo/2-demo-identity.sql   # every variable: see the file header
php artisan user:set-password admin@demo.test      # also tesoreria@, cajero@, acudiente@demo.test
```

Then log in as `admin@demo.test`, upload the logo (Settings → Identity and contact) and reissue the QR codes of the
students to print (the demo tokens `DEMO-A001`… can be typed in the POS, but cannot be reprinted on the server).

**Going live** (the demo data must not stay):

```bash
scripts/backup.sh                                      # a backup of the demo, just in case
psql "$DBMATE_DATABASE_URL" -X -v ON_ERROR_STOP=1 -v confirm=comedor_escolar -f db/demo/wipe-demo.sql
rm -rf storage/app/public/branding storage/app/private/transfer-receipts   # demo logo and receipts
php artisan cache:clear
```

Then create the real school and its first administrator, and upload the logo again.

## 7. Checklist for each release

- [ ] CI green on the commit to deploy (`composer test`, shellcheck).
- [ ] Migrations follow expand / contract; nothing drops what the running code uses.
- [ ] Outside `SERVICE_HOURS`, or `--force` with a reason.
- [ ] `scripts/deploy.sh` ends with "✅ Deploy completed".
- [ ] Spot check: login, POS lookup, one balance.
