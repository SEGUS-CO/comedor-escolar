# Informe: identidad por colegio y demo en el servidor (2026-12-04)

**Rama:** `feature/branding-demo`, creada desde `fix/post-demo`. **Sin merge.** No toqué `main`.
**Migración nueva:** `db/migrations/20261204000001_branding.sql`, con su `down`. **No toca el núcleo de dinero.**

## 1. Qué cambió

### A) Configuración → "Identidad y contacto" (permiso `schools.manage`)

Es la primera pestaña de Configuración. Todo queda en la base, nada fijo en el código:

| Grupo | Campos |
|---|---|
| Identidad | Nombre completo, nombre corto, lema, logo (PNG, JPG o WEBP) |
| Colores y letra | Color principal y de acento, con vista previa; letra Figtree, Nunito o la del dispositivo |
| Stickers QR | Logo: ninguno, al lado del código o **en el centro del código** |
| Contacto y mensajes | Teléfono, correo, dirección, página web; bienvenida del portal; mensaje del inicio de sesión |

- **Logo:**
  - se decodifica y se **vuelve a codificar como PNG** de hasta 600 px, lo que elimina metadatos o código escondido;
  - **SVG no se acepta**, porque puede llevar scripts;
  - cada subida tiene nombre nuevo, y la anterior se borra.
- **Colores:**
  - el colegio elige 2 colores y la app calcula los tonos;
  - si el color es oscuro y el texto blanco se lee bien sobre él, **los botones usan exactamente ese color**;
  - si es claro (amarillo, turquesa), los botones se oscurecen hasta cumplir el contraste WCAG AA.
- **Letras:** se sirven desde el propio servidor (`@fontsource`), sin pedir nada a Google.

### B) El colegio se ve en toda la app

- **Pantallas:** el verde fijo de 31 pantallas pasó a ser el color "de marca" del colegio. Los verdes que significan
  "bien" (saldo suficiente, pago aprobado, POS correcto) siguen verdes.
- **Barra superior, POS de la cafetería, portal y gráficos:** con el logo, el nombre corto y los colores.
- **Inicio de sesión:**
  - si la plataforma tiene **un solo colegio**, muestra su logo, nombre, lema, mensaje e **idioma**;
  - con varios, la marca de la plataforma en inglés, como antes.
- **Portal de acudientes:** muestra la bienvenida arriba y el contacto abajo; el teléfono se puede tocar para llamar.
- **Colegio de demostración:** cada pantalla muestra la franja "DEMOSTRACIÓN: todos los datos son ficticios".

### B2) Menú con íconos (segundo commit)

- **Menú superior:** cada opción lleva su ícono (Heroicons, licencia MIT, sin dependencia nueva), y la opción activa se
  resalta con el color del colegio.
- **Según el ancho de pantalla:**
  - en pantallas medianas solo se ven los íconos, y el nombre aparece al pasar el mouse;
  - desde 1280 px, ícono y nombre;
  - en el celular, el menú desplegable también lleva íconos.
- **Tarjetas del tablero:** el borde usa el color del colegio.
- **POS:** los botones usan el color de acento, para que se distingan sobre el fondo oscuro.
- **Contacto del portal:** íconos en lugar de emojis, que algunos equipos muestran como cuadritos.
- **Revisado con capturas reales** (Chromium) en 1366 y 1100 px, el menú del celular, el inicio de sesión, el POS y
  el portal.

### C) Logo en los stickers QR

- **En el centro:** el QR se genera con **corrección de errores alta** (30 %) y el logo tapa a lo sumo el 24 % del
  lado. Lo comprobé con un lector real (OpenCV) sobre 5 códigos con un logo de colores al azar: **15 de 15 lecturas**,
  incluso reducidos a 110 px.
- **Al lado:** el logo pequeño encima del nombre del alumno.

### D) Demo en el servidor, sin contraseñas en ningún archivo

| Archivo | Qué hace |
|---|---|
| `db/demo/1-load-demo-data.sql` | Carga el colegio de demostración (60 alumnos, 3 semanas de historia, 4 cuentas `@demo.test` **sin contraseña**) |
| `db/demo/2-demo-identity.sql` | Nombre, colores, letra, contacto y mensajes, con **variables de psql**. Los datos del colegio no quedan en el repositorio público |
| `db/demo/wipe-demo.sql` | **Borra todo** para pasar a producción |

- **Protecciones de `wipe-demo.sql`:**
  - exige escribir el nombre de la base (`-v confirm=…`);
  - **se niega si existe algún colegio que no sea de demostración**;
  - corre en una sola transacción: o se borra todo, o nada;
  - el libro de movimientos y la auditoría no se dejan truncar. El script apaga esos dos guardas **solo dentro de su
    transacción** y los vuelve a encender antes de confirmar. Una prueba verifica que quedan encendidos.
- **`php artisan user:set-password <correo>`:** pide la contraseña **oculta, dos veces**, y aplica las mismas reglas
  que la app. Sirve para las cuentas de demo y, después, para el primer administrador real. La auditoría registra
  `cli`, nunca la contraseña.

## 2. Pruebas

`composer test` sobre PostgreSQL 16 local:

```
PHPUnit:  Tests: 117 passed (716 assertions)
All checks passed: 104 groups/tests OK on 16.15
```

- **SQL nuevas (3):**
  - **T65a:** `wipe-demo` se niega sin confirmación, con un nombre equivocado y si hay un colegio real. No cambia nada.
  - **T65b:** borra colegios, usuarios (salvo el del sistema) y auditoría; conserva los catálogos y deja los
    guardas encendidos.
  - **T65c:** carga la demo, aplica la identidad con variables y vuelve a borrar.
- **PHPUnit nuevas (9):**
  - guardar identidad, colores, contacto y logo (re-codificado a 600 px; reemplazar y quitar);
  - rechazar color inválido, URL `javascript:`, letra o modo desconocidos y **SVG**;
  - el cajero no puede cambiar la identidad;
  - inicio de sesión con un colegio (marca, idioma y franja de demo) y con dos (plataforma, en inglés);
  - portal con bienvenida y contacto;
  - stickers con logo al centro, al lado y sin logo;
  - los tonos calculados cumplen el contraste para 10 colores, incluidos amarillo y blanco;
  - `user:set-password`: correo inexistente, contraseñas distintas y caso correcto. El usuario entra y la auditoría
    no guarda la contraseña.
- **Ajustada (1):** "las páginas por defecto en inglés" ahora es "el inicio de sesión habla el idioma del único
  colegio". El caso de varios colegios lo cubre `BrandingTest`.
- **Recorrido local** con la demo y la identidad de un colegio real, cuyos datos no quedan en el repositorio: las 4
  cuentas entran, y las 9 pantallas principales responden 200 con logo, colores y franja de demo.

## 3. Supuestos (para confirmar)

1. **Quién configura la identidad:** el permiso `schools.manage`, el mismo de "Recargas y pagos". No creé un
   permiso nuevo.
2. **Inicio de sesión:** solo muestra la marca de un colegio si hay **exactamente uno** activo. Con varios no se
   puede saber de cuál es quien entra.
3. **`is_demo`:** solo lo ponen los SQL de demo, nunca la app. Para quitarlo se usa `wipe-demo.sql` o SQL directo.
4. **Tokens `DEMO-A001`… en el servidor:** se pueden escribir en el POS, pero **no reimprimir**, porque su cifrado
   depende de `APP_KEY` y lo hace `demo:setup` solo en local. Para imprimir stickers en la demo: reemitir por grado.
5. **Letras:** solo Figtree, Nunito y la del dispositivo. Agregar otra es un paquete `@fontsource` más una línea.
