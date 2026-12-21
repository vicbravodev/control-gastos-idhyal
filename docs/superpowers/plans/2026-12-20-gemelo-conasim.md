# Gemelo Conasim Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** El mismo código corre como IDHYAL o como Conasim según `APP_BRAND`, y las dos instancias se pueden levantar a la vez en local.

**Architecture:** Un catálogo en `config/brand.php` y una clase `App\Support\Brand` que entrega la marca activa en runtime (nada se resuelve al compilar: un solo build sirve a ambas). La UI la recibe como prop compartida de Inertia, los colores entran por `[data-brand]` en CSS y los PDF leen la misma configuración.

**Tech Stack:** Laravel 13, Inertia 2 + React 19, Tailwind 4, DomPDF, Sail (Postgres).

**Spec:** `docs/superpowers/specs/2026-12-20-gemelo-conasim-design.md`

## Global Constraints

- `APP_BRAND=idhyal|conasim`, default `idhyal`. IDHYAL debe verse igual que hoy.
- Módulos `syndicates` y `receipts`: declarados y apagados en ambas marcas.
- Conasim: acción principal `#0076B3`. El rojo `#FF1D11` y el amarillo del logo no se usan en la UI.
- Sin dependencias nuevas.
- Comandos PHP: `docker compose exec -T -u sail laravel.test <cmd>`. La suite usa SQLite en memoria (base: 421 pass, 2 skipped).
- `git add` siempre con rutas explícitas: hay `.gitignore` con cambios de permisos que no se commitean.
- No hacer push (el repo es público).
- Trabajar en este checkout, rama `feat/gemelo-conasim`, sin worktree: el contenedor monta esta carpeta. `npm` corre en el host.
- No correr `config:cache` ni `optimize`: las dos instancias comparten `bootstrap/cache`.

## Review Focus

1. `APP_BRAND` mal escrito: debe fallar con error claro, nunca caer en silencio a IDHYAL (Task 1). `Conasim` en mayúsculas sí vale.
2. Logo en PDF con ruta o MIME incorrectos: el PDF saldría sin logo (Task 3).
3. Modo oscuro en Conasim: los colores de marca también deben aplicar (Task 2).
4. Correos en Conasim: el remitente no puede decir IDHYAL (Task 1).
5. Las dos instancias abiertas en el mismo navegador: cookies cruzadas causan error 419; por eso se usan `localhost` y `127.0.0.1` (Task 4).

---

### Task 1: Configuración de marca

**Files:**
- Create: `config/brand.php`, `app/Support/Brand.php`, `public/images/logo-conasim.png`, `tests/Feature/BrandTest.php`
- Modify: `app/Providers/AppServiceProvider.php`, `app/Http/Middleware/HandleInertiaRequests.php`, `resources/js/types/global.d.ts`, `config/filesystems.php:33-39`, `.env.example`

**Interfaces:**
- Produces: `Brand::current(): array{key:string,name:string,app_name:string,logo:string,logo_alt:string,pdf:array{primary:string,accent:string},modules:array{syndicates:bool,receipts:bool}}`; `Brand::apply(): void` (fija `app.name` y `mail.from.name` con `app_name`); prop Inertia `brand` con `key,name,logo,logo_alt,modules`; env `FILESYSTEM_LOCAL_ROOT`.

| clave | idhyal | conasim |
|---|---|---|
| name | `IDHYAL` | `CONASIM` |
| app_name | `Control de Gastos IDHYAL` | `Control de Gastos CONASIM` |
| logo | `images/logo-idhyal.png` | `images/logo-conasim.png` |
| logo_alt | `IDHYAL` | `Confederación de Agrupaciones Sindicales Mexicanas — CONASIM` |
| pdf.primary / accent | `#1a3a73` / `#c09940` | `#0076B3` / `#005A8A` |

- [ ] **Step 1: Test que falla** (`BrandTest`, con `RefreshDatabase`)

```php
public function test_default_is_idhyal(): void { $this->assertSame('IDHYAL', Brand::current()['name']); }

public function test_key_is_case_insensitive(): void {
    config(['brand.key' => 'Conasim']);
    $this->assertSame('conasim', Brand::current()['key']);
}

public function test_unknown_brand_fails_loudly(): void {
    config(['brand.key' => 'conasin']);
    $this->expectException(\InvalidArgumentException::class);
    Brand::current();
}

public function test_apply_sets_app_and_mail_sender_name(): void {
    config(['brand.key' => 'conasim']);
    Brand::apply();
    $this->assertSame('Control de Gastos CONASIM', config('app.name'));
    $this->assertSame('Control de Gastos CONASIM', config('mail.from.name'));
}

public function test_login_shares_the_active_brand(): void {
    config(['brand.key' => 'conasim']);
    Brand::apply();
    $this->get('/login')->assertInertia(fn ($p) => $p
        ->where('brand.name', 'CONASIM')
        ->where('brand.modules.syndicates', false)
        ->where('brand.modules.receipts', false));
}

public function test_every_brand_logo_exists(): void {
    foreach (config('brand.brands') as $brand) { $this->assertFileExists(public_path($brand['logo'])); }
}
```

