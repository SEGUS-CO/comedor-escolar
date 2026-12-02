# Comedor Escolar: almuerzos escolares prepagados

[![tests](https://github.com/SEGUS-CO/comedor-escolar/actions/workflows/tests.yml/badge.svg)](https://github.com/SEGUS-CO/comedor-escolar/actions/workflows/tests.yml)

*[Read in English](README.md)*

Software libre para que los colegios gestionen los **almuerzos prepagados** de sus alumnos. Lo desarrolla
**SEGUS** y se publica bajo la licencia **AGPL-3.0**.

> **Estado: Fase 0.** Ya están el modelo de datos, la arquitectura y el esqueleto de la aplicación. Todavía no
> hay pantallas.

## Qué es

Los acudientes compran almuerzos por adelantado y el alumno los consume en el comedor del colegio.

- **El saldo se lleva en almuerzos, no en dinero.** Si un acudiente compra 20 almuerzos, el alumno tiene 20
  almuerzos aunque el precio suba después.
- **El alumno se identifica con un código QR** en su carné o en el celular del acudiente.
  - El QR contiene un token aleatorio, nunca el código del estudiante.
  - Si el carné se pierde, el token se revoca y se reemplaza.
- **El cajero escanea el QR y se descuenta un almuerzo.** Como máximo hay un almuerzo por alumno por día.
- **Los acudientes recargan en línea** (primera pasarela: Wompi, para COP) o en efectivo en la caja.
- **Saldo bajo:** cuando el saldo llega a un umbral, que cada colegio configura (por defecto 3 almuerzos), se
  avisa al acudiente.
- **Un mismo servidor atiende a varios colegios.** Los datos de cada colegio están aislados en la base de datos
  (Row Level Security).
- **Internacional:**
  - cada colegio tiene su país, moneda (ISO 4217), idioma y zona horaria;
  - la interfaz está en inglés y en español.

## Para quién

| Usuario | Qué hace | Dónde |
|---|---|---|
| Cajero del comedor | Escanea el QR, registra almuerzos y recargas en efectivo | POS (punto de venta) |
| Acudiente | Consulta saldo y movimientos, recarga en línea, recibe alertas | Portal web instalable en el celular (PWA) |
| Administración del colegio | Gestiona alumnos, acudientes, precios, usuarios, configuración regional y reportes | Panel de administración |

## Instalación

Ver **[docs/INSTALL.es.md](docs/INSTALL.es.md)**.

> Este proyecto **nunca** usa `php artisan migrate`. El esquema está en `db/migrations/` y lo aplica dbmate.

## Documentación

La documentación técnica está en inglés:
- [arquitectura](docs/ARCHITECTURE.md);
- [base de datos](docs/DATABASE.md);
- [demo de presentación y guion](docs/DEMO.md) (`scripts/demo.sh`);
- [despliegue a producción](docs/DEPLOY.es.md) (también [en inglés](docs/DEPLOY.md));
- [resumen de la Fase 0](docs/PHASE0_SUMMARY.md);
- [cómo contribuir](CONTRIBUTING.md).

## Licencia

Copyright © 2026 SEGUS.

Este programa es software libre: puedes redistribuirlo y modificarlo bajo los términos de la **GNU Affero General
Public License versión 3**, publicada por la Free Software Foundation. Ver [`LICENSE`](LICENSE).

La AGPL exige que, si ofreces este sistema como servicio a través de una red (por ejemplo, a otros colegios),
pongas a disposición de sus usuarios el código fuente con tus modificaciones.
