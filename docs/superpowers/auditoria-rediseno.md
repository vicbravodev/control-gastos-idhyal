# Auditoría del rediseño: pantalla por pantalla

Fecha: 20 dic 2026 · rama `main` (3a3cfbf) · IDHYAL en http://localhost:8090 y Conasim en http://127.0.0.1:8091.

## Resumen

- **El rediseño está completo solo en la navegación, la bandeja de contabilidad, la lista de solicitudes y crear.**
- **El detalle de la solicitud está a medias.** El encabezado y el marco "Te toca…" son nuevos, pero dentro de ese marco aprobar, revisar comprobación y cuadrar saldo siguen con las tarjetas viejas. Comprobar y pagar ya usan piezas nuevas, pero no la composición del lienzo.
- **Sin rediseñar por dentro:** presupuestos, reporte de gastos, toda Administración, Mi cuenta (perfil, seguridad, apariencia, avisos) y las pantallas de acceso. Solo heredaron la barra superior y los colores.
- Los inicios del asesor y del coordinador usan la bandeja genérica de contabilidad, no su lienzo propio.
- **Qué ya estaba anotado y qué se pasó.** Anotado como paso 3d: presupuestos, reportes, administración y la tarjeta de cuadre. No estaba anotado en ningún paso: aprobar, la composición de revisar y de comprobar, los inicios por rol, acceso, Mi cuenta, avisos, y los menús y diálogos.

Cómo se hizo: se capturó cada pantalla con cada rol demo en escritorio y celular (216 capturas) y se comparó contra los lienzos dibujados del artifact `43330931-260a-4a30-adef-0a685a829141` y contra el código. Los lienzos solo se dibujaron en su estado inicial: los diálogos, estados vacíos y pestañas ocultas se leyeron del HTML.

Roles: SA super administrador · SG secretario general · CO contabilidad · CR coordinador regional · CE coordinador estatal · AS asesor. Salen de los permisos de la base demo.

Estados: **Fiel** (rediseñada y fiel) · **Diferencias** (rediseñada con diferencias) · **Sin rediseñar** · **Sin lienzo**.

## Tabla

### Sistema y acceso

| Pantalla | Ruta | Roles | Lienzo | Estado | Qué falta |
|---|---|---|---|---|---|
| Barra superior | todas | todos | AppBar | Diferencias | Falta el buscador "Buscar folio o persona ⌘K". Lo demás coincide, incluida la marca Conasim. |
| Barra de celular | todas | todos | BarraMovil | Diferencias | Las 5 pestañas están. En detalle, crear y comprobar el lienzo cambia la barra de arriba por flecha de regreso + folio (o ✕ + título); la app deja logo + nombre de sección. |
| Iniciar sesión | `/login` | sin sesión | Acceso, Acceso-celular | Sin rediseñar | Sigue la tarjeta centrada del starter. El lienzo: mitad panel de marca oscuro con los 3 pasos, mitad hoja de acceso, campos de 48 px, pie "Acceso solo para personal". En celular, franja de marca arriba y formulario sobre el papel. |
| Verificación en dos pasos | `/two-factor-challenge` | sin sesión | Acceso (estado "código") | Sin rediseñar | `auth/two-factor-challenge.tsx` usa el layout viejo. Solo se revisó por código. |
| Recuperar contraseña | `/forgot-password` | sin sesión | Recuperar | Sin rediseñar | Sigue en inglés ("Forgot password", "Email password reset link"). Falta la composición del acceso y el mensaje de confirmación. |
| Nueva contraseña | `/reset-password/{token}` | sin sesión | Sin lienzo | Sin rediseñar | En inglés ("Reset password"). Debe seguir a Recuperar. |
| Confirmar contraseña | `/user/confirm-password` | todos | Sin lienzo | Sin rediseñar | En inglés ("Confirm your password"). Aparece al entrar a Seguridad. |
| Verificar correo | `/email/verify` | todos | Sin lienzo | Sin rediseñar | La verificación de correo está encendida en Fortify. `auth/verify-email.tsx` usa el layout viejo. Solo se revisó por código. |
| Registro | `auth/register.tsx` | — | — | — | El registro está apagado en `config/fortify.php` y la ruta da 404. Archivo muerto del starter: borrar. |
| Sin permiso (403) | cualquiera | todos | Sin lienzo | Sin rediseñar | Página en blanco con "403 · This action is unauthorized." en inglés y sin barra. |
| Menús y diálogos | campana de avisos, menú de cuenta, hoja "Más" del celular, confirmar aprobación, cancelar solicitud, eliminar cuenta, activar dos pasos | todos | Sin lienzo propio. Patrones Dialogo y Toast | Sin rediseñar | Solo por código: `notification-header-widget.tsx`, `two-factor-setup-modal.tsx` y las bases `ui/dialog`, `ui/dropdown-menu` y `ui/sheet` siguen con las clases del starter (`text-muted-foreground`, `rounded-xl`). Heredan los colores nuevos, no la forma. |
| Colores de estado | todas | todos | Mapa de estados del design system | Diferencias | `status-badge.tsx` no sigue el mapa en tres estados: "Por comprobar" sale azul (el mapa dice ámbar), "En revisión" sale ámbar (el mapa dice azul) y "Comprobación rechazada" sale roja (el mapa dice ámbar). Los lienzos tampoco coinciden entre sí: Detalle pinta "En revisión" azul y Solicitudes ámbar. Falta decidir cuál manda. |

