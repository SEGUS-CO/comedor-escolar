# Despliegue a producción

*[Read in English](DEPLOY.md)*

Esta guía describe un servidor Linux (Ubuntu 24.04 o similar) con Nginx, PHP-FPM 8.4 y PostgreSQL 18, que se
despliega con `scripts/deploy.sh`.

Todos los nombres son **ejemplos genéricos**; reemplázalos de forma consistente en todas partes, también en sudoers:
- usuario de deploy `deploy`;
- grupo web `www-data`;
- directorio de la aplicación `/var/www/comedor-escolar`;
- dominio `comedor.example.org`;
- base de datos `comedor_escolar`.

## Panorama

| Pieza | Dónde | Quién |
|---|---|---|
| Código (checkout de git) | `/var/www/comedor-escolar` | dueño `deploy`, grupo `www-data` |
| Configuración de Laravel (`.env`, rol **comedor_app**) | `/var/www/comedor-escolar/.env` | `deploy:www-data`, modo 640 |
| Configuración de deploy (`deploy.env`, rol **comedor_owner**) | `/etc/comedor-escolar/deploy.env` | `deploy:deploy`, modo 600 |
| Log del deploy | `/var/log/comedor-escolar/deploy.log` | `deploy` |
| Respaldos | `/var/backups/comedor-escolar/` | `deploy`, modo 700 |
| Privilegios de root | `/etc/sudoers.d/comedor-escolar`: tres comandos exactos | el usuario `deploy` |

**Dos credenciales que nunca se mezclan:**
- **El `.env` de Laravel** solo tiene `comedor_app`, que está sujeto a RLS y no puede escribir el libro
  directamente.
- **`deploy.env`** tiene `comedor_owner`, el dueño del esquema. Solo lo usan las migraciones y los respaldos.

## 1. Preparación única del servidor

### 1.1 Paquetes

```bash
sudo apt install nginx php8.4-fpm php8.4-cli php8.4-pgsql php8.4-intl php8.4-mbstring php8.4-xml \
                 php8.4-curl php8.4-zip php8.4-bcmath composer git curl unzip certbot python3-certbot-nginx
# Node 22 (para compilar los assets) desde la fuente que prefieras (NodeSource, nvm del usuario deploy...).
# Cliente de PostgreSQL de la MISMA versión mayor que el servidor (requisito de pg_dump, ver sección 5):
sudo apt install postgresql-client-18        # del repositorio PGDG si tu distribución no lo trae
# dbmate: ver docs/DATABASE.md, "Installing dbmate" (debe quedar en el PATH del usuario deploy)
```

### 1.2 Usuario de deploy, umask y directorios

El usuario de deploy es un usuario normal: **no es root ni entra como root**. Pertenece al grupo web, así que tanto
él como PHP-FPM pueden escribir en `storage/` y `bootstrap/cache/`.

```bash
sudo adduser --disabled-password --gecos "" deploy
sudo usermod -aG www-data deploy
# umask 002: lo que crea el usuario deploy queda escribible por el grupo (PHP-FPM, www-data).
echo 'umask 002' | sudo tee -a /home/deploy/.profile

sudo install -d -m 2775 -o deploy -g www-data /var/www/comedor-escolar   # setgid: los archivos nuevos heredan www-data
sudo install -d -m 750  -o deploy -g deploy   /var/log/comedor-escolar
sudo install -d -m 700  -o deploy -g deploy   /var/backups/comedor-escolar
```

**PHP-FPM debe usar la misma umask.** Si no, lo que crea (logs, caché) no queda escribible por el grupo y el usuario
de deploy no puede escribirlo:

```bash
sudo systemctl edit php8.4-fpm     # agrega las dos líneas de abajo y guarda
#   [Service]
#   UMask=0002
sudo systemctl restart php8.4-fpm
```

### 1.3 Clon

```bash
sudo -iu deploy
git clone <url-del-repositorio> /var/www/comedor-escolar
cd /var/www/comedor-escolar
git checkout main
```

### 1.4 `.env` de Laravel (solo el rol de aplicación)

```bash
cp .env.example .env
chmod 640 .env              # deploy:www-data — lo lee PHP-FPM, nadie más
php artisan key:generate
```

Edita `.env`:
- `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://comedor.example.org`;
- `DB_HOST`, `DB_PORT`, `DB_DATABASE=comedor_escolar`, `DB_USERNAME=comedor_app`, `DB_PASSWORD=...`;
- `SESSION_SECURE_COOKIE=true`;
- **borra las líneas `DATABASE_URL` y `DBMATE_*`.** Esas credenciales del dueño van solo en `deploy.env`; Laravel
  no debe poder leerlas.

