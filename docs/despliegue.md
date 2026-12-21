# Despliegue en Dokploy

Un solo código, desplegado como varias apps de Dokploy. Cada app tiene su `.env`, su base de datos y su dominio.

| App de Dokploy | Dominio | Base de datos | `APP_INSTANCE` |
|---|---|---|---|
| gastos IDHYAL | gastos.idhyal.com | `gastos_idhyal` | `gastos-idhyal` |
| gastos CONASIM | gastos.conasim.com | `gastos_conasim` | `gastos-conasim` |

Todas usan el `Dockerfile` (PHP 8.5, Nginx y PHP-FPM sobre `serversideup/php`) y `docker-compose.dokploy.yml`,
que levanta tres contenedores de la misma imagen: `web`, `horizon` y `scheduler`.
Sail (`compose.yaml`) es solo para desarrollo local.

## Una vez, en el servidor

1. **PostgreSQL** como servicio de base de datos de Dokploy, con una base por app.
2. **Redis** como servicio de Dokploy. Las apps lo comparten; `APP_NAME` distinto separa sus llaves.
3. Respaldo diario de PostgreSQL (Dokploy → Backups) a un destino fuera del servidor.

## Cada app

1. **Create → Compose**, repositorio `vicbravodev/control-gastos-idhyal`, rama `main`,
   archivo `docker-compose.dokploy.yml`.
2. **Environment** (Dokploy lo escribe en `.env` y los contenedores lo leen):

```
APP_INSTANCE=gastos-idhyal         # nombre de la imagen; distinto por app
APP_ENV=production
APP_DEBUG=false
APP_BRAND=idhyal                   # o conasim
APP_NAME="Gastos IDHYAL"           # prefijo de sesión, caché, Redis y Horizon: no repetir
APP_KEY=base64:...                 # php artisan key:generate --show, una distinta por app
APP_URL=https://gastos.idhyal.com
APP_LOCALE=es

DB_CONNECTION=pgsql
DB_HOST=<host interno del PostgreSQL de Dokploy>
DB_PORT=5432
DB_DATABASE=gastos_idhyal
DB_USERNAME=...
DB_PASSWORD=...

REDIS_HOST=<host interno del Redis de Dokploy>
REDIS_PASSWORD=...
QUEUE_CONNECTION=redis
CACHE_STORE=redis
SESSION_DRIVER=database

MAIL_MAILER=smtp
MAIL_HOST=...
MAIL_PORT=587
MAIL_USERNAME=...
MAIL_PASSWORD=...
MAIL_FROM_ADDRESS=notificaciones@idhyal.com
```

   Solo IDHYAL: `EXPENSE_REPORT_CFDI_EXPECTED_RECEIVER_RFC=<RFC de IDHYAL>`. Sin él no se aceptan facturas.
   `APP_ENV=production` no es opcional: con `local`, Horizon queda abierto a cualquiera.

3. **Domains**: el dominio de la app sobre el servicio `web`, puerto `8080`, HTTPS con Let's Encrypt.
   El DNS (registro A) debe apuntar al servidor de Dokploy antes de pedir el certificado.
4. **Deploy**. Al arrancar, `web` corre `storage:link`, `migrate --force` y `optimize`.
   `horizon` y `scheduler` no migran.

## Primer arranque de una base nueva

Desde la terminal del contenedor `web` en Dokploy, una vez:

```
php artisan db:seed --class=RoleSeeder --force
php artisan db:seed --class=PermissionSeeder --force
php artisan db:seed --class=RolePermissionSeeder --force
php artisan db:seed --class=ApprovalPolicySeeder --force
```

Nunca `db:seed` sin clase ni `migrate --seed`: el seeder general trae datos de demo.
El primer administrador se crea aparte.

## Archivos

Los archivos subidos (`storage/app`) viven en un volumen de Docker por app (`storage-app`), compartido por
`web` y `horizon`. Entra en el respaldo del servidor junto con la base.

## Cada actualización

Push a `main` y **Deploy** en cada app (o el webhook de autodeploy de Dokploy). La imagen se reconstruye,
`web` migra al arrancar y `horizon` se reinicia con el código nuevo.

## Probar la imagen en local

```
docker build -t control-gastos .
docker run --rm -p 8096:8080 -e APP_KEY=base64:$(openssl rand -base64 32) -e APP_ENV=production \
  -e DB_CONNECTION=sqlite -e DB_DATABASE=/tmp/prueba.sqlite -e SESSION_DRIVER=file -e CACHE_STORE=file \
  -e QUEUE_CONNECTION=sync control-gastos
```
