# Plan de Pruebas v2.0 — Hotel FESC (ítems D1 a D4)

Estructura según **IEEE 829-2008** / **ISO/IEC/IEEE 29119-3** (plan, especificación de casos,
reporte de ejecución, registro de incidentes y reporte final). Actualiza el plan PP-HFESC-001 v1.0
del 28/10/2026 (`docs/Taller-Unidad-3-Plan-de-pruebas-Hotel-FESC.docx`).

## 1. Identificación

| Campo | Valor |
|-------|-------|
| Identificador | PP-HFESC-001, versión 2.0 |
| Autores | Emmely Lorena Gutiérrez Gutiérrez (líder de pruebas) · Fabián Eduardo Rodríguez Hernández (automatización y CI) |
| Fecha | 2 de diciembre de 2026 |
| Aprueba | Norly Alexandra Aguilar Quintero, docente de Codificación y Pruebas del Software |
| Ítem bajo prueba | <https://github.com/emmeguti005-max/hotel-fesc>, rama `main`, tag `v1.0-examen-final` |

## 2. Alcance

Se prueban los 13 RF (RF-01 a RF-13; ver [matriz-trazabilidad.md](matriz-trazabilidad.md)) y el
cambio evolutivo CE-01. Respecto a v1.0 se **incorporan** al alcance la estructura y el plano
(E-10, antes solo manual), RF-13 (bloqueo por limpieza o mantenimiento, ya implementado) y la
seguridad de secretos. Siguen **fuera** del alcance: rendimiento y carga (E-12), y las pruebas
internas de Laravel y php-qrcode (E-11).

Atributos de calidad ISO/IEC 25010 cubiertos: **adecuación funcional** (PHPUnit y Cypress),
**seguridad** (permisos por rol, tokens, gitleaks), **mantenibilidad** (Pint, PHPStan, Lizard,
cobertura), **fiabilidad** (transacciones, regresión en CI) y **compatibilidad** del entorno
(PHP 8.2 local / 8.3 CI).

## 3. Enfoque

| Nivel | Técnica | Herramienta | Cantidad |
|-------|---------|-------------|----------|
| Unitaria | Caja negra (EP/BVA), TDD, dobles | PHPUnit 11.5 + Mockery | 42 pruebas en `tests/Unit` |
| Integración | Ascendente, caja blanca (caminos base) | PHPUnit Feature + SQLite en memoria | 184 pruebas en `tests/Feature` |
| Sistema / aceptación | Escenarios por rol (Page Object, esperas explícitas) | Cypress 16 | 3 escenarios (`cypress/e2e`) |
| Estática | Estilo, tipos, complejidad, secretos | Pint (PSR-12), PHPStan nivel 5, Lizard, gitleaks | En cada push |

## 4. Criterios

**Entrada**: CE-1 `composer install` y migraciones sin errores; CE-2 línea base en verde; CE-3 PCOV
y Cypress operativos; CE-4 datos de prueba cargados (seeders o `CreaHotel`).

**Salida** (todos cumplidos, ver §6): CS-1 100 % de casos Alta aprobados; CS-2 ≥ 90 % ejecutados y
≥ 95 % aprobados; CS-3 cobertura de líneas ≥ 70 % global (meta 80 %); CS-4 0 defectos críticos o
altos abiertos; CS-5 3 ejecuciones verdes consecutivas del CI.

**Suspensión/reanudación**: CSR-1 build roto o > 20 % de la suite fallando por causa común;
CSR-2 defecto crítico en reservas o facturación; CSR-3 entorno E2E no disponible. Aplicado en la
ejecución #12: se suspendió la integración de ramas hasta diagnosticar la prueba inestable D-10.

## 5. Estimación del esfuerzo y priorización: estimado vs. real (D2)

Priorización por exposición al riesgo (P × I) del plan v1.0: Alta R-01 a R-03 (21 casos),
Media R-04 a R-08, Baja R-09 a R-11. Se ejecutó primero lo Alto (reservas, check-out, permisos),
luego lo Medio y por último lo Bajo, que en v1.0 quedaba como manual.

