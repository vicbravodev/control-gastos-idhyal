# Control de gastos (IDHYAL y Conasim)

Un solo código, dos instancias con base de datos, archivos y dominio propios.
La marca se elige con `APP_BRAND=idhyal|conasim` (`config/brand.php`, `App\Support\Brand`).

| | IDHYAL | Conasim |
|---|---|---|
| Producción | gastos.idhyal.com | gastos.conasim.com |
| Local | http://localhost:8090 | http://127.0.0.1:8091 |
| Servicio de compose | `laravel.test` | `conasim` |

Cuentas en local: http://cuentas.localhost:8095 (servicio `cuentas`). Correos: http://localhost:8125.

## Reglas
- Nada de marca fija en el código: nombre, logo y colores salen de la configuración (hay un test que lo revisa).
- Lo que solo aplica a una empresa es un módulo que se enciende en `config/brand.php`, no una copia del código.
- No correr `config:cache` ni `optimize` en local: las dos instancias comparten `bootstrap/cache`.
- `npm` y `artisan` corren dentro del contenedor.
- Producción: cada instancia con su `.env` y con `APP_BRAND`, `APP_NAME`, `APP_KEY` y `MAIL_FROM_ADDRESS` propios.
  `APP_NAME` da los prefijos de sesión, caché, Redis y Horizon. En local `APP_BRAND` va en el `.env`; en Dokploy, en la pestaña Environment de cada app.

## Local
Las tres apps juntas y conectadas (IDHYAL, CONASIM y cuentas). Guía: `docs/desarrollo-local.md`.

    docker compose -f compose.yaml -f compose.conasim.yaml -f compose.cuentas.yaml up -d --no-deps pgsql redis mailpit laravel.test conasim cuentas
    bin/cuentas-local admin@demo.com "Admin Demo"   # solo la primera vez

Sin `compose.cuentas.yaml`, cada gastos sigue con su login propio.

## Arquitectura: usuario único
`cuentas` es este mismo código desplegado una tercera vez con `APP_MODE=cuentas`, en cuentas.idhyal.com
(cuentas.conasim.com redirige ahí). Guarda nombre, correo, contraseña, doble factor y a qué sistema entra
cada persona, con un panel de usuarios. Las dos instancias de gastos (`APP_MODE=gastos`, el valor por
defecto) comprueban contraseña y código contra ella, de servidor a servidor: cada quien entra en el dominio de su sistema y
pasar por cuentas es opcional (desde ahí se entra por OAuth sin repetir la contraseña). Rol, región y permisos
se quedan en cada instancia; el panel de cuentas los edita vía `/cuentas/acceso` de cada gastos, que aplica
los permisos que el admin tiene ahí. Se enciende en cada gastos con `CUENTAS_URL`; sin ella, cada instancia tiene sus propios usuarios.

## Base de datos en producción
No correr `migrate --seed` ni `db:seed` sin clase: incluye datos de demo con un super admin de contraseña
conocida. Correr `migrate --force` y luego, uno por uno con `db:seed --class=`: `RoleSeeder`,
`PermissionSeeder`, `RolePermissionSeeder`, `ApprovalPolicySeeder`, `SyndicateSeeder` (solo hace algo en Conasim), `RegionSeeder` (8 regiones y 32 estados, en las dos).
El primer administrador se crea aparte.
Despliegue en Dokploy (imagen, Horizon, scheduler, dominios): `docs/despliegue.md`.

## Partes
1. Gemelo Conasim (hecho).
2. Sindicatos: catálogo, sindicatos asignados por persona, empresas afiliadas y solicitud ligada (hecho). Falta, si se pide: folio de solicitud con prefijo del sindicato. Solo Conasim.
3. Recibos sindicales (hecho): folio por sindicato, PDF con los dos logos; se cancelan, no se borran. Solo Conasim.
4. Usuario único: modo `cuentas` de este mismo código (cuentas.idhyal.com). Antes de dar de alta usuarios reales.

El catálogo real de sindicatos y empresas está en `../conasim/informes`.
Diseños y planes en `docs/superpowers/`.

Antes de tocar dinero, permisos o desplegar, leer `../PENDIENTES-control-gastos.md` (fuera del repo).
