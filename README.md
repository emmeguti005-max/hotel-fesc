# Hotel FESC

[![CI](https://github.com/emmeguti005-max/hotel-fesc/actions/workflows/ci.yml/badge.svg?branch=main)](https://github.com/emmeguti005-max/hotel-fesc/actions/workflows/ci.yml)
[![CI develop](https://github.com/emmeguti005-max/hotel-fesc/actions/workflows/ci.yml/badge.svg?branch=develop)](https://github.com/emmeguti005-max/hotel-fesc/actions/workflows/ci.yml?query=branch%3Adevelop)

Sistema de gestión hotelera (habitaciones, huéspedes y reservas, aseo, restaurante con pedidos por QR y facturación) hecho en Laravel 12 + MySQL.

## Cómo correrlo

```bash
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate --seed
php artisan serve        # http://127.0.0.1:8000
```

Los seeders crean 14 usuarios de demostración (5 roles, correos `@hotel.local` en `database/seeders/PersonalSeeder.php`) con la clave `Usuario1`. Son solo datos de prueba: no usar en producción.

## Calidad y pruebas

| Comando | Qué hace |
|---|---|
| `php artisan test` | PHPUnit: 227 pruebas (unitarias e integración, SQLite en memoria) |
| `npm run suite` | PHPUnit + Cypress (3 escenarios E2E) con un solo comando, en una base SQLite propia |
| `composer estilo` | Pint `--test` (PSR-12, preset laravel) |
| `composer analisis` | PHPStan / Larastan nivel 5 |
| `composer complejidad` | Lizard: ninguna función con complejidad ciclomática > 10 |
| `composer calidad` | Las tres anteriores |

Cobertura de líneas en el CI: **98,87 %** (umbral 70 %, meta 80 %). Reglas de ramas y commits en
[CONTRIBUTING.md](CONTRIBUTING.md).

Documentación de calidad en [`docs/calidad/`](docs/calidad/README.md): plan de pruebas v2.0,
matriz de trazabilidad, caja negra y caja blanca, integración y dobles, registro de defectos,
entradas validadas, SOLID y reporte del CI. Las salidas de las herramientas están en
[`docs/evidencias/`](docs/evidencias) y los diagramas en [`docs/diagramas/`](docs/diagramas).

## Integración continua

El pipeline vive en [`.github/workflows/ci.yml`](.github/workflows/ci.yml) y corre con cada push a `main` y `develop` y con cada pull request:

1. **Secretos**: gitleaks sobre todo el historial
2. **Calidad**: validar Composer → instalar (con caché) → Pint → PHPStan → Lizard → PHPUnit con cobertura (PCOV) → umbral de cobertura (`COBERTURA_MINIMA`, 70 %) → artefacto con los reportes HTML, Clover y JUnit
3. **E2E** (solo si Calidad pasa): Cypress con 3 escenarios (reserva → factura, doble reserva, pedido → factura)

Las pruebas fallidas, la cobertura por archivo y las líneas sin cubrir se publican como anotaciones de la ejecución.
No necesita secretos: la `APP_KEY` se genera en cada ejecución y las pruebas usan SQLite.

![Pipeline](docs/diagramas/ci-arquitectura.png)

## Equipo

Emmely Lorena Gutiérrez Gutiérrez y Fabián Eduardo Rodríguez Hernández — Codificación y Pruebas del Software, FESC.