### Pendientes

| Pantalla | Ruta | Roles | Lienzo | Estado | Qué falta |
|---|---|---|---|---|---|
| Bandeja de contabilidad | `/dashboard` | CO, SA, SG | Main, Bandeja-celular | Diferencias (menores) | Falta el botón "Exportar". Las fichas de filtro son píldoras con borde azul; el lienzo y el design system piden ficha cuadrada con la activa invertida (fondo tinta). El lienzo dice "Cuadrar sobrante", la app "Cuadrar saldo". En celular los 4 indicadores ocupan media pantalla antes de la lista; el lienzo los resume en una línea ("$30,650.00 en total · lo más viejo arriba"). |
| Inicio del asesor | `/dashboard` | AS | Inicio-asesor | Diferencias | Usa la bandeja genérica. El lienzo: tabla "Comprobar o corregir" dentro del marco ámbar de "Te toca", con el motivo del rechazo en la fila; panel lateral "Tus gastos en números"; "En curso con otras personas" como tabla de libro con columna "Quién la tiene" y total; botón "Comprobar directo". Sobran los indicadores y las fichas. |
| Inicio del coordinador | `/dashboard` | CR, CE | Inicio-coordinador | Diferencias | Usa la bandeja genérica. El lienzo: "Te tocan N aprobaciones", tabla con columnas Paso y "Quedaría del presupuesto" (Cabe / No cabe), panel lateral con el presupuesto de la región y "También en tu región", y la hoja "Tus solicitudes". |
| Bandejas viejas (4) | `/expense-requests/approvals/pending`, `/payments/pending`, `/expense-reports/pending-review`, `/settlements/pending-balances` | CR, CE, CO, SA | El lienzo las elimina | Sin rediseñar | Siguen vivas con `PageHeader`, `ListTable` y `TableToolbar` viejos. Redirigir a `/dashboard` con el filtro puesto y quitar las páginas. Ojo: el campo "Tolerancia de excedente (%)" se edita en `pending-review`; hay que moverlo antes de quitar la página. |

### Solicitudes