- [ ] **Step 2:** `php artisan test --filter=BrandTest` → FAIL (`Class "App\Support\Brand" not found`).
- [ ] **Step 3: Implementar.** `config/brand.php` = `['key' => env('APP_BRAND', 'idhyal'), 'brands' => [...]]`. `Brand::apply()` se llama en `AppServiceProvider::boot()`. En `filesystems.php`, `'root' => env('FILESYSTEM_LOCAL_ROOT', storage_path('app/private'))`. Agregar ambas variables a `.env.example`.
- [ ] **Step 4: Logo.** Desde `../conasim/brand/conasim-logo.jpg`, con Pillow del host: hacer transparente el fondo `#F7F7F7` exterior (flood fill desde las esquinas), recortar al contenido y guardar PNG de 512 px de lado. Revisarlo con Read.
- [ ] **Step 5:** `php artisan test --filter=BrandTest` → PASS.
- [ ] **Step 6:** Commit `feat: marca configurable por APP_BRAND`.

### Task 2: La interfaz usa la marca

**Files:**
- Modify: `resources/views/app.blade.php`, `resources/js/app.tsx`, `resources/js/components/{app-logo,app-logo-icon,app-sidebar}.tsx`, `resources/js/pages/dashboard.tsx:76`, `resources/css/app.css`, `resources/js/ssr.tsx` (mismo cambio de título que `app.tsx`)
- Delete: `resources/js/pages/welcome.tsx` (sin ruta que la use; confirmar con `grep -rn "'welcome'" app routes tests`)
- Test: `tests/Feature/BrandTest.php`

**Interfaces:**
- Consumes: prop `brand`, `Brand::current()`.
- Produces: `<html data-brand="{key}">`.

- [ ] **Step 1: Tests que fallan**

```php
public function test_conasim_login_has_no_idhyal(): void {
    config(['brand.key' => 'conasim']);
    Brand::apply();
    $this->get('/login')->assertSee('data-brand="conasim"', false)
        ->assertSee('images/logo-conasim.png', false)
        ->assertDontSee('IDHYAL')->assertDontSee('logo-idhyal');
}

public function test_no_brand_is_hardcoded_in_views_or_ui(): void {
    $hits = collect(File::allFiles(resource_path()))
        ->filter(fn ($f) => preg_match('/IDHYAL|logo-idhyal/', $f->getContents()))
        ->map->getRelativePathname()->values()->all();
    $this->assertSame([], $hits);
}

public function test_conasim_colors_cover_light_and_dark(): void {
    $css = File::get(resource_path('css/app.css'));
    $this->assertStringContainsString("[data-brand='conasim'] {", $css);
    $this->assertStringContainsString("[data-brand='conasim'].dark {", $css);
    foreach (['--brand-gold:', '--accent:', '--gold-500:', '--blue-500:'] as $token) {
        $this->assertStringContainsString($token, Str::after($css, "[data-brand='conasim'] {"));
    }
}
```

- [ ] **Step 2:** Correr → FAIL (el segundo seguirá fallando por los PDF hasta Task 3; anotarlo).
- [ ] **Step 3:** Blade: `data-brand`, favicon y apple-touch-icon desde `logo` (quitar los enlaces a `favicon.ico/svg`, que taparían al de la marca).
- [ ] **Step 4:** Componentes leen `usePage().props.brand`; el título de pestaña en `app.tsx` usa `props.name` de la página inicial en lugar de `VITE_APP_NAME`; subtítulo del dashboard y tooltip del sidebar con `brand.name`.
- [ ] **Step 5:** CSS: bajo `[data-brand='conasim']` y `[data-brand='conasim'].dark` sobreescribir `--brand-blue`, `--primary`, `--ring`, `--sidebar-ring`, `--chart-1` (claro: `#0076B3`; oscuro: `#2A9BD6`). El dorado de IDHYAL tampoco aparece en Conasim: sobreescribir además las escalas `--blue-*` (derivada de `#0076B3`) y `--gold-*` (misma escala azul), `--brand-gold`, `--accent`, `--accent-foreground`, `--chart-2`, y `--sidebar`/`--sidebar-accent` (grises fríos en vez de crema).
- [ ] **Step 6:** `npm run build`, `npm run types:check`, `npm run lint:check` sin errores; tests 1 y 3 PASS.
- [ ] **Step 7:** Commit `feat: interfaz según la marca activa`.

