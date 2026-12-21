# Desarrollo local: IDHYAL, CONASIM y cuentas juntos

Las tres apps corren con Sail sobre el mismo código, cada una con su base, y se hablan entre sí:
gastos le pregunta a cuentas al entrar y cuentas les avisa cuando cambia una persona.

| App | Dirección | Servicio | Base |
|---|---|---|---|
| IDHYAL | http://localhost:8090 | `laravel.test` | `laravel` |
| CONASIM | http://127.0.0.1:8091 | `conasim` | `conasim` |
| Cuentas | http://cuentas.localhost:8095 | `cuentas` | `cuentas` |
| Correos (Mailpit) | http://localhost:8125 | `mailpit` | |

Cada app tiene otro nombre de host a propósito: con el mismo host, sus cookies chocarían.
`*.localhost` lo resuelven Chrome, Firefox y Safari sin tocar `/etc/hosts`.

## Levantar

```bash
docker compose -f compose.yaml -f compose.conasim.yaml -f compose.cuentas.yaml up -d --no-deps pgsql redis mailpit laravel.test conasim cuentas
```

## La primera vez

```bash
bin/cuentas-local admin@demo.com "Admin Demo"
```

Crea las bases `conasim` y `cuentas`, corre las migraciones, registra IDHYAL y CONASIM en cuentas,
guarda sus llaves en `.cuentas-local/` (fuera de git), te hace administrador con acceso a los dos y
reinicia los gastos ya conectados. Si tu correo ya existía en un gastos (como `admin@demo.com` de los datos
de demo), lo enlaza y conservas tu rol. Imprime un enlace para crear tu contraseña.

Para empezar de cero: borra `.cuentas-local/`, borra la base `cuentas` y vuelve a correrlo.

## Probar de punta a punta

1. Abre http://localhost:8090: entras ahí mismo; IDHYAL comprueba tu contraseña con cuentas.
2. Abre http://127.0.0.1:8091: entras con la misma contraseña. O abre cuentas y pasa a cualquiera de los dos sin repetirla.
3. En cuentas, **Usuarios** (pide activar el doble factor) da de alta a alguien con acceso a un sistema.
   La invitación llega a Mailpit. Al entrar por primera vez a un gastos ve «acceso pendiente» hasta que
   alguien le da rol ahí.
4. Quitarle el acceso en cuentas lo da de baja en ese gastos y cierra sus sesiones.

Desde la terminal:

```bash
docker compose exec -u sail laravel.test php artisan gastos:asignar-rol correo@x.com super_admin
docker compose exec -u sail laravel.test php artisan gastos:login-link correo@x.com
```

## Archivos como en producción (R2)

Por omisión, los archivos quedan en `storage/app`. Para probar con el mismo disco que producción, levanta
también `s3` (RustFS, habla S3 como R2), crea el bucket una vez:

```bash
docker compose exec -u sail laravel.test php artisan tinker --execute="(new Aws\S3\S3Client(['region' => 'us-east-1', 'endpoint' => 'http://s3:9000', 'use_path_style_endpoint' => true, 'credentials' => ['key' => 'sail', 'secret' => 'password']]))->createBucket(['Bucket' => 'gastos']);"
```

y pon en el `.env`:

```
FILESYSTEM_DISK=r2
R2_ACCESS_KEY_ID=sail
R2_SECRET_ACCESS_KEY=password
R2_BUCKET=gastos
R2_ENDPOINT=http://s3:9000
R2_USE_PATH_STYLE_ENDPOINT=true
```

## Sin cuentas

Levanta sin `compose.cuentas.yaml` (y sin el servicio `cuentas`): cada gastos vuelve a su login propio.

## Detalles

- Los gastos llaman a cuentas por la red de Docker (`http://cuentas`) y cuentas les avisa a
  `http://laravel.test` y `http://conasim`; el navegador usa las direcciones de la tabla.
- La cola local es `sync`: los avisos salen en el momento. En producción van por Horizon.
- Las llaves de Passport quedan en `storage/oauth-*.key` (fuera de git).
- `npm run build` en local, ya con cuentas conectado: córrelo con `-e CUENTAS_URL=` (por ejemplo
  `docker compose exec -u sail -e CUENTAS_URL= laravel.test npm run build`). Con cuentas encendido el gastos
  apaga el doble factor y la recuperación de contraseña, Wayfinder no genera esas rutas y la pantalla de
  seguridad de cuentas no compila. La imagen de producción compila sin `.env` y no tiene este problema.