### 1.5 `deploy.env` (dueño del esquema)

```bash
sudo install -d -m 750 -o root -g deploy /etc/comedor-escolar
sudo install -m 600 -o deploy -g deploy /var/www/comedor-escolar/deploy/deploy.env.example /etc/comedor-escolar/deploy.env
sudo -u deploy editor /etc/comedor-escolar/deploy.env
```

Cada variable está explicada en [`deploy/deploy.env.example`](../deploy/deploy.env.example).
`DBMATE_DATABASE_URL` usa `comedor_owner`.

### 1.6 Roles de la base y primera migración

El superusuario de PostgreSQL corre esto una sola vez:

```bash
psql -h <host-bd> -U postgres -v db=comedor_escolar -f db/bootstrap/create-roles-and-database.sql
psql -h <host-bd> -U postgres -c '\password comedor_owner'    # → deploy.env
psql -h <host-bd> -U postgres -c '\password comedor_app'      # → .env
```

Después, como `deploy`, la primera instalación y la primera migración van a mano. `deploy.sh` necesita una
instalación funcionando para poder ponerla en mantenimiento.

```bash
cd /var/www/comedor-escolar
composer install --no-dev --optimize-autoloader --no-interaction
npm ci --no-audit --no-fund && npm run build
set -a; . /etc/comedor-escolar/deploy.env; set +a
dbmate --url "$DBMATE_DATABASE_URL" --migrations-dir db/migrations --no-dump-schema up
php artisan config:cache && php artisan route:cache && php artisan view:cache
```

**Nunca cargues `db/seeds/demo.sql` en producción.**

### 1.7 sudoers: exactamente tres comandos

`deploy.sh` necesita root solo para dos cosas:
- dar al grupo web permiso de escritura en `storage/` y `bootstrap/cache/`;
- recargar PHP-FPM, lo que limpia OPcache.

Crea el archivo con `sudo visudo -f /etc/sudoers.d/comedor-escolar`:

```sudoers
# /etc/sudoers.d/comedor-escolar — los ÚNICOS comandos de root que puede correr el usuario deploy.
# Los argumentos deben coincidir carácter por carácter con lo que corre scripts/deploy.sh:
# APP_DIR=/var/www/comedor-escolar (sin barra final), WEB_GROUP=www-data, PHP_FPM_SERVICE=php8.4-fpm.
Cmnd_Alias COMEDOR_DEPLOY = \
    /usr/bin/chgrp -R www-data /var/www/comedor-escolar/storage /var/www/comedor-escolar/bootstrap/cache, \
    /usr/bin/chmod -R ug+rwX /var/www/comedor-escolar/storage /var/www/comedor-escolar/bootstrap/cache, \
    /usr/bin/systemctl reload php8.4-fpm
deploy ALL=(root) NOPASSWD: COMEDOR_DEPLOY
```

- **No hay `ALL` como comando, ni comodines, ni shell.** Valida el archivo con
  `sudo visudo -cf /etc/sudoers.d/comedor-escolar`.
- El script llama a `sudo -n`, que nunca pide contraseña. Si cambias `APP_DIR`, `WEB_GROUP` o `PHP_FPM_SERVICE`,
  cambia también este archivo; si no, el deploy se detiene en ese paso (en mantenimiento).
- Pruébalo como `deploy`: `sudo -n -l` debe listar exactamente estos tres comandos.

### 1.8 Nginx + PHP-FPM con HTTPS (Certbot)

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

    # Lo escribe Certbot (ver abajo)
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

    # Solo se ejecuta el controlador frontal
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

    # Nada de archivos ocultos (.env, .git...) salvo los desafíos ACME
    location ~ /\.(?!well-known).* { deny all; }
}
```

Para activarlo y obtener el certificado:
1. Empieza solo con el bloque del puerto 80, sin el `return 301`, para que Certbot pueda responder el desafío.
2. Corre:

```bash
sudo ln -s /etc/nginx/sites-available/comedor-escolar /etc/nginx/sites-enabled/
sudo nginx -t && sudo systemctl reload nginx
sudo certbot --nginx -d comedor.example.org      # obtiene el certificado y lo renueva solo
sudo nginx -t && sudo systemctl reload nginx
```

### 1.9 Worker de colas (systemd) y programador (cron)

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

- **Reinicios:** `Restart=always` lo levanta si se cae y `--max-time=3600` lo recicla cada hora. Después de cada
  deploy, `php artisan queue:restart` le pide terminar el trabajo en curso y salir, y systemd lo vuelve a levantar
  con el código nuevo.
- **Contexto de base de datos:** un trabajo corre fuera de cualquier petición, así que el que toque la base debe
  fijar el contexto él mismo (`App\Support\DatabaseContext::setSchool()` / `setUser()`).
- La Fase 0 no tiene trabajos en cola (`QUEUE_CONNECTION=sync`). El worker queda listo para cuando los haya.

**`/etc/cron.d/comedor-escolar`:**

```cron
SHELL=/bin/bash
PATH=/usr/local/sbin:/usr/local/bin:/usr/sbin:/usr/bin:/sbin:/bin

