# Demo de Comedor Escolar: cómo arrancarla y guion de presentación

## 1. Arrancar (un solo comando)

```bash
cd ~/comedor-escolar
scripts/demo.sh
```

Abre **http://localhost:8000**. El script:
1. rehace la base `comedor_dev` con datos ficticios (`php artisan demo:setup`);
2. compila la interfaz;
3. levanta el worker de colas y el servidor.

`Ctrl+C` detiene todo. Volver a correrlo **deja la demo como nueva**, y conviene hacerlo justo antes de presentar.

> `demo:setup` se niega a correr si `APP_ENV` no es `local` o si la base no es `comedor_dev`. No puede borrar
> producción.

### Primera vez en otra máquina

Necesitas PHP 8.4 (con `intl` y `pdo_pgsql`), Composer, Node 22, dbmate y PostgreSQL local.

1. Crea la base y los roles: `psql -U postgres -v db=comedor_dev -f db/bootstrap/create-roles-and-database.sql`.
2. Asigna las contraseñas de los roles con `\password comedor_owner` y `\password comedor_app`.
3. En `.env` deja:
   - `APP_ENV=local`;
   - `DB_DATABASE=comedor_dev`, `DB_USERNAME=comedor_app` y `DB_PASSWORD` con la clave de `comedor_app`;
   - `DATABASE_URL` con `comedor_owner` apuntando a `comedor_dev`.
4. Corre `scripts/demo.sh`.

## 2. Usuarios (contraseña de todos: `demo1234`)

| Usuario | Rol | Entra a |
|---|---|---|
| `admin@demo.test` | Administración del colegio | Tablero, alumnos, QR, recargas, reportes, configuración |
| `tesoreria@demo.test` | Tesorería | Tablero, recargas y comprobantes, reportes, ajustes |
| `cajero@demo.test` | Caja del comedor | POS (pantalla completa), recargas en efectivo |
| `acudiente@demo.test` | Acudiente (Marta Rincón) | Portal: sus 2 alumnos, A001 (1°) y A031 (9°) |

La pantalla de login muestra estas cuentas, solo en modo local.

## 3. Datos de la demo

- **Colegio:** "Colegio Demo" (Colombia, pesos COP, español, America/Bogota). Almuerzo a **$ 12.000**.
- **Alumnos:** 60 ficticios, de 1° a 11°, con 3 semanas de historial en días hábiles.
- **Hoy:** nadie ha almorzado todavía, así que el contador arranca en 0. Ya hay 4 recargas de esta mañana y
  **2 transferencias por verificar** (A010 y A021).
- **Saldo bajo:** A005, A012, A019, A026, A033, A040 y A047 (1 a 3 almuerzos).
- **Sin saldo:** A059 y A060.
- **QR para teclear en el POS sin lector:** `DEMO-A001` … `DEMO-A060`, escribiendo el código y pulsando Enter.
  Un lector USB hace exactamente lo mismo. **Imprimir stickers ya no los cambia**: solo "Reemitir" crea un QR
  nuevo.
- **Correos de alerta de saldo bajo:** se ven en `storage/logs/laravel.log`, porque en local el correo va al log.

## 4. Guion de presentación (12–15 minutos)

> Consejo: corre `scripts/demo.sh` 10 minutos antes. Abre dos ventanas: el navegador del computador y, si
> puedes, un celular en la misma red para el portal. Para el celular, arranca con `DEMO_HOST=0.0.0.0 scripts/demo.sh` y
> abre `http://<IP-del-computador>:8000`. Si no, simula el celular con las herramientas del navegador. La cámara
> del POS solo funciona en `localhost` o con HTTPS.

### 0. El problema (1 min). Sin pantalla, o con el login de fondo

**Qué decir:**
- "Hoy el comedor funciona con efectivo, listas en papel y fiado."
- "Los acudientes no saben cuántos almuerzos les quedan, la caja hace filas y nadie puede auditar cuánto se
  vendió y cuánto se consumió."
- "Comedor Escolar cambia eso: almuerzos **prepagados**, un **QR** por alumno y **cuentas claras**."

### 1. Entrada e idioma (1 min). Login

**Qué mostrar:**
1. El login con el logo.
2. Cambia el idioma a English y vuelve a Español.

**Qué decir:** "Cada persona ve solo lo que su rol le permite. El sistema sirve en español o en inglés y para
cualquier país y moneda."

### 2. La caja, el corazón del día (4 min). `cajero@demo.test`

Entra a la pantalla completa del POS y ve en orden:

1. **`DEMO-A002` + Enter.** Pantalla **verde**: "Almuerzo registrado", nombre, grado y almuerzos restantes. El
   contador sube a 1. *"Menos de dos segundos por alumno."*
2. **`DEMO-A005`.** Pantalla **amarilla**: "Registrado · saldo bajo". *"En este momento el sistema le envió un
   correo al acudiente, una sola vez por día."*
3. **`DEMO-A002` otra vez.** Pantalla **roja**: "Ya almorzó hoy". *"La regla de un almuerzo por día la garantiza
   la base de datos, no la pantalla."*
4. **`DEMO-A060`.** Rojo: "Sin saldo".
5. **`XYZ`.** Rojo: "QR inválido". *"El QR no contiene el código del alumno: es un token aleatorio que se puede
   revocar si se pierde la agenda."*