### Task 3: PDFs y datos de demo

**Files:**
- Modify: `resources/views/pdf/layout.blade.php`, las demás vistas en `resources/views/pdf/` con `#1a3a73`/`#c09940`, `database/seeders/DemoDataSeeder.php:805,1985`
- Test: `tests/Feature/BrandTest.php`

**Interfaces:** Consumes: `Brand::current()['pdf']`, `['logo']`, `['name']`.

- [ ] **Step 1: Test que falla**

```php
public function test_pdf_layout_uses_the_brand(): void {
    config(['brand.key' => 'conasim']);
    $html = view('pdf.layout', ['generatedAt' => now()])->render();
    $this->assertStringContainsString('CONASIM', $html);
    $this->assertStringContainsString('#0076B3', $html);
    $this->assertStringContainsString('data:image/png;base64,'.base64_encode(File::get(public_path('images/logo-conasim.png'))), $html);
    $this->assertStringNotContainsString('IDHYAL', $html);
}
```

- [ ] **Step 2:** Correr → FAIL.
- [ ] **Step 3:** Reemplazar colores, nombre y logo por la marca; el seeder usa `Brand::current()['name']` como receptor CFDI.
- [ ] **Step 4:** `grep -rn "#1a3a73\|#c09940" resources app` → sin resultados. Suite completa: `php artisan test` → PASS (incluido `test_no_brand_is_hardcoded_in_views_or_ui`).
- [ ] **Step 5:** Commit `feat: PDFs y demo según la marca`.

### Task 4: Segunda instancia en local

**Files:**
- Create: `compose.conasim.yaml`, `CLAUDE.md`
- Modify: `demo.md` (sección "Las dos instancias")

**Interfaces:** Consumes: `APP_BRAND`, `FILESYSTEM_LOCAL_ROOT`. Produces: IDHYAL en `http://localhost:8090`, Conasim en `http://127.0.0.1:8091`.

- [ ] **Step 1:** `compose.conasim.yaml` con un servicio `conasim` (`image: sail-8.5/app`, mismos volumen y red que `laravel.test`, puerto `${CONASIM_PORT:-8091}:80`) y entorno: `APP_BRAND=conasim`, `APP_NAME=Control de Gastos CONASIM` (prefijos de sesión y caché), `APP_URL=http://127.0.0.1:8091`, `DB_DATABASE=conasim`, `FILESYSTEM_LOCAL_ROOT=/var/www/html/storage/app/private-conasim`, más las variables `WWWUSER` y `LARAVEL_SAIL` del original, y `SUPERVISOR_PHP_COMMAND="/usr/bin/php -d variables_order=EGPCS /var/www/html/artisan serve --host=0.0.0.0 --port=80 --no-reload"`. Sin `--no-reload`, `artisan serve` descarta estas variables y la instancia saldría como IDHYAL. Ignorar `storage/app/private-conasim` en git.
- [ ] **Step 2:** Crear la base (`docker compose exec -T pgsql createdb -U postgres conasim` (usuario = `DB_USERNAME` del `.env`)), levantar con `-f compose.yaml -f compose.conasim.yaml up -d --no-deps conasim` y sembrar **solo esa**: antes de `migrate:fresh --seed`, comprobar que `php artisan tinker --execute="echo config('database.connections.pgsql.database');"` en el servicio `conasim` imprime `conasim`. La demo de IDHYAL no se toca.
- [ ] **Step 3: Verificar.** `/login` de cada puerto contiene su `data-brand`; login con `admin@demo.com` funciona en ambas; capturas de login y dashboard de las dos en el navegador, en claro y oscuro.
- [ ] **Step 4:** `CLAUDE.md`: un código con dos instancias, cómo levantarlas, regla "nada de marca fija en el código", las cuatro partes y que `cuentas` vivirá en `../cuentas`.
- [ ] **Step 5:** Commit `feat: instancia local de Conasim`.

### Task 5: Renombrar la carpeta

- [ ] **Step 1:** Agregar `COMPOSE_PROJECT_NAME=control-gastos-idhyal` al `.env` (conserva los volúmenes de la demo).
- [ ] **Step 2:** `docker compose -f compose.yaml -f compose.conasim.yaml stop`, `mv ../control-gastos-idhyal ../control-gastos`, volver a levantar los cinco servicios.
- [ ] **Step 3: Verificar.** `docker volume ls` sin volúmenes `control-gastos_*`; login en ambas instancias responde 200 y la demo conserva sus solicitudes.