# Programador de Laravel, cada minuto, como usuario web (umask 002: los archivos quedan escribibles por el grupo)
* * * * *  www-data  umask 002; cd /var/www/comedor-escolar && php artisan schedule:run >> /dev/null 2>&1

# Respaldo diario de la base a las 02:30 (sección 5)
30 2 * * *  deploy  /var/www/comedor-escolar/scripts/backup.sh >> /var/log/comedor-escolar/backup.log 2>&1
```

## 2. Desplegar: `scripts/deploy.sh`

Se corre como `deploy`, desde cualquier directorio. Lee `/etc/comedor-escolar/deploy.env`, o `$DEPLOY_ENV` si está
definida.

```bash
/var/www/comedor-escolar/scripts/deploy.sh               # deploy normal
/var/www/comedor-escolar/scripts/deploy.sh --skip-build  # cambio solo de backend: no recompila los assets
/var/www/comedor-escolar/scripts/deploy.sh --force       # desplegar dentro de SERVICE_HOURS, o redesplegar el mismo commit
```

Qué hace, en orden:
1. **Verificaciones previas**, antes de tocar nada:
   - no es root y no hay otro deploy corriendo;
   - está fuera de `SERVICE_HOURS` (salvo `--force`);
   - están todas las herramientas;
   - el checkout no tiene cambios locales en archivos versionados.
2. Trae `origin/$BRANCH`. Si ya está ahí, se detiene: "Nothing to deploy".
3. **Activa el modo mantenimiento** y guarda el commit actual en `.deploy/previous_commit`.
4. Avanza el código (fast-forward), ajusta los permisos de `storage/` y `bootstrap/cache/` (sudo), corre
   `composer install --no-dev` y compila los assets (salvo `--skip-build`).
5. Si hay migraciones pendientes: hace un **respaldo previo** (`pre-deploy_<fecha>_<commit>.dump`), lo verifica y
   aplica las migraciones con dbmate como `comedor_owner`.
6. Regenera las cachés de Laravel, recarga PHP-FPM (sudo) y reinicia los workers de colas.
7. **Desactiva el modo mantenimiento** y verifica `$APP_URL/up`. `/up` solo prueba que Laravel arranca: no consulta
   la base y responde 200 incluso en modo mantenimiento. Por eso la lista de chequeo (sección 6) termina con una
   verificación manual.

La salida también se agrega a `LOG_FILE`.

### Si queda en modo mantenimiento

**Por diseño, un fallo deja el sitio en mantenimiento.** En un sistema que mueve dinero es más seguro estar caído
que servir código a medio desplegar. El script imprime el paso que falló y el commit anterior.
1. Lee el error (`LOG_FILE`) y corrige la causa: una regla de sudoers que no coincide, una herramienta que falta,
   una migración que falla...
2. Vuelve a correr el deploy **con `--force`**. Muchas veces el código ya quedó en el commit destino, y una corrida
   normal diría "Nothing to deploy". El script ahora avisa de esto cuando ve el modo mantenimiento activo.
3. Si la versión en sí está mal, haz rollback (sección 4).
4. Solo si estás seguro de que el código que corre es consistente: `cd /var/www/comedor-escolar && php artisan up`.

## 3. Migraciones: expand / contract

**Una migración nunca rompe el código que está corriendo.** Durante un deploy, y después de un rollback, el código
viejo corre contra el esquema nuevo:
- las migraciones se aplican antes de recargar PHP-FPM;
- los workers de colas terminan su trabajo en curso con el código viejo;
- un rollback de código conserva la base ya migrada.

| Caso | Deploy N (expand) | Deploy N+1 (migrar el código) | Deploy N+2 o posterior (contract) |
|---|---|---|---|
| Agregar una columna | agregarla nullable o con default | empezar a usarla | — |
| Renombrar una columna | agregar la nueva y copiar los datos (o escribir en ambas) | el código solo usa la nueva | borrar la vieja |
| Quitar una columna o tabla | — | el código deja de usarla | borrarla |
| Volver una columna NOT NULL | agregarla nullable y completarla | el código siempre la llena | `SET NOT NULL` |
| Restricción nueva | agregarla `NOT VALID` y corregir datos | — | `VALIDATE CONSTRAINT` |

- **Quitar columnas o tablas se hace siempre en un deploy posterior** al del código que dejó de usarlas, nunca en
  el mismo.
- Una migración que reescribe una tabla grande, o toma un lock largo, se despliega fuera de `SERVICE_HOURS`.
- Cada migración sigue teniendo su `-- migrate:down`, pero en producción se corrige **hacia adelante** con una
  migración nueva (sección 4).

## 4. Rollback

### Rollback de código (el caso normal)

El commit anterior está en `.deploy/previous_commit`. Gracias a expand/contract, el código anterior funciona con el
esquema actual.

```bash
cd /var/www/comedor-escolar
php artisan down --retry=60                                  # si no está ya en mantenimiento
git reset --hard "$(cat .deploy/previous_commit)"            # el servidor nunca tiene cambios locales
composer install --no-dev --optimize-autoloader --no-interaction --no-progress
npm ci --no-audit --no-fund && npm run build
php artisan optimize:clear
php artisan config:cache && php artisan route:cache && php artisan view:cache && php artisan event:cache
sudo -n systemctl reload php8.4-fpm
php artisan queue:restart
php artisan up
curl -fsS https://comedor.example.org/up
```

Después, corrige hacia adelante en `main`, con un revert o un commit de arreglo. El siguiente `deploy.sh` vuelve a
desplegar `origin/main`, con el commit malo incluido si sigue ahí.

### Restaurar el respaldo previo al deploy (excepcional)

Restaura la base **solo** si una migración dañó datos y una migración correctiva no puede repararlos. Restaurar
**descarta todo lo escrito después del respaldo**, incluidos los almuerzos servidos y las recargas pagadas. En este
sistema eso casi nunca es aceptable: prefiere una migración correctiva.

Si hay que hacerlo:

```bash
php artisan down
sudo systemctl stop comedor-escolar-queue
# como superusuario de PostgreSQL:
dropdb  -h <host-bd> -U postgres comedor_escolar
createdb -h <host-bd> -U postgres -O comedor_owner comedor_escolar
pg_restore -h <host-bd> -U postgres --dbname=comedor_escolar --no-owner --role=comedor_owner \
           /var/backups/comedor-escolar/pre-deploy_<fecha>_<commit>.dump
