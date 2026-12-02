# Informe de correcciones post-demo (2026-12-03)

**Rama:** `fix/post-demo`, creada desde `demo/presentation` y subida a GitHub. **Sin merge.** No toqué `main`.
**Migración nueva:** `db/migrations/20261203000001_post-demo.sql` (con su `down`; se niega a revertir si ya hay
evidencia de transferencias o comisiones cobradas).

## 1. Qué cambió

### A) QR: reimprimir sin invalidar (prioridad máxima)

- **El token se guarda también cifrado** (`student_qr_tokens.token_encrypted`, Laravel `Crypt` con `APP_KEY`). La
  búsqueda sigue siendo por hash. El cifrado se escribe una sola vez (trigger) y la auditoría no lo guarda.
- **Tokens viejos sin cifrado:** la ficha muestra "requiere reemisión" y la hoja de stickers los lista aparte.
  `demo:setup` cifra los tokens `DEMO-A001`… de la demo, así que esos sí se pueden reimprimir.
- **Dos acciones con permisos distintos:**

| | Reimprimir (`qr_tokens.print`) | Reemitir (`qr_tokens.manage`) |
|---|---|---|
| Qué hace | Imprime el MISMO QR vigente. No invalida nada | Revoca el actual (motivo `REISSUED: …`) y crea uno nuevo |
| Por alumno | Botón en la ficha y enlace "QR" en cada fila del listado | Ficha → "Reemitir (pérdida o robo)": motivo y casilla "el sticker terminado en XXXX dejará de funcionar" |
| Por selección | Casillas del listado → "Imprimir stickers seleccionados" | Casillas → "Reemitir seleccionados": página que lista qué stickers dejan de funcionar, motivo y confirmación |
| Por grado | Como antes, pero **sin regenerar** | Doble confirmación: casilla **y** escribir el nombre del grado |

- **Posición inicial en la hoja:** fila y columna, para aprovechar hojas ya usadas en parte. La hoja es carta,
  de 3 × 7 stickers, y pagina sola.

### B) Supuestos corregidos (marcados como "Decided" en `ASSUMPTIONS.md`)

- **Reverso por cajero:**
  - permiso nuevo `movements.reverse_own_today`: solo movimientos propios y del mismo día, en la zona del colegio;
  - los cajeros **perdieron** `movements.reverse`, que queda para tesorería y administración;
  - **lo valida también la base** en `fn_reverse_movement`, con los errores `REVERSAL_ONLY_OWN`,
    `REVERSAL_ONLY_TODAY` y `REVERSAL_NOT_ALLOWED` (CE022);
  - reintentar un reverso ya aceptado nunca falla.
- **Transferencias:**
  - siempre quedan `PENDING`, con número de referencia obligatorio (CHECK en la base);
  - el comprobante es opcional: JPG, PNG, WEBP o PDF de hasta 5 MB, guardado en el disco privado;
  - tesorería las verifica en la pantalla **"Transferencias por verificar"** (permiso `top_ups.verify_transfers`):
    aprueba, o rechaza con motivo obligatorio (CHECK);
  - quedan registrados quién y cuándo, y la referencia se congela al salir de `PENDING`;
  - el efectivo se sigue aprobando al momento.
- **Comisión de la pasarela, por colegio:**
  - `SCHOOL_ABSORBS` (por defecto): el colegio la absorbe;
  - `GUARDIAN_PAYS`: el acudiente la paga, y el portal muestra almuerzos + comisión = total antes de pagar;
  - el cobro se calcula para que, descontada la comisión, el colegio reciba el valor completo de los almuerzos;
  - `gateway_payments.fee_minor` guarda la comisión cobrada.
- **Atajos de recarga por colegio:**
  - se editan en Configuración → **Recargas y pagos**: hasta 8, con etiqueta y cantidad;
  - el atajo **"Lo que queda del mes"** cuenta los días hábiles (lunes a viernes, desde hoy inclusive, **sin
    festivos**);
  - se usan en tesorería y en el portal (allí, respetando la compra mínima).
- **Permisos:**
  - **`docs/PERMISSIONS.md`** tiene la tabla rol × permiso; una prueba falla si se desalinea con la base (lo
    verifiqué rompiéndola a propósito);
  - tesorería **no** tiene `pos.register_meal`;
  - el cajero **no** tiene `settings.*` ni `reports.export`. Este último es un permiso nuevo, y el botón y la ruta
    de Excel lo exigen.

### Otros cambios

- **`ARCHITECTURE.md`:** §10 explica el token cifrado y su riesgo; §13c, todas estas decisiones.
- **`DATABASE.md`:** nuevo código de error CE022.
- **`DEPLOY.md`:** respaldar `storage/app/private` (comprobantes) y `APP_KEY`.
- **`DEMO.md`:** el guion ahora muestra la reimpresión, las 2 transferencias por verificar del seed (A010 y A021)
  y la configuración de pagos.

## 2. Pruebas

