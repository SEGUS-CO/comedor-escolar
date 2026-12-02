# Informe de la noche: demo de presentación (2026-12-02)

**Rama:** `demo/presentation`, creada desde `ops/deploy`, que ya incluye hardening. Subida a GitHub por SSH.
**No toqué `main`**, no hice merge y no usé sudo. Solo usé las bases `comedor_dev` y `comedor_test` del
PostgreSQL local.

**Para presentar:** `scripts/demo.sh`, abrir http://localhost:8000 y seguir el guion de [DEMO.md](DEMO.md).
Contraseña de todas las cuentas: `demo1234`.

---

## 1. Qué quedó funcionando

Todo lo siguiente lo verifiqué con peticiones HTTP reales contra `scripts/demo.sh`, con cada usuario de demo, y
lo cubren pruebas automáticas. Al final, `storage/logs/laravel.log` tenía **0 errores**.

### P1: lo que se ve en la presentación (completo)

| # | Funcionalidad | Estado |
|---|---|---|
| 1 | **Login con Breeze adaptado a RLS:** `fn_auth_find_user_by_email`, sin registro público, logo SVG propio, diseño responsive, menú según permisos, selector es/en | ✅ |
| 2 | **`php artisan demo:setup`:** solo con `APP_ENV=local` y sobre `comedor_dev`. Rehace la base como `comedor_owner`, migra, carga el seed y asigna `demo1234`. Las 4 cuentas pedidas; la acudiente tiene 2 alumnos | ✅ |
| 2b | **Seed realista:** "Colegio Demo" (COP, America/Bogota, $ 12.000), 60 alumnos de 1° a 11°, 3 semanas de historial en días hábiles, 7 con saldo bajo, 2 en cero, 4 recargas de hoy | ✅ |
| 3 | **POS a pantalla completa:** campo siempre enfocado para lector USB, cámara (html5-qrcode por npm), búsqueda manual, resultado grande verde/amarillo/rojo con el motivo traducido, sonidos distintos, llave UUID por intento con reintento seguro, contador del día, "reversar último" con motivo | ✅ |
| 4 | **Alumnos:** listado con búsqueda y filtros de grado y saldo, alta y edición, ficha con saldo, acudientes, historial y QR | ✅ |
| 5 | **QR:** emitir, revocar y reemitir. El token en claro se muestra una sola vez. **Hoja de stickers** carta, filtrable por grado, imprimible | ✅ |
| 6 | **Recargas en tesorería:** atajos 1/5/10/20/mes/año, efectivo o transferencia, total calculado con `Money` en el servidor, aprobación con `fn_approve_top_up`, comprobante imprimible y **PDF (DomPDF, carta)**, protección contra doble clic | ✅ |
| 7 | **Tablero:** almuerzos de hoy y de la semana, recargas del día por canal, ingresos, lista de saldo bajo con botón "Recargar", gráfico de consumo por día (Chart.js por npm) y valor de los almuerzos prepagados | ✅ |

### P2: portal y pago en línea (completo)

| # | Funcionalidad | Estado |
|---|---|---|
| 8 | **Portal de acudientes** para celular: sus alumnos (un alumno ajeno da 404), saldo, alerta, historial y "Comprar almuerzos" con compra mínima por colegio | ✅ |
| 9a | **`DemoGateway`:** página de pago simulada (aprobar o rechazar) que genera un **webhook firmado** y lo pasa por el mismo flujo real: `gateway_events`, idempotencia y `fn_approve_top_up` como usuario de sistema | ✅ |
| 9b | **`WompiGateway`:** checkout web con firma de integridad, verificación del checksum de eventos y montos en centavos, configurable por `.env` | ⚠️ Implementado y probado con payloads de ejemplo, **no contra el sandbox** (no había llaves) |
| 9c | **Webhook:** un evento repetido devuelve `duplicate` y no acredita dos veces; una firma falsa da 401 y queda guardada sin procesar; un monto distinto no se acredita | ✅ |
| 9d | **Aviso de comisión** en el portal (configurable) | ✅ (tarifas de ejemplo) |
| 10 | **Alerta de saldo bajo por correo en cola:** máximo una por alumno y día, garantizado por la base. El worker la procesó en la prueba final y el correo quedó en el log | ✅ |

### P3: complementos (completos en versión funcional)

| # | Funcionalidad | Estado |
|---|---|---|
| 11 | **Configuración:** precios con vigencia (el nuevo cierra el actual; los solapes se rechazan), configuración regional (moneda bloqueada si ya hay dinero, idioma, zona, umbral, recarga mínima, horario de servicio), usuarios y roles con `fn_create_school_user` | ✅ |
| 12 | **Reportes:** consumos, recargas, saldos y movimientos, con vista previa y **Excel** (encabezado congelado, autofiltro, números como números, fechas como fechas, códigos como texto) | ✅ |
| 13 | **Importación de alumnos** desde CSV o Excel, con vista previa y validación por fila. No guarda nada si hay errores; detecta `,` o `;` y UTF-8 o Windows-1252 | ✅ |
| 14 | **Ajustes y devoluciones** desde la ficha (`fn_adjust_balance`, `fn_refund`), idempotentes | ✅ |

### Decisiones del arquitecto aplicadas

- **Alta de usuarios** solo con `fn_create_school_user` (usuario y primer rol en una transacción). Se revirtió la
  regla "visible para quien lo creó" y `comedor_app` ya no puede hacer `INSERT` en `users`.
- **Lista de colegios para el platform admin:** ya estaba así desde la fase anterior.
- **Usuario de sistema para webhooks:** `system@comedor-escolar.invalid`, inactivo y sin contraseña.

## 2. Qué quedó simulado o simplificado