# después: rollback de código (arriba) al commit que corresponde al esquema restaurado
```

Deja constancia de qué se perdió (ventana de tiempo, colegios afectados) e infórmalo a los colegios.

**`dbmate rollback` no es una herramienta de producción.** La sección `down` de la migración base se niega a correr
cuando hay registros de dinero (`ROLLBACK_REFUSED_MONEY_RECORDS_EXIST`), porque borrar el libro destruye evidencia
contable.

## 5. Respaldos

`scripts/backup.sh`, que cron corre todos los días (sección 1.9):
- lee `DBMATE_DATABASE_URL`, `BACKUP_DIR` y `BACKUP_RETENTION_DAYS` de `deploy.env`;
- escribe `daily_<fecha>.dump` (formato custom de `pg_dump`, modo 600, porque contiene datos personales de
  menores);
- lo verifica con `pg_restore --list` y borra los diarios más viejos que la retención;
- conserva los respaldos previos a cada deploy (bórralos a mano cuando ya no hagan falta).

> **`pg_dump` debe ser de la misma versión mayor que el servidor PostgreSQL, o más nueva.** Un `pg_dump` más viejo
> se niega a respaldar un servidor más nuevo, y el respaldo dejaría de funcionar sin que nadie lo note.
> `backup.sh` compara las versiones y falla con un error visible. Cuando actualices el servidor, actualiza antes
> `postgresql-client-NN` en esta máquina.

- **Copia los respaldos fuera del servidor:** a otra máquina o a almacenamiento de objetos, cifrados.
- **Prueba una restauración al menos una vez**, y después de cada actualización mayor de PostgreSQL: `pg_restore` en
  una base de prueba y cuenta filas.

## 6. Lista de chequeo de cada versión

- [ ] CI en verde para el commit a desplegar (`composer test`, shellcheck).
- [ ] Las migraciones siguen expand / contract; nada borra lo que usa el código en ejecución.
- [ ] Fuera de `SERVICE_HOURS`, o `--force` con una razón.
- [ ] `scripts/deploy.sh` termina con "✅ Deploy completed".
- [ ] Verificación rápida: login, búsqueda en el POS, un saldo.
