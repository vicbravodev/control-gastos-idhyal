# Despliegue en el VPS (Hostinger)

Un VPS, dos instancias del mismo código, cada una con su carpeta, `.env`, base de datos y subdominio.

| | IDHYAL | Conasim |
|---|---|---|
| Carpeta | `/var/www/gastos-idhyal` | `/var/www/gastos-conasim` |
| Dominio | gastos.idhyal.com | gastos.conasim.com |
| Base de datos | `gastos_idhyal` | `gastos_conasim` |

Requisitos en el VPS: PHP 8.4 o más con FPM (pgsql, redis, gd, intl, zip, bcmath), PostgreSQL, Redis, Nginx, Supervisor, Composer, Node 22 y certificados con Certbot.

## `.env` de cada instancia

Obligatorio y distinto en cada una:

```
APP_ENV=production
APP_DEBUG=false
APP_BRAND=idhyal            # o conasim
APP_NAME="Gastos IDHYAL"    # prefijo de sesión, caché, Redis y Horizon: no repetir
APP_KEY=                    # php artisan key:generate
APP_URL=https://gastos.idhyal.com
DB_DATABASE=gastos_idhyal
MAIL_FROM_ADDRESS=gastos@idhyal.com
QUEUE_CONNECTION=redis
```

Solo IDHYAL: `EXPENSE_REPORT_CFDI_EXPECTED_RECEIVER_RFC=<RFC de IDHYAL>`. Sin él, en producción no se aceptan facturas.
Conasim no valida el RFC del receptor.

`APP_ENV=production` no es opcional: con `local`, Horizon queda abierto a cualquiera.

## Primer arranque (por instancia)

```
composer install --no-dev --optimize-autoloader
npm ci && npm run build
php artisan key:generate
php artisan migrate --force
php artisan db:seed --class=RoleSeeder --force
php artisan db:seed --class=PermissionSeeder --force
php artisan db:seed --class=RolePermissionSeeder --force
php artisan db:seed --class=ApprovalPolicySeeder --force
php artisan storage:link
php artisan config:cache && php artisan route:cache && php artisan view:cache
```

El primer administrador se crea aparte. `DatabaseSeeder` ya no carga datos de demo fuera de `local` y `testing`, pero sigue sin hacer falta.

## Colas y tareas programadas

Cada instancia necesita su propio Horizon y su propio scheduler; sin ellos no salen correos ni corren los recordatorios diarios.
En IDHYAL el scheduler también actualiza la lista 69-B del SAT y vuelve a revisar las facturas (`sat:sync-69b`, `sat:recheck-cfdis`).
Tras el primer despliegue, correr una vez `php artisan sat:sync-69b` para no esperar al lunes.

Supervisor, `/etc/supervisor/conf.d/gastos-idhyal.conf` (igual para Conasim cambiando la carpeta y el nombre):

```
[program:gastos-idhyal-horizon]
command=php /var/www/gastos-idhyal/artisan horizon
user=www-data
autostart=true
autorestart=true
stopwaitsecs=3600
stdout_logfile=/var/www/gastos-idhyal/storage/logs/horizon.log
```

Cron de `www-data` (`crontab -u www-data -e`), una línea por instancia:

```
* * * * * php /var/www/gastos-idhyal/artisan schedule:run >> /dev/null 2>&1
* * * * * php /var/www/gastos-conasim/artisan schedule:run >> /dev/null 2>&1
```

## Nginx

Un `server` por subdominio, con `root /var/www/gastos-idhyal/public;` y PHP-FPM como en la configuración estándar de Laravel. Luego `certbot --nginx -d gastos.idhyal.com`.

## Cada actualización

```
git pull
composer install --no-dev --optimize-autoloader
npm ci && npm run build
php artisan migrate --force
php artisan optimize
php artisan horizon:terminate   # Supervisor lo vuelve a levantar con el código nuevo
```