- **La pasarela de la demo es simulada** (`PAYMENT_GATEWAY=demo`): no se mueve dinero.
- **Wompi no se probó contra el sandbox.** Faltan las llaves `pub_test_…` y registrar la URL de eventos
  `https://<dominio>/webhooks/wompi`.
- **El correo va al log** (`MAIL_MAILER=log`), como pediste.
- **Historial del seed:** los consumos de las 3 semanas se cargan directamente como dueño, porque la función solo
  acepta las últimas 12 horas. Las compras históricas muestran la fecha de su recarga, aunque en el libro quedan
  con la hora real de la carga (el trigger no deja falsear fechas).
- **QR de demo predecibles** (`DEMO-A001`…), para teclearlos en el POS sin lector. Solo existen en `comedor_dev`.

## 3. Qué no se hizo

- **Selector de colegio** en la interfaz (la ruta existe). Con un solo colegio no hace falta.
- **Pantalla para asignar contraseña.** Los usuarios nuevos la eligen con "¿Olvidaste tu contraseña?".
- **Importación de acudientes.** Solo se importan alumnos.
- **Pruebas en navegador real.** No hay navegador en este equipo: el HTML y las APIs JSON están probados por
  HTTP, pero **el JavaScript (POS, cámara, gráfico, formulario de recarga) solo pasó revisión de sintaxis**.
  Recomiendo abrir el POS y el tablero 10 minutos antes de presentar.
- **Suite sobre PostgreSQL 18.** Esta noche corrí todo contra el PostgreSQL 16 local, como pediste; el CI la corre
  sobre 18.
- **PR de esta rama:** no lo abrí (no lo pediste esta vez, y `gh` sigue sin sesión).

## 4. Problemas encontrados y corregidos

1. **El route model binding corría antes del middleware del colegio.** Las fichas daban 404 porque el alumno se
   buscaba bajo RLS sin contexto. Ahora `SetCurrentSchool` tiene prioridad sobre `SubstituteBindings`.
2. **Un error de negocio dentro de una transacción la dejaba abortada.** Ahora las funciones de dinero corren en
   `DB::transaction`, que dentro de una transacción es un savepoint.
3. **Reset de contraseña bajo RLS:** sin `app.user_id`, el `UPDATE` afectaba 0 filas sin dar error. Se fija el
   usuario antes de guardar.
4. **Las pruebas T24 y T25 asumían una sola migración.** Ahora revierten todas, y T25 verifica que la reversa de
   la **migración base** se niega si hay dinero.
5. **La prueba de "texto escrito a mano en vistas" daba falsos positivos** con `->` dentro de atributos. La hice
   consciente de comillas y directivas, y verifiqué con un control positivo que sigue detectando texto real.
6. **`PHP_CLI_SERVER_WORKERS` no tenía efecto sin `--no-reload`.** Corregido en `scripts/demo.sh`.
7. **Seed:** nombres repetidos entre alumnos que no eran hermanos. Corregido.

## 5. Resultado de `composer test`

Última corrida: PostgreSQL 16.15 local, base `comedor_test` creada y destruida por el script.

```
PHPUnit:  Tests: 90 passed (393 assertions)
All checks passed: 86 groups/tests OK on 16.15
```

- **Pruebas SQL del núcleo de dinero (Fase 0.1):** todas siguen pasando, sin debilitar ninguna.
- **Pruebas nuevas de base de datos:** T59a–f (`fn_create_school_user`) y T60 (usuario de sistema).
- **Pruebas Feature nuevas, 32:**
  - login por rol;
  - POS: registro, saldo bajo, sin saldo, ya almorzó, QR inválido, reintento idempotente, búsqueda y reverso;
  - QR: emisión de una sola vez, revocación y stickers;
  - recarga en efectivo con doble envío y PDF;
  - pago demo aprobado y rechazado, webhook repetido, firma falsa y compra mínima;
  - el portal solo ve sus alumnos y el cajero no entra a configuración;
  - gestión: usuarios, precios, moneda bloqueada, reportes, importación y ajustes.
- **Unitarias de Wompi, 5:** firma de integridad, checksum, normalización y comisión.

## 6. Supuestos que hay que confirmar

El detalle, en inglés, está en [ASSUMPTIONS.md](ASSUMPTIONS.md). Resumen:

1. **Dos seeds:** `demo.sql` sigue siendo el de las pruebas y `presentation.sql` es el de la demo. (A1)
2. **Atajos de recarga:** "mes" = 20 almuerzos y "año escolar" = 200. (A6)
3. **Rol nuevo `treasurer`.** ¿La lista de permisos es correcta? **Los cajeros también pueden reversar** un
   cobro equivocado. (B1, B2)
4. **Correo que ya existe:** `fn_create_school_user` solo le agrega el rol. El administrador se entera de que ese
   correo existe. (B3)
5. **Contraseña de usuarios nuevos:** la eligen con "¿Olvidaste tu contraseña?"; falta un flujo de invitación.
   (B4)
6. **Alerta de saldo bajo:** solo después de un almuerzo en el POS, no tras ajustes ni devoluciones. (C2)
7. **Imprimir stickers reemite los QR** de esos alumnos: los stickers anteriores dejan de funcionar. (D1)
8. **Recargas:** se aprueban de inmediato si el usuario tiene permiso. ¿Las transferencias deberían esperar a una
   segunda persona? (E1)
9. **Comisión de la pasarela:** la asume el colegio. Las tarifas de Wompi en la configuración son de ejemplo.
   (E3)
10. **Wompi:** probarlo en el sandbox y configurar el webhook. (E4)
11. **Modelos menores:** usan `$guarded` en vez de `$fillable` explícito. (G1)