6. **Buscar alumno:** escribe "Pardo" y registra a un alumno sin carné.
7. **Reversar último:** pide motivo. *"Nada se borra: el error queda corregido con un movimiento nuevo y su
   motivo. La caja solo puede reversar sus propios cobros del día; después, solo tesorería."*
8. Si hay cámara, el botón **Cámara**. *"Funciona con lector USB, con la cámara del computador o con la
   tablet."*

**Mensaje clave:** *"Si se cae el internet en el momento del cobro, la pantalla reintenta con el mismo
identificador: es imposible cobrar dos veces el mismo almuerzo."*

### 3. Tesorería (2 min). `tesoreria@demo.test`

1. **Tablero:** almuerzos de hoy, ingresos del día por canal y el gráfico de consumo de las últimas semanas.
2. En **"Saldo bajo: avisar o recargar"**, pulsa **Recargar** sobre A060 o A059.
3. Elige el atajo **20**. El total se calcula solo ($ 240.000). Canal **Efectivo**, y **Registrar y aprobar**.
4. Muestra el **comprobante**: imprimir o **descargar PDF** en tamaño carta.
5. **Recargas → Transferencias por verificar:** dos transferencias reportadas hoy, con su número de referencia.
   Aprueba una ("verificada en el banco") y rechaza la otra con motivo. *"Una transferencia nunca acredita
   almuerzos hasta que tesorería la compara con el banco."*

**Qué decir:** "El saldo se lleva en **almuerzos**, no en pesos: si el precio sube, lo que el acudiente ya pagó
se respeta."

### 4. El acudiente desde el celular (3 min). `acudiente@demo.test`

1. **Mis alumnos:** dos hijos con su saldo y una alerta si está bajo.
2. **Historial** de un alumno.
3. **Comprar almuerzos**, elige 10 y pulsa **Pagar**. Se abre la **pasarela de demostración**.
4. **Aprobar pago.** Vuelve con "¡Pago aprobado!" y el saldo ya aumentó.
5. Opcional: una segunda compra con **Rechazar**. "No se hizo ningún cargo."

**Qué decir:**
- "En producción esta pantalla es Wompi, que ya está integrado."
- "Aquí la pasarela avisa al sistema con un mensaje **firmado**. Si llega dos veces, se acredita una sola."

### 5. Administración (2 min). `admin@demo.test`

1. **Alumnos:** búsqueda, filtro por grado y "Saldo bajo". Abre una ficha: saldo, acudientes, movimientos y QR.
2. **Stickers QR:** en Alumnos, marca dos o tres casillas y pulsa **Imprimir stickers seleccionados**. Elige
   empezar en la fila 2, columna 2 (*"para aprovechar una hoja ya usada"*). **Reimprimir no invalida nada.**
   Si una agenda se pierde, en la ficha del alumno está **Reemitir (pérdida o robo)**: pide motivo y avisa que
   el sticker anterior deja de funcionar.
3. **Reportes:** Consumos → **Exportar a Excel**. Abre el archivo: encabezado congelado y filtros.
4. **Configuración:**
   - precio con vigencia ("desde el 1 de enero, $ 12.500": los almuerzos ya comprados no cambian);
   - configuración regional;
   - **Recargas y pagos:** quién paga la comisión de la pasarela (el colegio o el acudiente) y los atajos de
     recarga, incluido "Lo que queda del mes";
   - usuarios y roles.

### 6. Por qué el dinero está seguro (2 min). Sin pantalla, o con el diagrama de ARCHITECTURE.md

- **Libro de movimientos inmutable.** Nadie puede editar ni borrar un movimiento, ni siquiera el administrador
  de la base. Todo error se corrige con otro movimiento que lleva motivo y autor.
- **Las reglas viven en la base de datos:** saldo nunca negativo, un almuerzo por día, una recarga se acredita
  una sola vez y la moneda no se mezcla. Un error en la aplicación no puede romperlas.
- **Cada colegio está aislado:** un colegio jamás ve los datos de otro (Row Level Security).
- **Pruebas automáticas:** más de 170 pruebas, incluidas las de concurrencia, corren en cada cambio. *"Dos cajas
  escaneando al mismo alumno al mismo tiempo: solo una cobra."*
- **Software libre (AGPL-3.0):** el colegio no queda amarrado a un proveedor, puede auditar el código, y las
  mejoras quedan disponibles para todos los colegios.

### 7. Cierre (1 min)

"Siguiente paso: un piloto de un mes con un curso, carnés con QR impresos aquí mismo y recargas en tesorería y en
línea." Abre preguntas.

## 5. Plan B

| Si… | Haz… |
|---|---|
| La cámara no funciona | Usa el lector USB, o teclea `DEMO-A0xx` + Enter |
| Algo quedó raro en los datos | `Ctrl+C` y `scripts/demo.sh`: la demo queda como nueva en menos de un minuto |
| Se olvidó una contraseña | Todas son `demo1234`; las cuentas aparecen en el login |
| Reemitiste el QR de un alumno | Ese alumno ya no sirve con `DEMO-…`: usa su nuevo sticker, o `scripts/demo.sh` para volver a empezar |
| Sin internet | La demo es 100 % local (la pasarela es simulada) |