| Pantalla | Ruta | Roles | Lienzo | Estado | Qué falta |
|---|---|---|---|---|---|
| Lista | `/expense-requests` | todos | Solicitudes, Solicitudes-celular | Diferencias (menores) | Los filtros ocupan 3 renglones (búsqueda / selects / fichas); el lienzo usa 2: búsqueda + región como segmento + fechas en un renglón, y fichas de estado debajo. Mismas fichas en píldora que en la bandeja. **El select "Estado" filtra por estado de la república, no por estado de la solicitud**, y la columna "Estado" de la tabla sí es el de la solicitud: el mismo nombre para dos cosas. El estado de la solicitud solo se filtra con las fichas, que agrupan ("Rechazadas y canceladas", "En aprobación" incluye Enviada). Esto explica el "no veo por estado" de Victor: renombrar el select a "Estado de la república" y decidir si hace falta un filtro por cada estado de la solicitud. |
| Detalle: marco general | `/expense-requests/{id}` | todos | Detalle* | Diferencias | Faltan las migas ("Pendientes › folio"). "Datos" alinea el valor a la izquierda; el lienzo, a la derecha. La cadena solo lista aprobadores: el lienzo numera también pago, comprobación y cuadre, y marca el paso actual con "Te toca · desde hace N días". La bitácora viene colapsada; en el lienzo está abierta. "Documentos" no cuenta recibos ni lista los archivos adjuntos, y usa el selector de archivo nativo ("Elegir archivos"). "Balance comprobado" escribe el excedente con signo negativo ("−$3,500.00"); el design system pide palabras ("de más"). En cancelada no se ve arriba quién canceló ni por qué; en comprobada no dice qué sigue. La rechazada no se pudo abrir con los usuarios demo (403 por territorio). |
| Detalle: aprobar | `/expense-requests/{id}` (en aprobación) | CR, CE, CO, SA | No hay lienzo propio. Patrón TarjetaDecision + `.decision` de Detalle | Sin rediseñar | `components/active-approval-card.tsx` es una `Card` vieja metida dentro del marco nuevo: tarjeta dentro de tarjeta, "Tu aprobación · Paso 2", textarea de rechazo a todo el ancho siempre visible y botón rojo relleno. El patrón pide: pregunta con el monto ("¿Apruebas $2,500.00 para…?"), franja de cifras (solicitado, disponible del presupuesto, cómo quedaría), el aviso de presupuesto pegado a los botones (hoy va fuera del marco), "Aprobar" primario y "Rechazar" en contorno que abre la nota obligatoria. |
| Detalle: registrar pago | igual (por pagar) | CO, SA | Detalle-pagar | Diferencias | El renglón de campos ya coincide. Faltan: la franja Solicitado / Aprobado / Pagado / Por pagar, el nombre de quien cobra en el título, "Aprobada el… espera desde hace N días" en la cabecera del marco, la barra de presupuesto dentro del marco y el prefijo "$" en el monto. |
| Detalle: revisar comprobación | igual (en revisión) | CO, SA | Detalle, Detalle-celular | Diferencias (grandes) | La decisión está enterrada: aviso "Tienes 1 comprobación por revisar… ábrela abajo", luego un acordeón y dentro la tarjeta. El lienzo la pone arriba con las 4 cifras (Aprobado, Comprobado, Sobrante, Total en el XML en rojo si no cuadra), el aviso "El CFDI no cuadra", y tres botones: Aprobar, Pedir cambios, Rechazar. En la app no existe "Pedir cambios", la nota es un textarea a todo el ancho y Rechazar es rojo relleno. La comprobación se ve en dos tarjetas viejas de etiqueta-valor (`expense-report-summary-card`, `expense-report-cfdi-card`); el lienzo usa una tabla de libro (emisor, folio fiscal, fecha, declarado, en el XML) con total. El sello "En revisión" sale ámbar; el lienzo lo pinta azul. |
| Detalle: cuadrar saldo | igual (por cuadrar) | CO, SA | Detalle-cuadre | Sin rediseñar | `_show/settlement-card.tsx` es la tarjeta vieja: lista "Balance", selector de archivo nativo y un botón a todo el ancho. El lienzo: título "Asesor Oaxaca debe devolver $150.00", franja de 4 cifras con "Quién paga la diferencia", y dos pasos lado a lado (1 Registra la devolución con zona de carga; 2 Cierra el cuadre con nota opcional). Tiene dos casos: sobrante y excedente. |
| Detalle: cerrada | igual (cerrada) | todos | Detalle-cerrada | Diferencias | Faltan: la franja "Cerrada el… por… es de solo lectura", la hoja "Resumen financiero" (4 cifras + tabla de movimientos con "Sumas iguales"), la tarjeta lateral "Cuadre" con la nota de cierre y los archivos adjuntos en Documentos. |
| Detalle: comprobar | igual (por comprobar o comprobación rechazada) | quien pidió: AS, CE, CR, CO, SG | Comprobar, Comprobar-celular | Diferencias (grandes) | Usa piezas nuevas pero no la composición. El lienzo: título "Comprueba tu gasto de…", tabla "Comprobantes" con Declarado contra En el XML y total, hoja "Agregar comprobante" con UNA zona de carga (XML y PDF juntos) y Etiqueta / Tipo / Monto en un renglón, y panel lateral "Cómo vas" (te pagaron, llevas comprobado, sobrante, barra de avance, avisos) con el botón primario "Terminé de comprobar". La app: dos zonas de carga al 50 % y los campos estirados a los 1160 px del marco, botón secundario "Cargar comprobante", sin panel "Cómo vas" y sin tabla. Con la comprobación rechazada no se muestra el motivo: el código solo dice "vuelve a cargar o quita las facturas rechazadas". En celular el lienzo abre con el resumen y dos botones grandes ("Subir XML y PDF" / "Foto del recibo") y muestra "Leímos tu XML"; la app apila el formulario de escritorio. |
| Nueva solicitud | `/expense-requests/create` | todos | Crear, Crear-celular | Diferencias (menores) | Faltan las migas, la barra de presupuesto en "Resumen" y la tarjeta "Quién la aprueba" con los nombres reales de la política. En celular el lienzo es un formulario corto con ✕ y "Enviar a aprobación" fijo abajo; la app apila las tres hojas y deja el resumen al final. |
| Editar solicitud | `/expense-requests/{id}/edit` | quien pidió | Sin lienzo | Sin lienzo | Ya usa las piezas de Crear. Sin pendientes. |
| Reembolso | `/expense-requests/reimbursements/create` | todos | Reembolso | Diferencias | Título distinto ("Pedir un reembolso" contra "Ya pagué: comprobar directo"). El lienzo es una sola hoja con pie de acciones; al lado, "Qué sigue" en 3 pasos y "¿Todavía no pagas?". La app lo parte en dos hojas y un "Resumen" casi vacío. |

