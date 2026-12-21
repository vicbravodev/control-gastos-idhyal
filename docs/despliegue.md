# Despliegue en Dokploy

Un solo código, desplegado como varias apps de Dokploy. Cada app tiene su `.env`, su base de datos y su dominio.

| App de Dokploy | Dominio | Base de datos | `APP_INSTANCE` |
|---|---|---|---|
| gastos IDHYAL | gastos.idhyal.com | `gastos_idhyal` | `gastos-idhyal` |
| gastos CONASIM | gastos.conasim.com | `gastos_conasim` | `gastos-conasim` |
| cuentas | cuentas.idhyal.com (cuentas.conasim.com redirige ahí) | `cuentas` | `cuentas` |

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

FILESYSTEM_DISK=r2
R2_BUCKET=<bucket>
R2_ENDPOINT=https://<ACCOUNT_ID>.r2.cloudflarestorage.com
R2_ACCESS_KEY_ID=...
R2_SECRET_ACCESS_KEY=...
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
php artisan db:seed --class=SyndicateSeeder --force   # solo hace algo en Conasim
php artisan db:seed --class=RegionSeeder --force      # 8 regiones y 32 estados del informe mensual
```

Nunca `db:seed` sin clase ni `migrate --seed`: el seeder general trae datos de demo.
El primer administrador se crea aparte.

## La app cuentas

Mismo repo, mismo `docker-compose.dokploy.yml`. En su Environment, lo mismo que arriba con estos cambios:

```
APP_MODE=cuentas
APP_INSTANCE=cuentas
APP_NAME="Cuentas"
APP_URL=https://cuentas.idhyal.com
DB_DATABASE=cuentas
QUEUE_CONNECTION=redis                 # los avisos a cada gastos salen por Horizon, con reintentos
MAIL_FROM_ADDRESS=notificaciones@idhyal.com   # solo si la persona aún no tiene sistema; si no, el de su empresa
PASSPORT_PRIVATE_KEY="-----BEGIN PRIVATE KEY-----\n...\n-----END PRIVATE KEY-----"
PASSPORT_PUBLIC_KEY="-----BEGIN PUBLIC KEY-----\n...\n-----END PUBLIC KEY-----"
```

Sin `APP_BRAND` ni `EXPENSE_REPORT_*`: cuentas no tiene marca, muestra los logos de todas.
Las llaves de Passport se generan una vez (`php artisan passport:keys` en cualquier lugar) y van en el
Environment en una sola línea, con `\n` en lugar de cada salto:
`php -r 'echo str_replace("\n", "\\n", trim(file_get_contents("storage/oauth-private.key")));'` (igual con la pública).
El contenedor no las guarda entre despliegues.
Si cambian, todos tienen que volver a entrar.

En Domains, `cuentas.idhyal.com` al servicio `web` puerto `8080`, y `cuentas.conasim.com` como redirección
permanente a `cuentas.idhyal.com` (Dokploy → Domains → Redirect). Un solo dominio es lo que hace que una
sesión sirva para los dos sistemas.

Primer arranque, desde la terminal del contenedor `web` de cuentas:

```
php artisan cuentas:sistema "IDHYAL" https://gastos.idhyal.com notificaciones@idhyal.com
php artisan cuentas:sistema "CONASIM" https://gastos.conasim.com notificaciones@conasim.com
php artisan cuentas:admin <correo> "<nombre>"
```

`cuentas:sistema` imprime `CUENTAS_CLIENT_ID`, `CUENTAS_CLIENT_SECRET` y `CUENTAS_WEBHOOK_SECRET`, que van
en el Environment de ese gastos; no se vuelven a mostrar. `cuentas:admin` imprime un enlace para crear la
contraseña; al entrar, el panel pide activar el doble factor antes de dejarlo administrar. El primer
administrador entra a todos los sistemas registrados.

### Alta masiva de personas

Con un xlsx o csv con columnas de nombre, apellido y correo (la descarga de usuarios de Google Workspace sirve
tal cual). El archivo trae datos personales: súbelo al contenedor, no al repo, y bórralo al terminar.

```
php artisan cuentas:importar /tmp/usuarios.xlsx --prueba   # solo reporta
php artisan cuentas:importar /tmp/usuarios.xlsx
```

Cada quien entra al sistema cuyo remitente comparte dominio con su correo (@conasim.com → CONASIM); los de
otro dominio quedan sin sistema. Se saltan los buzones compartidos (apellido igual al nombre de la empresa,
p. ej. «Cobranza Idhyal») y lo que se pase en `--omitir=correo`. Correrlo dos veces no duplica a nadie y repite el aviso a los gastos (si alguno falló, así se arregla).
Quien ya tenga usuario en un gastos con ese correo y sin enlazar es rechazado ahí: correr antes `gastos:enlazar`.
No manda correos: cada gastos recibe a la persona sin rol, para asignárselo antes de que entre. Las
invitaciones se mandan desde **Usuarios** (todos los sin invitar, por sistema o por selección) y salen por
la cola: Horizon de cuentas debe estar arriba. El enlace abre en el dominio
de la empresa y vence en 24 horas; quien no alcance pide otro en «¿Olvidaste tu contraseña?» o se le reenvía.

Las invitaciones en bloque salen de una en una para no pasar los límites de Resend (10 por segundo en toda la
cuenta; 100 al día en el plan gratuito, y lo que pasa de ahí se rechaza). Por omisión, 2 por segundo y 80 cada
24 horas, que deja lugar a los demás correos. Con un plan de pago, en el Environment de cuentas:

```
INVITACIONES_POR_DIA=0        # sin tope diario; 249 invitaciones salen en unos 4 minutos
INVITACIONES_POR_SEGUNDO=2
```

La cola vive en la tabla `accounts` y la atienden Horizon y el scheduler de cuentas (cada minuto): los dos deben
estar arriba. El panel dice cuántas faltan y permite detener el envío. Una dirección que falla se reintenta hasta
5 veces y luego queda con el motivo a la vista; si falla el correo completo, espera 15 minutos. En local, con la cola
`sync`, lo que no salga al momento sale con `php artisan schedule:work` en el servicio `cuentas`.

**Usuarios → Asignar roles** da rol, región, estado, área y sindicatos a muchas personas a la vez en un gastos
(`/cuentas/accesos`, una sola llamada firmada). Solo toca lo que se elige. Necesita la misma versión en cuentas y en
los gastos.

En la ficha de cada persona, cuentas muestra y guarda su rol, región, estado, área y sindicatos en cada
gastos (`/cuentas/acceso`, firmado con `CUENTAS_WEBHOOK_SECRET`). El gastos aplica los permisos que el admin
de cuentas tiene ahí, así que ese admin necesita su propio rol en cada gastos (`gastos:asignar-rol`).

Al desplegar un cambio en cómo se entra: primero cuentas y enseguida los gastos e Informes.

### Encender cuentas en cada gastos

En el Environment de IDHYAL y de CONASIM, además de lo de arriba:

```
CUENTAS_URL=https://cuentas.idhyal.com
CUENTAS_CLIENT_ID=...
CUENTAS_CLIENT_SECRET=...
CUENTAS_WEBHOOK_SECRET=...
```

Con `CUENTAS_URL` puesto, cada quien entra en el dominio de su sistema (`/login`, código de doble factor y
«¿Olvidaste tu contraseña?») sin ver cuentas: el sistema le pregunta por detrás a cuentas (`/api/entrar` y
compañía, firmado con `CUENTAS_WEBHOOK_SECRET`). La contraseña es una sola para todos y se guarda en cuentas.
Entrar por cuentas es opcional: desde ahí se pasa a cada sistema sin volver a escribirla. El doble factor, las
altas y las bajas se hacen en cuentas; rol, región y estado se siguen dando en
cada gastos (quien entra por primera vez ve «acceso pendiente» hasta tener rol). La sesión dura máximo 10 horas.

Comandos de cada gastos:

- `gastos:enlazar <correo> <cuentas_id>`: une a un usuario que ya existía aquí con su persona de cuentas,
  sin perder rol ni historial. Nunca se enlaza solo por correo.
- `gastos:asignar-rol <correo> <rol>`: da rol desde la terminal (para el primer administrador).
- `gastos:login-link <correo>`: enlace de un solo uso, vence en 10 minutos, por si cuentas no responde.

## Archivos

Comprobantes, evidencias y logos van a Cloudflare R2, no al servidor. Un solo bucket sirve a las dos
marcas: cada instancia escribe bajo su `APP_BRAND`. Dentro, todo lo de una solicitud queda junto:

```
idhyal/solicitudes/2026/EXP-2026-123/solicitud/…     adjuntos al pedirla
idhyal/solicitudes/2026/EXP-2026-123/pago/…          evidencia del pago
idhyal/solicitudes/2026/EXP-2026-123/comprobantes/<id>/…   PDF y XML de cada comprobación
idhyal/solicitudes/2026/EXP-2026-123/evidencia/<id>/…      evidencia de materialidad
idhyal/solicitudes/2026/EXP-2026-123/liquidacion/…   evidencia de la liquidación
conasim/sindicatos/logos/…
```

Los archivos llevan un nombre aleatorio; el nombre original se guarda en la base y es el que se descarga.
La app no borra archivos: quitar un adjunto solo lo desliga. Se conservan al menos 5 años (CFF).

Una vez, en Cloudflare: crear el bucket (privado, sin dominio público) y un token de API de R2 con
permiso de lectura y escritura solo sobre ese bucket. El token da `R2_ACCESS_KEY_ID` y
`R2_SECRET_ACCESS_KEY`. Para que nadie pueda borrar antes de tiempo, agregar al bucket una regla de
retención (Settings → Bucket lock) indefinida y sin prefijo. Los 5 años del CFF cuentan desde la
declaración del ejercicio, no desde que se sube el archivo; quitar la regla después sí se puede.

Los PDFs (reportes, recibos) no se guardan: se generan al abrirlos.
Con `FILESYSTEM_DISK=r2`, el volumen `storage-app` ya no guarda documentos.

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

## Informes CONASIM (informe.conasim.com)

Repo aparte (`vicbravodev/informes-conasim`, su propio Dockerfile). Entra con cuentas y le da sus empresas a gastos CONASIM.

En cuentas, una vez:

```
php artisan cuentas:sistema "Informes CONASIM" https://informe.conasim.com notificaciones@conasim.com --sin-acceso
```

`--sin-acceso`: rol, regiones, estados y empresas se asignan en Informes; la ficha de cuentas solo enlaza allá,
y al importar por dominio Informes no se agrega solo. Para darles Informes a los asesores:
`php artisan cuentas:importar /tmp/asesores.xlsx --sistema="Informes CONASIM"` (a quien ya existía se le agrega).

Environment de Informes:

```
CUENTAS_URL=https://cuentas.idhyal.com
CUENTAS_CLIENT_ID=...          # los tres de cuentas:sistema
CUENTAS_CLIENT_SECRET=...
CUENTAS_WEBHOOK_SECRET=...
GASTOS_SECRET=...              # el mismo que INFORMES_SECRET de gastos CONASIM: openssl rand -hex 32
```

Quien ya está en Informes sin contraseña (importado del legacy o dado de alta por un admin) se enlaza por correo
al llegar de cuentas y conserva rol y empresas. Quien ya entraba con su contraseña no se enlaza solo:
`php artisan informes:enlazar <correo> <cuentas_id>` desde el contenedor de Informes. Quien llega nuevo entra
como asesor sin empresas. Las bajas se hacen en cuentas: Informes da de baja aunque tenga empresas activas
(hay que reasignarlas allá).

Environment de gastos CONASIM, además de lo de cuentas:

```
INFORMES_URL=https://informe.conasim.com
INFORMES_SECRET=...            # el mismo que GASTOS_SECRET de Informes
```

Y una vez, desde su contenedor `web`: `php artisan gastos:emparejar-sindicatos --prueba`. En informes los sindicatos
son ramas («Alimentos FESIL», «Comercio FENASIP»); cada rama cae en el sindicato de aquí que emite el recibo, por
sus siglas en el nombre (FESIL, FENASIP) o por nombre igual. Revisar la tabla y correrlo sin `--prueba`; las que
no coinciden van a mano con `--par=<id aquí>:<id en informes>` (una por rama). Desde entonces, al hacer un recibo
las empresas son las activas que la persona ve en Informes, y ya no se registran a mano.
