# Control de gastos (IDHYAL y Conasim)

Un solo código, dos instancias con base de datos, archivos y dominio propios.
La marca se elige con `APP_BRAND=idhyal|conasim` (`config/brand.php`, `App\Support\Brand`).

| | IDHYAL | Conasim |
|---|---|---|
| Producción | gastos.idhyal.com | gastos.conasim.com |
| Local | http://localhost:8090 | http://127.0.0.1:8091 |
| Servicio de compose | `laravel.test` | `conasim` |

## Reglas
- Nada de marca fija en el código: nombre, logo y colores salen de la configuración (hay un test que lo revisa).
- Lo que solo aplica a una empresa es un módulo que se enciende en `config/brand.php`, no una copia del código.
- No correr `config:cache` ni `optimize` en local: las dos instancias comparten `bootstrap/cache`.
- `npm` y `artisan` corren dentro del contenedor.
- Producción: cada instancia con su `.env` y con `APP_BRAND`, `APP_NAME`, `APP_KEY` y `MAIL_FROM_ADDRESS` propios.
  `APP_NAME` da los prefijos de sesión, caché, Redis y Horizon. `APP_BRAND` va en el `.env`, no como variable del contenedor.

## Local
La primera vez, además: crear la base `conasim` (`createdb` en el servicio `pgsql`).

    docker compose -f compose.yaml -f compose.conasim.yaml up -d --no-deps pgsql redis mailpit laravel.test conasim
    docker compose -f compose.yaml -f compose.conasim.yaml exec -u sail conasim php artisan migrate

## Arquitectura: usuario único (aún no construido)
`cuentas` será una tercera app (`../cuentas`, cuentas.idhyal.com) con su propio repo: guarda nombre,
correo, contraseña y a qué sistema entra cada persona, con un panel de usuarios. Las dos instancias de
gastos inician sesión contra ella. Rol, región y permisos se quedan en cada instancia.
Hasta que exista, cada instancia tiene sus propios usuarios.

## Base de datos en producción
No correr `migrate --seed` ni `db:seed` sin clase: incluye datos de demo con un super admin de contraseña
conocida. Correr `migrate --force` y luego, uno por uno con `db:seed --class=`: `RoleSeeder`,
`PermissionSeeder`, `RolePermissionSeeder`, `ApprovalPolicySeeder`. El primer administrador se crea aparte.
Guía completa del VPS (Horizon, scheduler, Nginx): `docs/despliegue.md`.

## Partes
1. Gemelo Conasim (hecho).
2. Sindicatos: catálogo, solicitudes ligadas y folio con prefijo. Solo Conasim.
3. Recibos de dinero ya recibido: se cancelan, no se borran. Solo Conasim.
4. Usuario único: app aparte (`../cuentas`, cuentas.idhyal.com). Antes de dar de alta usuarios reales en Conasim.

El catálogo real de sindicatos y empresas está en `../conasim/informes`.
Diseños y planes en `docs/superpowers/`.

Antes de tocar dinero, permisos o desplegar, leer `../PENDIENTES-control-gastos.md` (fuera del repo).