### Presupuestos y reportes

| Pantalla | Ruta | Roles | Lienzo | Estado | Qué falta |
|---|---|---|---|---|---|
| Presupuestos | `/budgets` | CO, SG, SA | Presupuestos | Sin rediseñar | Sigue con `PageHeader`, `StatCard` y tarjetas `BudgetGauge` en rejilla. El lienzo: franja de 4 cifras (con Disponible y barra apilada), fichas Activos / Cancelados / Todos con conteo, y tabla de libro (alcance, periodo, prioridad, asignado, uso, comprometido, pagado, disponible) con total. |
| Nuevo presupuesto | `/budgets/create` | CO, SG, SA | Presupuesto-nuevo | Sin rediseñar | Tarjeta "Datos" vieja. El lienzo: alcance como segmento (Usuario / Rol / Estado / Región), panel lateral "Así queda en la lista" y "Cómo se descuenta". |
| Editar presupuesto | `/budgets/{id}/edit` | CO, SG, SA | Sin lienzo | Sin rediseñar | Debe seguir a Nuevo presupuesto; el historial va como Bitácora. |
| Reporte de gastos | `/reports/expenses` | CO, SA | Reporte-gastos | Sin rediseñar | Tarjetas con icono del starter, 11 mini tarjetas de estado y una tabla que se corta a la derecha (la columna "Solicitado" queda a medias). Los filtros están ocultos tras un botón. El lienzo: hoja de filtros, 4 indicadores, "Por estado" agrupado en trámite / pagadas / terminadas, gasto por región y por concepto, tabla de libro con totales y "Exportar Excel". En celular los montos de los indicadores se salen de su caja. |

### Administración

La columna lateral (NavegacionLocal) ya está. Por dentro todo sigue con `Heading`, `PageHeader`, `TableToolbar` y `Card` viejos.

| Pantalla | Ruta | Roles | Lienzo | Estado | Qué falta |
|---|---|---|---|---|---|
| Usuarios | `/admin/users` | SA, SG | Usuarios | Sin rediseñar | El lienzo filtra por rol con fichas y conteo, muestra el rol en texto (no en etiquetas de color), tabla de libro y pie con el total. |
| Nuevo / editar usuario | `/admin/users/create`, `/{id}/edit` | SA, SG | Usuario-nuevo | Sin rediseñar | Una sola tarjeta "Datos". El lienzo: tres hojas (Identidad, Lugar en la organización, Contraseña inicial) y panel lateral con lo que puede hacer el rol elegido. |
| Roles | `/admin/roles`, `/create`, `/{id}/edit` | SA | Roles | Sin rediseñar | Tres páginas separadas con la lista ordenada por slug y los permisos en lista plana. El lienzo es una sola página: lista con barra "18 de 31", matriz "Qué puede hacer cada rol" y editor con módulos plegables. |
| Regiones, estados, departamentos | `/admin/regions`, `/admin/states`, `/admin/departments` y sus `/create` y `/edit` | SA | Catalogos | Sin rediseñar | Hoy son 9 páginas (regiones como tarjetas, lo demás tablas). El lienzo las junta en "Catálogos de organización" con pestañas y un formulario de alta al lado. |
| Conceptos de gasto | `/expense-concepts`, `/create`, `/{id}/edit` | CO, SG, SA | Conceptos | Sin rediseñar | El lienzo: fichas Todos / Activos / Inactivos, tabla de libro con total y alta en el panel lateral, sin páginas aparte. |
| Políticas de aprobación | `/approval-policies` | SG, SA | Politicas | Sin rediseñar | La cadena es un renglón de texto. El lienzo la dibuja como diagrama de pasos (enviada → paso 1 → paso 2 → aprobada) con pie Aplica a / Vigencia / Pasos. |
| Nueva / editar política | `/approval-policies/create`, `/{id}/edit` | SG, SA | Politica-nueva | Sin rediseñar | El lienzo: panel lateral "Vista previa de la cadena" y "Cómo se encadenan los pasos", pasos con segmento En orden / Basta con uno / Todos firman, flechas para reordenar y hoja "Condiciones de monto". La condición de monto ya funciona, pero dentro de la tarjeta vieja. |