`composer test` sobre PostgreSQL 16 local (última corrida):

```
PHPUnit:  Tests: 109 passed (539 assertions)
All checks passed: 101 groups/tests OK on 16.15
```

- **SQL nuevas (15):**
  - **T61:** permisos por rol.
  - **T62a–g:**
    - el cajero reversa lo propio de hoy;
    - no puede reversar lo ajeno ni lo de ayer;
    - sin permiso, la base rechaza el reverso;
    - el admin reversa cualquier movimiento;
    - reintentar un reverso aceptado no falla.
  - **T63a–d:**
    - transferencia sin referencia;
    - efectivo con referencia;
    - rechazo sin motivo;
    - referencia congelada tras aprobar.
  - **T64a–c:** el cifrado es inmutable, se puede adjuntar una sola vez y no queda en la auditoría.
- **PHPUnit nuevas (21):**
  - **QR (9):**
    - reimprimir no cambia ni el token ni el hash, y el QR sigue sirviendo en el POS;
    - reemitir invalida el anterior;
    - un token viejo exige reemisión;
    - selección y posición inicial;
    - grado con doble confirmación;
    - selección con confirmación;
    - **un usuario que solo puede imprimir no puede reemitir ni revocar**;
    - sin permiso de impresión, 403.
  - **Post-demo (8):** transferencia pendiente con comprobante; aprobación y rechazo por tesorería (el cajero no
    puede); efectivo inmediato; reverso de lo ajeno por HTTP; comisión `GUARDIAN_PAYS`; comisión por defecto;
    atajos editables; permisos de tesorería y caja.
  - **Unitarias de atajos (3)** y **prueba de `PERMISSIONS.md` (1)**.
- **Reemplazadas:** las 2 pruebas viejas de "el QR se muestra una vez" y "la hoja reemite".
- **Núcleo de dinero:** todas las pruebas SQL anteriores siguen pasando sin cambios. Solo se ajustaron 2 inserciones
  de prueba (T48), que ahora llevan referencia de transferencia.
- **`demo:setup`:**
  - rehízo `comedor_dev` con la migración nueva;
  - 60 de 60 QR cifrados, todas las transferencias con referencia y 2 pendientes.
- **Recorrido HTTP** con las 4 cuentas de demo:
  - páginas nuevas en 200 y prohibiciones en 403;
  - imprimir la hoja de 3° desde la fila 2, columna 2 dio 6 stickers con 4 celdas vacías, y **el número de tokens
    no cambió** (60);
  - `laravel.log` sin errores.

## 3. Supuestos nuevos (detalle en `ASSUMPTIONS.md`, P1–P14)

Los que más conviene confirmar:

1. **Códigos guardados:** `SCHOOL_ABSORBS` y `GUARDIAN_PAYS`, en inglés por la regla del proyecto, en lugar de
   ABSORBE_COLEGIO y LA_PAGA_ACUDIENTE. La pantalla los muestra en español. (P1)
2. **Cálculo cuando paga el acudiente:**
   - se cobra lo necesario para que, descontada la comisión, el colegio reciba el valor completo;
   - no incluye el IVA sobre la comisión;
   - las tarifas de Wompi siguen siendo de ejemplo;
   - **la pasarela de demo ahora muestra tarifas de ejemplo** para que la opción se vea, pero no cobra. (P2, P3)
3. **Primer QR al imprimir:** imprimir a un alumno **sin ningún QR** le emite el primero, porque no invalida nada.
   (P4)
4. **Riesgo del token cifrado:** si se filtran juntas la base **y** `APP_KEY`, se exponen los QR vigentes. Si se
   cambia `APP_KEY` sin `APP_PREVIOUS_KEYS`, hay que reemitir todos. (P6)
5. **Aprobación de transferencias:**
   - la registra cualquiera con `top_ups.cash`, y queda pendiente;
   - aprobarla exige `top_ups.verify_transfers`;
   - esa regla la valida **la aplicación**, no la base: no toqué `fn_approve_top_up`, para no mover el núcleo de
     dinero. Se puede llevar a la base después. (P10)
6. **Comprobantes de transferencia:** `backup.sh` todavía no copia `storage/app/private`. Quedó documentado en
   DEPLOY; no cambié el script sin consultarte. (P11)
7. **Atajos:** "Lo que queda del mes" no descuenta festivos. Las etiquetas las escribe el colegio y no se
   traducen. (P13)

## 4. Pendiente

- **Probar en un navegador real:**
  - casillas del listado y su "seleccionar todos";
  - campos de transferencia que aparecen al elegir el canal;
  - pantalla de verificación y portal con comisión.

  Todo está probado por HTTP; el JavaScript, como antes, solo pasó revisión de sintaxis.
- **Festivos de Colombia** para "Lo que queda del mes".
- **`backup.sh`:** decidir si copia los comprobantes.
- **PR de la rama:** no lo abrí, porque no lo pediste y `gh` sigue sin sesión.
