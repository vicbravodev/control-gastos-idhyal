# Parte 1: gemelo Conasim (diseño)

## Para qué
La empresa opera dos entidades, IDHYAL y Conasim, y necesita el mismo control de gastos en ambas,
con dominio, marca y datos separados. Esta parte deja las dos instancias listas desde un solo código.

## Contexto: las cuatro partes
1. **Gemelo Conasim (este documento).**
2. Sindicatos: catálogo, solicitudes ligadas a un sindicato y folio con prefijo. Solo Conasim.
3. Recibos de ingreso: comprobante de dinero ya recibido; se cancela, no se borra. Solo Conasim.
4. Usuario único: app aparte en `cuentas.idhyal.com`, con panel de usuarios. Roles y región siguen en cada sistema.

Condiciones: la parte 4 va antes de dar de alta usuarios reales en Conasim, y los bugs críticos de la
auditoría se corrigen antes de salir a producción.

## Meta
- `gastos.idhyal.com` y `gastos.conasim.com`, cada una con su base de datos y archivos.
- La marca se elige por configuración; el código es el mismo.
- Las dos se pueden levantar a la vez en local para enseñarlas.

## No entra
Sindicatos, recibos, login único, despliegue a producción y correcciones de la auditoría.

## Enfoques
| Enfoque | A cambio de | |
|---|---|---|
| Un repo, dos despliegues | Las particularidades viven como módulos que se encienden | **Elegido** |
| Copiar a un segundo repo | Cada arreglo se hace dos veces y las copias se separan | Descartado |

## Diseño
- **Selección de marca:** variable `APP_BRAND=idhyal|conasim` (default `idhyal`) y `config/brand.php` con
  nombre, logo, favicon, colores, datos para PDF y módulos encendidos (`syndicates`, `receipts`, ambos
  apagados hasta las partes 2 y 3).
- **Dónde hoy está fija la marca IDHYAL:** `app-logo.tsx`, `app-logo-icon.tsx`, `app-sidebar.tsx`,
  títulos y textos en `resources/js/pages/*`, `views/app.blade.php`, `views/pdf/layout.blade.php`
  (colores y nombre) y `DemoDataSeeder.php` (nombre del receptor CFDI). Todo pasa a leer la configuración.
- **Colores:** los de IDHYAL quedan como están. Conasim sobreescribe las variables CSS con
  `[data-brand=conasim]`. Acción principal azul del logo `#0076B3`, como en `conasim/informes`.
  El rojo `#FF1D11` y el amarillo se quedan dentro del logo para no confundirlos con error o alerta.
- **Logo:** `conasim/brand/conasim-logo.jpg`, copiado a `public/images/`. El texto inferior no se lee en
  tamaño chico, por eso el nombre va también como texto junto al logo.
- **Datos:** cada instancia tiene su base, su almacenamiento y su `APP_URL`. El RFC receptor esperado
  del CFDI se configura por instancia.
- **Carpeta:** `control-gastos-idhyal/` pasa a `control-gastos/`, fijando el nombre del proyecto de Docker
  para conservar los datos de la demo actual.
- **Claude Code:** un `CLAUDE.md` en el repo explica las dos instancias y las cuatro partes, y apunta a
  `../cuentas` cuando exista.

## Cómo se comprueba
- La suite existente sigue pasando.
- Un test por marca: nombre, logo y módulos correctos; en `conasim` no aparece "IDHYAL" en login,
  dashboard ni PDFs.
- Revisión visual de login y dashboard de ambas.

## A criterio de quien construya
Cómo levantar la segunda instancia en local (servicio extra de compose u otro proyecto), los tonos
derivados del azul y el recorte del logo.

## Decisiones pendientes del dueño
- Renombrar el repo en GitHub a `control-gastos` y hacerlo privado (hoy es público). Recomendado.