### Mi cuenta

| Pantalla | Ruta | Roles | Lienzo | Estado | Qué falta |
|---|---|---|---|---|---|
| Avisos | `/notifications` | todos | Notificaciones | Sin rediseñar | Tarjeta "Bandeja" del starter. El lienzo: dentro de "Mi cuenta" con navegación lateral, fichas Todas / Sin leer, grupos Hoy / Ayer / Antes, sello "Te toca comprobar" y folio. |
| Perfil | `/settings/profile` | todos | Perfil | Sin rediseñar | Layout "Configuración" del starter. El lienzo: hoja con avatar, "Datos que lleva la empresa" de solo lectura (rol, región, ingreso) y eliminar cuenta sin la caja roja. |
| Seguridad | `/settings/security` | todos | Seguridad | Sin rediseñar | Solo se revisó por código (pide confirmar contraseña). El lienzo: hoja Contraseña y hoja "Verificación en dos pasos" con los códigos de recuperación. |
| Apariencia | `/settings/appearance` | todos | Apariencia | Sin rediseñar | Hoy son tres botones. El lienzo: tres tarjetas de tema y la muestra "Así se ven tus cifras" en claro y oscuro. |

Celular: solo hay lienzo de celular para Acceso, Bandeja, Solicitudes, Detalle, Crear y Comprobar. El resto no tiene lienzo de celular.

## Siguientes pasos

Ordenados por lo que más se usa. Cada uno cabe en un PR.

1. **Decisiones del detalle: aprobar, revisar y cuadrar.** Es lo que Victor vio con el perfil de contador. Un solo componente de decisión (pregunta con monto, franja de cifras, aviso, botones) para los tres casos.
   - `resources/js/components/active-approval-card.tsx`
   - `resources/js/pages/expense-requests/_show/action-required-card.tsx`, `settlement-card.tsx`, `expense-report-review-card.tsx`, `expense-reports-section.tsx`, `expense-report-summary-card.tsx`, `expense-report-cfdi-card.tsx`, `budget-check-notice.tsx`
   - `resources/js/pages/expense-requests/show.tsx`
   - Antes de construir (regla: nada de front sin lienzo aprobado): dibujar y aprobar el lienzo de "aprobar una solicitud", que hoy no existe.
   - Decidir antes: "Pedir cambios" no existe en el código; o se construye o se quita del lienzo.
   - Decidir antes: qué color llevan "En revisión", "Por comprobar" y "Comprobación rechazada" (`components/status-badge.tsx`).
2. **Comprobar y pagar según el lienzo.** Panel "Cómo vas", tabla de comprobantes, una sola zona de carga, motivo del rechazo arriba; franja de cifras y presupuesto en el pago. Incluye la versión de celular.
   - `_show/expense-report-submit-card.tsx`, `_show/record-payment-card.tsx`, `show.tsx`
3. **Resto del detalle.** Migas, cadena completa con pago / comprobación / cuadre, bitácora abierta, resumen financiero y franja de cerrada, documentos con adjuntos y zona de carga propia.
   - `show.tsx`, `_show/documents-section.tsx`, `_show/document-timeline-card.tsx`, `_show/payment-summary-card.tsx`, `components/idhyal/approval-timeline.tsx`, `components/idhyal/detail-row.tsx`
   - Borrar lo que ya nadie usa: `_show/progress-stepper.tsx`, `request-detail-card.tsx`, `cancel-card.tsx`, `submission-attachments-card.tsx`, `components/approvals-card.tsx`.