| Concepto | Estimado (v1.0) | Real (v2.0) | Desviación |
|----------|-----------------|-------------|------------|
| Casos de prueba (CP) | 44 | 62 (CP-01..CP-62) | +40,9 % |
| Unitaria (casos × min) | 9 × 20 = 180 | 13 × 20 = 260 | +44 % |
| Integración | 30 × 32 = 960 | 42 × 32 = 1.344 | +40 % |
| Sistema | 5 × 60 = 300 | 7 × 60 = 420 | +40 % |
| Base (min) | 1.440 | 2.024 | +41 % |
| f_reejecución | 20 % | 30 % (3 de 9 ejecuciones del CI de esta fase fallaron: #9, #10, #12) | +10 pp |
| f_contingencia | 15 % | 15 % | — |
| **Esfuerzo total** | 1.440 × 1,20 × 1,15 = 1.987 min = **33,1 h** | 2.024 × 1,30 × 1,15 = 3.026 min = **50,4 h** | **+52,3 %** |

El "real" se recalcula con los casos efectivamente construidos y la tasa de reejecución medida en
el CI, aplicando los mismos tiempos por caso de v1.0 (el equipo no llevó un cronómetro por caso).
Causas de la desviación: el alcance creció (E-10 y RF-13 pasaron de manual a automatizado para
alcanzar la meta de cobertura), aparecieron 4 defectos nuevos (D-08 a D-11) y una prueba inestable
que obligó a reejecutar. Lección: estimar con f_reejecución ≥ 30 % cuando se introduce un umbral
de cobertura nuevo.

## 6. Métricas y criterios de salida (D3)

| Métrica | Fórmula | Fuente | Umbral | Valor obtenido | ¿Cumple? |
|---------|---------|--------|--------|----------------|----------|
| Cobertura de líneas | ejecutadas ÷ ejecutables × 100 | PCOV + `scripts/umbral-cobertura.php` (CI #16) | ≥ 70 % (meta 80 %) | 1.207 ÷ 1.235 = **97,73 %** | ✔ |
| Tasa de ejecución | ejecutados ÷ planificados × 100 | `phpunit-testdox.txt`, Cypress | ≥ 90 % | 61 ÷ 62 = **98,4 %** (CP-40 concurrencia real en MySQL queda manual, riesgo aceptado) | ✔ |
| Tasa de aprobación | aprobados ÷ ejecutados × 100 | PHPUnit (226/226) y Cypress (3/3) | 100 % Alta, ≥ 95 % global | **100 %** | ✔ |
| Defectos abiertos por severidad | conteo | [registro-defectos.md](registro-defectos.md) | 0 críticos / 0 altos | **0 / 0** (todos cerrados) | ✔ |
| Densidad de defectos | defectos de producto ÷ KLOC | registro + `wc -l` (app, routes, database, views = 9.969 líneas) | ≤ 1,0 def/KLOC | 9 (D-01..D-09) ÷ 9,97 = **0,90** | ✔ |
| DRE | D_pre ÷ (D_pre + D_post) × 100 | registro | ≥ 85 % | 11 ÷ (11 + 0) = **100 %** (sin datos de producción aún) | ✔ |
| Complejidad ciclomática | máx. CCN por función | Lizard | ≤ 10 | máx. **7** (`Cocina::avanzar`); promedio 1,5 | ✔ |
| Errores de análisis estático | nuevos frente a la línea base | PHPStan nivel 5 | 0 | **0** | ✔ |
| Estabilidad del CI | ejecuciones verdes consecutivas | GitHub Actions | ≥ 3 | #15, #16 y siguientes en verde | ✔ |
| Tasa de inestabilidad | pruebas flaky ÷ total | 60 repeticiones + 6 órdenes aleatorios | 0 % | 1 detectada (D-10) y corregida → **0 %** | ✔ |

**Decisión**: se cumplen CS-1 a CS-5; se da por concluida la fase de pruebas para la versión
`v1.0-examen-final`.

## 7. Automatizar vs. manual (D4)

Índice IA = F + R + E − C (regla: ≥ 8 automatizar, 4–7 evaluar, ≤ 3 manual).

| Escenario | Tipo | F | R | E | C | IA | Decisión | Estado real |
|-----------|------|---|---|---|---|----|----------|-------------|
| Fechas y cupo al reservar | Funcional, BVA | 5 | 5 | 4 | 1 | 13 | Automatizar | `ReservaLimitesTest` |
| Matriz rol × ruta | Seguridad | 5 | 5 | 4 | 2 | 12 | Automatizar | `PermisosPorRolTest` (30) |
| Reserva → factura | Regresión E2E | 4 | 5 | 4 | 4 | 9 | Automatizar | `reserva.cy.js` |
| Pedido → factura | Regresión E2E | 4 | 3 | 4 | 3 | 8 | Automatizar | `restaurante.cy.js` (nuevo) |
| IVA y descuento | Unitaria | 5 | 5 | 5 | 1 | 14 | Automatizar | `DineroTest`, `TarifaDescuentoTest` |
| Dos recepcionistas a la vez | Concurrencia | 2 | 5 | 4 | 5 | 6 | Evaluar → manual | Riesgo aceptado (SQLite no reproduce `lockForUpdate`) |
| Portal QR en el celular | Exploratoria | 2 | 3 | 3 | 5 | 3 | Manual | Recorrido exploratorio |
| Comodidad del check-in | Usabilidad | 1 | 2 | 3 | 5 | 1 | Manual | Observación con usuario |
| Impresión de la factura y lectura del QR | Visual | 1 | 3 | 4 | 5 | 3 | Manual | Revisión en papel |

**Retorno de la inversión** (flujo reserva → factura): N* = C_auto ÷ (C_man − C_aut) =
360 ÷ (12 − 2) = 36 ciclos. Real: entre la Unidad 3 y esta entrega el CI ejecutó la suite completa 17 veces en 4 días de trabajo (≈ 4 ciclos por día), así que el equilibrio llega en unas 9 jornadas de desarrollo activo; además el E2E detectó un defecto real (D-07). Medido: `npm run suite` ≈ 40 s frente a
≈ 12 min manuales.

## 8. Entregables

Casos (tests/, cypress/), [matriz-trazabilidad.md](matriz-trazabilidad.md),
[registro-defectos.md](registro-defectos.md), [caja-negra.md](caja-negra.md),
[caja-blanca.md](caja-blanca.md), [integracion-y-dobles.md](integracion-y-dobles.md), [escenarios-aceptacion.md](escenarios-aceptacion.md), [solid.md](solid.md), [entradas-validadas.md](entradas-validadas.md),
reportes en `docs/evidencias/`, el reporte del CI ([reporte-ci.md](reporte-ci.md)) y el informe
técnico final.

## 9. Entorno, roles y riesgos

Local: Windows 11, XAMPP (PHP 8.2.12, MariaDB). CI: ubuntu-24.04, PHP 8.3 + PCOV, Node 22.
Emmely: plan, casos de integración y sistema, matriz, informe. Fabián: unitarias, dobles, Cypress,
CI y análisis estático; los dos revisan las ramas del otro antes del merge a `develop`.
Riesgos del producto: R-01 a R-11 del plan v1.0. Riesgo residual aceptado: concurrencia real
(CP-40) y rendimiento.