4. **Inicios por rol, filtros y bandejas viejas.** Renombrar el select "Estado" de Solicitudes; inicio del asesor y del coordinador según su lienzo; redirigir las 4 bandejas viejas y mover la tolerancia de excedente; fichas de filtro como en el design system; botón Exportar.
   - `resources/js/pages/dashboard.tsx`, `pages/expense-requests/index.tsx`, `pages/expense-requests/{approvals,payments,expense-reports,settlements}/*`, `app/Services/Inbox/PendingInbox.php`, `routes/web.php`
5. **Presupuestos y reporte de gastos** (el paso 3d que ya estaba anotado).
   - `pages/budgets/{index,create,edit}.tsx`, `pages/reports/index.tsx`, `components/idhyal/{stat-card,budget-gauge,page-header,info-alert}.tsx`
6. **Acceso.** Login, dos pasos, recuperar, nueva contraseña, confirmar contraseña, verificar correo y 403; todo en español.
   - `pages/auth/*.tsx`, `layouts/auth/*`, `layouts/auth-layout.tsx`; borrar `auth/register.tsx`
7. **Mi cuenta.** Navegación lateral compartida para perfil, seguridad, apariencia y avisos.
   - `layouts/settings/layout.tsx`, `pages/settings/*.tsx`, `pages/notifications/index.tsx`, `components/{appearance-tabs,delete-user,two-factor-*,heading}.tsx`
8. **Administración: personas.** Usuarios y roles.
   - `pages/admin/users/*`, `pages/admin/roles/*`, `components/permission-matrix.tsx`, `components/table-toolbar.tsx`
9. **Administración: catálogos y reglas.** Catálogos de organización en una página, conceptos, políticas con diagrama.
   - `pages/admin/{regions,states,departments}/*`, `pages/expense-concepts/*`, `pages/approval-policies/*`, `components/approval-policies/*`
10. **Detalles sueltos.** Buscador ⌘K en la barra; barra de celular con regreso en detalle, crear y comprobar; crear y reembolso (migas, presupuesto en el resumen, "Quién la aprueba", "Qué sigue").
    - `components/app-shell.tsx`, `pages/expense-requests/create.tsx`, `pages/expense-requests/reimbursements/create.tsx`
    - Menús y diálogos: `components/notification-header-widget.tsx`, `components/two-factor-setup-modal.tsx`, `components/confirmation-dialog.tsx`, `components/ui/{dialog,dropdown-menu,sheet}.tsx`

Falta dibujar antes de construir: aprobar una solicitud (solo existe el patrón), editar presupuesto, nueva contraseña, confirmar contraseña, verificar correo, 403 y el celular de todo lo que no es bandeja, solicitudes, detalle, crear y comprobar.

Los lienzos usan el calendario nativo en las fechas; la regla de Victor (nada de calendarios nativos) manda, y la app ya la cumple.

## Capturas

Están en una carpeta temporal de la sesión; se pueden perder al reiniciar.

- App, 216 capturas de página completa: `/private/tmp/claude-501/s/071285999656/scratchpad/audit/`. Nombre: `<rol>_<ruta>[-cel].png`, con rol `cont`, `ases`, `creg`, `cest`, `secr`, `adm`, `cona` (Conasim) y `anon` (sin sesión).
- Lienzos dibujados: `/private/tmp/claude-501/s/071285999656/scratchpad/lienzos/`.
- Lienzo y app lado a lado (lienzo a la izquierda): `/private/tmp/claude-501/s/071285999656/scratchpad/pares/`. Los más útiles: `detalle-revisar.png`, `detalle-pagar.png`, `detalle-cuadre.png`, `detalle-cerrada.png`, `comprobar.png`, `aprobar-coord.png`, `inicio-asesor.png`, `inicio-coord.png`, `cel-detalle-comprobar.png`, `presupuestos.png`, `reporte.png`, `roles.png`, `politicas.png`, `acceso.png`.
- Para repetirlas: `shotfull.cjs` (app), `anon.cjs` (sin sesión), `render.cjs` (lienzos) y `par.py` (lado a lado), en `/private/tmp/claude-501/s/071285999656/scratchpad/`.
